<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use PDO;
use PDOException;
use RuntimeException;

/** Asocia la clave del consumidor con la reserva nativa en la misma transacción. */
final class _emision_cancelacion_clave_api
{
    public function __construct(private readonly PDO $link)
    {
    }

    public function reserva(int $factura, int $usuario, int $grupo, string $clave, string $huella,
        string $version, ?string $correlacion): array
    {
        if (!$this->link->inTransaction()) {
            throw new RuntimeException('La confirmación requiere una transacción activa.');
        }
        try {
            $this->sql("INSERT INTO fc_emision_operacion_api
                (usuario_id,grupo_id,factura_id,operacion,clave,huella,correlacion,version_anterior,fecha_alta)
                VALUES (?,?,?,'cancelar',?,?,?,?,UTC_TIMESTAMP(6))
                ON DUPLICATE KEY UPDATE id = id",
                [$usuario, $grupo, $factura, $clave, $huella, $correlacion, $version]);
            $fila = $this->sql('SELECT id,huella,respuesta FROM fc_emision_operacion_api
                WHERE usuario_id=? AND clave=? FOR UPDATE', [$usuario, $clave])->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $error) {
            if (($error->errorInfo[1] ?? null) === 1146) {
                throw new _cliente_error_api('La instalación requiere el registro de operaciones de emisión.', 503,
                    'AUDITORIA_NO_DISPONIBLE');
            }
            throw $error;
        }
        if (!$fila) {
            throw new RuntimeException('No se pudo recuperar la reserva de cancelación.');
        }
        if (!hash_equals($fila['huella'], $huella)) {
            throw new _cliente_error_api('La clave pertenece a otra solicitud.', 409, 'IDEMPOTENCIA_CONFLICTO');
        }
        return [(int)$fila['id'], $this->operacion($fila['respuesta'])];
    }

    public function vincula(int $evento, string $operacion, int $http, string $motivo): void
    {
        $guardada = $this->sql('UPDATE fc_emision_operacion_api SET http_estado=?, ajuste=?, respuesta=?
            WHERE id=? AND respuesta IS NULL', [$http, json_encode(['motivo' => $motivo], JSON_THROW_ON_ERROR),
            json_encode(['operacion_id' => $operacion], JSON_THROW_ON_ERROR), $evento]);
        if ($guardada->rowCount() !== 1) {
            throw new RuntimeException('No se pudo asociar la clave a la cancelación.');
        }
    }

    private function operacion(?string $respuesta): ?string
    {
        if ($respuesta === null) {
            return null;
        }
        $resultado = json_decode($respuesta, true, 8, JSON_THROW_ON_ERROR);
        $id = $resultado['operacion_id'] ?? null;
        if (!is_string($id) || preg_match('/\ACAN-[0-9a-f]{32}\z/D', $id) !== 1) {
            throw new RuntimeException('La reserva no corresponde a una operación de cancelación válida.');
        }
        return $id;
    }

    private function sql(string $sql, array $datos): \PDOStatement
    {
        $q = $this->link->prepare($sql);
        if (!$q || !$q->execute($datos)) {
            throw new RuntimeException('No se pudo registrar la confirmación de cancelación.');
        }
        return $q;
    }
}
