<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use gamboamartin\errores\errores;
use PDO;

/** Reaplica los impuestos de una partida de factura sin eliminar su concepto ni sus vínculos. */
final class _emision_impuestos_partida
{
    private const CAMPOS = ['cat_sat_tipo_factor_id', 'cat_sat_factor_id', 'cat_sat_tipo_impuesto_id'];
    private const TIPOS = ['fc_traslado' => fc_traslado::class, 'fc_retenido' => fc_retenido::class];

    public function __construct(private readonly PDO $link)
    {
    }

    public static function reglas(array $impuestos): array
    {
        return array_map(static function (array $filas): array {
            $reglas = [];
            foreach ($filas as $fila) {
                $regla = [];
                foreach (self::CAMPOS as $campo) {
                    $valor = filter_var($fila[$campo] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
                    if ($valor === false) {
                        throw new _cliente_error_api('La configuración fiscal de la partida no permite un recálculo verificable.',
                            409, 'RECALCULO_IMPUESTOS_NO_COMPATIBLES');
                    }
                    $regla[$campo] = $valor;
                }
                $clave = implode(':', $regla);
                if (isset($reglas[$clave])) {
                    throw new _cliente_error_api('Se encontraron reglas de impuesto repetidas para la partida.', 409,
                        'RECALCULO_IMPUESTOS_NO_COMPATIBLES');
                }
                $regla['factor'] = number_format((float)($fila['cat_sat_factor_factor'] ?? 0), 9, '.', '');
                $regla['tipo_factor'] = strtolower((string)($fila['cat_sat_tipo_factor_codigo']
                    ?? $fila['cat_sat_tipo_factor_descripcion'] ?? ''));
                $reglas[$clave] = $regla;
            }
            sort($reglas, SORT_REGULAR);
            return $reglas;
        }, $impuestos);
    }

    public function reemplaza(int $partida, array $reglas): void
    {
        if (!$this->link->inTransaction()) {
            throw new \LogicException('Reemplazar impuestos requiere una transacción.');
        }
        foreach (self::TIPOS as $tabla => $clase) {
            $tipo = $tabla === 'fc_traslado' ? 0 : 1;
            $modelo = new $clase($this->link);
            $q = $this->link->prepare("SELECT id FROM $tabla WHERE fc_partida_id=? ORDER BY id FOR UPDATE");
            $q->execute([$partida]);
            foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $id) {
                $r = $modelo->elimina_bd((int)$id);
                self::verifica($r);
            }
            foreach ($reglas[$tipo] as $regla) {
                $datos = array_intersect_key($regla, array_flip(self::CAMPOS));
                $descripcion = sprintf('Partida %d - impuesto %d - factor %d - tipo %d', $partida,
                    $datos['cat_sat_tipo_impuesto_id'], $datos['cat_sat_factor_id'], $datos['cat_sat_tipo_factor_id']);
                $r = $modelo->alta_registro($datos + ['fc_partida_id'=>$partida, 'descripcion'=>$descripcion]);
                self::verifica($r);
            }
        }
    }

    public static function verifica(mixed $resultado): void
    {
        if (errores::$error || (is_array($resultado) && !empty($resultado['error'])) || $resultado === false) {
            throw new _cliente_error_api('El modelo nativo rechazó el recálculo de la partida.', 409,
                'RECALCULO_MODELO_RECHAZADO');
        }
    }
}
