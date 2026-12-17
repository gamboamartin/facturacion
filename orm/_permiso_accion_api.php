<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use PDO;

final class _permiso_accion_api
{
    public function __construct(private readonly PDO $link)
    {
    }

    public function permite(int $grupo_id, string $seccion, string $accion): bool
    {
        $q = $this->link->prepare("SELECT 1 FROM adm_accion_grupo ag
            JOIN adm_grupo g ON g.id = ag.adm_grupo_id AND g.status = 'activo'
            JOIN adm_accion a ON a.id = ag.adm_accion_id AND a.status = 'activo'
            JOIN adm_seccion s ON s.id = a.adm_seccion_id AND s.status = 'activo'
            WHERE ag.adm_grupo_id = ? AND ag.status = 'activo'
              AND s.descripcion = ? AND a.descripcion = ? LIMIT 1");
        $q->execute([$grupo_id, $seccion, $accion]);
        return $q->fetchColumn() !== false;
    }
}
