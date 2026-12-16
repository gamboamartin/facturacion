<?php
declare(strict_types=1);
namespace gamboamartin\facturacion\models;

use PDO;
use RuntimeException;

final class _factura_correccion
{
    public const TIPO = 'correccion_fiscal';
    public const ES_OPERATIVA = "tipo_documento <> '".self::TIPO."'";

    public function __construct(private readonly PDO $link, private readonly int $usuarioId = 0) {}

    private function sql(string $sql, array $valores): \PDOStatement
    {
        $q = $this->link->prepare($sql);
        if (!$q || !$q->execute($valores)) {
            throw new RuntimeException('No se pudo consultar la corrección fiscal.');
        }
        return $q;
    }

    public function prefactura_id(int $facturaId, bool $bloquear = false): ?int
    {
        if (!_prefactura_validacion::disponible($this->link)) {
            return null;
        }
        $id = $this->sql('SELECT prefactura_id FROM fc_prefactura_factura WHERE factura_id=?'.($bloquear ? ' FOR UPDATE' : ''), [$facturaId])->fetchColumn();
        return $id === false ? null : (int)$id;
    }

    public function ultima(int $facturaId, bool $bloquear = false): ?array
    {
        $sql = 'SELECT id,estado,snapshot,huella_factura FROM fc_prefactura_validacion_solicitud
            WHERE factura_id=? AND tipo_documento=? ORDER BY id DESC LIMIT 1';
        return $this->sql($sql.($bloquear ? ' FOR UPDATE' : ''), [$facturaId,self::TIPO])->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function bloquear_circuito(): void
    {
        if (_prefactura_validacion::disponible($this->link)) {
            if (!$this->link->inTransaction()) {
                throw new RuntimeException('La cancelación requiere una transacción propia.', 409);
            }
            if (!$this->sql('SELECT id FROM fc_prefactura_validacion_config WHERE id=1 FOR UPDATE', [])->fetchColumn()) {
                throw new RuntimeException('No se encontró la política de validaciones.', 409);
            }
        }
    }

    public function estado(int $facturaId): ?array
    {
        if ($this->prefactura_id($facturaId) === null || !($solicitud = $this->ultima($facturaId))) {
            return null;
        }
        $id = (int)$solicitud['id'];
        $snapshot = json_decode($solicitud['snapshot'], true, 64, JSON_THROW_ON_ERROR);
        $permisos = (new _prefactura_acceso($this->link, $this->usuarioId))->permisos();
        $puedeConsultar = $permisos['consulta_validacion'] &&
            ($permisos['procesos_validacion'] || _prefactura_validacion_reglas::asignado($snapshot, $this->usuarioId));
        $observacion = $solicitud['estado'] === 'devuelta'
            ? $this->sql("SELECT observacion FROM fc_prefactura_validacion_decision
                WHERE solicitud_id=? AND decision='devolver' ORDER BY id DESC LIMIT 1", [$id])->fetchColumn()
            : false;
        return ['id'=>$id, 'estado'=>$solicitud['estado'], 'puede_consultar'=>$puedeConsultar,
            'observacion_devolucion'=>$observacion === false ? '' : (string)$observacion] + self::datos($solicitud);
    }

    public function requiere_revision(int $facturaId, bool $bloquear = false): bool
    {
        if ($this->prefactura_id($facturaId, $bloquear) === null) {
            return false;
        }
        if ($this->ultima($facturaId, $bloquear) !== null) {
            return true;
        }
        $factura = $this->sql('SELECT suc.org_empresa_id, f.total FROM fc_factura f
            JOIN fc_csd csd ON csd.id=f.fc_csd_id JOIN org_sucursal suc ON suc.id=csd.org_sucursal_id WHERE f.id=?'.($bloquear ? ' FOR UPDATE' : ''), [$facturaId])->fetch(PDO::FETCH_ASSOC);
        return $factura && (new _prefactura_validacion($this->link, $this->usuarioId))
            ->correccion_configurada((int)$factura['org_empresa_id'], (string)$factura['total'], $bloquear);
    }

    public function motivos(): array
    {
        return $this->sql("SELECT id,codigo,descripcion FROM cat_sat_motivo_cancelacion
            WHERE status='activo' ORDER BY codigo", [])->fetchAll(PDO::FETCH_ASSOC);
    }

    public function captura(int $facturaId, int $motivoId, ?string $uuid): array
    {
        $lock = $this->link->inTransaction() ? ' FOR UPDATE' : '';
        $motivo = $this->sql("SELECT id,codigo,descripcion FROM cat_sat_motivo_cancelacion
            WHERE id=? AND status='activo'".$lock, [$motivoId])->fetch(PDO::FETCH_ASSOC);
        if (!$motivo) {
            throw new RuntimeException('Selecciona un motivo de cancelación vigente.', 422);
        }
        $factura = $this->sql("SELECT f.folio_fiscal,suc.org_empresa_id FROM fc_factura f JOIN fc_csd c ON c.id=f.fc_csd_id JOIN org_sucursal suc ON suc.id=c.org_sucursal_id
            WHERE f.id=? AND f.status='activo' AND UPPER(f.etapa)='TIMBRADO'
            AND EXISTS(SELECT 1 FROM fc_cfdi_sellado s WHERE s.fc_factura_id=f.id AND UPPER(s.uuid)=UPPER(f.folio_fiscal))".$lock, [$facturaId])->fetch(PDO::FETCH_ASSOC);
        $original = self::uuid($factura['folio_fiscal'] ?? '');
        if ($original === null) {
            throw new RuntimeException('La factura no tiene un UUID timbrado y vigente en Facturación.', 409);
        }
        $uuid = trim($uuid ?? '');
        $sustituto = self::uuid($uuid);
        if ($motivo['codigo'] === '01') {
            if ($sustituto === null || $sustituto === $original) {
                throw new RuntimeException('El motivo 01 requiere un UUID sustituto válido y distinto del original.', 422);
            }
            $relacionada = $this->sql("SELECT f.id FROM fc_factura f JOIN fc_csd c ON c.id=f.fc_csd_id JOIN org_sucursal suc ON suc.id=c.org_sucursal_id
                JOIN fc_relacion r ON r.fc_factura_id=f.id
                JOIN cat_sat_tipo_relacion t ON t.id=r.cat_sat_tipo_relacion_id AND t.codigo='04'
                WHERE UPPER(f.folio_fiscal)=? AND suc.org_empresa_id=? AND f.status='activo' AND r.status='activo' AND UPPER(f.etapa)='TIMBRADO'
                AND EXISTS(SELECT 1 FROM fc_cfdi_sellado s WHERE s.fc_factura_id=f.id AND UPPER(s.uuid)=UPPER(f.folio_fiscal))
                AND (EXISTS(SELECT 1 FROM fc_factura_relacionada fr WHERE fr.fc_relacion_id=r.id AND fr.fc_factura_id=? AND fr.status='activo')
                  OR EXISTS(SELECT 1 FROM fc_uuid_fc e JOIN fc_uuid u ON u.id=e.fc_uuid_id
                            WHERE e.fc_relacion_id=r.id AND UPPER(u.uuid)=? AND e.status='activo' AND u.status='activo'))".$lock,
                [$sustituto, $factura['org_empresa_id'], $facturaId, $original])->fetchColumn();
            if (!$relacionada) {
                throw new RuntimeException('Captura el UUID de una factura sustituta timbrada del mismo emisor con relación 04 al CFDI original.', 422);
            }
        } elseif ($uuid !== '') {
            throw new RuntimeException('El UUID sustituto corresponde exclusivamente al motivo 01.', 422);
        }
        return ['uuid_original'=>$original, 'uuid_sustitucion'=>$sustituto, 'motivo_id'=>$motivoId,
            'motivo_codigo'=>$motivo['codigo'], 'motivo_descripcion'=>$motivo['descripcion']];
    }

    public function exigir_cancelacion(int $facturaId, int $motivoId, ?string $uuid, ?string $uuidOriginal = null): void
    {
        if (!$this->requiere_revision($facturaId, $this->link->inTransaction())) {
            return;
        }
        $actual = $this->captura($facturaId, $motivoId, $uuid);
        $solicitud = $this->ultima($facturaId, $this->link->inTransaction());
        if (($solicitud['estado'] ?? null) !== 'aprobada') {
            throw new RuntimeException('La corrección fiscal requiere una revisión documental aprobada antes de cancelar.', 409);
        }
        $revisado = self::datos($solicitud);
        $factura = (new _prefactura_validacion_documento($this->link))->factura($facturaId, $this->link->inTransaction());
        if ($revisado !== $actual || ($uuidOriginal !== null && self::uuid($uuidOriginal) !== $revisado['uuid_original'])
            || !hash_equals($solicitud['huella_factura'], $factura['huella'])) {
            throw new RuntimeException('La factura, el motivo o el UUID sustituto cambiaron. Envía la corrección a una nueva revisión.', 409);
        }
    }

    public static function datos(array $solicitud): array
    {
        $datos = json_decode($solicitud['snapshot'], true, 64, JSON_THROW_ON_ERROR)['correccion_fiscal'];
        unset($datos['justificacion']);
        return $datos;
    }

    private static function uuid(string $valor): ?string
    {
        $valor = strtoupper(trim($valor));
        return preg_match('/\A[0-9A-F]{8}-(?:[0-9A-F]{4}-){3}[0-9A-F]{12}\z/', $valor) ? $valor : null;
    }
}
