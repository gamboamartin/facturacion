<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

/** Resume únicamente valores producidos por el motor de Medición. */
final class _aguaban_resumen_reporte
{
    public static function resumir(array $hoja): array
    {
        $hasta = $hoja['hasta'] ?? null;
        $cobertura = array_key_exists('hasta_cubierto', $hoja) ? $hoja['hasta_cubierto'] : $hasta;
        $filas = $cobertura === null && $hasta !== null ? [] : $hoja['filas'];
        [$totales, $dias] = self::acumular($filas, $hoja['formato'] === 'semanal');
        return [
            'parcial_periodo' => $totales['pendientes'] > 0 || ($hasta !== null && $cobertura !== $hasta),
            'total_m3' => self::volumen($totales),
            'completos' => $totales['completos'],
            'pendientes' => $totales['pendientes'],
            'dias' => array_values(array_map(self::dia(...), array_keys($dias), $dias)),
        ];
    }

    private static function acumular(array $filas, bool $semanal): array
    {
        $totales = self::vacio();
        $dias = [];
        foreach ($filas as $fila) {
            if (($fila['tipo_punto'] ?? '') === 'cisterna') {
                continue;
            }
            $volumen = $fila['celdas']['consumo'] ?? self::parcial($fila['intervalos'] ?? []);
            $alertas = $fila['alertas'] ?? [];
            if ($volumen !== null || $alertas !== []) {
                $totales = self::sumar($totales, $volumen, $alertas !== []);
            }
            if ($semanal) {
                self::sumar_dias($dias, $fila['intervalos'] ?? [], $alertas);
            }
        }
        ksort($dias);
        return [$totales, $dias];
    }

    private static function parcial(array $intervalos): ?string
    {
        $total = self::vacio();
        foreach ($intervalos as $intervalo) {
            $total = self::sumar($total, $intervalo['control_m3'], false);
        }
        return self::volumen($total);
    }

    private static function sumar_dias(array &$dias, array $intervalos, array $alertas): void
    {
        $hoy = _aguaban_medicion::hoy()->format('Y-m-d');
        foreach ($intervalos as $intervalo) {
            $fecha = $intervalo['fecha'];
            if ($fecha > $hoy || ($fecha === $hoy && $intervalo['control_m3'] === null
                && !isset($alertas['cierre_'.$fecha]))) {
                continue;
            }
            $pendiente = !in_array($intervalo['estado'] ?? null, ['completo', 'aclarado'], true);
            $dias[$fecha] = self::sumar($dias[$fecha] ?? self::vacio(), $intervalo['control_m3'], $pendiente);
        }
    }

    private static function dia(string $fecha, array $datos): array
    {
        return [
            'fecha' => $fecha,
            'consumo_m3' => self::volumen($datos),
            'caudal_lps' => $datos['observados'] === 0 ? null
                : _aguaban_consumo::volumen(intdiv($datos['litros'] * 1000, 86400)),
            'completos' => $datos['completos'],
            'pendientes' => $datos['pendientes'],
        ];
    }

    private static function volumen(array $datos): ?string
    {
        return $datos['observados'] === 0 ? null : _aguaban_consumo::volumen($datos['litros']);
    }

    private static function vacio(): array
    {
        return ['litros' => 0, 'observados' => 0, 'completos' => 0, 'pendientes' => 0];
    }

    private static function sumar(array $datos, ?string $valor, bool $pendiente): array
    {
        if ($valor !== null) {
            // La escala es fija y los totales por punto pueden superar un acumulado individual.
            [$metros, $litros] = explode('.', $valor);
            $datos['litros'] += (int)$metros * 1000 + (int)$litros;
            $datos['observados']++;
        }
        $datos[$pendiente ? 'pendientes' : 'completos']++;
        return $datos;
    }
}
