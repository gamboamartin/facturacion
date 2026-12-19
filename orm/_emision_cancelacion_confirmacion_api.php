<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use PDO;
use RuntimeException;

/** Vincula la confirmación a la factura presentada, al motivo y al actor autenticado. */
final class _emision_cancelacion_confirmacion_api
{
    public function __construct(private readonly PDO $link)
    {
    }

    public function prepara(int $id, array $respuesta, int $usuario, int $grupo, ?string $interfaz = null): array
    {
        if (($respuesta['listo_para_solicitar'] ?? false) !== true) {
            return $respuesta;
        }
        $visible = [
            'id' => $id,
            'serie' => $respuesta['serie'],
            'folio' => $respuesta['folio'],
            'uuid' => $respuesta['uuid'],
            'total' => $respuesta['total'],
            'receptor' => $respuesta['receptor']['rfc'],
            'receptor_razon_social' => $respuesta['receptor']['razon_social'],
        ];
        return $respuesta + [
            'version' => self::versionVisible($visible),
            'referencia_confirmacion' => $this->referencia($visible, $respuesta['motivo'],
                $respuesta['uuid_sustitucion'], $usuario, $grupo),
            'interfaz' => $interfaz,
        ];
    }

    public static function versionVisible(array $visible): string
    {
        return self::huella([
            (int)$visible['id'], (string)$visible['serie'], (string)$visible['folio'],
            strtolower((string)$visible['uuid']), (string)$visible['total'],
            (string)$visible['receptor'], (string)$visible['receptor_razon_social'],
        ]);
    }

    public function verifica(array $visible, string $motivo, ?string $sustituto, int $usuario, int $grupo,
        string $version, string $referencia): void
    {
        if (!hash_equals(self::versionVisible($visible), $version)) {
            throw new _cliente_error_api('Los datos de la factura cambiaron. Vuelve a validar la cancelación.', 412,
                'VERSION_DESACTUALIZADA');
        }
        if (!hash_equals($this->referencia($visible, $motivo, $sustituto, $usuario, $grupo), $referencia)) {
            throw new _cliente_error_api('La confirmación no corresponde a la cancelación revisada.', 409,
                'CONFIRMACION_NO_COINCIDE');
        }
    }

    private function referencia(array $visible, string $motivo, ?string $sustituto, int $usuario, int $grupo): string
    {
        $base = $this->link->query('SELECT DATABASE()')->fetchColumn();
        if (!is_string($base) || $base === '') {
            throw new RuntimeException('No se pudo identificar la instalación.');
        }
        return self::huella(['cancelacion/v1', $base, $usuario, $grupo, self::versionVisible($visible), $motivo,
            $sustituto === null ? null : strtolower($sustituto)]);
    }

    public static function huella(array $datos): string
    {
        return hash('sha256', json_encode($datos, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }
}
