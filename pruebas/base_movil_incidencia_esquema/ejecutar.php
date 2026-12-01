<?php
declare(strict_types=1);
/** Integración nativa en una base QA dedicada; jamás utiliza config/database.php de la aplicación. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__,2).'/tools/migrations/_esquema_base_movil_incidencia.php';
$secret=$argv[1]??getenv('QA_INCIDENCIA_SECRET');
if (!$secret || !is_file($secret)) { fwrite(STDERR,"Falta el archivo privado de conexión QA.\n");exit(2); }
$cfg=json_decode(file_get_contents($secret),true,512,JSON_THROW_ON_ERROR);
if (!is_array($cfg) || !is_string($cfg['dsn']??null)
    || !preg_match('/^mysql:(?:[^;]+;)*dbname=qa_base_movil_incidencia_20261201(?:;|$)/D',$cfg['dsn'])) {
    throw new RuntimeException('El DSN debe apuntar exclusivamente a la base QA dedicada.');
}
$pdo=new PDO($cfg['dsn'],$cfg['user'],$cfg['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);unset($cfg);
$base=$pdo->query('SELECT DATABASE()')->fetchColumn();
if ($base!=='qa_base_movil_incidencia_20261201' || (int)$pdo->query('SELECT @@skip_networking')->fetchColumn()!==1) {
    throw new RuntimeException('Se requiere la base QA dedicada y servidor sin TCP.');
}
if ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN)!==[]) { throw new RuntimeException('La base QA asignada debe estar vacía antes del ensayo.'); }
$pdo->exec("SET SESSION sql_mode='STRICT_ALL_TABLES,NO_ENGINE_SUBSTITUTION'");
$casos=[];$aserciones=0;$error=null;$terminado=false;$codigo=1;$ormFuentes=[];
function exigir(bool $ok,string $nombre):void {global $aserciones;$aserciones++;if(!$ok)throw new RuntimeException($nombre);}
function caso(string $nombre,callable $prueba):void {global $casos;$prueba();$casos[]=$nombre;}
function limpiar(PDO $p):void {
    if($p->inTransaction())$p->rollBack();
    foreach(['base_movil_incidencia','base_movil_dispositivo','adm_usuario'] as $t)$p->exec('DROP TABLE IF EXISTS `'.$t.'`');
}
function padres(PDO $p,string $tipoDisp='INT',string $tipoUser='BIGINT'):void {
    limpiar($p);
    $p->exec('CREATE TABLE base_movil_dispositivo (id '.$tipoDisp.' NOT NULL PRIMARY KEY) ENGINE=InnoDB');
    $p->exec('CREATE TABLE adm_usuario (id '.$tipoUser.' NOT NULL PRIMARY KEY) ENGINE=InnoDB');
    $p->exec('INSERT INTO base_movil_dispositivo (id) VALUES(1)');$p->exec('INSERT INTO adm_usuario (id) VALUES(1)');
}
function rechazo(callable $f,string $etiqueta):void {
    $e=null;try{$f();}catch(Throwable $x){$e=$x;}
    exigir($e instanceof RuntimeException,$etiqueta);
}
function altaMinima(PDO $p,string $diag='texto no JSON'):void {
    $q=$p->prepare("INSERT INTO base_movil_incidencia(base_movil_dispositivo_id,adm_usuario_id,tipo_incidencia,fecha_hora_dispositivo,fecha_hora_servidor,usuario_alta_id,usuario_update_id,datos_diagnostico) VALUES(1,1,'bateria',?,?,?,?,?)");
    $q->execute(['2026-12-01 12:00:00','2026-12-01 12:00:01',1,1,$diag]);
}
ob_start();
register_shutdown_function(static function()use(&$terminado,$pdo):void {
    if(!$terminado){while(ob_get_level()>0)ob_end_clean();try{limpiar($pdo);}catch(Throwable $e){}echo json_encode(['estado'=>'BLOQUEADO','motivo'=>'terminacion_inesperada_modelo','limpieza'=>$pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN)===[]]),"\n";}
});
try {
    caso('sql_solo_lectura_y_tipos_padres',function()use($pdo){padres($pdo);$a=$pdo->query('SHOW CREATE TABLE base_movil_dispositivo')->fetch(PDO::FETCH_NUM)[1];$sql=EsquemaBaseMovilIncidencia::sql($pdo);exigir(str_contains($sql,'`base_movil_dispositivo_id` INT NOT NULL'),'fk_disp_int');exigir(str_contains($sql,'`adm_usuario_id` BIGINT NOT NULL'),'fk_user_bigint');exigir($pdo->query('SHOW CREATE TABLE base_movil_dispositivo')->fetch(PDO::FETCH_NUM)[1]===$a,'padre_intacto');exigir(count($pdo->query('SHOW TABLES')->fetchAll())===2,'sql_no_crea_tabla');});
    caso('crear_tabla_vacia_y_validar',function()use($pdo){$r=EsquemaBaseMovilIncidencia::aplicar($pdo);exigir($r['creado']===true,'creada');exigir($r['sql_sha256']===hash('sha256',EsquemaBaseMovilIncidencia::sql($pdo)),'hash_sql');exigir($r['base_sha256']===hash('sha256',(string)$pdo->query('SELECT DATABASE()')->fetchColumn()),'hash_base');EsquemaBaseMovilIncidencia::validar($pdo);exigir((int)$pdo->query('SELECT COUNT(*) FROM base_movil_incidencia')->fetchColumn()===0,'vacia');});
    caso('reaplicar_preserva_filas_y_no_reclama_creacion',function()use($pdo){altaMinima($pdo);$a=$pdo->query('SELECT * FROM base_movil_incidencia')->fetchAll(PDO::FETCH_ASSOC);$ddl=$pdo->query('SHOW CREATE TABLE base_movil_incidencia')->fetch(PDO::FETCH_NUM)[1];$r=EsquemaBaseMovilIncidencia::aplicar($pdo);exigir($r['creado']===false,'no_recrea');exigir($a===$pdo->query('SELECT * FROM base_movil_incidencia')->fetchAll(PDO::FETCH_ASSOC),'filas_intactas');exigir($ddl===$pdo->query('SHOW CREATE TABLE base_movil_incidencia')->fetch(PDO::FETCH_NUM)[1],'ddl_intacto');});
    caso('tabla_preexistente_compatible_sin_ddl',function()use($pdo){padres($pdo);$pdo->exec(EsquemaBaseMovilIncidencia::sql($pdo));exigir(EsquemaBaseMovilIncidencia::aplicar($pdo)['creado']===false,'previa_no_apropiada');});
    caso('datos_diagnostico_admite_texto_y_omisiones',function()use($pdo){altaMinima($pdo,'cadena libre: no es JSON {');$r=$pdo->query('SELECT * FROM base_movil_incidencia ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);exigir($r['datos_diagnostico']==='cadena libre: no es JSON {','texto_diagnostico');exigir($r['nivel_severidad']===null&&$r['latitud']===null&&$r['longitud']===null,'opcionales_null');exigir($r['codigo']===null&&$r['descripcion']===null,'codigos_no_requeridos');});
    caso('fk_rechaza_dispositivo_inexistente',function()use($pdo){rechazo(function()use($pdo){$pdo->exec("INSERT INTO base_movil_incidencia(base_movil_dispositivo_id,adm_usuario_id,tipo_incidencia,fecha_hora_dispositivo,fecha_hora_servidor,usuario_alta_id,usuario_update_id)VALUES(99,1,'red',NOW(),NOW(),1,1)");},'fk_disp');});
    caso('fk_rechaza_usuario_inexistente',function()use($pdo){rechazo(function()use($pdo){$pdo->exec("INSERT INTO base_movil_incidencia(base_movil_dispositivo_id,adm_usuario_id,tipo_incidencia,fecha_hora_dispositivo,fecha_hora_servidor,usuario_alta_id,usuario_update_id)VALUES(1,99,'red',NOW(),NOW(),1,1)");},'fk_usuario');});
    caso('columnas_faltantes_rechazadas_sin_alterar',function()use($pdo){$pdo->exec('ALTER TABLE base_movil_incidencia DROP COLUMN nivel_severidad');$a=$pdo->query('SHOW CREATE TABLE base_movil_incidencia')->fetch(PDO::FETCH_NUM)[1];rechazo(fn()=>EsquemaBaseMovilIncidencia::aplicar($pdo),'columna_ausente');exigir($pdo->query('SHOW CREATE TABLE base_movil_incidencia')->fetch(PDO::FETCH_NUM)[1]===$a,'no_repara_silenciosamente');});
    caso('restricciones_json_no_previstas_rechazadas',function()use($pdo){padres($pdo);EsquemaBaseMovilIncidencia::aplicar($pdo);$pdo->exec('ALTER TABLE base_movil_incidencia ADD CONSTRAINT qa_no_json CHECK (datos_diagnostico IS NULL OR JSON_VALID(datos_diagnostico))');rechazo(fn()=>EsquemaBaseMovilIncidencia::validar($pdo),'check_json_no_permitido');});
    caso('fk_duplicada_no_sustituye_usuario',function()use($pdo){padres($pdo);EsquemaBaseMovilIncidencia::aplicar($pdo);$pdo->exec('ALTER TABLE base_movil_incidencia DROP FOREIGN KEY fk_bmi_usuario');$pdo->exec('ALTER TABLE base_movil_incidencia ADD CONSTRAINT qa_fk_duplicada FOREIGN KEY(base_movil_dispositivo_id)REFERENCES base_movil_dispositivo(id)ON DELETE RESTRICT ON UPDATE RESTRICT');rechazo(fn()=>EsquemaBaseMovilIncidencia::validar($pdo),'fk_campos_distintos');});
    caso('nulabilidad_diferente_rechazada',function()use($pdo){padres($pdo);EsquemaBaseMovilIncidencia::aplicar($pdo);$pdo->exec('ALTER TABLE base_movil_incidencia MODIFY nivel_severidad TEXT NOT NULL');rechazo(fn()=>EsquemaBaseMovilIncidencia::validar($pdo),'null_diferente');});
    caso('bigint_y_signedness_padres_compatibles',function()use($pdo){foreach(['BIGINT','BIGINT UNSIGNED']as$tipo){padres($pdo,$tipo,$tipo);EsquemaBaseMovilIncidencia::aplicar($pdo);EsquemaBaseMovilIncidencia::validar($pdo);$c=$pdo->query("SHOW COLUMNS FROM base_movil_incidencia LIKE 'base_movil_dispositivo_id'")->fetch(PDO::FETCH_ASSOC);exigir(str_contains(strtolower($c['Type']),'unsigned')===str_contains($tipo,'UNSIGNED'),'signedness_preservado');}});
    caso('padre_incompatible_no_crea_tabla',function()use($pdo){limpiar($pdo);$pdo->exec('CREATE TABLE base_movil_dispositivo(id VARCHAR(20) NOT NULL PRIMARY KEY)ENGINE=InnoDB');$pdo->exec('CREATE TABLE adm_usuario(id BIGINT NOT NULL PRIMARY KEY)ENGINE=InnoDB');rechazo(fn()=>EsquemaBaseMovilIncidencia::aplicar($pdo),'padre_texto');exigir(count($pdo->query("SHOW TABLES LIKE 'base_movil_incidencia'")->fetchAll())===0,'sin_tabla_parcial');});
    caso('transaccion_abierta_no_se_confirma_por_ddl',function()use($pdo){padres($pdo);$pdo->beginTransaction();rechazo(fn()=>EsquemaBaseMovilIncidencia::aplicar($pdo),'rechaza_tx');exigir($pdo->inTransaction(),'tx_sigue_abierta');$pdo->rollBack();});
    caso('orm_real_payload_minimo_api',function()use($pdo,$base,&$ormFuentes){
        padres($pdo);EsquemaBaseMovilIncidencia::aplicar($pdo);
        $deps=getenv('QA_INCIDENCIA_DEPS')?:'/tmp/aguaban-deployment-20261201/qa/vpn';$GLOBALS['QA_BMI_DB_NAME']=$base;$GLOBALS['QA_BMI_DEPS']=$deps;
        require __DIR__.'/config_ficticia.php';$loader=require $deps.'/vendor/autoload.php';$loader->addPsr4('gamboamartin\\facturacion\\models\\',dirname(__DIR__,2).'/orm',true);
        $_SESSION=['usuario_id'=>1,'grupo_id'=>6];$_POST=[];$_FILES=[];\gamboamartin\errores\errores::$error=false;
        $m=new \gamboamartin\facturacion\models\base_movil_incidencia($pdo);
        foreach([\gamboamartin\facturacion\models\base_movil_incidencia::class,\base\orm\modelo::class]as$clase){$f=(new ReflectionClass($clase))->getFileName();$ormFuentes[$clase]=['archivo'=>$f,'sha256'=>hash_file('sha256',$f)];}
        exigir(!\gamboamartin\errores\errores::$error,'constructor_orm');
        $pdo->beginTransaction();$m->registro=['base_movil_dispositivo_id'=>1,'adm_usuario_id'=>1,'tipo_incidencia'=>'conectividad',
            'fecha_hora_dispositivo'=>'2026-12-01 12:30:00','fecha_hora_servidor'=>'2026-12-01 12:30:01'];
        $alta=$m->alta_bd();exigir(!\gamboamartin\errores\errores::$error&&!is_array($alta),'alta_orm_payload_minimo');
        exigir((int)$pdo->query('SELECT COUNT(*) FROM base_movil_incidencia')->fetchColumn()===1,'orm_fila_insertada');
        $r=$pdo->query('SELECT * FROM base_movil_incidencia')->fetch(PDO::FETCH_ASSOC);exigir((int)$r['usuario_alta_id']===1&&(int)$r['usuario_update_id']===1,'auditoria_orm');
        $pdo->rollBack();exigir((int)$pdo->query('SELECT COUNT(*) FROM base_movil_incidencia')->fetchColumn()===0,'orm_rollback');
    });
    $codigo=0;
} catch(Throwable $e){$error=['tipo'=>get_class($e),'mensaje'=>$e->getMessage()];}
finally {limpiar($pdo);$limpia=$pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN)===[];ob_end_clean();$terminado=true;}
echo json_encode(['estado'=>$codigo===0?'PASS_BASE_MOVIL_INCIDENCIA_ESQUEMA':'BLOQUEADO','casos'=>$casos,'casos_ejecutados'=>count($casos),'aserciones'=>$aserciones,'error'=>$error,'base_limpia'=>$limpia,'sql_mode'=>$pdo->query('SELECT @@SESSION.sql_mode')->fetchColumn(),'fuentes_orm'=>$ormFuentes,'helper_sha256'=>hash_file('sha256',dirname(__DIR__,2).'/tools/migrations/_esquema_base_movil_incidencia.php')],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),"\n";
exit($codigo);
