<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

final class RecursosFacturacionApiConfiguracion
{
    private const ACCIONES_CFDI = [
        'lista','alta_bd','modifica_bd','elimina_bd','alta_partida_bd','modifica_partida_bd',
        'elimina_partida_api','relaciones','fc_relacion_alta_bd','fc_factura_relacionada_alta_bd',
        'elimina_relacion_api','timbra_xml','cancela_bd','verifica_cancelacion','descarga_xml','genera_pdf','envia_cfdi',
    ];

    private const ACCIONES_EMISION = ['precio_manual_api', 'descuento_partida_api', 'historial_emision_api'];

    public static function ejecutar(PDO $db, bool $aplica, ?string $diario, bool $soloEmision = false): array
    {
        $d = ['acciones'=>[],'permisos'=>[],'etapas'=>[]];
        $db->beginTransaction();
        try {
            $admin = self::fila($db,"SELECT u.id,u.adm_grupo_id FROM adm_usuario u
                JOIN adm_grupo g ON g.id=u.adm_grupo_id AND g.root='activo' AND g.status='activo'
                WHERE u.user='admin' AND u.status='activo' AND g.descripcion='Administrador Sistema' FOR UPDATE",[]);
            if (!$admin) throw new RuntimeException('El usuario admin activo del grupo Administrador Sistema es obligatorio');
            $alcance = $soloEmision ? ['fc_factura' => self::ACCIONES_EMISION] : [
                'com_cliente'=>['lista','alta_bd','modifica_bd','elimina_bd'],
                'com_producto'=>['lista','alta_bd','modifica_bd','elimina_bd'],
                'fc_pago_pago'=>['lista','alta_bd','modifica_bd','elimina_bd'],
                'fc_factura'=>[...self::ACCIONES_CFDI,'complemento_pago'],
                'fc_nota_credito'=>self::ACCIONES_CFDI,
                'fc_complemento_pago'=>[...array_diff(self::ACCIONES_CFDI,
                    ['alta_partida_bd','modifica_partida_bd','elimina_partida_api']),'fc_docto_rel_alta_bd'],
            ];
            foreach ($alcance as $s=>$acciones) {
                $seccion = self::fila($db,"SELECT id FROM adm_seccion WHERE descripcion=? AND status='activo' FOR UPDATE",[$s]);
                if (!$seccion) throw new RuntimeException('Falta la sección ' . $s);
                foreach ($acciones as $accion) {
                    self::accion($db,$s,(int)$seccion['id'],$accion,$admin,$aplica,$d);
                }
            }

            $seccionesEtapas = $soloEmision ? [] : ['fc_nota_credito', 'fc_complemento_pago'];
            foreach ($seccionesEtapas as $s) {
                $seccion = self::fila($db,'SELECT id FROM adm_seccion WHERE descripcion=?',[$s]);
                $alta = self::etapa($db,(int)$seccion['id'],'alta_bd','ALTA');
                if (!$alta) throw new RuntimeException('Falta la etapa ALTA de ' . $s);
                self::asegura_etapa($db,$s,(int)$seccion['id'],$alta,'timbra_xml','TIMBRADO',$admin,$aplica,$d);

                if (!self::etapa($db,(int)$seccion['id'],'cancela_bd')) {
                    self::asegura_etapa($db,$s,(int)$seccion['id'],$alta,'cancela_bd','PETICION CANCELADO',$admin,$aplica,$d);
                }
                if (!self::etapa($db,(int)$seccion['id'],'cancela_bd','CANCELADO')
                    && !self::etapa($db,(int)$seccion['id'],'cancelado_sat','CANCELADO')) {
                    self::accion($db,$s,(int)$seccion['id'],'cancelado_sat',$admin,$aplica,$d,false);
                    self::asegura_etapa($db,$s,(int)$seccion['id'],$alta,'cancelado_sat','CANCELADO',$admin,$aplica,$d);
                }
            }
            if ($aplica) {
                if ($diario === null || !str_starts_with($diario,'/srv/') || file_exists($diario)
                    || (fileperms(dirname($diario)) & 0077) !== 0) {
                    throw new RuntimeException('La ejecución requiere un diario nuevo en un respaldo privado de /srv');
                }
                $f = fopen($diario,'x');
                if (!$f) throw new RuntimeException('No se pudo crear el diario');
                chmod($diario,0600);
                try {
                    $json = json_encode($d,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;
                    if (fwrite($f,$json)!==strlen($json) || !fflush($f) || !fsync($f)) {
                        throw new RuntimeException('No se pudo guardar el diario');
                    }
                } finally {
                    fclose($f);
                }
                $db->commit();
            } else {
                $db->rollBack();
            }
            return $d;
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    private static function accion(PDO $db,string $s,int $seccion,string $nombre,array $admin,bool $aplica,array &$d,
                                   bool $dar_permiso=true): void
    {
        $a=self::fila($db,'SELECT id,status FROM adm_accion WHERE adm_seccion_id=? AND descripcion=? FOR UPDATE',
            [$seccion,$nombre]);
        if (!$a) {
            $d['acciones'][$s.'.'.$nombre]=null;
            if (!$aplica) {
                if ($dar_permiso) $d['permisos'][$s.'.'.$nombre]=null;
                return;
            }
            $origen=self::fila($db,"SELECT * FROM adm_accion WHERE adm_seccion_id=? AND descripcion='alta_bd'
                AND status='activo'",[$seccion]);
            if (!$origen) throw new RuntimeException('No hay una acción base en ' . $s);
            unset($origen['id'],$origen['fecha_alta'],$origen['fecha_update']);
            $codigo='api.'.$s.'.'.$nombre;
            $origen=array_replace($origen,['descripcion'=>$nombre,'codigo'=>$codigo,'codigo_bis'=>strtoupper($codigo),
                'etiqueta_label'=>$nombre,'titulo'=>$nombre,'descripcion_select'=>$s.' '.$nombre,'alias'=>$nombre,
                'status'=>'activo','seguridad'=>'activo','visible'=>'inactivo','es_view'=>'inactivo',
                'inicio'=>'inactivo','lista'=>'inactivo','es_lista'=>'inactivo','es_modal'=>'inactivo',
                'es_status'=>'inactivo','usuario_alta_id'=>$admin['id'],'usuario_update_id'=>$admin['id']]);
            $id=self::inserta($db,'adm_accion',$origen);
            $d['acciones'][$s.'.'.$nombre]=$id;
            $a=['id'=>$id,'status'=>'activo'];
        }
        if ($a['status']!=='activo') throw new RuntimeException('Acción explícitamente inactiva: '.$s.'.'.$nombre);
        if (!$dar_permiso) return;
        $permiso=self::fila($db,'SELECT id,status FROM adm_accion_grupo WHERE adm_accion_id=? AND adm_grupo_id=? FOR UPDATE',
            [$a['id'],$admin['adm_grupo_id']]);
        if ($permiso && $permiso['status']==='activo') return;
        if ($permiso) {
            $d['permisos'][$s.'.'.$nombre]=['reactiva'=>(int)$permiso['id']];
            if ($aplica) {
                $q=$db->prepare("UPDATE adm_accion_grupo SET status='activo',usuario_update_id=? WHERE id=?");
                $q->execute([$admin['id'],$permiso['id']]);
            }
            return;
        }
        $d['permisos'][$s.'.'.$nombre]=null;
        if ($aplica) {
            $codigo='api.'.$a['id'].'.'.$admin['adm_grupo_id'];
            $d['permisos'][$s.'.'.$nombre]=self::inserta($db,'adm_accion_grupo',[
                'adm_accion_id'=>$a['id'],'adm_grupo_id'=>$admin['adm_grupo_id'],'status'=>'activo',
                'usuario_alta_id'=>$admin['id'],'usuario_update_id'=>$admin['id'],'codigo'=>$codigo,
                'codigo_bis'=>$codigo,'descripcion'=>$s.' '.$nombre,'descripcion_select'=>$s.' '.$nombre,
                'predeterminado'=>'inactivo',
            ]);
        }
    }

    private static function etapa(PDO $db,int $seccion,string $accion,?string $etapa=null): ?array
    {
        $sql="SELECT p.* FROM pr_etapa_proceso p JOIN adm_accion a ON a.id=p.adm_accion_id
            JOIN pr_etapa e ON e.id=p.pr_etapa_id WHERE a.adm_seccion_id=? AND a.descripcion=?
            AND a.status='activo' AND p.status='activo' AND e.status='activo'";
        return $etapa===null ? self::fila($db,$sql,[$seccion,$accion])
            : self::fila($db,$sql.' AND e.descripcion=?',[$seccion,$accion,$etapa]);
    }

    private static function asegura_etapa(PDO $db,string $s,int $seccion,array $alta,string $accion,string $etapa,
                                          array $admin,bool $aplica,array &$d): void
    {
        if (self::etapa($db,$seccion,$accion,$etapa)) return;
        if (self::etapa($db,$seccion,$accion)) {
            throw new RuntimeException('La acción '.$s.'.'.$accion.' ya tiene otra transición activa');
        }
        $destino=self::fila($db,"SELECT id FROM pr_etapa WHERE descripcion=? AND status='activo'",[$etapa]);
        if (!$destino) throw new RuntimeException('No existe la etapa activa '.$etapa);
        $d['etapas'][$s.'.'.$accion]=$etapa;
        if (!$aplica) return;
        $a=self::fila($db,"SELECT id FROM adm_accion WHERE adm_seccion_id=? AND descripcion=? AND status='activo'",
            [$seccion,$accion]);
        if (!$a) throw new RuntimeException('Falta acción de la transición');
        unset($alta['id'],$alta['fecha_alta'],$alta['fecha_update']);
        $codigo='api.'.$s.'.'.$accion;
        $nuevo=array_replace($alta,['pr_etapa_id'=>$destino['id'],'adm_accion_id'=>$a['id'],
            'codigo'=>$codigo,'codigo_bis'=>strtoupper($codigo),'descripcion'=>$s.' '.$etapa,
            'descripcion_select'=>$s.' '.$etapa,'alias'=>$codigo,'usuario_alta_id'=>$admin['id'],'usuario_update_id'=>$admin['id']]);
        $d['etapas'][$s.'.'.$accion]=self::inserta($db,'pr_etapa_proceso',$nuevo);
    }

    private static function fila(PDO $db,string $sql,array $params): ?array
    {
        $q=$db->prepare($sql);
        $q->execute($params);
        $data=$q->fetch(PDO::FETCH_ASSOC);
        if ($q->fetch(PDO::FETCH_ASSOC)) throw new RuntimeException('Configuración duplicada en acciones o etapas');
        return $data ?: null;
    }

    private static function inserta(PDO $db,string $tabla,array $data): int
    {
        $campos=implode(',',array_map(static fn(string $campo) => '`'.str_replace('`','``',$campo).'`',array_keys($data)));
        $q=$db->prepare("INSERT INTO $tabla ($campos) VALUES (".implode(',',array_fill(0,count($data),'?')).')');
        $q->execute(array_values($data));
        return (int)$db->lastInsertId();
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $op=getopt('', ['app:','apply','diario:']);
    try {
        $app=realpath((string)($op['app'] ?? ''));
        if (!$app || !is_file($app.'/config/database.php')) throw new RuntimeException('Indique la raíz de la instalación en --app');
        require $app.'/config/database.php';
        $c=new config\database();
        $p=new PDO("mysql:host={$c->db_host};dbname={$c->db_name};charset=utf8mb4",$c->db_user,$c->db_password,
            [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
        $r=RecursosFacturacionApiConfiguracion::ejecutar($p,isset($op['apply']),$op['diario'] ?? null);
        echo json_encode($r,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL;
    } catch (PDOException $e) {
        fwrite(STDERR,'Error de base al configurar API: '.$e->getCode().'/'.($e->errorInfo[1] ?? '').PHP_EOL);
        exit(1);
    } catch (Throwable $e) {
        fwrite(STDERR,$e->getMessage().PHP_EOL);
        exit(1);
    }
}
