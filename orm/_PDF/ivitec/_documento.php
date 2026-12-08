<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models\_PDF\ivitec;

use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use gamboamartin\facturacion\models\_importe_pdf;
use InvalidArgumentException;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;
use RuntimeException;

/** Presentación IVITEC de datos ya resueltos; no lee BD ni modifica comprobantes. */
final class _documento
{
    public function __construct(private readonly ?string $tempDir = null) {}

    public function render(array $datos): string
    {
        $tipo = $datos['tipo_documento'] ?? 'complemento_pago';
        if (!in_array($tipo, ['factura', 'nota_credito', 'complemento_pago'], true)) {
            throw new InvalidArgumentException('Tipo de documento IVITEC no admitido.');
        }
        $base = $this->tempDir ?? sys_get_temp_dir();
        $cache = rtrim($base, '/').'/ivitec-pdf-'.bin2hex(random_bytes(12));
        if (!is_dir($base) || !is_writable($base) || !mkdir($cache, 0700)) {
            throw new RuntimeException('No fue posible preparar el PDF IVITEC.');
        }
        try {
            $logo = dirname(__DIR__, 3).'/plantillas/ivitec/logo.png';
            if (!is_readable($logo)) throw new RuntimeException('No está disponible el logo de la plantilla IVITEC.');
            $pdf = new Mpdf(['mode'=>'utf-8', 'format'=>'Letter', 'tempDir'=>$cache,
                'default_font'=>'dejavusans', 'default_font_size'=>7.5,
                'margin_left'=>12.7, 'margin_right'=>12.7, 'margin_top'=>12,
                'margin_bottom'=>16, 'margin_header'=>4, 'margin_footer'=>7]);
            $pdf->SetTitle($this->nombre($tipo).' '.self::texto($datos['folio'] ?? ''));
            $pdf->SetAuthor('IVITEC');
            $pdf->shrink_tables_to_fit = 1;
            $pdf->use_kwt = true; // Mantiene cada título con la primera fila de su tabla.
            $pdf->SetHTMLFooter('<table width="100%" style="font-size:6pt;color:#69616e"><tr><td style="color:#8b42d8">ivitec.com.mx</td><td align="right">Este documento es una representación impresa de un CFDI. · {PAGENO}/{nbpg}</td></tr></table>');
            $pdf->WriteHTML($this->estilos(), \Mpdf\HTMLParserMode::HEADER_CSS);
            $pdf->WriteHTML($this->cabecera($datos, $tipo, $logo));
            $pdf->WriteHTML($this->partes($datos, $tipo));
            if ($tipo === 'complemento_pago') {
                foreach (($datos['pagos'] ?? []) as $i=>$pago) {
                    $pdf->WriteHTML($this->pago($pago, $i+1, count($datos['pagos'])));
                }
                $pdf->WriteHTML($this->totalesPagos($datos));
                $pdf->WriteHTML('<p class="muted">Subtotal del CFDI '.$this->dinero($datos['subtotal_comprobante'] ?? '0', 'XXX').' / Total del CFDI '.$this->dinero($datos['total_comprobante'] ?? '0', 'XXX').'</p>');
            } else {
                $pdf->WriteHTML($this->conceptos($datos));
                $pdf->WriteHTML($this->resumen($datos, $tipo));
            }
            $pdf->WriteHTML($this->relaciones($datos));
            $pdf->WriteHTML($this->certificacion($datos));
            return $pdf->Output('', Destination::STRING_RETURN);
        } finally {
            $this->limpiar($cache);
        }
    }

    private function nombre(string $tipo): string
    {
        return match ($tipo) {'factura'=>'Factura', 'nota_credito'=>'Nota de crédito', default=>'Complemento de pago'};
    }

    private function estilos(): string
    {
        return 'body{color:#302735;font-family:dejavusans;font-size:7pt} table{border-collapse:collapse;width:100%;table-layout:fixed}td,th{vertical-align:top;line-height:1.3;padding:1.1mm}h2{font-size:12pt;font-weight:normal;margin:3mm 0 1.5mm}h3{font-size:9pt;font-weight:normal;margin:2.5mm 0 1mm}.brand{font-size:24pt;color:#4a236b;text-align:right}.subtitle{font-size:7pt;color:#68616d;text-align:right}.muted,.label{color:#6c6470;font-size:7pt}.meta{background:#f7f3fa;margin:3mm 0}.meta td{width:33.3%}.value{font-weight:bold;color:#302735}.partes td{width:50%;padding-left:0;padding-right:5mm}.partes h2{color:#8b42d8;margin:2mm 0}.label{margin-bottom:1mm}.detail{margin-top:1mm;margin-bottom:2mm}.grid{margin-bottom:4mm}.grid thead th{background:#eee4f8;color:#8241cb;font-size:6.7pt;font-weight:normal;text-align:left}.grid td{font-size:7pt;border-bottom:0.2mm solid #eee5f4}.money{text-align:right;white-space:nowrap}.total{background:#eee4f8;padding:2mm;color:#4d2671;font-size:12pt}.total-title{background:#61318b;color:white;padding:2mm;font-size:8pt}.pending{background:#fbf4df;color:#70531f;padding:2mm}.fiscal{font-size:6.6pt}.seal{font-size:5.8pt;line-height:1.5}.small{font-size:6.5pt}.summary td{width:50%;padding-left:0}.summary .values td{width:auto;padding:1mm}.qr{width:25mm}.spaced{margin-top:4mm}';
    }

    private function cabecera(array $d, string $tipo, string $logo): string
    {
        $sub = match ($tipo) {'factura'=>'CFDI 4.0 / Comprobante de ingreso', 'nota_credito'=>'CFDI 4.0 / Comprobante de egreso', default=>'CFDI 4.0 / Recepción de pagos 2.0'};
        return '<table><tr><td width="32%" style="padding:0"><img src="'.self::atributo($logo).'" width="38mm"></td><td align="right" style="padding:0"><div class="brand">'.$this->nombre($tipo).'</div><div class="subtitle">'.$sub.'</div></td></tr></table>'
            .'<table class="meta"><tr><td><span class="label">Serie y folio</span><br><b>'.self::e($d['folio'] ?? '').'</b></td><td><span class="label">Fecha y hora de emisión</span><br>'.self::e($d['fecha_emision'] ?? '').'</td><td><span class="label">Lugar de expedición</span><br>'.self::e($d['emisor']['cp'] ?? '').'</td></tr></table>'
            .(($d['estado'] ?? '') === 'timbrado' ? '' : '<p class="pending">COMPROBANTE PENDIENTE DE TIMBRAR · Sin certificación fiscal.</p>');
    }

    private function partes(array $d, string $tipo): string
    {
        $out='<table class="partes"><tr>';
        foreach (['emisor'=>'Emisor','receptor'=>'Receptor'] as $key=>$nombre) {
            $p=$d[$key] ?? [];
            $out.='<td><h2 style="color:#8b42d8">'.$nombre.'</h2>';
            foreach (['nombre'=>'Nombre o razón social','rfc'=>'RFC','regimen'=>'Régimen fiscal'] as $campo=>$label) {
                $out.=$this->campo($label, $p[$campo] ?? '');
            }
            if ($key==='receptor') {
                $out.='<table><tr><td style="width:35%;padding:0">'.$this->campo('C.P. fiscal', $p['cp'] ?? '').'</td><td style="width:65%;padding:0">'.$this->campo('Uso CFDI', $p['uso_cfdi'] ?? '').'</td></tr></table>';
            } else {
                $out.=$tipo==='complemento_pago' ? '<p class="muted">Tipo P · Moneda XXX · Exportación '.self::e($d['exportacion'] ?? '').'</p>' : $this->campo('Exportación', $d['pago']['exportacion'] ?? '');
            }
            $out.='</td>';
        }
        return $out.'</tr></table>';
    }

    private function conceptos(array $d): string
    {
        $rows=[];$moneda=self::texto($d['moneda_comprobante'] ?? 'MXN');
        foreach (($d['conceptos'] ?? []) as $c) {
            $descripcion=self::texto($c['descripcion'] ?? '');
            // Filas de continuación acotadas evitan que una descripción extensa reduzca toda la tabla.
            $fragmentos=mb_str_split($descripcion, 600, 'UTF-8');
            foreach ($fragmentos ?: [''] as $i=>$fragmento) {
                $detail=$fragmento;
                if ($i===0 && self::texto($c['objeto_impuesto'] ?? '')!=='') $detail.="\nObjeto de impuesto: ".self::texto($c['objeto_impuesto']);
                if ($i===0 && self::texto($c['descuento'] ?? '')!=='' && !preg_match('/^0(?:\.0+)?$/D',self::texto($c['descuento']))) $detail.="\nDescuento: ".$this->dinero($c['descuento'],$moneda,false);
                $rows[]=$i===0 ? [$c['cantidad'] ?? '',$c['clave'] ?? '',$c['identificacion'] ?? $c['numero_identificacion'] ?? '',$c['unidad'] ?? '',$detail,$this->dinero($c['valor_unitario'] ?? '',$moneda,false),$this->dinero($c['importe'] ?? '',$moneda,false)] : ['','','','',$detail,'',''];
            }
        }
        $out='<h2>Conceptos</h2>'.$this->tabla(['Cant.','Clave SAT','N.º ident.','Unidad','Descripción','P. unitario','Importe'],[6,11,10,10,37,13,13],$rows,[5,6]);
        if (($d['impuestos'] ?? [])!==[]) $out.=$this->impuestos($d['impuestos'],$moneda,'Desglose de impuestos');
        return $out;
    }

    private function resumen(array $d, string $tipo): string
    {
        $p=$d['pago'] ?? [];$importes=$d['importes'] ?? [];$moneda=self::texto($d['moneda_comprobante'] ?? 'MXN');
        $out='<table class="summary"><tr><td><h3>Datos de pago</h3>';
        foreach (['moneda'=>'Moneda','forma'=>'Forma de pago','metodo'=>'Método de pago','tipo_cambio'=>'Tipo de cambio','condiciones'=>'Condiciones de pago'] as $k=>$label) {
            if ($k==='condiciones' && self::texto($p[$k] ?? '')==='') continue;
            $out.=$this->campo($label,$p[$k] ?? '');
        }
        $out.='</td><td><table class="values">';
        foreach (['subtotal'=>'Subtotal','descuento'=>'Descuento','traslados'=>'Impuestos trasladados','retenciones'=>'Impuestos retenidos'] as $k=>$label) $out.='<tr><td>'.$label.'</td><td class="money">'.$this->dinero($importes[$k] ?? '',$moneda).'</td></tr>';
        $out.='</table><table><tr><td class="total-title">'.($tipo==='nota_credito'?'Total de la nota de crédito':'Total de la factura').'</td></tr><tr><td class="total money">'.$this->dinero($importes['total'] ?? '',$moneda).'</td></tr></table></td></tr></table>';
        return $out.'<p class="small">'.self::e($d['importe_letra'] ?? '').'</p>';
    }

    private function pago(array $p, int $i, int $cantidad): string
    {
        $moneda=self::texto($p['moneda'] ?? '');
        $out='<h2>Pago recibido'.($cantidad>1?' '.$i.' de '.$cantidad:'').'</h2><table class="meta"><tr>';
        foreach (['fecha'=>'Fecha y hora del pago','forma_pago'=>'Forma de pago','numero_operacion'=>'Número de operación'] as $k=>$label) $out.='<td>'.$this->campo($label,$p[$k] ?? '').'</td>';
        $out.='</tr><tr><td>'.$this->campo('Moneda del pago',$moneda).'</td><td>'.$this->campo('Tipo de cambio',$p['tipo_cambio'] ?? '').'</td><td>'.$this->campo('Monto recibido',$this->dinero($p['monto'] ?? '',$moneda,false)).'</td></tr></table><h3>Documentos relacionados</h3>';
        $rows=[];
        foreach (($p['doctos'] ?? []) as $doc) {
            $currency=self::texto($doc['moneda'] ?? '');
            $rows[]=[$doc['uuid'] ?? '',trim(self::texto($doc['serie'] ?? '').' / '.self::texto($doc['folio'] ?? '')),$currency,$doc['parcialidad'] ?? '',$this->dinero($doc['saldo_anterior'] ?? '',$currency,false),$this->dinero($doc['importe_pagado'] ?? '',$currency,false),$this->dinero($doc['saldo_insoluto'] ?? '',$currency,false)];
        }
        $out.=$this->tabla(['Folio fiscal (UUID)','Serie / folio','Moneda','Parcialidad','Saldo anterior','Importe pagado','Saldo insoluto'],[30,11,8,8,14,15,14],$rows,[4,5,6]);
        foreach (($p['doctos'] ?? []) as $n=>$doc) {
            if (($doc['impuestos'] ?? [])!==[]) $out.=$this->impuestos($doc['impuestos'],self::texto($doc['moneda'] ?? ''),'Impuestos del documento '.($n+1));
            $out.='<p class="small">Documento '.($n+1).' · Equivalencia: '.self::e($doc['equivalencia'] ?? '').' · Objeto de impuesto: '.self::e($doc['objeto_impuesto'] ?? '').'</p>';
        }
        return $out.$this->impuestos($p['impuestos'] ?? [],$moneda,'Impuestos del pago');
    }

    private function impuestos(array $impuestos, string $moneda, string $titulo): string
    {
        if ($impuestos===[]) return '';
        $rows=[];
        foreach ($impuestos as $i) $rows[]=[$i['tipo'] ?? '',$this->dinero($i['base'] ?? '',$moneda,false),$i['impuesto'] ?? '',$i['factor'] ?? '',$i['tasa'] ?? '',$this->dinero($i['importe'] ?? '',$moneda,false)];
        return '<h3>'.self::e($titulo).'</h3>'.$this->tabla(['Tipo','Base','Impuesto','Factor','Tasa o cuota','Importe'],[18,18,14,14,18,18],$rows,[1,5]);
    }

    private function totalesPagos(array $d): string
    {
        $labels=['MontoTotalPagos'=>'Monto total de pagos','TotalRetencionesIVA'=>'Retenciones IVA','TotalRetencionesISR'=>'Retenciones ISR','TotalRetencionesIEPS'=>'Retenciones IEPS','TotalTrasladosBaseIVA16'=>'Base IVA 16%','TotalTrasladosImpuestoIVA16'=>'IVA 16%','TotalTrasladosBaseIVA8'=>'Base IVA 8%','TotalTrasladosImpuestoIVA8'=>'IVA 8%','TotalTrasladosBaseIVA0'=>'Base IVA 0%','TotalTrasladosImpuestoIVA0'=>'IVA 0%','TotalTrasladosBaseIVAExento'=>'Base exenta de IVA'];
        $out='<h3>Totales de pagos · MXN</h3><table class="values">';
        foreach (($d['totales'] ?? []) as $key=>$valor) $out.='<tr><td>'.self::e($labels[$key] ?? $key).'</td><td class="money">'.$this->dinero($valor,'MXN').'</td></tr>';
        return $out.'</table>';
    }

    private function relaciones(array $d): string
    {
        if (($d['relaciones'] ?? [])===[]) return '';
        $rows=[];
        foreach ($d['relaciones'] as $r) $rows[]=[$r['tipo'] ?? '',$r['uuid'] ?? ''];
        return '<h3>Documentos relacionados</h3>'.$this->tabla(['Tipo de relación','CFDI relacionado'],[20,80],$rows);
    }

    private function certificacion(array $d): string
    {
        $out='';
        if (($d['estado'] ?? '')!=='timbrado') return '<table><tr><td><h2>Certificación fiscal</h2><p class="pending">Pendiente de certificación. Este documento aún no cuenta con timbre fiscal.</p>'.$this->campo('Observaciones',$d['observaciones'] ?? '').'</td></tr></table>';
        $f=$d['fiscales'] ?? [];$qr=$this->qr($d);
        $out.='<table class="fiscal"><thead><tr><th colspan="2" style="text-align:left;padding-left:0"><h2>Certificación fiscal</h2></th></tr></thead><tbody><tr><td width="18%">'.($qr!==''?'<img class="qr" src="'.self::atributo($qr).'">':'').'</td><td><table><tr><td colspan="2">'.$this->campo('Folio fiscal (UUID)', $f['uuid'] ?? '').'</td></tr><tr><td>'.$this->campo('Fecha de certificación', $f['fecha_certificacion'] ?? '').'</td><td>'.$this->campo('RFC del PAC', $f['rfc_proveedor'] ?? '').'</td></tr><tr><td>'.$this->campo('N.º de certificado del emisor', $f['certificado_emisor'] ?? '').'</td><td>'.$this->campo('N.º de certificado del SAT', $f['certificado_sat'] ?? '').'</td></tr></table></td></tr></tbody></table>';
        $out.='<p class="small">Observaciones: '.(self::texto($d['observaciones'] ?? '')===''?'—':self::e($d['observaciones'])).'</p>';
        foreach (['cadena_original'=>'Cadena original del complemento de certificación digital del SAT','cfdi'=>'Sello digital del CFDI','sat'=>'Sello digital del SAT'] as $key=>$label) $out.='<h3 class="small">'.$label.'</h3><div class="seal">'.self::e($d['sellos'][$key] ?? '',16).'</div>';
        return $out;
    }

    private function qr(array $d): string
    {
        $url=self::texto($d['qr_url'] ?? '');
        if ($url==='') return '';
        $parts=parse_url($url);
        if (($parts['scheme'] ?? '')!=='https' || ($parts['host'] ?? '')!=='verificacfdi.facturaelectronica.sat.gob.mx' || ($parts['path'] ?? '')!=='/default.aspx' || isset($parts['user']) || isset($parts['pass']) || isset($parts['port']) || isset($parts['fragment'])) throw new InvalidArgumentException('El QR no corresponde al verificador del SAT.');
        return (new QRCode(new QROptions(['outputType'=>QRCode::OUTPUT_IMAGE_PNG,'imageBase64'=>true,'scale'=>4])))->render($url);
    }

    private function tabla(array $heads, array $widths, array $rows, array $right=[]): string
    {
        $out='<table class="grid"><thead><tr>';
        foreach ($heads as $i=>$head) $out.='<th width="'.$widths[$i].'%">'.self::e($head).'</th>';
        $out.='</tr></thead><tbody>';
        foreach ($rows as $row) {
            $out.='<tr>';
            foreach ($row as $i=>$value) $out.='<td'.(in_array($i,$right,true)?' class="money"':'').'>'.self::e($value).'</td>';
            $out.='</tr>';
        }
        return $out.'</tbody></table>';
    }

    private function campo(string $label, mixed $value): string
    {
        return '<div class="label">'.self::e($label).'</div><div class="detail">'.(self::texto($value)===''?'—':self::e($value)).'</div>';
    }
    private function dinero(mixed $value, string $currency, bool $escape=true): string
    {
        $value=_importe_pdf::formatear($value,$currency);
        return $escape?self::e($value):$value;
    }
    private static function texto(mixed $value): string {return is_scalar($value)?(string)$value:'';}
    private static function atributo(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8');
    }
    private static function e(mixed $value, int $corte=80): string
    {
        $value=self::texto($value);
        // Cortes invisibles solamente en texto; jamás en rutas, atributos o entidades HTML.
        $value=preg_replace('/([^\s]{'.$corte.'})/u', '$1'."\u{200B}", $value) ?? $value;
        return nl2br(self::atributo($value), false);
    }
    private function limpiar(string $dir): void
    {
        if (!is_dir($dir)) return;
        foreach (new \FilesystemIterator($dir,\FilesystemIterator::SKIP_DOTS) as $entry) {
            if ($entry->isDir()&&!$entry->isLink()) $this->limpiar($entry->getPathname()); else @unlink($entry->getPathname());
        }
        @rmdir($dir);
    }
}
