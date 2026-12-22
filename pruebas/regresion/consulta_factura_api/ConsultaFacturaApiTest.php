<?php
declare(strict_types=1);

use gamboamartin\facturacion\models\_consulta_factura_api;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 3).'/orm/_consulta_factura_api.php';

final class ConsultaFacturaApiTest extends TestCase
{
    public function testAceptaIdPositivoYFolioConCeros(): void
    {
        self::assertSame(['id', 123], $this->criterio(['id' => '00123']));
        self::assertSame(['folio', '000123'], $this->criterio(['folio' => ' 000123 ']));
    }

    public function testRequiereExactamenteUnCriterioValido(): void
    {
        foreach ([[], ['id' => '1', 'folio' => 'A1'], ['id' => '0'], ['id' => '-1'], ['id' => '1.0'],
            ['id' => str_repeat('9', 24)], ['id' => ['1']], ['folio' => ' '], ['folio' => ['A1']],
            ['folio' => str_repeat('A', 256)]] as $parametros) {
            self::assertNull($this->criterio($parametros));
        }
    }

    public function testConservaImportesYEtapaDeLaFactura(): void
    {
        $uuid = 'ca67fe4f-48a5-4dc3-b4c1-da52ab944c52';
        $datos = $this->datos($uuid, 'CANCELADO');

        self::assertSame([
            'id' => 123, 'serie' => 'QA', 'folio' => '000123', 'uuid' => $uuid,
            'fecha_emision' => '2026-12-17 11:05:30',
            'emisor' => ['razon_social' => 'Emisor ficticio', 'rfc' => 'AAA010101AAA'],
            'receptor' => ['razon_social' => 'Receptor ficticio', 'rfc' => 'XAXX010101000'],
            'subtotal' => '123.4500', 'impuestos' => ['traslados' => '19.7520', 'retenciones' => '2.5000'],
            'total' => '140.7020', 'moneda' => 'MXN', 'etapa' => 'CANCELADO',
        ], $datos);
    }

    public function testFacturaSinTimbrarDevuelveUuidNulo(): void
    {
        foreach ([null, '', ' SIN UUID '] as $uuid) {
            $datos = $this->datos($uuid, 'ALTA');
            self::assertNull($datos['uuid']);
            self::assertSame('ALTA', $datos['etapa']);
        }
    }

    private function criterio(array $parametros): ?array
    {
        return (new ReflectionMethod(_consulta_factura_api::class, 'criterio'))->invoke(null, $parametros);
    }

    private function datos(?string $uuid, string $etapa): array
    {
        return (new ReflectionMethod(_consulta_factura_api::class, 'datos'))->invoke(null, [
            'id' => '123', 'serie' => 'QA', 'folio' => '000123', 'folio_fiscal' => $uuid,
            'fecha' => '2026-12-17 11:05:30', 'etapa' => $etapa,
            'emisor_razon_social' => 'Emisor ficticio', 'emisor_rfc' => 'AAA010101AAA',
            'receptor_razon_social' => 'Receptor ficticio', 'receptor_rfc' => 'XAXX010101000',
            'subtotal' => '123.4500', 'traslados' => '19.7520', 'retenciones' => '2.5000',
            'total' => '140.7020', 'moneda' => 'MXN',
        ]);
    }
}
