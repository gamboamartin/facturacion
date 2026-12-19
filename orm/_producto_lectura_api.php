<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use InvalidArgumentException;
use PDO;

final class _producto_lectura_api
{
    public const ORDEN = [
        'id_asc' => 'p.id ASC', 'id_desc' => 'p.id DESC',
        'codigo_asc' => 'p.codigo ASC,p.id ASC', 'codigo_desc' => 'p.codigo DESC,p.id DESC',
        'descripcion_asc' => 'p.descripcion ASC,p.id ASC', 'descripcion_desc' => 'p.descripcion DESC,p.id DESC',
        'precio_asc' => 'p.precio ASC,p.id ASC', 'precio_desc' => 'p.precio DESC,p.id DESC',
        'fecha_asc' => 'p.fecha_alta ASC,p.id ASC', 'fecha_desc' => 'p.fecha_alta DESC,p.id DESC',
    ];
    private const IDS = [
        'id', 'com_tipo_producto_id', 'cat_sat_cve_prod_id', 'cat_sat_unidad_id',
        'cat_sat_obj_imp_id', 'cat_sat_conf_imps_id',
    ];
    private const FECHAS = [
        'fecha_alta' => ['fecha_alta_desde', 'fecha_alta_hasta'],
        'fecha_update' => ['fecha_modificacion_desde', 'fecha_modificacion_hasta'],
    ];
    private const PRECIOS = [
        'com_cliente_id', 'com_tipo_cliente_id', 'con_precio_especial', 'con_precio_vigente',
        'vigencia_desde', 'vigencia_hasta',
    ];
    private const CATALOGOS = [
        'unidad' => ['cat_sat_unidad', 'cat_sat_unidad_id'],
        'clave_sat' => ['cat_sat_cve_prod', 'cat_sat_cve_prod_id'],
        'tipo_producto' => ['com_tipo_producto', 'com_tipo_producto_id'],
        'objeto_impuesto' => ['cat_sat_obj_imp', 'cat_sat_obj_imp_id'],
        'configuracion_impuestos' => ['cat_sat_conf_imps', 'cat_sat_conf_imps_id'],
    ];

    private ?array $tablasPrecios = null;

    public function __construct(private readonly PDO $link, private readonly int $grupo, private readonly int $usuario)
    {
    }

    public static function filtros(): array
    {
        return [...self::IDS, ...self::PRECIOS, 'q','codigo','codigo_parcial','descripcion','codigo_sat',
            'codigo_sat_parcial','precio','precio_min','precio_max','precio_cero','status','fecha_alta_desde',
            'fecha_alta_hasta','fecha_modificacion_desde','fecha_modificacion_hasta','sin_configuracion_fiscal',
            'orden','limite','offset'];
    }

    public function filtrosDisponibles(): array
    {
        if (!$this->permite('lista')) {
            return [];
        }
        $filtros = self::filtros();
        if (!$this->permite('aplicar_precio')) {
            return array_values(array_diff($filtros, self::PRECIOS));
        }
        $restringidos = [];
        if (!(new _permiso_accion_api($this->link))->permite($this->grupo, 'com_cliente', 'lista')) {
            $restringidos[] = 'com_cliente_id';
        }
        if (!$this->conTabla('com_precio_producto_vigencia')) {
            array_push($restringidos,'con_precio_vigente','vigencia_desde','vigencia_hasta');
        }
        return array_values(array_diff($filtros, $restringidos));
    }

    public function lista(array $datos): array
    {
        $this->exige('lista');
        if (array_diff(array_keys($datos), self::filtros())) {
            throw new _cliente_error_api('Filtro no permitido para productos.', 400, 'FILTRO_INVALIDO');
        }
        [$limite, $offset] = _catalogo_facturacion_api::pagina($datos);
        $orden = $datos['orden'] ?? 'id_asc';
        if (!is_string($orden) || !isset(self::ORDEN[$orden])) {
            throw new _cliente_error_api('El orden de productos no es válido.', 400, 'FILTRO_INVALIDO');
        }
        $this->validaRangos($datos);
        [$where, $params] = $this->condiciones($datos);
        $columnas = ['p.id','p.codigo','p.descripcion','p.precio','p.codigo_sat','p.status','p.fecha_alta',
            'p.fecha_update', ...array_map(static fn(string $campo): string => "p.$campo", array_slice(self::IDS, 1))];
        [$catalogos, $joins] = self::uniones();
        $sql = 'SELECT ' . implode(',', [...$columnas, ...$catalogos]) . " FROM com_producto p $joins"
            . ($where === [] ? '' : ' WHERE ' . implode(' AND ', $where))
            . ' ORDER BY ' . self::ORDEN[$orden] . ' LIMIT ' . ($limite + 1) . " OFFSET $offset";
        $q = $this->link->prepare($sql);
        $q->execute($params);
        $filas = $q->fetchAll(PDO::FETCH_ASSOC);

        return ['exito' => true, 'registros' => array_map(self::registro(...), array_slice($filas, 0, $limite)),
            'limite' => $limite, 'offset' => $offset, 'siguiente' => count($filas) > $limite ? $offset + $limite : null];
    }

    public function detalle(int $id): array
    {
        $this->exige('lista');
        $fila = $this->fila($id);
        $version = $this->version($fila);
        [$columnas, $joins] = self::uniones();
        $q = $this->link->prepare('SELECT ' . implode(',', $columnas) . " FROM com_producto p $joins WHERE p.id=?");
        $q->execute([$id]);
        $registro = self::registro($fila + ($q->fetch(PDO::FETCH_ASSOC) ?: []));
        $impuestos = (new _producto_impuestos_api($this->link, $this->grupo, $this->usuario))->actuales($id, $fila);
        return ['exito' => true, 'registro' => $registro + [
            'precio_base' => $registro['precio'], 'version' => $version,
            'impuestos_trasladados' => $impuestos['traslados'], 'impuestos_retenidos' => $impuestos['retenciones'],
            ...$this->indicadores($id),
        ], 'acciones_disponibles' => $this->acciones($fila)];
    }

    /** Lectura interna. La acción del llamador se autoriza antes de solicitar la fila. */
    public function fila(int $id, bool $bloquea = false): array
    {
        $q = $this->link->prepare('SELECT * FROM com_producto WHERE id=?' . ($bloquea ? ' FOR UPDATE' : ''));
        $q->execute([$id]);
        $fila = $q->fetch(PDO::FETCH_ASSOC);
        if ($fila === false) {
            throw new _cliente_error_api('Producto no encontrado.', 404, 'PRODUCTO_NO_ENCONTRADO');
        }
        return $fila;
    }

    public function version(array $fila): string
    {
        $q = $this->link->prepare("SELECT 'T' clase,cat_sat_tipo_impuesto_id impuesto,cat_sat_tipo_factor_id tipo,
            cat_sat_factor_id factor,status FROM fc_conf_traslado WHERE com_producto_id=?
            UNION ALL SELECT 'R',cat_sat_tipo_impuesto_id,cat_sat_tipo_factor_id,cat_sat_factor_id,status
            FROM fc_conf_retenido WHERE com_producto_id=? ORDER BY clase,impuesto,tipo,factor,status");
        $q->execute([(int)$fila['id'], (int)$fila['id']]);
        ksort($fila);
        return hash('sha256', serialize([$fila, $q->fetchAll(PDO::FETCH_ASSOC)]));
    }

    public function permite(string $accion): bool
    {
        return $this->usuario > 0 && (new _permiso_accion_api($this->link))->permite($this->grupo, 'com_producto', $accion);
    }

    public function exige(string $accion): void
    {
        if (!$this->permite($accion)) {
            throw new _cliente_error_api('Sin permiso para esta operación de productos.', 403, 'PERMISO_DENEGADO');
        }
    }

    private function acciones(array $fila): array
    {
        $escritura = $this->conTabla('com_producto_operacion_api');
        $modifica = $escritura && $this->permite('modifica_bd');
        $estado = $escritura && ($this->permite('status') || $this->permite('estado_producto_api'));
        $precios = $this->permite('aplicar_precio');
        $administra = $precios && $escritura && $this->permite('aplicar_precio_bd');

        return ['consultar' => true, 'modificar' => $modifica,
            'desactivar' => $estado && $fila['status'] === 'activo'
                && !(new _producto_dependencias_api($this->link))->automaticoActivo((int)$fila['id']),
            'reactivar' => $estado && $fila['status'] !== 'activo',
            'eliminar' => $escritura && $this->puedeEliminar((int)$fila['id']),
            'consultar_precios' => $precios, 'modificar_precios' => $administra,
            'programar_precios' => $administra && $this->conTabla('com_precio_producto_vigencia'),
            'consultar_impuestos' => true, 'modificar_impuestos' => $modifica,
            'consultar_historial' => $escritura && $this->permite('historial_producto_api')];
    }

    private function puedeEliminar(int $id): bool
    {
        if (!$this->permite('elimina_bd')) {
            return false;
        }
        try {
            [, $bloquea] = (new _producto_dependencias_api($this->link))->impacto($id);
            return !$bloquea;
        } catch (_cliente_error_api) {
            return false;
        }
    }

    private function indicadores(int $id): array
    {
        if (!$this->permite('aplicar_precio')) {
            return [];
        }
        [$where, $params] = $this->precios(['con_precio_especial' => '1', 'con_precio_vigente' => '1']);
        $q = $this->link->prepare("SELECT ($where[0]) AS con_precio_especial, ($where[1]) AS con_precio_vigente
            FROM com_producto p WHERE p.id=?");
        $q->execute([...$params, $id]);
        return array_map(static fn(mixed $v): bool => (bool)$v, $q->fetch(PDO::FETCH_ASSOC) ?: []);
    }

    private static function uniones(): array
    {
        $columnas = [];
        $joins = [];
        foreach (self::CATALOGOS as $alias => [$tabla, $campo]) {
            $joins[] = "LEFT JOIN $tabla $alias ON $alias.id=p.$campo";
            foreach (['id', 'codigo', 'descripcion', 'status'] as $propiedad) {
                $columnas[] = "$alias.$propiedad AS {$alias}_{$propiedad}";
            }
        }
        return [$columnas, implode(' ', $joins)];
    }

    public static function registro(array $fila): array
    {
        $campos = ['id','codigo','descripcion','precio','codigo_sat','status','fecha_alta','fecha_update', ...self::IDS];
        $salida = array_intersect_key($fila, array_fill_keys($campos, true));
        $salida['id'] = (int)$fila['id'];
        // El esquema heredado de producto guarda importes con dos decimales.
        $salida['precio'] = number_format((float)$fila['precio'], 2, '.', '');
        $salida['fecha_modificacion'] = $fila['fecha_update'] ?? null;
        foreach (self::CATALOGOS as $alias => [$tabla, $campo]) {
            if (array_key_exists($campo, $salida)) {
                $salida[$campo] = $salida[$campo] === null ? null : (int)$salida[$campo];
            }
            if (array_key_exists($alias . '_id', $fila)) {
                $salida[$alias] = $fila[$alias . '_id'] === null ? null : [
                    'id' => (int)$fila[$alias . '_id'], 'codigo' => (string)$fila[$alias . '_codigo'],
                    'descripcion' => (string)$fila[$alias . '_descripcion'],
                ];
            }
        }
        return $salida;
    }

    private function condiciones(array $datos): array
    {
        $where = $params = [];
        foreach ($datos as $campo => $valor) {
            if (in_array($campo, [...self::PRECIOS, 'orden', 'limite', 'offset'], true)) {
                continue;
            }
            [$condicion, $valores] = self::filtro($campo, $valor);
            $where[] = $condicion;
            array_push($params, ...$valores);
        }
        $precios = array_intersect_key($datos, array_fill_keys(self::PRECIOS, true));
        if ($precios !== []) {
            $this->exige('aplicar_precio');
            [$adicionales, $valores] = $this->precios($precios);
            array_push($where, ...$adicionales);
            array_push($params, ...$valores);
        }
        return [$where, $params];
    }

    private static function filtro(string $campo, mixed $valor): array
    {
        if (in_array($campo, self::IDS, true)) {
            return ["p.$campo=?", [_cliente_lectura_api::id($valor)]];
        }
        foreach (self::FECHAS as $columna => [$desde, $hasta]) {
            if ($campo === $desde) {
                return ["p.$columna>=?", [self::fecha($valor)]];
            }
            if ($campo === $hasta) {
                return ["p.$columna<DATE_ADD(?,INTERVAL 1 DAY)", [self::fecha($valor)]];
            }
        }
        return match ($campo) {
            'q' => ["(p.codigo LIKE ? ESCAPE '!' OR p.descripcion LIKE ? ESCAPE '!' OR p.codigo_sat LIKE ? ESCAPE '!')",
                array_fill(0, 3, self::patron($valor))],
            'codigo', 'codigo_sat' => ["p.$campo=?", [_cliente_lectura_api::texto($valor)]],
            'codigo_parcial' => ["p.codigo LIKE ? ESCAPE '!'", [self::patron($valor)]],
            'codigo_sat_parcial' => ["p.codigo_sat LIKE ? ESCAPE '!'", [self::patron($valor)]],
            'descripcion' => ["p.descripcion LIKE ? ESCAPE '!'", [self::patron($valor)]],
            'precio' => ['p.precio=?', [self::precio($valor)]],
            'precio_min' => ['p.precio>=?', [self::precio($valor)]],
            'precio_max' => ['p.precio<=?', [self::precio($valor)]],
            'precio_cero' => ['p.precio' . (self::booleano($valor) ? '=' : '<>') . '0', []],
            'status' => ['p.status=?', [self::status($valor)]],
            'sin_configuracion_fiscal' => [self::sinFiscal(self::booleano($valor)), []],
            default => throw new _cliente_error_api('Filtro no permitido para productos.', 400, 'FILTRO_INVALIDO'),
        };
    }

    private static function sinFiscal(bool $valor): string
    {
        $faltante = "(clave_sat.id IS NULL OR clave_sat.status<>'activo' OR unidad.id IS NULL OR unidad.status<>'activo'
            OR objeto_impuesto.id IS NULL OR objeto_impuesto.status<>'activo' OR configuracion_impuestos.id IS NULL
            OR configuracion_impuestos.status<>'activo')";
        return $valor ? $faltante : 'NOT ' . $faltante;
    }

    private function precios(array $datos): array
    {
        $cliente = isset($datos['com_cliente_id']) ? _cliente_lectura_api::id($datos['com_cliente_id']) : null;
        $tipo = isset($datos['com_tipo_cliente_id']) ? _cliente_lectura_api::id($datos['com_tipo_cliente_id']) : null;
        if ($cliente !== null) {
            if (!(new _permiso_accion_api($this->link))->permite($this->grupo, 'com_cliente', 'lista')) {
                throw new _cliente_error_api('Sin permiso para consultar el cliente indicado.', 403, 'PERMISO_DENEGADO');
            }
            (new _cliente_lectura_api($this->link, $this->grupo, $this->usuario))->registroVisible($cliente);
        }
        $where = $params = [];
        if (isset($datos['con_precio_especial']) || $cliente !== null || $tipo !== null) {
            $afirmativo = !isset($datos['con_precio_especial']) || self::booleano($datos['con_precio_especial']);
            [$sql, $valores] = $this->especial($cliente, $tipo, $afirmativo);
            $where[] = $afirmativo ? $sql : 'NOT ' . $sql;
            array_push($params, ...$valores);
        }
        if (array_intersect(['con_precio_vigente','vigencia_desde','vigencia_hasta'], array_keys($datos))) {
            [$sql, $valores] = $this->vigencia($datos, $cliente, $tipo);
            $where[] = !isset($datos['con_precio_vigente']) || self::booleano($datos['con_precio_vigente'])
                ? $sql : 'NOT ' . $sql;
            array_push($params, ...$valores);
        }
        return [$where, $params];
    }

    private function especial(?int $cliente, ?int $tipo, bool $afirmativo): array
    {
        $fuentes = [];
        $valores = [];
        if ($cliente !== null || $tipo === null) {
            [$filtro, $p] = $this->alcanceCliente('r', $cliente, null);
            $individuales[] = "EXISTS (SELECT 1 FROM com_precio_cliente r WHERE r.com_producto_id=p.id$filtro"
                . $this->marcaActiva('cliente') . ')';
            array_push($valores, ...$p);
            if ($this->conTabla('com_precio_producto_vigencia')) {
                $individuales[] = "EXISTS (SELECT 1 FROM com_precio_producto_vigencia r WHERE r.com_producto_id=p.id
                    AND r.com_cliente_id IS NOT NULL AND r.status='activo'$filtro)";
                array_push($valores, ...$p);
            }
            $fuentes[] = '(' . implode(' OR ', $individuales) . ')';
        }
        if ($tipo !== null || $cliente === null) {
            $filtro = $tipo === null ? '' : ' AND r.com_tipo_cliente_id=?';
            $fuentes[] = "EXISTS (SELECT 1 FROM com_conf_precio r WHERE r.com_producto_id=p.id$filtro"
                . $this->marcaActiva('tipo_cliente') . ')';
            if ($tipo !== null) {
                $valores[] = $tipo;
            }
        }
        $operador = $afirmativo && $cliente !== null && $tipo !== null ? ' AND ' : ' OR ';
        return ['(' . implode($operador, $fuentes) . ')', $valores];
    }

    private function vigencia(array $datos, ?int $cliente, ?int $tipo): array
    {
        if (!$this->conTabla('com_precio_producto_vigencia')) {
            return ['(1=0)', []];
        }
        [$filtro, $valores] = $this->alcanceCliente('r', $cliente, $tipo, true);
        $fecha = _precio_producto_vigente::fecha_actual();
        $desde = isset($datos['vigencia_desde']) ? self::fecha($datos['vigencia_desde']) : null;
        $hasta = isset($datos['vigencia_hasta']) ? self::fecha($datos['vigencia_hasta']) : null;
        if ($desde === null && $hasta === null) {
            $desde = $hasta = $fecha;
        }
        if ($desde !== null) {
            $filtro .= ' AND (r.vigente_hasta IS NULL OR r.vigente_hasta>=?)';
            $valores[] = $desde;
        }
        if ($hasta !== null) {
            $filtro .= ' AND r.vigente_desde<=?';
            $valores[] = $hasta;
        }
        return ["(EXISTS (SELECT 1 FROM com_precio_producto_vigencia r
            WHERE r.com_producto_id=p.id AND r.status='activo'$filtro))", $valores];
    }

    private function alcanceCliente(string $alias, ?int $cliente, ?int $tipo, bool $general = false): array
    {
        if ($cliente !== null) {
            $condicion = "$alias.com_cliente_id=?";
            return [$general ? " AND ($alias.com_cliente_id IS NULL OR $condicion)" : " AND $condicion", [$cliente]];
        }
        if (!(new _permiso_accion_api($this->link))->permite($this->grupo, 'com_cliente', 'lista')) {
            return [$general ? " AND $alias.com_cliente_id IS NULL" : ' AND 1=0', []];
        }

        $q = $this->link->prepare('SELECT root,solo_mi_info FROM adm_grupo WHERE id=?');
        $q->execute([$this->grupo]);
        $grupo = $q->fetch(PDO::FETCH_ASSOC);
        $esRestringido = !$grupo || ($grupo['root'] !== 'activo' && $grupo['solo_mi_info'] === 'activo');
        $partes = [];
        $params = [];
        if ($esRestringido) {
            $partes[] = "EXISTS (SELECT 1 FROM com_contacto c JOIN com_contacto_user u ON u.com_contacto_id=c.id
                WHERE c.com_cliente_id=$alias.com_cliente_id AND u.adm_usuario_id=?)";
            $params[] = $this->usuario;
        }
        if ($tipo !== null) {
            $partes[] = "EXISTS (SELECT 1 FROM com_cliente c WHERE c.id=$alias.com_cliente_id AND c.com_tipo_cliente_id=?)";
            $params[] = $tipo;
        }
        if ($partes === []) {
            return ['', []];
        }
        $condicion = implode(' AND ', $partes);
        return [$general ? " AND ($alias.com_cliente_id IS NULL OR ($condicion))" : " AND $condicion", $params];
    }

    private function marcaActiva(string $tipo): string
    {
        if (!$this->conTabla('com_producto_precio_estado')) {
            return '';
        }
        return " AND NOT EXISTS (SELECT 1 FROM com_producto_precio_estado m WHERE m.tipo='$tipo'
            AND m.precio_id=r.id AND m.com_producto_id=p.id AND m.status='inactivo')";
    }

    private function conTabla(string $nombre): bool
    {
        if ($this->tablasPrecios === null) {
            $q = $this->link->query("SELECT TABLE_NAME FROM information_schema.TABLES
                WHERE TABLE_SCHEMA=DATABASE()
                AND TABLE_NAME IN ('com_precio_producto_vigencia','com_producto_precio_estado','com_producto_operacion_api')");
            $this->tablasPrecios = $q->fetchAll(PDO::FETCH_COLUMN);
        }
        return in_array($nombre, $this->tablasPrecios, true);
    }

    private function validaRangos(array $datos): void
    {
        foreach ([...array_values(self::FECHAS), ['vigencia_desde','vigencia_hasta']] as [$desde, $hasta]) {
            foreach ([$desde, $hasta] as $campo) {
                if (array_key_exists($campo, $datos)) {
                    self::fecha($datos[$campo]);
                }
            }
            if (isset($datos[$desde], $datos[$hasta]) && $datos[$desde] > $datos[$hasta]) {
                throw new _cliente_error_api('El inicio del periodo es posterior al término.', 400, 'FILTRO_INVALIDO');
            }
        }
        if (isset($datos['precio_min'], $datos['precio_max'])
            && strcmp(str_pad(self::precio($datos['precio_min']), 15, '0', STR_PAD_LEFT),
                str_pad(self::precio($datos['precio_max']), 15, '0', STR_PAD_LEFT)) > 0) {
            throw new _cliente_error_api('El precio mínimo supera al máximo.', 400, 'FILTRO_INVALIDO');
        }
    }

    private static function patron(mixed $valor): string
    {
        return _cliente_lectura_api::contiene(_cliente_lectura_api::texto($valor));
    }

    private static function precio(mixed $valor): string
    {
        try {
            return _precio_producto_vigente::normalizar_precio($valor);
        } catch (InvalidArgumentException $e) {
            throw new _cliente_error_api($e->getMessage(), 400, 'FILTRO_INVALIDO');
        }
    }

    private static function fecha(mixed $valor): string
    {
        if (!is_string($valor) || !_precio_producto_vigente::fecha_valida($valor)) {
            throw new _cliente_error_api('Indique una fecha válida en formato AAAA-MM-DD.', 400, 'FILTRO_INVALIDO');
        }
        return $valor;
    }

    private static function status(mixed $valor): string
    {
        if (!in_array($valor, ['activo', 'inactivo'], true)) {
            throw new _cliente_error_api('Estado de producto inválido.', 400, 'FILTRO_INVALIDO');
        }
        return $valor;
    }

    private static function booleano(mixed $valor): bool
    {
        return match ($valor) {
            true, 1, '1', 'true' => true,
            false, 0, '0', 'false' => false,
            default => throw new _cliente_error_api('Indique un filtro booleano válido.', 400, 'FILTRO_INVALIDO'),
        };
    }
}
