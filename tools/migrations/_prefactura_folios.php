<?php
declare(strict_types=1);
require_once __DIR__.'/_prefactura.php';

/** Migración optativa de numeración. La reversa jamás elimina configuración ni prefacturas. */
final class PrefacturaFoliosMigracion
{
    public const VERSION = 'prefactura-folios-v1';
    private const TABLA = 'fc_prefactura_folio_config';
    public static function preparar(PDO $pdo,array $grupos=[],bool $aplicar=false,?callable $guardar=null,bool $crearAccion=false): array
    {
        if($pdo->inTransaction()||($aplicar&&$guardar===null))throw new RuntimeException('Se requiere conexión libre y diario durable.');
        foreach($grupos as$id)if(!is_int($id)||$id<=0)throw new RuntimeException('Perfiles explícitos inválidos.');
        $grupos=array_values(array_unique($grupos));
        if($aplicar&&$grupos===[])throw new RuntimeException('Indica --groups con los perfiles autorizados.');
        $base=(string)$pdo->query('SELECT DATABASE()')->fetchColumn();if($base==='')throw new RuntimeException('Selecciona la base.');
        $lock='pf_folios_'.substr(hash('sha256',$base),0,40);
        $q=$pdo->prepare('SELECT GET_LOCK(?,0)');$q->execute([$lock]);if((int)$q->fetchColumn()!==1)throw new RuntimeException('Otra migración de folios está en curso.');
        try {
            PrefacturaMigracion::validarEsquema($pdo);
            foreach(['adm_accion','adm_accion_grupo','adm_grupo','adm_seccion','adm_menu']as$t)self::motor($pdo,$t);
            $s=self::uno($pdo,"SELECT * FROM adm_seccion WHERE descripcion='fc_prefactura' AND status='activo'");
            self::uno($pdo,"SELECT * FROM adm_menu WHERE id=? AND status='activo'",[$s['adm_menu_id']]);
            $plantilla=self::uno($pdo,"SELECT * FROM adm_accion WHERE adm_seccion_id=? AND descripcion='modifica' AND status='activo' AND seguridad='activo'",[$s['id']]);
            foreach($grupos as$id)self::uno($pdo,"SELECT * FROM adm_grupo WHERE id=? AND status='activo'",[$id]);
            $existe=self::opcional($pdo,'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[self::TABLA])!==null;
            if($existe)self::validarEsquema($pdo);
            $plan=['version'=>self::VERSION,'base'=>$base,'estado'=>$aplicar?'APLICADO':'PLAN_SOLO_LECTURA','crear_tabla'=>!$existe,
                'grupos_solicitados'=>$grupos,'filas_nuevas'=>[],'sql_sha256'=>hash_file('sha256',__DIR__.'/sql/fc_prefactura_folio_config.sql'),
                'folios_anteriores_modificados'=>0,'facturas_modificadas'=>0];
            self::catalogo($pdo,$s,$plantilla,$grupos,false,$plan);
            if(!$aplicar)return $plan;
            if($plan['crear_accion']&&!$crearAccion)throw new RuntimeException('Falta configurar_folios; revisa el plan y autoriza explícitamente --create-action.');
            if(!$existe)$pdo->exec(file_get_contents(__DIR__.'/sql/fc_prefactura_folio_config.sql'));
            self::validarEsquema($pdo);
            $pdo->beginTransaction();
            try {
                // Serializa instalación y cálculo inicial; nunca reescribe un contador configurado.
                $actual=self::opcional($pdo,'SELECT * FROM '.self::TABLA.' WHERE id=1 FOR UPDATE');
                if($actual===null){
                    $max=(int)$pdo->query("SELECT COALESCE(MAX(CAST(SUBSTRING(codigo,4) AS UNSIGNED)),0) FROM fc_prefactura WHERE LEFT(codigo,3)='PF-' AND SUBSTRING(codigo,4) REGEXP '^[0-9]{1,9}$'")->fetchColumn();
                    $q=$pdo->prepare('INSERT INTO '.self::TABLA.' (id,prefijo,siguiente,revision) VALUES (1,?,?,1)');$q->execute(['PF-',$max+1]);
                    $plan['configuracion_inicial_creada']=true;
                }else $plan['configuracion_inicial_creada']=false;
                self::catalogo($pdo,$s,$plantilla,$grupos,true,$plan);
                $guardar($plan);$pdo->commit();
            }catch(Throwable$e){if($pdo->inTransaction())$pdo->rollBack();throw$e;}
            return$plan;
        }finally{$q=$pdo->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$lock]);if((int)$q->fetchColumn()!==1)throw new RuntimeException('No se confirmó liberar la instalación; revisa diario.');}
    }
    private static function catalogo(PDO$p,array$s,array$plantilla,array$grupos,bool$aplicar,array&$plan):void
    {
        $a=self::opcional($p,"SELECT * FROM adm_accion WHERE adm_seccion_id=? AND descripcion='configurar_folios'",[$s['id']]);
        $plan['crear_accion']=$a===null;$plan['permisos_pendientes']=[];
        if($a===null&&self::filas($p,"SELECT id FROM adm_accion WHERE codigo='fc_prefactura.configurar_folios' OR codigo_bis='fc_prefactura.configurar_folios'")!==[])throw new RuntimeException('Código de acción ocupado en otro registro.');
        if($a!==null&&($a['status']!=='activo'||$a['seguridad']!=='activo'||$a['es_view']!=='activo'||$a['visible']!=='inactivo'))throw new RuntimeException('Acción revocada o incompatible; no se reactiva.');
        if($a===null&&$aplicar){
            unset($plantilla['id'],$plantilla['fecha_alta'],$plantilla['fecha_update']);
            $c=['adm_seccion_id'=>$s['id'],'descripcion'=>'configurar_folios','codigo'=>'fc_prefactura.configurar_folios','codigo_bis'=>'fc_prefactura.configurar_folios','alias'=>'configurar_folios','etiqueta_label'=>'Configurar folios','descripcion_select'=>'Configurar folios','titulo'=>'Configurar folios','status'=>'activo','seguridad'=>'activo','es_view'=>'activo','visible'=>'inactivo','inicio'=>'inactivo','lista'=>'inactivo','es_lista'=>'inactivo','es_modal'=>'inactivo','es_status'=>'inactivo','icono'=>'bi bi-123','css'=>'info','target'=>''];
            $a=self::nuevo($p,'adm_accion',array_replace($plantilla,array_intersect_key($c,$plantilla)),$plan);
        }
        foreach($grupos as$grupo){
            $g=$a===null?null:self::opcional($p,'SELECT * FROM adm_accion_grupo WHERE adm_accion_id=? AND adm_grupo_id=?',[$a['id'],$grupo]);
            if($g!==null&&$g['status']!=='activo')throw new RuntimeException('Permiso revocado; no se reactiva.');
            if($g!==null)continue;
            $plan['permisos_pendientes'][]=$grupo;
            if($aplicar)self::nuevo($p,'adm_accion_grupo',['adm_accion_id'=>$a['id'],'adm_grupo_id'=>$grupo,'codigo'=>'pf_folios.'.$a['id'].'.'.$grupo,'descripcion'=>'Configurar folios','status'=>'activo','predeterminado'=>'inactivo','usuario_alta_id'=>$s['usuario_alta_id'],'usuario_update_id'=>$s['usuario_update_id']],$plan);
        }
    }
    public static function validarEsquema(PDO$p):void
    {
        self::motor($p,self::TABLA);
        $cols=self::filas($p,'SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLLATION_NAME,COLUMN_DEFAULT,EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION',[self::TABLA]);
        $tipos=['id'=>'tinyint','prefijo'=>'varchar(12)','siguiente'=>'bigint unsigned','revision'=>'bigint unsigned','usuario_update_id'=>'bigint','fecha_update'=>'timestamp'];
        if(array_column($cols,'COLUMN_NAME')!==array_keys($tipos))throw new RuntimeException('Columnas de folios incompatibles.');
        foreach($cols as$c){$tipo=preg_replace('/\b(tinyint|bigint)\(\d+\)/','$1',strtolower($c['COLUMN_TYPE']));if($tipo!==$tipos[$c['COLUMN_NAME']]||$c['IS_NULLABLE']!==($c['COLUMN_NAME']==='usuario_update_id'?'YES':'NO'))throw new RuntimeException('Tipos de folios incompatibles.');if($c['COLUMN_NAME']==='prefijo'&&$c['COLLATION_NAME']!=='ascii_bin')throw new RuntimeException('Prefijo requiere ascii_bin.');if($c['COLUMN_NAME']==='revision'&&(string)$c['COLUMN_DEFAULT']!=='1')throw new RuntimeException('Default revision incompatible.');if($c['COLUMN_NAME']==='fecha_update'&&(!preg_match('/^current_timestamp(?:\(\))?$/i',(string)$c['COLUMN_DEFAULT'])||!str_contains(strtolower($c['EXTRA']),'on update current_timestamp')))throw new RuntimeException('Timestamp incompatible.');}
        $pk=self::filas($p,'SHOW INDEX FROM '.self::TABLA." WHERE Key_name='PRIMARY'");if(array_column($pk,'Column_name')!==['id'])throw new RuntimeException('Singleton requiere PK id.');
        $checks=self::filas($p,'SELECT c.CHECK_CLAUSE,tc.* FROM information_schema.CHECK_CONSTRAINTS c INNER JOIN information_schema.TABLE_CONSTRAINTS tc ON tc.CONSTRAINT_SCHEMA=c.CONSTRAINT_SCHEMA AND tc.CONSTRAINT_NAME=c.CONSTRAINT_NAME WHERE tc.TABLE_SCHEMA=DATABASE() AND tc.TABLE_NAME=? AND tc.CONSTRAINT_TYPE=\'CHECK\'',[self::TABLA]);
        $normal=[];foreach($checks as$c){if(isset($c['ENFORCED'])&&$c['ENFORCED']!=='YES')throw new RuntimeException('CHECK no habilitado.');$normal[]=preg_replace('/[`\s()]/','',strtolower($c['CHECK_CLAUSE']));}
        foreach(['id=1','siguiente>=1andsiguiente<=1000000000','revision>=1']as$r)if(!in_array($r,$normal,true))throw new RuntimeException('Falta CHECK de folios.');
        $off=$p->query("SHOW SESSION VARIABLES LIKE 'check_constraint_checks'")->fetch(PDO::FETCH_NUM);if($off&&strtoupper((string)$off[1])!=='ON')throw new RuntimeException('CHECK desactivado.');
        foreach(self::filas($p,'SELECT * FROM '.self::TABLA)as$r)if((int)$r['id']!==1||(int)$r['siguiente']<1||(int)$r['siguiente']>1000000000||(int)$r['revision']<1||preg_match('/^[A-Z0-9][A-Z0-9_-]{0,11}$/D',$r['prefijo'])!==1)throw new RuntimeException('Configuración de folios inválida.');
    }
    public static function revertir(PDO$p,array$j):array
    {
        if($p->inTransaction()||($j['version']??'')!==self::VERSION||($j['base']??'')!==$p->query('SELECT DATABASE()')->fetchColumn())throw new RuntimeException('Diario incompatible.');
        self::motor($p,'adm_accion');self::motor($p,'adm_accion_grupo');
        $p->beginTransaction();try{foreach(['adm_accion_grupo','adm_accion']as$t)foreach($j['filas_nuevas'][$t]??[]as$id=>$r){if(self::uno($p,'SELECT * FROM '.$t.' WHERE id=? FOR UPDATE',[$id])!==$r)throw new RuntimeException('Catálogo modificado posteriormente.');if($t==='adm_accion'&&self::filas($p,'SELECT id FROM adm_accion_grupo WHERE adm_accion_id=?',[$id])!==[])throw new RuntimeException('Hay permisos posteriores.');$q=$p->prepare('DELETE FROM '.$t.' WHERE id=?');$q->execute([$id]);}$p->commit();return['estado'=>'CATALOGO_REVERTIDO','configuracion_conservada'=>true,'prefacturas_conservadas'=>true];}catch(Throwable$e){if($p->inTransaction())$p->rollBack();throw$e;}
    }
    private static function motor(PDO$p,string$t):void{$m=self::uno($p,'SELECT ENGINE,TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$t]);if(strtolower($m['ENGINE'])!=='innodb'||$m['TABLE_TYPE']!=='BASE TABLE')throw new RuntimeException('Se requiere InnoDB: '.$t);}
    private static function filas(PDO$p,string$sql,array$args=[]):array{$q=$p->prepare($sql);$q->execute($args);return$q->fetchAll(PDO::FETCH_ASSOC);}
    private static function opcional(PDO$p,string$sql,array$args=[]):?array{$r=self::filas($p,$sql,$args);if(count($r)>1)throw new RuntimeException('Duplicados en catálogo.');return$r[0]??null;}
    private static function uno(PDO$p,string$sql,array$args=[]):array{return self::opcional($p,$sql,$args)??throw new RuntimeException('Falta referencia de folios.');}
    private static function nuevo(PDO$p,string$t,array$d,array&$j):array{$q=$p->prepare('INSERT INTO '.$t.' (`'.implode('`,`',array_keys($d)).'`) VALUES ('.implode(',',array_fill(0,count($d),'?')).')');$q->execute(array_values($d));$id=(int)$p->lastInsertId();$r=self::uno($p,'SELECT * FROM '.$t.' WHERE id=?',[$id]);$j['filas_nuevas'][$t][$id]=$r;return$r;}
}
