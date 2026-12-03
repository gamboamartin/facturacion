<?php
declare(strict_types=1);
namespace gamboamartin\facturacion\models;

use Closure;
use RuntimeException;

/** Destino inyectable para exportaciones: conserva el render y evita registrar documentos. */
trait _salida_pdf_temporal
{
    private ?Closure $receptor_pdf_temporal = null;

    final public function con_salida_temporal(callable $receptor): static
    {
        $this->receptor_pdf_temporal = Closure::fromCallable($receptor);
        return $this;
    }

    private function tiene_salida_temporal_pdf(): bool { return $this->receptor_pdf_temporal !== null; }

    private function entregar_salida_temporal_pdf(string $contenido): string
    {
        if (!str_starts_with($contenido, '%PDF-') || $this->receptor_pdf_temporal === null) {
            throw new RuntimeException('No se pudo construir el PDF del comprobante.');
        }
        $ruta = ($this->receptor_pdf_temporal)($contenido);
        if (!is_string($ruta) || $ruta === '') throw new RuntimeException('No se pudo preparar el PDF temporal.');
        return $ruta;
    }
}
