<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use PDO;
use RuntimeException;

/** Mantiene el documento aprobado estable hasta preparar el XML, nunca durante la llamada al PAC. */
final class _prefactura_validacion_guardia
{
    private bool $transaccionPropia = false;
    private ?int $facturaId = null;

    public function __construct(private readonly PDO $link, private readonly int $usuarioId = 0)
    {
    }

    public function iniciar(int $facturaId): void
    {
        if (!_prefactura_validacion::disponible($this->link)) {
            return;
        }
        if ($this->link->inTransaction()) {
            throw new RuntimeException('La validación de emisión requiere una conexión sin transacciones pendientes.');
        }
        $this->link->beginTransaction();
        $this->transaccionPropia = true;
        $this->facturaId = $facturaId;
        try {
            $restrictiva = (new _prefactura_validacion($this->link, $this->usuarioId))->exigir_emision($facturaId);
            if (!$restrictiva) {
                // La política vigente al iniciar esta operación no exige aprobación.
                $this->link->commit();
                $this->transaccionPropia = false;
            }
        } catch (\Throwable $error) {
            $this->cancelar();
            throw $error;
        }
    }

    public function confirmar(int $facturaId): void
    {
        if (!$this->transaccionPropia) {
            return;
        }
        if ($this->facturaId !== $facturaId || !$this->link->inTransaction()) {
            throw new RuntimeException('Se perdió la protección del documento aprobado. Vuelve a intentar la emisión.');
        }
        (new _prefactura_validacion($this->link, $this->usuarioId))->exigir_emision($facturaId);
        $this->link->commit();
        $this->transaccionPropia = false;
    }

    public function cancelar(): void
    {
        if ($this->transaccionPropia && $this->link->inTransaction()) {
            $this->link->rollBack();
        }
        $this->transaccionPropia = false;
        $this->facturaId = null;
    }
}
