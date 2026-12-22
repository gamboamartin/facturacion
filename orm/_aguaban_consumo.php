<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use DateInterval;
use DatePeriod;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/** Calcula intervalos sobre lecturas de un punto, con precisión de un litro. */
final class _aguaban_consumo
{
    public static function fecha(string $valor): DateTimeImmutable
    {
        if (!preg_match('/^[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}$/D', $valor)) {
            throw new InvalidArgumentException('Usa una fecha válida con formato AAAA-MM-DD.');
        }
        $fecha = DateTimeImmutable::createFromFormat('!Y-m-d', $valor, new DateTimeZone('America/Mexico_City'));
        if (!$fecha || $fecha->format('Y-m-d') !== $valor || $valor < '1000-01-02') {
            throw new InvalidArgumentException('Usa una fecha válida con formato AAAA-MM-DD.');
        }
        return $fecha;
    }

    public static function litros(mixed $valor): int
    {
        $decimal = (is_int($valor) || is_string($valor)) ? str_replace(',', '.', trim((string)$valor)) : '';
        if (!preg_match('/^([0-9]{1,9})(?:\.([0-9]{1,3}))?$/D', $decimal, $partes)) {
            throw new InvalidArgumentException('La lectura debe ser un decimal positivo o cero con hasta tres decimales.');
        }
        return (int)$partes[1] * 1000 + (int)str_pad($partes[2] ?? '', 3, '0');
    }

    public static function volumen(int $litros): string
    {
        return sprintf('%s%d.%03d', $litros < 0 ? '-' : '', intdiv(abs($litros), 1000), abs($litros) % 1000);
    }

    public static function dias(string $desde, string $hasta): DatePeriod
    {
        $inicio = self::fecha($desde);
        $fin = self::fecha($hasta);
        if ($fin < $inicio || $inicio->diff($fin)->days > 92) {
            throw new InvalidArgumentException('Selecciona un periodo de 1 a 93 días.');
        }
        return new DatePeriod($inicio, new DateInterval('P1D'), $fin, DatePeriod::INCLUDE_END_DATE);
    }

    public static function analizar(
        string $desde, string $hasta, string $modo, array $lecturas, array $sustituciones, array $revisiones, int $tolerancia
    ): array {
        if (!in_array($modo, ['diurno', 'diario', 'mensual'], true)) {
            throw new InvalidArgumentException('Selecciona un concentrado diurno, diario o mensual.');
        }
        $indexadas = self::indexar($lecturas);
        $registros = [];
        $litros = 0;
        $pendientes = 0;
        foreach (self::dias($desde, $hasta) as $dia) {
            $fila = self::intervalo($dia, $modo, $indexadas, $sustituciones, $tolerancia);
            $fila = self::aplica_revision($fila, $revisiones);
            $litros += $fila['litros'] ?? 0;
            $pendientes += (int)!in_array($fila['estado'], ['completo', 'aclarado'], true);
            unset($fila['litros']);
            $registros[] = $fila;
        }
        return ['registros' => $registros, 'total_m3' => self::volumen($litros),
            'total_parcial' => $pendientes > 0, 'pendientes' => $pendientes];
    }

    private static function indexar(array $lecturas): array
    {
        $resultado = [];
        foreach ($lecturas as $lectura) {
            if ($lectura['status_proceso'] !== 'rechazada') {
                $resultado[$lectura['fecha']][$lectura['turno']][$lectura['propietario']][] = $lectura;
            }
        }
        return $resultado;
    }

    private static function intervalo(DateTimeImmutable $dia, string $modo, array $filas, array $sustituciones, int $tolerancia): array
    {
        $fecha = $dia->format('Y-m-d');
        $diurno = $modo === 'diurno';
        $desde = $diurno ? $fecha : $dia->modify('-1 day')->format('Y-m-d');
        $inicio = $filas[$desde][$diurno ? 'manana' : 'tarde'] ?? [];
        $fin = $filas[$fecha]['tarde'] ?? [];
        $control = self::tramo($inicio['aguaban'] ?? [], $fin['aguaban'] ?? [], $sustituciones, $diurno);
        $cliente = self::tramo($inicio['cliente'] ?? [], $fin['cliente'] ?? [], $sustituciones, $diurno);
        return ['fecha' => $fecha, ...self::resultado($control, $cliente, $tolerancia)];
    }

    private static function resultado(array $control, array $cliente, int $tolerancia): array
    {
        $estado = 'completo';
        $detalle = 'Intervalo conciliado.';
        $diferencia = null;
        $huella = null;
        if ($control['error'] !== null) {
            $estado = 'pendiente';
            $detalle = 'Control Aguabán: ' . $control['error'];
        } elseif ($cliente['error'] !== null && $cliente['lecturas'] !== []) {
            $estado = 'contraste_pendiente';
            $detalle = 'Contraste del cliente: ' . $cliente['error'];
        } elseif ($cliente['volumen'] !== null) {
            $diferencia = abs($control['volumen'] - $cliente['volumen']);
            if ($diferencia > $tolerancia) {
                $estado = 'contraste_pendiente';
                $detalle = 'La diferencia supera la tolerancia del punto.';
            }
        }
        $lecturas = [...$control['lecturas'], ...$cliente['lecturas']];
        if ($estado === 'contraste_pendiente') {
            $huella = hash('sha256', json_encode([$lecturas, $tolerancia], JSON_THROW_ON_ERROR));
        }
        return [
            'control_m3' => self::m3_opcional($control['volumen']),
            'cliente_m3' => self::m3_opcional($cliente['volumen']),
            'diferencia_m3' => self::m3_opcional($diferencia),
            'lectura_inicial' => $control['inicial'],
            'lectura_final' => $control['final'],
            'lectura_cliente_inicial' => $cliente['inicial'],
            'lectura_cliente_final' => $cliente['final'],
            'segundos' => $control['segundos'],
            'caudal_lps' => self::caudal($control['volumen'], $control['segundos']),
            'litros' => $control['volumen'],
            'lectura_ids' => array_values(array_unique(array_map('intval', array_column($lecturas, 'id')))),
            'huella' => $huella,
            'estado' => $estado,
            'detalle' => $detalle,
        ];
    }

    private static function m3_opcional(?int $valor): ?string
    {
        return $valor === null ? null : self::volumen($valor);
    }

    private static function caudal(?int $litros, ?int $segundos): ?string
    {
        return $litros === null || !$segundos ? null : self::volumen(intdiv($litros * 1000, $segundos));
    }

    private static function aplica_revision(array $fila, array $revisiones): array
    {
        $motivo = $revisiones[$fila['fecha']][$fila['huella']] ?? null;
        if ($fila['estado'] === 'contraste_pendiente' && is_string($motivo)) {
            $fila['estado'] = 'aclarado';
            $fila['motivo_revision'] = $motivo;
        }
        return $fila;
    }

    private static function extremos(array $filas, array $sustituciones, bool $manana): ?array
    {
        if (count($filas) === 1) {
            return $filas[0];
        }
        if (count($filas) < 2) {
            return null;
        }
        // Un corte de recorrido tiene prioridad sobre las capturas de instalación o retiro.
        $retiros = array_column(array_column($sustituciones, 'retiro'), 'id');
        $instalaciones = array_column(array_column($sustituciones, 'instalacion'), 'id');
        $ordinarios = self::excluir_cortes($filas, [...$retiros, ...$instalaciones]);
        if (count($ordinarios) === 1) {
            return $ordinarios[0];
        }
        $especiales = self::excluir_cortes($filas, $manana ? $instalaciones : $retiros);
        return count($especiales) === 1 ? $especiales[0] : null;
    }

    private static function excluir_cortes(array $filas, array $ids): array
    {
        return array_values(array_filter($filas, static fn(array $fila): bool => !in_array($fila['id'], $ids, true)));
    }

    private static function tramo(array $inicios, array $fines, array $sustituciones, bool $diurno): array
    {
        $inicio = self::extremos($inicios, $sustituciones, $diurno);
        $fin = self::extremos($fines, $sustituciones, false);
        $resultado = ['volumen' => null, 'inicial' => $inicio['lectura_actual'] ?? null,
            'final' => $fin['lectura_actual'] ?? null, 'segundos' => null,
            'error' => null, 'lecturas' => [...$inicios, ...$fines]];
        if ($inicio === null) {
            $resultado['error'] = $inicios === [] ? 'falta la lectura de inicio.' : 'hay varias lecturas de inicio.';
            return $resultado;
        }
        if ($fin === null) {
            $resultado['error'] = $fines === [] ? 'falta la lectura de fin.' : 'hay varias lecturas de fin.';
            return $resultado;
        }
        $segmentos = self::segmentos($inicio, $fin, $sustituciones);
        $resultado['lecturas'] = [...$resultado['lecturas'], ...$segmentos];
        [$resultado['volumen'], $resultado['error']] = self::suma_segmentos($segmentos);
        if ($resultado['volumen'] !== null) {
            $resultado['segundos'] = self::segundos($inicio, $fin);
        }
        return $resultado;
    }

    private static function segmentos(array $inicio, array $fin, array $sustituciones): array
    {
        $actual = $inicio;
        $pasos = [$inicio];
        foreach ($sustituciones as $evento) {
            $retiro = $evento['retiro'];
            $instalacion = $evento['instalacion'];
            if (!self::evento_aplicable($evento, $actual, $fin)) {
                continue;
            }
            $pasos[] = $retiro;
            $pasos[] = $instalacion;
            $actual = $instalacion;
        }
        $pasos[] = $fin;
        return $pasos;
    }

    private static function evento_aplicable(array $evento, array $actual, array $fin): bool
    {
        return $evento['retiro']['medidor_id'] === $actual['medidor_id']
            && $evento['retiro']['marca_hora'] >= $actual['marca_hora']
            && $evento['instalacion']['marca_hora'] <= $fin['marca_hora'];
    }

    /** @return array{?int, ?string} */
    private static function suma_segmentos(array $pasos): array
    {
        $total = 0;
        foreach (array_chunk($pasos, 2) as [$inicio, $fin]) {
            $problema = self::error_cortes($inicio, $fin);
            if ($problema !== null) {
                return [null, $problema];
            }
            $diferencia = self::litros($fin['lectura_actual']) - self::litros($inicio['lectura_actual']);
            if ($diferencia < 0) {
                return [null, 'el acumulado final es menor que el inicial.'];
            }
            $total += $diferencia;
        }
        return [$total, null];
    }

    private static function error_cortes(array $inicio, array $fin): ?string
    {
        if ($inicio['status_proceso'] !== 'valida' || $fin['status_proceso'] !== 'valida') {
            return 'hay lecturas pendientes de validar.';
        }
        if ($inicio['medidor_id'] === null || $inicio['medidor_id'] !== $fin['medidor_id']) {
            return 'falta registrar el retiro y la instalación del cambio de medidor.';
        }
        if ($inicio['lectura_actual'] === null || $fin['lectura_actual'] === null) {
            return 'falta el acumulado de un corte.';
        }
        if ($inicio['marca_hora'] >= $fin['marca_hora'] && $inicio['id'] !== $fin['id']) {
            return 'la hora del corte inicial debe preceder al corte final.';
        }
        return null;
    }

    private static function segundos(array $inicio, array $fin): int
    {
        $zona = new DateTimeZone('America/Mexico_City');
        return (new DateTimeImmutable($fin['marca_hora'], $zona))->getTimestamp()
            - (new DateTimeImmutable($inicio['marca_hora'], $zona))->getTimestamp();
    }
}
