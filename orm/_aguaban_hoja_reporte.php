<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use InvalidArgumentException;

/** Proyección de los intervalos oficiales a las celdas y alertas compartidas por la web y Excel. */
final class _aguaban_hoja_reporte
{
    private const MODOS = ['diario' => 'diurno', 'semanal' => 'diario', 'mensual' => 'mensual'];

    public static function filtros(array $filtros): array
    {
        if (array_diff_key($filtros, array_flip(['formato', 'desde', 'hasta', 'q', 'offset'])) !== []) {
            throw new InvalidArgumentException('El reporte contiene filtros desconocidos.', 422);
        }

        $formato = $filtros['formato'] ?? '';
        $desde = $filtros['desde'] ?? '';
        $hasta = $filtros['hasta'] ?? '';
        if (!is_string($formato) || !isset(self::MODOS[$formato]) || !is_string($desde) || !is_string($hasta)) {
            throw new InvalidArgumentException('Selecciona un reporte y un periodo válidos.', 422);
        }

        self::validar_periodo($formato, $desde, $hasta);
        $q = self::busqueda($filtros['q'] ?? '');
        $offset = self::offset($filtros['offset'] ?? 0);
        $modo = self::MODOS[$formato];
        return compact('formato', 'desde', 'hasta', 'modo', 'q', 'offset');
    }

    private static function validar_periodo(string $formato, string $desde, string $hasta): void
    {
        $dias = _aguaban_consumo::dias($desde, $hasta);
        $diferencia = $dias->getStartDate()->diff($dias->getEndDate())->days;
        if ($formato === 'diario' && $diferencia !== 0) {
            throw new InvalidArgumentException('Selecciona un solo día para el reporte diario.', 422);
        }
        if ($formato === 'semanal' && $diferencia > 6) {
            throw new InvalidArgumentException('Selecciona entre uno y siete días para el reporte semanal.', 422);
        }
    }

    private static function busqueda(mixed $q): string
    {
        if (!is_string($q) || !mb_check_encoding($q, 'UTF-8') || mb_strlen(trim($q)) > 100) {
            throw new InvalidArgumentException('La búsqueda admite hasta 100 caracteres.', 422);
        }
        return trim($q);
    }

    private static function offset(mixed $offset): int
    {
        $rango = ['options' => ['min_range' => 0, 'max_range' => 100000]];
        $valido = (is_int($offset) || is_string($offset)) ? filter_var($offset, FILTER_VALIDATE_INT, $rango) : false;
        if ($valido === false) {
            throw new InvalidArgumentException('La página del reporte no es válida.', 422);
        }
        return $valido;
    }

    public static function columnas(string $formato, string $desde, string $hasta): array
    {
        $identificacion = ['codigo' => 'Código', 'punto' => 'Punto de medición', 'cliente' => 'Cliente',
            'ruta' => 'Ruta', 'serie' => 'Serie de control vigente'];
        if ($formato === 'mensual') {
            $identificacion['lote'] = 'Lote';
        }
        $numeros = match ($formato) {
            'diario' => ['aguaban_manana' => 'Aguabán · mañana (m³)', 'cliente_manana' => 'Cliente · mañana (m³)',
                'aguaban_tarde' => 'Aguabán · tarde (m³)', 'cliente_tarde' => 'Cliente · tarde (m³)',
                'consumo' => 'Consumo durante el día (m³)',
                'altura_manana' => 'Altura cisterna · mañana (m)', 'altura_tarde' => 'Altura cisterna · tarde (m)'],
            'semanal' => self::cortes_semanales($desde, $hasta) + ['consumo' => 'Consumo del periodo (m³)'],
            'mensual' => [
                'anterior' => 'Corte anterior · ' . _aguaban_consumo::fecha($desde)->modify('-1 day')->format('d/m/Y') . ' (m³)',
                'actual' => 'Corte actual · ' . _aguaban_consumo::fecha($hasta)->format('d/m/Y') . ' (m³)',
                'consumo' => 'Consumo del periodo (m³)',
                'precio' => 'Precio por m³',
            ],
        };
        return [...self::definir_columnas($identificacion, 'texto'), ...self::definir_columnas($numeros, 'numero')];
    }

    private static function cortes_semanales(string $desde, string $hasta): array
    {
        $columnas = [];
        foreach (_aguaban_consumo::dias($desde, $hasta) as $dia) {
            $columnas['cierre_' . $dia->format('Y-m-d')] = $dia->format('d/m') . ' · cierre (m³)';
        }
        return $columnas;
    }

    private static function definir_columnas(array $etiquetas, string $tipo): array
    {
        $columnas = [];
        foreach ($etiquetas as $clave => $etiqueta) {
            $columnas[] = compact('clave', 'etiqueta', 'tipo');
        }
        return $columnas;
    }

    public static function fila(array $punto, array $filtros, array $columnas, array $concentrado, string $hoy): array
    {
        $celdas = array_fill_keys(array_column($columnas, 'clave'), null);
        $celdas = array_replace($celdas, [
            'codigo' => $punto['codigo'], 'punto' => $punto['descripcion'], 'cliente' => $punto['cliente'] ?? null,
            'ruta' => $punto['ruta'] ?? null, 'serie' => $punto['serie'] ?? null,
        ]);
        $intervalos = $concentrado['registros'] ?? [];
        $vista = self::vista($punto['tipo_punto'], $filtros, $concentrado, $intervalos, $hoy);
        return ['punto_id' => (int)$punto['id'], 'tipo_punto' => $punto['tipo_punto'],
            'celdas' => array_replace($celdas, array_intersect_key($vista['celdas'], $celdas)),
            'alertas' => $vista['alertas'], 'intervalos' => array_map(self::corte_hoja(...), $intervalos)];
    }

    private static function vista(string $tipo, array $filtros, array $concentrado, array $intervalos, string $hoy): array
    {
        if ($tipo === 'cisterna' && $filtros['formato'] === 'diario') {
            return self::cisterna($concentrado['alturas'] ?? [], $filtros['desde'], $hoy);
        }
        $total = $concentrado['total_m3'] ?? null;
        return match ($filtros['formato']) {
            'diario' => self::dia($intervalos[0] ?? [], $hoy),
            'semanal' => self::semana($intervalos, $total, $hoy),
            'mensual' => self::mes($intervalos, $total, $hoy, $filtros['hasta']),
        };
    }

    private static function corte_hoja(array $fila): array
    {
        return array_intersect_key($fila, array_flip(['fecha', 'lectura_final', 'control_m3', 'caudal_lps', 'segundos', 'estado']));
    }

    private static function dia(array $intervalo, string $hoy): array
    {
        $celdas = [
            'aguaban_manana' => $intervalo['lectura_inicial'] ?? null,
            'cliente_manana' => $intervalo['lectura_cliente_inicial'] ?? null,
            'aguaban_tarde' => $intervalo['lectura_final'] ?? null,
            'cliente_tarde' => $intervalo['lectura_cliente_final'] ?? null,
            'consumo' => $intervalo['control_m3'] ?? null,
        ];
        $motivo = self::alerta($intervalo, $hoy, true);
        $clave = self::celda_diaria($intervalo, $celdas);
        return ['celdas' => $celdas, 'alertas' => $motivo === null ? [] : [$clave => $motivo]];
    }

    private static function cisterna(array $alturas, string $fecha, string $hoy): array
    {
        $celdas = [];
        $alertas = [];
        foreach (['manana' => 'mañana', 'tarde' => 'tarde'] as $turno => $nombre) {
            $clave = 'altura_' . $turno;
            $lecturas = $alturas[$turno] ?? [];
            $celdas[$clave] = count($lecturas) === 1 ? $lecturas[0]['lectura_actual'] : null;
            $alerta = self::alerta_altura($lecturas, $nombre, $fecha, $hoy);
            if ($alerta !== null) {
                $alertas[$clave] = $alerta;
            }
        }
        return compact('celdas', 'alertas');
    }

    private static function alerta_altura(array $lecturas, string $turno, string $fecha, string $hoy): ?array
    {
        if (count($lecturas) > 1) {
            return ['nivel' => 'critico', 'motivo' => 'Hay varias alturas capturadas en el turno de ' . $turno . '.',
                'fecha' => $fecha, 'accion' => 'revisar'];
        }
        if ($lecturas === [] || $lecturas[0]['lectura_actual'] === null) {
            return $fecha >= $hoy ? null : ['nivel' => 'revision', 'motivo' => 'Falta la altura del turno de ' . $turno . '.',
                'fecha' => $fecha, 'accion' => 'capturar', 'fecha_captura' => $fecha,
                'turno_captura' => $turno === 'mañana' ? 'manana' : 'tarde'];
        }
        return $lecturas[0]['status_proceso'] === 'valida' ? null :
            ['nivel' => 'revision', 'motivo' => 'La altura del turno de ' . $turno . ' está pendiente de validar.',
                'fecha' => $fecha, 'accion' => 'revisar'];
    }

    private static function celda_diaria(array $intervalo, array $celdas): string
    {
        return match ($intervalo['estado'] ?? null) {
            'pendiente' => $celdas['aguaban_manana'] === null ? 'aguaban_manana' :
                ($celdas['aguaban_tarde'] === null ? 'aguaban_tarde' : 'consumo'),
            'contraste_pendiente' => $celdas['cliente_manana'] === null ? 'cliente_manana' : 'cliente_tarde',
            default => 'consumo',
        };
    }

    private static function semana(array $intervalos, ?string $total, string $hoy): array
    {
        $celdas = [];
        $alertas = [];
        foreach ($intervalos as $intervalo) {
            $clave = 'cierre_' . $intervalo['fecha'];
            $celdas[$clave] = $intervalo['lectura_final'];
            $alerta = self::alerta($intervalo, $hoy);
            if ($alerta !== null) {
                $alertas[$clave] = $alerta;
            }
        }
        $resumen = self::resumen($intervalos, $total, $alertas, $hoy);
        return ['celdas' => $celdas + $resumen['celdas'], 'alertas' => $alertas + $resumen['alertas']];
    }

    private static function mes(array $intervalos, ?string $total, string $hoy, string $hasta): array
    {
        $ultimo = $intervalos[array_key_last($intervalos)] ?? [];
        $alertas = array_values(array_filter(array_map(static fn(array $fila): ?array => self::alerta($fila, $hoy), $intervalos)));
        $resumen = self::resumen($intervalos, $total, $alertas, $hoy);
        $celdas = ['anterior' => $intervalos[0]['lectura_inicial'] ?? null, 'actual' => ($ultimo['fecha'] ?? null) === $hasta ? $ultimo['lectura_final'] : null];
        return ['celdas' => $celdas + $resumen['celdas'], 'alertas' => $resumen['alertas']];
    }

    private static function resumen(array $intervalos, ?string $total, array $alertas, string $hoy): array
    {
        $computado = false;
        foreach ($intervalos as $intervalo) {
            if ($intervalo['control_m3'] === null && self::alerta($intervalo, $hoy) !== null) {
                return ['celdas' => ['consumo' => null], 'alertas' => self::alerta_consumo($alertas)];
            }
            $computado = $computado || $intervalo['control_m3'] !== null;
        }
        return ['celdas' => ['consumo' => $computado ? $total : null], 'alertas' => self::alerta_consumo($alertas)];
    }

    private static function alerta_consumo(array $alertas): array
    {
        $prioritaria = self::alerta_prioritaria($alertas);
        return $prioritaria === null ? [] : ['consumo' => $prioritaria];
    }

    private static function alerta_prioritaria(array $alertas): ?array
    {
        if ($alertas === []) {
            return null;
        }

        $criticas = array_filter($alertas, static fn(array $alerta): bool => $alerta['nivel'] === 'critico');
        $candidatas = $criticas === [] ? $alertas : $criticas;
        $elegida = reset($candidatas);
        if (count($alertas) > 1) {
            $elegida['motivo'] .= ' Hay ' . (count($alertas) - 1) . ' intervalos adicionales por revisar.';
        }
        return $elegida;
    }

    private static function alerta(array $intervalo, string $hoy, bool $diurno = false): ?array
    {
        $estado = $intervalo['estado'] ?? null;
        if (!in_array($estado, ['pendiente', 'contraste_pendiente'], true)) {
            return null;
        }

        $motivo = $intervalo['detalle'];
        [$nivel, $accion] = self::clasificar_alerta($estado, $motivo);
        if (self::es_corte_aun_no_exigible($intervalo, $hoy, $motivo)) {
            return null;
        }
        $alerta = ['nivel' => $nivel, 'motivo' => $motivo, 'fecha' => $intervalo['fecha'], 'accion' => $accion];
        return $accion === 'capturar' ? $alerta + self::corte_faltante($intervalo['fecha'], $motivo, $diurno) : $alerta;
    }

    private static function corte_faltante(string $fecha, string $motivo, bool $diurno): array
    {
        $inicio = str_contains($motivo, 'de inicio');
        $fecha_captura = $inicio && !$diurno ? _aguaban_consumo::fecha($fecha)->modify('-1 day')->format('Y-m-d') : $fecha;
        $turno_captura = $inicio && $diurno ? 'manana' : 'tarde';
        return compact('fecha_captura', 'turno_captura');
    }

    private static function es_corte_aun_no_exigible(array $intervalo, string $hoy, string $motivo): bool
    {
        if ($intervalo['fecha'] < $hoy || !str_contains($motivo, 'falta la lectura')) {
            return false;
        }

        $campoFinal = $intervalo['estado'] === 'contraste_pendiente' ? 'lectura_cliente_final' : 'lectura_final';
        return !str_contains($motivo, 'de inicio') || ($intervalo[$campoFinal] ?? null) === null;
    }

    private static function clasificar_alerta(string $estado, string $motivo): array
    {
        if (str_contains($motivo, 'retiro y la instalación')) {
            return ['critico', 'sustituir'];
        }
        foreach (['final es menor que el inicial', 'varias lecturas', 'hora del corte inicial'] as $critico) {
            if (str_contains($motivo, $critico)) {
                return ['critico', 'revisar'];
            }
        }
        if ($estado === 'contraste_pendiente') {
            return ['revision', 'aclarar'];
        }
        return ['revision', str_contains($motivo, 'falta la lectura') ? 'capturar' : 'revisar'];
    }
}
