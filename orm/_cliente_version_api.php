<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use PDO;

/** Versión opaca. Detecta también cambios del sistema web, incluso en el mismo segundo. */
final class _cliente_version_api
{
    public static function lee(PDO $link, int $id, bool $bloquea = false): ?string
    {
        $q = $link->prepare('SELECT * FROM com_cliente WHERE id=?' . ($bloquea ? ' FOR UPDATE' : ''));
        $q->execute([$id]);
        $registro = $q->fetch(PDO::FETCH_ASSOC);
        if ($registro === false) {
            return null;
        }
        return self::desde($registro, $link);
    }

    public static function desde(array $registro, PDO $link): string
    {
        $q = $link->prepare('SELECT id,descripcion,status,predeterminado FROM com_email_cte WHERE com_cliente_id=? ORDER BY id');
        $q->execute([(int)$registro['id']]);
        ksort($registro);
        return hash('sha256', serialize([$registro, $q->fetchAll(PDO::FETCH_ASSOC)]));
    }

    public static function encabezado(?string $valor): ?string
    {
        if ($valor === null) {
            return null;
        }
        if (preg_match('/\A"([a-f0-9]{64})"\z/D', $valor, $partes) !== 1) {
            throw new _cliente_error_api('If-Match requiere un ETag de cliente entre comillas.', 400, 'ETAG_INVALIDO');
        }
        return $partes[1];
    }

    public static function verifica(?string $actual, ?string $solicitada, bool $obligatoria = false): void
    {
        if ($actual === null) {
            throw new _cliente_error_api('Cliente no encontrado.', 404, 'CLIENTE_NO_ENCONTRADO');
        }
        if ($obligatoria && $solicitada === null) {
            throw new _cliente_error_api('Consulta el cliente y envía su versión en If-Match.', 412, 'VERSION_REQUERIDA');
        }
        if ($solicitada !== null && !hash_equals($actual, $solicitada)) {
            throw new _cliente_error_api('El cliente cambió. Consulta su versión actual.', 412, 'VERSION_DESACTUALIZADA');
        }
    }
}
