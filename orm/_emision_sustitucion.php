<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use PDO;
use RuntimeException;

/** Consulta la relación fiscal 04 del sustituto hacia el comprobante original. */
final class _emision_sustitucion
{
    public function __construct(
        private readonly PDO $link,
        private readonly _tipo_cfdi_api $tipo = _tipo_cfdi_api::Factura
    ) {
    }

    public function timbrado_asociado(array $original, string $sustituto): bool
    {
        $tabla = $this->tipo->value;
        $llave = $tabla . '_id';
        $sello = $this->tipo->sello();
        $relacion = $this->tipo->relacion();
        $relacionada = $this->tipo->relacionada();
        $externo = $this->tipo->uuid_externo();
        $llave_rel = $relacion . '_id';

        $consulta = $this->link->prepare("SELECT 1 FROM $tabla f
            JOIN fc_csd c ON c.id = f.fc_csd_id JOIN org_sucursal o ON o.id = c.org_sucursal_id
            JOIN $sello sello ON sello.$llave = f.id AND sello.uuid = f.folio_fiscal
            JOIN $relacion rel ON rel.$llave = f.id AND rel.status = 'activo'
            JOIN cat_sat_tipo_relacion t ON t.id = rel.cat_sat_tipo_relacion_id AND t.codigo = '04'
            WHERE f.folio_fiscal = ? AND o.org_empresa_id = ?
              AND f.status = 'activo' AND f.etapa = 'TIMBRADO'
              AND COALESCE(f.es_plantilla, 'inactivo') <> 'activo'
              AND f.id <> ?
              AND (EXISTS (SELECT 1 FROM $relacionada fr WHERE fr.$llave_rel = rel.id
                    AND fr.status = 'activo' AND fr.$llave = ?)
                OR EXISTS (SELECT 1 FROM $externo ext JOIN fc_uuid u ON u.id = ext.fc_uuid_id
                    WHERE ext.$llave_rel = rel.id AND ext.status = 'activo' AND u.uuid = ?))
              LIMIT 1");
        if (!$consulta || !$consulta->execute([
            $sustituto, $original['emisor_id'], $original['id'], $original['id'], $original['uuid'],
        ])) {
            throw new RuntimeException('No se pudo consultar la relación fiscal de sustitución.');
        }
        return $consulta->fetchColumn() !== false;
    }
}
