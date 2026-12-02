<?php
declare(strict_types=1);
namespace gamboamartin\errores {
    class errores {
        public static bool $error = false;
        public function error(string $mensaje, mixed $data): array { self::$error = true; return ['error' => true, 'mensaje_limpio' => $mensaje, 'data' => $data]; }
    }
}
namespace Pruebas\PreciosVigencia {
    final class Estado {
        public static array $productos = [1 => ['precio' => '100.00', 'cat_sat_conf_imps_id' => 3], 2 => ['precio' => '50.00', 'cat_sat_conf_imps_id' => 4]];
        public static array $clientes = [1 => 1, 2 => 2];
        public static array $tipos = [], $especiales = [], $lecturas = [];
    }
    final class Conexion extends \PDO {
        public array $filas = [], $consultas = [], $eventos = [];
        public bool $tabla = true, $fallo = false, $transaccion = false;
        public array $productos = [1 => true, 2 => true], $clientes = [1 => true, 2 => true], $usuarios = [1 => true];
        private array $antes = [], $savepoints = [];
        private int $ultimo = 100;
        public function __construct() {}
        public function prepare(string $query, array $options = []): \PDOStatement|false { return new Sentencia($this, $query); }
        public function inTransaction(): bool { return $this->transaccion; }
        public function beginTransaction(): bool { $this->eventos[] = 'begin'; $this->antes = $this->filas; return $this->transaccion = true; }
        public function commit(): bool { $this->eventos[] = 'commit'; $this->transaccion = false; return true; }
        public function rollBack(): bool { $this->eventos[] = 'rollback'; $this->filas = $this->antes; $this->transaccion = false; return true; }
        public function lastInsertId(?string $name = null): string|false { return (string)$this->ultimo; }
        public function exec(string $statement): int|false {
            $this->eventos[] = $statement;
            if (str_starts_with($statement, 'SAVEPOINT ')) $this->savepoints[substr($statement, 10)] = $this->filas;
            elseif (str_starts_with($statement, 'ROLLBACK TO SAVEPOINT ')) $this->filas = $this->savepoints[substr($statement, 22)];
            elseif (str_starts_with($statement, 'RELEASE SAVEPOINT ')) unset($this->savepoints[substr($statement, 18)]);
            return 0;
        }
        public function ejecutar(string $sql, array $p): array {
            $this->consultas[] = [$sql, $p];
            if ($this->fallo) { $e = new \PDOException('Fallo ficticio'); $e->errorInfo = ['HY000', 1, 'FICTICIO']; throw $e; }
            if (str_contains($sql, 'FROM com_precio_producto_vigencia') || str_starts_with($sql, 'INSERT INTO com_precio_producto_vigencia')) {
                if (!$this->tabla) { $e = new \PDOException('Tabla ficticia ausente'); $e->errorInfo = ['42S02', 1146, 'FICTICIO']; throw $e; }
            }
            foreach (['com_producto' => 'productos', 'com_cliente' => 'clientes', 'adm_usuario' => 'usuarios'] as $table => $property) {
                if (str_starts_with($sql, 'SELECT id FROM ' . $table . ' WHERE')) return ($this->$property[$p[0]] ?? false) ? [['id' => $p[0]]] : [];
            }
            if (str_starts_with($sql, 'INSERT INTO')) {
                $id = ++$this->ultimo;
                $this->filas[] = ['id' => $id, 'com_producto_id' => $p[0], 'com_cliente_id' => $p[1], 'precio' => $p[2], 'vigente_desde' => $p[3], 'vigente_hasta' => $p[4], 'status' => 'activo', 'usuario_alta_id' => $p[5], 'usuario_update_id' => $p[6], 'fecha_alta' => 'FICTICIA', 'fecha_update' => 'FICTICIA'];
                return [];
            }
            if (str_starts_with($sql, 'UPDATE com_precio_producto_vigencia')) {
                foreach ($this->filas as &$row) if ((int)$row['id'] === $p[1] && (int)$row['com_producto_id'] === $p[2] && $row['status'] === 'activo') {
                    $row['status'] = 'inactivo'; $row['usuario_update_id'] = $p[0]; $row['fecha_update'] = 'ACTUALIZADA';
                }
                unset($row); return [];
            }
            if (str_starts_with($sql, 'SELECT * FROM com_precio_producto_vigencia WHERE id=')) return array_values(array_filter($this->filas, fn ($r) => (int)$r['id'] === $p[0] && (int)$r['com_producto_id'] === $p[1]));
            if (str_starts_with($sql, 'SELECT * FROM com_precio_producto_vigencia WHERE com_producto_id=')) return array_values(array_filter($this->filas, fn ($r) => (int)$r['com_producto_id'] === $p[0]));
            if (str_starts_with($sql, 'SELECT * FROM com_precio_producto_vigencia WHERE status=')) {
                $ids = array_slice($p, 0, -3); $cliente = $p[count($p) - 3]; $fecha = $p[count($p) - 2];
                return array_values(array_filter($this->filas, fn ($r) => in_array((int)$r['com_producto_id'], $ids, true) && ($r['com_cliente_id'] === null || (int)$r['com_cliente_id'] === $cliente) && $r['status'] === 'activo' && $r['vigente_desde'] <= $fecha && ($r['vigente_hasta'] === null || $r['vigente_hasta'] >= $fecha)));
            }
            if (str_starts_with($sql, 'SELECT id FROM com_precio_producto_vigencia')) {
                $producto = array_shift($p); $cliente = str_contains($sql, 'com_cliente_id IS NULL') ? null : array_shift($p); $desde = array_shift($p); $hasta = array_shift($p);
                return array_values(array_map(fn ($r) => ['id' => $r['id']], array_filter($this->filas, fn ($r) => (int)$r['com_producto_id'] === $producto && $r['com_cliente_id'] === $cliente && $r['status'] === 'activo' && ($r['vigente_hasta'] === null || $r['vigente_hasta'] >= $desde) && ($hasta === null || $r['vigente_desde'] <= $hasta))));
            }
            throw new \LogicException('Consulta fuera del doble: ' . $sql);
        }
    }
    final class Sentencia extends \PDOStatement {
        private array $rows = [];
        public function __construct(private Conexion $conexion, private string $sql) {}
        public function execute(?array $params = null): bool { $this->rows = $this->conexion->ejecutar($this->sql, $params ?? []); return true; }
        public function fetch(int $mode = \PDO::FETCH_DEFAULT, int $cursorOrientation = \PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed { return array_shift($this->rows) ?? false; }
        public function fetchColumn(int $column = 0): mixed { return $this->rows ? (array_values($this->rows[0])[$column] ?? false) : false; }
        public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->rows; }
    }
}
namespace gamboamartin\comercial\models {
    class com_producto {
        public \gamboamartin\errores\errores $error;
        public function __construct(public \PDO $link) { $this->error = new \gamboamartin\errores\errores(); }
        public function registro(int $registro_id, bool $columnas_en_bruto = false, bool $retorno_obj = false): \stdClass { return (object)\Pruebas\PreciosVigencia\Estado::$productos[$registro_id]; }
        final public function precio(int $com_cliente_id, int $com_producto_id): float|array { throw new \LogicException('No usar el método final heredado en el contrato nuevo.'); }
        final public function precio_cliente_row(int $com_cliente_id, int $com_producto_id): array { throw new \LogicException('No releer impuestos por separado.'); }
    }
    class com_cliente {
        public function __construct(public \PDO $link) {}
        public function registro(int $registro_id, bool $columnas_en_bruto, bool $retorno_obj): \stdClass { \Pruebas\PreciosVigencia\Estado::$lecturas[] = 'cliente'; return (object)['com_tipo_cliente_id' => \Pruebas\PreciosVigencia\Estado::$clientes[$registro_id]]; }
    }
    class com_conf_precio {
        public function __construct(public \PDO $link) {}
        public function filtro_and(array $filtro, array $in): \stdClass { \Pruebas\PreciosVigencia\Estado::$lecturas[] = 'tipo'; return (object)['registros' => array_values(array_filter(\Pruebas\PreciosVigencia\Estado::$tipos[$filtro['com_tipo_cliente.id']] ?? [], fn ($r) => in_array($r['com_producto_id'], $in['values'], true)))]; }
    }
    class com_precio_cliente {
        public function __construct(public \PDO $link) {}
        public function filtro_and(array $filtro, array $in): \stdClass { \Pruebas\PreciosVigencia\Estado::$lecturas[] = 'cliente_precio'; return (object)['registros' => array_values(array_filter(\Pruebas\PreciosVigencia\Estado::$especiales[$filtro['com_cliente.id']] ?? [], fn ($r) => in_array($r['com_producto_id'], $in['values'], true)))]; }
    }
}
