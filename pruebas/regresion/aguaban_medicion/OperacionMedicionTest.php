<?php
declare(strict_types=1);

use gamboamartin\facturacion\controllers\_aguaban_medicion_http;
use gamboamartin\facturacion\models\_aguaban_consumo;
use PHPUnit\Framework\TestCase;

final class OperacionMedicionTest extends TestCase
{
    protected function setUp(): void
    {
        foreach (['controllers/_aguaban_medicion_http.php', 'orm/_aguaban_medicion.php', 'orm/_aguaban_consumo.php'] as $archivo) {
            require_once RAIZ_REPOSITORIO_PRUEBAS.'/'.$archivo;
        }
    }

    public function testMismoAcumuladoDistingueDiurnoYCierreDiario(): void
    {
        $lecturas = [
            $this->lectura(1, '2026-11-30', 'tarde', '100'),
            $this->lectura(2, '2026-12-01', 'manana', '131'),
            $this->lectura(3, '2026-12-01', 'tarde', '155'),
            $this->lectura(4, '2026-12-01', 'manana', '700', 'cliente'),
            $this->lectura(5, '2026-12-01', 'tarde', '708', 'cliente'),
        ];
        $diurno = _aguaban_consumo::analizar('2026-12-01', '2026-12-01', 'diurno', $lecturas, [], [], 0);
        $diario = _aguaban_consumo::analizar('2026-12-01', '2026-12-01', 'diario', $lecturas, [], [], 0);
        self::assertSame('24.000', $diurno['total_m3']);
        self::assertSame('8.000', $diurno['registros'][0]['cliente_m3']);
        self::assertSame('16.000', $diurno['registros'][0]['diferencia_m3']);
        self::assertSame('55.000', $diario['total_m3']);
    }

    public function testConcentradoConservaCorteBaseYCoberturaParcial(): void
    {
        $lecturas = [
            $this->lectura(1, '2026-11-30', 'tarde', '100'),
            $this->lectura(2, '2026-12-01', 'tarde', '1679'),
            $this->lectura(3, '2026-12-02', 'tarde', '3463'),
            $this->lectura(4, '2026-12-03', 'tarde', '5336'),
        ];
        $mensual = _aguaban_consumo::analizar('2026-12-01', '2026-12-04', 'mensual', $lecturas, [], [], 0);
        self::assertSame('5236.000', $mensual['total_m3']);
        self::assertSame(1, $mensual['pendientes']);
        self::assertTrue($mensual['total_parcial']);
        self::assertSame(['1579.000', '1784.000', '1873.000', null], array_column($mensual['registros'], 'control_m3'));
    }

    public function testContratoSeparaConsultaCapturaYDescarga(): void
    {
        self::assertSame(['registrar_lectura', [], 48, 0],
            _aguaban_medicion_http::resolver('/api/v1/aguaban/puntos/48/lecturas', 'POST'));
        self::assertSame(['archivo', ['ver'], 12, 91],
            _aguaban_medicion_http::resolver('/api/v1/aguaban/lecturas/12/evidencias/91', 'GET'));
        self::assertSame(['enviar_prefactura', [], 40, 0],
            _aguaban_medicion_http::resolver('/api/v1/aguaban/cierres/40/solicitud', 'POST'));
    }

    public function testOperacionDeEscrituraRechazaGet(): void
    {
        $this->expectExceptionCode(405);
        _aguaban_medicion_http::resolver('/api/v1/aguaban/cierres/40/solicitud', 'GET');
    }

    private function lectura(int $id, string $fecha, string $turno, string $valor, string $propietario = 'aguaban'): array
    {
        return ['id' => $id, 'fecha' => $fecha, 'turno' => $turno, 'propietario' => $propietario,
            'status_proceso' => 'valida', 'lectura_actual' => $valor, 'medidor_id' => $propietario === 'aguaban' ? 1 : 2,
            'marca_hora' => $fecha.' '.($turno === 'manana' ? '08:00:00' : '16:00:00')];
    }
}
