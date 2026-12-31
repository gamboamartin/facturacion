<?php
declare(strict_types=1);
use gamboamartin\facturacion\models\fc_prefactura;
use gamboamartin\facturacion\models\_prefactura_acceso;
use gamboamartin\errores\errores;

require '/var/www/html/facturacion/pruebas/complemento_orm_real/fixture.php';
require '/var/www/html/facturacion/tools/migrations/_prefactura.php';
require '/var/www/html/facturacion/tools/migrations/_prefactura_folios.php';
$p = new PDO('mysql:unix_socket=/run/mysqld/mysqld.sock;dbname=qa_csd_integral;charset=utf8mb4','qa_csd_integral','QA-EFIMERA-SIN-VALIDEZ',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
if((int)$p->query('SELECT @@skip_networking')->fetchColumn()!==1||!is_file('/qa-instance-id')||readlink('/proc/self/ns/net')===getenv('QA_HOST_NET_NS'))throw new RuntimeException('Laboratorio efímero requerido');
$casos=[];$aserciones=0;
function check_pf(bool $ok,string $mensaje):void{global$aserciones;$aserciones++;if(!$ok)throw new RuntimeException($mensaje);}
function caso_pf(string $nombre,callable $fn):void{global$casos;errores::$error=false;errores::$out=[];unset($_SESSION['error_resultado']);$fn();$casos[]=$nombre;}
function rechaza_pf(callable $fn,string $mensaje):void{try{$fn();}catch(InvalidArgumentException|RuntimeException $e){check_pf(true,$mensaje);return;}throw new RuntimeException($mensaje);}
function q_pf(string $sql,array $params=[]):PDOStatement{global$p;$q=$p->prepare($sql);$q->execute($params);return$q;}
function nuevo_pf():fc_prefactura{global$p;return new fc_prefactura($p,1);}
function datos_pf():array{
 $cabecera=array_fill_keys(\gamboamartin\facturacion\models\_prefactura::CABECERA_IDS,1);
 $cabecera+=['fecha'=>'2026-12-07','exportacion'=>'01','observaciones'=>'Datos ficticios de laboratorio'];
 return['cabecera'=>$cabecera,'partidas'=>[['com_producto_id'=>1,'cantidad'=>'1','valor_unitario'=>'100.00','descuento'=>'0','cat_sat_obj_imp_id'=>1,'cat_sat_conf_imps_id'=>1]],'correos'=>[],'relaciones'=>[]];
}
function fiscal_pf():array{$out=[];foreach(['fc_factura','fc_partida','fc_cfdi_sellado','fc_factura_etapa','fc_csd'] as$t)$out[$t]=q_pf('SELECT * FROM '.$t.' ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);return$out;}
function cantidad_pf():int{return(int)q_pf('SELECT COUNT(*) FROM fc_prefactura')->fetchColumn();}
function conexion_pf():PDO{return new PDO('mysql:unix_socket=/run/mysqld/mysqld.sock;dbname=qa_csd_integral;charset=utf8mb4','qa_csd_integral','QA-EFIMERA-SIN-VALIDEZ',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);}
/** Los errores internos se muestran exclusivamente con datos de este laboratorio ficticio. */
function convertir_pf(int$id,int$revision,string$fecha):array{
 try{return nuevo_pf()->crear_factura($id,$revision,$fecha);}
 catch(Throwable$e){$ms=[];foreach(new RecursiveIteratorIterator(new RecursiveArrayIterator($_SESSION['error_resultado']??[]))as$k=>$v)if($k==='mensaje_limpio'&&is_string($v))$ms[]=$v;
 throw new RuntimeException($e->getMessage().' QA:'.json_encode(array_values(array_unique($ms))),0,$e);}
}
$insert=fixture_cp_orm($p);
$p->exec("CREATE TABLE adm_seccion_pertenece(id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,adm_seccion_id BIGINT NOT NULL,adm_sistema_id BIGINT NOT NULL,codigo VARCHAR(100) NOT NULL,descripcion VARCHAR(150) NOT NULL,descripcion_select VARCHAR(150) NOT NULL DEFAULT '',codigo_bis VARCHAR(100) NOT NULL DEFAULT '',alias VARCHAR(100) NOT NULL DEFAULT '',status VARCHAR(20) NOT NULL DEFAULT 'activo',usuario_alta_id BIGINT NOT NULL DEFAULT 1,usuario_update_id BIGINT NOT NULL DEFAULT 1,fecha_alta TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,fecha_update TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB;
CREATE TABLE adm_accion_grupo(id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,adm_accion_id BIGINT NOT NULL,adm_grupo_id BIGINT NOT NULL,codigo VARCHAR(100) NOT NULL,descripcion VARCHAR(150) NOT NULL,status VARCHAR(20) NOT NULL DEFAULT 'activo',predeterminado VARCHAR(20) NOT NULL DEFAULT 'inactivo',usuario_alta_id BIGINT NOT NULL DEFAULT 1,usuario_update_id BIGINT NOT NULL DEFAULT 1,fecha_alta TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,fecha_update TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB;
INSERT INTO adm_seccion_pertenece(adm_seccion_id,adm_sistema_id,codigo,descripcion) VALUES(1,1,'QA-FC','Factura sintética');
UPDATE adm_seccion SET descripcion='fc_factura';
UPDATE cat_sat_tipo_de_comprobante SET codigo='I'; UPDATE cat_sat_uso_cfdi SET codigo='G03';
UPDATE com_producto SET precio='100.00';
UPDATE pr_proceso SET descripcion='fc_factura';");
$insert('adm_accion',['id'=>2,'codigo'=>'QA-LISTA','codigo_bis'=>'QA-LISTA','alias'=>'QA-LISTA','descripcion_select'=>'QA-LISTA','descripcion'=>'lista','seguridad'=>'activo']);
$insert('adm_accion',['id'=>3,'codigo'=>'QA-CONSULTA','codigo_bis'=>'QA-CONSULTA','alias'=>'QA-CONSULTA','descripcion_select'=>'QA-CONSULTA','descripcion'=>'consulta','seguridad'=>'activo']);
$p->exec("UPDATE adm_accion SET seguridad='activo'; INSERT INTO adm_accion_grupo(adm_accion_id,adm_grupo_id,codigo,descripcion) VALUES(1,1,'QA-ALTA','Alta factura sintética'),(2,1,'QA-LISTA','Lista sintética'),(3,1,'QA-CONSULTA','Consulta sintética');");
// Tablas auxiliares equivalentes derivadas de metadatos reales CP; la conversión carga los modelos FC reales.
$schema=json_decode(file_get_contents('/var/www/html/facturacion/pruebas/complemento_orm_real/esquema.json'),true,512,JSON_THROW_ON_ERROR)['tables'];
foreach(['fc_email_cp'=>'fc_email','fc_relacion_cp'=>'fc_relacion','fc_complemento_pago_relacionada'=>'fc_factura_relacionada'] as $origen=>$destino){
 $ddl=str_replace([$origen,'fc_relacion_cp','fc_complemento_pago'],[$destino,'fc_relacion','fc_factura'],$schema[$origen]['ddl']);$p->exec($ddl);
}
$ddl=str_replace(['com_precio_cliente','com_cliente'],['com_conf_precio','com_tipo_cliente'],$schema['com_precio_cliente']['ddl']);$p->exec($ddl);
$p->exec("ALTER TABLE com_cliente ADD porcentaje_comision DOUBLE NOT NULL DEFAULT 0;
ALTER TABLE fc_factura ADD comision_cliente DOUBLE NOT NULL DEFAULT 0,ADD monto_por_asignar DOUBLE NOT NULL DEFAULT 0,ADD porcentaje_comision_cliente DOUBLE NOT NULL DEFAULT 0,ADD agente_operacion_alta_id BIGINT DEFAULT NULL;
CREATE TABLE com_tipo_agente (id BIGINT NOT NULL PRIMARY KEY,codigo VARCHAR(50),descripcion VARCHAR(100),status VARCHAR(20),usuario_alta_id BIGINT,usuario_update_id BIGINT,fecha_alta TIMESTAMP DEFAULT CURRENT_TIMESTAMP,fecha_update TIMESTAMP DEFAULT CURRENT_TIMESTAMP,codigo_bis VARCHAR(100),descripcion_select VARCHAR(100),alias VARCHAR(100)) ENGINE=InnoDB;
CREATE TABLE com_agente (id BIGINT NOT NULL PRIMARY KEY,codigo VARCHAR(50),descripcion VARCHAR(100),status VARCHAR(20),adm_usuario_id BIGINT,com_tipo_agente_id BIGINT,usuario_alta_id BIGINT,usuario_update_id BIGINT,fecha_alta TIMESTAMP DEFAULT CURRENT_TIMESTAMP,fecha_update TIMESTAMP DEFAULT CURRENT_TIMESTAMP,codigo_bis VARCHAR(100),descripcion_select VARCHAR(100),alias VARCHAR(100),FOREIGN KEY(adm_usuario_id) REFERENCES adm_usuario(id),FOREIGN KEY(com_tipo_agente_id) REFERENCES com_tipo_agente(id)) ENGINE=InnoDB;
CREATE TABLE com_prospecto(id BIGINT NOT NULL PRIMARY KEY,com_agente_id BIGINT) ENGINE=InnoDB;");
$p->exec(file_get_contents('/var/www/html/facturacion/tools/migrations/sql/fc_prefactura_folio_config.sql'));
$p->exec("INSERT INTO fc_prefactura_folio_config(id,prefijo,siguiente,revision) VALUES(1,'PF-',1,1)");
$diario=null;$antesFiscal=fiscal_pf();
caso_pf('instalacion_plan_sin_tablas_ni_permisos',function()use($p){
 $n=(int)q_pf('SELECT COUNT(*) FROM adm_accion')->fetchColumn();$plan=PrefacturaMigracion::preparar($p,[1]);
 check_pf($plan['estado']==='PLAN_SOLO_LECTURA'&&$plan['crear_tablas']===true,'Plan instalación');
 check_pf((int)q_pf('SELECT COUNT(*) FROM adm_accion')->fetchColumn()===$n,'Plan escribió catálogo');
 check_pf((int)q_pf("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='fc_prefactura'")->fetchColumn()===0,'Plan creó prefactura');
});
caso_pf('instalacion_optativa_idempotente_sin_tocar_factura',function()use($p,&$diario,$antesFiscal){
 $r=PrefacturaMigracion::preparar($p,[1],true,function($j)use(&$diario){$diario=$j;});
 check_pf($r['estado']==='APLICADO'&&is_array($diario),'Instalación sin diario');
 $r2=PrefacturaMigracion::preparar($p,[1],true,fn($j)=>null);
 check_pf($r2['filas_nuevas']===[],'Instalación duplicó catálogo');
 check_pf(fiscal_pf()===$antesFiscal,'Instalación alteró factura');
});
require __DIR__.'/pedido_escenarios.php';
caso_pf('prefactura_guarda_snapshot_sin_folio_ni_pac',function()use($antesFiscal){
 $r=nuevo_pf()->crear(datos_pf());
 check_pf($r['estado']==='borrador'&&$r['revision']===1&&str_starts_with($r['codigo'],'PF-'),'Prefactura no creada');
 check_pf($r['fc_factura_id']===null&&$r['totales']['total']==='100.00','Totales o vínculo incorrectos');
 check_pf(fiscal_pf()===$antesFiscal,'Guardar prefactura afectó registros fiscales');
});
caso_pf('consulta_y_lista_son_solo_lectura',function()use($p){
 $n=cantidad_pf();$p->exec('SET TRANSACTION READ ONLY');$p->beginTransaction();
 try{$r=nuevo_pf()->obtener(1);$l=nuevo_pf()->listar(['q'=>'PF-']);check_pf($r['id']===1&&$l['total']===1,'Consulta incompleta');}
 finally{$p->rollBack();}
 check_pf(cantidad_pf()===$n,'Consulta escribió prefactura');
});
caso_pf('revision_optimista_rechaza_sobrescritura',function(){
 $d=datos_pf();$d['partidas'][0]['descripcion']='Descripción revisada';$r=nuevo_pf()->actualizar(1,1,$d);
 check_pf($r['revision']===2&&$r['partidas'][0]['descripcion']==='Descripción revisada','Revisión no guardada');
 rechaza_pf(fn()=>nuevo_pf()->actualizar(1,1,datos_pf()),'Aceptó revisión obsoleta');
 check_pf(nuevo_pf()->obtener(1)['partidas'][0]['descripcion']==='Descripción revisada','Conflicto sobrescribió datos');
});
caso_pf('captura_invalida_revierte_sin_huerfanos',function(){
 $n=cantidad_pf();$d=datos_pf();$d['partidas'][0]['descuento']='101';
 rechaza_pf(fn()=>nuevo_pf()->crear($d),'Aceptó descuento inválido');check_pf(cantidad_pf()===$n,'Error dejó prefactura huérfana');
 $d=datos_pf();$d['relaciones']='estructura incompatible';set_error_handler(static function(int$n,string$m,string$f,int$l):never{throw new ErrorException($m,0,$n,$f,$l);});
 try{rechaza_pf(fn()=>nuevo_pf()->crear($d),'Aceptó relaciones no estructuradas');}finally{restore_error_handler();}
 check_pf(cantidad_pf()===$n,'Entrada malformada dejó prefactura parcial');
});
caso_pf('permiso_revocado_se_observa_tras_snapshot',function()use($p){
 $p->beginTransaction();q_pf('SELECT COUNT(*) FROM adm_accion_grupo')->fetchColumn();
 $otro=conexion_pf();$id=(int)q_pf("SELECT a.id FROM adm_accion a INNER JOIN adm_seccion s ON s.id=a.adm_seccion_id WHERE s.descripcion='fc_prefactura' AND a.descripcion='alta_bd'")->fetchColumn();
 $anterior=q_pf('SELECT fecha_update FROM adm_accion_grupo WHERE adm_accion_id=?',[$id])->fetchColumn();$q=$otro->prepare("UPDATE adm_accion_grupo SET status='inactivo' WHERE adm_accion_id=?");$q->execute([$id]);
 try{rechaza_pf(fn()=>(new _prefactura_acceso($p,1))->exigir('alta_bd'),'Se conservó permiso revocado tras snapshot');}
 finally{$p->rollBack();q_pf("UPDATE adm_accion_grupo SET status='activo',fecha_update=? WHERE adm_accion_id=?",[$anterior,$id]);}
});
caso_pf('usuario_sin_permiso_no_consulta_ni_crea',function()use($p){
 $n=cantidad_pf();$s=new fc_prefactura($p,999);
 rechaza_pf(fn()=>$s->listar(),'Usuario ajeno consultó');rechaza_pf(fn()=>$s->crear(datos_pf()),'Usuario ajeno creó');check_pf(cantidad_pf()===$n,'Usuario ajeno escribió');
});
caso_pf('transaccion_ajena_no_se_confirma_ni_revierte',function()use($p){
 $p->beginTransaction();q_pf("UPDATE com_producto SET precio='105.00' WHERE id=1");
 try{rechaza_pf(fn()=>nuevo_pf()->crear(datos_pf()),'Aceptó transacción ajena');check_pf($p->inTransaction()&&(float)q_pf('SELECT precio FROM com_producto WHERE id=1')->fetchColumn()===105.0,'Modificó transacción ajena');}
 finally{$p->rollBack();}
});
caso_pf('anulacion_conserva_documento_y_bloquea_edicion',function(){
 $r=nuevo_pf()->crear(datos_pf());$id=$r['id'];$a=nuevo_pf()->anular($id,1);
 check_pf($a['estado']==='anulada'&&$a['revision']===2,'No anuló');rechaza_pf(fn()=>nuevo_pf()->actualizar($id,2,datos_pf()),'Editó anulada');
 check_pf(nuevo_pf()->obtener($id)['estado']==='anulada','Anulación borró registro');
});
caso_pf('integridad_json_y_estado_se_exigen_en_sql',function(){
 rechaza_pf(fn()=>q_pf("UPDATE fc_prefactura SET captura='no-json' WHERE id=1"),'SQL admitió captura inválida');
 rechaza_pf(fn()=>q_pf("UPDATE fc_prefactura SET estado='timbrada' WHERE id=1"),'SQL admitió estado fiscal');
 rechaza_pf(fn()=>q_pf("UPDATE fc_prefactura SET revision=0 WHERE id=1"),'SQL admitió revisión cero');
});
caso_pf('relacion_administrativa_exige_unicidad_y_no_afecta_fiscal',function()use($antesFiscal){
 $r=nuevo_pf()->crear(datos_pf());$s=nuevo_pf()->crear(datos_pf());
 q_pf("INSERT INTO fc_prefactura_factura(prefactura_id,factura_id,origen,revision_prefactura,huella,usuario_alta_id) VALUES(?,1,'vinculada',1,?,1)",[$r['id'],$r['huella']]);
 rechaza_pf(fn()=>q_pf("INSERT INTO fc_prefactura_factura(prefactura_id,factura_id,origen,revision_prefactura,huella,usuario_alta_id) VALUES(?,1,'vinculada',1,?,1)",[$s['id'],$s['huella']]),'SQL admitió dos prefacturas para una factura');
 check_pf(fiscal_pf()===$antesFiscal,'Relación administrativa alteró fiscal');
 q_pf('DELETE FROM fc_prefactura_factura WHERE prefactura_id=?',[$r['id']]);
});
caso_pf('reversa_catalogo_preserva_prefacturas_y_facturas',function()use($p,&$diario,$antesFiscal){
 $n=cantidad_pf();$r=PrefacturaMigracion::revertir($p,$diario);
 check_pf($r['estado']==='CATALOGO_REVERTIDO'&&cantidad_pf()===$n,'Reversa eliminó prefacturas');
 check_pf(fiscal_pf()===$antesFiscal,'Reversa alteró factura');
 check_pf(!in_array(true,(new _prefactura_acceso($p,1))->permisos(),true),'Reversa dejó acceso');
});
caso_pf('esquema_homonimo_sin_validacion_json_se_rechaza',function()use($p){
 $p->exec('ALTER TABLE fc_prefactura DROP CONSTRAINT ck_prefactura_captura');
 try{rechaza_pf(fn()=>PrefacturaMigracion::validarEsquema($p),'Aceptó tabla sin CHECK JSON');}
 finally{$p->exec('ALTER TABLE fc_prefactura ADD CONSTRAINT ck_prefactura_captura CHECK(JSON_VALID(captura))');}
});
caso_pf('esquema_homonimo_con_revision_textual_se_rechaza',function()use($p){
 $p->exec("ALTER TABLE fc_prefactura MODIFY revision VARCHAR(20) NOT NULL DEFAULT '1'");
 try{rechaza_pf(fn()=>PrefacturaMigracion::validarEsquema($p),'Aceptó revisión textual');}
 finally{$p->exec('ALTER TABLE fc_prefactura MODIFY revision INT NOT NULL DEFAULT 1');}
});
caso_pf('conversion_modelos_reales_crea_borrador_y_enlace_unico',function()use($p){
 PrefacturaMigracion::preparar($p,[1],true,fn($j)=>null);
 $d=datos_pf();$r=nuevo_pf()->crear($d);$id=$r['id'];$antes=fiscal_pf();
 $factura=convertir_pf($id,1,'2026-12-07');
 check_pf($factura['fc_factura_id']>1&&$factura['reutilizado']===false,'Conversión real no confirmó factura');
 $f=q_pf('SELECT * FROM fc_factura WHERE id=?',[$factura['fc_factura_id']])->fetch(PDO::FETCH_ASSOC);
 check_pf($f['etapa']==='ALTA'&&in_array(trim((string)$f['folio_fiscal']),['','SIN UUID'],true),'Creó información fiscal');
 check_pf((int)q_pf('SELECT COUNT(*) FROM fc_partida WHERE fc_factura_id=?',[$factura['fc_factura_id']])->fetchColumn()===1,'No creó concepto nativo');
 check_pf((int)q_pf('SELECT COUNT(*) FROM fc_cfdi_sellado WHERE fc_factura_id=?',[$factura['fc_factura_id']])->fetchColumn()===0,'Generó timbrado');
 $otra=nuevo_pf()->crear_factura($id,1,'2026-12-07');
 check_pf($otra['reutilizado']===true&&$otra['fc_factura_id']===$factura['fc_factura_id'],'Repetición duplicó factura');
 $congelada=nuevo_pf()->obtener($id);check_pf($congelada['estado']==='facturada','No congeló prefactura');
 rechaza_pf(fn()=>nuevo_pf()->actualizar($id,$congelada['revision'],datos_pf()),'Permitió edición posterior');
});
caso_pf('fallo_despues_de_cabecera_revierte_factura_y_prefactura',function()use($p){
 $r=nuevo_pf()->crear(datos_pf());$antes=fiscal_pf();$pref=nuevo_pf()->obtener($r['id']);
 $p->exec("CREATE TRIGGER qa_pref_fallo_partida BEFORE INSERT ON fc_partida FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Fallo sintético después de cabecera'");
 try{rechaza_pf(fn()=>nuevo_pf()->crear_factura($r['id'],1,'2026-12-07'),'Se aceptó fallo intermedio');}
 finally{$p->exec('DROP TRIGGER qa_pref_fallo_partida');}
 check_pf(fiscal_pf()===$antes,'Fallo intermedio dejó cabecera, partida o etapa parcial');
 check_pf(nuevo_pf()->obtener($r['id'])===$pref,'Fallo intermedio congeló o relacionó prefactura');
 check_pf(!$p->inTransaction(),'Fallo dejó transacción abierta');
});
caso_pf('baja_factura_vinculada_no_elimina_hijos',function()use($p){
 $id=(int)q_pf("SELECT factura_id FROM fc_prefactura_factura WHERE origen='creada' ORDER BY id LIMIT 1")->fetchColumn();
 $antes=fiscal_pf();$p->beginTransaction();
 try{$r=(new \gamboamartin\facturacion\models\fc_factura($p))->elimina_bd($id);
 check_pf(errores::$error&&is_array($r),'La baja vinculada no se rechazó');
 check_pf(fiscal_pf()===$antes,'La baja rechazó después de eliminar hijos');
 check_pf($p->inTransaction(),'La baja vinculada alteró transacción ajena');}
 finally{if($p->inTransaction())$p->rollBack();}
});
caso_pf('conversion_fracciones_descuento_impuesto_y_recalculo_nativos',function()use($p,$insert){
 q_pf("UPDATE cat_sat_factor SET factor='0.160000' WHERE id=1");
 q_pf("UPDATE cat_sat_tipo_factor SET codigo='Tasa',descripcion='Tasa' WHERE id=1");
 q_pf("UPDATE cat_sat_tipo_impuesto SET codigo='002' WHERE id=1");
 $insert('cat_sat_obj_imp',['id'=>2,'codigo'=>'02','codigo_bis'=>'OBJ02','descripcion_select'=>'OBJ02','alias'=>'OBJ02','descripcion'=>'Sí objeto']);
 $d=datos_pf();$d['partidas'][0]=['com_producto_id'=>1,'cantidad'=>'3','valor_unitario'=>'0.333333','descuento'=>'0.01','descripcion'=>'Fracción e impuesto revisados',
 'cat_sat_obj_imp_id'=>2,'cat_sat_conf_imps_id'=>1,'traslados'=>[['cat_sat_tipo_factor_id'=>1,'cat_sat_factor_id'=>1,'cat_sat_tipo_impuesto_id'=>1]],'retenciones'=>[]];
 $r=nuevo_pf()->crear($d);check_pf($r['partidas'][0]['sub_total_base']==='0.999900','Vista previa no conserva cuatro decimales nativos');
 $c=nuevo_pf()->crear_factura($r['id'],1,'2026-12-07');$id=$c['fc_factura_id'];
 $partida=q_pf('SELECT * FROM fc_partida WHERE fc_factura_id=?',[$id])->fetch(PDO::FETCH_ASSOC);
 check_pf((float)$partida['sub_total_base']===0.9999&&(float)$partida['valor_unitario']===0.3333&&(float)$partida['cantidad']===3.0,'Se perdió precisión nativa');
 check_pf((float)$partida['descuento']===0.01&&(float)$partida['total_traslados']===0.16,'No copió descuento/impuesto manual');
 $antes=q_pf('SELECT sub_total_base,sub_total,total_descuento,total_traslados,total_retenciones,total FROM fc_factura WHERE id=?',[$id])->fetch(PDO::FETCH_ASSOC);
 $pAntes=array_intersect_key($partida,array_flip(['sub_total_base','sub_total','total_traslados','total_retenciones','total']));
 $p->beginTransaction();
 try{$res=(new \gamboamartin\facturacion\models\fc_partida($p))->modifica_bd(['valor_unitario'=>$partida['valor_unitario']],(int)$partida['id']);
 check_pf(!errores::$error&&is_object($res),'El recálculo nativo equivalente falló');
 $pDespues=q_pf('SELECT sub_total_base,sub_total,total_traslados,total_retenciones,total FROM fc_partida WHERE id=?',[$partida['id']])->fetch(PDO::FETCH_ASSOC);
 ksort($pAntes);ksort($pDespues);check_pf($pAntes===$pDespues,'La conversión difiere del recálculo nativo: '.json_encode([$pAntes,$pDespues]));
 check_pf(q_pf('SELECT sub_total_base,sub_total,total_descuento,total_traslados,total_retenciones,total FROM fc_factura WHERE id=?',[$id])->fetch(PDO::FETCH_ASSOC)===$antes,'La factura no coincide con sus cálculos nativos');}
 finally{if($p->inTransaction())$p->rollBack();}
});
caso_pf('vinculo_existente_valida_contenido_es_idempotente_y_no_modifica_factura',function()use($p){
 $r=nuevo_pf()->crear(datos_pf());$p->beginTransaction();
 try{$id=(new \gamboamartin\facturacion\models\_prefactura_factura($p,1))->crear($r,'2026-12-07');$p->commit();}
 catch(Throwable$e){if($p->inTransaction())$p->rollBack();throw$e;}
 $antes=fiscal_pf();$v=nuevo_pf()->vincular_factura($r['id'],1,$id);
 check_pf($v['fc_factura_id']===$id&&!$v['reutilizado'],'No vinculó factura existente');
 check_pf(fiscal_pf()===$antes,'Vincular modificó documento fiscal');
 $nav=new \gamboamartin\facturacion\models\_prefactura_navegacion($p,1,'QA-NAV');
 check_pf(count($nav->accesos())===2,'No ofreció accesos de prefactura autorizados');
 $links=$nav->vinculos([$id,$id,999999]);check_pf(count($links)===1&&isset($links[$id]),'La navegación mezcló facturas de la página');
 parse_str(parse_url($links[$id],PHP_URL_QUERY),$query);check_pf((int)$query['registro_id']===$r['id']&&$query['accion']==='consulta','Vínculo inverso incorrecto');
 $catalogos=nuevo_pf()->catalogos();$cliente=$catalogos['com_sucursal'][0];
 $direccion=q_pf('SELECT dp_calle_pertenece_id FROM com_sucursal WHERE id=1')->fetchColumn();
 try {
  q_pf('UPDATE com_sucursal SET dp_calle_pertenece_id=NULL WHERE id=1');
  $sinDireccion=nuevo_pf()->catalogos()['com_sucursal'];
  check_pf(count($sinDireccion)===1&&(int)$sinDireccion[0]['domicilio_completo']===0,'Se ocultó un cliente activo sin domicilio');
  check_pf($sinDireccion[0]['cat_sat_moneda_id']===$cliente['cat_sat_moneda_id'],'El domicilio incompleto perdió los datos de pago');
 } finally {q_pf('UPDATE com_sucursal SET dp_calle_pertenece_id=? WHERE id=1',[$direccion]);}

 foreach(['cat_sat_metodo_pago_id','cat_sat_forma_pago_id','cat_sat_moneda_id','cat_sat_uso_cfdi_id']as$campo)check_pf(array_key_exists($campo,$cliente)&&is_numeric($cliente[$campo]),'Falta el valor predeterminado del cliente: '.$campo);

 check_pf(nuevo_pf()->vincular_factura($r['id'],1,$id)['reutilizado']===true,'Repetición de vínculo no idempotente');
 $otro=nuevo_pf()->crear(datos_pf());rechaza_pf(fn()=>nuevo_pf()->vincular_factura($otro['id'],1,$id),'Permitió dos prefacturas por factura');
 check_pf(nuevo_pf()->obtener($otro['id'])['estado']==='borrador','Vínculo rechazado congeló documento');
 $d=datos_pf();$d['cabecera']['observaciones']='Un contenido distinto';$distinta=nuevo_pf()->crear($d);
 rechaza_pf(fn()=>nuevo_pf()->vincular_factura($distinta['id'],1,$id),'Aceptó contenido incompatible');
 check_pf(fiscal_pf()===$antes,'Intento incompatible modificó factura');
});
caso_pf('conversion_reutiliza_contacto_y_conserva_destinatarios_revisados',function()use($insert){
 $insert('com_email_cte',['descripcion'=>'cliente@example.invalid']);
 $contactos=(int)q_pf('SELECT COUNT(*) FROM com_email_cte')->fetchColumn();
 $d=datos_pf();$d['correos']=['cliente@example.invalid'];$r=nuevo_pf()->crear($d);
 $v=nuevo_pf()->crear_factura($r['id'],1,'2026-12-07');
 check_pf((int)q_pf('SELECT COUNT(*) FROM com_email_cte')->fetchColumn()===$contactos,'Duplicó contacto existente');
 $correos=q_pf('SELECT c.descripcion FROM fc_email e INNER JOIN com_email_cte c ON c.id=e.com_email_cte_id WHERE e.fc_factura_id=?',[$v['fc_factura_id']])->fetchAll(PDO::FETCH_COLUMN);
 check_pf($correos===['cliente@example.invalid'],'Cambió destinatarios revisados');
});
caso_pf('conversion_exento_retencion_predial_y_relacion_cfdi_nativos',function()use($p,$insert){
 $insert('cat_sat_tipo_factor',['id'=>2,'codigo'=>'Exento','codigo_bis'=>'EXENTO','descripcion_select'=>'EXENTO','alias'=>'EXENTO','descripcion'=>'Exento']);
 $insert('cat_sat_factor',['id'=>2,'codigo'=>'FACTOR-CERO','codigo_bis'=>'FACTOR-CERO','descripcion_select'=>'FACTOR-CERO','alias'=>'FACTOR-CERO','factor'=>'0.000000']);
 $insert('cat_sat_factor',['id'=>3,'codigo'=>'FACTOR-RET','codigo_bis'=>'FACTOR-RET','descripcion_select'=>'FACTOR-RET','alias'=>'FACTOR-RET','factor'=>'0.100000']);
 $insert('cat_sat_tipo_impuesto',['id'=>2,'codigo'=>'001','codigo_bis'=>'ISR','descripcion_select'=>'ISR','alias'=>'ISR','descripcion'=>'ISR']);
 q_pf("UPDATE cat_sat_tipo_relacion SET codigo='04' WHERE id=1");q_pf("UPDATE com_producto SET aplica_predial='activo' WHERE id=1");
 $d=datos_pf();$d['correos']=['cliente@example.invalid'];
 $d['partidas']=[
 ['com_producto_id'=>1,'cantidad'=>'1','valor_unitario'=>'100','descuento'=>'0','descripcion'=>'Servicio exento con predial',
  'cat_sat_obj_imp_id'=>2,'cat_sat_conf_imps_id'=>1,'cuenta_predial'=>'PREDIAL-QA-1',
  'traslados'=>[['cat_sat_tipo_factor_id'=>2,'cat_sat_factor_id'=>2,'cat_sat_tipo_impuesto_id'=>1]],'retenciones'=>[]],
 ['com_producto_id'=>1,'cantidad'=>'1','valor_unitario'=>'100','descuento'=>'0','descripcion'=>'Servicio con traslado y retención',
  'cat_sat_obj_imp_id'=>2,'cat_sat_conf_imps_id'=>1,'cuenta_predial'=>'PREDIAL-QA-2',
  'traslados'=>[['cat_sat_tipo_factor_id'=>1,'cat_sat_factor_id'=>1,'cat_sat_tipo_impuesto_id'=>1]],
  'retenciones'=>[['cat_sat_tipo_factor_id'=>1,'cat_sat_factor_id'=>3,'cat_sat_tipo_impuesto_id'=>2]]],
 ];
 $d['relaciones']=[['cat_sat_tipo_relacion_id'=>1,'fc_factura_id'=>1]];
 $origen=q_pf('SELECT * FROM fc_factura WHERE id=1')->fetch(PDO::FETCH_ASSOC);
 $partidaOrigen=q_pf('SELECT * FROM fc_partida WHERE fc_factura_id=1')->fetchAll(PDO::FETCH_ASSOC);
 try{$r=nuevo_pf()->crear($d);check_pf($r['totales']['total']==='206.00','Totales exento/retención incorrectos');
 $v=convertir_pf($r['id'],1,'2026-12-07');$id=$v['fc_factura_id'];
 $prediales=q_pf('SELECT c.descripcion FROM fc_cuenta_predial c INNER JOIN fc_partida p ON p.id=c.fc_partida_id WHERE p.fc_factura_id=? ORDER BY p.id',[$id])->fetchAll(PDO::FETCH_COLUMN);
 check_pf($prediales===['PREDIAL-QA-1','PREDIAL-QA-2'],'No conservó prediales revisados');
 $exento=q_pf("SELECT t.total FROM fc_traslado t INNER JOIN fc_partida p ON p.id=t.fc_partida_id WHERE p.fc_factura_id=? AND t.cat_sat_tipo_factor_id=2",[$id])->fetchColumn();
 check_pf($exento!==false&&(float)$exento===0.0,'No preservó traslado exento');
 check_pf((float)q_pf('SELECT SUM(t.total) FROM fc_retenido t INNER JOIN fc_partida p ON p.id=t.fc_partida_id WHERE p.fc_factura_id=?',[$id])->fetchColumn()===10.0,'No preservó retención nativa');
 $ref=q_pf('SELECT fr.fc_factura_id FROM fc_relacion r INNER JOIN fc_factura_relacionada fr ON fr.fc_relacion_id=r.id WHERE r.fc_factura_id=?',[$id])->fetchAll(PDO::FETCH_COLUMN);
 check_pf(array_map('intval',$ref)===[1],'No creó relación CFDI nativa');
 check_pf(q_pf('SELECT * FROM fc_factura WHERE id=1')->fetch(PDO::FETCH_ASSOC)===$origen&&q_pf('SELECT * FROM fc_partida WHERE fc_factura_id=1')->fetchAll(PDO::FETCH_ASSOC)===$partidaOrigen,'La relación modificó factura de origen');
 }finally{q_pf("UPDATE com_producto SET aplica_predial='inactivo' WHERE id=1");}
});
caso_pf('busqueda_recupera_factura_antigua_y_trata_comodines_como_texto',function(){
 $base=q_pf('SELECT * FROM fc_factura WHERE id=1')->fetch(PDO::FETCH_ASSOC);unset($base['id']);
 for($i=0;$i<102;$i++){
  $fila=array_replace($base,['codigo'=>$i===0?'UNICO%_QA':($i===1?'UNICOABQA':'RELLENO-QA-'.$i),
   'codigo_bis'=>'RELLENO-BIS-'.$i,'alias'=>'RELLENO-ALIAS-'.$i,'descripcion_select'=>'RELLENO-DESCRIP-'.$i,
   'folio'=>'QA-RELLENO-'.$i,'folio_fiscal'=>'SIN UUID','etapa'=>'ALTA']);
  q_pf('INSERT INTO fc_factura (`'.implode('`,`',array_keys($fila)).'`) VALUES('.implode(',',array_fill(0,count($fila),'?')).')',array_values($fila));
 }
 $normal=nuevo_pf()->catalogos();
 check_pf(!in_array(1,array_map('intval',array_column($normal['fc_factura'],'id')),true),'El fixture no desplazó la factura antigua');
 $buscado=nuevo_pf()->catalogos('QA-000001');
 check_pf(in_array(1,array_map('intval',array_column($buscado['fc_factura'],'id')),true),'No recuperó la factura antigua por folio');
 $literal=nuevo_pf()->catalogos('UNICO%_QA');
 check_pf(count($literal['fc_factura'])===1&&$literal['fc_factura'][0]['codigo']==='UNICO%_QA','La búsqueda interpretó comodines de usuario');
});
caso_pf('folios_migracion_optativa_ignora_hex_y_conserva_historicos',function()use($p){
 q_pf("UPDATE fc_prefactura SET codigo='PF-0123456789ABCDEF01234567' WHERE id=1");
 $antes=q_pf('SELECT id,codigo FROM fc_prefactura ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
 $max=(int)q_pf("SELECT MAX(CAST(SUBSTRING(codigo,4) AS UNSIGNED)) FROM fc_prefactura WHERE SUBSTRING(codigo,4) REGEXP '^[0-9]{1,9}$'")->fetchColumn();
 q_pf('DELETE FROM fc_prefactura_folio_config WHERE id=1');
 $plan=PrefacturaFoliosMigracion::preparar($p,[1]);check_pf($plan['crear_accion']&&$plan['estado']==='PLAN_SOLO_LECTURA','Plan de folios incorrecto');
 rechaza_pf(fn()=>PrefacturaFoliosMigracion::preparar($p,[1],true,fn($j)=>null),'Creó acción sin autorización explícita');
 $j=null;$r=PrefacturaFoliosMigracion::preparar($p,[1],true,function($d)use(&$j){$j=$d;},true);
 check_pf($r['estado']==='APLICADO'&&$j!==null,'No registró migración');
 $cfg=(new \gamboamartin\facturacion\models\_prefactura_folios($p,1))->estado();check_pf($cfg['siguiente']===$max+1,'No inicializó desde folio corto histórico');
 check_pf(q_pf('SELECT id,codigo FROM fc_prefactura ORDER BY id')->fetchAll(PDO::FETCH_ASSOC)===$antes,'Renumeró folios históricos');
 $r2=PrefacturaFoliosMigracion::preparar($p,[1],true,fn($d)=>null);check_pf($r2['filas_nuevas']===[]&&!$r2['configuracion_inicial_creada'],'La segunda instalación reinició o duplicó');
});
caso_pf('folios_configuracion_inicial_reserva_y_rechazo_reutilizados',function()use($p){
 $f=new \gamboamartin\facturacion\models\_prefactura_folios($p,1);$c=$f->estado();$c=$f->configurar(' cot- ',150,$c['revision']);
 $r=nuevo_pf()->crear(datos_pf());check_pf($r['codigo']==='COT-000150','No utilizó prefijo e inicial');$s=nuevo_pf()->crear(datos_pf());check_pf($s['codigo']==='COT-000151','No avanzó consecutivo');
 $c=$f->estado();rechaza_pf(fn()=>$f->configurar('COT-',150,$c['revision']),'Reutilizó número emitido');
 $c=$f->estado();$f->configurar('OTRA-',1,$c['revision']);$nuevo=nuevo_pf()->crear(datos_pf());check_pf($nuevo['codigo']==='OTRA-000001','No cambió serie comercial');
 $c=$f->estado();rechaza_pf(fn()=>$f->configurar('COT-',151,$c['revision']),'Reutilizó numeración al volver a un prefijo');
});
caso_pf('folios_fallo_de_insercion_revierte_contador_y_revision',function()use($p){
 $f=new \gamboamartin\facturacion\models\_prefactura_folios($p,1);$antes=$f->estado();
 $p->beginTransaction();$codigo=$f->reservar();
 try{q_pf('INSERT INTO fc_prefactura(codigo) VALUES(?)',[$codigo]);throw new RuntimeException('Se aceptó alta incompleta');}catch(PDOException){}finally{$p->rollBack();}
 check_pf($f->estado()===$antes,'El fallo consumió el consecutivo');$r=nuevo_pf()->crear(datos_pf());check_pf($r['codigo']===$codigo,'No recuperó el número revertido');
});
caso_pf('folios_dos_conexiones_serializan_y_configuracion_detecta_cambios',function()use($p){
 $f=new \gamboamartin\facturacion\models\_prefactura_folios($p,1);$viejo=$f->estado();$b=conexion_pf();$b->exec('SET SESSION innodb_lock_wait_timeout=1');
 $p->beginTransaction();$a=$f->reservar();$b->beginTransaction();$bloqueado=false;
 try{(new \gamboamartin\facturacion\models\_prefactura_folios($b,1))->reservar();}catch(PDOException$e){$bloqueado=(int)($e->errorInfo[1]??0)===1205;}finally{if($b->inTransaction())$b->rollBack();$p->rollBack();}
 check_pf($bloqueado,'Dos conexiones no se serializaron');check_pf($f->estado()===$viejo,'Un bloqueo alteró contador');
 nuevo_pf()->crear(datos_pf());rechaza_pf(fn()=>$f->configurar('OTRA-',50,$viejo['revision']),'Aceptó configuración obsoleta');
 $c=$f->estado();$f->configurar('LIM-',999999999,$c['revision']);$r=nuevo_pf()->crear(datos_pf());check_pf($r['codigo']==='LIM-999999999','Falló último folio');rechaza_pf(fn()=>nuevo_pf()->crear(datos_pf()),'Desbordó consecutivo');
 $c=$f->estado();$f->configurar('FINAL-',1,$c['revision']);
});
caso_pf('folios_permiso_revocado_y_reversa_preservan_contador',function()use($p){
 $f=new \gamboamartin\facturacion\models\_prefactura_folios($p,1);$c=$f->estado();$accion=q_pf("SELECT a.id FROM adm_accion a JOIN adm_seccion s ON s.id=a.adm_seccion_id WHERE s.descripcion='fc_prefactura' AND a.descripcion='configurar_folios'")->fetchColumn();
 q_pf('UPDATE adm_accion_grupo SET status=? WHERE adm_accion_id=?',['inactivo',$accion]);try{rechaza_pf(fn()=>$f->configurar('MAL-',1,$c['revision']),'Configuró sin permiso');}finally{q_pf('UPDATE adm_accion_grupo SET status=? WHERE adm_accion_id=?',['activo',$accion]);}
 check_pf($f->estado()===$c,'Permiso revocado cambió contador');
 // Diario vacío de una repetición no elimina ninguna fila y conserva numeración.
 $j=PrefacturaFoliosMigracion::preparar($p,[1],true,fn($d)=>null);$r=PrefacturaFoliosMigracion::revertir($p,$j);check_pf($r['configuracion_conservada']&&$f->estado()===$c,'Reversa reinició numeración');
});
require __DIR__.'/validacion_migracion_escenarios.php';
require __DIR__.'/validacion_escenarios.php';
require __DIR__.'/evidencia_migracion_escenarios.php';
require __DIR__.'/evidencia_escenarios.php';
$clases=[];
foreach([fc_prefactura::class,_prefactura_acceso::class,
 \gamboamartin\facturacion\models\_prefactura_evidencia::class,\gamboamartin\facturacion\models\_prefactura_evidencia_archivo::class,
 \gamboamartin\facturacion\models\_prefactura_validacion::class,\gamboamartin\facturacion\models\_prefactura_validacion_reglas::class,
 \gamboamartin\facturacion\models\_prefactura_validacion_documento::class,\gamboamartin\facturacion\models\_prefactura_validacion_guardia::class,
 \gamboamartin\facturacion\models\_prefactura::class,\gamboamartin\facturacion\models\_prefactura_factura::class,
 \gamboamartin\facturacion\models\_prefactura_factura_nativa::class,\gamboamartin\facturacion\models\_prefactura_partida_nativa::class,
 \gamboamartin\facturacion\models\_prefactura_predial_nativo::class,\gamboamartin\facturacion\models\_prefactura_baja_factura::class,
 \gamboamartin\facturacion\models\fc_factura::class,\gamboamartin\facturacion\models\_transacciones_fc::class,
 \gamboamartin\facturacion\models\fc_partida::class,\gamboamartin\facturacion\models\_partida::class,
 \gamboamartin\facturacion\models\fc_traslado::class,\gamboamartin\facturacion\models\fc_retenido::class,
 \gamboamartin\facturacion\models\fc_cuenta_predial::class,\gamboamartin\facturacion\models\fc_email::class,
 \gamboamartin\facturacion\models\fc_relacion::class,\gamboamartin\facturacion\models\fc_factura_relacionada::class,
 \gamboamartin\comercial\models\com_email_cte::class,\base\orm\modelo::class,\base\orm\_modelo_parent::class,errores::class]as$clase){
 $f=(new ReflectionClass($clase))->getFileName();check_pf(is_string($f)&&str_starts_with($f,'/var/www/html/facturacion/'),'Clase doble o fuera de aplicación');
 $clases[$clase]=['archivo'=>$f,'sha256'=>hash_file('sha256',$f)];
}
echo json_encode(['estado'=>'PASS_PREFACTURA_SQL_CASOS','casos'=>$casos,'aserciones'=>$aserciones,
 'alcance'=>'Servicio, ACL, migración y SQL reales. Conversión ORM se verifica en escenario específico; no operaciones PAC.',
 'pac_real'=>false,'clases_reales'=>$clases],JSON_THROW_ON_ERROR);
