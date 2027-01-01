<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use Closure;
use PDO;
use PDOException;
use RuntimeException;
use Throwable;

/** Enlaza el resultado verificable con la escritura en una sola transacción. */
final class _cliente_operacion_api
{
    public function __construct(
        private readonly PDO $link,
        private readonly int $usuario,
        private readonly int $grupo,
        private readonly string $interfaz
    ) {
    }

    public function ejecuta(
        string $operacion,
        ?int $cliente,
        array $datos,
        ?string $clave,
        ?string $correlacion,
        Closure $autoriza,
        Closure $modifica,
        Closure $autorizaRepeticion
    ): array {
        $autoriza();
        $serializaRfc = in_array($operacion, ['POST:::', 'IMPORTAR_EXCEL'], true) || array_key_exists('rfc', $datos['datos'] ?? []);
        $candado = $serializaRfc ? $this->bloqueaAltas($operacion === 'IMPORTAR_EXCEL' ? 60 : 3) : null;
        try {
            return $this->transaccion($operacion, $cliente, $datos, $clave, $correlacion,
                $autoriza, $modifica, $autorizaRepeticion);
        } finally {
            if ($candado !== null) {
                $this->link->prepare('SELECT RELEASE_LOCK(?)')->execute([$candado]);
            }
        }
    }

    private function bloqueaAltas(int $espera): string
    {
        $base = (string)$this->link->query('SELECT DATABASE()')->fetchColumn();
        $candado = 'clientes_api:' . substr(hash('sha256', $base), 0, 50);
        $q = $this->link->prepare('SELECT GET_LOCK(?, ?)');
        $q->execute([$candado, $espera]);
        if ((int)$q->fetchColumn() !== 1) {
            throw new _cliente_error_api('Hay otro cambio de RFC en curso. Reintenta la solicitud.', 409, 'CLIENTE_EN_PROCESO');
        }
        return $candado;
    }

    private function transaccion(
        string $operacion, ?int $cliente, array $datos, ?string $clave, ?string $correlacion,
        Closure $autoriza, Closure $modifica, Closure $autorizaRepeticion
    ): array {
        $clave = self::identificador($clave, 'IDEMPOTENCIA_INVALIDA');
        $correlacion = self::identificador($correlacion, 'CORRELACION_INVALIDA') ?? bin2hex(random_bytes(16));
        $huella = hash('sha256', self::json([$operacion, $cliente, self::ordena($datos)]));
        // Las bajas físicas también deben proteger los rangos de relaciones históricas sin FK.
        $protegeHistorial = str_starts_with($operacion, 'DELETE:')
            || str_contains($operacion, ':correos:') && str_starts_with($operacion, 'PATCH:');
        $nivel = $protegeHistorial ? 'SERIALIZABLE' : 'READ COMMITTED';
        $this->link->exec('SET TRANSACTION ISOLATION LEVEL ' . $nivel);
        $this->link->beginTransaction();
        try {
            $autoriza();
            $registro = $this->reserva($operacion, $cliente, $datos, $clave, $huella, $correlacion);
            $autoriza();
            $respuesta = $registro['http_estado'] === null
                ? $this->completa((int)$registro['id'], $cliente, $modifica(), $clave !== null)
                : $this->repite($registro, $huella, $autorizaRepeticion);
            $this->link->commit();
            return $respuesta;
        } catch (Throwable $error) {
            if ($this->link->inTransaction()) {
                $this->link->rollBack();
            }
            if ($error instanceof PDOException && in_array((int)($error->errorInfo[1] ?? 0), [1205, 1213], true)) {
                throw new _cliente_error_api('Hay un cambio concurrente. Reintenta la solicitud.', 409, 'CLIENTE_EN_PROCESO');
            }
            throw $error;
        }
    }

    private function reserva(
        string $operacion, ?int $cliente, array $datos, ?string $clave, string $huella, string $correlacion
    ): array {
        $digest = $clave === null ? null : hash('sha256', $clave);
        try {
            $q = $this->link->prepare('INSERT INTO com_cliente_operacion_api
                (interfaz,usuario_id,grupo_id,operacion,cliente_id,campos,clave,huella,correlacion)
                VALUES (?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)');
            $q->execute([$this->interfaz, $this->usuario, $this->grupo, $operacion, $cliente,
                self::json(array_keys($datos['datos'] ?? [])), $digest, $huella, $correlacion]);
            $q = $this->link->prepare('SELECT id,cliente_id,huella,http_estado,respuesta
                FROM com_cliente_operacion_api WHERE id=? FOR UPDATE');
            $q->execute([(int)$this->link->lastInsertId()]);
            $fila = $q->fetch(PDO::FETCH_ASSOC);
            if ($fila === false) {
                throw new RuntimeException('No se pudo comprobar la reserva de la operación.');
            }
            return $fila;
        } catch (PDOException $error) {
            if ((int)($error->errorInfo[1] ?? 0) === 1146) {
                throw new _cliente_error_api('El servicio de escritura no está habilitado.', 503, 'ESCRITURA_NO_DISPONIBLE');
            }
            throw $error;
        }
    }

    private function repite(array $registro, string $huella, Closure $autoriza): array
    {
        if (!hash_equals($registro['huella'], $huella)) {
            throw new _cliente_error_api('La clave ya corresponde a otra solicitud.', 409, 'IDEMPOTENCIA_CONFLICTO');
        }
        $autoriza((int)$registro['cliente_id']);
        return [(int)$registro['http_estado'], json_decode($registro['respuesta'], true, 16, JSON_THROW_ON_ERROR)];
    }

    private function completa(int $id, ?int $cliente, array $respuesta, bool $guardarRespuesta): array
    {
        [$estado, $cuerpo] = $respuesta;
        if (!in_array($estado, [200, 201], true) || empty($cuerpo['exito'])) {
            throw new RuntimeException('La escritura no confirmó un resultado exitoso.');
        }
        $q = $this->link->prepare('UPDATE com_cliente_operacion_api
            SET cliente_id=?,http_estado=?,respuesta=? WHERE id=? AND http_estado IS NULL');
        $q->execute([$cliente ?? ($cuerpo['id'] ?? null), $estado, $guardarRespuesta ? self::json($cuerpo) : null, $id]);
        if ($q->rowCount() !== 1) {
            throw new RuntimeException('No se registró el resultado de la operación.');
        }
        return $respuesta;
    }

    private static function identificador(?string $valor, string $codigo): ?string
    {
        if ($valor !== null && preg_match('/\A[A-Za-z0-9_.:-]{1,120}\z/D', $valor) !== 1) {
            throw new _cliente_error_api('Identificador de cabecera inválido.', 400, $codigo);
        }
        return $valor;
    }

    private static function ordena(array $datos): array
    {
        if (!array_is_list($datos)) {
            ksort($datos);
        }
        foreach ($datos as &$valor) {
            if (is_array($valor)) {
                $valor = self::ordena($valor);
            }
        }
        return $datos;
    }

    private static function json(array $datos): string
    {
        return json_encode($datos, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    }
}
