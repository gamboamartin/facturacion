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
        $unidades = self::unidades($volumen, $tarifa, 50_000);
        return sprintf('%d.%04d', intdiv($unidades, 10_000), $unidades % 10_000);
    }

    /** La tasa proviene de la partida normalizada, incluida la configuración especial del receptor. */
    public static function base_iva_incluido(string $volumen, string $tarifa, array $partida): string
    {
        $tasa = self::tasa_iva($partida);
        $total = self::centavos($volumen, $tarifa);
        $factor = 1_000_000 + $tasa;
        $base = intdiv($total * 1_000_000 + intdiv($factor, 2), $factor);
        return sprintf('%d.%02d00', intdiv($base, 100), $base % 100);
    }

    /** Contrasta el resultado fiscal nativo con el importe bruto pactado. */
    public static function validar_total(string $volumen, string $tarifa, array $partida): void
    {
        $total = self::centavos($volumen, $tarifa);
        if (_prefactura::micro($partida['total'] ?? '') !== $total * 10_000) {
            throw new InvalidArgumentException('El redondeo fiscal impide obtener el total pactado con IVA. Revisa la tarifa.');
        }
    }

    public static function tasa_iva(array $partida): int
    {
        $traslados = $partida['traslados'] ?? [];
        $iva = $traslados[0] ?? [];
        if (count($traslados) !== 1 || !empty($partida['retenciones'])
            || ($iva['impuesto'] ?? '') !== '002' || strcasecmp($iva['tipo_factor'] ?? '', 'Tasa') !== 0) {
            throw new InvalidArgumentException('La tarifa con IVA incluido requiere un único traslado de IVA por tasa, sin retenciones.');
        }
        $tasa = _prefactura::micro($iva['tasa'] ?? '');
        if ($tasa <= 0) {
            throw new InvalidArgumentException('La tarifa con IVA incluido requiere una tasa de IVA positiva.');
        }
        return $tasa;
    }

    /** Redondear directamente a centavos evita un segundo redondeo desde cuatro decimales. */
    private static function centavos(string $volumen, string $tarifa): int
    {
        return intdiv(self::unidades($volumen, $tarifa, 5_000_000), 100);
    }

    private static function unidades(string $volumen, string $tarifa, int $redondeo): int
    {
        $litros = _aguaban_consumo::litros($volumen);
        $micros = (int)str_replace('.', '', self::precio($tarifa));
        $entero = intdiv($micros, 100_000);
        if ($litros > 0 && $entero > intdiv(self::MAXIMO_CUATRO, $litros)) {
            throw new InvalidArgumentException('El servicio supera el importe admitido por Prefacturas.');
        }
        // Separar cociente y residuo limita la multiplicación a enteros de 64 bits.
        $unidades = $entero * $litros + intdiv(($micros % 100_000) * $litros + $redondeo, 100_000);
        if ($unidades > self::MAXIMO_CUATRO) {
            throw new InvalidArgumentException('El servicio supera el importe admitido por Prefacturas.');
        }
        return $unidades;
    }
}
