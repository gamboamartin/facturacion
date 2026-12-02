<?php
declare(strict_types=1);
require '/errores.php';
require '/esquema-precios.php';
require '/app/_precio_producto_vigente.php';
require '/app/com_precio_producto_vigencia.php';
use gamboamartin\errores\errores;
use gamboamartin\facturacion\models\com_precio_producto_vigencia;
use gamboamartin\facturacion\models\_precio_producto_vigente;
function conexion():PDO {
 $p=new PDO('mysql:unix_socket=/run/mysqld/mysqld.sock;dbname=qa_precios;charset=utf8mb4','root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
 $p->exec("SET SESSION sql_mode='STRICT_ALL_TABLES,NO_ZERO_DATE,NO_ZERO_IN_DATE'");$p->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');return$p;
}
function datos(int $producto,?int $cliente=null,string $precio='100.00',string $desde='2026-12-01',?string $hasta='2026-12-31'):array{return['com_producto_id'=>$producto,'com_cliente_id'=>$cliente,'precio'=>$precio,'vigente_desde'=>$desde,'vigente_hasta'=>$hasta,'usuario_id'=>1];}
function aplicar(PDO$p,array$r):array|stdClass{errores::$error=false;return(new com_precio_producto_vigencia($p))->aplicar($r);}
function exigir(bool$ok,string$detalle):void{global$aserciones;$aserciones++;if(!$ok)throw new RuntimeException($detalle);}
function esperar(string$p):void{$fin=microtime(true)+15;while(!is_file($p)&&microtime(true)<$fin)usleep(20000);if(!is_file($p))throw new RuntimeException('Barrera ausente');}
$aserciones=0;
try{
 $mode=$argv[1]??'casos';$p=conexion();
 if($mode!=='casos'){
  $producto=(int)$argv[2];$dir=$argv[3];$cliente=($argv[4]??'global')==='cliente'?1:null;
  if($mode==='writer-a'){
   $p->beginTransaction();$r=aplicar($p,datos($producto,$cliente));exigir(!errores::$error,'A no pudo insertar');file_put_contents($dir.'/insertado','1');esperar($dir.'/liberar');$p->commit();echo json_encode(['estado'=>'INSERTADO']);exit;
  }
  if($mode==='writer-b-snapshot'){$p->beginTransaction();$p->query('SELECT COUNT(*) FROM com_precio_producto_vigencia')->fetchColumn();}
  file_put_contents($dir.'/snapshot','1');$r=aplicar($p,datos($producto,$cliente));$error=errores::$error;$mensaje=$error?($r['mensaje']??''):'';
  if($p->inTransaction())$error?$p->rollBack():$p->commit();
  echo json_encode(['estado'=>$error?'RECHAZADO':'INSERTADO','solapamiento'=>str_contains($mensaje,'solapa')]);exit;
 }
 $casos=[];$run=function(string$n,callable$f)use(&$casos){$f();$casos[]=$n;};
 $run('esquema_canonico_metadata_fk_y_checks',function()use($p){
  EsquemaPreciosProducto::validar($p);exigir(true,'Validador acepta DDL canonica');
  $p->exec('ALTER TABLE com_precio_producto_vigencia MODIFY precio FLOAT NOT NULL');
  try{EsquemaPreciosProducto::validar($p);throw new LogicException('Validador acepta FLOAT');}catch(RuntimeException$e){exigir(str_contains($e->getMessage(),'precio'),'Rechazo FLOAT');}
  $p->exec('ALTER TABLE com_precio_producto_vigencia MODIFY precio DECIMAL(18,2) NOT NULL');
  $p->exec('ALTER TABLE com_precio_producto_vigencia DROP FOREIGN KEY fk_ppv_cliente');
  try{EsquemaPreciosProducto::validar($p);throw new LogicException('Validador acepta FK ausente');}catch(RuntimeException$e){exigir(str_contains($e->getMessage(),'foráneas'),'Rechazo FK ausente');}
  $p->exec('ALTER TABLE com_precio_producto_vigencia ADD CONSTRAINT fk_ppv_cliente FOREIGN KEY(com_cliente_id) REFERENCES com_cliente(id) ON DELETE CASCADE');
  EsquemaPreciosProducto::validar($p);exigir(true,'DDL restaurada');
  $cols=$p->query('SHOW COLUMNS FROM com_precio_producto_vigencia')->fetchAll(PDO::FETCH_UNIQUE|PDO::FETCH_ASSOC);
  exigir(str_starts_with($cols['id']['Type'],'bigint')&&!str_contains($cols['id']['Type'],'unsigned')&&$cols['id']['Key']==='PRI'&&str_contains($cols['id']['Extra'],'auto_increment'),'PK BIGINT signed');
  exigir($cols['precio']['Type']==='decimal(18,2)'&&$cols['precio']['Null']==='NO','Tipo precio');
  exigir($cols['com_cliente_id']['Null']==='YES'&&$cols['vigente_hasta']['Null']==='YES'&&$cols['vigente_desde']['Type']==='date','Null/DATE');
  $fk=$p->query("SELECT CONSTRAINT_NAME,DELETE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='com_precio_producto_vigencia'")->fetchAll(PDO::FETCH_KEY_PAIR);
  exigir($fk===['fk_ppv_producto'=>'CASCADE','fk_ppv_cliente'=>'CASCADE','fk_ppv_usuario_alta'=>'RESTRICT','fk_ppv_usuario_update'=>'RESTRICT']||count($fk)===4&&($fk['fk_ppv_producto']??'')==='CASCADE'&&($fk['fk_ppv_cliente']??'')==='CASCADE'&&($fk['fk_ppv_usuario_alta']??'')==='RESTRICT'&&($fk['fk_ppv_usuario_update']??'')==='RESTRICT','Reglas FK');
  $n=$p->query("SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='com_precio_producto_vigencia' AND CONSTRAINT_NAME IN ('chk_ppv_precio','chk_ppv_fechas')")->fetchColumn();exigir((int)$n===2,'CHECK ausentes');
  foreach([["-1.00",'2026-12-01','2026-12-31'],['1.00','2026-12-31','2026-12-01'],['1000000000000.00','2026-12-01',null]]as$r){try{$q=$p->prepare("INSERT INTO com_precio_producto_vigencia(com_producto_id,precio,vigente_desde,vigente_hasta,usuario_alta_id,usuario_update_id)VALUES(14,?,?,?,1,1)");$q->execute($r);throw new RuntimeException('CHECK no se aplica');}catch(PDOException$e){exigir($e->getCode()==='23000','CHECK SQLSTATE');}}
 });
 $run('precio_cero_decimal_y_auditoria',function()use($p){$r=aplicar($p,datos(1,null,'0'));exigir(!errores::$error&&$r['precio']==='0.00','Cero no conservado');exigir((int)$r['usuario_alta_id']===1&&(int)$r['usuario_update_id']===1,'Auditoria actor');});
 $run('precio_y_fecha_invalidos_sin_insercion',function()use($p){foreach(['-1','1.001','1e3','NaN','10000000000000000']as$v){aplicar($p,datos(2,null,$v));exigir(errores::$error,'Acepto precio invalido');}foreach(['2026-02-30','texto','2026-2-01']as$d){aplicar($p,datos(2,null,'1',$d));exigir(errores::$error,'Acepto fecha invalida');}aplicar($p,datos(2,null,'1','2026-12-02','2026-12-01'));exigir(errores::$error,'Periodo invertido');exigir((int)$p->query('SELECT COUNT(*) FROM com_precio_producto_vigencia WHERE com_producto_id=2')->fetchColumn()===0,'Inserciones invalidas');});
 $run('prioridad_cliente_sobre_global_y_aislamiento_cliente',function()use($p){aplicar($p,datos(3));exigir(!errores::$error,'Global');aplicar($p,datos(3,1,'75'));exigir(!errores::$error,'Cliente');$m=new com_precio_producto_vigencia($p);$r=_precio_producto_vigente::resolver(150,null,null,$m->vigentes([3],1,'2026-12-15'),3,1,'2026-12-15');exigir($r['precio']===75.0&&$r['origen']==='cliente_vigente','Prioridad cliente');$r=_precio_producto_vigente::resolver(150,null,null,$m->vigentes([3],2,'2026-12-15'),3,2,'2026-12-15');exigir($r['precio']===100.0&&$r['origen']==='global_vigente','Fuga entre clientes');});
 $run('solapamiento_bordes_inclusivos_y_adyacencia',function()use($p){aplicar($p,datos(4,null,'1','2026-12-01','2026-12-10'));aplicar($p,datos(4,null,'2','2026-12-10','2026-12-20'));exigir(errores::$error,'Permitio borde compartido');aplicar($p,datos(4,null,'2','2026-12-11','2026-12-20'));exigir(!errores::$error,'Rechazo periodo adyacente');exigir((int)$p->query('SELECT COUNT(*) FROM com_precio_producto_vigencia WHERE com_producto_id=4')->fetchColumn()===2,'Cantidad periodos');});
 $run('sin_fin_bloquea_futuro_y_permite_pasado',function()use($p){aplicar($p,datos(5,null,'10','2026-12-01',null));exigir(!errores::$error,'Sin fin');aplicar($p,datos(5,null,'11','2027-01-01','2027-02-01'));exigir(errores::$error,'Permite futuro solapado');aplicar($p,datos(5,null,'9','2026-11-01','2026-11-30'));exigir(!errores::$error,'Rechaza pasado separado');});
 $run('programado_y_expirado_no_sustituyen_precio',function()use($p){aplicar($p,datos(6,null,'20','2026-12-10','2026-12-20'));$m=new com_precio_producto_vigencia($p);foreach(['2026-12-09','2026-12-21']as$d){$r=_precio_producto_vigente::resolver(150,null,null,$m->vigentes([6],1,$d),6,1,$d);exigir($r['precio']===150.0&&$r['origen']==='producto','Aplica fuera periodo');}foreach(['2026-12-10','2026-12-20']as$d){$r=_precio_producto_vigente::resolver(150,null,null,$m->vigentes([6],1,$d),6,1,$d);exigir($r['precio']===20.0,'Bordes no inclusivos');}});
 $run('desactivar_conserva_historial_y_permite_reemplazo',function()use($p){$r=aplicar($p,datos(7));$m=new com_precio_producto_vigencia($p);errores::$error=false;$x=$m->desactivar((int)$r['id'],7,1);exigir(!errores::$error&&$x['status']==='inactivo','Desactivar');$x=$m->desactivar((int)$r['id'],7,1);exigir(!errores::$error&&$x['status']==='inactivo','Idempotencia');aplicar($p,datos(7,null,'110'));exigir(!errores::$error&&count($m->historial_producto(7))===2,'Historial perdido');});
 $run('producto_actor_cliente_inactivos_rechazados',function()use($p){foreach([datos(15),array_replace(datos(8),['usuario_id'=>2]),datos(8,3)]as$r){aplicar($p,$r);exigir(errores::$error,'Permite padre inactivo');}});
 $run('desactivar_producto_ajeno_no_cambia_precio',function()use($p){$r=aplicar($p,datos(9));errores::$error=false;(new com_precio_producto_vigencia($p))->desactivar((int)$r['id'],10,1);exigir(errores::$error,'Permite producto ajeno');exigir($p->query('SELECT status FROM com_precio_producto_vigencia WHERE id='.(int)$r['id'])->fetchColumn()==='activo','Cambio precio ajeno');});
 $run('transaccion_externa_reversible_y_savepoint_aislado',function()use($p){$p->beginTransaction();aplicar($p,datos(10));exigir(!errores::$error&&$p->inTransaction(),'Commit externo');aplicar($p,datos(10));exigir(errores::$error&&$p->inTransaction(),'Rollback externo');exigir((int)$p->query('SELECT COUNT(*) FROM com_precio_producto_vigencia WHERE com_producto_id=10')->fetchColumn()===1,'Rollback borro alta previa');$p->rollBack();exigir((int)$p->query('SELECT COUNT(*) FROM com_precio_producto_vigencia WHERE com_producto_id=10')->fetchColumn()===0,'No revirtio TX externa');});
 $run('limite_de_politica_sin_truncamiento_sql',function()use($p){$max=_precio_producto_vigente::PRECIO_MAXIMO;$r=aplicar($p,datos(11,null,$max));exigir(!errores::$error&&$r['precio']===$max,'Truncamiento decimal SQL');aplicar($p,datos(11,null,'9999999999999999.99','2027-01-01',null));exigir(errores::$error,'Acepto importe superior al contrato float');exigir((int)$p->query('SELECT COUNT(*) FROM com_precio_producto_vigencia WHERE com_producto_id=11')->fetchColumn()===1,'Persistio importe fuera limite');});
 $run('fk_producto_y_cliente_cascada_usuario_restrict',function()use($p){aplicar($p,datos(12));$p->exec('DELETE FROM com_producto WHERE id=12');exigir((int)$p->query('SELECT COUNT(*) FROM com_precio_producto_vigencia WHERE com_producto_id=12')->fetchColumn()===0,'Cascada producto');$p->exec("INSERT INTO com_cliente VALUES(4,'activo')");aplicar($p,datos(13,4));$p->exec('DELETE FROM com_cliente WHERE id=4');exigir((int)$p->query('SELECT COUNT(*) FROM com_precio_producto_vigencia WHERE com_producto_id=13')->fetchColumn()===0,'Cascada cliente');try{$p->exec('DELETE FROM adm_usuario WHERE id=1');throw new RuntimeException('No restringio actor');}catch(PDOException$e){exigir($e->getCode()==='23000','FK actor incorrecta');}});
 $run('campos_no_permitidos_rechazados',function()use($p){aplicar($p,array_replace(datos(14),['status'=>'inactivo']));exigir(errores::$error,'Asignacion masiva status');});
 echo json_encode(['estado'=>'PASS_PRECIOS_PRODUCTO_SQL_CASOS','casos'=>$casos,'casos_ejecutados'=>count($casos),'aserciones'=>$aserciones,'documentos_fiscales_modificados'=>0]);
}catch(Throwable$e){echo json_encode(['estado'=>'FAIL_PRECIOS_PRODUCTO_SQL','error'=>$e->getMessage(),'clase'=>get_class($e),'aserciones'=>$aserciones]);exit(1);}
