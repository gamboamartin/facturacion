<?php
declare(strict_types=1);
namespace gamboamartin\facturacion\models;

use InvalidArgumentException;

/** Opt-in por comprobante; los valores heredados desconocidos conservan su fallback. */
final class _formato_pdf_comprobante
{
    public static function seleccionar(object $configuracion, string $tabla): string
    {
        $propiedad = match ($tabla) {
            'fc_factura'=>'formato_pdf_factura', 'fc_nota_credito'=>'formato_pdf_nota_credito', default=>null
        };
        if ($propiedad === null) return 'estandar';
        $valor = $configuracion->$propiedad ?? '';
        if (!is_string($valor)) throw new InvalidArgumentException('El formato PDF del comprobante no es válido.');
        $valor = trim($valor);
        if ($valor !== '') {
            $opciones = $tabla === 'fc_factura' ? ['ivitec','gutell','finarq','aguaban','estandar'] : ['ivitec','gutell','finarq','aguaban','estandar'];
            if (!in_array($valor,$opciones,true)) throw new InvalidArgumentException('El formato PDF del comprobante no está disponible.');
            return $valor;
        }
        if (($configuracion->formato_pdf_factura_nota ?? '') === 'finarq') return 'finarq';
        return ($configuracion->proyecto_custom_pdf ?? '') === 'aguaban' ? 'aguaban' : 'estandar';
    }
}
