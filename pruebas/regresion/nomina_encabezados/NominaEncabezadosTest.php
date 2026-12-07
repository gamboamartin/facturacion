<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use gamboamartin\facturacion\controllers\_xls_empleados;

/** Mapeo del importe al importar; sin PDO, empleados reales ni acciones fiscales. */
final class NominaEncabezadosTest extends TestCase
{
    private function normaliza(array $registro): array
    {
        require_once RAIZ_REPOSITORIO_PRUEBAS . '/controllers/_xls_empleados.php';
        return (new ReflectionMethod(_xls_empleados::class, 'normaliza_encabezados'))
            ->invoke(new _xls_empleados(), $registro);
    }

    public function testImportaNetoAPagarSinCambiarImporteNiOtrosDatos(): void
    {
        $entrada = ['NETO A PAGAR' => '1234.56', 'NSS' => 'FICTICIO', 'RFC' => 'FICTICIO'];
        self::assertSame($entrada + ['NETO A DEPOSITAR' => '1234.56'], $this->normaliza($entrada));
    }

    public function testConservaPrioridadDelEncabezadoCanonico(): void
    {
        $entrada = ['NETO A DEPOSITAR' => '120.00', 'NETO A PAGAR' => '999.00'];
        self::assertSame($entrada, $this->normaliza($entrada));
    }

    public function testConservaVarianteHistoricaSinEspacios(): void
    {
        self::assertSame('12.34', $this->normaliza(['NETOADEPOSITAR' => '12.34', 'NETO A PAGAR' => '999'])['NETO A DEPOSITAR']);
    }

    public function testAceptaNuevaVarianteSinEspacios(): void
    {
        self::assertSame('12.34', $this->normaliza(['NETOAPAGAR' => '12.34'])['NETO A DEPOSITAR']);
    }

    public function testUsaVarianteSiCanonicoEstaVacio(): void
    {
        self::assertSame('12.34', $this->normaliza(['NETO A DEPOSITAR' => '', 'NETO A PAGAR' => '12.34'])['NETO A DEPOSITAR']);
    }

    public function testCeroCanonicoNoSeReemplaza(): void
    {
        self::assertSame(0, $this->normaliza(['NETO A DEPOSITAR' => 0, 'NETO A PAGAR' => '999'])['NETO A DEPOSITAR']);
    }

    public function testNoInventaImporteSiFaltaElEncabezado(): void
    {
        self::assertSame('', $this->normaliza([])['NETO A DEPOSITAR']);
    }
}
