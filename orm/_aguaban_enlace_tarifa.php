<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use InvalidArgumentException;

/** Tarifa por m³ de la regla y precio unitario del servicio, sin punto flotante. */
final class _aguaban_enlace_tarifa
{
    private const MAXIMO_CUATRO = 9_999_999_999_999;

    public static function precio(mixed $valor): string
    {
        if (!is_string($valor) && !is_int($valor)) {
            throw new InvalidArgumentException('Indica la tarifa por m³ como decimal.');
        }
        if (!preg_match('/^([0-9]{1,12})(?:\.([0-9]{1,6}))?$/D', (string)$valor, $partes)) {
            throw new InvalidArgumentException('La tarifa admite hasta 12 enteros y 6 decimales.');
        }
        $precio = (int)$partes[1].'.'.str_pad($partes[2] ?? '', 6, '0');
        if ($precio === '0.000000') {
            throw new InvalidArgumentException('La tarifa por m³ debe ser mayor que cero.');
        }
        return $precio;
    }

    /** Un litro a una millonésima por m³ equivale a 1/100 000 de una unidad de cuatro decimales. */
    public static function importe(string $volumen, string $tarifa): string
    {
        $litros = _aguaban_consumo::litros($volumen);
        $micros = (int)str_replace('.', '', self::precio($tarifa));
        $entero = intdiv($micros, 100_000);
        if ($litros > 0 && $entero > intdiv(self::MAXIMO_CUATRO, $litros)) {
            throw new InvalidArgumentException('El servicio supera el importe admitido por Prefacturas.');
        }
        // Separar cociente y residuo limita la multiplicación a enteros de 64 bits.
        $unidades = $entero * $litros + intdiv(($micros % 100_000) * $litros + 50_000, 100_000);
        if ($unidades > self::MAXIMO_CUATRO) {
            throw new InvalidArgumentException('El servicio supera el importe admitido por Prefacturas.');
        }
        return sprintf('%d.%04d', intdiv($unidades, 10_000), $unidades % 10_000);
    }
}
