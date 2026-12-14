<?php
declare(strict_types=1);

use gamboamartin\errores\errores;
use gamboamartin\facturacion\models\_PDF\__CUSTOM_FPDI;
use gamboamartin\facturacion\models\_PDF\aguaban\_factura_and_nota_credito;
use PHPUnit\Framework\TestCase;

/** Contrato de selección: sin configuración privada, SQL, certificados ni emisión. */
final class FuentesAguabanTest extends TestCase
{
    protected function setUp(): void
    {
        require_once __DIR__.'/dobles.php';
        require_once RAIZ_REPOSITORIO_PRUEBAS.'/orm/_PDF/aguaban/_factura_and_nota_credito.php';
        errores::$error = false;
    }

    private function cargar(config\generales $config, __CUSTOM_FPDI $pdf): array|bool
    {
        $clase = new ReflectionClass(_factura_and_nota_credito::class);
        $renderer = $clase->newInstanceWithoutConstructor();
        $clase->getProperty('config_generales')->setValue($renderer, $config);
        $clase->getProperty('error')->setValue($renderer, new errores());
        return $clase->getMethod('cargar_fuentes')->invoke($renderer, $pdf);
    }

    public function testSinConfiguracionConservaLasFuentesPhp(): void
    {
        $pdf = new __CUSTOM_FPDI();
        self::assertTrue($this->cargar(new config\generales(), $pdf));
        self::assertSame([
            ['DejaVuSans', '', 'DejaVuSans.php'],
            ['DejaVuSans', 'B', 'DejaVuSans-Bold.php'],
        ], $pdf->fuentes);
        self::assertFalse(errores::$error);
    }

    public function testFormatoPhpExplicitoConservaCompatibilidad(): void
    {
        $config = new config\generales();
        $config->formato_fuentes_pdf = 'php';
        $pdf = new __CUSTOM_FPDI();
        self::assertTrue($this->cargar($config, $pdf));
        self::assertSame('DejaVuSans.php', $pdf->fuentes[0][2]);
        self::assertSame('DejaVuSans-Bold.php', $pdf->fuentes[1][2]);
        self::assertFalse(errores::$error);
    }

    public function testFormatoJsonCargaLasDosVariantesDeLaMismaFamilia(): void
    {
        $config = new config\generales();
        $config->formato_fuentes_pdf = 'json';
        $pdf = new __CUSTOM_FPDI();
        self::assertTrue($this->cargar($config, $pdf));
        self::assertSame([
            ['DejaVuSans', '', 'DejaVuSans.json'],
            ['DejaVuSans', 'B', 'DejaVuSans-Bold.json'],
        ], $pdf->fuentes);
        self::assertFalse(errores::$error);
    }

    public function testConfiguracionInvalidaSeRechazaSinCargarFuentes(): void
    {
        foreach ([null, '', ' ', true, false, 0, 1, [], new stdClass(), 'JSON', '../DejaVuSans.php'] as $valor) {
            errores::$error = false;
            $config = new config\generales();
            $config->formato_fuentes_pdf = $valor;
            $pdf = new __CUSTOM_FPDI();
            $error = $this->cargar($config, $pdf);
            self::assertIsArray($error);
            self::assertTrue(errores::$error);
            self::assertSame([], $pdf->fuentes);
            self::assertSame([], $error['data']);
            self::assertStringContainsString('php o json', $error['mensaje']);
        }
    }
}
