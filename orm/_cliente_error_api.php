<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use DomainException;

final class _cliente_error_api extends DomainException
{
    public function __construct(
        string $mensaje,
        int $estado,
        public readonly string $codigo,
        public readonly array $detalle = []
    ) {
        parent::__construct($mensaje, $estado);
    }
}
