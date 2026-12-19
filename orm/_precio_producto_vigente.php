<?php
namespace gamboamartin\facturacion\models;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use DomainException;
use InvalidArgumentException;

/** Política de precio; no consulta ni modifica productos, clientes o comprobantes. */
final class _precio_producto_vigente
{
    public const PRECIO_MAXIMO = '999999999999.99';
    public static function fecha_actual(?DateTimeInterface $instante = null): string
    {
        $zona = new DateTimeZone('America/Mexico_City');
        return ($instante ? DateTimeImmutable::createFromInterface($instante) : new DateTimeImmutable('now', $zona))
            ->setTimezone($zona)->format('Y-m-d');
    }

    public static function fecha_valida(string $fecha): bool
    {
        try {
            if (!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $fecha) || $fecha < '1000-01-01') return false;
            $valor = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha, new DateTimeZone('America/Mexico_City'));
            return $valor !== false && $valor->format('Y-m-d') === $fecha;
        } catch (\Throwable) { return false; }
    }

    /** Limita solo las configuraciones nuevas; no cambia la coerción ni precisión del catálogo legado. */
    public static function normalizar_precio(mixed $precio): string
    {
        if ((!is_string($precio) && !is_int($precio) && !is_float($precio))
            || !preg_match('/^([0-9]{1,32})(?:\.([0-9]{1,2}))?$/D', trim((string)$precio), $partes)) {
            throw new InvalidArgumentException('El precio debe ser un decimal mayor o igual a cero, con hasta dos decimales.');
        }
        $entero = ltrim($partes[1], '0') ?: '0';
        if (strlen($entero) > 12) throw new InvalidArgumentException('El precio no puede superar ' . self::PRECIO_MAXIMO . '.');
        return $entero . '.' . str_pad($partes[2] ?? '', 2, '0');
    }

    /** Las fechas DATE son inclusivas y se comparan como fechas de calendario, sin desplazamientos horarios. */
    public static function resolver(float $precio_base, ?float $precio_tipo, ?float $precio_cliente,
                                    array $vigencias, int $com_producto_id, int $com_cliente_id, string $fecha): array
    {
        if (!self::fecha_valida($fecha)) throw new DomainException('La fecha para consultar precios no es válida.');
        $por_ambito = ['global' => [], 'cliente' => []];
        foreach ($vigencias as $row) {
            if ((int)$row['com_producto_id'] !== $com_producto_id || $row['status'] !== 'activo') continue;
            $cliente = $row['com_cliente_id'];
            if ($cliente !== null && (int)$cliente !== $com_cliente_id) continue;
            $desde = $row['vigente_desde'];
            $hasta = $row['vigente_hasta'];
            if (!is_string($desde) || !self::fecha_valida($desde)
                || ($hasta !== null && (!is_string($hasta) || !self::fecha_valida($hasta) || $hasta < $desde))) {
                throw new DomainException('Existe una configuración de precio con fechas inválidas.');
            }
            if ($fecha < $desde || ($hasta !== null && $fecha > $hasta)) continue;
            try { self::normalizar_precio($row['precio']); }
            catch (InvalidArgumentException) { throw new DomainException('Existe una configuración de precio vigente inválida.'); }
            $por_ambito[$cliente === null ? 'global' : 'cliente'][] = $row;
        }
        if (count($por_ambito['global']) > 1 || count($por_ambito['cliente']) > 1) {
            throw new DomainException('Existe más de un precio vigente para el mismo producto y alcance.');
        }
        $precio = $precio_base;
        $origen = 'producto';
        $vigencia = null;
        if ($por_ambito['global']) {
            $vigencia = $por_ambito['global'][0];
            $precio = (float)$vigencia['precio'];
            $origen = 'global_vigente';
        }
        if ($precio_tipo !== null) { $precio = $precio_tipo; $origen = 'tipo_cliente'; $vigencia = null; }
        if ($precio_cliente !== null) { $precio = $precio_cliente; $origen = 'cliente'; $vigencia = null; }
        if ($por_ambito['cliente']) {
            $vigencia = $por_ambito['cliente'][0];
            $precio = (float)$vigencia['precio'];
            $origen = 'cliente_vigente';
        }
        return ['precio' => round($precio, 2), 'origen' => $origen, 'vigencia' => $vigencia,
            'global_vigente' => $por_ambito['global'][0] ?? null,
            'cliente_vigente' => $por_ambito['cliente'][0] ?? null];
    }
}
