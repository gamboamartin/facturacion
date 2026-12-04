<?php
declare(strict_types=1);
use gamboamartin\facturacion\models\_formato_pdf_comprobante;
use PHPUnit\Framework\TestCase;

final class FormatoComprobanteTest extends TestCase
{
    protected function setUp():void {require_once RAIZ_REPOSITORIO_PRUEBAS.'/orm/_formato_pdf_comprobante.php';}
    public function testGutellExplicitoAfectaSoloFactura():void {
        $config=(object)['formato_pdf_factura'=>'gutell'];
        self::assertSame('gutell',_formato_pdf_comprobante::seleccionar($config,'fc_factura'));
        self::assertSame('estandar',_formato_pdf_comprobante::seleccionar($config,'fc_nota_credito'));
        self::assertSame('estandar',_formato_pdf_comprobante::seleccionar($config,'fc_complemento_pago'));
    }
    public function testNotaConservaFormatoLegacyAunqueFacturaUseGutell():void {
        $config=(object)['formato_pdf_factura'=>'gutell','formato_pdf_factura_nota'=>'finarq'];
        self::assertSame('gutell',_formato_pdf_comprobante::seleccionar($config,'fc_factura'));
        self::assertSame('finarq',_formato_pdf_comprobante::seleccionar($config,'fc_nota_credito'));
    }
    public function testOverridesPorModuloSonIndependientesYEstandarEsExplicito():void {
        $config=(object)['formato_pdf_factura'=>'estandar','formato_pdf_nota_credito'=>'aguaban','formato_pdf_factura_nota'=>'finarq'];
        self::assertSame('estandar',_formato_pdf_comprobante::seleccionar($config,'fc_factura'));
        self::assertSame('aguaban',_formato_pdf_comprobante::seleccionar($config,'fc_nota_credito'));
    }
    public function testDefaultYValoresLegacyDesconocidosConservanFallback():void {
        foreach([null,'', 'otra-interfaz', ['no_es_selector_explicito']]as$valor){
            $config=(object)['formato_pdf_factura_nota'=>$valor];
            self::assertSame('estandar',_formato_pdf_comprobante::seleccionar($config,'fc_factura'));
            $config->proyecto_custom_pdf='aguaban';
            self::assertSame('aguaban',_formato_pdf_comprobante::seleccionar($config,'fc_nota_credito'));
        }
        self::assertSame('finarq',_formato_pdf_comprobante::seleccionar((object)['formato_pdf_factura_nota'=>'finarq'],'fc_factura'));
    }
    public function testValorExplicitoInvalidoNoSeInterpretaComoRutaOClase():void {
        foreach(['../gutell','gamboamartin\\facturacion\\models\\_pdf',17,[],new stdClass()]as$valor){
            $error=null;
            try{_formato_pdf_comprobante::seleccionar((object)['formato_pdf_factura'=>$valor],'fc_factura');}catch(InvalidArgumentException$e){$error=$e;}
            self::assertInstanceOf(InvalidArgumentException::class,$error);
        }
    }
    public function testGutellNotaCreditoRequiereSeleccionExplicita():void {
        self::assertSame('gutell',_formato_pdf_comprobante::seleccionar((object)['formato_pdf_nota_credito'=>'gutell'],'fc_nota_credito'));
        self::assertSame('estandar',_formato_pdf_comprobante::seleccionar((object)['formato_pdf_factura'=>'gutell'],'fc_nota_credito'));
    }
    public function testNullOVacioExplicitoUsanLaConfiguracionHeredada():void {
        foreach([null,'','  ']as$valor)self::assertSame('finarq',_formato_pdf_comprobante::seleccionar(
            (object)['formato_pdf_factura'=>$valor,'formato_pdf_factura_nota'=>'finarq'],'fc_factura'));
    }
}
