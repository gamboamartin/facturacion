<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

enum _tipo_cfdi_api: string
{
    case Factura = 'fc_factura';
    case Nota = 'fc_nota_credito';
    case Complemento = 'fc_complemento_pago';

    public static function de_recurso(string $recurso): ?self
    {
        return match ($recurso) {
            'facturas' => self::Factura,
            'notas-credito' => self::Nota,
            'complementos-pago' => self::Complemento,
            default => null,
        };
    }

    public static function de_operacion(string $id): ?self
    {
        return match (substr($id, 0, 4)) {
            'CAN-' => self::Factura,
            'CNC-' => self::Nota,
            'CCP-' => self::Complemento,
            default => null,
        };
    }

    public function prefijo_operacion(): string
    {
        return match ($this) {
            self::Factura => 'CAN-',
            self::Nota => 'CNC-',
            self::Complemento => 'CCP-',
        };
    }

    public function sello(): string
    {
        return 'fc_cfdi_sellado' . $this->sufijo();
    }

    public function cancelacion(): string
    {
        return 'fc_cancelacion' . $this->sufijo();
    }

    public function relacion(): string
    {
        return 'fc_relacion' . $this->sufijo();
    }

    public function relacionada(): string
    {
        return $this->value . '_relacionada';
    }

    public function uuid_externo(): string
    {
        return match ($this) {
            self::Factura => 'fc_uuid_fc',
            default => 'fc_uuid' . $this->sufijo(),
        };
    }

    public function partida(): string
    {
        return 'fc_partida' . $this->sufijo();
    }

    public function sufijo(): string
    {
        return match ($this) {
            self::Factura => '',
            self::Nota => '_nc',
            self::Complemento => '_cp',
        };
    }
}
