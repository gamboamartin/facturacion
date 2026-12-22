<?php
declare(strict_types=1);
namespace gamboamartin\facturacion\models;
use PDO;
use RuntimeException;
use Throwable;

/** Coordinación de aprobaciones: captura de cobro, asignaciones, decisiones y auditoría transaccionales. */
final class _prefactura_validacion
{
    private const TABLAS=['config','proceso','solicitud','decision','evento'];
    public const EVENTO_AVISO='propuesta_aviso';
    private const LIMITE_AVISOS=50;
    private readonly int $usuarioId;
    public function __construct(private readonly PDO $link,int $usuarioId=0,private readonly ?\Closure $crearAlmacen=null)
    { $this->usuarioId=$usuarioId>0?$usuarioId:_prefactura_acceso::usuario_sesion(); }
    public static function disponible(PDO $link):bool
    {
        $q=$link->query("SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('fc_prefactura_validacion_config','fc_prefactura_validacion_proceso','fc_prefactura_validacion_solicitud','fc_prefactura_validacion_decision','fc_prefactura_validacion_evento')");
        if(!$q)throw new RuntimeException('No se pudo comprobar el módulo de validaciones.');
        $r=$q->fetchAll(PDO::FETCH_ASSOC);if(!$r)return false;
        if(count($r)!==5)throw new RuntimeException('La instalación de validaciones está incompleta.');
        foreach($r as$t)if(strcasecmp($t['ENGINE'],'InnoDB')!==0)throw new RuntimeException('Las validaciones requieren tablas transaccionales.');
        $q=$link->query('SELECT id,exigir_prefactura,permitir_excepciones,revision FROM fc_prefactura_validacion_config');
        $c=$q?$q->fetchAll(PDO::FETCH_ASSOC):[];
        if(count($c)!==1||(int)$c[0]['id']!==1)throw new RuntimeException('La política de validaciones está incompleta.');
        return true;
    }
    private function sql(string $sql,array $v=[]):\PDOStatement
    { $q=$this->link->prepare($sql);if(!$q||!$q->execute($v))throw new RuntimeException('No se pudo completar la operación de validación.');return $q; }
    private function json(array $v):string{return json_encode($v,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);}
    private function decode(string $v):array{return json_decode($v,true,64,JSON_THROW_ON_ERROR);}
    private function exigir(bool $ok,string $mensaje,int $codigo=409):void{if(!$ok)throw new RuntimeException($mensaje,$codigo);}
    private function acceso():_prefactura_acceso{return new _prefactura_acceso($this->link,$this->usuarioId);}
    private function instalado():void{$this->exigir(self::disponible($this->link),'El módulo de validaciones no está habilitado.');}
    private function tx(callable $f,?callable $alRevertir=null):mixed
    {
        $this->instalado();$this->exigir(!$this->link->inTransaction(),'La operación necesita una transacción propia.');
        $this->motores_acl();$this->link->beginTransaction();try{$r=$f();$this->exigir($this->link->commit(),'No se confirmó guardar la operación.');return $r;}catch(Throwable $e){if($this->link->inTransaction()&&$this->link->rollBack()&&$alRevertir)$alRevertir();throw $e;}
    }
    private function politica(bool $lock=false):array
    {
        $r=$this->sql('SELECT * FROM fc_prefactura_validacion_config WHERE id=1'.($lock?' FOR UPDATE':''))->fetch(PDO::FETCH_ASSOC);
        $this->exigir(is_array($r),'No existe la política de validaciones.');
        return ['exigir_prefactura'=>(bool)$r['exigir_prefactura'],'permitir_excepciones'=>(bool)$r['permitir_excepciones'],'revision'=>(int)$r['revision']];
    }
    private function evento(?int $id,string $tipo,array $datos,?int $actor=null):void
    {$this->sql('INSERT INTO fc_prefactura_validacion_evento(solicitud_id,usuario_id,tipo,datos) VALUES(?,?,?,?)',[$id,$actor??$this->usuarioId,$tipo,$this->json($datos)]);}

    private function registrar_aviso(int $id,array $snapshot,string $evento,array $destinatarios):void
    {
        if (isset($snapshot['propuesta']) && ($snapshot['proceso']['config']['avisos'][$evento]??false)===true && $destinatarios!==[]) {
            $this->evento($id,self::EVENTO_AVISO,['evento'=>$evento,'destinatarios'=>$destinatarios]);
        }
    }

    private function avisar_asignacion(int $id,array $snapshot,array &$habilitados):void
    {
        $config=$snapshot['proceso']['config'];
        if (($config['avisos']['asignacion']??false)!==true) {
            return;
        }
        $destinatarios=[];
        foreach ($config['etapas'] as $etapa) {
            foreach ($etapa['responsables'] as $usuario) {
                if ($usuario!==$this->usuarioId && ($habilitados[$usuario]??=$this->revisor_habilitado($usuario))) {
                    $destinatarios[$usuario]=$usuario;
                }
            }
        }
        $this->registrar_aviso($id,$snapshot,'asignacion',array_values($destinatarios));
    }
    private function proceso(array $r):array
    {return ['id'=>(int)$r['id'],'codigo'=>$r['codigo'],'version'=>(int)$r['version'],'revision'=>(int)$r['revision'],'activo'=>(bool)$r['activo'],'prioridad'=>(int)$r['prioridad'],'config'=>$this->decode($r['configuracion'])];}
    private function seleccion(array $documento,array $identidad):?array
    {return $this->seleccionar_proceso($documento,$identidad,true);}
    /** Lectura para orientación: conserva la precedencia del circuito sin bloquear ni ejecutar guardas. */
    public function modalidad_consultada(array $documento,array $identidad):?string
    {return $this->seleccionar_proceso($documento,$identidad,false)['config']['modo']??null;}
    public function etapas_carga_documento(array $documento,array $identidad,string $tipo):array
    {
        $proceso=$this->seleccionar_proceso($documento,$identidad,false);
        return $proceso ? _prefactura_validacion_reglas::etapas_carga($proceso['config'],$tipo) : [];
    }
    public function previsualizar_adjuntos_factura(int $empresaId):bool
    {
        $permiteCarga=false;
        $usaImportes=false;
        foreach ($this->sql('SELECT configuracion FROM fc_prefactura_validacion_proceso WHERE activo=1')->fetchAll(PDO::FETCH_COLUMN) as $json) {
            $config=$this->decode($json);
            if ($config['empresa_id']!==null && (int)$config['empresa_id']!==$empresaId) {
                continue;
            }
            $permiteCarga=$permiteCarga || _prefactura_validacion_reglas::etapas_carga($config,'factura')!==[];
            $usaImportes=$usaImportes || $config['importe_min']!==null || $config['importe_max']!==null;
        }
        return $permiteCarga && $usaImportes;
    }
    public function etapas_carga_prefactura(int $prefacturaId):array
    {
        $this->instalado();
        $this->acceso()->exigir('enviar_validacion');
        $documento=new _prefactura_validacion_documento($this->link);
        $prefactura=$documento->prefactura($prefacturaId,false);
        if ($prefactura['vinculo'] || $prefactura['registro']['estado']==='anulada') {
            return [];
        }
        $captura=$prefactura['captura'];
        return $this->etapas_carga_documento($captura,$documento->identidad($captura['cabecera'],false),'prefactura');
    }
    public function correccion_configurada(int $empresaId, string $total, bool $bloquear=false): bool
    {
        $proceso = $this->seleccionar_proceso(['totales'=>['total'=>$total]], ['emisor'=>['id'=>$empresaId]], $bloquear);
        return ($proceso['config']['validar_correccion_fiscal'] ?? false) === true;
    }
    private function seleccionar_proceso(array $documento,array $identidad,bool $lock):?array
    {
        foreach($this->sql('SELECT * FROM fc_prefactura_validacion_proceso WHERE activo=1 ORDER BY prioridad DESC,id DESC'.($lock?' FOR UPDATE':''))->fetchAll(PDO::FETCH_ASSOC)as$r){
            $p=$this->proceso($r);if(_prefactura_validacion_reglas::aplica($p['config'],(int)$identidad['emisor']['id'],(string)$documento['totales']['total']))return $p;
        }return null;
    }
    private function responsables(array $config,?int $solicitante=null):void
    {
        foreach($config['etapas']as$e){$this->exigir(count($e['responsables'])>0,'Cada etapa necesita responsables activos.');$efectivos=0;
            foreach($e['responsables']as$id){$this->exigir($this->revisor_habilitado($id),'Un responsable está inactivo o no tiene los permisos de revisión.');
                if($config['permitir_autovalidacion']||$id!==$solicitante)$efectivos++;
            }
            if($solicitante!==null&&$e['obligatoria'])$this->exigir($efectivos>0&&($e['regla']!=='todos'||$efectivos===count($e['responsables'])),'La prohibición de autovalidación impide completar una etapa obligatoria.');
        }
    }

    private function revisor_habilitado(int $usuario): bool
    {
        $p=(new _prefactura_acceso($this->link,$usuario))->permisos();
        return $p['mis_validaciones'] && $p['consulta_validacion'] && $p['validar_prefactura'];
    }

    private function usuarios_revision(): array
    {
        $usuarios=[];
        foreach ($this->sql("SELECT u.id,u.descripcion,u.adm_grupo_id,g.descripcion AS grupo FROM adm_usuario u JOIN adm_grupo g ON g.id=u.adm_grupo_id WHERE u.status='activo' AND g.status='activo' ORDER BY u.descripcion,u.id") as $u) {
            $id=(int)$u['id'];
            $usuarios[]=['id'=>$id,'nombre'=>$u['descripcion'],'grupo_id'=>(int)$u['adm_grupo_id'],
                'grupo'=>$u['grupo'],'puede_revisar'=>$this->revisor_habilitado($id)];
        }
        return $usuarios;
    }

    /** Los votos previos siguen contando; Todos conserva el número de aprobaciones exigidas. */
    private function vacante(array $etapa,int $solicitante,array &$habilitados): array
    {
        $votaron=array_column($etapa['decisiones'],'usuario_id');
        $conservar=[];
        foreach ($etapa['responsables'] as $id) {
            if (in_array($id,$votaron,true) || ($id!==$solicitante && ($habilitados[$id]??=$this->revisor_habilitado($id)))) {
                $conservar[]=$id;
            }
        }
        $total=$etapa['regla']==='uno'?1:max(1,count($etapa['responsables']));
        return ['conservar'=>$conservar,'cantidad_requerida'=>max(0,$total-count($conservar))];
    }

    private function requeridas_sin_revisor(array $config,array $etapas,int $solicitante,array &$habilitados): array
    {
        $requeridas=_prefactura_validacion_reglas::etapas_requeridas($config);
        $faltantes=[];
        foreach ($etapas as $etapa) {
            if (!isset($requeridas[$etapa['codigo']]) || !in_array($etapa['estado'],['pendiente','bloqueada'],true)) {
                continue;
            }
            $vacante=$this->vacante($etapa,$solicitante,$habilitados);
            if ($vacante['cantidad_requerida']>0) {
                $faltantes[$etapa['codigo']]=$vacante;
            }
        }
        return $faltantes;
    }

    private function pendientes_asignacion(array $usuarios): array
    {
        $habilitados=array_column($usuarios,'puede_revisar','id');
        $pendientes=[];
        $resultados=$this->sql("SELECT id,snapshot,solicitante_id FROM fc_prefactura_validacion_solicitud WHERE estado='en_revision' AND tipo_documento IN ('factura', ?) ORDER BY id DESC", [_factura_correccion::TIPO]);
        while ($r=$resultados->fetch(PDO::FETCH_ASSOC)) {
            $snapshot=$this->decode($r['snapshot']);
            if (!isset($snapshot['propuesta']) && !isset($snapshot['correccion_fiscal'])) {
                continue;
            }
            $config=_prefactura_validacion_reglas::configuracion_asignada($snapshot);
            $solicitante=(int)$r['solicitante_id'];
            if ($this->requeridas_sin_revisor($config,_prefactura_validacion_reglas::etapas($config,[]),$solicitante,$habilitados)===[]) {
                continue;
            }
            $etapas=_prefactura_validacion_reglas::etapas($config,$this->decisiones((int)$r['id']));
            $faltantes=$this->requeridas_sin_revisor($config,$etapas,$solicitante,$habilitados);
            if ($faltantes!==[]) {
                $pendientes[]=['id'=>(int)$r['id'],'folio'=>(string)($snapshot['documento']['codigo']??''),
                    'correccion_fiscal'=>isset($snapshot['correccion_fiscal']),
                    'etapas'=>array_values(array_column(array_filter($etapas,static fn(array $etapa):bool=>isset($faltantes[$etapa['codigo']])),'nombre'))];
            }
        }
        return $pendientes;
    }

    public function administracion():array
    {
        $this->instalado();$this->acceso()->exigir('procesos_validacion');$usuarios=$this->usuarios_revision();
        return ['procesos'=>array_map($this->proceso(...),$this->sql('SELECT * FROM fc_prefactura_validacion_proceso ORDER BY codigo,version DESC')->fetchAll(PDO::FETCH_ASSOC)),
            'usuarios'=>$usuarios,'empresas'=>$this->sql("SELECT id,razon_social AS nombre FROM org_empresa WHERE status='activo' ORDER BY razon_social,id")->fetchAll(PDO::FETCH_ASSOC),'politica'=>$this->politica(),
            'pendientes_asignacion'=>$this->pendientes_asignacion($usuarios)];
    }
    public function guardar_proceso(array $d):array
    {
        $codigo=_prefactura_validacion_reglas::codigo($d['codigo']??'');$base=_prefactura_validacion_reglas::entero($d['version_base']??0,0);
        $activo=_prefactura_validacion_reglas::booleano($d['activo']??false);$prioridad=_prefactura_validacion_reglas::entero($d['prioridad']??0,-100000,100000);$config=_prefactura_validacion_reglas::configurar($d['config']??[]);
        if ($config['validar_correccion_fiscal'] ?? false) {
            $this->exigir(_factura_revision::disponible($this->link) && (new _prefactura_evidencia($this->link))->disponible(),
                'Habilita la revisión de factura y el almacén de evidencias antes de activar las correcciones fiscales.');
        }
        foreach ($config['etapas'] as $etapa) {
            if (!empty($etapa['evidencia']['documentos'])) {
                $this->exigir(_prefactura_evidencia::clasificacion_disponible($this->link),
                    'La clasificación documental aún no está habilitada en esta instalación.');
                break;
            }
        }
        if (_prefactura_validacion_reglas::etapas_carga($config,'prefactura') ||
            _prefactura_validacion_reglas::etapas_carga($config,'factura')) {
            $this->exigir((new _prefactura_evidencia($this->link))->disponible(),
                'Habilita el almacén de evidencias antes de configurar la carga desde el documento.');
        }

        return $this->tx(function()use($codigo,$base,$activo,$prioridad,$config){$this->acceso()->exigir('procesos_validacion');$this->politica(true);
            $version=(int)$this->sql('SELECT COALESCE(MAX(version),0) FROM fc_prefactura_validacion_proceso WHERE codigo=?',[$codigo])->fetchColumn();$this->exigir($version===$base,'La versión del proceso cambió; vuelve a cargarla.');if($activo)$this->responsables($config);
            if($activo)$this->sql('UPDATE fc_prefactura_validacion_proceso SET activo=0,revision=revision+1 WHERE codigo=? AND activo=1',[$codigo]);
            $this->sql('INSERT INTO fc_prefactura_validacion_proceso(codigo,version,activo,prioridad,configuracion,usuario_alta_id) VALUES(?,?,?,?,?,?)',[$codigo,$version+1,(int)$activo,$prioridad,$this->json($config),$this->usuarioId]);$id=(int)$this->link->lastInsertId();
            $this->evento(null,'proceso_creado',['proceso_id'=>$id,'codigo'=>$codigo,'version'=>$version+1,'activo'=>$activo]);return $this->proceso($this->sql('SELECT * FROM fc_prefactura_validacion_proceso WHERE id=?',[$id])->fetch(PDO::FETCH_ASSOC));});
    }
    public function cambiar_estado_proceso(int $id,bool $activo,int $revision):array
    {
        return $this->tx(function()use($id,$activo,$revision){$this->acceso()->exigir('procesos_validacion');$this->politica(true);$r=$this->sql('SELECT * FROM fc_prefactura_validacion_proceso WHERE id=? FOR UPDATE',[$id])->fetch(PDO::FETCH_ASSOC);$this->exigir($r&&(int)$r['revision']===$revision,'El proceso cambió o no existe.');
            if($activo){$latest=(int)$this->sql('SELECT MAX(version) FROM fc_prefactura_validacion_proceso WHERE codigo=?',[$r['codigo']])->fetchColumn();$this->exigir($latest===(int)$r['version'],'Sólo puede activarse la última versión.');$this->responsables($this->decode($r['configuracion']));$this->sql('UPDATE fc_prefactura_validacion_proceso SET activo=0,revision=revision+1 WHERE codigo=? AND activo=1 AND id<>?',[$r['codigo'],$id]);}
            $this->sql('UPDATE fc_prefactura_validacion_proceso SET activo=?,revision=revision+1 WHERE id=? AND revision=?',[(int)$activo,$id,$revision]);$this->evento(null,'proceso_estado',['proceso_id'=>$id,'activo'=>$activo]);return $this->proceso($this->sql('SELECT * FROM fc_prefactura_validacion_proceso WHERE id=?',[$id])->fetch(PDO::FETCH_ASSOC));});
    }
    public function guardar_politica(array $d):array
    {
        $r=_prefactura_validacion_reglas::entero($d['revision']??0);$exigir=_prefactura_validacion_reglas::booleano($d['exigir_prefactura']??false);$exceptuar=_prefactura_validacion_reglas::booleano($d['permitir_excepciones']??false);
        return $this->tx(function()use($r,$exigir,$exceptuar){$this->acceso()->exigir('procesos_validacion');$p=$this->politica(true);$this->exigir($p['revision']===$r,'La política cambió; vuelve a cargarla.');$this->sql('UPDATE fc_prefactura_validacion_config SET exigir_prefactura=?,permitir_excepciones=?,revision=revision+1,usuario_update_id=? WHERE id=1 AND revision=?',[(int)$exigir,(int)$exceptuar,$this->usuarioId,$r]);$this->evento(null,'politica_actualizada',['anterior'=>$p,'exigir_prefactura'=>$exigir,'permitir_excepciones'=>$exceptuar]);return $this->politica();});
    }
    public function habilitar_revisor(int $usuarioId):array
    {
        return $this->tx(function()use($usuarioId){$this->acceso()->exigir('procesos_validacion');$this->politica(true);$u=$this->sql("SELECT u.adm_grupo_id FROM adm_usuario u JOIN adm_grupo g ON g.id=u.adm_grupo_id WHERE u.id=? AND u.status='activo' AND g.status='activo' FOR UPDATE",[$usuarioId])->fetch(PDO::FETCH_ASSOC);$this->exigir((bool)$u,'Selecciona un usuario y perfil activos.');$grupo=(int)$u['adm_grupo_id'];$creados=[];$revocados=[];
            foreach(['mis_validaciones','consulta_validacion','validar_prefactura']as$accion){$a=$this->sql("SELECT a.* FROM adm_accion a JOIN adm_seccion s ON s.id=a.adm_seccion_id JOIN adm_menu m ON m.id=s.adm_menu_id WHERE s.descripcion='fc_prefactura' AND a.descripcion=? AND a.status='activo' AND a.seguridad='activo' AND s.status='activo' AND m.status='activo' FOR UPDATE",[$accion])->fetchAll(PDO::FETCH_ASSOC);$this->exigir(count($a)===1,'Las acciones de revisión necesitan una instalación completa.');$a=$a[0];$g=$this->sql('SELECT * FROM adm_accion_grupo WHERE adm_accion_id=? AND adm_grupo_id=? FOR UPDATE',[$a['id'],$grupo])->fetchAll(PDO::FETCH_ASSOC);$this->exigir(count($g)<=1,'Existen permisos duplicados; revisa la configuración.');if($g){if($g[0]['status']!=='activo')$revocados[]=$accion;continue;}
                $this->sql("INSERT INTO adm_accion_grupo(adm_accion_id,adm_grupo_id,codigo,descripcion,status,predeterminado,usuario_alta_id,usuario_update_id) VALUES(?,?,?,?,'activo','inactivo',?,?)",[$a['id'],$grupo,'pf_validacion.'.$a['id'].'.'.$grupo,$a['descripcion'],$this->usuarioId,$this->usuarioId]);$creados[]=$accion;}
            $r=['usuario_id'=>$usuarioId,'grupo_id'=>$grupo,'advertencia'=>'Los permisos se aplican a todos los usuarios de este perfil. Los permisos revocados se conservaron.','concedidos'=>$creados,'revocados_preservados'=>$revocados];$this->evento(null,'revisor_habilitado',$r);return $r;});
    }
    private function ultima(int $pfId,bool $lock=false):?array
    {$r=$this->sql('SELECT * FROM fc_prefactura_validacion_solicitud WHERE prefactura_id=? AND '._factura_correccion::ES_OPERATIVA.' ORDER BY id DESC LIMIT 1'.($lock?' FOR UPDATE':''),[$pfId])->fetch(PDO::FETCH_ASSOC);return $r?:null;}
    private function solicitud(int $id,bool $lock=false):array
    {$r=$this->sql('SELECT * FROM fc_prefactura_validacion_solicitud WHERE id=?'.($lock?' FOR UPDATE':''),[$id])->fetch(PDO::FETCH_ASSOC);$this->exigir((bool)$r,'La solicitud no existe.',404);return $r;}
    private function datos_pf(int $id):array{return (new _prefactura_validacion_documento($this->link))->prefactura($id,true);}
    private function pf_dto(array $p):array{return ['id'=>(int)$p['registro']['id'],'revision'=>(int)$p['registro']['revision'],'huella'=>$p['registro']['huella'],'estado'=>$p['registro']['estado'],'fc_factura_id'=>$p['vinculo']?(int)$p['vinculo']['factura_id']:null]+$p['captura'];}
    public function etapas_carga_propuesta(int $pfId,int $revision,string $motivo,array $ajuste):array
    {
        $this->instalado();
        $this->exigir(!$this->link->inTransaction(),'La vista previa necesita una transacción propia.');
        $this->motores_acl();
        $this->link->beginTransaction();
        try {
            $this->acceso()->exigir('enviar_validacion');
            $this->politica(true);
            $prefactura=$this->datos_pf($pfId);
            $this->exigir((int)$prefactura['registro']['revision']===$revision && $prefactura['registro']['estado']!=='anulada',
                'La prefactura cambió o está anulada.');
            $this->exigir($prefactura['vinculo'] && _factura_revision::disponible($this->link),
                'La propuesta necesita una factura vinculada con revisión habilitada.');
            $anterior=$this->ultima($pfId,true);
            $this->exigir(($anterior['estado']??null)!=='en_revision','Ya existe una solicitud pendiente de revisión de esta factura.');
            $factura=(new _prefactura_validacion_documento($this->link))->factura((int)$prefactura['vinculo']['factura_id']);
            $revisionFactura=new _factura_revision($this->link,$this->usuarioId);
            $proyectada=$revisionFactura->preparar_propuesta($prefactura,$factura,$ajuste,$motivo,$anterior)['factura'];
            $revisionFactura->preparar_envio($prefactura,$proyectada,$motivo,true);
            $proceso=$this->seleccion($proyectada['documento'],$proyectada['identidad']);
            $this->exigir($proceso!==null,'No existe un proceso activo aplicable a este documento.');
            return _prefactura_validacion_reglas::etapas_carga($proceso['config'],'factura');
        } finally {
            if ($this->link->inTransaction()) {
                $this->link->rollBack();
            }
        }
    }
    public function enviar(int $pfId,int $revision,string $motivoFactura='',?array $ajuste=null,array $evidencias=[],string $storageRoot='',
        ?callable $registrarOrigen=null):array
    {
        return $this->tx_evidencias(function(?_prefactura_evidencia_archivo &$almacen,array &$creados)use($pfId,$revision,$motivoFactura,$ajuste,$evidencias,$storageRoot,$registrarOrigen){
            $this->acceso()->exigir('enviar_validacion');
            $politica=$this->politica(true);
            $p=$this->datos_pf($pfId);
            if ($registrarOrigen === null && $p['vinculo'] === null && _aguaban_prefactura::asociada($this->link, $pfId)) {
                throw new RuntimeException('Envía esta prefactura desde el cierre de Medición para incluir sus evidencias.', 409);
            }
            $r=$p['registro'];
            $this->exigir((int)$r['revision']===$revision&&$r['estado']!=='anulada','La prefactura cambió o está anulada.');
            $d=new _prefactura_validacion_documento($this->link);
            $fid=$p['vinculo']?(int)$p['vinculo']['factura_id']:null;
            if ($fid && $evidencias!==[]) {
                $this->acceso()->exigir_factura('modifica');
            }
            $anterior=$this->ultima($pfId,true);
            $fc=$fid?$d->factura($fid):null;
            $servicioRevision=$fc&&_factura_revision::disponible($this->link)?new _factura_revision($this->link,$this->usuarioId):null;
            $propuesta=null;
            if ($ajuste!==null) {
                $this->exigir($servicioRevision!==null,'La propuesta necesita una factura vinculada con revisión habilitada.');
                $this->exigir(($anterior['estado']??null)!=='en_revision','Ya existe una solicitud pendiente de revisión de esta factura.');
                $captura=$servicioRevision->preparar_propuesta($p,$fc,$ajuste,$motivoFactura,$anterior);
                $fc=$captura['factura'];
                $propuesta=$captura['propuesta'];
            }
            $documento=$fc?$fc['documento']:$p['captura'];
            $identidad=$fc?$fc['identidad']:$d->identidad($documento['cabecera']);
            $documento['identidad_validada']=$identidad;
            $revisionFactura=$servicioRevision?->preparar_envio($p,$fc,$motivoFactura,$propuesta!==null);
            $proceso=$this->seleccion($documento,$identidad);
            $this->exigir($proceso!==null,'No existe un proceso activo aplicable a este documento.');
            if ($propuesta!==null) {
                $proceso['config']['permitir_autovalidacion']=false;
            } else {
                $this->responsables($proceso['config'],$this->usuarioId);
            }
            if ($anterior&&$propuesta===null) {
                $igual=hash_equals($anterior['huella_prefactura'],$r['huella'])&&(int)$anterior['revision_prefactura']===(int)$r['revision']&&($anterior['huella_factura']??null)===($fc['huella']??null);
                if($anterior['estado']==='en_revision')$this->exigir(!$igual,'Ya existe una revisión pendiente de esta captura.');
                if($anterior['estado']==='aprobada'||($anterior['estado']==='exceptuada'&&$politica['permitir_excepciones']))$this->exigir(!$igual,'Esta captura ya fue autorizada. Consulta su revisión; no es necesario enviarla otra vez.');
                if(in_array($anterior['estado'],['en_revision','aprobada','exceptuada'],true)){
                    $this->sql("UPDATE fc_prefactura_validacion_solicitud SET estado='invalidada',revision=revision+1 WHERE id=?",[$anterior['id']]);
                    $this->evento((int)$anterior['id'],'sustituida',['nueva_revision_prefactura'=>(int)$r['revision']]);
                }
            }
            $snapshot=['proceso'=>$proceso,'documento'=>$documento,'identidad'=>$identidad];
            if($revisionFactura!==null)$snapshot['revision_factura']=$revisionFactura;
            if($propuesta!==null)$snapshot['propuesta']=$propuesta;
            $tipo=$fid?'factura':'prefactura';
            $this->sql('INSERT INTO fc_prefactura_validacion_solicitud(prefactura_id,proceso_id,revision_prefactura,huella_prefactura,factura_id,huella_factura,tipo_documento,snapshot,solicitante_id) VALUES(?,?,?,?,?,?,?,?,?)',
                [$pfId,$proceso['id'],(int)$r['revision'],$r['huella'],$fid,$fc?$fc['huella']:null,$tipo,$this->json($snapshot),$this->usuarioId]);
            $id=(int)$this->link->lastInsertId();
            $this->evento($id,'enviada',['revision_prefactura'=>(int)$r['revision'],'tipo_documento'=>$tipo,'proceso_id'=>$proceso['id']]);
            $this->registrar_evidencias_envio($id,$proceso['config'],$tipo,$evidencias,$storageRoot,$almacen,$creados);
            if (isset($propuesta['reenvio_de'])) {
                $this->evento($id,'factura_reenvio_original_enviado',['factura_id'=>$fid,'reenvio_de'=>$propuesta['reenvio_de']]);
            } elseif ($propuesta!==null) {
                $this->evento($id,'factura_propuesta_enviada',['factura_id'=>$fid,'partidas'=>array_column($propuesta['partidas'],'id')]);
            }
            if ($propuesta!==null) {
                $habilitados=[];
                $config=$proceso['config'];
                $faltantes=$this->requeridas_sin_revisor($config,_prefactura_validacion_reglas::etapas($config,[]),$this->usuarioId,$habilitados);
                if ($faltantes!==[]) {
                    $this->evento($id,'propuesta_sin_revisor',['etapas'=>array_map('strval',array_keys($faltantes))]);
                }
                $this->avisar_asignacion($id,$snapshot,$habilitados);
            }
            if ($registrarOrigen !== null) {
                $registrarOrigen($id, (int)$r['revision']);
            }
            return $this->detalle_interno($this->solicitud($id));
        });
    }

    public function enviar_correccion(int $pfId, int $facturaId, int $revision, int $motivoId, ?string $uuid, string $motivo): array
    {
        $motivo = _prefactura_validacion_reglas::texto($motivo, 500, true);
        return $this->tx(function () use ($pfId, $facturaId, $revision, $motivoId, $uuid, $motivo): array {
            $acceso = $this->acceso();
            $acceso->exigir('enviar_validacion');
            $this->exigir($acceso->puede_cancelar_factura(), 'No tienes el permiso requerido para solicitar esta corrección fiscal.', 403);
            $this->politica(true);
            $p = $this->datos_pf($pfId);
            $registro = $p['registro'];
            $this->exigir((int)($p['vinculo']['factura_id'] ?? 0) === $facturaId
                && (int)$registro['revision'] === $revision && $registro['estado'] !== 'anulada',
                'La factura ya no corresponde a la revisión de la prefactura.');
            $correccion = new _factura_correccion($this->link, $this->usuarioId);
            $anterior = $correccion->ultima($facturaId, true);
            $this->exigir(($anterior['estado'] ?? null) !== 'en_revision',
                'Ya hay una corrección fiscal pendiente para esta factura.');
            $factura = (new _prefactura_validacion_documento($this->link))->factura($facturaId);
            $datos = $correccion->captura($facturaId, $motivoId, $uuid);
            if (($anterior['estado'] ?? null) === 'aprobada') {
                $this->exigir(_factura_correccion::datos($anterior) !== $datos || !hash_equals($anterior['huella_factura'], $factura['huella']),
                    'Esta corrección fiscal ya cuenta con una revisión aprobada.');
            }
            $proceso = $this->seleccion($factura['documento'], $factura['identidad']);
            $habilitada = ($proceso['config']['validar_correccion_fiscal'] ?? false) === true;
            $this->exigir($habilitada || $anterior !== null, 'El proceso aplicable no requiere revisión de correcciones fiscales.');
            if (!$habilitada) {
                $proceso = $this->decode($anterior['snapshot'])['proceso'];
            }
            $proceso['config']['permitir_autovalidacion'] = false;
            $snapshot = ['proceso'=>$proceso, 'documento'=>$factura['documento'], 'identidad'=>$factura['identidad'],
                'correccion_fiscal'=>$datos + ['justificacion'=>$motivo]];
            $this->sql("INSERT INTO fc_prefactura_validacion_solicitud(prefactura_id,proceso_id,revision_prefactura,huella_prefactura,factura_id,huella_factura,tipo_documento,snapshot,solicitante_id)
                VALUES(?,?,?,?,?,?,?,?,?)",
                [$pfId,$proceso['id'],$revision,$registro['huella'],$facturaId,$factura['huella'],_factura_correccion::TIPO,$this->json($snapshot),$this->usuarioId]);
            $id = (int)$this->link->lastInsertId();
            $this->evento($id, 'correccion_fiscal_enviada', ['factura_id'=>$facturaId, 'motivo'=>$datos['motivo_codigo']]);
            return $this->detalle_interno($this->solicitud($id));
        });
    }

    private function decisiones(int $solicitudId): array
    {
        $decisiones=$this->sql('SELECT d.etapa,d.usuario_id,u.descripcion AS usuario_nombre,d.decision,d.observacion,d.fecha FROM fc_prefactura_validacion_decision d LEFT JOIN adm_usuario u ON u.id=d.usuario_id WHERE d.solicitud_id=? ORDER BY d.id',[$solicitudId])->fetchAll(PDO::FETCH_ASSOC);
        foreach ($decisiones as &$decision) {
            $decision['usuario_id']=(int)$decision['usuario_id'];
        }
        unset($decision);
        return $decisiones;
    }

    private function faltantes_revision(array $r,array $s,array $config,array $etapas): array
    {
        if ($r['estado']!=='en_revision' || (!isset($s['propuesta']) && !isset($s['correccion_fiscal']))) {
            return [];
        }
        $habilitados=[];
        return $this->requeridas_sin_revisor($config,$etapas,(int)$r['solicitante_id'],$habilitados);
    }

    /** Estado operativo del expediente, sin exponer opciones de reasignación. */
    public function sin_revisor(array $r): bool
    {
        if ($r['estado']!=='en_revision') {
            return false;
        }
        $s=$this->decode($r['snapshot']);
        if (!isset($s['propuesta']) && !isset($s['correccion_fiscal'])) {
            return false;
        }
        $config=_prefactura_validacion_reglas::configuracion_asignada($s);
        $etapas=_prefactura_validacion_reglas::etapas($config,$this->decisiones((int)$r['id']));
        return $this->faltantes_revision($r,$s,$config,$etapas)!==[];
    }

    public function reasignar_responsables(int $sid,string $etapa,array $ids,int $revision,string $motivo): array
    {
        $etapa=_prefactura_validacion_reglas::codigo($etapa);
        $motivo=_factura_revision_reglas::motivo($motivo);
        $this->exigir(array_is_list($ids)&&count($ids)>0&&count($ids)<=100,'Selecciona los revisores que faltan.',422);
        $ids=array_map(static fn($id):int=>_prefactura_validacion_reglas::entero($id),$ids);
        $this->exigir(count(array_unique($ids))===count($ids),'Selecciona revisores distintos.',422);

        return $this->tx(function()use($sid,$etapa,$ids,$revision,$motivo):array {
            $this->acceso()->exigir('procesos_validacion');
            $this->politica(true);
            $r=$this->bloquear_solicitud($sid,$revision);
            $s=$this->decode($r['snapshot']);
            $ultima = isset($s['correccion_fiscal'])
                ? (new _factura_correccion($this->link, $this->usuarioId))->ultima((int)$r['factura_id'], true)
                : $this->ultima((int)$r['prefactura_id'], true);
            $this->exigir($r['estado']==='en_revision' && (isset($s['propuesta']) || isset($s['correccion_fiscal']))
                && (int)($ultima['id'] ?? 0)===$sid,
                'La reasignación requiere la última solicitud pendiente de esta factura.');

            $config=_prefactura_validacion_reglas::configuracion_asignada($s);
            $etapas=_prefactura_validacion_reglas::etapas($config,$this->decisiones($sid));
            $faltantes=$this->faltantes_revision($r,$s,$config,$etapas);
            $this->exigir(isset($faltantes[$etapa]),'Esta etapa ya cuenta con revisores habilitados o dejó de estar pendiente.');
            $vacante=$faltantes[$etapa];
            $this->exigir(count($ids)===$vacante['cantidad_requerida'],'Selecciona exactamente los revisores que faltan para esta etapa.',422);
            foreach ($ids as $id) {
                $this->exigir($id!==(int)$r['solicitante_id'] && !in_array($id,$vacante['conservar'],true) && $this->revisor_habilitado($id),
                    'Selecciona revisores activos y habilitados que no sean el solicitante ni estén ya considerados en la etapa.',422);
            }

            $anteriores=array_column($etapas,'responsables','codigo')[$etapa];
            $actuales=array_merge($vacante['conservar'],$ids);
            $s['responsables_reasignados'][$etapa]=$actuales;
            $actualizado=$this->sql('UPDATE fc_prefactura_validacion_solicitud SET snapshot=?,revision=revision+1 WHERE id=? AND revision=?',
                [$this->json($s),$sid,$revision]);
            $this->exigir($actualizado->rowCount()===1,'La revisión cambió; vuelve a cargarla.');
            $this->evento($sid,'responsables_reasignados',['etapa'=>$etapa,'anteriores'=>$anteriores,'actuales'=>$actuales,'motivo'=>$motivo]);
            $this->registrar_aviso($sid,$s,'reasignacion',$ids);
            return $this->detalle_interno($this->solicitud($sid));
        });
    }

    private function detalle_interno(array $r):array
    {
        $s=$this->decode($r['snapshot']);$permisos=$this->acceso()->permisos();
        $config=_prefactura_validacion_reglas::configuracion_asignada($s);
        $etapas=_prefactura_validacion_reglas::etapas($config,$this->decisiones((int)$r['id']));
        $faltantes=$this->faltantes_revision($r,$s,$config,$etapas);
        $candidatos=null;
        $repositorio=new _prefactura_evidencia($this->link);$evidenciasDisponibles=$repositorio->disponible();$archivos=$evidenciasDisponibles?$repositorio->activos((int)$r['id']):[];
        foreach($etapas as&$e){
            $vacante=$faltantes[$e['codigo']]??null;
            $e['sin_revisor']=$vacante!==null;
            if ($vacante!==null && $permisos['procesos_validacion']) {
                $candidatos??=array_values(array_filter($this->usuarios_revision(),fn(array $u):bool=>$u['puede_revisar']&&$u['id']!==(int)$r['solicitante_id']));
                $e['reasignacion']=['cantidad_requerida'=>$vacante['cantidad_requerida'],
                    'candidatos'=>array_values(array_map(static fn(array $u):array=>['id'=>$u['id'],'nombre'=>$u['nombre']],
                        array_filter($candidatos,static fn(array $u):bool=>!in_array($u['id'],$vacante['conservar'],true))))];
            }
            $e['puede_resolver']=$r['estado']==='en_revision'&&$e['estado']==='pendiente'&&$permisos['validar_prefactura']&&$permisos['consulta_validacion']
                &&((!isset($s['propuesta'])&&!isset($s['correccion_fiscal']))||$permisos['mis_validaciones'])&&in_array($this->usuarioId,$e['responsables'],true)
                &&($config['permitir_autovalidacion']||$this->usuarioId!==(int)$r['solicitante_id'])&&!in_array($this->usuarioId,array_column($e['decisiones'],'usuario_id'),true);
            // Una decisión congela los archivos compartidos: todos revisan el mismo expediente.
            $editable=$e['puede_resolver']&&$e['decisiones']===[]
                &&_prefactura_validacion_reglas::carga_evidencia($e,$r['tipo_documento'])!=='solicitante';
            $e['evidencia']=_prefactura_evidencia::resumen($e['evidencia']??[],array_values(array_filter($archivos,static fn($a)=>$a['etapa']===$e['codigo'])),$editable,$evidenciasDisponibles);
            $e['puede_aprobar']=$e['puede_resolver']&&$e['evidencia']['faltantes']===0;
        }unset($e);
        $historial=$this->sql('SELECT e.tipo,e.usuario_id,u.descripcion AS usuario_nombre,e.datos,e.fecha FROM fc_prefactura_validacion_evento e LEFT JOIN adm_usuario u ON u.id=e.usuario_id WHERE e.solicitud_id=? AND e.tipo<>? ORDER BY e.id',[$r['id'],self::EVENTO_AVISO])->fetchAll(PDO::FETCH_ASSOC);foreach($historial as&$h){$h['usuario_id']=(int)$h['usuario_id'];$h['datos']=$this->decode($h['datos']);}unset($h);
        return ['solicitud'=>['id'=>(int)$r['id'],'prefactura_id'=>(int)$r['prefactura_id'],'tipo_documento'=>$r['tipo_documento'],'estado'=>$r['estado'],'revision'=>(int)$r['revision'],'revision_prefactura'=>(int)$r['revision_prefactura'],'huella_prefactura'=>$r['huella_prefactura'],'factura_id'=>$r['factura_id']===null?null:(int)$r['factura_id'],'huella_factura'=>$r['huella_factura'],'solicitante_id'=>(int)$r['solicitante_id'],'proceso'=>$s['proceso']],
            'documento'=>$s['documento'],'propuesta'=>$s['propuesta']??null,'correccion_fiscal'=>$s['correccion_fiscal']??null,'etapas'=>$etapas,'historial'=>$historial,'sin_revisor'=>$faltantes!==[],
            'permisos'=>['consultar'=>$this->puede_consultar($permisos,$s),
                'resolver'=>(bool)array_filter($etapas,static fn($e)=>$e['puede_resolver']),'exceptuar'=>!isset($s['propuesta'])&&!isset($s['correccion_fiscal'])&&$permisos['validacion_excepcion']&&$this->politica()['permitir_excepciones']&&in_array($r['estado'],['en_revision','devuelta'],true)]];
    }

    private function puede_consultar(array $permisos,array $snapshot):bool
    {
        return $permisos['procesos_validacion']
            || ($permisos['consulta_validacion'] && _prefactura_validacion_reglas::asignado($snapshot,$this->usuarioId));
    }
    public function detalle(int $solicitudId):array
    {
        $this->instalado();$r=$this->solicitud($solicitudId);$p=$this->acceso()->permisos();$s=$this->decode($r['snapshot']);
        $this->exigir($this->puede_consultar($p,$s),'No tienes acceso a esta revisión.',403);
        return $this->detalle_interno($r);
    }
    public function resumen(int $pfId):array
    {
        $p=$this->acceso()->permisos();$this->exigir($p['consulta']||$p['modifica']||$p['procesos_validacion'],'No tienes acceso a esta prefactura.',403);
        if(!self::disponible($this->link))return ['habilitado'=>false,'politica'=>null,'solicitud'=>null];
        $r=$this->ultima($pfId);$politica=$this->politica();$documentos=new _prefactura_validacion_documento($this->link);$pf=$documentos->prefactura($pfId,false);
        $snapshot=$r?$this->decode($r['snapshot']):null;
        $modo=$snapshot['proceso']['config']['modo']??null;$conocido=true;
        if($snapshot===null){
            try{$modo=$this->modalidad_consultada($pf['captura'],$documentos->identidad($pf['captura']['cabecera'],false));}
            catch(RuntimeException){$conocido=false;}
        }
        return ['habilitado'=>true,'politica'=>$politica,'solicitud'=>$r?$this->detalle_interno($r):null,
            'control_revision'=>['modo_proceso'=>$modo,'conocido'=>$conocido],
            'captura_vigente'=>$r&&hash_equals($r['huella_prefactura'],$pf['registro']['huella'])&&(int)$r['revision_prefactura']===(int)$pf['registro']['revision']];
    }
    public function pendientes(array $filtros=[]):array
    {
        $this->instalado();$this->acceso()->exigir('mis_validaciones');$this->acceso()->exigir('consulta_validacion');$estado=$filtros['estado']??'en_revision';$this->exigir(in_array($estado,['en_revision','devuelta','aprobada','invalidada','exceptuada','todos'],true),'Selecciona un estado válido.',422);$registros=[];
        $rows=$this->sql('SELECT * FROM fc_prefactura_validacion_solicitud'.($estado==='todos'?'':' WHERE estado=?').' ORDER BY id DESC',$estado==='todos'?[]:[$estado])->fetchAll(PDO::FETCH_ASSOC);
        foreach($rows as$r){$s=$this->decode($r['snapshot']);if(_prefactura_validacion_reglas::asignado($s,$this->usuarioId))$registros[]=$this->detalle_interno($r);}return ['registros'=>$registros,'total'=>count($registros)];
    }

    public function avisos(?int $facturaId=null):array
    {
        $acceso=$this->acceso();
        $permisos=$acceso->permisos();
        $puedeRevisar=$permisos['mis_validaciones']&&$permisos['consulta_validacion']&&$permisos['validar_prefactura'];
        $puedeSolicitar=$permisos['enviar_validacion']&&$acceso->permisos_factura()['modifica'];
        if ((!$puedeRevisar && !$puedeSolicitar) || !self::disponible($this->link)) {
            return [];
        }

        $filtroFactura=$facturaId===null?'':' AND s.factura_id=?';
        $parametros=[self::EVENTO_AVISO,(string)$this->usuarioId];
        if ($facturaId!==null) {
            $parametros[]=$facturaId;
        }
        $filas=$this->sql("SELECT e.id,e.datos,e.fecha,s.id AS solicitud_id,s.prefactura_id,s.factura_id,s.solicitante_id,s.snapshot
            FROM fc_prefactura_validacion_evento e JOIN fc_prefactura_validacion_solicitud s ON s.id=e.solicitud_id
            WHERE e.tipo=? AND s.factura_id IS NOT NULL
              AND JSON_CONTAINS(IF(JSON_VALID(e.datos),e.datos,'{}'),?,'$.destinatarios')=1"
            .$filtroFactura.' ORDER BY e.id DESC',$parametros);
        $avisos=[];
        while (count($avisos)<self::LIMITE_AVISOS && ($fila=$filas->fetch(PDO::FETCH_ASSOC))) {
            $evento=$this->decode($fila['datos'])['evento']??null;
            $snapshot=$this->decode($fila['snapshot']);
            $esSolicitante=(int)$fila['solicitante_id']===$this->usuarioId;
            $puedeVer=match ($evento) {
                'devolucion'=>$puedeSolicitar&&$esSolicitante,
                'asignacion','reasignacion'=>$puedeRevisar&&!$esSolicitante&&_prefactura_validacion_reglas::asignado($snapshot,$this->usuarioId),
                default=>false,
            };
            if ($puedeVer && isset($snapshot['propuesta'])) {
                $avisos[]=['id'=>(int)$fila['id'],'evento'=>$evento,'solicitud_id'=>(int)$fila['solicitud_id'],
                    'prefactura_id'=>(int)$fila['prefactura_id'],'factura_id'=>(int)$fila['factura_id'],
                    'folio'=>(string)($snapshot['documento']['codigo']??''),'fecha'=>$fila['fecha']];
            }
        }
        return $avisos;
    }
    private function bloquear_solicitud(int $id,int $revision,bool $devolver=false):array
    {
        $r=$this->solicitud($id);
        $p=$this->datos_pf((int)$r['prefactura_id']);
        $r=$this->solicitud($id,true);
        $this->exigir((int)$r['revision']===$revision,'La revisión cambió; vuelve a cargarla.');
        $snapshot=$this->decode($r['snapshot']);
        $esAjuste=isset($snapshot['propuesta'])||isset($snapshot['correccion_fiscal']);
        if ($esAjuste&&!$devolver) {
            $base=$p['registro'];
            $this->exigir($base['estado']!=='anulada'
                &&(int)$base['revision']===(int)$r['revision_prefactura']
                &&hash_equals($base['huella'],$r['huella_prefactura'])
                &&(int)($p['vinculo']['factura_id']??0)===(int)$r['factura_id'],
                'La prefactura vinculada cambió. Actualiza el expediente antes de aprobar.');
        }
        if (!($esAjuste&&$devolver)&&_factura_revision::disponible($this->link)) {
            (new _factura_revision($this->link,$this->usuarioId))->exigir_captura_vigente($r);
        }
        return $r;
    }
    public function resolver(int $solicitudId,string $etapa,string $decision,string $observacion,int $revision,string $storageRoot=''):array
    {
        $etapa=_prefactura_validacion_reglas::codigo($etapa);$this->exigir(in_array($decision,['aprobar','devolver'],true),'Selecciona aprobar o devolver.',422);$observacion=_prefactura_validacion_reglas::texto($observacion,500,$decision==='devolver');
        return $this->tx(function()use($solicitudId,$etapa,$decision,$observacion,$revision,$storageRoot){$this->acceso()->exigir('validar_prefactura');$this->acceso()->exigir('consulta_validacion');$this->politica(true);$r=$this->bloquear_solicitud($solicitudId,$revision,$decision==='devolver');$this->exigir($r['estado']==='en_revision','Esta solicitud ya no admite decisiones.');$dto=$this->detalle_interno($r);$e=array_values(array_filter($dto['etapas'],static fn($e)=>$e['codigo']===$etapa));$this->exigir(count($e)===1&&$e[0]['puede_resolver'],'La etapa está bloqueada, ya fue resuelta o no estás autorizado.',403);
            if($decision==='aprobar'){
                if ($dto['correccion_fiscal'] !== null) {
                    $revisado = _factura_correccion::datos($r);
                    $actual = (new _factura_correccion($this->link, $this->usuarioId))->captura(
                        (int)$r['factura_id'], $revisado['motivo_id'], $revisado['uuid_sustitucion']);
                    $this->exigir($revisado === $actual, 'El contexto fiscal cambió. Envía la corrección a una nueva revisión.');
                }
                $this->exigir($e[0]['evidencia']['faltantes']===0,'Adjunta los documentos requeridos de esta etapa antes de aprobar.',422);
                if($e[0]['evidencia']['actuales']>0){
                    $almacen=$this->almacen_evidencias($storageRoot);
                    foreach((new _prefactura_evidencia($this->link))->activos($solicitudId)as$archivo)if($archivo['etapa']===$etapa)$this->integridad_evidencia($almacen,$archivo);
                }
            }
            $this->sql('INSERT INTO fc_prefactura_validacion_decision(solicitud_id,etapa,usuario_id,decision,observacion) VALUES(?,?,?,?,?)',[$solicitudId,$etapa,$this->usuarioId,$decision,$observacion]);$dto=$this->detalle_interno($r);$estado='aprobada';foreach($dto['etapas']as$e){if($e['estado']==='devuelta'){$estado='devuelta';break;}if($e['obligatoria']&&$e['estado']!=='aprobada')$estado='en_revision';}
            $snapshot=$this->decode($r['snapshot']);
            if ($estado==='aprobada'&&isset($snapshot['propuesta'])) {
                (new _factura_revision($this->link,$this->usuarioId))->aplicar_propuesta($r,$snapshot);
                $datos=['factura_id'=>(int)$r['factura_id']];
                if (isset($snapshot['propuesta']['reenvio_de'])) {
                    $datos['reenvio_de']=$snapshot['propuesta']['reenvio_de'];
                    $this->evento($solicitudId,'factura_reenvio_original_aprobado',$datos);
                } else {
                    $this->evento($solicitudId,'factura_propuesta_aplicada',$datos);
                }
            }
            $this->sql('UPDATE fc_prefactura_validacion_solicitud SET estado=?,revision=revision+1 WHERE id=? AND revision=?',[$estado,$solicitudId,$revision]);
            $this->evento($solicitudId,'decision',['etapa'=>$etapa,'decision'=>$decision,'observacion'=>$observacion,'estado'=>$estado]);
            if ($estado==='devuelta') {
                $this->registrar_aviso($solicitudId,$snapshot,'devolucion',[(int)$r['solicitante_id']]);
            }
            return $this->detalle_interno($this->solicitud($solicitudId));});
    }
    private function almacen_evidencias(string $storageRoot): _prefactura_evidencia_archivo
    {
        $almacen=$this->crearAlmacen?($this->crearAlmacen)($storageRoot):new _prefactura_evidencia_archivo($storageRoot);
        if(!$almacen instanceof _prefactura_evidencia_archivo)throw new RuntimeException('El almacén de evidencias no es válido.');
        return $almacen;
    }
    private function tx_evidencias(callable $operacion):array
    {
        $almacen=null;
        $creados=[];
        $cuerpoCompletado=false;
        $rollbackConfirmado=false;
        try {
            return $this->tx(function()use($operacion,&$almacen,&$creados,&$cuerpoCompletado):array {
                $resultado=$operacion($almacen,$creados);
                $cuerpoCompletado=true;
                return $resultado;
            },static function()use(&$rollbackConfirmado):void{$rollbackConfirmado=true;});
        } catch (Throwable $error) {
            // Una respuesta perdida de COMMIT puede haber confirmado metadatos. Nunca borrar sus bytes.
            if ($almacen && $rollbackConfirmado && !$cuerpoCompletado) {
                foreach ($creados as $clave) {
                    $almacen->compensar($clave);
                }
            } elseif ($creados!==[]) {
                error_log('Prefactura: archivos privados conservados para conciliación tras confirmación incierta.');
            }
            throw $error;
        }
    }
    private function codigo_evidencia(mixed $documentoCodigo,array $regla):?string
    {
        $codigo=$documentoCodigo===null || $documentoCodigo==='' ? null : _prefactura_validacion_reglas::codigo($documentoCodigo);
        $documentos=$regla['documentos']??[];
        $this->exigir($documentos===[] ? $codigo===null : in_array($codigo,array_column($documentos,'codigo'),true),
            'Selecciona uno de los tipos de documento configurados para esta etapa.',422);
        $this->exigir($codigo===null || _prefactura_evidencia::clasificacion_disponible($this->link),
            'La clasificación de documentos todavía no está habilitada.');
        return $codigo;
    }
    private function registrar_evidencias_envio(
        int $solicitudId,array $config,string $tipo,array $evidencias,string $storageRoot,
        ?_prefactura_evidencia_archivo &$almacen,array &$creados
    ):void {
        $this->exigir(array_is_list($evidencias) && count($evidencias)<=_prefactura_evidencia_archivo::MAX_ARCHIVOS,
            'Cada envío admite hasta veinte evidencias.',422);
        $etapas=array_column(_prefactura_validacion_reglas::etapas_carga($config,$tipo),null,'codigo');
        $porEtapa=[];
        $hashes=[];
        $bytes=0;
        foreach ($evidencias as $evidencia) {
            $this->exigir(is_array($evidencia) && is_array($evidencia['archivo']??null),'Revisa los archivos seleccionados.',422);
            $etapa=_prefactura_validacion_reglas::codigo($evidencia['etapa']??null);
            $this->exigir(isset($etapas[$etapa]),'La etapa no permite adjuntos desde el envío. Revisa el proceso aplicable.',422);
            $codigo=$this->codigo_evidencia($evidencia['documento_codigo']??null,$etapas[$etapa]['evidencia']);
            $almacen??=$this->almacen_evidencias($storageRoot);
            $archivo=$almacen->validar($evidencia['archivo']);
            $bytes+=$archivo['tamano'];
            $this->exigir($bytes<=_prefactura_evidencia_archivo::MAX_BYTES_LOTE,'Cada envío admite hasta 50 MB en total.',422);
            $this->exigir(!isset($hashes[$etapa][$archivo['sha256']]),'Este archivo ya está adjunto en la etapa. No se cuentan duplicados.',422);
            $hashes[$etapa][$archivo['sha256']]=true;
            $porEtapa[$etapa][]=['archivo'=>$archivo,'documento_codigo'=>$codigo];
        }
        foreach ($etapas as $etapa=>$regla) {
            if (_prefactura_validacion_reglas::carga_evidencia($regla,$tipo)!=='solicitante') {
                continue;
            }
            $seleccionados=$porEtapa[$etapa]??[];
            $documentos=$regla['evidencia']['documentos']??[];
            $codigos=array_column($seleccionados,'documento_codigo');
            foreach ($documentos as $documento) {
                $this->exigir(!$documento['obligatorio'] || in_array($documento['codigo'],$codigos,true),
                    'Adjunta «'.$documento['nombre'].'» para «'.$regla['nombre'].'» antes de enviar.',422);
            }
            $this->exigir($documentos!==[] || count($seleccionados)>=$regla['evidencia']['minimo'],
                'Completa los archivos requeridos para «'.$regla['nombre'].'» antes de enviar.',422);
        }
        if ($porEtapa===[]) {
            return;
        }
        $repositorio=new _prefactura_evidencia($this->link);
        $this->exigir($repositorio->disponible(),'El almacén de evidencias no está habilitado.');
        foreach ($porEtapa as $etapa=>$archivos) {
            $ids=[];
            foreach ($archivos as $evidencia) {
                $archivo=$evidencia['archivo'];
                $clave=$almacen->guardar($archivo);
                $creados[]=$clave;
                $ids[]=$repositorio->agregar($solicitudId,$etapa,$this->usuarioId,$archivo,$clave,$evidencia['documento_codigo']);
            }
            $this->evento($solicitudId,'evidencias_adjuntas',['etapa'=>$etapa,'evidencia_ids'=>$ids,
                'cantidad'=>count($ids),'origen'=>'envío a revisión']);
        }
    }
    private function etapa_evidencias(array $r,string $etapa): array
    {
        $dto=$this->detalle_interno($r);$filas=array_values(array_filter($dto['etapas'],static fn($e)=>$e['codigo']===$etapa));
        $this->exigir(count($filas)===1&&$filas[0]['puede_resolver']&&$filas[0]['decisiones']===[],'Esta etapa no permite modificar evidencias o no estás autorizado.',403);
        $this->exigir(_prefactura_validacion_reglas::carga_evidencia($filas[0],$r['tipo_documento'])!=='solicitante',
            'Los respaldos de esta etapa sólo pueden adjuntarse al enviar el documento.',403);
        $this->exigir($filas[0]['evidencia']['disponible'],'El almacén de evidencias no está habilitado en esta interfaz.');
        return $filas[0];
    }
    public function adjuntar_evidencias(int $solicitudId,string $etapa,array $archivos,int $revision,string $storageRoot,?string $documentoCodigo=null): array
    {
        $etapa=_prefactura_validacion_reglas::codigo($etapa);
        $this->exigir(array_is_list($archivos)&&count($archivos)>0&&count($archivos)<=_prefactura_evidencia_archivo::MAX_ARCHIVOS,'Selecciona entre uno y veinte archivos.',422);
        return $this->tx_evidencias(function(?_prefactura_evidencia_archivo &$almacen,array &$creados)use($solicitudId,$etapa,$archivos,$revision,$storageRoot,$documentoCodigo){
            $this->acceso()->exigir('validar_prefactura');$this->acceso()->exigir('consulta_validacion');$this->politica(true);$r=$this->bloquear_solicitud($solicitudId,$revision);$e=$this->etapa_evidencias($r,$etapa);
            $codigo=$this->codigo_evidencia($documentoCodigo,$e['evidencia']);
            $almacen=$this->almacen_evidencias($storageRoot);$repositorio=new _prefactura_evidencia($this->link);$actuales=$repositorio->activos($solicitudId);$hashes=[];
            foreach($actuales as$a)if($a['etapa']===$etapa)$hashes[$a['sha256']]=true;
            $nuevos=[];$bytes=0;
            foreach($archivos as$archivo){$this->exigir(is_array($archivo),'Revisa los archivos seleccionados.',422);$validado=$almacen->validar($archivo);$bytes+=$validado['tamano'];$this->exigir($bytes<=_prefactura_evidencia_archivo::MAX_BYTES_LOTE,'Cada envío admite hasta 50 MB en total.',422);$this->exigir(!isset($hashes[$validado['sha256']]),'Este archivo ya está adjunto en la etapa. No se cuentan duplicados.',422);$hashes[$validado['sha256']]=true;$nuevos[]=$validado;}
            $this->exigir($e['evidencia']['actuales']+count($nuevos)<=_prefactura_evidencia_archivo::MAX_ARCHIVOS,'Cada etapa admite hasta veinte evidencias activas.',422);
            $ids=[];
            foreach($nuevos as$validado){$clave=$almacen->guardar($validado);$creados[]=$clave;$ids[]=$repositorio->agregar($solicitudId,$etapa,$this->usuarioId,$validado,$clave,$codigo);}
            $this->sql('UPDATE fc_prefactura_validacion_solicitud SET revision=revision+1 WHERE id=? AND revision=?',[$solicitudId,$revision]);$this->evento($solicitudId,'evidencias_adjuntas',['etapa'=>$etapa,'evidencia_ids'=>$ids,'cantidad'=>count($ids),'documento_codigo'=>$codigo]);
            return $this->detalle_interno($this->solicitud($solicitudId));
        });
    }
    public function retirar_evidencia(int $solicitudId,int $evidenciaId,int $revision,string $storageRoot): array
    {
        return $this->tx(function()use($solicitudId,$evidenciaId,$revision,$storageRoot){
            $this->acceso()->exigir('validar_prefactura');$this->acceso()->exigir('consulta_validacion');$this->politica(true);$r=$this->bloquear_solicitud($solicitudId,$revision);
            $repositorio=new _prefactura_evidencia($this->link);$this->exigir($repositorio->disponible(),'El almacén de evidencias no está habilitado.');$archivo=$repositorio->obtener($solicitudId,$evidenciaId);$this->etapa_evidencias($r,$archivo['etapa']);
            $repositorio->retirar($solicitudId,$evidenciaId);$this->sql('UPDATE fc_prefactura_validacion_solicitud SET revision=revision+1 WHERE id=? AND revision=?',[$solicitudId,$revision]);$this->evento($solicitudId,'evidencia_retirada',['etapa'=>$archivo['etapa'],'evidencia_id'=>$evidenciaId]);
            return $this->detalle_interno($this->solicitud($solicitudId));
        });
    }
    private function integridad_evidencia(_prefactura_evidencia_archivo $almacen,array $archivo): string
    {
        $ruta=$almacen->ruta($archivo['clave']);
        $this->exigir(filesize($ruta)===(int)$archivo['tamano']&&hash_equals($archivo['sha256'],(string)hash_file('sha256',$ruta)),'No se pudo verificar la integridad de la evidencia.');return $ruta;
    }
    public function descargar_evidencia(int $solicitudId,int $evidenciaId,string $storageRoot): array
    {
        $this->detalle($solicitudId);$repositorio=new _prefactura_evidencia($this->link);$this->exigir($repositorio->disponible(),'El almacén de evidencias no está habilitado.');$archivo=$repositorio->obtener($solicitudId,$evidenciaId);$almacen=$this->almacen_evidencias($storageRoot);$ruta=$this->integridad_evidencia($almacen,$archivo);
        return ['ruta'=>$ruta,'nombre'=>$archivo['nombre_original'],'mime'=>$archivo['mime'],'tamano'=>(int)$archivo['tamano'],'sha256'=>$archivo['sha256']];
    }
    public function exceptuar(int $solicitudId,string $motivo,int $revision):array
    {
        $motivo=_prefactura_validacion_reglas::texto($motivo,500);$this->exigir(mb_strlen($motivo,'UTF-8')>=20,'Explica el motivo con al menos veinte caracteres.',422);
        return $this->tx(function()use($solicitudId,$motivo,$revision){$this->acceso()->exigir('validacion_excepcion');$p=$this->politica(true);$this->exigir($p['permitir_excepciones'],'La política no permite excepciones.',403);$r=$this->bloquear_solicitud($solicitudId,$revision);$snapshot=$this->decode($r['snapshot']);$this->exigir(!isset($snapshot['propuesta']),'Las propuestas de ajuste requieren las decisiones de sus revisores.',403);$this->exigir(!isset($snapshot['correccion_fiscal']),'Las correcciones fiscales requieren las decisiones de sus revisores.',403);$this->exigir(in_array($r['estado'],['en_revision','devuelta'],true),'La solicitud no admite una excepción.');$this->sql("UPDATE fc_prefactura_validacion_solicitud SET estado='exceptuada',revision=revision+1 WHERE id=? AND revision=?",[$solicitudId,$revision]);$this->evento($solicitudId,'exceptuada',['motivo'=>$motivo,'estado_anterior'=>$r['estado']]);return $this->detalle_interno($this->solicitud($solicitudId));});
    }
    private function motores_acl():void
    {
        $tablas=['adm_usuario','adm_grupo','adm_accion_grupo','adm_accion','adm_seccion','adm_menu'];
        $q=$this->sql('SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('.implode(',',array_fill(0,count($tablas),'?')).')',$tablas);
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);$this->exigir(count($rows)===count($tablas),'El catálogo de permisos está incompleto.');
        foreach($rows as$r)$this->exigir(strcasecmp($r['ENGINE'],'InnoDB')===0,'Los permisos de validación requieren tablas transaccionales.');
    }
    public function bloquear_operacion_documento():void
    {
        if(!self::disponible($this->link))return;
        $this->transaccion_externa();$this->politica(true);
    }
    private function transaccion_externa():void
    {$this->exigir($this->link->inTransaction(),'Esta comprobación necesita la transacción del documento.');}
    public function invalidar_por_cambio(int $pfId,int $usuarioId):void
    {
        if(!self::disponible($this->link))return;$this->transaccion_externa();$this->politica(true);
        $rows=$this->sql("SELECT id,estado,huella_prefactura,revision_prefactura FROM fc_prefactura_validacion_solicitud WHERE prefactura_id=? AND estado IN ('en_revision','devuelta','aprobada','exceptuada') ORDER BY id FOR UPDATE",[$pfId])->fetchAll(PDO::FETCH_ASSOC);
        foreach($rows as$r){$this->sql("UPDATE fc_prefactura_validacion_solicitud SET estado='invalidada',revision=revision+1 WHERE id=?",[$r['id']]);$this->evento((int)$r['id'],'invalidada_por_cambio',['estado_anterior'=>$r['estado'],'huella_anterior'=>$r['huella_prefactura'],'revision_prefactura_anterior'=>(int)$r['revision_prefactura']],$usuarioId);}
    }
    private function vigente(array $r,array $p,array $politica):array
    {
        $s=$this->decode($r['snapshot']);_bloqueo_revision_emision::exigir($r['estado']==='aprobada'||($r['estado']==='exceptuada'&&$politica['permitir_excepciones']),'El documento necesita una validación vigente.');
        _bloqueo_revision_emision::exigir(hash_equals($r['huella_prefactura'],$p['registro']['huella']),'La prefactura cambió después de la revisión.');
        $revision=(int)$p['registro']['revision'];if($p['vinculo']&&$r['tipo_documento']==='prefactura')$revision=(int)$p['vinculo']['revision_prefactura'];
        _bloqueo_revision_emision::exigir($revision===(int)$r['revision_prefactura'],'La revisión aprobada no corresponde a la versión del documento.');
        return $s;
    }
    public function exigir_creacion(array $prefactura):void
    {
        if(!self::disponible($this->link))return;$this->transaccion_externa();$politica=$this->politica(true);$p=$this->datos_pf((int)$prefactura['id']);$r=$this->ultima((int)$prefactura['id'],true);
        $identidad=(new _prefactura_validacion_documento($this->link))->identidad($p['captura']['cabecera']);$proceso=$r?$this->decode($r['snapshot'])['proceso']:$this->seleccion($p['captura'],$identidad);
        if(($proceso['config']['modo']??'')!=='bloquear_creacion')return;$this->exigir($r!==null,'Envía la prefactura a validación antes de crear una factura.');$s=$this->vigente($r,$p,$politica);$this->exigir($s['identidad']===$identidad,'Los datos fiscales actuales difieren de los revisados.');
    }
    /** Sella el vínculo documental sin cambiar decisiones ni la captura histórica aprobada. */
    public function registrar_conversion(int $pfId,int $facturaId):void
    {
        if(!self::disponible($this->link))return;$this->transaccion_externa();$politica=$this->politica(true);$p=$this->datos_pf($pfId);$r=$this->ultima($pfId,true);
        if(!$r||!in_array($r['estado'],['aprobada','exceptuada'],true))return;
        if($r['estado']==='exceptuada'&&!$politica['permitir_excepciones'])return;
        if(!hash_equals($r['huella_prefactura'],$p['registro']['huella']))return;
        $this->exigir($p['vinculo']&&(int)$p['vinculo']['factura_id']===$facturaId,'El vínculo con la factura no coincide.');$fc=(new _prefactura_validacion_documento($this->link))->factura($facturaId);
        $s=$this->decode($r['snapshot']);if($s['identidad']!==$fc['identidad']){$this->evento((int)$r['id'],'vinculo_requiere_revision',['factura_id'=>$facturaId,'motivo'=>'La identidad fiscal actual difiere de la revisada.']);return;}
        $this->sql('UPDATE fc_prefactura_validacion_solicitud SET factura_id=?,huella_factura=?,revision=revision+1 WHERE id=? AND revision=?',[$facturaId,$fc['huella'],$r['id'],$r['revision']]);$this->evento((int)$r['id'],'vinculo_aprobado',['factura_id'=>$facturaId,'huella_factura'=>$fc['huella'],'revision_prefactura'=>(int)$p['vinculo']['revision_prefactura']]);
    }
    /** No transmite al PAC. El llamador mantiene estos locks hasta finalizar su XML y confirma antes del envío. */
    public function exigir_emision(int $facturaId):bool
    {
        if(!self::disponible($this->link))return false;$this->transaccion_externa();$politica=$this->politica(true);
        $v=$this->sql('SELECT prefactura_id FROM fc_prefactura_factura WHERE factura_id=? FOR UPDATE',[$facturaId])->fetchColumn();
        if(!$v){_bloqueo_revision_emision::exigir(!$politica['exigir_prefactura'],'La política exige una prefactura validada para timbrar.');return false;}
        $p=$this->datos_pf((int)$v);_bloqueo_revision_emision::exigir($p['registro']['estado']!=='anulada','La prefactura está anulada.');$r=$this->ultima((int)$v,true);
        $doc=new _prefactura_validacion_documento($this->link);$identidad=$doc->identidad($p['captura']['cabecera']);$proceso=$r?$this->decode($r['snapshot'])['proceso']:$this->seleccion($p['captura'],$identidad);
        $revisionFactura=_factura_revision::disponible($this->link);$proteccion=false;$fc=null;
        if($revisionFactura){$fc=(new _prefactura_validacion_documento($this->link))->factura($facturaId);$proteccion=(new _factura_revision($this->link,$this->usuarioId))->exigir_emision($p,$r,$fc,$politica);}
        $restringido=$politica['exigir_prefactura']||in_array($proceso['config']['modo']??'',['bloquear_creacion','bloquear_timbrado'],true);if(!$restringido)return $proteccion;
        _bloqueo_revision_emision::exigir($r!==null,'Envía el documento a validación antes de timbrar.');$s=$this->vigente($r,$p,$politica);
        $fc??=(new _prefactura_validacion_documento($this->link))->factura($facturaId);
        _bloqueo_revision_emision::exigir($s['identidad']===$fc['identidad'],'Los datos fiscales actuales difieren de los revisados.');
        if($r['tipo_documento']==='prefactura')(new _prefactura_factura($this->link,$this->usuarioId))->comprobar_compatible($this->pf_dto($p),$facturaId);
        if($revisionFactura&&isset($s['revision_factura'])){
            _bloqueo_revision_emision::exigir((int)$r['factura_id']===$facturaId,'La revisión no corresponde a esta factura.');(new _factura_revision($this->link,$this->usuarioId))->exigir_captura_vigente($r);
        }else _bloqueo_revision_emision::exigir((int)$r['factura_id']===$facturaId&&is_string($r['huella_factura'])&&hash_equals($r['huella_factura'],$fc['huella']),'La factura cambió o no tiene una captura validada; envíala nuevamente a revisión.');
        return true;
    }
}
