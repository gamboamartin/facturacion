<?php
declare(strict_types=1);
use PHPUnit\Framework\TestCase;
use gamboamartin\errores\errores;
use gamboamartin\facturacion\models\{_transacciones_fc,_descarga_documentos,_descarga_lote};
final class DescargaMasivaControladorTest extends TestCase {
 private object $ctl;
 private DescargaAclPDO $db;
 private string $base;
 protected function setUp():void {
  require __DIR__.'/soporte_controlador.php';
  require RAIZ_REPOSITORIO_PRUEBAS.'/controllers/_descarga_masiva.php';
  $this->ctl=new class {use \gamboamartin\facturacion\controllers\_descarga_masiva;public PDO $link;public string $tabla='fc_factura',$accion='lista';public object $modelo;public array $datatable=['filtro'=>['fc_factura.folio']];public function config():void {$this->inicializa_descarga_masiva();}};
  $this->db=new DescargaAclPDO();$this->ctl->link=$this->db;$this->ctl->modelo=new _transacciones_fc();
  $this->base=sys_get_temp_dir().'/qa-descarga-ctl-'.bin2hex(random_bytes(8));mkdir($this->base);\config\generales::$base=$this->base;
  $_SESSION=['usuario_id'=>8,'descarga_masiva_csrf'=>'QA-CSRF'];$_GET=['session_id'=>'QA-SESSION','adm_menu_id'=>'44'];$_POST=['op'=>'iniciar','csrf'=>'QA-CSRF','seleccion'=>'manual','ids'=>[7,8],'modo'=>'xml'];$_SERVER['REQUEST_METHOD']='POST';$_SERVER['CONTENT_TYPE']='application/x-www-form-urlencoded';http_response_code(200);errores::$error=false;
 }
 protected function tearDown():void {foreach(glob($this->base.'/spool/*')?:[]as$f)unlink($f);foreach(glob($this->base.'/spool/.*')?:[]as$f)if(is_file($f))unlink($f);if(is_dir($this->base.'/spool'))rmdir($this->base.'/spool');rmdir($this->base);}
 private function endpoint():array {return$this->ctl->descarga_masiva(false,false);}
 public function testGetNoPuedeIniciarProcesarNiCancelarTrabajos():void {
  $_SERVER['REQUEST_METHOD']='GET';foreach(['iniciar','procesar','cancelar']as$op){$_GET['op']=$op;$r=$this->endpoint();self::assertFalse($r['ok']);self::assertSame(405,http_response_code());}
  self::assertSame([],_descarga_lote::$calls);self::assertSame([],_descarga_documentos::$calls);
 }
 public function testPostRechazaCsrfAusenteArrayIncorrectoOVacio():void {
  foreach([null,[], 'OTRO','']as$csrf){$_POST['csrf']=$csrf;$r=$this->endpoint();self::assertFalse($r['ok']);self::assertSame(403,http_response_code());}
  self::assertSame([],_descarga_lote::$calls);
 }
 public function testUsuarioSinSesionNoConsultaAclNiCreaTrabajos():void {unset($_SESSION['usuario_id']);$r=$this->endpoint();self::assertFalse($r['ok']);self::assertSame(403,http_response_code());self::assertSame([],$this->db->consultas);self::assertSame([],_descarga_lote::$calls);}
 public function testAclExigeUsuarioGrupoPermisoAccionSeccionActivos():void {
  $this->db->permisos=[];$r=$this->endpoint();self::assertFalse($r['ok']);self::assertSame(403,http_response_code());[$sql,$params]=$this->db->consultas[0];foreach(["u.status='activo'","g.status='activo'","p.status='activo'","a.status='activo'","s.status='activo'","a.seguridad='activo'"]as$clause)self::assertStringContainsString($clause,$sql);self::assertSame([8,'fc_factura'],$params);self::assertSame([],_descarga_lote::$calls);
 }
 public function testPermisoXmlNoAutorizaPdfNiAmbos():void {
  $this->db->permisos=['lista','descarga_masiva','descarga_xml'];foreach(['pdf','ambos']as$modo){$_POST['modo']=$modo;$r=$this->endpoint();self::assertFalse($r['ok']);self::assertSame(403,http_response_code());}self::assertSame([],_descarga_documentos::$calls);
 }
 public function testPermisoPdfNoAutorizaXml():void {$this->db->permisos=['lista','descarga_masiva','genera_pdf'];$r=$this->endpoint();self::assertFalse($r['ok']);self::assertSame(403,http_response_code());}
 public function testInicioManualConservaOwnerSeccionSesionYNoResuelveDocumentos():void {
  $_POST['usuario_id']=999;$_POST['seccion']='fc_nota_credito';$r=$this->endpoint();self::assertTrue($r['ok']);self::assertSame(200,http_response_code());self::assertSame([['manual',[7,8]]],_descarga_documentos::$calls);self::assertSame(['construct',8,'fc_factura',session_id().'|QA-SESSION'],_descarga_lote::$calls[0]);self::assertSame(['iniciar',[7,8],'xml'],_descarga_lote::$calls[1]);self::assertFalse(errores::$error);
 }
 public function testInicioFiltradoPasaDtoSinConvertirloEnSql():void {$_POST['seleccion']='filtrados';$_POST['filtros']=['folio'=>'A-','rfc'=>'XAXX'];self::assertTrue($this->endpoint()['ok']);self::assertSame([['filtrados',$_POST['filtros']]],_descarga_documentos::$calls);self::assertSame(['iniciar',[3,4],'xml'],_descarga_lote::$calls[1]);}
 public function testTokenArrayYMetodoNoPermitidoNoInvocanMotor():void {$_POST['token']=[];self::assertFalse($this->endpoint()['ok']);self::assertSame(422,http_response_code());self::assertSame([],_descarga_documentos::$calls);$_SERVER['REQUEST_METHOD']='PUT';self::assertFalse($this->endpoint()['ok']);self::assertSame(405,http_response_code());}
 public function testEstadoGetYCancelarPostTienenContratoJsonSinPdfNiEmision():void {
  $_SERVER['REQUEST_METHOD']='GET';$_GET+=['op'=>'estado','token'=>'QA-TOKEN'];$r=$this->endpoint();self::assertTrue($r['ok']);self::assertSame('pendiente',$r['trabajo']['estado']);
  $_SERVER['REQUEST_METHOD']='POST';$_POST=['op'=>'cancelar','token'=>'QA-TOKEN','csrf'=>'QA-CSRF'];$r=$this->endpoint();self::assertTrue($r['ok']);self::assertSame('cancelado',$r['trabajo']['estado']);self::assertSame([],_descarga_documentos::$calls);
 }
 public function testProcesarXmlNoInicializaModelosPdf():void {$_POST=['op'=>'procesar','token'=>'QA-TOKEN','csrf'=>'QA-CSRF'];$r=$this->endpoint();self::assertTrue($r['ok']);self::assertSame('listo',$r['trabajo']['estado']);self::assertSame(['procesar','QA-TOKEN'],_descarga_lote::$calls[2]);self::assertSame([],_descarga_documentos::$calls);}
 public function testConfigSoloMuestraFormatosPermitidosYConservaContexto():void {$this->db->permisos=['lista','descarga_masiva','descarga_xml'];$this->ctl->config();$c=$this->ctl->descarga_masiva_config;self::assertSame(['xml'],$c['formatos']);self::assertSame(1000,$c['limite']);self::assertSame('QA-CSRF',$c['csrf']);parse_str(parse_url($c['url'],PHP_URL_QUERY),$q);self::assertSame(['seccion'=>'fc_factura','accion'=>'descarga_masiva','header'=>'0','ws'=>'1','session_id'=>'QA-SESSION','adm_menu_id'=>'44'],$q);}
 public function testConfigNoSeExponeFueraListaOSinPermiso():void {$this->ctl->accion='modifica';$this->ctl->config();self::assertSame([],$this->ctl->descarga_masiva_config);$this->ctl->accion='lista';$this->db->permisos=[];$this->ctl->config();self::assertSame([],$this->ctl->descarga_masiva_config);}
 public function testPdfUsaFactoryFormatoParticularYSpoolSinReferenciasBd():void {
  require RAIZ_REPOSITORIO_PRUEBAS.'/orm/_salida_pdf_temporal.php';
  require __DIR__.'/soporte_pdf.php';
  require_once RAIZ_REPOSITORIO_PRUEBAS.'/orm/_formato_pdf_comprobante.php';
  require RAIZ_REPOSITORIO_PRUEBAS.'/controllers/_doctos.php';
  mkdir($this->base.'/spool',0700);
  $method=new ReflectionMethod($this->ctl,'pdf_descarga');
  foreach([['','',\gamboamartin\facturacion\models\_pdf::class],['aguaban','',\gamboamartin\facturacion\models\_PDF\aguaban\_factura_and_nota_credito::class],['aguaban','finarq',\gamboamartin\facturacion\models\_pdf::class]]as[$custom,$formato,$class]) {
   \config\generales::$custom=$custom;\config\generales::$formato=$formato;
   $doc=new \gamboamartin\facturacion\models\fc_factura_documento($this->db);
   $path=$method->invoke($this->ctl,7,$doc,$this->base.'/spool');
   self::assertMatchesRegularExpression('~^'.preg_quote($this->base.'/spool/','~').'\\.render-[a-f0-9]{32}\\.pdf$~',$path);
   self::assertSame(0600,fileperms($path)&0777);self::assertStringStartsWith('%PDF-',file_get_contents($path));
   $call=\gamboamartin\facturacion\models\_pdf::$calls[array_key_last(\gamboamartin\facturacion\models\_pdf::$calls)];
   self::assertSame($class,$call['clase']);$args=$call['argumentos'];self::assertFalse($args['descarga']);self::assertFalse($args['guarda']);
   self::assertSame($this->db,$args['link']);self::assertSame($doc,$args['modelo_documento']);self::assertSame($this->ctl->modelo,$args['modelo_entidad']);self::assertSame(7,$args['registro_id']);
   self::assertArrayHasKey('modelo_sellado',$args);self::assertArrayNotHasKey('modelo_sello',$args);self::assertArrayNotHasKey('row_entidad_id',$args);
   self::assertSame([],$this->db->consultas);self::assertDirectoryDoesNotExist($this->base.'/archivos');
  }
 }

 public function testProcesarPdfCalientaModelosAntesDeProcesarTrabajo():void {
  _descarga_lote::$modo='pdf';$_POST=['op'=>'procesar','token'=>'QA-TOKEN','csrf'=>'QA-CSRF'];
  self::assertTrue($this->endpoint()['ok']);
  $steps=array_column(_descarga_lote::$calls,0);
  self::assertSame(['construct','estado',...array_fill(0,8,'modelo_pdf'),'procesar'],$steps);
 }

}
