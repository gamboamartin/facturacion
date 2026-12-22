<?php
declare(strict_types=1);

use gamboamartin\facturacion\models\_aguaban_consumo;
use gamboamartin\facturacion\models\_aguaban_hoja_reporte;
use PHPUnit\Framework\TestCase;

final class InformeAguabanTest extends TestCase
{
    protected function setUp(): void
    {
        require_once RAIZ_REPOSITORIO_PRUEBAS . '/orm/_aguaban_consumo.php';
        require_once RAIZ_REPOSITORIO_PRUEBAS . '/orm/_aguaban_hoja_reporte.php';
    }

    public function testReporteDiarioUsaControlYMarcaDiferenciaDeContraste(): void
    {
        $dia = '2026-12-01';
        $lecturas = [
            self::lectura(1, $dia, 'manana', '100'),
            self::lectura(2, $dia, 'tarde', '124'),
            self::lectura(3, $dia, 'manana', '200', 'cliente'),
            self::lectura(4, $dia, 'tarde', '209', 'cliente'),
        ];
        $fila = $this->fila('diario', $dia, $dia, _aguaban_consumo::analizar($dia, $dia, 'diurno', $lecturas, [], [], 0));
        self::assertSame('100', $fila['celdas']['aguaban_manana']);
        self::assertSame('209', $fila['celdas']['cliente_tarde']);
        self::assertSame('24.000', $fila['celdas']['consumo']);
        self::assertSame('revision', $fila['alertas']['cliente_tarde']['nivel']);
        self::assertSame('aclarar', $fila['alertas']['cliente_tarde']['accion']);
    }

    public function testSemanalDejaConsumoEnBlancoSiFaltaConciliarUnCorte(): void
    {
        $inicio = '2026-12-01';
        $fin = '2026-12-03';
        $lecturas = [
            self::lectura(1, '2026-11-30', 'tarde', '100'),
            self::lectura(2, $inicio, 'tarde', '110'),
            self::lectura(3, '2026-12-02', 'tarde', '100'),
        ];
        $fila = $this->fila('semanal', $inicio, $fin, _aguaban_consumo::analizar($inicio, $fin, 'diario', $lecturas, [], [], 0));
        self::assertSame('110', $fila['celdas']['cierre_2026-12-01']);
        self::assertSame('10.000', $fila['intervalos'][0]['control_m3']);
        self::assertSame('completo', $fila['intervalos'][0]['estado']);
        self::assertNull($fila['celdas']['consumo']);
        self::assertSame('revision', $fila['alertas']['cierre_2026-12-03']['nivel']);
        self::assertSame('capturar', $fila['alertas']['cierre_2026-12-03']['accion']);
        self::assertSame('critico', $fila['alertas']['consumo']['nivel']);
        self::assertSame('2026-12-02', $fila['alertas']['consumo']['fecha']);
    }

    public function testCapturaRecomiendaLaFechaYElTurnoDelCorteFaltante(): void
    {
        $fecha = '2026-12-01';
        $lecturas = [self::lectura(1, $fecha, 'tarde', '110')];
        $semanal = $this->fila('semanal', $fecha, $fecha,
            _aguaban_consumo::analizar($fecha, $fecha, 'diario', $lecturas, [], [], 0));
        $alerta = $semanal['alertas']['cierre_2026-12-01'];
        self::assertSame('2026-12-01', $alerta['fecha']);
        self::assertSame('2026-11-30', $alerta['fecha_captura']);
        self::assertSame('tarde', $alerta['turno_captura']);
        $diario = $this->fila('diario', $fecha, $fecha,
            _aguaban_consumo::analizar($fecha, $fecha, 'diurno', $lecturas, [], [], 0));
        self::assertSame('2026-12-01', $diario['alertas']['aguaban_manana']['fecha_captura']);
        self::assertSame('manana', $diario['alertas']['aguaban_manana']['turno_captura']);
    }

    public function testMensualRespetaLaVesperaYElCeroSinAsignarUnaTarifa(): void
    {
        $inicio = '2026-12-01';
        $fin = '2026-12-02';
        $lecturas = [
            self::lectura(1, '2026-11-30', 'tarde', '100'),
            self::lectura(2, $inicio, 'tarde', '100'),
            self::lectura(3, $fin, 'tarde', '100'),
        ];
        $fila = $this->fila('mensual', $inicio, $fin, _aguaban_consumo::analizar($inicio, $fin, 'mensual', $lecturas, [], [], 0));
        self::assertSame('100', $fila['celdas']['anterior']);
        self::assertSame('100', $fila['celdas']['actual']);
        self::assertSame('0.000', $fila['celdas']['consumo']);
        self::assertNull($fila['celdas']['precio']);
        self::assertNull($fila['celdas']['lote']);
        self::assertSame([], $fila['alertas']);
    }

    public function testFuturoPermaneceEnBlancoYHoyNoAnticipaUnaAlertaPorAusencia(): void
    {
        $inicio = '2026-12-01';
        $hoy = '2026-12-02';
        $fin = '2026-12-07';
        $lecturas = [self::lectura(1, '2026-11-30', 'tarde', '100'), self::lectura(2, $inicio, 'tarde', '110')];
        $fila = $this->fila('semanal', $inicio, $fin, _aguaban_consumo::analizar($inicio, $hoy, 'diario', $lecturas, [], [], 0), $hoy);
        self::assertSame('10.000', $fila['celdas']['consumo']);
        self::assertNull($fila['celdas']['cierre_2026-12-02']);
        self::assertNull($fila['celdas']['cierre_2026-12-07']);
        self::assertSame([], $fila['alertas']);
    }

    public function testCisternaDistingueAlturaCeroYCapturaAmbigua(): void
    {
        $dia = '2026-12-01';
        $alturas = ['manana' => [['lectura_actual' => '0.000', 'status_proceso' => 'valida']],
            'tarde' => [['lectura_actual' => '1.000'], ['lectura_actual' => '2.000']]];
        $fila = $this->fila('diario', $dia, $dia, ['alturas' => $alturas], tipo: 'cisterna');
        self::assertSame('0.000', $fila['celdas']['altura_manana']);
        self::assertNull($fila['celdas']['consumo']);
        self::assertNull($fila['celdas']['altura_tarde']);
        self::assertSame('critico', $fila['alertas']['altura_tarde']['nivel']);
        self::assertArrayNotHasKey('consumo', $fila['alertas']);
    }

    public function testFiltrosValidanCalendarioYFormatoConLosMismosLimites(): void
    {
        $parametros = _aguaban_hoja_reporte::filtros([
            'formato' => 'semanal', 'desde' => '2026-12-01', 'hasta' => '2026-12-07', 'q' => ' Prueba ',
        ]);
        self::assertSame('diario', $parametros['modo']);
        self::assertSame('Prueba', $parametros['q']);
        self::assertSame(0, $parametros['offset']);
        $this->expectException(InvalidArgumentException::class);
        _aguaban_hoja_reporte::filtros(['formato' => 'semanal', 'desde' => '2026-12-01', 'hasta' => '2026-12-08']);
    }

    private function fila(string $formato, string $desde, string $hasta, array $concentrado,
        string $hoy = '2026-12-10', string $tipo = 'toma'): array
    {
        $punto = ['id' => 1, 'codigo' => 'QA-001', 'descripcion' => 'Punto ficticio', 'tipo_punto' => $tipo];
        $columnas = _aguaban_hoja_reporte::columnas($formato, $desde, $hasta);
        return _aguaban_hoja_reporte::fila($punto, compact('formato', 'desde', 'hasta'), $columnas, $concentrado, $hoy);
    }

    private static function lectura(int $id, string $fecha, string $turno, string $valor, string $propietario = 'aguaban'): array
    {
        return ['id' => $id, 'fecha' => $fecha, 'turno' => $turno, 'propietario' => $propietario,
            'status_proceso' => 'valida', 'lectura_actual' => $valor, 'medidor_id' => $propietario === 'aguaban' ? 1 : 2,
            'marca_hora' => $fecha . ' ' . ($turno === 'manana' ? '08:00:00' : '16:00:00')];
    }
}
