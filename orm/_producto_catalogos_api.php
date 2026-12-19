<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use PDO;

final class _producto_catalogos_api
{
    public const TABLAS = [
        'tipos-producto' => 'com_tipo_producto',
        'claves-sat' => 'cat_sat_cve_prod',
        'unidades' => 'cat_sat_unidad',
        'objetos-impuesto' => 'cat_sat_obj_imp',
        'configuraciones-impuestos' => 'cat_sat_conf_imps',
        'tipos-impuesto' => 'cat_sat_tipo_impuesto',
        'tipos-factor' => 'cat_sat_tipo_factor',
        'factores' => 'cat_sat_factor',
        'tipos-cliente' => 'com_tipo_cliente',
    ];
    private const IMPUESTOS = [
        'cat_sat_conf_imps', 'cat_sat_tipo_impuesto', 'cat_sat_tipo_factor', 'cat_sat_factor',
    ];
    private const FUENTES_FISCALES = ['cat_sat_traslado_conf', 'cat_sat_retencion_conf'];

    public function __construct(private readonly PDO $link, private readonly int $grupo, private readonly int $usuario)
    {
    }

    public function catalogo(string $nombre, array $datos): array
    {
        $acl = new _permiso_accion_api($this->link);
        if ($this->usuario <= 0 || !($acl->permite($this->grupo, 'com_producto', 'lista')
            || $acl->permite($this->grupo, 'com_producto', 'alta_bd')
            || $acl->permite($this->grupo, 'com_producto', 'modifica_bd'))) {
            throw new _cliente_error_api('Sin permiso para consultar catálogos de productos.', 403, 'PERMISO_DENEGADO');
        }
        $tabla = self::TABLAS[$nombre] ?? null;
        if ($tabla === null) {
            throw new _cliente_error_api('Catálogo no disponible.', 404, 'CATALOGO_NO_ENCONTRADO');
        }
        $descripcion = $tabla === 'cat_sat_factor' ? 't.descripcion_select' : 't.descripcion';
        [$limite, $offset] = _catalogo_facturacion_api::pagina($datos + ['limite' => 5]);
        [$where, $params] = $this->filtros($tabla, $descripcion, $datos);
        $sql = "SELECT t.id,t.codigo,$descripcion AS descripcion FROM $tabla t WHERE t.status='activo'"
            . $where . ' ORDER BY descripcion,t.id LIMIT ' . ($limite + 1) . " OFFSET $offset";
        $q = $this->link->prepare($sql);
        $q->execute($params);
        $filas = $q->fetchAll(PDO::FETCH_ASSOC);
        $registros = array_map(static fn(array $fila): array => [
            'id' => (int)$fila['id'], 'codigo' => (string)$fila['codigo'], 'descripcion' => (string)$fila['descripcion'],
        ], array_slice($filas, 0, $limite));

        return ['exito' => true, 'registros' => $registros, 'limite' => $limite, 'offset' => $offset,
            'siguiente' => count($filas) > $limite ? $offset + $limite : null];
    }

    private function filtros(string $tabla, string $descripcion, array $datos): array
    {
        $where = [];
        $params = [];
        $dependencias = [];
        $opciones = in_array($tabla, self::IMPUESTOS, true)
            ? array_map(static fn(string $catalogo): string => $catalogo . '_id', array_diff(self::IMPUESTOS, [$tabla]))
            : [];

        foreach ($datos as $campo => $valor) {
            if (in_array($campo, ['limite', 'offset'], true)) {
                continue;
            }
            if (in_array($campo, $opciones, true)) {
                $dependencias[$campo] = _cliente_lectura_api::id($valor);
                continue;
            }
            [$filtro, $valores] = match ($campo) {
                'id' => ['t.id=?', [_cliente_lectura_api::id($valor)]],
                'codigo' => ['t.codigo=?', [_cliente_lectura_api::texto($valor)]],
                'descripcion' => ["$descripcion LIKE ? ESCAPE '!'", [self::patron($valor)]],
                'q' => ["(t.codigo LIKE ? ESCAPE '!' OR $descripcion LIKE ? ESCAPE '!')",
                    array_fill(0, 2, self::patron($valor))],
                default => throw new _cliente_error_api('Filtro no permitido para este catálogo.', 400, 'FILTRO_INVALIDO'),
            };
            $where[] = $filtro;
            array_push($params, ...$valores);
        }

        if ($dependencias !== []) {
            [$filtro, $valores] = self::dependenciaFiscal($tabla, $dependencias);
            $where[] = $filtro;
            array_push($params, ...$valores);
        }
        return [$where === [] ? '' : ' AND ' . implode(' AND ', $where), $params];
    }

    private static function dependenciaFiscal(string $tabla, array $dependencias): array
    {
        $restricciones = ['r.' . $tabla . "_id=t.id", "r.status='activo'"];
        foreach (array_keys($dependencias) as $columna) {
            $restricciones[] = 'r.' . $columna . '=?';
        }
        $predicado = implode(' AND ', $restricciones);
        $fuentes = array_map(static fn(string $fuente): string =>
            "EXISTS (SELECT 1 FROM $fuente r WHERE $predicado)", self::FUENTES_FISCALES);
        return ['(' . implode(' OR ', $fuentes) . ')',
            [...array_values($dependencias), ...array_values($dependencias)]];
    }

    private static function patron(mixed $valor): string
    {
        return _cliente_lectura_api::contiene(_cliente_lectura_api::texto($valor));
    }
}
