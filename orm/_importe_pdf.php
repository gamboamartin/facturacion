<?php
declare(strict_types=1);
namespace gamboamartin\facturacion\models;

/** Presentación decimal exclusivamente: no convierte monedas ni redondea valores fiscales. */
final class _importe_pdf
{
    public static function formatear(mixed $valor, string $moneda = '', bool $incluirCodigo = false): string
    {
        if (!is_scalar($valor) || is_bool($valor)) return '';
        $texto=trim(str_replace("\xc2\xa0",' ',(string)$valor));
        if ($texto==='') return '';
        $codigo=preg_match('/^([A-Z]{3})(?:\b|$)/',trim($moneda),$m) ? $m[1] : 'MXN';
        $texto=preg_replace('/\s+[A-Z]{3}$/D','',$texto) ?? $texto;
        $texto=preg_replace('/^(-?)[\$€£¥]\s*/u','$1',$texto) ?? $texto;
        if (!preg_match('/^(-?)([0-9]+|[0-9]{1,3}(?:,[0-9]{3})+)(?:\.([0-9]+))?$/D',$texto,$partes)) return (string)$valor;
        $entero=ltrim(str_replace(',','',$partes[2]),'0');if($entero==='')$entero='0';
        $decimal=rtrim($partes[3] ?? '','0');
        $decimal=str_pad($decimal,2,'0');
        $simbolo=match($codigo){'EUR'=>'€','GBP'=>'£','JPY','CNY'=>'¥',
            'MXN','USD','CAD','AUD','NZD','ARS','CLP','COP','UYU','DOP','HKD','SGD','XXX'=>'$',default=>$codigo.' '};
        $numero=$partes[1].$simbolo.preg_replace('/\B(?=(\d{3})+(?!\d))/',',',$entero).'.'.$decimal;
        return $numero.($incluirCodigo && trim($simbolo)!==$codigo?' '.$codigo:'');
    }

    /** FPDF utiliza fuentes WinAnsi; los renderizadores mPDF conservan UTF-8. */
    public static function paraFpdi(mixed $valor, string $moneda = ''): string
    {
        return mb_convert_encoding(self::formatear($valor, $moneda), 'Windows-1252', 'UTF-8');
    }

    /** Para plantillas heredadas que ya imprimen el símbolo como parte del fondo. */
    public static function sinSimbolo(mixed $valor): string
    {
        $numero=self::formatear($valor,'MXN');
        return str_replace('$','',$numero);
    }
}
