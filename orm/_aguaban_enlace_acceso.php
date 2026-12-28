<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use PDO;
use RuntimeException;

/** Acciones activas del grupo de la cuenta autenticada. */
final class _aguaban_enlace_acceso
{
    public const SECCION = 'aguaban_enlace';
    public const ACCIONES = ['lista', 'configurar', 'guardar_regla', 'previsualizar', 'generar'];

    public function __construct(private readonly PDO $link, private readonly int $usuario)
    {
    }

    public function permisos(): array
    {
        $permisos = array_fill_keys(self::ACCIONES, false);
        $acciones = _aguaban_medicion_acceso::acciones_activas(
            $this->link, $this->usuario, self::SECCION, $this->link->inTransaction()
        );
        foreach ($acciones as $accion) {
            if (array_key_exists($accion, $permisos)) {
                $permisos[$accion] = true;
            }
        }
        return $permisos;
    }

    public function exigir(string $accion): void
    {
        if (!($this->permisos()[$accion] ?? false)) {
            throw new RuntimeException('No tienes permiso para esta operación del enlace.', 403);
        }
    }
}
