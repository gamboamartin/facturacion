<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use gamboamartin\errores\errores;
use PDO;
use RuntimeException;
use Throwable;

/** Evita eliminar hijos antes de descubrir el vínculo protegido de una factura. */
final class _prefactura_baja_factura
{
    public function __construct(private readonly PDO $link) {}

    public function ejecutar(int $facturaId, callable $eliminar): mixed
    {
        try {
            $q = $this->link->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
                AND TABLE_NAME='fc_prefactura_factura'");
            $engine = $q->fetchColumn();
        } catch (Throwable) {
            throw new _prefactura_baja_bloqueada('No se pudo verificar la trazabilidad antes de eliminar la factura.', 409);
        }
        // Sin la migración conserva también las excepciones de la operación nativa.
        if ($engine === false) {
            return $eliminar();
        }
        try {
            if (strcasecmp((string)$engine, 'InnoDB') !== 0) {
                throw new _prefactura_baja_bloqueada('La relación de prefactura requiere InnoDB para proteger la baja de factura.', 409);
            }
            $q = $this->link->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='fc_factura'");
            if (strcasecmp((string)$q->fetchColumn(), 'InnoDB') !== 0) {
                throw new _prefactura_baja_bloqueada('La factura requiere InnoDB para proteger su baja.', 409);
            }
            $propia = !$this->link->inTransaction();
            if ($propia && (int)$this->link->query('SELECT @@autocommit')->fetchColumn() !== 1) {
                throw new _prefactura_baja_bloqueada('La baja requiere una transacción controlada.', 409);
            }
            if ($propia && !$this->link->beginTransaction()) {
                throw new _prefactura_baja_bloqueada('No se pudo iniciar la protección de baja de factura.', 409);
            }
        } catch (_prefactura_baja_bloqueada $error) {
            throw $error;
        } catch (Throwable) {
            throw new _prefactura_baja_bloqueada('No se pudo preparar la protección de baja de factura.', 409);
        }
        $invocada = false;
        try {
            // Mantiene el mismo orden de bloqueo de la edición de partidas.
            (new _prefactura_validacion($this->link))->bloquear_operacion_documento();
            // La vinculación toma el mismo bloqueo: no puede aparecer entre la revisión y la baja.
            $q = $this->link->prepare('SELECT id FROM fc_factura WHERE id=? FOR UPDATE');
            if (!$q || !$q->execute([$facturaId])) {
                throw new _prefactura_baja_bloqueada('No se pudo proteger la factura antes de eliminarla.', 409);
            }
            $q->fetchColumn();
            $q = $this->link->prepare('SELECT id FROM fc_prefactura_factura WHERE factura_id=? FOR UPDATE');
            if (!$q || !$q->execute([$facturaId])) {
                throw new _prefactura_baja_bloqueada('No se pudo comprobar el vínculo de prefactura.', 409);
            }
            if ($q->fetchColumn() !== false) {
                throw new _prefactura_baja_bloqueada('La factura está vinculada a una prefactura y debe conservarse para mantener su trazabilidad. No se eliminó ningún dato.', 409);
            }
            $invocada = true;
            $resultado = $eliminar();
            if ($propia) {
                if (errores::$error) {
                    $this->link->rollBack();
                } elseif (!$this->link->commit()) {
                    throw new _prefactura_baja_bloqueada('No se pudo confirmar la baja de factura.', 409);
                }
            }
            return $resultado;
        } catch (Throwable $error) {
            if ($propia && $this->link->inTransaction()) {
                $this->link->rollBack();
            }
            if (!$invocada && !$error instanceof _prefactura_baja_bloqueada) {
                throw new _prefactura_baja_bloqueada('No se pudo verificar el vínculo antes de eliminar la factura.', 409);
            }
            throw $error;
        }
    }
}

/** Solo errores de la guardia; no sustituye excepciones de la operación nativa. */
final class _prefactura_baja_bloqueada extends RuntimeException {}
