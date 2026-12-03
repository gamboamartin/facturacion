<?php
declare(strict_types=1);
use PHPUnit\Framework\TestCase;
use gamboamartin\errores\errores;
use gamboamartin\facturacion\models\{_descarga_documentos,_transacciones_fc,_doc};
final class DescargaDocumentosTest extends TestCase {
 private _transacciones_fc $modelo;
 private _doc $docs;
 private _descarga_documentos $adaptador;
 private string $base;
 private int $pdfCalls=0;
 protected function setUp():void {
  require __DIR__.'/soporte_documentos.php';
  require RAIZ_REPOSITORIO_PRUEBAS.'/orm/_descarga_lote.php';
  require RAIZ_REPOSITORIO_PRUEBAS.'/orm/_descarga_documentos.php';
  $this->base=sys_get_temp_dir().'/qa-descarga-doc-'.bin2hex(random_bytes(8));mkdir($this->base.'/archivos',0700,true);
  $this->modelo=new _transacciones_fc();$this->docs=new _doc('fc_factura_documento');
  $this->adaptador=$this->nuevo();errores::$error=false;
 }
 protected function tearDown():void {$this->borrar($this->base);}
 private function borrar(string $path):void {if(is_link($path)||is_file($path)){unlink($path);return;}if(is_dir($path)){foreach(new DirectoryIterator($path)as$f)if(!$f->isDot())$this->borrar($f->getPathname());rmdir($path);}}
 private function nuevo(?callable $pdf=null,array $columnas=['fc_factura.folio','com_cliente.rfc']):_descarga_documentos {
  return new _descarga_documentos($this->modelo,$this->docs,$pdf??function($id){$this->pdfCalls++;return $this->base.'/archivos/test.pdf';},$this->base.'/archivos',$columnas);
 }
 private function registro(string $uuid='',string $etapa='ALTA'):void {$this->modelo->respuestas[]=['registros'=>[['fc_factura_id'=>7,'fc_factura_folio'=>'A-7','fc_factura_folio_fiscal'=>$uuid,'fc_factura_etapa'=>$etapa]]];}
 private function archivoXml(string $contenido,?string $ruta=null):string {$ruta??=$this->base.'/archivos/test.xml';file_put_contents($ruta,$contenido);$this->docs->respuestas[]=['registros'=>[['doc_documento_ruta_absoluta'=>$ruta]]];return$ruta;}
 private static function xml(string $uuid=''):string {return '<cfdi:Comprobante xmlns:cfdi="http://www.sat.gob.mx/cfd/4">'.($uuid!==''?'<cfdi:Complemento><tfd:TimbreFiscalDigital xmlns:tfd="http://www.sat.gob.mx/TimbreFiscalDigital" UUID="'.$uuid.'"/></cfdi:Complemento>':'').'</cfdi:Comprobante>';}
 private function rechaza(callable $fn,string $class=InvalidArgumentException::class):void {try{$fn();self::fail('Debía rechazar la entrada.');}catch(Throwable $e){self::assertInstanceOf($class,$e);}}
 public function testFiltrosVisiblesUsanProyeccionLimiteOrdenYContratosOrm():void {
  $this->modelo->respuestas[]=['registros'=>[['fc_factura_id'=>9],['fc_factura_id'=>7]]];
  self::assertSame([9,7],$this->adaptador->seleccionar(['folio'=>" A' ",'total'=>'20','rfc'=>'XAXX','fecha_inicio'=>'2026-12-01','fecha_fin'=>'2026-12-03','busqueda'=>'cliente']));
  $p=$this->modelo->consultas[0];self::assertSame(['fc_factura_id'],$p['columnas']);self::assertFalse($p['con_sq']);self::assertSame(1001,$p['limit']);self::assertSame(['fc_factura.id'=>'DESC'],$p['order']);
  self::assertSame(['valor1'=>'2026-12-01 00:00:00','valor2'=>'2026-12-03 23:59:59'],$p['filtro_rango']['fc_factura.fecha']);
  self::assertSame(['operador'=>'LIKE','valor'=>"%A\\'%",'comparacion'=>'AND'],$p['filtro_extra'][0]['fc_factura.folio']);
  self::assertSame('LIKE',$p['filtro_especial'][0]['fc_factura.folio']['operador']);self::assertSame('OR',$p['filtro_especial'][1]['com_cliente.rfc']['comparacion']);self::assertSame('%cliente%',$p['filtro_especial'][1]['com_cliente.rfc']['valor']);
  self::assertArrayNotHasKey('filtro_seguridad',$p);
 }
 public function testFiltrosNoAceptanColumnasTiposNulosNiFechasImposibles():void {
  foreach([['sql'=>'1=1'],['folio'=>[]],['rfc'=>"X\0Y"],['busqueda'=>str_repeat('a',256)],['fecha_inicio'=>'2026-02-30'],['fecha_inicio'=>'2026-12-03','fecha_fin'=>'2026-12-01']]as$input)$this->rechaza(fn()=>$this->adaptador->seleccionar($input));
  self::assertSame([],$this->modelo->consultas);
 }
 public function testMasDeMilResultadosYBusquedaNoConfiableSeRechazan():void {
  $this->modelo->respuestas[]=['registros'=>array_map(fn($id)=>['fc_factura_id'=>$id],range(1,1001))];$this->rechaza(fn()=>$this->adaptador->seleccionar([]));
  $inseguro=$this->nuevo(columnas:['fc_factura.folio; DROP TABLE x']);$this->rechaza(fn()=>$inseguro->seleccionar(['busqueda'=>'qa']),RuntimeException::class);
 }
 public function testSeleccionManualVerificaInDeUnSoloLoteConSeguridadDelModelo():void {
  $this->modelo->respuestas[]=['registros'=>[['fc_factura_id'=>1],['fc_factura_id'=>2]]];self::assertSame([1,2],$this->adaptador->validar_seleccion(['1',2,1]));
  self::assertCount(1,$this->modelo->consultas);$p=$this->modelo->consultas[0];self::assertSame(['llave'=>'fc_factura.id','values'=>[1,2]],$p['in']);self::assertFalse($p['con_sq']);self::assertSame(1000,$p['limit']);
  $this->modelo->respuestas[]=['registros'=>[['fc_factura_id'=>1]]];$this->rechaza(fn()=>$this->adaptador->validar_seleccion([1,3]));
 }
 public function testErrorOrmEnSeleccionNoSeConfundeConVacio():void {$this->modelo->respuestas[]=['error'=>true];$this->rechaza(fn()=>$this->adaptador->seleccionar([]),RuntimeException::class);}
 public function testXmlCfdiBorradorYTimbreUuidCorrectoOSinCoincidencia():void {
  self::assertSame('',_descarga_documentos::xml_valido(self::xml(),''));self::assertSame('',_descarga_documentos::xml_valido(self::xml('ABC-QA'),'abc-qa'));
  self::assertSame('UUID_NO_COINCIDE',_descarga_documentos::xml_valido(self::xml('ABC-QA'),'OTRO'));self::assertSame('UUID_NO_COINCIDE',_descarga_documentos::xml_valido(self::xml('ABC-QA'),''));self::assertSame('UUID_NO_COINCIDE',_descarga_documentos::xml_valido(self::xml(),'ABC-QA'));
 }
 public function testXmlNoAceptaHtmlDoctypeEntidadesNiTimbresMultiples():void {
  foreach(['<html/>','<Comprobante/>','<!DOCTYPE cfdi:Comprobante [<!ENTITY xxe SYSTEM "file:///etc/passwd">]>'.self::xml(),'<!ENTITY externo SYSTEM "http://invalid.test">'.self::xml(),'<cfdi:Comprobante']as$xml)self::assertSame('XML_NO_VALIDO',_descarga_documentos::xml_valido($xml,''));
  $xml=str_replace('</cfdi:Comprobante>','<tfd:TimbreFiscalDigital xmlns:tfd="http://www.sat.gob.mx/TimbreFiscalDigital" UUID="ABC-QA"/></cfdi:Comprobante>',self::xml('ABC-QA'));self::assertSame('UUID_NO_COINCIDE',_descarga_documentos::xml_valido($xml,'ABC-QA'));
 }
 public function testModoXmlNuncaGeneraPdfYConservaBorrador():void {
  $this->registro('SIN UUID');$path=$this->archivoXml(self::xml());$r=$this->adaptador->resolver(7,'xml');self::assertSame(['xml'=>$path],$r['archivos']);self::assertSame('sin_timbrar',$r['situacion_fiscal']);self::assertSame(0,$this->pdfCalls);
  $p=$this->modelo->consultas[0];self::assertFalse($p['con_sq']);self::assertSame(['fc_factura.id'=>7],$p['filtro']);self::assertSame(1,$p['limit']);
 }
 public function testRutasFueraDeRaizSymlinkYTraversalNoSeLeen():void {
  file_put_contents($this->base.'/externo.xml',self::xml());symlink($this->base.'/externo.xml',$this->base.'/archivos/link.xml');
  foreach([$this->base.'/externo.xml',$this->base.'/archivos/link.xml',$this->base.'/archivos/../externo.xml']as$path){$this->registro();$this->docs->respuestas[]=['registros'=>[['doc_documento_ruta_absoluta'=>$path]]];self::assertSame('ARCHIVO_NO_VALIDO',$this->adaptador->resolver(7,'xml')['errores']['xml']);}
 }
 public function testAmbosConPdfFallidoConservaXmlYReseteaErrorGlobal():void {
  $this->registro();$path=$this->archivoXml(self::xml());$a=$this->nuevo(function(){errores::$error=true;throw new RuntimeException('Fallo ficticio');});$r=$a->resolver(7,'ambos');self::assertSame(['xml'=>$path],$r['archivos']);self::assertSame(['pdf'=>'PDF_NO_DISPONIBLE'],$r['errores']);self::assertFalse(errores::$error);
 }
 public function testPdfValidaFirmaRutaYSituacionCancelado():void {
  $this->registro('QA-UUID','FACTURACION CANCELADO');file_put_contents($this->base.'/archivos/test.pdf',"%PDF-1.4\nQA");$r=$this->adaptador->resolver(7,'pdf');self::assertSame('cancelado',$r['situacion_fiscal']);self::assertArrayHasKey('pdf',$r['archivos']);self::assertSame([],$this->docs->consultas);self::assertSame(1,$this->pdfCalls);
  $this->registro();file_put_contents($this->base.'/archivos/test.pdf','HTML ERROR');self::assertSame('PDF_NO_DISPONIBLE',$this->adaptador->resolver(7,'pdf')['errores']['pdf']);
 }
 public function testRegistroNoVisibleNoConsultaArchivosNiGeneraPdf():void {$r=$this->adaptador->resolver(999,'ambos');self::assertSame([],$r['archivos']);self::assertSame(0,$this->pdfCalls);self::assertSame([],$this->docs->consultas);self::assertFalse(errores::$error);}
}
