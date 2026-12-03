<?php
declare(strict_types=1);
use gamboamartin\errores\errores;
use gamboamartin\facturacion\models\{_descarga_documentos,_descarga_lote,fc_factura,fc_nota_credito,fc_complemento_pago,
    fc_factura_documento,fc_nota_credito_documento,fc_complemento_pago_documento};
if(readlink('/proc/self/ns/net')===getenv('QA_HOST_NET_NS')||!is_file('/qa-instance-id'))throw new RuntimeException('Se requiere aislamiento.');
$root='/var/www/html/facturacion';require $root.'/config/database.php';require $root.'/config/generales.php';
$loader=require $root.'/vendor/autoload.php';
foreach(json_decode(file_get_contents($root.'/composer.json'),true)['autoload']['psr-4']as$prefix=>$path)$loader->addPsr4($prefix,$root.'/'.$path,true);
require $root.'/pruebas/complemento_orm_real/fixture.php';require $root.'/tools/migrations/_descarga_masiva_permisos.php';
$p=new PDO('mysql:unix_socket=/run/mysqld/mysqld.sock;dbname=qa_csd_integral;charset=utf8mb4','root','',[
    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);$p->exec("SET SESSION sql_mode=''");
$cases=[];$assertions=0;$failure=null;ob_start();
function check(bool $v,string $m):void{global$assertions;$assertions++;if(!$v)throw new RuntimeException($m);}
function caso(string $n,callable $fn):void{global$cases;errores::$error=false;$fn();check(!errores::$error,'Error global inesperado');$cases[]=$n;}
function rechazo(callable $fn):void{try{$fn();throw new LogicException('Debió rechazar');}catch(InvalidArgumentException|RuntimeException $e){check($e->getMessage()!=='','Error claro');}}
function estado(PDO$p,array$tablas):array{$r=[];foreach($tablas as$t)$r[$t]=$p->query('SELECT * FROM '.$t.' ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);return$r;}
try{
 $insert=fixture_cp_orm($p);$schema=json_decode(file_get_contents($root.'/pruebas/complemento_orm_real/esquema.json'),true)['tables'];
 $ddl=$schema['fc_complemento_pago_documento']['ddl'];
 foreach(['fc_factura','fc_nota_credito']as$t)$p->exec(str_replace('fc_complemento_pago',$t,$ddl));
 // Sólo catálogo ficticio de permisos; se crea independientemente de los catálogos fiscales.
 $p->exec("CREATE TABLE adm_accion_grupo(id BIGINT AUTO_INCREMENT PRIMARY KEY,adm_accion_id BIGINT,adm_grupo_id BIGINT,codigo VARCHAR(200),descripcion VARCHAR(200),status VARCHAR(20),predeterminado VARCHAR(20),usuario_alta_id INT,usuario_update_id INT)");
 foreach([2,6,7]as$id)$insert('adm_grupo',['id'=>$id,'codigo'=>'QA-GRUPO-'.$id,'descripcion'=>'QA PERFIL '.$id]);
 $secciones=[];$acciones=[];$n=10;
 foreach(DescargaMasivaPermisos::SECCIONES as$s){
  $id=$s==='fc_complemento_pago'?1:$n++;if($id!==1)$insert('adm_seccion',['id'=>$id,'descripcion'=>$s,'codigo'=>'QA-'.$s]);$secciones[$s]=$id;
  foreach(['lista','descarga_xml','genera_pdf']as$a){$id=$n++;$insert('adm_accion',['id'=>$id,'descripcion'=>$a,'codigo'=>'QA-'.$s.'-'.$a,'adm_seccion_id'=>$secciones[$s],'seguridad'=>'activo','es_view'=>'inactivo','es_lista'=>'inactivo']);$acciones[$s][$a]=$id;
   foreach([2,6]as$g){$q=$p->prepare("INSERT INTO adm_accion_grupo(adm_accion_id,adm_grupo_id,codigo,descripcion,status,predeterminado,usuario_alta_id,usuario_update_id)VALUES(?,?,?,'QA','activo','inactivo',1,1)");$q->execute([$id,$g,$id.'.'.$g]);}
  }
 }
 $catalogos=['adm_accion','adm_accion_grupo','adm_usuario','adm_grupo'];
 caso('plan_permisos_sin_escrituras',function()use($p,$catalogos){$antes=estado($p,$catalogos);$r=DescargaMasivaPermisos::preparar($p,[2,6]);check(count($r['pendientes'])===9,'Plan esperado3acciones6grants');check(estado($p,$catalogos)===$antes,'Plan escribió');});
 caso('diario_fallido_revierte_catalogos',function()use($p,$catalogos){$antes=estado($p,$catalogos);rechazo(fn()=>DescargaMasivaPermisos::preparar($p,[2,6],true,fn()=>throw new RuntimeException('QA fallo diario')));check(estado($p,$catalogos)===$antes,'Cambió catálogo sin diario');});
 $antes=estado($p,$catalogos);$diario=null;
 caso('habilitacion_explicita_conserva_usuarios_y_formatos',function()use($p,$catalogos,$antes,&$diario){$diario=DescargaMasivaPermisos::preparar($p,[2,6],true,function($r)use($p){check($p->inTransaction(),'Diario trascommit');});check(count($diario['acciones_creadas'])===3&&count($diario['permisos_creados'])===6,'Cambios fuera de alcance');$despues=estado($p,$catalogos);check($despues['adm_usuario']===$antes['adm_usuario']&&$despues['adm_grupo']===$antes['adm_grupo'],'Cambió perfiles');check((int)$p->query('SELECT COUNT(*) FROM adm_accion_grupo WHERE adm_grupo_id=7')->fetchColumn()===0,'Amplió perfil no solicitado');});
 caso('migracion_idempotente_y_reversa_exacta',function()use($p,$catalogos,$antes,&$diario){$actual=estado($p,$catalogos);$r=DescargaMasivaPermisos::preparar($p,[2,6],true,fn($r)=>null);check($r['pendientes']===[]&&estado($p,$catalogos)===$actual,'No idempotente');DescargaMasivaPermisos::revertir($p,$diario);check(estado($p,$catalogos)===$antes,'Reversa no exacta');});
 caso('permiso_revocado_no_se_reactiva',function()use($p,$catalogos){$d=DescargaMasivaPermisos::preparar($p,[2,6],true,fn($r)=>null);$id=$d['permisos_creados'][0];$p->exec("UPDATE adm_accion_grupo SET status='inactivo' WHERE id=".(int)$id);$a=estado($p,$catalogos);rechazo(fn()=>DescargaMasivaPermisos::preparar($p,[2,6],true,fn($r)=>null));check(estado($p,$catalogos)===$a,'Reactivó revocado');$p->exec("UPDATE adm_accion_grupo SET status='activo' WHERE id=".(int)$id);});
 caso('perfil_sin_descargas_previas_no_recibe_acceso',function()use($p,$catalogos){$antes=estado($p,$catalogos);rechazo(fn()=>DescargaMasivaPermisos::preparar($p,[7],true,fn($r)=>null));check(estado($p,$catalogos)===$antes,'Amplió perfil');});
 caso('lote_no_reactiva_formato_xml_revocado',function()use($p,$acciones){$id=$acciones['fc_factura']['descarga_xml'];$p->exec('UPDATE adm_accion_grupo SET status=\'inactivo\' WHERE adm_grupo_id=6 AND adm_accion_id='.(int)$id);DescargaMasivaPermisos::preparar($p,[2,6],true,fn($r)=>null);check($p->query('SELECT status FROM adm_accion_grupo WHERE adm_grupo_id=6 AND adm_accion_id='.(int)$id)->fetchColumn()==='inactivo','Reactivó formato');$p->exec('UPDATE adm_accion_grupo SET status=\'activo\' WHERE adm_grupo_id=6 AND adm_accion_id='.(int)$id);});
 $p->exec("UPDATE doc_tipo_documento SET descripcion='xml_sin_timbrar' WHERE id=1");
 $archivos=$root.'/archivos';$uuid='00000000-0000-4000-8000-000000000001';
 $xml='<?xml version="1.0"?><cfdi:Comprobante xmlns:cfdi="http://www.sat.gob.mx/cfd/4"><cfdi:Complemento><tfd:TimbreFiscalDigital xmlns:tfd="http://www.sat.gob.mx/TimbreFiscalDigital" UUID="'.$uuid.'"/></cfdi:Complemento></cfdi:Comprobante>';
 file_put_contents($archivos.'/oficial.xml',$xml);file_put_contents($archivos.'/pdf.pdf',"%PDF-1.4\nQA SIN VALIDEZ\n");
 $insert('doc_documento',['id'=>2,'codigo'=>'QA-XML-DOC','codigo_bis'=>'QA-XML-DOC','descripcion'=>'QA XML','doc_tipo_documento_id'=>1,'ruta_absoluta'=>$archivos.'/oficial.xml']);
 foreach(['fc_factura','fc_nota_credito','fc_complemento_pago']as$t){
  if(!(int)$p->query('SELECT COUNT(*) FROM '.$t.' WHERE id=1')->fetchColumn())$insert($t,['id'=>1,'codigo'=>'QA-'.$t,'codigo_bis'=>'QA-'.$t,'folio'=>'QA-000001','folio_fiscal'=>$uuid,'etapa'=>'TIMBRADO']);
  $p->exec("UPDATE $t SET folio_fiscal='$uuid',etapa='TIMBRADO',folio='QA-000001',total=100 WHERE id=1");
  $datos=['id'=>2,'codigo'=>'QA-LINK-'.$t,'codigo_bis'=>'QA-LINK-'.$t,'alias'=>'QA-LINK-'.$t,'descripcion'=>'QA-LINK-'.$t,'descripcion_select'=>'QA-LINK-'.$t,'status'=>'activo','usuario_alta_id'=>1,'usuario_update_id'=>1,$t.'_id'=>1,'doc_documento_id'=>2];$q=$p->prepare('INSERT INTO '.$t.'_documento (`'.implode('`,`',array_keys($datos)).'`) VALUES ('.implode(',',array_fill(0,count($datos),'?')).')');$q->execute(array_values($datos));
 }
 $fiscales=['fc_factura','fc_nota_credito','fc_complemento_pago','fc_factura_documento','fc_nota_credito_documento','fc_complemento_pago_documento','doc_documento'];$inicial=estado($p,$fiscales);
 foreach(['fc_factura','fc_nota_credito','fc_complemento_pago']as$t){
  $mc='gamboamartin\\facturacion\\models\\'.$t;$dc=$mc.'_documento';$m=new$mc($p);$d=new$dc($p);$pdfs=0;
  $adaptador=new _descarga_documentos($m,$d,function($id)use(&$pdfs,$archivos){$pdfs++;return$archivos.'/pdf.pdf';},$archivos,[$t.'.folio','com_cliente.rfc']);
  caso($t.'_seleccion_y_xml_oficial_sin_generar_pdf',function()use($adaptador,&$pdfs){check($adaptador->seleccionar(['folio'=>'QA-000001','total'=>'100','rfc'=>'XAXX010101000','fecha_inicio'=>'2000-01-01','fecha_fin'=>'2099-01-01','busqueda'=>'QA'])===[1],'Selección incorrecta');check($adaptador->validar_seleccion([1])===[1],'Manual incorrecta');$r=$adaptador->resolver(1,'xml');check(isset($r['archivos']['xml'])&&$r['situacion_fiscal']==='timbrado'&&$pdfs===0,'XML no corresponde');});
  caso($t.'_id_ajeno_y_busqueda_inyectada_rechazados',function()use($adaptador){rechazo(fn()=>$adaptador->validar_seleccion([999]));rechazo(fn()=>$adaptador->seleccionar(['folio'=>"' OR 1=1 --"]));check(($adaptador->resolver(999,'ambos')['errores']['xml']??'')==='NO_AUTORIZADO','ID no disponible no restringido');});
 }
 caso('descarga_no_modifica_comprobantes_o_referencias',function()use($p,$fiscales,$inicial){check(estado($p,$fiscales)===$inicial,'Modificó documentos fiscales');});
}catch(Throwable$e){$failure=['clase'=>get_class($e),'mensaje'=>$e->getMessage(),'modelo'=>errores::$out??[]];}
finally{$out=ob_get_clean();}
echo json_encode(['estado'=>$failure===null&&$out===''?'PASS_DESCARGA_MASIVA_SQL_CASOS':'FAIL_DESCARGA_MASIVA_SQL_CASOS','casos'=>$cases,'casos_ejecutados'=>count($cases),'aserciones'=>$assertions,'fallo'=>$failure,'salida_interna'=>$out,'smtp_envios'=>0,'pac_llamadas'=>0]);
exit($failure===null&&$out===''?0:1);
