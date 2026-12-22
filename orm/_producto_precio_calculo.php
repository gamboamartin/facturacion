<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use gamboamartin\cat_sat\models\cat_sat_conf_imps;
use gamboamartin\errores\errores;
use PDO;

/** Cálculo de lectura. Los DECIMAL de la base conservan los centavos. */
final class _producto_precio_calculo
{
    public function __construct(private readonly PDO $link)
    {
    }

    public function aplicable(int $producto, int $cliente, string $fecha, mixed $cantidad): array
    {
        if ((!is_string($cantidad) && !is_int($cantidad) && !is_float($cantidad))
            || !preg_match('/\A[0-9]{1,12}(?:\.[0-9]{1,4})?\z/D', (string)$cantidad)
            || !preg_match('/[1-9]/', (string)$cantidad)) {
            throw new _cliente_error_api('La cantidad debe ser positiva y tener hasta cuatro decimales.', 400, 'CANTIDAD_INVALIDA');
        }
        $row = $this->observa($producto, $cliente, $fecha);
        $observados = $row['precios_observados'];
        $precio = self::decimal($row['com_producto_precio']);
        $impuestos = $this->impuestos((int)$row['cat_sat_conf_imps_id'], $producto);
        $totales = $this->totales($precio, (string)$cantidad, $impuestos);
        $historico = $fecha < _precio_producto_vigente::fecha_actual();
        $origen = match ($row['precio_origen']) {
            'producto' => 'base',
            'global_vigente' => 'general_vigencia',
            'cliente_vigente' => 'cliente_vigencia',
            default => $row['precio_origen'],
        };
        return [
            'exito' => true, 'producto_id' => $producto, 'cliente_id' => $cliente ?: null,
            'fecha' => $fecha, 'cantidad' => (string)$cantidad,
            'precio_base' => self::decimal($observados['base']),
            'precio_tipo_cliente' => self::decimal($observados['tipo']),
            'precio_cliente' => self::decimal($observados['cliente']),
            'precio_vigente' => self::decimal($row['precio_vigencia_disponible']['precio'] ?? null),
            'precio_aplicable' => $precio, 'origen_precio' => $origen,
            'vigencia_id' => isset($row['precio_vigencia']['id']) ? (int)$row['precio_vigencia']['id'] : null,
            'cat_sat_conf_imps_id' => (int)$row['cat_sat_conf_imps_id'],
            'historico_reconstruido' => $historico ? false : null,
            'advertencias' => $historico ? ['Se simula con la configuración disponible. El catálogo anterior no conserva una versión histórica completa.'] : [],
            ...array_intersect_key($totales, array_flip(['subtotal', 'impuestos_trasladados', 'impuestos_retenidos', 'total'])),
        ];
    }

    /** Cotiza una partida con su configuración vigente o, en edición, con los impuestos conservados. */
    public function partida(
        int $producto,
        int $cliente,
        string $fecha,
        string $cantidad,
        ?string $valorUnitario,
        string $descuento,
        ?string $porcentaje,
        ?array $impuestosRegistrados = null,
        bool $incluirReglas = false
    ): array {
        $row = $this->observa($producto, $cliente, $fecha);
        $precio = self::decimal($row['com_producto_precio']);
        $conf = (int)$row['cat_sat_conf_imps_id'];
        $impuestos = $impuestosRegistrados ?? $this->impuestos($conf, $producto);
        $totales = $this->totales($valorUnitario ?? $precio, $cantidad, $impuestos, $descuento, $porcentaje);
        if ($totales['excede_base']) {
            throw new _cliente_error_api('El descuento excede el importe base.', 422, 'DESCUENTO_EXCEDE_BASE');
        }
        unset($totales['excede_base']);
        return [
            'precio_automatico' => $precio,
            'valor_unitario' => $valorUnitario ?? $precio,
            'origen_automatico' => match ($row['precio_origen']) {
                'producto' => 'base',
                'global_vigente' => 'general_vigencia',
                default => $row['precio_origen'],
            },
            'vigencia_id' => isset($row['precio_vigencia']['id']) ? (int)$row['precio_vigencia']['id'] : null,
            'cat_sat_conf_imps_id' => $conf,
            ...($incluirReglas ? ['reglas_fiscales' => $impuestos] : []),
            ...$totales,
        ];
    }

    /** Simula el mismo orden del motor con el precio propuesto en el ámbito seleccionado. */
    public function proyecta(int $id, array $datos, ?array $anterior): array
    {
        $fecha = $datos['fecha_inicio'] ?? _precio_producto_vigente::fecha_actual();
        $cliente = $datos['com_cliente_id'] ?? 0;
        $row = $this->observa($id, $cliente, $fecha);
        $observados = $row['precios_observados'];
        $campo = $datos['tipo'] === 'tipo_cliente' ? 'tipo' : $datos['tipo'];
        if ($campo === 'tipo' && $anterior && $anterior['marca_status'] !== 'inactivo') {
            $observados[$campo] = $anterior['precio'];
        }
        $actual = $this->proyectado($observados, $id, $cliente, $fecha);
        $observados[$campo] = $datos['precio'];
        return [$actual, $this->proyectado($observados, $id, $cliente, $fecha)];
    }

    private function observa(int $producto, int $cliente, string $fecha): array
    {
        $row = (new com_producto($this->link))->precio_aplicable_row($cliente, $producto, $fecha);
        if (errores::$error) {
            throw new _cliente_error_api('No fue posible resolver el precio del producto.', 409, 'PRECIO_NO_RESUELTO');
        }
        return $row;
    }

    private function proyectado(array $valores, int $producto, int $cliente, string $fecha): string
    {
        $vigencias = [];
        foreach (['general_vigencia' => null, 'cliente_vigencia' => $cliente] as $tipo => $ambito) {
            if ($valores[$tipo] !== null) {
                $vigencias[] = ['com_producto_id' => $producto, 'com_cliente_id' => $ambito, 'precio' => $valores[$tipo],
                    'status' => 'activo', 'vigente_desde' => $fecha, 'vigente_hasta' => $fecha];
            }
        }
        $r = _precio_producto_vigente::resolver((float)$valores['base'],
            $valores['tipo'] === null ? null : (float)$valores['tipo'],
            $valores['cliente'] === null ? null : (float)$valores['cliente'],
            $vigencias, $producto, $cliente, $fecha);
        return self::decimal($r['precio']);
    }

    public static function decimal(float|int|string|null $precio): ?string
    {
        return $precio === null ? null : number_format((float)$precio, 2, '.', '');
    }

    public function diferencia(?string $actual, ?string $propuesto): array
    {
        if ($actual === null || $propuesto === null) {
            return ['diferencia' => null, 'diferencia_porcentual' => null];
        }
        $q = $this->link->prepare('SELECT CAST(p-a AS DECIMAL(24,2)) AS diferencia,
                CAST(ROUND((p-a)/NULLIF(a,0)*100,2) AS DECIMAL(34,2)) AS diferencia_porcentual
            FROM (SELECT CAST(? AS DECIMAL(24,2)) AS a, CAST(? AS DECIMAL(24,2)) AS p) precios');
        $q->execute([$actual, $propuesto]);
        return $q->fetch(PDO::FETCH_ASSOC);
    }

    private function impuestos(int $conf, int $producto): array
    {
        if ($conf > 0) {
            $resultados = (new cat_sat_conf_imps($this->link))->get_impuestos($conf);
            if (errores::$error) {
                throw new _cliente_error_api('No se pudo verificar la configuración fiscal aplicable.', 503, 'IMPUESTOS_NO_VERIFICADOS');
            }
            return [$resultados->traslados, $resultados->retenciones];
        }
        $traslados = (new fc_conf_traslado($this->link))->get_configuraciones($producto);
        $retenciones = (new fc_conf_retenido($this->link))->get_configuraciones($producto);
        if (errores::$error) {
            throw new _cliente_error_api('No se pudo verificar la configuración fiscal del producto.', 503, 'IMPUESTOS_NO_VERIFICADOS');
        }
        return [$traslados->registros, $retenciones->registros];
    }

    private function totales(
        string $precio,
        string $cantidad,
        array $impuestos,
        string $descuento = '0',
        ?string $porcentaje = null
    ): array
    {
        [$exprTras,$paramsTras] = $this->tasas($impuestos[0]);
        [$exprRet,$paramsRet] = $this->tasas($impuestos[1]);
        $exprDescuento = $porcentaje === null ? 'CAST(? AS DECIMAL(36,2))'
            : 'CAST(ROUND(base * CAST(? AS DECIMAL(7,4)) / 100,2) AS DECIMAL(36,2))';
        $q = $this->link->prepare("SELECT base, descuento, descuento > base AS excede_base,
                subtotal, impuestos_trasladados, impuestos_retenidos,
                subtotal+impuestos_trasladados-impuestos_retenidos AS total
            FROM (SELECT base, descuento, subtotal,
                CAST($exprTras AS DECIMAL(36,2)) AS impuestos_trasladados,
                CAST($exprRet AS DECIMAL(36,2)) AS impuestos_retenidos
                FROM (SELECT base, descuento, base-descuento AS subtotal
                    FROM (SELECT base, $exprDescuento AS descuento
                        FROM (SELECT CAST(ROUND(ROUND(CAST(? AS DECIMAL(24,4))*CAST(? AS DECIMAL(16,4)),4),2)
                            AS DECIMAL(36,2)) AS base) base_importe) descuentos) neto) importes");
        $q->execute([...$paramsTras, ...$paramsRet, $porcentaje ?? $descuento, $precio, $cantidad]);
        return $q->fetch(PDO::FETCH_ASSOC);
    }

    private function tasas(array $filas): array
    {
        $sumandos = ['0'];
        $parametros = [];
        foreach ($filas as $fila) {
            $tasa = $fila['cat_sat_factor_factor'] ?? null;
            $factor = strtolower((string)($fila['cat_sat_tipo_factor_codigo'] ?? $fila['cat_sat_tipo_factor_descripcion'] ?? ''));
            if ($factor === 'exento') {
                continue;
            }
            if (!is_numeric($tasa) || (float)$tasa < 0) {
                throw new _cliente_error_api('Existe un factor fiscal inválido.', 503, 'IMPUESTOS_NO_VERIFICADOS');
            }
            $sumandos[] = 'ROUND(subtotal*ROUND(CAST(? AS DECIMAL(20,9)),6),2)';
            $parametros[] = (string)$tasa;
        }
        return [implode('+', $sumandos), $parametros];
    }
}
