<?php
declare(strict_types=1);
require_once __DIR__.'/_prefactura.php';

/** Instalación optativa del circuito comercial de validación, sin tocar facturas ni permisos anteriores. */
final class PrefacturaValidacionMigracion
{
    public const VERSION = 'prefactura-validacion-v1';
    public const ACCIONES = [
        'procesos_validacion'=>'Configurar procesos de validación',
        'enviar_validacion'=>'Enviar a validación',
        'mis_validaciones'=>'Mis validaciones',
        'consulta_validacion'=>'Revisar solicitud de validación',
        'validar_prefactura'=>'Resolver validación',
        'validacion_excepcion'=>'Autorizar excepción de validación',
    ];
    private const VISTAS = ['procesos_validacion','mis_validaciones','consulta_validacion'];
    private const SQL = __DIR__.'/sql/fc_prefactura_validacion.sql';

    public static function preparar(PDO $pdo,array $grupos=[],bool $aplicar=false,?callable $guardar=null,bool $crearAcciones=false): array
    {
        if($pdo->inTransaction()||($aplicar&&$guardar===null))throw new RuntimeException('Se requiere conexión libre y diario privado durable.');
        foreach($grupos as$id)if(!is_int($id)||$id<=0)throw new RuntimeException('Indica perfiles enteros explícitos.');
        $grupos=array_values(array_unique($grupos));
        if($aplicar&&$grupos===[])throw new RuntimeException('Indica --groups con los perfiles administradores autorizados.');
        $base=(string)$pdo->query('SELECT DATABASE()')->fetchColumn();
        if($base==='')throw new RuntimeException('Selecciona la base de la interfaz.');
        $lock='pf_validacion_'.substr(hash('sha256',$base),0,40);
        $q=$pdo->prepare('SELECT GET_LOCK(?,0)');$q->execute([$lock]);
        if((int)$q->fetchColumn()!==1)throw new RuntimeException('Otra instalación de validación está en curso.');
        try{
            PrefacturaMigracion::validarEsquema($pdo);
            foreach(['adm_accion','adm_accion_grupo','adm_grupo','adm_usuario','adm_seccion','adm_menu']as$t)self::motor($pdo,$t);
            $seccion=self::uno($pdo,"SELECT * FROM adm_seccion WHERE descripcion='fc_prefactura' AND status='activo'");
            self::uno($pdo,"SELECT * FROM adm_menu WHERE id=? AND status='activo'",[$seccion['adm_menu_id']]);
            $plantilla=self::uno($pdo,"SELECT * FROM adm_accion WHERE adm_seccion_id=? AND descripcion='modifica' AND status='activo' AND seguridad='activo'",[$seccion['id']]);
            foreach($grupos as$id)self::uno($pdo,"SELECT * FROM adm_grupo WHERE id=? AND status='activo'",[$id]);
            $tablas=self::definiciones();$existentes=[];
            foreach(array_keys($tablas)as$t)if(self::opcional($pdo,'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$t])!==null)$existentes[]=$t;
            // Permite completar únicamente tablas compatibles previamente creadas por el operador.
            foreach($existentes as$t)self::validarTabla($pdo,$t,$tablas[$t]);
            $plan=['version'=>self::VERSION,'base'=>$base,'estado'=>$aplicar?'APLICADO':'PLAN_SOLO_LECTURA',
                'tablas_pendientes'=>array_values(array_diff(array_keys($tablas),$existentes)),
                'grupos_solicitados'=>$grupos,'crear_acciones_autorizado'=>$crearAcciones,'filas_nuevas'=>[],'sql_sha256'=>hash_file('sha256',self::SQL),
                'excepcion_otorgada'=>false,'procesos_activos_creados'=>0,'facturas_modificadas'=>0];
            self::catalogo($pdo,$seccion,$plantilla,$grupos,false,$plan);
            if(!$aplicar)return$plan;
            if($plan['acciones_pendientes']!==[]&&!$crearAcciones)throw new RuntimeException('Revisa las acciones ausentes y autoriza explícitamente --create-actions; no se reconstruyen automáticamente.');
            foreach($plan['tablas_pendientes']as$t)$pdo->exec($tablas[$t]);
            self::validarEsquema($pdo);
            $pdo->beginTransaction();
            try{
                self::inicializar($pdo,$plan);
                self::catalogo($pdo,$seccion,$plantilla,$grupos,true,$plan);
                $guardar($plan);$pdo->commit();
            }catch(Throwable$error){if($pdo->inTransaction())$pdo->rollBack();throw$error;}
            return$plan;
        }finally{
            $q=$pdo->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$lock]);
            if((int)$q->fetchColumn()!==1)throw new RuntimeException('No se confirmó liberar la instalación; revisa el diario.');
        }
    }

    private static function catalogo(PDO $pdo,array $seccion,array $plantilla,array $grupos,bool $aplicar,array &$plan):void
    {
        $plan['acciones_pendientes']=[];$plan['permisos_pendientes']=[];
        foreach(self::ACCIONES as$accion=>$etiqueta){
            $a=self::opcional($pdo,'SELECT * FROM adm_accion WHERE adm_seccion_id=? AND descripcion=?',[$seccion['id'],$accion]);
            $vista=in_array($accion,self::VISTAS,true)?'activo':'inactivo';
            $visible=$accion==='mis_validaciones'?'activo':'inactivo';
            if($a!==null&&($a['status']!=='activo'||$a['seguridad']!=='activo'||$a['es_view']!==$vista||$a['visible']!==$visible))throw new RuntimeException('Acción de validación revocada o incompatible; no se reactiva.');
            if($a===null){
                if($aplicar&&!($plan['crear_acciones_autorizado']??false))throw new RuntimeException('La acción desapareció; revisa y autoriza --create-actions antes de reconstruir.');
                $codigo='fc_prefactura.'.$accion;
                if(self::filas($pdo,'SELECT id FROM adm_accion WHERE codigo=? OR codigo_bis=?',[$codigo,$codigo])!==[])throw new RuntimeException('Código de acción ocupado por otro registro.');
                $plan['acciones_pendientes'][]=$accion;
                if($aplicar){
                    $clon=$plantilla;unset($clon['id'],$clon['fecha_alta'],$clon['fecha_update']);
                    $c=['adm_seccion_id'=>$seccion['id'],'descripcion'=>$accion,'codigo'=>$codigo,'codigo_bis'=>$codigo,'alias'=>$accion,
                        'etiqueta_label'=>$etiqueta,'descripcion_select'=>$etiqueta,'titulo'=>$etiqueta,'status'=>'activo','seguridad'=>'activo',
                        'es_view'=>$vista,'visible'=>$visible,'inicio'=>'inactivo','lista'=>'inactivo','es_lista'=>'inactivo',
                        'es_modal'=>'inactivo','es_status'=>'inactivo','icono'=>'bi bi-check2-square','css'=>'info','target'=>''];
                    $a=self::nuevo($pdo,'adm_accion',array_replace($clon,array_intersect_key($c,$clon)),$plan);
                }
            }
            // La excepción es una capacidad separada: el instalador nunca la concede, ni a administradores.
            if($accion==='validacion_excepcion')continue;
            foreach($grupos as$grupo){
                $g=$a===null?null:self::opcional($pdo,'SELECT * FROM adm_accion_grupo WHERE adm_accion_id=? AND adm_grupo_id=?',[$a['id'],$grupo]);
                if($g!==null&&$g['status']!=='activo')throw new RuntimeException('Permiso de validación revocado; no se reactiva.');
                if($g!==null)continue;
                $plan['permisos_pendientes'][]=['accion'=>$accion,'grupo'=>$grupo];
                if($aplicar)self::nuevo($pdo,'adm_accion_grupo',[
                    'adm_accion_id'=>$a['id'],'adm_grupo_id'=>$grupo,'codigo'=>'pf_validacion.'.$a['id'].'.'.$grupo,
                    'descripcion'=>$etiqueta,'status'=>'activo','predeterminado'=>'inactivo',
                    'usuario_alta_id'=>$seccion['usuario_alta_id'],'usuario_update_id'=>$seccion['usuario_update_id']],$plan);
            }
        }
    }

    /** Conserva las cinco tablas y todos sus datos; revierte únicamente metadatos intactos del diario. */
    public static function revertir(PDO $pdo,array $diario):array
    {
        if($pdo->inTransaction()||($diario['version']??'')!==self::VERSION||($diario['base']??'')!==$pdo->query('SELECT DATABASE()')->fetchColumn())throw new RuntimeException('El diario no corresponde a esta base.');
        self::motor($pdo,'adm_accion');self::motor($pdo,'adm_accion_grupo');
        $pdo->beginTransaction();
        try{
            foreach(['adm_accion_grupo','adm_accion']as$tabla){
                foreach($diario['filas_nuevas'][$tabla]??[]as$id=>$fila){
                    if(!ctype_digit((string)$id)||(int)$id<=0||self::uno($pdo,'SELECT * FROM '.$tabla.' WHERE id=? FOR UPDATE',[$id])!==$fila)throw new RuntimeException('El catálogo cambió; no se revierte automáticamente.');
                    if($tabla==='adm_accion'&&self::filas($pdo,'SELECT id FROM adm_accion_grupo WHERE adm_accion_id=?',[$id])!==[])throw new RuntimeException('Existen permisos posteriores; conserva la acción.');
                    $q=$pdo->prepare('DELETE FROM '.$tabla.' WHERE id=?');$q->execute([$id]);
                }
            }
            $pdo->commit();return['estado'=>'CATALOGO_REVERTIDO','configuracion_conservada'=>true,'procesos_conservados'=>true,'solicitudes_conservadas'=>true,'prefacturas_conservadas'=>true,'facturas_modificadas'=>0];
        }catch(Throwable$error){if($pdo->inTransaction())$pdo->rollBack();throw$error;}
    }

    /** Lee solo CREATE de las cinco tablas conocidas. El INSERT del SQL nunca se reejecuta. */
    private static function definiciones():array
    {
        $sql=file_get_contents(self::SQL);
        if(!is_string($sql))throw new RuntimeException('Falta el esquema de validación.');
        preg_match_all('/CREATE TABLE (fc_prefactura_validacion_[a-z]+) \(.*?\) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;/s',$sql,$m,PREG_SET_ORDER);
        $out=[];foreach($m as$r)$out[$r[1]]=$r[0];
        if(count($m)!==5||array_keys($out)!==['fc_prefactura_validacion_config','fc_prefactura_validacion_proceso','fc_prefactura_validacion_solicitud','fc_prefactura_validacion_decision','fc_prefactura_validacion_evento'])throw new RuntimeException('Definiciones de validación incompletas o duplicadas.');
        return$out;
    }

    public static function validarEsquema(PDO $pdo):void
    {
        if((int)$pdo->query('SELECT @@foreign_key_checks')->fetchColumn()!==1)throw new RuntimeException('Las claves foráneas deben estar activas.');
        foreach(self::definiciones()as$t=>$ddl)self::validarTabla($pdo,$t,$ddl);
    }

    private static function validarTabla(PDO $pdo,string $tabla,string $ddl):void
    {
        self::motor($pdo,$tabla);
        $meta=self::uno($pdo,'SELECT TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$tabla]);
        if($meta['TABLE_COLLATION']!=='utf8mb4_unicode_ci')throw new RuntimeException('Collation de validación incompatible.');
        $esperados=[];
        foreach(explode("\n",$ddl)as$linea){
            if(!preg_match('/^ ([a-z_]+) (TINYINT|BIGINT|INT|VARCHAR\(\d+\)|CHAR\(\d+\)|LONGTEXT|TIMESTAMP)( UNSIGNED)? (.+?)(?:,)?$/D',$linea,$m))continue;
            $resto=rtrim($m[4],',');$default=null;
            if(preg_match("/\\bDEFAULT ('[^']*'|[^ ,]+)/",$resto,$d))$default=self::valorDefault($d[1]);
            $esperados[$m[1]]=['tipo'=>strtolower($m[2].($m[3]??'')),'nullable'=>!str_contains($resto,'NOT NULL')&&!str_contains($resto,'PRIMARY KEY'),
                'default'=>$default,'auto'=>str_contains($resto,'AUTO_INCREMENT'),'update'=>str_contains($resto,'ON UPDATE CURRENT_TIMESTAMP')];
        }
        if($esperados===[])throw new RuntimeException('No se pudo comprobar el esquema esperado.');
        $cols=self::filas($pdo,'SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLLATION_NAME,COLUMN_DEFAULT,EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION',[$tabla]);
        if(array_column($cols,'COLUMN_NAME')!==array_keys($esperados))throw new RuntimeException('Columnas incompatibles: '.$tabla);
        foreach($cols as$c){
            $e=$esperados[$c['COLUMN_NAME']];$tipo=preg_replace('/\b(tinyint|bigint|int)\(\d+\)/','$1',strtolower($c['COLUMN_TYPE']));
            $extra=strtolower($c['EXTRA']);
            if($tipo!==$e['tipo']||($c['IS_NULLABLE']==='YES')!==$e['nullable']
                ||self::valorDefault($c['COLUMN_DEFAULT'])!==$e['default']
                ||str_contains($extra,'auto_increment')!==$e['auto']
                ||str_contains($extra,'on update current_timestamp')!==$e['update'])throw new RuntimeException('Tipo/default incompatible: '.$tabla.'.'.$c['COLUMN_NAME']);
            if(preg_match('/^(?:varchar|char|longtext)/',$tipo)&&$c['COLLATION_NAME']!=='utf8mb4_unicode_ci')throw new RuntimeException('Texto incompatible: '.$tabla);
        }
        $indices=[];
        foreach(self::filas($pdo,'SHOW INDEX FROM '.$tabla)as$i)if((int)$i['Non_unique']===0&&$i['Sub_part']===null)$indices[$i['Key_name']][(int)$i['Seq_in_index']]=$i['Column_name'];
        if(array_values($indices['PRIMARY']??[])!==['id'])throw new RuntimeException('Falta PK de validación.');
        $unique=match($tabla){'fc_prefactura_validacion_proceso'=>['codigo','version'],'fc_prefactura_validacion_decision'=>['solicitud_id','etapa','usuario_id'],default=>null};
        if($unique!==null&&!in_array($unique,array_map('array_values',$indices),true))throw new RuntimeException('Falta unicidad de validación.');
        preg_match_all('/FOREIGN KEY\(([a-z_]+)\) REFERENCES ([a-z_]+)\(id\) ON DELETE RESTRICT/',$ddl,$refs,PREG_SET_ORDER);
        $fks=self::filas($pdo,'SELECT k.COLUMN_NAME,k.REFERENCED_TABLE_NAME,k.REFERENCED_COLUMN_NAME,r.DELETE_RULE FROM information_schema.KEY_COLUMN_USAGE k INNER JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA=k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME AND r.TABLE_NAME=k.TABLE_NAME WHERE k.TABLE_SCHEMA=DATABASE() AND k.TABLE_NAME=? AND k.REFERENCED_TABLE_NAME IS NOT NULL',[$tabla]);
        if(count($fks)!==count($refs))throw new RuntimeException('Relaciones incompatibles de validación.');
        foreach($refs as$r)if(count(array_filter($fks,static fn($f)=>$f['COLUMN_NAME']===$r[1]&&$f['REFERENCED_TABLE_NAME']===$r[2]&&$f['REFERENCED_COLUMN_NAME']==='id'&&in_array($f['DELETE_RULE'],['RESTRICT','NO ACTION'],true)))!==1)throw new RuntimeException('Falta relación de validación.');
        if($tabla==='fc_prefactura_validacion_config')foreach(self::filas($pdo,'SELECT * FROM '.$tabla)as$r){
            if((int)$r['id']!==1||!in_array((string)$r['exigir_prefactura'],['0','1'],true)||!in_array((string)$r['permitir_excepciones'],['0','1'],true)||(int)$r['revision']<1)throw new RuntimeException('Configuración de validación inválida.');
        }
    }

    private static function valorDefault(mixed $valor):?string
    {
        if($valor===null||strtoupper((string)$valor)==='NULL')return null;
        $valor=(string)$valor;
        if(preg_match('/^current_timestamp(?:\(\))?$/i',$valor))return'current_timestamp';
        return strlen($valor)>=2&&$valor[0]==="'"&&str_ends_with($valor,"'")?substr($valor,1,-1):$valor;
    }

    private static function inicializar(PDO $pdo,array &$plan):void
    {
        $tabla='fc_prefactura_validacion_config';
        $r=self::opcional($pdo,'SELECT * FROM '.$tabla.' WHERE id=1 FOR UPDATE');
        $plan['configuracion_inicial_creada']=$r===null;
        if($r===null)$pdo->exec('INSERT INTO '.$tabla.' (id,exigir_prefactura,permitir_excepciones,revision,usuario_update_id) VALUES (1,0,0,1,0)');
    }

    private static function motor(PDO $pdo,string $tabla):void
    {
        $m=self::uno($pdo,'SELECT ENGINE,TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$tabla]);
        if(strtolower($m['ENGINE'])!=='innodb'||$m['TABLE_TYPE']!=='BASE TABLE')throw new RuntimeException('Se requiere tabla InnoDB: '.$tabla);
    }
    private static function filas(PDO $pdo,string $sql,array $args=[]):array
    {$q=$pdo->prepare($sql);$q->execute($args);return$q->fetchAll(PDO::FETCH_ASSOC);}
    private static function opcional(PDO $pdo,string $sql,array $args=[]):?array
    {$r=self::filas($pdo,$sql,$args);if(count($r)>1)throw new RuntimeException('Duplicados en el catálogo.');return$r[0]??null;}
    private static function uno(PDO $pdo,string $sql,array $args=[]):array
    {return self::opcional($pdo,$sql,$args)??throw new RuntimeException('Falta una referencia de validación.');}
    private static function nuevo(PDO $pdo,string $tabla,array $datos,array &$plan):array
    {
        $q=$pdo->prepare('INSERT INTO '.$tabla.' (`'.implode('`,`',array_keys($datos)).'`) VALUES ('.implode(',',array_fill(0,count($datos),'?')).')');
        $q->execute(array_values($datos));$id=(int)$pdo->lastInsertId();$fila=self::uno($pdo,'SELECT * FROM '.$tabla.' WHERE id=?',[$id]);
        $plan['filas_nuevas'][$tabla][$id]=$fila;return$fila;
    }
}
