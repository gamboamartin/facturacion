<?php
declare(strict_types=1);
use gamboamartin\facturacion\models\_seguridad_permisos;
use gamboamartin\facturacion\models\_seguridad_auditoria;
use gamboamartin\facturacion\models\_seguridad_experiencia;
require '/var/www/html/facturacion/pruebas/complemento_orm_real/fixture.php';
$p=new PDO('mysql:unix_socket=/run/mysqld/mysqld.sock;dbname=qa_csd_integral;charset=utf8mb4','qa_csd_integral','QA-EFIMERA-SIN-VALIDEZ',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$insert=fixture_cp_orm($p);$casos=[];$aserciones=0;
$p->exec(file_get_contents('/var/www/html/facturacion/tools/migrations/sql/adm_usuario_password.sql'));
function ok(bool$v,string$m):void{global$aserciones;$aserciones++;if(!$v)throw new RuntimeException($m);}
function caso(string$n,Closure$f):void{global$casos;$f();$casos[]=$n;}
function sql(string$s,array$a=[]):PDOStatement{global$p;$q=$p->prepare($s);$q->execute($a);return$q;}
function rechaza(Closure$f):void{try{$f();}catch(RuntimeException|InvalidArgumentException){ok(true,'rechazo');return;}throw new RuntimeException('Operación no fue rechazada');}
$p->exec("CREATE TABLE adm_accion_grupo(id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,adm_accion_id BIGINT NOT NULL,adm_grupo_id BIGINT NOT NULL,codigo VARCHAR(100) NOT NULL UNIQUE,descripcion VARCHAR(150) NOT NULL,status VARCHAR(20) NOT NULL DEFAULT 'activo',predeterminado VARCHAR(20) NOT NULL DEFAULT 'inactivo',usuario_alta_id BIGINT NOT NULL DEFAULT 1,usuario_update_id BIGINT NOT NULL DEFAULT 1,fecha_alta TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,fecha_update TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB;");
$p->exec("UPDATE adm_grupo SET status='activo'; UPDATE adm_usuario SET status='activo'; UPDATE adm_menu SET status='activo'; UPDATE adm_seccion SET descripcion='adm_grupo',status='activo'; UPDATE adm_accion SET descripcion='asigna_permiso',seguridad='activo',status='activo'");
$insert('adm_grupo',['id'=>2,'codigo'=>'QA-TARGET','descripcion'=>'Perfil objetivo']);
$insert('adm_seccion',['id'=>2,'codigo'=>'QA-PERM','descripcion'=>'adm_accion_grupo']);
$insert('adm_accion',['id'=>2,'codigo'=>'QA-GRANT','descripcion'=>'alta_bd','adm_seccion_id'=>2,'seguridad'=>'activo']);
$insert('adm_accion',['id'=>3,'codigo'=>'QA-REVOKE','descripcion'=>'elimina_bd','adm_seccion_id'=>2,'seguridad'=>'activo']);
$insert('adm_accion',['id'=>4,'codigo'=>'QA-LIST','descripcion'=>'lista','seguridad'=>'activo']);
$insert('adm_accion',['id'=>5,'codigo'=>'QA-EDIT','descripcion'=>'modifica','seguridad'=>'activo']);
$p->exec("INSERT INTO adm_accion_grupo(adm_accion_id,adm_grupo_id,codigo,descripcion) VALUES(1,1,'G1','G1'),(2,1,'G2','G2'),(3,1,'G3','G3')");
$dir='/tmp/auditoria-seguridad';mkdir($dir,0700);$audit=new _seguridad_auditoria($dir);$s=new _seguridad_permisos($p,1,fn($r)=>$audit->guardar($r));
$maestros=[];foreach(['adm_usuario','adm_grupo','adm_accion','adm_seccion','adm_menu']as$t)$maestros[$t]=sql('SELECT * FROM '.$t.' ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
caso('cargar_es_solo_lectura',function()use($s,$p){$p->exec('SET TRANSACTION READ ONLY');$p->beginTransaction();try{$d=$s->cargar(2);ok(count($d['acciones'])===5,'catálogo');ok($d['grupo']['nombre']==='Perfil objetivo','grupo');}finally{$p->rollBack();}});
caso('alta_real_y_diario_privado',function()use($s,$dir){$d=$s->cargar(2);$r=$s->guardar(2,$d['huella'],[['accion_id'=>4,'habilitar'=>true]]);ok($r['cambios_guardados']===1,'alta');ok(sql('SELECT status FROM adm_accion_grupo WHERE adm_grupo_id=2 AND adm_accion_id=4')->fetchColumn()==='activo','status');$j=json_decode(file_get_contents($dir.'/'.$r['operacion'].'.json'),true);ok($j['estado']==='APLICADO','diario');});
caso('no_op_conserva_todos_los_metadatos',function()use($s){$antes=sql('SELECT * FROM adm_accion_grupo ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);$d=$s->cargar(2);$r=$s->guardar(2,$d['huella'],[['accion_id'=>4,'habilitar'=>true]]);ok($r['cambios_guardados']===0,'no op');ok($antes===sql('SELECT * FROM adm_accion_grupo ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),'metadatos');});
caso('retiro_y_reactivacion_conservan_pk',function()use($s){$id=sql('SELECT id FROM adm_accion_grupo WHERE adm_grupo_id=2')->fetchColumn();$d=$s->cargar(2);$s->guardar(2,$d['huella'],[['accion_id'=>4,'habilitar'=>false]]);ok(sql('SELECT status FROM adm_accion_grupo WHERE id=?',[$id])->fetchColumn()==='inactivo','retiro');$d=$s->cargar(2);$s->guardar(2,$d['huella'],[['accion_id'=>4,'habilitar'=>true]]);ok(sql('SELECT id FROM adm_accion_grupo WHERE adm_grupo_id=2')->fetchColumn()===$id,'mismo pk');});
caso('huella_obsoleta_no_sobrescribe',function()use($s){$d=$s->cargar(2);sql("UPDATE adm_grupo SET descripcion='Perfil revisado' WHERE id=2");rechaza(fn()=>$s->guardar(2,$d['huella'],[['accion_id'=>5,'habilitar'=>true]]));ok((int)sql('SELECT COUNT(*) FROM adm_accion_grupo WHERE adm_grupo_id=2') ->fetchColumn()===1,'sin alta');sql("UPDATE adm_grupo SET descripcion='Perfil objetivo',fecha_update=? WHERE id=2",[$GLOBALS['maestros']['adm_grupo'][1]['fecha_update']]);});
caso('auditoria_fallida_revierte_sql',function()use($p){$s=new _seguridad_permisos($p,1,static function($r){throw new RuntimeException('fallo sintético');});$d=$s->cargar(2);rechaza(fn()=>$s->guardar(2,$d['huella'],[['accion_id'=>5,'habilitar'=>true]]));ok((int)sql('SELECT COUNT(*) FROM adm_accion_grupo WHERE adm_grupo_id=2')->fetchColumn()===1,'rollback real');});
caso('transaccion_ajena_se_conserva',function()use($s,$p){$p->beginTransaction();try{rechaza(fn()=>$s->guardar(2,str_repeat('a',64),[]));ok($p->inTransaction(),'tx ajena');}finally{$p->rollBack();}});
caso('acl_revocada_impide_mutacion',function()use($s){$d=$s->cargar(2);sql("UPDATE adm_accion_grupo SET status='inactivo' WHERE adm_grupo_id=1 AND adm_accion_id=2");try{rechaza(fn()=>$s->guardar(2,$d['huella'],[['accion_id'=>5,'habilitar'=>true]]));}finally{sql("UPDATE adm_accion_grupo SET status='activo' WHERE adm_grupo_id=1 AND adm_accion_id=2");}});
caso('catalogo_inactivo_no_se_reactiva',function()use($s){sql("UPDATE adm_accion SET status='inactivo' WHERE id=5");try{$d=$s->cargar(2);rechaza(fn()=>$s->guardar(2,$d['huella'],[['accion_id'=>5,'habilitar'=>true]]));ok(sql('SELECT status FROM adm_accion WHERE id=5')->fetchColumn()==='inactivo','catálogo');}finally{sql("UPDATE adm_accion SET status='activo',fecha_update=? WHERE id=5",[$GLOBALS['maestros']['adm_accion'][4]['fecha_update']]);}});
caso('usuario_y_grupo_inactivos_no_acceden',function()use($s){sql("UPDATE adm_usuario SET status='inactivo' WHERE id=1");try{rechaza(fn()=>$s->cargar(2));}finally{sql("UPDATE adm_usuario SET status='activo',fecha_update=? WHERE id=1",[$GLOBALS['maestros']['adm_usuario'][0]['fecha_update']]);}sql("UPDATE adm_grupo SET status='inactivo' WHERE id=1");try{rechaza(fn()=>$s->cargar(2));}finally{sql("UPDATE adm_grupo SET status='activo',fecha_update=? WHERE id=1",[$GLOBALS['maestros']['adm_grupo'][0]['fecha_update']]);}});
caso('bloqueo_propio_conserva_acceso_minimo',function()use($s){$d=$s->cargar(1);rechaza(fn()=>$s->guardar(1,$d['huella'],[['accion_id'=>1,'habilitar'=>false]]));ok(sql('SELECT status FROM adm_accion_grupo WHERE adm_grupo_id=1 AND adm_accion_id=1')->fetchColumn()==='activo','acceso mínimo');});
caso('usuario_orm_alta_y_password_vacia_conserva_hash',function()use($p){
 $p->beginTransaction();try{
  \gamboamartin\errores\errores::$error=false;
  $u=new \gamboamartin\facturacion\models\adm_usuario($p);
  $u->registro=['user'=>'qa_alta_usuario','password'=>'QA-FICTICIA-NO-LOGIN','email'=>'alta@example.invalid','adm_grupo_id'=>2,'telefono'=>'3312345678','nombre'=>'Usuario','ap'=>'Sintetico','am'=>'QA'];
  $u->alta_bd();ok(!\gamboamartin\errores\errores::$error,'alta ORM real usuario');
  $r=sql("SELECT id,password FROM adm_usuario WHERE user='qa_alta_usuario'")->fetch(PDO::FETCH_ASSOC);ok(is_array($r)&&password_verify('QA-FICTICIA-NO-LOGIN', $r['password']),'hash compatible');
  sql("UPDATE adm_usuario SET status='activo',password=? WHERE id=?", [md5('QA-FICTICIA-NO-LOGIN'), $r['id']]);
  $u->valida_usuario_password(md5('QA-FICTICIA-NO-LOGIN'), 'qa_alta_usuario');
  ok(\gamboamartin\errores\errores::$error, 'El hash legado no sirve como contraseña');
  \gamboamartin\errores\errores::$error=false;
  $u->valida_usuario_password('QA-FICTICIA-NO-LOGIN', 'qa_alta_usuario');
  ok(!\gamboamartin\errores\errores::$error, 'El ingreso acepta la contraseña legada');
  $r['password']=sql('SELECT password FROM adm_usuario WHERE id=?',[$r['id']])->fetchColumn();
  ok(password_verify('QA-FICTICIA-NO-LOGIN',$r['password']), 'El ingreso actualiza el hash');
  $u->modifica_bd(['nombre'=>'Nombre revisado','password'=>''],(int)$r['id']);ok(!\gamboamartin\errores\errores::$error,'modifica ORM real');
  ok(sql('SELECT password FROM adm_usuario WHERE id=?',[$r['id']])->fetchColumn()===$r['password'],'password vacía no cambia hash');
 }finally{if($p->inTransaction())$p->rollBack();}
});
caso('conserva_usuarios_perfiles_y_catalogos',function()use($maestros){foreach($maestros as$t=>$antes)ok($antes===sql('SELECT * FROM '.$t.' ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),'maestro alterado '.$t);});
$clases=[];foreach([_seguridad_permisos::class,_seguridad_experiencia::class,_seguridad_auditoria::class,\gamboamartin\facturacion\models\adm_usuario::class]as$c){$f=(new ReflectionClass($c))->getFileName();$clases[$c]=['archivo'=>$f,'sha256'=>hash_file('sha256',$f)];}
echo json_encode(['estado'=>'PASS_SEGURIDAD_SQL_CASOS','casos'=>$casos,'aserciones'=>$aserciones,'clases_reales'=>$clases,'pac_real'=>false],JSON_THROW_ON_ERROR);
