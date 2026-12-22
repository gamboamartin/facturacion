<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use DomainException;
use PDO;
use RuntimeException;

/** Consultas y prevalidaciones de Factura con los permisos nativos. */
final class _emision_seguimiento_api
{
    private const UUID = '/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/i';

    public function __construct(private readonly PDO $link, private readonly int $grupo_id)
    {
    }

    public function consulta_timbre(int $id): array
    {
        $this->exige('lista');
        return [200, (new _emision_timbrado_consulta($this->link))->por_factura($id)];
    }

    public function consulta_operacion_timbre(string $operacion_id): array
    {
        $this->exige('lista');
        return [200, (new _emision_timbrado_consulta($this->link))->por_operacion($operacion_id)];
    }

    public function prevalida_cancelacion(int $id, array $datos): array
    {
        $this->exige('cancela_bd');
        return [200, $this->prevalidacion($id, $datos)];
    }

    private function prevalidacion(int $id, array $datos): array
    {
        [$motivo, $uuid, $sustituto] = self::entrada_cancelacion($datos);
        $factura = $this->factura($id);
        $operacion = $this->operacion_ultima($id, (string)$factura['uuid']);
        $motivos = array_values(array_filter((new _motivos_cancelacion_api($this->link))->registros(),
            static fn(array $fila): bool => in_array($fila['codigo'], ['01', '02', '03', '04'], true)));
        $bloqueos = $this->bloqueos_factura($factura, $uuid, $operacion);
        $bloqueos = array_merge($bloqueos, $this->bloqueos_motivo($factura, $motivos, $motivo, $sustituto));

        return [
            'exito' => true,
            'factura_id' => $id,
            'serie' => $factura['serie'],
            'folio' => $factura['folio'],
            'uuid' => $factura['uuid'],
            'total' => $factura['total'],
            'receptor' => ['razon_social' => $factura['receptor'], 'rfc' => $factura['rfc_receptor']],
            'elegible' => $bloqueos === [],
            'listo_para_solicitar' => $bloqueos === [] && $motivo !== null,
            'requiere_confirmacion' => true,
            'requiere_uuid_sustitucion' => $motivo === '01',
            'motivos' => $motivos,
            'motivo' => $motivo,
            'uuid_sustitucion' => $sustituto,
            'operacion_pendiente' => $operacion === false ? null : $this->resume_operacion($operacion),
            'dependencias' => $this->dependencias($id),
            'bloqueos' => $bloqueos,
        ];
    }

    public function valida_sustitucion(int $id, array $datos): array
    {
        $this->exige('cancela_bd');
        if (isset($datos['motivo']) && $datos['motivo'] !== '01') {
            throw new DomainException('La sustitución corresponde al motivo 01', 422);
        }
        $datos['motivo'] = '01';
        $resultado = $this->prevalidacion($id, $datos);
        return [200, $resultado + [
            'tipo_relacion' => '04',
            'sustitucion_valida' => $resultado['listo_para_solicitar'],
            'requiere_cancelacion_independiente' => true,
        ]];
    }

    public function cancelaciones(int $id, array $filtros = []): array
    {
        $this->exige('verifica_cancelacion');
        $this->factura($id);
        [$limite, $offset] = self::paginacion($filtros);
        $tope = $limite + 1;
        $filas = $this->sql("SELECT * FROM (
            SELECT a.id, a.estado, a.uuid, a.motivo, a.uuid_sustitucion, a.fecha_alta, a.fecha_update,
                (a.acuse IS NOT NULL AND a.acuse <> '') AS con_acuse, 'api' AS origen
            FROM fc_cancelacion_api a WHERE a.fc_factura_id = ?
            UNION ALL
            SELECT CAST(c.id AS CHAR), 'POR_VERIFICAR', NULL, m.codigo, NULL, c.fecha_alta, c.fecha_alta,
                0, 'web_legado'
            FROM fc_cancelacion c JOIN cat_sat_motivo_cancelacion m ON m.id = c.cat_sat_motivo_cancelacion_id
            WHERE c.fc_factura_id = ?
              AND NOT EXISTS (SELECT 1 FROM fc_cancelacion_api a WHERE a.id = c.codigo_bis AND a.fc_factura_id = c.fc_factura_id)
            ) historial ORDER BY fecha_alta DESC, origen, id DESC LIMIT $tope OFFSET $offset", [$id, $id])
            ->fetchAll(PDO::FETCH_ASSOC);
        return [200, [
            'exito' => true,
            'factura_id' => $id,
            'registros' => array_map($this->resume_operacion(...), array_slice($filas, 0, $limite)),
            'offset' => $offset,
            'siguiente' => count($filas) > $limite && $offset + $limite <= 100000 ? $offset + $limite : null,
        ]];
    }

    public function acuse(string $operacion_id): array
    {
        $this->exige('verifica_cancelacion');
        if (preg_match('/\ACAN-[0-9a-f]{32}\z/', $operacion_id) !== 1) {
            throw new DomainException('Operación de cancelación no encontrada', 404);
        }
        $fila = $this->sql("SELECT a.acuse, a.uuid, a.estado, f.folio_fiscal, f.id AS factura_id
            FROM fc_cancelacion_api a JOIN fc_factura f ON f.id = a.fc_factura_id
            WHERE a.id = ? AND COALESCE(f.es_plantilla, 'inactivo') <> 'activo'", [$operacion_id])
            ->fetch(PDO::FETCH_ASSOC);
        if (!$fila) {
            throw new DomainException('Operación de cancelación no encontrada', 404);
        }
        $acuse = self::uuid($fila['folio_fiscal']) === self::uuid($fila['uuid'])
            ? _emision_acuse_api::xml_asociado($fila['acuse'], (string)$fila['uuid']) : null;
        if ($acuse === null) {
            return [409, ['exito' => false, 'codigo' => 'ACUSE_PENDIENTE',
                'mensaje' => 'Todavía no se dispone de un acuse verificable para esta factura.',
                'operacion_id' => $operacion_id, 'estado' => $fila['estado']]];
        }
        return [200, ['archivo' => $acuse, 'formato' => 'xml', 'nombre' => $operacion_id.'.xml']];
    }

    private function factura(int $id): array
    {
        $factura = $this->sql("SELECT f.id, f.etapa, f.status, f.serie, f.folio, f.folio_fiscal,
                CAST(f.total AS CHAR) AS total, o.org_empresa_id AS emisor_id, r.razon_social AS receptor,
                r.rfc AS rfc_receptor,
                (SELECT COUNT(*) FROM fc_cfdi_sellado s WHERE s.fc_factura_id = f.id) AS sellos,
                (SELECT s.uuid FROM fc_cfdi_sellado s WHERE s.fc_factura_id = f.id LIMIT 1) AS uuid_sello,
                EXISTS (SELECT 1 FROM fc_cancelacion c WHERE c.fc_factura_id = f.id) AS cancelacion_local
            FROM fc_factura f
            JOIN fc_csd c ON c.id = f.fc_csd_id JOIN org_sucursal o ON o.id = c.org_sucursal_id
            JOIN com_sucursal s ON s.id = f.com_sucursal_id JOIN com_cliente r ON r.id = s.com_cliente_id
            WHERE f.id = ? AND COALESCE(f.es_plantilla, 'inactivo') <> 'activo'", [$id])->fetch(PDO::FETCH_ASSOC);
        if (!$factura) {
            throw new DomainException('Factura no encontrada', 404);
        }
        return $factura + ['uuid' => self::uuid($factura['folio_fiscal'])];
    }

    private function bloqueos_factura(array $factura, ?string $uuid, array|false $operacion): array
    {
        $bloqueos = [];
        if ($factura['etapa'] !== 'TIMBRADO' || $factura['status'] !== 'activo') {
            $bloqueos[] = ['codigo' => 'FACTURA_NO_CANCELABLE', 'mensaje' => 'La factura debe estar activa y timbrada.'];
        }
        if ($uuid !== null && $uuid !== $factura['uuid']) {
            $bloqueos[] = ['codigo' => 'UUID_NO_CORRESPONDE', 'mensaje' => 'El UUID indicado no corresponde a la factura.'];
        }
        if ($factura['uuid'] === null || (int)$factura['sellos'] !== 1
            || $factura['uuid'] !== self::uuid($factura['uuid_sello'])) {
            $bloqueos[] = ['codigo' => 'TIMBRE_INCONSISTENTE', 'mensaje' => 'No se encontró un timbre asociado inequívocamente a la factura.'];
        }
        if ($operacion !== false || (bool)$factura['cancelacion_local']) {
            $bloqueos[] = ['codigo' => 'CANCELACION_REGISTRADA', 'mensaje' => 'Ya existe una operación. Consulte su estado antes de continuar.'];
        }
        return $bloqueos;
    }

    private function bloqueos_motivo(array $factura, array $motivos, ?string $motivo, ?string $sustituto): array
    {
        if ($motivo !== null && !in_array($motivo, array_column($motivos, 'codigo'), true)) {
            return [['codigo' => 'MOTIVO_INACTIVO', 'mensaje' => 'El motivo de cancelación no está activo.']];
        }
        if ($motivo !== '01') {
            return $sustituto === null ? [] : [
                ['codigo' => 'SUSTITUTO_NO_APLICA', 'mensaje' => 'Solo el motivo 01 admite un UUID sustituto.'],
            ];
        }
        if ($sustituto === null || $sustituto === $factura['uuid']) {
            return [['codigo' => 'SUSTITUTO_REQUERIDO', 'mensaje' => 'Indique un UUID sustituto distinto al de la factura.']];
        }
        return (new _emision_sustitucion($this->link))->timbrado_asociado($factura, $sustituto) ? [] : [
            ['codigo' => 'SUSTITUTO_NO_ASOCIADO', 'mensaje' => 'Se requiere un sustituto timbrado del mismo emisor con relación 04.'],
        ];
    }

    private function operacion_ultima(int $id, string $uuid): array|false
    {
        return $this->sql("SELECT id, estado, uuid, motivo, uuid_sustitucion, fecha_alta, fecha_update,
                (acuse IS NOT NULL AND acuse <> '') AS con_acuse, 'api' AS origen
            FROM fc_cancelacion_api WHERE fc_factura_id = ? AND uuid = ?", [$id, $uuid])->fetch(PDO::FETCH_ASSOC);
    }

    private function resume_operacion(array $fila): array
    {
        return [
            'operacion_id' => $fila['origen'] === 'api' ? $fila['id'] : null,
            'registro_legado_id' => $fila['origen'] === 'web_legado' ? (int)$fila['id'] : null,
            'estado' => $fila['estado'],
            'uuid' => $fila['uuid'],
            'motivo' => $fila['motivo'],
            'uuid_sustitucion' => $fila['uuid_sustitucion'],
            'fecha_alta' => $fila['fecha_alta'],
            'fecha_actualizacion' => $fila['fecha_update'],
            'acuse_registrado' => (bool)$fila['con_acuse'],
            'origen' => $fila['origen'],
        ];
    }

    /** Dependencias visibles según el permiso de lista de cada recurso. El PAC determina la cancelabilidad fiscal. */
    private function dependencias(int $id): array
    {
        $permiso = new _permiso_accion_api($this->link);
        $dependencias = [];
        if ($permiso->permite($this->grupo_id, 'fc_nota_credito', 'lista')) {
            $dependencias['notas_credito'] = (int)$this->sql("SELECT COUNT(DISTINCT nc.id)
                FROM fc_nc_rel nr JOIN fc_relacion_nc r ON r.id = nr.fc_relacion_nc_id
                JOIN fc_nota_credito nc ON nc.id = r.fc_nota_credito_id
                WHERE nr.fc_factura_id = ? AND nr.status = 'activo'
                  AND r.status = 'activo' AND nc.status = 'activo'
                  AND COALESCE(nc.es_plantilla, 'inactivo') <> 'activo'", [$id])->fetchColumn();
        }
        if ($permiso->permite($this->grupo_id, 'fc_complemento_pago', 'lista')) {
            $dependencias['complementos_pago'] = (int)$this->sql("SELECT COUNT(DISTINCT cp.id)
                FROM fc_docto_relacionado d JOIN fc_pago_pago pp ON pp.id = d.fc_pago_pago_id
                JOIN fc_pago p ON p.id = pp.fc_pago_id JOIN fc_complemento_pago cp ON cp.id = p.fc_complemento_pago_id
                WHERE d.fc_factura_id = ? AND d.status = 'activo' AND cp.status = 'activo'
                  AND COALESCE(cp.es_plantilla, 'inactivo') <> 'activo'", [$id])->fetchColumn();
        }
        return $dependencias;
    }

    private function exige(string $accion): void
    {
        $acl = new _permiso_accion_api($this->link);
        if (!$acl->permite($this->grupo_id, 'fc_factura', 'lista')
            || ($accion !== 'lista' && !$acl->permite($this->grupo_id, 'fc_factura', $accion))) {
            throw new DomainException('Sin permiso para esta operación de facturas', 403);
        }
    }

    private static function entrada_cancelacion(array $datos): array
    {
        if (array_diff(array_keys($datos), ['motivo', 'uuid', 'uuid_sustitucion', 'version']) !== []
            || (array_key_exists('version', $datos) && $datos['version'] !== 'v1')) {
            throw new DomainException('La prevalidación contiene parámetros no admitidos', 422);
        }
        $motivo = $datos['motivo'] ?? null;
        if (array_key_exists('motivo', $datos) && !in_array($motivo, ['01', '02', '03', '04'], true)) {
            throw new DomainException('Indique un motivo de cancelación válido', 422);
        }
        $uuid = self::uuid($datos['uuid'] ?? null);
        $sustituto = self::uuid($datos['uuid_sustitucion'] ?? null);
        if ((array_key_exists('uuid', $datos) && $uuid === null)
            || (($datos['uuid_sustitucion'] ?? null) !== null && $sustituto === null)) {
            throw new DomainException('Indique un UUID válido', 422);
        }
        return [$motivo, $uuid, $sustituto];
    }

    private static function paginacion(array $filtros): array
    {
        if (array_diff(array_keys($filtros), ['limite', 'offset']) !== []) {
            throw new DomainException('Filtro de cancelaciones no admitido', 400);
        }
        $limite = self::entero($filtros['limite'] ?? 25, 1, 100);
        $offset = self::entero($filtros['offset'] ?? 0, 0, 100000);
        return [$limite, $offset];
    }

    private static function entero(mixed $valor, int $min, int $max): int
    {
        if ((!is_int($valor) && (!is_string($valor) || !ctype_digit($valor)))
            || (int)$valor < $min || (int)$valor > $max) {
            throw new DomainException('Paginación de cancelaciones inválida', 400);
        }
        return (int)$valor;
    }

    private static function uuid(mixed $valor): ?string
    {
        return is_string($valor) && preg_match(self::UUID, $valor) === 1 ? strtolower($valor) : null;
    }

    private function sql(string $sentencia, array $parametros): \PDOStatement
    {
        $q = $this->link->prepare($sentencia);
        if (!$q || !$q->execute($parametros)) {
            throw new RuntimeException('No se pudo consultar el seguimiento de la factura.');
        }
        return $q;
    }
}
