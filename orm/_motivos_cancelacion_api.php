<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use PDO;

final class _motivos_cancelacion_api
{
    public function __construct(private readonly PDO $link)
    {
    }

    public function registros(): array
    {
        $consulta = $this->link->query("SELECT id, codigo, descripcion
            FROM cat_sat_motivo_cancelacion
            WHERE status = 'activo'
            ORDER BY codigo, id");

        $registros = [];
        foreach ($consulta->fetchAll(PDO::FETCH_ASSOC) as $motivo) {
            $registros[] = [
                'id' => (int)$motivo['id'],
                'codigo' => (string)$motivo['codigo'],
                'descripcion' => $motivo['descripcion'],
                'requiere_sustitucion' => $motivo['codigo'] === '01',
            ];
        }
        return $registros;
    }
}
