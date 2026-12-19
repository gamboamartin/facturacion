<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use PDO;
use PDOStatement;

/** Las proyecciones estables sirven para consulta, ETag y captura de auditoría. */
final class _producto_precio_datos
{
    public const TIPOS = ['base', 'tipo_cliente', 'cliente', 'general_vigencia', 'cliente_vigencia'];
    private array $instaladas = [];

    public function __construct(private readonly PDO $link, private readonly int $grupo, private readonly int $usuario)
    {
    }

    public function disponible(string $tabla): bool
    {
        return $this->instaladas[$tabla] ??= (bool)$this->consulta(
            'SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND TABLE_TYPE=\'BASE TABLE\'',
            [$tabla]
        )->fetchColumn();
    }

    public function producto(int $id, bool $bloquea = false): array
    {
        $row = $this->consulta('SELECT id,precio,status,cat_sat_conf_imps_id,cat_sat_obj_imp_id,fecha_alta,fecha_update'
            . ' FROM com_producto WHERE id=?' . ($bloquea ? ' FOR UPDATE' : ''), [$id])->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            throw new _cliente_error_api('El producto no existe.', 404, 'PRODUCTO_NO_ENCONTRADO');
        }
        return $row;
    }

    public function cliente(int $id): array
    {
        $this->exigeCliente();
        return (new _cliente_lectura_api($this->link, $this->grupo, $this->usuario))->registroVisible($id);
    }

    private function puedeClientes(): bool
    {
        return (new _permiso_accion_api($this->link))->permite($this->grupo, 'com_cliente', 'lista');
    }

    private function exigeCliente(): void
    {
        if (!$this->puedeClientes()) {
            throw new _cliente_error_api('No tiene permiso para consultar precios de clientes.', 403, 'SIN_PERMISO');
        }
    }

    public function consulta(string $sql, array $parametros = []): PDOStatement
    {
        $q = $this->link->prepare($sql);
        $q->execute($parametros);
        return $q;
    }

    public static function token(string $token): array
    {
        if ($token === 'base') {
            return ['base', null];
        }
        if (!preg_match('/\A(tipo_cliente|cliente|general_vigencia|cliente_vigencia):([1-9][0-9]*)\z/D', $token, $m)
            || filter_var($m[2], FILTER_VALIDATE_INT) === false) {
            throw new _cliente_error_api('El identificador de precio no es válido.', 400, 'PRECIO_ID_INVALIDO');
        }
        return [$m[1], (int)$m[2]];
    }

    public static function id(mixed $valor, string $campo): int
    {
        if ((!is_int($valor) && !is_string($valor)) || !preg_match('/\A[1-9][0-9]*\z/D', (string)$valor)
            || filter_var($valor, FILTER_VALIDATE_INT) === false) {
            throw new _cliente_error_api("El campo $campo requiere un identificador positivo.", 400, 'FILTRO_INVALIDO');
        }
        return (int)$valor;
    }

    public static function fecha(mixed $valor, string $campo): string
    {
        if (!is_string($valor) || !_precio_producto_vigente::fecha_valida($valor)) {
            throw new _cliente_error_api("El campo $campo requiere una fecha válida AAAA-MM-DD.", 400, 'FECHA_INVALIDA');
        }
        return $valor;
    }

    public function fila(int $id, string $token, bool $bloquea = false): array
    {
        [$tipo, $precio] = self::token($token);
        if (in_array($tipo, ['cliente','cliente_vigencia'], true)) {
            $this->exigeCliente();
        }
        $tabla = $this->tabla($tipo);
        if ($this->esVigencia($tipo) && !$this->disponible($tabla)) {
            throw new _cliente_error_api('Las vigencias aún no se encuentran instaladas.', 503, 'PRECIOS_NO_INSTALADOS');
        }
        [$sql,$filtro] = $this->proyeccion($tipo, true);
        $where = $tipo === 'base' ? 't.id=?' : 't.com_producto_id=? AND t.id=?';
        $params = $tipo === 'base' ? [$id] : [$id,$precio];
        $row = $this->consulta("$sql WHERE $where$filtro" . ($bloquea ? ' FOR UPDATE' : ''), $params)->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            throw new _cliente_error_api('El precio no existe para este producto.', 404, 'PRECIO_NO_ENCONTRADO');
        }
        if ($row['com_cliente_id'] !== null) {
            $this->cliente((int)$row['com_cliente_id']);
        }
        return $row;
    }

    public static function tabla(string $tipo): string
    {
        return match ($tipo) {
            'base' => 'com_producto',
            'tipo_cliente' => 'com_conf_precio',
            'cliente' => 'com_precio_cliente',
            'general_vigencia', 'cliente_vigencia' => 'com_precio_producto_vigencia',
        };
    }

    public static function esVigencia(string $tipo): bool
    {
        return $tipo === 'general_vigencia' || $tipo === 'cliente_vigencia';
    }

    /** La lista paginada combina solo columnas de proyecciones permitidas. */
    public function lista(int $id, array $datos): array
    {
        $permitidos = ['tipo','com_cliente_id','com_tipo_cliente_id','status','estado_vigencia','fecha_desde','fecha_hasta','limite','offset'];
        if (array_diff(array_keys($datos), $permitidos)) {
            throw new _cliente_error_api('La consulta de precios contiene filtros desconocidos.', 400, 'FILTRO_DESCONOCIDO');
        }
        [$limite,$offset] = _catalogo_facturacion_api::pagina($datos + ['limite' => 5]);
        $tipos = self::TIPOS;
        if (array_key_exists('tipo', $datos)) {
            if (!in_array($datos['tipo'], self::TIPOS, true)) {
                throw new _cliente_error_api('El tipo de precio no es válido.', 400, 'TIPO_PRECIO_INVALIDO');
            }
            $tipos = [$datos['tipo']];
        }
        [$where,$paramsFiltros] = $this->filtros($datos);
        $proyecciones = $params = [];
        $puedeClientes = $this->puedeClientes();
        foreach ($tipos as $tipo) {
            if (!$puedeClientes && in_array($tipo, ['cliente','cliente_vigencia'], true)) {
                continue;
            }
            if (self::esVigencia($tipo) && !$this->disponible(self::tabla($tipo))) {
                continue;
            }
            [$sql,$filtro] = $this->proyeccion($tipo, false);
            $porProducto = $tipo === 'base' ? 't.id=?' : 't.com_producto_id=?';
            $proyecciones[] = "$sql WHERE $porProducto$filtro";
            $params[] = $id;
            if (str_contains($filtro, 'cu.adm_usuario_id=?')) {
                $params[] = $this->usuario;
            }
        }
        if (!$proyecciones) {
            return [[], $limite, $offset, null];
        }
        $union = implode(' UNION ALL ', $proyecciones);
        $sql = "SELECT * FROM ($union) p$where ORDER BY tipo, fecha_inicio DESC, precio_id DESC"
            . ' LIMIT ' . ($limite + 1) . ' OFFSET ' . $offset;
        $filas = $this->consulta($sql, [...$params, ...$paramsFiltros])->fetchAll(PDO::FETCH_ASSOC);
        $siguiente = count($filas) > $limite ? $offset + $limite : null;
        return [array_slice($filas, 0, $limite), $limite, $offset, $siguiente];
    }

    private function filtros(array $datos): array
    {
        $where = $parametros = [];
        foreach (['com_cliente_id','com_tipo_cliente_id'] as $campo) {
            if (!array_key_exists($campo, $datos)) {
                continue;
            }
            $filtro = self::id($datos[$campo], $campo);
            if ($campo === 'com_cliente_id') {
                $this->cliente($filtro);
            }
            $where[] = "$campo=?";
            $parametros[] = $filtro;
        }
        foreach (['status' => ['activo','inactivo'], 'estado_vigencia' => ['vigente','programado','vencido','inactivo','sin_vigencia']] as $campo => $validos) {
            if (array_key_exists($campo, $datos)) {
                if (!in_array($datos[$campo], $validos, true)) {
                    throw new _cliente_error_api("El filtro $campo no es válido.", 400, 'FILTRO_INVALIDO');
                }
                $where[] = "$campo=?";
                $parametros[] = $datos[$campo];
            }
        }
        $desde = array_key_exists('fecha_desde', $datos) ? self::fecha($datos['fecha_desde'], 'fecha_desde') : null;
        $hasta = array_key_exists('fecha_hasta', $datos) ? self::fecha($datos['fecha_hasta'], 'fecha_hasta') : null;
        if ($desde !== null && $hasta !== null && $desde > $hasta) {
            throw new _cliente_error_api('La fecha inicial no puede ser posterior a la final.', 400, 'FECHAS_INVERTIDAS');
        }
        if ($desde !== null) {
            $where[] = 'fecha_inicio IS NOT NULL AND (fecha_fin IS NULL OR fecha_fin>=?)';
            $parametros[] = $desde;
        }
        if ($hasta !== null) {
            $where[] = 'fecha_inicio<=?';
            $parametros[] = $hasta;
        }
        return [$where ? ' WHERE ' . implode(' AND ', $where) : '', $parametros];
    }

    /** Construida únicamente con constantes, aliases internos y estados del catálogo. */
    private function proyeccion(string $tipo, bool $individual): array
    {
        $tabla = self::tabla($tipo);
        $producto = $tipo === 'base' ? 't.id' : 't.com_producto_id';
        $cliente = in_array($tipo, ['cliente','cliente_vigencia'], true) ? 't.com_cliente_id' : 'NULL';
        $tipoCliente = $tipo === 'tipo_cliente' ? 't.com_tipo_cliente_id' : 'NULL';
        $impuestos = in_array($tipo, ['base','cliente'], true) ? 't.cat_sat_conf_imps_id' : 'NULL';
        $desde = self::esVigencia($tipo) ? 't.vigente_desde' : 'NULL';
        $hasta = self::esVigencia($tipo) ? 't.vigente_hasta' : 'NULL';
        $marca = in_array($tipo, ['cliente','tipo_cliente'], true) && $this->disponible('com_producto_precio_estado');
        $status = $marca ? 'COALESCE(m.status,t.status)' : 't.status';
        $marcaStatus = $marca ? 'm.status' : 'NULL';
        $marcaCambio = $marca ? 'm.fecha_update' : 'NULL';
        $hoy = _precio_producto_vigente::fecha_actual();
        $estado = self::esVigencia($tipo)
            ? "CASE WHEN t.status<>'activo' THEN 'inactivo' WHEN t.vigente_desde>'$hoy' THEN 'programado'
                WHEN t.vigente_hasta<'$hoy' THEN 'vencido' ELSE 'vigente' END"
            : "'sin_vigencia'";
        $join = $marca ? " LEFT JOIN com_producto_precio_estado m ON m.tipo='$tipo' AND m.precio_id=t.id AND m.com_producto_id=t.com_producto_id" : '';
        $filtro = match ($tipo) {
            'cliente_vigencia' => ' AND t.com_cliente_id IS NOT NULL',
            'general_vigencia' => ' AND t.com_cliente_id IS NULL',
            default => '',
        };
        if (!$individual && $cliente !== 'NULL' && $this->soloClientesPropios()) {
            $filtro .= ' AND EXISTS (SELECT 1 FROM com_contacto contacto JOIN com_contacto_user cu'
                . ' ON cu.com_contacto_id=contacto.id WHERE contacto.com_cliente_id=t.com_cliente_id AND cu.adm_usuario_id=?)';
        }
        return ["SELECT '$tipo' AS tipo,t.id AS precio_id,$producto AS com_producto_id,$cliente AS com_cliente_id,
            $tipoCliente AS com_tipo_cliente_id,CAST(t.precio AS DECIMAL(18,2)) AS precio,$impuestos AS cat_sat_conf_imps_id,
            $desde AS fecha_inicio,$hasta AS fecha_fin,$status AS status,$estado AS estado_vigencia,
            $marcaStatus AS marca_status,$marcaCambio AS marca_cambio,t.fecha_alta,t.fecha_update
            FROM $tabla t$join", $filtro];
    }

    private function soloClientesPropios(): bool
    {
        $grupo = $this->consulta("SELECT root,solo_mi_info FROM adm_grupo WHERE id=? AND status='activo'", [$this->grupo])
            ->fetch(PDO::FETCH_ASSOC);
        return !$grupo || (($grupo['root'] ?? '') !== 'activo' && ($grupo['solo_mi_info'] ?? '') === 'activo');
    }

    public static function version(array $fila): string
    {
        unset($fila['estado_vigencia']);
        ksort($fila);
        return hash('sha256', json_encode($fila, JSON_THROW_ON_ERROR));
    }
}
