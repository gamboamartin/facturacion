<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

/** Clasificación cerrada del contrato xml_cfdi_4; el texto libre nunca acredita ausencia de timbre. */
final class _timbrado_evidencia
{
    private const RECHAZOS_CONFIRMADOS = ['CFDI40130', 'CFDI40145'];

    public static function clasificar(mixed $respuesta, bool $error): array
    {
        $datos = is_array($respuesta) && !empty($respuesta['error']) ? ($respuesta['data'] ?? null) : null;
        $codigo = is_array($datos) ? self::codigo($datos[6] ?? null) : '';
        $contrato = $error && is_array($datos) && ($datos[0] ?? null) === 'Error';
        // Un campo de documento devuelto contradice un rechazo: nunca descartarlo por el código.
        $documento = is_array($datos) && (self::contenido($datos[3] ?? null) || self::contenido($datos['data'] ?? null));
        $identidad = is_array($datos) && (self::contenido($datos['uuid'] ?? null) || self::contenido($datos['xml_sellado'] ?? null));
        $identidad = $identidad || (is_array($respuesta) && (self::contenido($respuesta['uuid'] ?? null)
            || self::contenido($respuesta['xml_sellado'] ?? null)));
        $confirmado = $contrato && !$documento && !$identidad && in_array($codigo, self::RECHAZOS_CONFIRMADOS, true);
        $serializada = json_encode($respuesta, JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        return [
            'confirmado_no_emitido' => $confirmado,
            'codigo_pac' => $codigo,
            'huella_respuesta' => hash('sha256', is_string($serializada) ? $serializada : get_debug_type($respuesta)),
            'origen' => $contrato ? 'respuesta_pac' : 'respuesta_no_verificada',
        ];
    }

    public static function codigo(mixed $codigo): string
    {
        if (!is_string($codigo) && !is_int($codigo)) {
            return '';
        }
        $codigo = (string)$codigo;
        // Solo códigos, nunca mensajes, XML, credenciales o trazas del proveedor.
        return preg_match('/\A(?:CFDI[0-9]{5}|[0-9]{1,5}|[A-Z]{1,5}[0-9]{1,5})\z/D', $codigo) === 1 ? $codigo : '';
    }

    private static function contenido(mixed $valor): bool
    {
        return $valor !== null && $valor !== '' && $valor !== false && $valor !== [];
    }
}
