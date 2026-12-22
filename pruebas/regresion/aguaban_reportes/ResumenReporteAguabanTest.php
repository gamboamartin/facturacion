<?php
declare(strict_types=1);

use gamboamartin\facturacion\models\_aguaban_medicion;
use gamboamartin\facturacion\models\_aguaban_resumen_reporte;
use PHPUnit\Framework\TestCase;

final class ResumenReporteAguabanTest extends TestCase
{
    protected function setUp(): void
    {
        foreach (['_aguaban_consumo', '_aguaban_medicion', '_aguaban_resumen_reporte'] as $modelo) {
            require_once RAIZ_REPOSITORIO_PRUEBAS . '/orm/' . $modelo . '.php';
        }
    }

    public function testResumenSumaCortesExistentesYConservaCobertura(): void
    {
        $fecha = '2026-12-17';
        $hoja = ['formato' => 'semanal', 'filas' => [
            $this->fila($fecha, '86.400', 'completo'),
            $this->fila($fecha, '0.000', 'completo'),
            $this->fila($fecha, null, 'pendiente'),
            ['tipo_punto' => 'cisterna', 'celdas' => ['consumo' => null]],
        ]];
        self::assertSame([
            'parcial_periodo' => true, 'total_m3' => '86.400', 'completos' => 2, 'pendientes' => 1,
            'dias' => [['fecha' => $fecha, 'consumo_m3' => '86.400', 'caudal_lps' => '1.000',
                'completos' => 2, 'pendientes' => 1]],
        ], _aguaban_resumen_reporte::resumir($hoja));
    }

    public function testResumenDistingueAusenciaDeCeroYExcluyeFechasFuturas(): void
    {
        $hoja = ['formato' => 'semanal', 'filas' => [$this->fila('9999-12-30', null, 'pendiente')]];
        $resultado = _aguaban_resumen_reporte::resumir($hoja);
        self::assertNull($resultado['total_m3']);
        self::assertSame([], $resultado['dias']);
        self::assertSame(0, $resultado['pendientes']);
        $hoja['filas'] = [$this->fila('2026-12-17', '0.000', 'completo')];
        $resultado = _aguaban_resumen_reporte::resumir($hoja);
        self::assertSame('0.000', $resultado['total_m3']);
        self::assertSame('0.000', $resultado['dias'][0]['caudal_lps']);
    }

    public function testResumenAcumulaVolumenMedidoDeUnPuntoConIntervalosPendientes(): void
    {
        $fila = $this->fila('2026-12-17', null, 'pendiente');
        $fila['intervalos'][] = ['fecha' => '2026-12-16', 'control_m3' => '10.000', 'estado' => 'completo'];
        $resultado = _aguaban_resumen_reporte::resumir(['formato' => 'semanal', 'hasta' => '9999-12-30',
            'hasta_cubierto' => '2026-12-17', 'filas' => [$fila]]);
        self::assertSame('10.000', $resultado['total_m3']);
        self::assertSame(1, $resultado['pendientes']);
        self::assertTrue($resultado['parcial_periodo']);
    }

    private function fila(string $fecha, ?string $cantidad, string $estado): array
    {
        return [
            'tipo_punto' => 'toma',
            'celdas' => ['consumo' => $cantidad],
            'alertas' => $estado === 'pendiente' && $fecha < _aguaban_medicion::hoy()->format('Y-m-d')
                ? ['consumo' => ['nivel' => 'revision']] : [],
            'intervalos' => [['fecha' => $fecha, 'control_m3' => $cantidad, 'estado' => $estado]],
        ];
    }
}
