<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use InvalidArgumentException;
use NumberFormatter;
use stdClass;

/** Adaptación para impresión, sin lecturas, cambios de importes ni acceso a configuración. */
final class _datos_pdf_finarq
{
    public static function desde_factura(array $factura, string $tabla, string $tabla_partida, stdClass $data,
                                         array $relacionadas, array $rf_emisor, array $rf_receptor,
                                         string $codpostalreceptor, string $ruta_qr): array
    {
        $partidas = ['fc_factura'=>'fc_partida', 'fc_nota_credito'=>'fc_partida_nc'];
        if (!isset($partidas[$tabla]) || $partidas[$tabla] !== $tabla_partida) throw new InvalidArgumentException('Tipo de comprobante FINARQ incompatible.');
        $texto = static function (array $fila, string $campo): string {
            $valor = $fila[$campo] ?? '';
            if (!is_scalar($valor) && $valor !== null) throw new InvalidArgumentException('Datos de impresión FINARQ inválidos.');
            return trim((string)$valor);
        };
        $prefijo = static fn (string $campo): string => $texto($factura, $tabla.'_'.$campo);
        // get_factura aplica number_format a algunos totales: retirar sólo separadores válidos, sin float.
        $decimal = static function (string $valor): string {
            if ($valor === '') return '';
            if (!preg_match('/^-?(?:[0-9]+|[0-9]{1,3}(?:,[0-9]{3})+)(?:\.[0-9]+)?$/D', $valor)) throw new InvalidArgumentException('Importe de impresión FINARQ inválido.');
            return str_replace(',', '', $valor);
        };
        $importe = static function (array $claves) use ($factura, $texto, $decimal): string {
            foreach ($claves as $clave) if (isset($factura[$clave])) return $decimal($texto($factura, $clave));
            return '';
        };
        $catalogo = static fn (array $fila, string $base): string => trim($texto($fila, $base.'_codigo').' '.$texto($fila, $base.'_descripcion'));
        $uuid = $texto((array)$data, 'folio_fiscal');
        $timbrado = preg_match('/^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/iD', $uuid) === 1;
        if (!$timbrado && !in_array($uuid, ['', '---', '-----'], true)) throw new InvalidArgumentException('El UUID del comprobante no es válido.');
        $fiscales = ['uuid'=>'', 'fecha_certificacion'=>'', 'certificado_emisor'=>'', 'certificado_sat'=>'', 'rfc_proveedor'=>''];
        $sellos = ['cfdi'=>'', 'sat'=>'', 'cadena_original'=>''];
        if ($timbrado) {
            foreach (['uuid'=>'folio_fiscal','fecha_certificacion'=>'fecha_timbrado','certificado_emisor'=>'no_certificado',
                'certificado_sat'=>'no_certificado_sat','rfc_proveedor'=>'rfc_proveedor'] as $destino=>$origen) {
                $fiscales[$destino] = $texto((array)$data, $origen);
            }
            foreach (['cfdi'=>'sello_cfdi','sat'=>'sello_sat','cadena_original'=>'complento'] as $destino=>$origen) $sellos[$destino] = $texto((array)$data, $origen);
        }
        $conceptos = [];
        if (!is_array($factura['partidas'] ?? null)) throw new InvalidArgumentException('Las partidas del comprobante FINARQ no están disponibles.');
        foreach ($factura['partidas'] as $partida) {
            if (!is_array($partida)) throw new InvalidArgumentException('Partida de impresión FINARQ inválida.');
            $conceptos[] = ['cantidad'=>$texto($partida, $tabla_partida.'_cantidad'),
                'unidad'=>$catalogo($partida, 'cat_sat_unidad'), 'clave'=>$texto($partida, 'com_producto_codigo_sat'),
                'descripcion'=>$texto($partida, $tabla_partida.'_descripcion'), 'objeto_impuesto'=>$catalogo($partida, 'cat_sat_obj_imp'),
                'valor_unitario'=>$decimal($texto($partida, $tabla_partida.'_valor_unitario')),
                'importe'=>$decimal($texto($partida, $tabla_partida.'_sub_total_base')), 'descuento'=>$decimal($texto($partida, $tabla_partida.'_descuento'))];
        }
        $direccion = static function (string $prefijo) use ($factura, $texto): string {
            return implode(' ', array_filter(array_map(static fn (string $campo): string => $texto($factura, $prefijo.$campo),
                ['calle','numero_exterior','numero_interior','colonia','municipio','estado']), static fn (string $valor): bool => $valor !== ''));
        };
        $relaciones = [];
        foreach ($relacionadas as $grupo) {
            if (!is_array($grupo)) throw new InvalidArgumentException('Relación de impresión FINARQ inválida.');
            $tipo = $texto($grupo, 'cat_sat_tipo_relacion_codigo');
            foreach (['fc_facturas_relacionadas', 'fc_facturas_externas_relacionadas', 'fc_facturas_relacionadas_nc'] as $coleccion) {
                foreach (($grupo[$coleccion] ?? []) as $fila) {
                    $key = $coleccion === 'fc_facturas_externas_relacionadas' ? 'fc_uuid_uuid'
                        : ($coleccion === 'fc_facturas_relacionadas_nc' ? 'fc_factura_uuid' : $tabla.'_uuid');
                    $relaciones[] = ['tipo'=>$tipo, 'uuid'=>$texto($fila, $key)];
                }
            }
        }
        $impuestos = [];
        foreach (['traslados'=>'Traslado', 'retenidos'=>'Retención'] as $campo=>$tipo) {
            foreach (($factura[$campo] ?? []) as $fila) {
                if ($fila instanceof stdClass) $fila = (array)$fila;
                if (!is_array($fila)) throw new InvalidArgumentException('Impuestos de impresión FINARQ inválidos.');
                $impuestos[] = ['tipo'=>$tipo, 'base'=>$decimal($texto($fila, 'base')), 'impuesto'=>$texto($fila, 'impuesto'),
                    'factor'=>$texto($fila, 'tipo_factor'), 'tasa'=>$decimal($texto($fila, 'tasa_o_cuota')), 'importe'=>$decimal($texto($fila, 'importe'))];
            }
        }
        $resultado = ['tipo_documento'=>$tabla === 'fc_factura' ? 'factura' : 'nota_credito',
            'folio'=>_datos_pdf_complemento::folio($prefijo('serie'), $prefijo('folio')),
            'nombre_documento'=>$prefijo('serie').$prefijo('folio'), 'total_comprobante'=>$decimal($prefijo('total')),
            'fecha_emision'=>$prefijo('fecha'), 'estado'=>$timbrado ? 'timbrado' : 'pendiente',
            'moneda_comprobante'=>$texto($factura,'cat_sat_moneda_codigo'),
            'emisor'=>['nombre'=>$texto($factura,'org_empresa_razon_social'),'rfc'=>$texto($factura,'org_empresa_rfc'),
                'regimen'=>$catalogo($rf_emisor,'cat_sat_regimen_fiscal'),'cp'=>$texto($factura,'org_empresa_cp_txt'),
                'direccion'=>$direccion('org_empresa_'),'telefono'=>$texto($factura,'org_empresa_telefono_1')],
            'receptor'=>['nombre'=>$texto($factura,'com_cliente_razon_social'),'rfc'=>$texto($factura,'com_cliente_rfc'),
                'regimen'=>$catalogo($rf_receptor,'cat_sat_regimen_fiscal'),'uso_cfdi'=>$catalogo($factura,'cat_sat_uso_cfdi'),
                'cp'=>$codpostalreceptor,'direccion'=>$direccion('com_sucursal_')],
            'conceptos'=>$conceptos, 'impuestos'=>$impuestos, 'importes'=>['subtotal'=>$decimal($prefijo('sub_total_base')),
                'descuento'=>$importe([$tabla.'_total_descuento', 'total_descuento', $tabla.'_descuento']),
                'traslados'=>$importe(['total_impuestos_trasladados', $tabla.'_total_traslados']),
                'retenciones'=>$importe(['total_impuestos_retenidos', $tabla.'_total_retenciones']), 'total'=>$decimal($prefijo('total'))],
            'pago'=>['forma'=>$catalogo($factura,'cat_sat_forma_pago'),'metodo'=>$catalogo($factura,'cat_sat_metodo_pago'),
                'moneda'=>$catalogo($factura,'cat_sat_moneda'),'tipo_cambio'=>$texto($factura,'com_tipo_cambio_monto'),
                'condiciones'=>$prefijo('condiciones_pago'),'exportacion'=>$prefijo('exportacion')],
            'observaciones'=>$prefijo('observaciones'),'importe_letra'=>$texto($factura,'importe_letra'),
            'fiscales'=>$fiscales,'sellos'=>$sellos,'relaciones'=>$relaciones,'qr'=>$timbrado ? $ruta_qr : '', 'qr_url'=>''];
        if ($timbrado) $resultado['qr_url'] = self::urlQr($resultado);
        if ($resultado['importe_letra'] === '') $resultado['importe_letra'] = self::importeLetra($resultado['total_comprobante'], $texto($factura,'cat_sat_moneda_codigo'));
        return $resultado;
    }

    private static function urlQr(array $datos): string
    {
        if (!preg_match('/^([0-9]+)(?:\.([0-9]{1,6}))?$/D', $datos['total_comprobante'], $partes)) throw new InvalidArgumentException('El total del comprobante no permite construir el QR fiscal.');
        $total = (ltrim($partes[1], '0') ?: '0').'.'.str_pad($partes[2] ?? '', 6, '0');
        return 'https://verificacfdi.facturaelectronica.sat.gob.mx/default.aspx?'.http_build_query([
            'id'=>$datos['fiscales']['uuid'],'re'=>$datos['emisor']['rfc'],'rr'=>$datos['receptor']['rfc'],
            'tt'=>$total,'fe'=>substr($datos['sellos']['cfdi'], -8)], '', '&', PHP_QUERY_RFC3986);
    }
    private static function importeLetra(string $total, string $moneda): string
    {
        if (!preg_match('/^([0-9]{1,15})(?:\.([0-9]{1,2}))?$/D', $total, $partes)) return '';
        $texto = (new NumberFormatter('es_MX', NumberFormatter::SPELLOUT))->format((int)$partes[1]);
        if ($texto === false) return '';
        $divisa = ['MXN'=>'PESOS', 'USD'=>'DÓLARES', 'EUR'=>'EUROS'][$moneda] ?? $moneda;
        return mb_strtoupper($texto, 'UTF-8').' '.$divisa.' '.str_pad($partes[2] ?? '', 2, '0').'/100'.($moneda === 'MXN' ? ' M.N.' : '');
    }
}
