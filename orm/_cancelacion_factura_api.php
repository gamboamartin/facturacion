<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use DomainException;
use PDO;
use PDOException;
use RuntimeException;
use Throwable;

final class _cancelacion_factura_api
{
    private const UUID = '[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}';

    public function __construct(private readonly PDO $link, private readonly _pac_cancelacion_factura_api $pac)
    {
    }

    public function solicita(int $factura_id, array $datos, int $usuario_id, int $grupo_id): array
    {
        $this->exige_permiso($grupo_id, 'cancela_bd');
        [$motivo, $uuid, $sustituto] = self::valida_datos($datos);

        $this->link->beginTransaction();
        try {
            $factura = $this->factura($factura_id, true);
            if ($factura === false || $factura['es_plantilla'] === 'activo') {
                throw new DomainException('Factura no encontrada', 404);
            }
            if ($uuid !== strtolower((string)$factura['uuid'])) {
                throw new DomainException('El UUID no corresponde a la factura', 409);
            }

            $operacion = $this->sql('SELECT * FROM fc_cancelacion_api WHERE fc_factura_id = ? AND uuid = ?',
                [$factura_id, $uuid])->fetch(PDO::FETCH_ASSOC);
            if ($operacion !== false) {
                if ($operacion['motivo'] !== $motivo || $operacion['uuid_sustitucion'] !== $sustituto) {
                    throw new DomainException('Ya existe una operación de cancelación con otros datos para este UUID', 409);
                }
                $this->link->commit();
                return [self::http_post($operacion), self::resultado($operacion)];
            }

            $this->exige_factura_timbrada($factura, $uuid);
            if ($sustituto !== null) {
                $this->exige_sustituto($factura, $sustituto);
            }
            $motivo_id = $this->sql("SELECT id FROM cat_sat_motivo_cancelacion
                WHERE codigo = ? AND status = 'activo' LIMIT 1", [$motivo])->fetchColumn();
            if ($motivo_id === false) {
                throw new DomainException('El motivo de cancelación no está activo', 422);
            }

            $this->pac->accion_confirmada();
            $csd = $this->pac->certificado($factura);
            $id = 'CAN-' . bin2hex(random_bytes(16));
            $this->sql("INSERT INTO fc_cancelacion_api
                (id, fc_factura_id, adm_usuario_id, uuid, motivo_id, motivo, uuid_sustitucion, estado)
                VALUES (?, ?, ?, ?, ?, ?, ?, 'ENVIANDO')",
                [$id, $factura_id, $usuario_id, $uuid, $motivo_id, $motivo, $sustituto]);
            $this->link->commit();
        } catch (Throwable $error) {
            $this->revierte();
            throw $error;
        }

        // La reserva se confirma antes del PAC. Un corte o timeout jamás autoriza reenvío.
        $operacion = ['id' => $id, 'uuid' => $uuid, 'motivo' => $motivo, 'uuid_sustitucion' => $sustituto];
        $acuse = null;
        try {
            $acuse = $this->pac->enviar($operacion, $factura, $csd);
            $estado = 'PENDIENTE';
        } catch (Throwable) {
            error_log('Facturación: envío de cancelación por verificar ' . $id);
            $estado = 'POR_VERIFICAR';
        }

        $this->sql("UPDATE fc_cancelacion_api SET estado = ?, acuse = ? WHERE id = ? AND estado = 'ENVIANDO'",
            [$estado, $acuse, $id]);
        $guardada = $this->operacion($id);
        return [self::http_post($guardada), self::resultado($guardada)];
    }

    public function consulta(string $id, int $grupo_id): array
    {
        $this->exige_permiso($grupo_id, 'verifica_cancelacion');
        $operacion = $this->operacion($id);
        $claim = $this->sql("UPDATE fc_cancelacion_api SET consultada_en = NOW(),
            estado = IF(estado = 'ENVIANDO', 'POR_VERIFICAR', estado) WHERE id = ?
            AND (estado IN ('PENDIENTE', 'POR_VERIFICAR')
                OR (estado = 'ENVIANDO' AND fecha_alta < NOW() - INTERVAL 2 MINUTE))
            AND (consultada_en IS NULL OR consultada_en < NOW() - INTERVAL 10 SECOND)", [$id]);
        if ($claim->rowCount() === 0) {
            return [200, self::resultado($operacion)];
        }

        $factura = $this->factura((int)$operacion['fc_factura_id']);
        if ($factura === false || strtolower((string)$factura['uuid']) !== $operacion['uuid']) {
            throw new DomainException('La factura ya no tiene el UUID de esta operación', 409);
        }

        try {
            $estado = $this->pac->estado_sat($operacion, $factura);
        } catch (Throwable) {
            error_log('Facturación: consulta de cancelación por verificar ' . $id);
            return [200, self::resultado($this->operacion($id)) + ['consulta_disponible' => false]];
        }

        if ($estado !== null) {
            $this->confirma_estado($operacion, $estado);
        }
        return [200, self::resultado($this->operacion($id))];
    }

    /** La UI llama este método bajo el mismo bloqueo que protege el envío de la API. */
    public static function existe_envio_api(PDO $link, int $factura_id): bool
    {
        try {
            $q = $link->prepare("SELECT 1 FROM fc_cancelacion_api
                WHERE fc_factura_id = ? AND estado <> 'RECHAZADA' LIMIT 1 FOR UPDATE");
            if (!$q || !$q->execute([$factura_id])) {
                $detalle = $q ? $q->errorInfo() : $link->errorInfo();
                if (($detalle[1] ?? null) === 1146) {
                    return false;
                }
                throw new RuntimeException('No se pudo verificar la operación API');
            }
            return $q->fetchColumn() !== false;
        } catch (PDOException $error) {
            // Instalaciones donde aún no se despliega esta API conservan el flujo anterior.
            if (($error->errorInfo[1] ?? null) === 1146) {
                return false;
            }
            throw $error;
        }
    }

    private function confirma_estado(array $operacion, string $estado): void
    {
        $this->link->beginTransaction();
        try {
            $factura = $this->factura((int)$operacion['fc_factura_id'], true);
            if ($factura === false || strtolower((string)$factura['uuid']) !== $operacion['uuid']) {
                throw new DomainException('La factura ya no tiene el UUID de esta operación', 409);
            }
            $actual = $this->operacion($operacion['id'], true);
            if (!in_array($actual['estado'], ['CANCELADA', 'RECHAZADA'], true)) {
                if ($estado === 'CANCELADA') {
                    $this->pac->registra_cancelacion($actual, $factura);
                }
                $this->sql('UPDATE fc_cancelacion_api SET estado = ? WHERE id = ?', [$estado, $operacion['id']]);
            }
            $this->link->commit();
        } catch (Throwable $error) {
            $this->revierte();
            throw $error;
        }
    }

    private function factura(int $id, bool $bloquea = false): array|false
    {
        // Primero se bloquea solo la factura, sin bloquear catálogos ni otras facturas.
        if ($bloquea) {
            $this->sql('SELECT id FROM fc_factura WHERE id = ? FOR UPDATE', [$id])->fetchColumn();
        }
        return $this->sql("SELECT f.id, f.fc_csd_id, f.folio_fiscal AS uuid, f.etapa, f.status, f.es_plantilla,
                CAST(f.total AS CHAR) AS total, e.id AS emisor_id, e.rfc AS emisor, r.rfc AS receptor
            FROM fc_factura f JOIN fc_csd c ON c.id = f.fc_csd_id
            JOIN org_sucursal o ON o.id = c.org_sucursal_id JOIN org_empresa e ON e.id = o.org_empresa_id
            JOIN com_sucursal s ON s.id = f.com_sucursal_id JOIN com_cliente r ON r.id = s.com_cliente_id
            WHERE f.id = ?", [$id])->fetch(PDO::FETCH_ASSOC);
    }

    private function exige_factura_timbrada(array $factura, string $uuid): void
    {
        if ($factura['etapa'] !== 'TIMBRADO' || $factura['status'] !== 'activo') {
            throw new DomainException('La factura debe estar activa y timbrada, sin cancelación previa', 409);
        }
        if (!$this->sql('SELECT 1 FROM fc_cfdi_sellado WHERE fc_factura_id = ? AND uuid = ? LIMIT 1',
            [$factura['id'], $uuid])->fetchColumn()) {
            throw new DomainException('El UUID no coincide con el timbre registrado', 409);
        }
        if ($this->sql('SELECT 1 FROM fc_cancelacion WHERE fc_factura_id = ? LIMIT 1 FOR UPDATE',
            [$factura['id']])->fetchColumn()) {
            throw new DomainException('La factura ya tiene una solicitud de cancelación', 409);
        }
    }

    private function exige_sustituto(array $factura, string $sustituto): void
    {
        $valido = $this->sql("SELECT 1 FROM fc_factura f
            JOIN fc_csd c ON c.id = f.fc_csd_id JOIN org_sucursal o ON o.id = c.org_sucursal_id
            JOIN fc_cfdi_sellado sello ON sello.fc_factura_id = f.id AND sello.uuid = f.folio_fiscal
            JOIN fc_relacion rel ON rel.fc_factura_id = f.id AND rel.status = 'activo'
            JOIN cat_sat_tipo_relacion t ON t.id = rel.cat_sat_tipo_relacion_id AND t.codigo = '04'
            JOIN fc_factura_relacionada fr ON fr.fc_relacion_id = rel.id AND fr.status = 'activo'
            WHERE f.folio_fiscal = ? AND o.org_empresa_id = ? AND fr.fc_factura_id = ?
              AND f.status = 'activo' AND f.etapa = 'TIMBRADO'
              AND COALESCE(f.es_plantilla, 'inactivo') <> 'activo' LIMIT 1",
            [$sustituto, $factura['emisor_id'], $factura['id']])->fetchColumn();
        if (!$valido) {
            throw new DomainException('El sustituto debe ser un CFDI timbrado del mismo emisor con relación 04 a esta factura', 422);
        }
    }

    private function exige_permiso(int $grupo_id, string $accion): void
    {
        if (!(new _permiso_accion_api($this->link))->permite($grupo_id, 'fc_factura', $accion)) {
            throw new DomainException('Sin permiso para esta acción de cancelación', 403);
        }
    }

    private function operacion(string $id, bool $bloquea = false): array
    {
        $q = $this->sql('SELECT * FROM fc_cancelacion_api WHERE id = ?' . ($bloquea ? ' FOR UPDATE' : ''), [$id]);
        $registro = $q->fetch(PDO::FETCH_ASSOC);
        if ($registro === false) {
            throw new DomainException('Operación no encontrada', 404);
        }
        return $registro;
    }

    private function sql(string $sql, array $params): \PDOStatement
    {
        $q = $this->link->prepare($sql);
        $q->execute($params);
        return $q;
    }

    private function revierte(): void
    {
        if ($this->link->inTransaction()) {
            $this->link->rollBack();
        }
    }

    private static function http_post(array $operacion): int
    {
        return in_array($operacion['estado'], ['CANCELADA', 'RECHAZADA'], true) ? 200 : 202;
    }

    private static function resultado(array $operacion): array
    {
        $estado = $operacion['estado'];
        $mensaje = match ($estado) {
            'CANCELADA' => 'Cancelación confirmada por el SAT',
            'RECHAZADA' => 'El SAT reportó que se rechazó la cancelación',
            'PENDIENTE' => 'Solicitud enviada al PAC',
            'ENVIANDO' => 'La solicitud está en proceso de envío',
            default => 'El envío está por verificar. Consulte la operación antes de volver a solicitarlo',
        };
        return ['exito' => true, 'operacion_id' => $operacion['id'],
            'estado' => $estado === 'ENVIANDO' ? 'PENDIENTE' : $estado, 'mensaje' => $mensaje];
    }

    private static function valida_datos(array $datos): array
    {
        $motivo = $datos['motivo'] ?? null;
        if (($datos['version'] ?? null) !== 'v1' || !in_array($motivo, ['01', '02', '03', '04'], true)) {
            throw new DomainException('Indique la versión v1 y un motivo de cancelación válido', 422);
        }
        $uuid = self::uuid($datos['uuid'] ?? null);
        $sustituto = self::uuid($datos['uuid_sustitucion'] ?? null);
        if ($uuid === null || ($motivo === '01' && ($sustituto === null || $uuid === $sustituto))
            || ($motivo !== '01' && ($datos['uuid_sustitucion'] ?? null) !== null)) {
            throw new DomainException('Indique el UUID de la factura y, solo para el motivo 01, un UUID sustituto distinto', 422);
        }
        return [$motivo, $uuid, $sustituto];
    }

    private static function uuid(mixed $valor): ?string
    {
        return is_string($valor) && preg_match('/\A' . self::UUID . '\z/i', $valor) === 1 ? strtolower($valor) : null;
    }
}
