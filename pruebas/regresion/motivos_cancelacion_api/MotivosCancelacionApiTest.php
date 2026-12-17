<?php
declare(strict_types=1);

use gamboamartin\facturacion\models\_motivos_cancelacion_api;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 3).'/orm/_motivos_cancelacion_api.php';

final class MotivosCancelacionApiTest extends TestCase
{
    public function testConservaCodigoYMarcaSoloElMotivo01(): void
    {
        $motivos = [
            ['id' => '19', 'codigo' => '01', 'descripcion' => 'Error con relación'],
            ['id' => '8', 'codigo' => '02', 'descripcion' => 'Error sin relación'],
            ['id' => '23', 'codigo' => '03', 'descripcion' => 'Operación no realizada'],
            ['id' => '32', 'codigo' => '04', 'descripcion' => 'Operación en factura global'],
        ];

        $registros = $this->catalogo($motivos)->registros();
        self::assertSame([19, 8, 23, 32], array_column($registros, 'id'));
        self::assertSame(['01', '02', '03', '04'], array_column($registros, 'codigo'));
        self::assertSame(array_column($motivos, 'descripcion'), array_column($registros, 'descripcion'));
        self::assertSame([true, false, false, false], array_column($registros, 'requiere_sustitucion'));
    }

    public function testCatalogoVacioDevuelveUnaListaVacia(): void
    {
        self::assertSame([], $this->catalogo([])->registros());
    }

    private function catalogo(array $motivos): _motivos_cancelacion_api
    {
        $consulta = $this->createMock(PDOStatement::class);
        $consulta->expects(self::once())->method('fetchAll')->with(PDO::FETCH_ASSOC)->willReturn($motivos);
        $link = $this->createMock(PDO::class);
        $link->expects(self::once())->method('query')->willReturn($consulta);
        return new _motivos_cancelacion_api($link);
    }
}
