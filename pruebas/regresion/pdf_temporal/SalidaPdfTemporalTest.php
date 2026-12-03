<?php
declare(strict_types=1);
use PHPUnit\Framework\TestCase;
final class SalidaPdfTemporalTest extends TestCase {
 private object $renderer;
 protected function setUp():void {require_once RAIZ_REPOSITORIO_PRUEBAS.'/orm/_salida_pdf_temporal.php';$this->renderer=new class {use \gamboamartin\facturacion\models\_salida_pdf_temporal;public function entregar(string $pdf):string{return$this->entregar_salida_temporal_pdf($pdf);}};}
 public function testEntregaBytesCompletosSinSalidaNiHeaders():void {$headers=headers_list();$bytes="%PDF-1.4\nQA\0FIN";$observados='';self::assertSame($this->renderer,$this->renderer->con_salida_temporal(function($pdf)use(&$observados){$observados=$pdf;return'/privado/.render-qa.pdf';}));ob_start();$ruta=$this->renderer->entregar($bytes);$out=ob_get_clean();self::assertSame('/privado/.render-qa.pdf',$ruta);self::assertSame($bytes,$observados);self::assertSame('',$out);self::assertSame($headers,headers_list());}
 public function testPdfInvalidoNoInvocaDestino():void {$calls=0;$this->renderer->con_salida_temporal(function()use(&$calls){$calls++;return'/privado/pdf';});try{$this->renderer->entregar('<html>Error</html>');self::fail('Aceptó HTML.');}catch(RuntimeException$e){self::assertSame(0,$calls);}}
 public function testSinDestinoRechazaEntrega():void {$this->expectException(RuntimeException::class);$this->renderer->entregar('%PDF-QA');}
 public function testDestinoInvalidoRechazaEntrega():void {foreach(['',false,null,[]]as$path){$this->renderer->con_salida_temporal(fn()=>$path);try{$this->renderer->entregar('%PDF-QA');self::fail('Aceptó destino inválido.');}catch(RuntimeException$e){self::assertStringContainsString('temporal',$e->getMessage());}}}
 public function testHookPdfPersonalizadoTienePrioridadSobreDescargaYGuardado():void {require_once RAIZ_REPOSITORIO_PRUEBAS.'/orm/_pdf.php';$r=(new ReflectionClass(\gamboamartin\facturacion\models\_pdf::class))->newInstanceWithoutConstructor();$r->con_salida_temporal(fn($bytes)=>'/privado/qa.pdf');$method=new ReflectionMethod($r,'entregar_pdf_personalizado');ob_start();$path=$method->invoke($r,[],'%PDF-1.4 QA',true,true,71,'factura');$out=ob_get_clean();self::assertSame('/privado/qa.pdf',$path);self::assertSame('',$out);}
}
