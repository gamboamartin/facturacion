<?php
declare(strict_types=1);
require_once __DIR__.'/_prefactura_evidencia.php';

/** DDL optativo con intención durable; no altera filas históricas ni ACL. */
final class FacturaRevisionMigracion
{
    public const VERSION='factura-revision-v1';
    private const SQL=__DIR__.'/sql/fc_factura_revision.sql';
    private const TABLAS=['fc_factura_revision_config','fc_factura_revision_adenda'];
    private static function filas(PDO $p,string $sql,array $v=[]):array{$q=$p->prepare($sql);if(!$q||!$q->execute($v))throw new RuntimeException('No se pudo verificar el esquema de revisión.');return$q->fetchAll(PDO::FETCH_ASSOC);}
    public static function preparar(PDO $pdo,bool $aplicar=false,?callable $guardar=null):array
    {
        if($pdo->inTransaction()||($aplicar&&$guardar===null))throw new RuntimeException('Se requiere conexión libre y diario durable.');
        $base=(string)$pdo->query('SELECT DATABASE()')->fetchColumn();if($base==='')throw new RuntimeException('Selecciona la base de la interfaz.');
        $lock='pf_validacion_'.substr(hash('sha256',$base),0,40);$q=$pdo->prepare('SELECT GET_LOCK(?,0)');$q->execute([$lock]);if((int)$q->fetchColumn()!==1)throw new RuntimeException('Otra instalación de validaciones está en curso.');
        try{
            PrefacturaValidacionMigracion::validarEsquema($pdo);PrefacturaEvidenciaMigracion::validarEsquema($pdo);
            $existentes=array_column(self::filas($pdo,"SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('fc_factura_revision_config','fc_factura_revision_adenda')"),'TABLE_NAME');
            foreach($existentes as$t)self::validarTabla($pdo,$t);
            if(in_array(self::TABLAS[0],$existentes,true))self::validarConfiguracion($pdo);
            $sql=file_get_contents(self::SQL);if(!is_string($sql)||substr_count($sql,'CREATE TABLE ')!==2)throw new RuntimeException('Falta el SQL de revisión de facturas.');
            $faltan=array_values(array_diff(self::TABLAS,$existentes));$plan=['version'=>self::VERSION,'base'=>$base,'estado'=>'PLAN_SOLO_LECTURA','tablas_por_crear'=>$faltan,'tablas_creadas'=>[],'sql_sha256'=>hash('sha256',$sql),'permisos_modificados'=>0,'facturas_modificadas'=>0,'prefacturas_modificadas'=>0,'decisiones_modificadas'=>0];
            if(!$aplicar)return$plan;$plan['estado']='PREPARADO';$guardar($plan);
            $sentencias=array_values(array_filter(array_map('trim',explode(';',$sql))));
            foreach($sentencias as$s){
                $s=preg_replace('/^--[^\n]*(?:\n|$)/m','',$s);$s=trim($s);
                if(preg_match('/^CREATE TABLE (fc_factura_revision_config|fc_factura_revision_adenda) \(/D',$s,$m)){
                    if(!in_array($m[1],$faltan,true))continue;$pdo->exec($s);$plan['tablas_creadas'][]=$m[1];$guardar($plan);
                }elseif(str_starts_with($s,'INSERT INTO fc_factura_revision_config')){if(in_array('fc_factura_revision_config',$faltan,true))$pdo->exec($s);}
                else throw new RuntimeException('Sentencia no autorizada en la migración de revisión.');
            }
            self::validarEsquema($pdo);$plan['estado']='APLICADO';$guardar($plan);return$plan;
        }finally{$q=$pdo->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$lock]);if((int)$q->fetchColumn()!==1)throw new RuntimeException('No se confirmó liberar la instalación.');}
    }
    public static function validarEsquema(PDO $pdo):void{foreach(self::TABLAS as$t)self::validarTabla($pdo,$t);self::validarConfiguracion($pdo);}
    private static function validarConfiguracion(PDO $p):void
    {
        $r=self::filas($p,'SELECT * FROM fc_factura_revision_config');
        if(count($r)!==1||(int)$r[0]['id']!==1||!in_array($r[0]['politica_origen'],['conservar','coincidir','adenda','propuesta','propuesta_reenvio'],true)||!in_array((string)$r[0]['revisar_cambios'],['0','1'],true)||(int)$r[0]['revision']<1)throw new RuntimeException('La configuración de revisión es incompatible.');
    }
    private static function validarTabla(PDO $p,string $t):void
    {
        if((int)$p->query('SELECT @@foreign_key_checks')->fetchColumn()!==1)throw new RuntimeException('Las claves foráneas deben estar activas.');
        $m=self::filas($p,'SELECT ENGINE,TABLE_TYPE,TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$t]);
        if(count($m)!==1||strcasecmp($m[0]['ENGINE'],'InnoDB')!==0||$m[0]['TABLE_TYPE']!=='BASE TABLE'||$m[0]['TABLE_COLLATION']!=='utf8mb4_unicode_ci')throw new RuntimeException('Las tablas de revisión deben ser InnoDB y utf8mb4_unicode_ci.');
        $tipos=$t==='fc_factura_revision_config'?['id'=>'tinyint','politica_origen'=>'varchar(20)','revisar_cambios'=>'tinyint unsigned','revision'=>'int','usuario_update_id'=>'bigint','fecha_update'=>'timestamp']:
            ['id'=>'bigint','prefactura_id'=>'bigint','factura_id'=>'bigint','revision_prefactura'=>'int','huella_prefactura'=>'char(64)','huella_cobro'=>'char(64)','snapshot'=>'longtext','motivo'=>'varchar(500)','usuario_id'=>'bigint','fecha'=>'timestamp'];
        $cols=self::filas($p,'SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION',[$t]);
        if(array_column($cols,'COLUMN_NAME')!==array_keys($tipos))throw new RuntimeException('Las columnas de revisión no coinciden.');
        foreach($cols as$c){$tipo=preg_replace('/\b(bigint|tinyint|int)\(\d+\)/','$1',strtolower($c['COLUMN_TYPE']));$n=$c['COLUMN_NAME'];
            if($tipo!==$tipos[$n]||$c['IS_NULLABLE']!=='NO')throw new RuntimeException('Los tipos de revisión no coinciden.');
            $auto=$t==='fc_factura_revision_adenda'&&$n==='id';if(str_contains(strtolower($c['EXTRA']),'auto_increment')!==$auto)throw new RuntimeException('La identidad de revisión es incompatible.');
            $d=self::normalizarDefault($c['COLUMN_DEFAULT']);$expected=match($n){'politica_origen'=>'conservar','revisar_cambios','revision'=>'1','usuario_update_id'=>'0','fecha','fecha_update'=>'current_timestamp',default=>null};
            if($d!==$expected)throw new RuntimeException('Los defaults de revisión son incompatibles.');
            if(str_contains(strtolower($c['EXTRA']),'on update current_timestamp')!==($n==='fecha_update'))throw new RuntimeException('La auditoría de revisión es incompatible.');
        }
        $indexes=[];foreach(self::filas($p,'SHOW INDEX FROM '.$t)as$i){if($i['Sub_part']!==null||strtoupper($i['Index_type'])!=='BTREE')throw new RuntimeException('Índices parciales no admitidos.');$indexes[$i['Key_name']]['columnas'][(int)$i['Seq_in_index']]=$i['Column_name'];$indexes[$i['Key_name']]['unico']=(int)$i['Non_unique']===0;}
        foreach($indexes as&$i){ksort($i['columnas']);$i['columnas']=array_values($i['columnas']);}unset($i);
        $expected=['PRIMARY'=>['columnas'=>['id'],'unico'=>true]];if($t==='fc_factura_revision_adenda'){$expected['idx_fc_revision_adenda']=['columnas'=>['factura_id','id'],'unico'=>false];$expected['idx_fc_revision_adenda_pf']=['columnas'=>['prefactura_id'],'unico'=>false];}ksort($indexes);ksort($expected);if($indexes!==$expected)throw new RuntimeException('Índices de revisión incompatibles.');
        $fk=self::filas($p,'SELECT k.COLUMN_NAME,k.REFERENCED_TABLE_NAME,k.REFERENCED_COLUMN_NAME,r.DELETE_RULE,r.UPDATE_RULE FROM information_schema.KEY_COLUMN_USAGE k JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA=k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME AND r.TABLE_NAME=k.TABLE_NAME WHERE k.TABLE_SCHEMA=DATABASE() AND k.TABLE_NAME=? AND k.REFERENCED_TABLE_NAME IS NOT NULL',[$t]);
        if($t==='fc_factura_revision_config'){if($fk!==[])throw new RuntimeException('Claves inesperadas en política de revisión.');}
        elseif(count($fk)!==1||$fk[0]['COLUMN_NAME']!=='prefactura_id'||$fk[0]['REFERENCED_TABLE_NAME']!=='fc_prefactura'||$fk[0]['REFERENCED_COLUMN_NAME']!=='id'||!in_array($fk[0]['DELETE_RULE'],['RESTRICT','NO ACTION'],true)||!in_array($fk[0]['UPDATE_RULE'],['RESTRICT','NO ACTION'],true))throw new RuntimeException('La referencia histórica de adendas es incompatible.');
    }
    private static function normalizarDefault(mixed $v):?string
    {if($v===null||strtoupper((string)$v)==='NULL')return null;return strtolower(str_replace('()','',trim((string)$v,"'")));}
}
