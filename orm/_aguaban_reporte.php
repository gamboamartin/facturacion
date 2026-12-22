<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use InvalidArgumentException;
use PDO;

/** Reporte transversal con el mismo cálculo que se usa para revisar y cerrar un punto. */
final class _aguaban_reporte
{
    private const MAXIMO_PUNTOS = 25;

    private readonly _aguaban_captura $captura;
    private readonly _aguaban_cierre $cierre;

    public function __construct(PDO $link, int $usuarioId)
    {
        $this->captura = new _aguaban_captura($link, $usuarioId);
        $this->cierre = new _aguaban_cierre($link, $usuarioId);
    }

    public function listar(array $filtros): array
    {
        $parametros = $this->parametros($filtros);
        $puntos = $this->captura->puntos($parametros['q'], $parametros['limite'], $parametros['offset']);
        $registros = [];
        $litros = 0;
        $pendientes = 0;
        foreach ($puntos['registros'] as $punto) {
            $fila = $this->fila($punto, $parametros['desde'], $parametros['hasta'], $parametros['modo']);
            $litros += $this->litros_de_total($fila['total_m3']);
            $pendientes += $fila['pendientes'];
            $registros[] = $fila;
        }

        return [
            'registros' => $registros,
            'desde' => $parametros['desde'],
            'hasta' => $parametros['hasta'],
            'modo' => $parametros['modo'],
            'total_pagina_m3' => _aguaban_consumo::volumen($litros),
            'pendientes_pagina' => $pendientes,
            'total_parcial' => $pendientes > 0,
            'offset' => $parametros['offset'],
            'limite' => $parametros['limite'],
            'siguiente' => $puntos['siguiente'],
        ];
    }

    /** La vista y la descarga consumen la misma proyección y los mismos filtros. */
    public function hoja(array $filtros): array
    {
        $parametros = _aguaban_hoja_reporte::filtros($filtros);
        $puntos = $this->captura->puntos_hoja($parametros['q'], self::MAXIMO_PUNTOS, $parametros['offset']);
        $columnas = _aguaban_hoja_reporte::columnas($parametros['formato'], $parametros['desde'], $parametros['hasta']);
        $hoy = _aguaban_medicion::hoy()->format('Y-m-d');
        $hastaCubierto = $parametros['desde'] <= $hoy ? min($parametros['hasta'], $hoy) : null;
        $alturas = $hastaCubierto === null || $parametros['formato'] !== 'diario' ? [] :
            $this->captura->alturas_hoja(array_column(array_filter($puntos['registros'],
                static fn(array $punto): bool => $punto['tipo_punto'] === 'cisterna'), 'id'), $parametros['desde']);
        $filas = [];
        foreach ($puntos['registros'] as $punto) {
            $concentrado = $this->datos_hoja($punto, $parametros, $hastaCubierto, $alturas);
            $filas[] = _aguaban_hoja_reporte::fila($punto, $parametros, $columnas, $concentrado, $hoy);
        }
        return [...$parametros, 'columnas' => $columnas, 'filas' => $filas, 'siguiente' => $puntos['siguiente'],
            'hasta_cubierto' => $hastaCubierto];
    }

    private function datos_hoja(array $punto, array $filtros, ?string $hastaCubierto, array $alturas): array
    {
        if ($hastaCubierto === null) {
            return [];
        }
        if ($punto['tipo_punto'] === 'cisterna') {
            return $filtros['formato'] === 'diario' ? ['alturas' => $alturas[$punto['id']] ?? []] : [];
        }
        return $this->cierre->concentrado((int)$punto['id'], $filtros['desde'], $hastaCubierto, $filtros['modo']);
    }

    private function fila(array $punto, string $desde, string $hasta, string $modo): array
    {
        $datos = [
            'punto_id' => (int)$punto['id'],
            'codigo' => $punto['codigo'],
            'descripcion' => $punto['descripcion'],
            'tipo_punto' => $punto['tipo_punto'],
        ];
        if ($punto['tipo_punto'] === 'cisterna') {
            return [...$datos, 'estado' => 'no_aplica', 'total_m3' => null, 'pendientes' => 0,
                'total_parcial' => false, 'intervalos' => []];
        }
        $concentrado = $this->cierre->concentrado($datos['punto_id'], $desde, $hasta, $modo);
        $parcial = $concentrado['total_parcial'];
        return [...$datos, 'estado' => $parcial ? 'pendiente' : 'completo',
            'total_m3' => $concentrado['total_m3'], 'pendientes' => $concentrado['pendientes'],
            'total_parcial' => $parcial, 'cierre_id' => $concentrado['cierre_id'] ?? null,
            'intervalos' => $concentrado['registros']];
    }

    private function parametros(array $filtros): array
    {
        if (array_diff(array_keys($filtros), ['desde', 'hasta', 'modo', 'q', 'limite', 'offset']) !== []) {
            throw new InvalidArgumentException('El reporte contiene filtros desconocidos.', 422);
        }
        $desde = $filtros['desde'] ?? null;
        $hasta = $filtros['hasta'] ?? null;
        $modo = $filtros['modo'] ?? null;
        $q = $filtros['q'] ?? '';
        if (!is_string($desde) || !is_string($hasta) || !is_string($q)
            || !in_array($modo, ['diurno', 'diario', 'mensual'], true)) {
            throw new InvalidArgumentException('Indica un periodo válido y selecciona el tipo de reporte.', 422);
        }
        _aguaban_consumo::dias($desde, $hasta);
        $limite = $this->entero($filtros['limite'] ?? self::MAXIMO_PUNTOS, 1, self::MAXIMO_PUNTOS);
        $offset = $this->entero($filtros['offset'] ?? 0, 0, 100000);
        return compact('desde', 'hasta', 'modo', 'q', 'limite', 'offset');
    }

    private function entero(mixed $valor, int $minimo, int $maximo): int
    {
        $rango = ['options' => ['min_range' => $minimo, 'max_range' => $maximo]];
        $entero = (is_int($valor) || is_string($valor)) ? filter_var($valor, FILTER_VALIDATE_INT, $rango) : false;
        if ($entero === false) {
            throw new InvalidArgumentException('La página del reporte admite hasta 25 puntos.', 422);
        }
        return $entero;
    }

    private function litros_de_total(?string $total): int
    {
        if ($total === null) {
            return 0;
        }
        // Los totales del concentrado tienen exactamente tres decimales y pueden superar una lectura individual.
        [$metros, $litros] = explode('.', $total);
        return (int)$metros * 1000 + (int)$litros;
    }
}
