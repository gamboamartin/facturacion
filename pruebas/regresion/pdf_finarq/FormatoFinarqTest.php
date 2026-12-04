<?php
declare(strict_types=1);
use gamboamartin\facturacion\models\_formato_pdf_complemento;
use PHPUnit\Framework\TestCase;
final class FormatoFinarqTest extends TestCase
{
 protected function setUp():void{require_once RAIZ_REPOSITORIO_PRUEBAS.'/orm/_formato_pdf_complemento.php';}
 public function testComplementoFinarqEsExplicitoIndependienteDelProyectoAnterior():void{
  foreach(['','aguaban','ivitec']as$p)self::assertSame('finarq',_formato_pdf_complemento::seleccionar((object)['formato_pdf_complemento_pago'=>'finarq','proyecto_custom_pdf'=>$p]));
 }
 public function testValoresPredeterminadosYAguabanNoCambianPorSelectorFactura():void{
  self::assertSame('estandar',_formato_pdf_complemento::seleccionar((object)['formato_pdf_factura_nota'=>'finarq']));
  self::assertSame('aguaban',_formato_pdf_complemento::seleccionar((object)['formato_pdf_factura_nota'=>'finarq','proyecto_custom_pdf'=>'aguaban']));
  self::assertSame('estandar',_formato_pdf_complemento::seleccionar((object)['formato_pdf_complemento_pago'=>'estandar','proyecto_custom_pdf'=>'aguaban']));
 }
 public function testRutaArbitrariaNoEsUnFormatoPermitido():void{
  $this->expectException(InvalidArgumentException::class);_formato_pdf_complemento::seleccionar((object)['formato_pdf_complemento_pago'=>'../finarq']);
 }
 public function testGutellComplementoEsExplicitoYSinCambiarPredeterminado():void{
  self::assertSame('gutell',_formato_pdf_complemento::seleccionar((object)['formato_pdf_complemento_pago'=>'gutell','proyecto_custom_pdf'=>'aguaban']));
  self::assertSame('estandar',_formato_pdf_complemento::seleccionar((object)['formato_pdf_factura'=>'gutell']));
 }
}
