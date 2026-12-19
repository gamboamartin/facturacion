<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOException;
use Throwable;

/** Audita cambios de producto y conserva la respuesta de los reintentos confirmados. */
final class _producto_operacion_api
{
    public const OPERACIONES = [
        'alta', 'modificacion', 'baja', 'reactivacion', 'eliminacion',
        'alta_precio', 'modificacion_precio', 'estado_precio', 'impuestos',
    ];

    public function __construct(
        private readonly PDO $link,
        private readonly int $usuario,
        private readonly int $grupo,
        private readonly string $interfaz,
    ) {
    }

    /** La escritura devuelve estado HTTP, respuesta, estado anterior y estado nuevo. */
    public function ejecuta(string $operacion, ?int $producto, ?string $recurso, array $datos, ?string $clave,
        Closure $autoriza, Closure $escribe): array
    {
        if ($clave !== null && preg_match('/\A[A-Za-z0-9_.:-]{1,120}\z/D', $clave) !== 1) {
            throw new _cliente_error_api('Idempotency-Key no es válido.', 400, 'IDEMPOTENCIA_INVALIDA');
        }
        $digest = $clave === null ? null : hash('sha256', $clave);
        $huella = hash('sha256', self::json([$operacion, $producto, $recurso, self::ordenado($datos)]));
        // Protege los rangos de relaciones históricas sin FK y las búsquedas de duplicados.
        $this->link->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
        $this->link->beginTransaction();
        try {
            $autoriza();
            $fila = $this->reserva($operacion, $producto, $recurso, $digest, $huella);
            $autoriza();
            $resultado = $fila['http_estado'] === null
                ? $this->confirma((int)$fila['id'], $producto, $escribe(), $digest !== null)
                : $this->repite($fila, $huella);
            $this->link->commit();
            return $resultado;
        } catch (Throwable $e) {
            if ($this->link->inTransaction()) {
                $this->link->rollBack();
            }
            if ($e instanceof PDOException && in_array((int)($e->errorInfo[1] ?? 0), [1205, 1213], true)) {
                throw new _cliente_error_api('Hay un cambio concurrente. Reintenta la solicitud.', 409, 'PRODUCTO_EN_PROCESO');
            }
            if ($e instanceof PDOException && (int)($e->errorInfo[1] ?? 0) === 1451) {
                throw new _cliente_error_api('La operación está restringida por registros relacionados.',409,'PRODUCTO_CON_DEPENDENCIAS');
            }
            if ($e instanceof PDOException && (int)($e->errorInfo[1] ?? 0) === 1062) {
                throw new _cliente_error_api('Ya existe un registro para ese código o alcance.',409,'REGISTRO_DUPLICADO');
            }
            if ($e instanceof PDOException && (int)($e->errorInfo[1] ?? 0) === 1146) {
                throw new _cliente_error_api('La administración de productos requiere completar su instalación.', 503,
                    'ESCRITURA_NO_DISPONIBLE');
            }
            throw $e;
        }
    }

    private function reserva(string $operacion, ?int $producto, ?string $recurso, ?string $clave, string $huella): array
    {
        $q = $this->link->prepare('INSERT INTO com_producto_operacion_api
            (interfaz,usuario_id,grupo_id,operacion,producto_id,recurso,clave,huella,fecha_alta)
            VALUES (?,?,?,?,?,?,?,?,UTC_TIMESTAMP(6))
            ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)');
        $q->execute([$this->interfaz, $this->usuario, $this->grupo, $operacion, $producto, $recurso, $clave, $huella]);
        $q = $this->link->prepare('SELECT id,cliente_id,huella,http_estado,respuesta FROM com_producto_operacion_api WHERE id=? FOR UPDATE');
        $q->execute([(int)$this->link->lastInsertId()]);
        $fila = $q->fetch(PDO::FETCH_ASSOC);
        if (!$fila) {
            throw new \RuntimeException('No se pudo confirmar la auditoría.');
        }
        return $fila;
    }

    private function confirma(int $id, ?int $producto, array $datos, bool $reintento): array
    {
        [$estado, $respuesta, $anterior, $nuevo] = $datos;
        $producto ??= (int)($respuesta['id'] ?? $respuesta['registro']['id'] ?? 0);
        if (!in_array($estado, [200, 201], true) || $producto < 1 || ($respuesta['exito'] ?? false) !== true) {
            throw new \RuntimeException('El modelo no confirmó la operación.');
        }
        $cliente = $nuevo['com_cliente_id'] ?? $anterior['com_cliente_id'] ?? null;
        $q = $this->link->prepare('UPDATE com_producto_operacion_api SET producto_id=?,cliente_id=?,http_estado=?,
            anterior=?,nuevo=?,respuesta=? WHERE id=? AND http_estado IS NULL');
        $q->execute([$producto, $cliente, $estado, self::json($anterior), self::json($nuevo),
            $reintento ? self::json($respuesta) : null, $id]);
        if ($q->rowCount() !== 1) {
            throw new \RuntimeException('No se pudo confirmar la auditoría.');
        }
        return [$estado, $respuesta];
    }

    private function repite(array $fila, string $huella): array
    {
        if (!hash_equals($fila['huella'], $huella)) {
            throw new _cliente_error_api('La clave ya corresponde a otra solicitud.', 409, 'IDEMPOTENCIA_CONFLICTO');
        }
        if ($fila['cliente_id'] !== null) {
            if (!$this->permiso('com_cliente','lista')) {
                throw new _cliente_error_api('Sin permiso para consultar el cliente del precio.',403,'SIN_PERMISO');
            }
            (new _cliente_lectura_api($this->link,$this->grupo,$this->usuario))->registroVisible((int)$fila['cliente_id']);
        }
        return [(int)$fila['http_estado'], json_decode($fila['respuesta'], true, 32, JSON_THROW_ON_ERROR)];
    }

    public function historial(int $producto, array $datos): array
    {
        $campos = ['fecha_desde', 'fecha_hasta', 'fecha_inicial', 'fecha_final', 'usuario_id', 'usuario',
            'tipo', 'operacion', 'limite', 'offset'];
        if (array_diff(array_keys($datos), $campos) || array_filter($datos, static fn(mixed $v): bool => !is_scalar($v))) {
            throw new _cliente_error_api('Filtro de historial inválido.', 400, 'FILTRO_INVALIDO');
        }
        [$limite, $offset] = _catalogo_facturacion_api::pagina($datos);
        $valores = [$producto, $this->interfaz];
        $where = ['producto_id=?', 'interfaz=?', 'http_estado IS NOT NULL'];
        $this->restringeHistorial($where,$valores);
        $desde = $datos['fecha_desde'] ?? $datos['fecha_inicial'] ?? null;
        $hasta = $datos['fecha_hasta'] ?? $datos['fecha_final'] ?? null;
        if ($desde !== null && $hasta !== null && self::fecha($desde) > self::fecha($hasta)) {
            throw new _cliente_error_api('El rango de fechas está invertido.', 400, 'FILTRO_INVALIDO');
        }
        if ($desde !== null) {
            $where[] = 'fecha_alta>=?';
            $valores[] = self::enUtc(self::fecha($desde));
        }
        if ($hasta !== null) {
            $where[] = 'fecha_alta<?';
            $valores[] = self::enUtc(self::fecha($hasta)->modify('+1 day'));
        }
        $usuario = $datos['usuario_id'] ?? $datos['usuario'] ?? null;
        if ($usuario !== null) {
            if (!filter_var($usuario, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]])) {
                throw new _cliente_error_api('El identificador de usuario no es válido.', 400, 'FILTRO_INVALIDO');
            }
            $where[] = 'usuario_id=?';
            $valores[] = (int)$usuario;
        }
        $operacion = $datos['tipo'] ?? $datos['operacion'] ?? null;
        if ($operacion !== null) {
            if (!in_array($operacion, self::OPERACIONES, true)) {
                throw new _cliente_error_api('Tipo de operación inválido.', 400, 'FILTRO_INVALIDO');
            }
            $where[] = 'operacion=?';
            $valores[] = $operacion;
        }
        $q = $this->link->prepare('SELECT id,producto_id,usuario_id,grupo_id,operacion,recurso,anterior,nuevo,
            http_estado AS resultado,fecha_alta,clave IS NOT NULL AS idempotente
            FROM com_producto_operacion_api WHERE ' . implode(' AND ', $where)
            . ' ORDER BY fecha_alta DESC,id DESC LIMIT ' . ($limite + 1) . ' OFFSET ' . $offset);
        $q->execute($valores);
        $filas = $q->fetchAll(PDO::FETCH_ASSOC);
        $registros = array_map(static function (array $fila): array {
            foreach (['anterior', 'nuevo'] as $clave) {
                $fila[$clave] = json_decode($fila[$clave], true, 32, JSON_THROW_ON_ERROR);
            }
            $fila['origen'] = 'api';
            $fila['idempotente'] = (bool)$fila['idempotente'];
            $fila['fecha_alta'] = (new DateTimeImmutable($fila['fecha_alta'], new DateTimeZone('UTC')))
                ->setTimezone(self::zona())->format(DATE_ATOM);
            return $fila;
        }, array_slice($filas, 0, $limite));
        return ['exito'=>true,'registros'=>$registros,'limite'=>$limite,'offset'=>$offset,
            'siguiente'=>count($filas) > $limite ? $offset + $limite : null];
    }

    private function restringeHistorial(array &$where, array &$valores): void
    {
        if (!$this->permiso('com_producto','aplicar_precio')) {
            $where[] = "operacion NOT IN ('alta_precio','modificacion_precio','estado_precio')";
        }
        if (!$this->permiso('com_cliente','lista')) {
            $where[] = 'cliente_id IS NULL';
            return;
        }
        $q = $this->link->prepare("SELECT 1 FROM adm_grupo
            WHERE id=? AND status='activo' AND root<>'activo' AND solo_mi_info='activo'");
        $q->execute([$this->grupo]);
        if ($q->fetchColumn()) {
            $where[] = '(cliente_id IS NULL OR EXISTS (SELECT 1 FROM com_contacto c
                JOIN com_contacto_user u ON u.com_contacto_id=c.id
                WHERE c.com_cliente_id=com_producto_operacion_api.cliente_id AND u.adm_usuario_id=?))';
            $valores[] = $this->usuario;
        }
    }

    private function permiso(string $seccion, string $accion): bool
    {
        return (new _permiso_accion_api($this->link))->permite($this->grupo,$seccion,$accion);
    }

    private static function fecha(mixed $valor): DateTimeImmutable
    {
        if (!is_string($valor) || !preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/D', $valor, $m)
            || !checkdate((int)$m[2], (int)$m[3], (int)$m[1]) || $valor < '1000-01-01') {
            throw new _cliente_error_api('Fecha inválida. Usa AAAA-MM-DD.', 400, 'FILTRO_INVALIDO');
        }
        return new DateTimeImmutable($valor, self::zona());
    }

    private static function zona(): DateTimeZone
    {
        return new DateTimeZone('America/Mexico_City');
    }

    private static function enUtc(DateTimeImmutable $fecha): string
    {
        return $fecha->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    private static function ordenado(array $datos): array
    {
        if (!array_is_list($datos)) {
            ksort($datos);
        }
        foreach ($datos as &$valor) {
            if (is_array($valor)) {
                $valor = self::ordenado($valor);
            }
        }
        return $datos;
    }

    private static function json(mixed $datos): string
    {
        return json_encode($datos, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_UNICODE);
    }
}
