<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use PDO;

final class _consulta_factura_api
{
    public function __construct(private readonly PDO $link)
    {
    }

    /** Consulta de solo lectura con el permiso de lista de Facturas de la instalación. */
    public function consulta(int $grupo_id, array $parametros): array
    {
        if (!$this->puede_consultar($grupo_id)) {
            return [403, ['error' => true, 'mensaje' => 'Sin permiso para consultar facturas']];
        }

        $criterio = self::criterio($parametros);
        if ($criterio === null) {
            return [400, ['error' => true, 'mensaje' => 'Indique un id positivo o un folio, solo uno de los dos']];
        }

        [$campo, $valor] = $criterio;
        $registros = $this->facturas($campo, $valor);
        return match (count($registros)) {
            0 => [404, ['error' => true, 'mensaje' => 'Factura no encontrada']],
            1 => [200, ['error' => false, 'factura' => self::datos($registros[0])]],
            default => [409, ['error' => true, 'mensaje' => 'El folio corresponde a varias facturas. Consulte por id']],
        };
    }

    private function puede_consultar(int $grupo_id): bool
    {
        $consulta = $this->link->prepare("SELECT 1 FROM adm_accion_grupo ag
            JOIN adm_accion a ON a.id = ag.adm_accion_id AND a.status = 'activo'
            JOIN adm_seccion s ON s.id = a.adm_seccion_id AND s.status = 'activo'
            WHERE ag.adm_grupo_id = :grupo AND ag.status = 'activo'
              AND s.descripcion = 'fc_factura' AND a.descripcion = 'lista'
            LIMIT 1");
        $consulta->execute(['grupo' => $grupo_id]);
        return $consulta->fetchColumn() !== false;
    }

    private static function criterio(array $parametros): ?array
    {
        $por_id = array_key_exists('id', $parametros);
        if ($por_id === array_key_exists('folio', $parametros)) {
            return null;
        }

        if ($por_id) {
            $id = $parametros['id'];
            if (!is_string($id) || preg_match('/\A[0-9]+\z/', $id) !== 1) {
                return null;
            }
            $id = filter_var(ltrim($id, '0'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            return $id === false ? null : ['id', $id];
        }

        $folio = $parametros['folio'];
        if (!is_string($folio)) {
            return null;
        }
        $folio = trim($folio);
        return $folio !== '' && mb_check_encoding($folio, 'UTF-8') && mb_strlen($folio) <= 255
            ? ['folio', $folio] : null;
    }

    private function facturas(string $campo, int|string $valor): array
    {
        $consulta = $this->link->prepare("SELECT f.id, f.serie, f.folio, f.folio_fiscal, f.fecha, f.etapa,
                e.razon_social AS emisor_razon_social, e.rfc AS emisor_rfc,
                r.razon_social AS receptor_razon_social, r.rfc AS receptor_rfc,
                CAST(f.sub_total AS CHAR) AS subtotal, CAST(f.total_traslados AS CHAR) AS traslados,
                CAST(f.total_retenciones AS CHAR) AS retenciones, CAST(f.total AS CHAR) AS total,
                m.codigo AS moneda
            FROM fc_factura f
            JOIN fc_csd c ON c.id = f.fc_csd_id
            JOIN org_sucursal o ON o.id = c.org_sucursal_id
            JOIN org_empresa e ON e.id = o.org_empresa_id
            JOIN com_sucursal s ON s.id = f.com_sucursal_id
            JOIN com_cliente r ON r.id = s.com_cliente_id
            JOIN cat_sat_moneda m ON m.id = f.cat_sat_moneda_id
            WHERE f.$campo = :valor AND COALESCE(f.es_plantilla, 'inactivo') <> 'activo'
            LIMIT 2");
        $consulta->bindValue(':valor', $valor, $campo === 'id' ? PDO::PARAM_INT : PDO::PARAM_STR);
        $consulta->execute();
        return $consulta->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function datos(array $registro): array
    {
        $uuid = trim((string)$registro['folio_fiscal']);

        return [
            'id' => (int)$registro['id'],
            'serie' => $registro['serie'],
            'folio' => $registro['folio'],
            'uuid' => in_array(strtoupper($uuid), ['', 'SIN UUID'], true) ? null : $uuid,
            'fecha_emision' => $registro['fecha'],
            'emisor' => ['razon_social' => $registro['emisor_razon_social'], 'rfc' => $registro['emisor_rfc']],
            'receptor' => ['razon_social' => $registro['receptor_razon_social'], 'rfc' => $registro['receptor_rfc']],
            'subtotal' => $registro['subtotal'],
            'impuestos' => ['traslados' => $registro['traslados'], 'retenciones' => $registro['retenciones']],
            'total' => $registro['total'],
            'moneda' => $registro['moneda'],
            'etapa' => $registro['etapa'],
        ];
    }
}
