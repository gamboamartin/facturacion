<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use gamboamartin\errores\errores;
use PDO;
use PDOException;
use RuntimeException;
use Throwable;

/** Conserva la factura descartada para que su folio siga ocupado. */
final class _emision_descarte_api
{
    public const OPERACION = 'descartar';

    public function __construct(private readonly PDO $link)
    {
    }

    /** El llamador bloqueó el borrador, revalidó su versión y reservó la auditoría. */
    public function descarta(int $id): array
    {
        if (!$this->link->inTransaction()) {
            throw new RuntimeException('El descarte requiere una transacción activa.');
        }
        $this->exige_no_descartada($id, true);
        $factura = $this->sql("SELECT serie,folio FROM fc_factura WHERE id=? AND status='activo'
            AND etapa='ALTA' AND COALESCE(es_plantilla,'inactivo')<>'activo'
            AND UPPER(TRIM(COALESCE(folio_fiscal,''))) IN ('','SIN UUID') FOR UPDATE", [$id])->fetch(PDO::FETCH_ASSOC);
        if (!$factura || trim((string)$factura['folio']) === '') {
            throw new _cliente_error_api('Solo se puede descartar un borrador con folio asignado.', 409,
                'BORRADOR_NO_EDITABLE');
        }
        if ($this->sql('SELECT 1 FROM fc_cfdi_sellado WHERE fc_factura_id=? LIMIT 1 LOCK IN SHARE MODE', [$id])->fetchColumn() !== false) {
            throw new _cliente_error_api('La factura tiene evidencia fiscal registrada.', 409, 'BORRADOR_CON_TIMBRE');
        }
        if ($this->vinculada($id)) {
            throw new _cliente_error_api('El borrador está vinculado a una prefactura. Conserva su trazabilidad.',
                409, 'BORRADOR_VINCULADO');
        }
        $q = $this->sql("UPDATE fc_factura SET status='inactivo' WHERE id=? AND status='activo'", [$id]);
        if ($q->rowCount() !== 1) {
            throw new RuntimeException('No se pudo confirmar el descarte del borrador.');
        }
        return ['exito'=>true,'id'=>$id,'descartado'=>true,'estado'=>'DESCARTADO','status'=>'inactivo',
            'serie'=>$factura['serie'],'folio'=>$factura['folio'],'folio_reservado'=>true];
    }

    public function descartada(int $id, bool $bloquea = false): bool
    {
        try {
            return $this->sql('SELECT 1 FROM fc_emision_operacion_api WHERE factura_id=? AND operacion=?
                AND http_estado=200 LIMIT 1' . ($bloquea ? ' LOCK IN SHARE MODE' : ''),
                [$id,self::OPERACION])->fetchColumn() !== false;
        } catch (PDOException $error) {
            if ((int)($error->errorInfo[1] ?? 0) === 1146) {
                return false;
            }
            throw $error;
        }
    }

    public function exige_no_descartada(int $id, bool $bloquea = false): void
    {
        if ($this->descartada($id,$bloquea)) {
            throw new _cliente_error_api('El borrador fue descartado. Conserva su folio y su trazabilidad.',409,
                'BORRADOR_DESCARTADO');
        }
    }

    /** Serializa la mutación nativa con el mismo bloqueo de fila que usa el descarte REST. */
    public function protege_mutacion(int $id, callable $mutacion): mixed
    {
        if (!$this->instalada()) {
            return $mutacion();
        }
        $propia = !$this->link->inTransaction();
        if ($propia && !$this->link->beginTransaction()) {
            throw new RuntimeException('No se pudo bloquear la factura para modificarla.');
        }
        try {
            $this->sql('SELECT id FROM fc_factura WHERE id=? FOR UPDATE',[$id])->fetchColumn();
            $this->exige_no_descartada($id,true);
            $resultado = $mutacion();
            if ($propia) {
                if (errores::$error) {
                    $this->link->rollBack();
                } elseif (!$this->link->commit()) {
                    throw new RuntimeException('No se pudo confirmar la modificación de la factura.');
                }
            }
            return $resultado;
        } catch (Throwable $error) {
            if ($propia && $this->link->inTransaction()) {
                $this->link->rollBack();
            }
            throw $error;
        }
    }

    public function instalada(): bool
    {
        return $this->tabla('fc_emision_operacion_api');
    }

    public function protege_baja_masiva(callable $baja): array
    {
        if (!$this->instalada()) {
            return $baja();
        }
        return $this->cerrojo_baja_masiva(function () use ($baja): array {
            if ($this->sql('SELECT 1 FROM fc_emision_operacion_api WHERE operacion=? AND http_estado=200
                LIMIT 1 LOCK IN SHARE MODE',[self::OPERACION])->fetchColumn() !== false) {
                throw new _cliente_error_api('La baja masiva está bloqueada para preservar folios descartados.',409,
                    'FOLIOS_DESCARTADOS_RESERVADOS');
            }
            return $baja();
        });
    }

    /** Mantiene el descarte y su auditoría fuera de una baja masiva simultánea. */
    public function cerrojo_baja_masiva(callable $operacion): array
    {
        $base = $this->sql('SELECT DATABASE()',[])->fetchColumn();
        if (!is_string($base) || $base === '') {
            throw new RuntimeException('No se pudo identificar la reserva de folios.');
        }
        $clave = 'fc_descarte_' . substr(hash('sha256',$base),0,52);
        if ((int)$this->sql('SELECT GET_LOCK(?,0)',[$clave])->fetchColumn() !== 1) {
            throw new _cliente_error_api('Se está actualizando la reserva de folios. Reintenta.',409,'FOLIOS_EN_PROCESO');
        }
        try {
            return $operacion();
        } finally {
            $this->sql('SELECT RELEASE_LOCK(?)',[$clave])->fetchColumn();
        }
    }

    public function activa_disponibles(): void
    {
        $this->sql("UPDATE fc_factura f SET f.status='activo' WHERE NOT EXISTS (
            SELECT 1 FROM fc_emision_operacion_api a
            WHERE a.factura_id=f.id AND a.operacion=? AND a.http_estado=200)",[self::OPERACION]);
    }

    private function vinculada(int $id): bool
    {
        return $this->tabla('fc_prefactura_factura') && $this->sql(
            'SELECT id FROM fc_prefactura_factura WHERE factura_id=? LIMIT 1 LOCK IN SHARE MODE',[$id]
        )->fetchColumn() !== false;
    }

    private function tabla(string $nombre): bool
    {
        return $this->sql('SELECT 1 FROM information_schema.TABLES
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$nombre])->fetchColumn() !== false;
    }

    private function sql(string $comando, array $parametros): \PDOStatement
    {
        $q = $this->link->prepare($comando);
        if (!$q || !$q->execute($parametros)) {
            throw new RuntimeException('No se pudo verificar la reserva del folio.');
        }
        return $q;
    }
}
