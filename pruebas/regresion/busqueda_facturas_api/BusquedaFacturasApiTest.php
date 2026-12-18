<?php
declare(strict_types=1);

use gamboamartin\facturacion\models\_filtros_factura_api;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 3).'/orm/_filtros_factura_api.php';

final class BusquedaFacturasApiTest extends TestCase
{
    public function testCombinaPredicadosYOrdenEstable(): void
    {
        $busqueda = _filtros_factura_api::prepara([
            'serie'=>'A', 'cliente_id'=>'123', 'folio_parcial'=>'00169', 'cliente'=>' García ', 'rfc'=>' abc ',
            'fecha_desde'=>'2026-12-01', 'fecha_hasta'=>'2026-12-31', 'etapa'=>'TIMBRADO',
            'total_min'=>'1500.00', 'total_max'=>'3500.25', 'orden'=>'fecha_desc',
        ]);
        self::assertSame('f.fecha DESC, f.id DESC', $busqueda['orden']);
        self::assertSame(['A','TIMBRADO','%00169%','%García%','ABC%',123,'2026-12-01 00:00:00',
            '2027-01-01 00:00:00','1500.0000','3500.2500'], $busqueda['valores']);
        self::assertSame('TIMBRADO',$busqueda['etapa']);
        self::assertContains('f.fecha < ?', $busqueda['condiciones']);
        self::assertContains('CAST(f.total AS DECIMAL(65,4)) <= CAST(? AS DECIMAL(65,4))', $busqueda['condiciones']);
    }

    public function testEscapaLosComodinesYElCaracterDeEscape(): void
    {
        $busqueda = _filtros_factura_api::prepara(['folio_parcial'=>'A_%!','cliente'=>'100%_']);
        self::assertSame(["f.folio LIKE ? ESCAPE '!'", "c.razon_social LIKE ? ESCAPE '!'"], $busqueda['condiciones']);
        self::assertSame(['%A!_!%!!%','%100!%!_%'], $busqueda['valores']);
        self::assertSame('f.id ASC', $busqueda['orden']);
    }

    public function testValidaDecimalesSinConvertirlosAPuntoFlotante(): void
    {
        $f = _filtros_factura_api::prepara(['total_min'=>'09007199254740993.0001','total_max'=>'9007199254740993.0002']);
        self::assertSame(['9007199254740993.0001','9007199254740993.0002'],$f['valores']);
        $this->rechaza(['total_min'=>'9007199254740993.0002','total_max'=>'9007199254740993.0001']);
    }

    public function testRechazaFiltrosInvalidosYDesconocidos(): void
    {
        foreach ([
            ['folio'=>'  '], ['folio'=>['A']], ['folio'=>str_repeat('A',256)], ['folio'=>"a\0b"],
            ['folio'=>'A','folio_parcial'=>'B'], ['uuid'=>'0000'], ['cliente_id'=>'+3'], ['cliente_id'=>'0'],
            ['cliente_id'=>str_repeat('9',24)], ['rfc'=>'ABC%'], ['total_min'=>'-0.01'], ['total_min'=>'1e4'],
            ['total_max'=>'12.12345'], ['fecha_desde'=>'2026-02-29'], ['fecha_hasta'=>'26-12-31'],
            ['fecha_desde'=>'2026-12-02','fecha_hasta'=>'2026-12-01'], ['orden'=>'f.id DESC'], ['otro'=>'no'],
        ] as $entrada) {
            $this->rechaza($entrada);
        }
    }

    public function testConservaNombresOriginalesYDetectaDuplicados(): void
    {
        self::assertSame(['folio'=>'A-00169','cliente'=>'CAÑÓN & CO'],_filtros_factura_api::entrada_http(
            'folio=A-00169&cliente=CA%C3%91%C3%93N+%26+CO'));
        $this->rechaza(_filtros_factura_api::entrada_http('folio.parcial=169'));
        $this->rechaza(_filtros_factura_api::entrada_http('folio%5B%5D=169'));
        $this->expectExceptionCode(400);
        _filtros_factura_api::entrada_http('f%6Flio=A&folio=B');
    }

    private function rechaza(array $entrada): void
    {
        try {
            _filtros_factura_api::prepara($entrada);
            self::fail('Se aceptó un parámetro inválido.');
        } catch (DomainException $error) {
            self::assertSame(400,$error->getCode());
        }
    }
}
