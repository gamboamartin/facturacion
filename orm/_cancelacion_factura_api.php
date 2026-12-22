<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use Closure;
use DomainException;
use PDO;
use PDOException;
use RuntimeException;
use Throwable;

final class _cancelacion_factura_api
{
    private const UUID = '[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}';

    public function __construct(
        private readonly PDO $link,
        private readonly _pac_cancelacion_factura_api $pac,
        private readonly _tipo_cfdi_api $tipo = _tipo_cfdi_api::Factura
    ) {
    }

    public function solicita(int $factura_id, array $datos, int $usuario_id, int $grupo_id): array
    {
        $this->exige_permiso($grupo_id, 'cancela_bd');
        $solicitud = self::valida_datos($datos);
        return $this->solicita_operacion($factura_id, $solicitud, $usuario_id, $grupo_id);
    }

    public function solicita_confirmada(int $id, array $datos, int $usuario, int $grupo, ?string $ifMatch,
        ?string $clave, ?Closure $sesion = null, ?string $correlacion = null): array
    {
        if ($this->tipo !== _tipo_cfdi_api::Factura) {
            throw new DomainException('La confirmación aplica a facturas.', 404);
        }
        $this->autoriza_confirmacion($grupo, $sesion);
        $referencia = $datos['referencia_confirmacion'] ?? null;
        if (array_diff(array_keys($datos), ['version', 'motivo', 'uuid', 'uuid_sustitucion', 'confirmar',
                'referencia_confirmacion']) !== []
            || ($datos['confirmar'] ?? null) !== true || !is_string($referencia)
            || preg_match('/\A[a-f0-9]{64}\z/D', $referencia) !== 1) {
            throw new _cliente_error_api('Confirma la cancelación con la referencia revisada.', 422,
                'CONFIRMACION_REQUERIDA');
        }
        $version = _emision_borrador_api::versionSolicitada($id, $ifMatch);
        $digest = _emision_borrador_api::clave($clave);
        if ($correlacion !== null && preg_match('/\A[A-Za-z0-9_.:-]{1,120}\z/D', $correlacion) !== 1) {
            throw new _cliente_error_api('El encabezado X-Correlation-ID no es válido.', 400, 'CORRELACION_INVALIDA');
        }
        $solicitud = self::valida_datos($datos);
        $huella = _emision_cancelacion_confirmacion_api::huella(['cancelacion/v1', $id, $solicitud, $version, $referencia]);
        $confirmacion = ['version' => $version, 'referencia' => $referencia, 'clave' => $digest, 'huella' => $huella,
            'correlacion' => $correlacion];
        try {
            return $this->solicita_operacion($id, $solicitud, $usuario, $grupo, $confirmacion, $sesion);
        } catch (PDOException $error) {
            if (($error->errorInfo[1] ?? null) === 1146) {
                throw new _cliente_error_api('Falta completar la instalación de la cancelación confirmada.', 503,
                    'CANCELACION_NO_DISPONIBLE');
            }
            throw $error;
        }
    }

    private function autoriza_confirmacion(int $grupo, ?Closure $sesion): void
    {
        if ($sesion !== null) {
            $sesion();
        }
        $this->exige_permiso($grupo, 'lista');
        $this->exige_permiso($grupo, 'cancela_bd');
    }

    private function solicita_operacion(int $factura_id, array $solicitud, int $usuario_id, int $grupo_id,
        ?array $confirmacion = null, ?Closure $sesion = null): array
    {
        [$motivo, $uuid, $sustituto] = $solicitud;
        $claves = $confirmacion === null ? null : new _emision_cancelacion_clave_api($this->link);
        $evento = null;

        $this->link->beginTransaction();
        try {
            $vinculada = null;
            if ($confirmacion !== null) {
                [$evento, $vinculada] = $claves->reserva($factura_id, $usuario_id, $grupo_id, $confirmacion['clave'],
                    $confirmacion['huella'], $confirmacion['version'], $confirmacion['correlacion']);
            }
            $factura = $this->factura($factura_id, true, $confirmacion !== null);
            if ($factura === false || $factura['es_plantilla'] === 'activo') {
                throw new DomainException('Factura no encontrada', 404);
            }
            if ($uuid !== strtolower((string)$factura['uuid'])) {
                throw new DomainException('El UUID no corresponde a la factura', 409);
            }

            if ($confirmacion !== null) {
                $this->autoriza_confirmacion($grupo_id, $sesion);
                if ($vinculada !== null) {
                    $operacion = $this->operacion($vinculada);
                    if ((int)$operacion['fc_factura_id'] !== $factura_id || $operacion['uuid'] !== $uuid) {
                        throw new RuntimeException('La cancelación no corresponde a la factura revisada.');
                    }
                    $this->link->commit();
                    return [self::http_post($operacion), self::resultado($operacion, true)];
                }
                (new _emision_cancelacion_confirmacion_api($this->link))->verifica($factura, $motivo, $sustituto,
                    $usuario_id, $grupo_id, $confirmacion['version'], $confirmacion['referencia']);
            }

            $operacion = $this->operacion_por_documento($factura_id, $uuid);
            if ($operacion !== false) {
                if ($operacion['motivo'] !== $motivo || $operacion['uuid_sustitucion'] !== $sustituto) {
                    throw new DomainException('Ya existe una operación de cancelación con otros datos para este UUID', 409);
                }
                if ($claves !== null) {
                    $claves->vincula($evento, $operacion['id'], self::http_post($operacion), $motivo);
                }
                $this->link->commit();
                return [self::http_post($operacion), self::resultado($operacion, $confirmacion !== null)];
            }

            $this->exige_factura_timbrada($factura, $uuid, $confirmacion !== null);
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
            $id = $this->tipo->prefijo_operacion() . bin2hex(random_bytes(16));
            $this->reserva($id, $factura_id, $usuario_id, $uuid, (int)$motivo_id, $motivo, $sustituto);
            if ($claves !== null) {
                $claves->vincula($evento, $id, 202, $motivo);
            }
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

        $tabla = $this->tabla_operaciones();
        $this->sql("UPDATE $tabla SET estado = ?, acuse = ? WHERE id = ? AND estado = 'ENVIANDO'",
            [$estado, $acuse, $id]);
        $guardada = $this->operacion($id);
        return [self::http_post($guardada), self::resultado($guardada, $confirmacion !== null)];
    }

    public function consulta(string $id, int $grupo_id, bool $confirmada = false, ?\Closure $revalida = null): array
    {
        $autoriza = function () use ($grupo_id,$confirmada,$revalida): void {
            if ($revalida !== null) {
                $revalida();
                if ($this->link->inTransaction()) {
                    $acciones = (new _permiso_accion_api($this->link))->efectivos($grupo_id,true)[$this->tipo->value] ?? [];
                    if (!isset($acciones['verifica_cancelacion']) || ($confirmada && !isset($acciones['lista']))) {
                        throw new DomainException('Sin permiso para esta acción de cancelación',403);
                    }
                    return;
                }
            }
            if ($confirmada) {
                $this->exige_permiso($grupo_id, 'lista');
            }
            $this->exige_permiso($grupo_id, 'verifica_cancelacion');
        };
        $autoriza();
        $operacion = $this->operacion($id);
        $tabla = $this->tabla_operaciones();
        if ($revalida !== null) {
            $this->link->beginTransaction();
        }
        try {
            if ($revalida !== null) {
                $autoriza();
            }
            $claim = $this->sql("UPDATE $tabla SET consultada_en = NOW(),
                estado = IF(estado = 'ENVIANDO', 'POR_VERIFICAR', estado) WHERE id = ?
                AND (estado IN ('PENDIENTE', 'POR_VERIFICAR')
                    OR (estado = 'ENVIANDO' AND fecha_alta < NOW() - INTERVAL 2 MINUTE))
                AND (consultada_en IS NULL OR consultada_en < NOW() - INTERVAL 10 SECOND)", [$id]);
            if ($revalida !== null) {
                $this->link->commit();
            }
        } catch (Throwable $error) {
            $this->revierte();
            throw $error;
        }
        if ($claim->rowCount() === 0) {
            return [200, self::resultado($operacion, $confirmada)];
        }

        $factura = $this->factura((int)$operacion['fc_factura_id']);
        if ($factura === false || strtolower((string)$factura['uuid']) !== $operacion['uuid']) {
            throw new DomainException('La factura ya no tiene el UUID de esta operación', 409);
        }

        if ($revalida !== null) {
            $autoriza();
        }
        try {
            $estado = $this->pac->estado_sat($operacion, $factura);
        } catch (Throwable) {
            error_log('Facturación: consulta de cancelación por verificar ' . $id);
            return [200, self::resultado($this->operacion($id), $confirmada) + ['consulta_disponible' => false]];
        }

        if ($estado !== null) {
            $this->confirma_estado($operacion, $estado, $revalida === null ? null : $autoriza);
        }
        return [200, self::resultado($this->operacion($id), $confirmada)];
    }

    /** La UI llama este método bajo el mismo bloqueo que protege el envío de la API. */
    public static function existe_envio_api(PDO $link, int $documento_id, _tipo_cfdi_api $tipo): bool
    {
        try {
            if ($tipo === _tipo_cfdi_api::Factura) {
                $sql = "SELECT 1 FROM fc_cancelacion_api WHERE fc_factura_id = ?";
                $parametros = [$documento_id];
            } else {
                $sql = "SELECT 1 FROM fc_cancelacion_documento_api WHERE documento_id = ? AND seccion = ?";
                $parametros = [$documento_id, $tipo->value];
            }
            $q = $link->prepare($sql . " AND estado <> 'RECHAZADA' LIMIT 1 FOR UPDATE");
            if (!$q || !$q->execute($parametros)) {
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

    private function confirma_estado(array $operacion, string $estado, ?\Closure $autoriza = null): void
    {
        $this->link->beginTransaction();
        try {
            if ($autoriza !== null) {
                $autoriza();
            }
            $factura = $this->factura((int)$operacion['fc_factura_id'], true);
            if ($factura === false || strtolower((string)$factura['uuid']) !== $operacion['uuid']) {
                throw new DomainException('La factura ya no tiene el UUID de esta operación', 409);
            }
            $actual = $this->operacion($operacion['id'], true);
            if (!in_array($actual['estado'], ['CANCELADA', 'RECHAZADA'], true)) {
                if ($estado === 'CANCELADA') {
                    $this->pac->registra_cancelacion($actual, $factura);
                }
                $tabla = $this->tabla_operaciones();
                $this->sql("UPDATE $tabla SET estado = ? WHERE id = ?", [$estado, $operacion['id']]);
            }
            $this->link->commit();
        } catch (Throwable $error) {
            $this->revierte();
            throw $error;
        }
    }

    private function factura(int $id, bool $bloquea = false, bool $confirmada = false): array|false
    {
        // Primero se bloquea solo la factura, sin bloquear catálogos ni otras facturas.
        $tabla = $this->tipo->value;
        if ($bloquea) {
            $this->sql("SELECT id FROM $tabla WHERE id = ? FOR UPDATE", [$id])->fetchColumn();
        }
        $visible = $confirmada ? 'f.serie,f.folio,r.razon_social AS receptor_razon_social,' : '';
        return $this->sql("SELECT f.id, f.fc_csd_id, f.folio_fiscal AS uuid, f.etapa, f.status, f.es_plantilla,
                $visible CAST(f.total AS CHAR) AS total, e.id AS emisor_id, e.rfc AS emisor, r.rfc AS receptor
            FROM $tabla f JOIN fc_csd c ON c.id = f.fc_csd_id
            JOIN org_sucursal o ON o.id = c.org_sucursal_id JOIN org_empresa e ON e.id = o.org_empresa_id
            JOIN com_sucursal s ON s.id = f.com_sucursal_id JOIN com_cliente r ON r.id = s.com_cliente_id
            WHERE f.id = ?" . ($confirmada && $bloquea ? ' FOR SHARE' : ''), [$id])->fetch(PDO::FETCH_ASSOC);
    }

    private function exige_factura_timbrada(array $factura, string $uuid, bool $confirmada = false): void
    {
        if ($factura['etapa'] !== 'TIMBRADO' || $factura['status'] !== 'activo') {
            throw new DomainException('La factura debe estar activa y timbrada, sin cancelación previa', 409);
        }
        $llave = $this->tipo->value . '_id';
        $sello = $this->tipo->sello();
        $cancelacion = $this->tipo->cancelacion();
        if ($confirmada) {
            $sellos = $this->sql("SELECT uuid FROM $sello WHERE $llave = ? LIMIT 2 FOR SHARE",
                [$factura['id']])->fetchAll(PDO::FETCH_COLUMN);
            if (count($sellos) !== 1 || self::uuid($sellos[0]) !== $uuid) {
                throw new _cliente_error_api('El timbre no coincide de forma inequívoca con la factura.', 409,
                    'TIMBRE_INCONSISTENTE');
            }
        } elseif (!$this->sql("SELECT 1 FROM $sello WHERE $llave = ? AND uuid = ? LIMIT 1",
            [$factura['id'], $uuid])->fetchColumn()) {
            throw new DomainException('El UUID no coincide con el timbre registrado', 409);
        }
        if ($this->sql("SELECT 1 FROM $cancelacion WHERE $llave = ? LIMIT 1 FOR UPDATE",
            [$factura['id']])->fetchColumn()) {
            throw new DomainException('La factura ya tiene una solicitud de cancelación', 409);
        }
    }

    private function exige_sustituto(array $factura, string $sustituto): void
    {
        if (!(new _emision_sustitucion($this->link, $this->tipo))->timbrado_asociado($factura, $sustituto)) {
            throw new DomainException('El sustituto debe ser un CFDI timbrado del mismo emisor con relación 04 a esta factura', 422);
        }
    }

    private function exige_permiso(int $grupo_id, string $accion): void
    {
        if (!(new _permiso_accion_api($this->link))->permite($grupo_id, $this->tipo->value, $accion)) {
            throw new DomainException('Sin permiso para esta acción de cancelación', 403);
        }
    }

    private function tabla_operaciones(): string
    {
        return $this->tipo === _tipo_cfdi_api::Factura ? 'fc_cancelacion_api' : 'fc_cancelacion_documento_api';
    }

    private function operacion_por_documento(int $id, string $uuid): array|false
    {
        $q = $this->tipo === _tipo_cfdi_api::Factura
            ? $this->sql('SELECT * FROM fc_cancelacion_api WHERE fc_factura_id = ? AND uuid = ?', [$id, $uuid])
            : $this->sql('SELECT * FROM fc_cancelacion_documento_api WHERE seccion = ? AND documento_id = ? AND uuid = ?',
                [$this->tipo->value, $id, $uuid]);
        return $q->fetch(PDO::FETCH_ASSOC);
    }

    private function reserva(string $id, int $documento_id, int $usuario_id, string $uuid,
                             int $motivo_id, string $motivo, ?string $sustituto): void
    {
        if ($this->tipo === _tipo_cfdi_api::Factura) {
            $this->sql("INSERT INTO fc_cancelacion_api
                (id, fc_factura_id, adm_usuario_id, uuid, motivo_id, motivo, uuid_sustitucion, estado)
                VALUES (?, ?, ?, ?, ?, ?, ?, 'ENVIANDO')",
                [$id, $documento_id, $usuario_id, $uuid, $motivo_id, $motivo, $sustituto]);
            return;
        }
        $this->sql("INSERT INTO fc_cancelacion_documento_api
            (id, seccion, documento_id, adm_usuario_id, uuid, motivo_id, motivo, uuid_sustitucion, estado)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'ENVIANDO')",
            [$id, $this->tipo->value, $documento_id, $usuario_id, $uuid, $motivo_id, $motivo, $sustituto]);
    }

    private function operacion(string $id, bool $bloquea = false): array
    {
        $tabla = $this->tabla_operaciones();
        $filtro = $this->tipo === _tipo_cfdi_api::Factura ? '' : ' AND seccion = ?';
        $columnas = $this->tipo === _tipo_cfdi_api::Factura ? '*' : '*, documento_id AS fc_factura_id';
        $parametros = $this->tipo === _tipo_cfdi_api::Factura ? [$id] : [$id, $this->tipo->value];
        $q = $this->sql("SELECT $columnas FROM $tabla WHERE id = ?" . $filtro
            . ($bloquea ? ' FOR UPDATE' : ''), $parametros);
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

    private static function resultado(array $operacion, bool $confirmada = false): array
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
            'estado' => !$confirmada && $estado === 'ENVIANDO' ? 'PENDIENTE' : $estado, 'mensaje' => $mensaje];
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
