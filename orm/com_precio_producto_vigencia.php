<?php
namespace gamboamartin\facturacion\models;

use DomainException;
use InvalidArgumentException;
use PDO;
use PDOException;
use PDOStatement;
use Throwable;
use stdClass;
use gamboamartin\errores\errores;

/** Precios de configuración con historial; nunca actualiza partidas ni documentos emitidos. */
final class com_precio_producto_vigencia
{
    private errores $error;
    public function __construct(private readonly PDO $link) { $this->error = new errores(); }

    public function vigentes(array $com_productos_id, int $com_cliente_id, string $fecha): array
    {
        if (!$com_productos_id) return [];
        try {
            if (!_precio_producto_vigente::fecha_valida($fecha)) throw new InvalidArgumentException('La fecha de consulta no es válida.');
            $ids = array_values(array_unique(array_map(fn ($id) => $this->id($id, 'producto'), $com_productos_id)));
            $sql = "SELECT * FROM com_precio_producto_vigencia WHERE status='activo' AND com_producto_id IN ("
                . implode(',', array_fill(0, count($ids), '?')) . ') AND (com_cliente_id IS NULL OR com_cliente_id=?)'
                . ' AND vigente_desde<=? AND (vigente_hasta IS NULL OR vigente_hasta>=?) ORDER BY com_producto_id,com_cliente_id,id';
            return $this->consulta($sql, [...$ids, $com_cliente_id, $fecha, $fecha])->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            // La lectura es exclusivamente de la tabla nueva: las instalaciones pendientes conservan el precio legado.
            if ($this->tabla_ausente($e)) return [];
            return $this->error->error(mensaje: 'No fue posible consultar los precios con vigencia.', data: []);
        } catch (Throwable $e) {
            return $this->error->error(mensaje: $e instanceof InvalidArgumentException ? $e->getMessage() : 'No fue posible consultar los precios con vigencia.', data: []);
        }
    }

    public function historial_producto(int $com_producto_id): array
    {
        try {
            $id = $this->id($com_producto_id, 'producto');
            return $this->consulta('SELECT * FROM com_precio_producto_vigencia WHERE com_producto_id=? ORDER BY vigente_desde DESC,id DESC', [$id])->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            if ($this->tabla_ausente($e)) return [];
            return $this->error->error(mensaje: 'No fue posible consultar el historial de precios.', data: []);
        } catch (Throwable $e) {
            return $this->error->error(mensaje: $e instanceof InvalidArgumentException ? $e->getMessage() : 'No fue posible consultar el historial de precios.', data: []);
        }
    }

    public function aplicar(array $registro): array|stdClass
    {
        try {
            $datos = $this->datos($registro);
        } catch (Throwable $e) {
            return $this->error->error(mensaje: $e instanceof InvalidArgumentException ? $e->getMessage() : 'Los datos del precio no son válidos.', data: []);
        }
        return $this->transaccion(function () use ($datos): array {
            $this->producto_bloqueado($datos['com_producto_id']);
            $this->usuario_valido($datos['usuario_id']);
            if ($datos['com_cliente_id'] !== null) {
                if (!$this->consulta("SELECT id FROM com_cliente WHERE id=? AND status='activo' LOCK IN SHARE MODE", [$datos['com_cliente_id']])->fetchColumn()) {
                    throw new DomainException('El cliente no existe o está inactivo.');
                }
            }
            $where = $datos['com_cliente_id'] === null ? 'com_cliente_id IS NULL' : 'com_cliente_id=?';
            $params = [$datos['com_producto_id']];
            if ($datos['com_cliente_id'] !== null) $params[] = $datos['com_cliente_id'];
            $sql = "SELECT id FROM com_precio_producto_vigencia WHERE com_producto_id=? AND $where AND status='activo'"
                . ' AND (vigente_hasta IS NULL OR vigente_hasta>=?)';
            $params[] = $datos['vigente_desde'];
            if ($datos['vigente_hasta'] !== null) { $sql .= ' AND vigente_desde<=?'; $params[] = $datos['vigente_hasta']; }
            if ($this->consulta($sql . ' LIMIT 1 FOR UPDATE', $params)->fetchColumn()) {
                throw new DomainException('El periodo se solapa con otro precio activo para este producto y alcance. Revisa su vigencia o desactívalo antes de continuar.');
            }
            $this->consulta("INSERT INTO com_precio_producto_vigencia (com_producto_id,com_cliente_id,precio,vigente_desde,vigente_hasta,status,usuario_alta_id,usuario_update_id) VALUES (?,?,?,?,?,'activo',?,?)",
                [$datos['com_producto_id'], $datos['com_cliente_id'], $datos['precio'], $datos['vigente_desde'], $datos['vigente_hasta'], $datos['usuario_id'], $datos['usuario_id']]);
            return $this->fila((int)$this->link->lastInsertId(), $datos['com_producto_id']);
        });
    }

    public function desactivar(int $id, int $com_producto_id, int $usuario_id): array|stdClass
    {
        try {
            $id = $this->id($id, 'precio');
            $com_producto_id = $this->id($com_producto_id, 'producto');
            $usuario_id = $this->id($usuario_id, 'usuario');
        } catch (Throwable $e) {
            return $this->error->error(mensaje: 'El precio, producto o usuario no es válido.', data: []);
        }
        return $this->transaccion(function () use ($id, $com_producto_id, $usuario_id): array {
            $this->producto_bloqueado($com_producto_id);
            $this->usuario_valido($usuario_id);
            $row = $this->fila($id, $com_producto_id);
            if ($row['status'] === 'inactivo') return $row;
            if ($row['status'] !== 'activo') throw new DomainException('El estado del precio no permite desactivarlo.');
            $this->consulta("UPDATE com_precio_producto_vigencia SET status='inactivo',usuario_update_id=?,fecha_update=CURRENT_TIMESTAMP WHERE id=? AND com_producto_id=? AND status='activo'", [$usuario_id, $id, $com_producto_id]);
            return $this->fila($id, $com_producto_id);
        });
    }

    private function datos(array $registro): array
    {
        $campos = ['com_producto_id', 'com_cliente_id', 'precio', 'vigente_desde', 'vigente_hasta', 'usuario_id'];
        if (array_diff(array_keys($registro), $campos)) throw new InvalidArgumentException('El formulario contiene campos no permitidos.');
        $producto = $this->id($registro['com_producto_id'] ?? null, 'producto');
        $usuario = $this->id($registro['usuario_id'] ?? null, 'usuario');
        $cliente = ($registro['com_cliente_id'] ?? null) === null ? null : $this->id($registro['com_cliente_id'], 'cliente');
        $precio = _precio_producto_vigente::normalizar_precio($registro['precio'] ?? null);
        $desde = $registro['vigente_desde'] ?? null;
        $hasta = $registro['vigente_hasta'] ?? null;
        if (!is_string($desde) || !_precio_producto_vigente::fecha_valida($desde)) throw new InvalidArgumentException('La fecha de inicio es obligatoria y debe ser válida.');
        if ($hasta !== null && (!is_string($hasta) || !_precio_producto_vigente::fecha_valida($hasta) || $hasta < $desde)) throw new InvalidArgumentException('La fecha final debe ser válida y no puede ser anterior a la inicial.');
        return ['com_producto_id' => $producto, 'com_cliente_id' => $cliente, 'precio' => $precio, 'vigente_desde' => $desde, 'vigente_hasta' => $hasta, 'usuario_id' => $usuario];
    }

    private function id(mixed $valor, string $campo): int
    {
        if ((!is_int($valor) && !is_string($valor)) || !preg_match('/^[1-9][0-9]*$/D', (string)$valor)
            || filter_var($valor, FILTER_VALIDATE_INT) === false) throw new InvalidArgumentException('El identificador de ' . $campo . ' no es válido.');
        return (int)$valor;
    }

    private function producto_bloqueado(int $id): void
    {
        // Todos los escritores de vigencias bloquean primero el producto, también cuando el alcance es global (NULL).
        if (!$this->consulta("SELECT id FROM com_producto WHERE id=? AND status='activo' FOR UPDATE", [$id])->fetchColumn()) throw new DomainException('El producto no existe o está inactivo.');
    }

    private function usuario_valido(int $id): void
    {
        if (!$this->consulta("SELECT id FROM adm_usuario WHERE id=? AND status='activo' LOCK IN SHARE MODE", [$id])->fetchColumn()) throw new DomainException('El usuario no existe o está inactivo.');
    }

    private function fila(int $id, int $producto): array
    {
        $row = $this->consulta('SELECT * FROM com_precio_producto_vigencia WHERE id=? AND com_producto_id=? FOR UPDATE', [$id, $producto])->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) throw new DomainException('El precio no existe o no pertenece al producto seleccionado.');
        return $row;
    }

    private function transaccion(callable $operacion): array|stdClass
    {
        $propia = false;
        $iniciada = false;
        $savepoint = '';
        try {
            $propia = !$this->link->inTransaction();
            $savepoint = 'precio_vigencia_' . bin2hex(random_bytes(6));
            if ($propia) {
                if (!$this->link->beginTransaction()) throw new DomainException('No fue posible iniciar la operación de precios.');
            } else {
                $this->sentencia_transaccion('SAVEPOINT ' . $savepoint);
            }
            $iniciada = true;
            $row = $operacion();
            if ($propia) {
                if (!$this->link->commit()) throw new DomainException('No fue posible confirmar la operación de precios.');
            } else {
                $this->sentencia_transaccion('RELEASE SAVEPOINT ' . $savepoint);
            }
            return $row;
        } catch (Throwable $e) {
            try {
                if ($iniciada && $this->link->inTransaction()) {
                    if ($propia) { if (!$this->link->rollBack()) throw new DomainException('No fue posible revertir la operación.'); }
                    else { $this->sentencia_transaccion('ROLLBACK TO SAVEPOINT ' . $savepoint); $this->sentencia_transaccion('RELEASE SAVEPOINT ' . $savepoint); }
                }
            } catch (Throwable) {
                return $this->error->error(mensaje: 'No fue posible revertir la operación de precios. Revisa el estado antes de repetirla.', data: []);
            }
            return $this->error->error(mensaje: $e instanceof DomainException || $e instanceof InvalidArgumentException ? $e->getMessage() : 'No fue posible guardar el precio con vigencia.', data: []);
        }
    }

    private function sentencia_transaccion(string $sql): void
    {
        if ($this->link->exec($sql) === false) throw new DomainException('No fue posible administrar la transacción de precios.');
    }

    private function tabla_ausente(PDOException $e): bool { return $e->getCode() === '42S02' || ($e->errorInfo[0] ?? null) === '42S02'; }
    private function consulta(string $sql, array $params = []): PDOStatement
    {
        $statement = $this->link->prepare($sql);
        if (!$statement || !$statement->execute($params)) throw new DomainException('No fue posible consultar la configuración de precios.');
        return $statement;
    }
}
