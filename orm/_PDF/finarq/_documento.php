<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models\_PDF\finarq;

use Mpdf\Mpdf;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Mpdf\Output\Destination;
use RuntimeException;

/** Representación impresa: consume datos resueltos, sin consultar ni modificar documentos. */
final class _documento
{
    private const IZQUIERDA = 15.0;
    private const ANCHO = 180.0;
    private const LIMITE = 262.0;
    private Mpdf $pdf;
    private float $y = 34.0;
    private array $datos = [];

    public function __construct(private readonly ?string $plantilla = null, private readonly ?string $tempDir = null,
                                private readonly string $perfil = 'finarq', private readonly ?array $logoEmisor = null) {}

    public function render(array $datos): string
    {
        $tipo = $datos['tipo_documento'] ?? 'complemento_pago';
        if (!in_array($this->perfil,['finarq','gutell'],true)
            || ($this->perfil === 'gutell' && $tipo !== 'factura')) {
            throw new \InvalidArgumentException('El perfil PDF no corresponde al comprobante.');
        }
        $this->datos=$datos;
        $this->datos['tipo_documento']=$tipo;
        $predeterminada=$this->referencia()
            ? dirname(__DIR__,2).'/plantillas/comercial-neutro.pdf'
            : dirname(__DIR__,3).'/plantillas/finarq/documento.pdf';
        $template = realpath($this->plantilla ?? $predeterminada);
        if ($template === false || !is_file($template) || !is_readable($template)) {
            throw new RuntimeException('No está disponible la plantilla del documento FINARQ.');
        }
        $base = $this->tempDir ?? sys_get_temp_dir();
        $cache = rtrim($base, '/').'/finarq-pdf-'.bin2hex(random_bytes(12));
        if (!is_dir($base) || !is_writable($base) || !mkdir($cache, 0700)) {
            throw new RuntimeException('No fue posible preparar el espacio temporal del PDF.');
        }
        try {
            $tipo = $datos['tipo_documento'] ?? 'complemento_pago';
            if (!in_array($tipo, ['factura','nota_credito','complemento_pago'], true)) {
                throw new \InvalidArgumentException('Tipo de documento FINARQ no admitido.');
            }
            $this->datos = $datos;
            $this->datos['tipo_documento'] = $tipo;
            $this->pdf = new Mpdf(['mode'=>'utf-8', 'format'=>'Letter', 'tempDir'=>$cache,
                'default_font'=>'dejavusans', 'default_font_size'=>7, 'margin_left'=>15,
                'margin_right'=>15, 'margin_top'=>55, 'margin_bottom'=>12]);
            $this->pdf->SetAutoPageBreak(false);
            $this->pdf->SetTitle($this->nombre().' '.$this->texto($datos['folio'] ?? ''));
            $this->pdf->SetAuthor($this->perfil === 'gutell' ? $this->texto($datos['emisor']['nombre'] ?? '') : 'FINARQ');
            $this->pdf->setSourceFile($template);
            $pagina = $this->pdf->importPage(1);
            $size = $this->pdf->getTemplateSize($pagina);
            if (abs($size['width']-215.9)>1 || abs($size['height']-279.4)>1) {
                throw new RuntimeException('La plantilla FINARQ debe tener tamaño Letter vertical.');
            }
            $this->pdf->SetPageTemplate($pagina);
            $this->pagina();
            if (($datos['estado'] ?? '') === 'pendiente') {
                $this->textoFluido('COMPROBANTE PENDIENTE DE TIMBRAR', 8, true);
                $this->y += 2;
            }
            $folio = $this->texto($datos['folio'] ?? '');
            $this->fuente($folio, 7.5);
            if ($this->pdf->GetStringWidth($folio)>96) {
                $this->textoFluido('Folio: '.$folio, 7.5, true);
            }
            $this->partes();
            if ($tipo === 'complemento_pago') {
                $this->conceptos();
                foreach (($datos['pagos'] ?? []) as $indice=>$pago) {
                    $this->pago($pago, $indice+1, count($datos['pagos']));
                }
                $this->resumenComplementoReferencia();
            } else {
                $this->conceptos();
                $this->impuestosComprobante();
                $this->resumen();
            }
            $this->relaciones();
            $this->fiscales();
            return $this->pdf->Output('', Destination::STRING_RETURN);
        } finally {
            $this->limpiar($cache);
        }
    }

    private function nombre(): string
    {
        return match ($this->datos['tipo_documento']) {
            'factura'=>'Factura', 'nota_credito'=>'Nota de crédito', default=>'Complemento de pago'
        };
    }

    private function pagina(): void
    {
        if ($this->referencia()) { $this->paginaReferencia(); return; }
        $this->pdf->AddPage();
        // La plantilla limpia conserva únicamente la marca original; los datos se recomponen.
        $this->pdf->SetFillColor(255,255,255);
        $this->pdf->Rect(0,0,158,50,'F');
        $this->pdf->Rect(0,49,216,231,'F');
        $this->celda(15,18,140,10,$this->nombre(),22,false);
        $this->celda(15,12,140,4,'REPRESENTACIÓN IMPRESA DEL CFDI',7,true);
        $folio=$this->texto($this->datos['folio'] ?? '');
        $this->fuente('Folio: '.$folio,8,true);
        $visible=$this->pdf->GetStringWidth('Folio: '.$folio)>100?'Folio en el detalle':('Folio: '.$folio);
        $this->celda(15,34,100,5,$visible,8,true);
        $this->celda(15,44,135,4,'Emisión: '.$this->texto($this->datos['fecha_emision'] ?? ''),7);
        $this->pdf->SetDrawColor(177,192,211);
        $this->pdf->Line(15,51,195,51);
        $this->celda(15,269,160,4,'Este documento es una representación impresa de un CFDI.',6);
        $this->celda(175,269,20,4,'Página '.$this->pdf->PageNo(),6,false,'R');
        $this->y=56;
        if ($this->pdf->PageNo()>1) {
            $this->textoFluido(mb_strtoupper($this->nombre()).' - CONTINUACIÓN',7,true);
            $this->y+=2;
        }
    }

    private function conceptos(): void
    {
        $filas=[];
        foreach (($this->datos['conceptos'] ?? []) as $c) {
            $descripcion=$this->texto($c['descripcion'] ?? '');
            if (($c['descuento'] ?? '') !== '' && (float)$c['descuento'] !== 0.0) {
                $descripcion.="\nDescuento: ".$this->numero($c['descuento']);
            }
            $filas[]=[ $c['cantidad'] ?? '', $c['unidad'] ?? '', $c['clave'] ?? '',
                $descripcion, $c['objeto_impuesto'] ?? '',
                $this->numero($c['valor_unitario'] ?? ''), $this->numero($c['importe'] ?? '') ];
        }
        if (!$this->referencia()) $this->titulo('CONCEPTOS');
        $this->tabla(['Cant','Unidad','Clave','Descripción','Obj impuesto','Valor Unitario','Importe'],
            [10.3,13.3,18.9,52.2,36.3,26.5,22.5],$filas);
        $this->y+=$this->referencia()?4:6;
    }

    /** Desglose recibido del XML; no agrupa tasas ni interpreta códigos como totales. */
    private function impuestosComprobante(bool $forzar = false): void
    {
        if ($this->perfil === 'gutell' && !$forzar) return;
        $impuestos=$this->datos['impuestos'] ?? [];
        if ($impuestos===[]) {return;}
        $this->titulo('DESGLOSE DE IMPUESTOS');
        $filas=[];
        foreach ($impuestos as $impuesto) {$filas[]=$this->filaImpuesto($impuesto,'Comprobante');}
        $this->tabla(['Tipo de impuesto','Base','Impuesto','Tipo de factor','Tasa o cuota','Importe'],
            [35,25,30,30,30,30],$filas);
        $this->y+=5;
    }

    private function resumen(): void
    {
        if ($this->perfil === 'gutell') { $this->resumenGutell(); return; }
        $this->resumenComun();
    }

    private function resumenComun(): void
    {
        $this->titulo('PAGO E IMPORTES');
        $p=$this->datos['pago'] ?? [];
        $campos=[];
        foreach (['forma'=>'Forma de pago','metodo'=>'Método de pago','moneda'=>'Moneda',
            'tipo_cambio'=>'Tipo de cambio','condiciones'=>'Condiciones','exportacion'=>'Exportación'] as $k=>$label) {
            if ($this->texto($p[$k] ?? '') !== '') {$campos[]=$label.': '.$this->texto($p[$k]);}
        }
        $lineas=0;
        foreach ($campos as $campo) {$lineas+=count($this->lineas($campo,90,7));}
        $compacto=$lineas<=10;
        if ($compacto) {$this->asegurar(max(36,$lineas*3.5));}
        $inicio=$this->y;
        foreach ($campos as $campo) {$this->textoFluido($campo,7,false,$compacto?90:180);}
        $fin=$this->y;
        if ($compacto) {$this->y=$inicio;} else {$this->asegurar(33);$fin=$this->y;}
        $i=$this->datos['importes'] ?? [];
        foreach (['subtotal'=>'Subtotal','descuento'=>'Descuento','traslados'=>'Impuestos trasladados',
            'retenciones'=>'Impuestos retenidos','total'=>'TOTAL'] as $k=>$label) {
            $this->celda(110,$this->y,50,5,$label,7.5,$k==='total');
            $this->celda(160,$this->y,35,5,$this->numero($i[$k] ?? ''),8,$k==='total','R');
            $this->y+=6;
        }
        $this->y=max($fin,$this->y)+3;
        foreach (['importe_letra'=>'Importe con letra','observaciones'=>'Observaciones'] as $k=>$label) {
            if ($this->texto($this->datos[$k] ?? '') !== '') {
                $this->y+=2;$this->textoFluido($label.': '.$this->texto($this->datos[$k]),7);
            }
        }
        $this->y+=5;
    }

    /** Los diseños nuevos comparten tablas, medición, paginado y datos; FC/NC FINARQ conservan su estilo. */
    private function referencia(): bool
    {
        return $this->perfil === 'gutell' || ($this->datos['tipo_documento'] ?? '') === 'complemento_pago';
    }

    private function paginaReferencia(): void
    {
        $this->pdf->AddPage();
        $this->pdf->SetFillColor(255,255,255);
        $this->pdf->Rect(0,0,216,280,'F');
        $this->celda(15,15,140,4,$this->datos['tipo_documento'] === 'factura' ? 'COMPROBANTE DE INGRESO' : 'COMPROBANTE DE PAGO',6.4,true,'L',[16,39,72]);
        $this->celda(15,23,148,11,$this->nombre(),$this->datos['tipo_documento'] === 'factura'?23:21);
        if ($this->perfil === 'finarq') {
            $logo=dirname(__DIR__,3).'/img/finarq/logo.png';
            if (!is_file($logo)) throw new RuntimeException('No está disponible la marca del formato FINARQ.');
            $this->pdf->Image($logo,166,5,30,26.7);
        }
        if ($this->perfil === 'gutell' && $this->logoEmisor !== null) {
            $caja = \gamboamartin\facturacion\models\_logo_pdf::caja($this->logoEmisor, 30, 26.7);
            if ($caja['ancho'] > 0 && $caja['alto'] > 0) {
                $this->pdf->Image($this->logoEmisor['ruta'], 166 + (30 - $caja['ancho']) / 2,
                    5 + (26.7 - $caja['alto']) / 2, $caja['ancho'], $caja['alto'], $this->logoEmisor['tipo']);
            }
        }
        $this->celda(15,37,36,4,'Folio',7,true);
        $this->celda(57,37,102,4,'Fecha y hora de emisión',7,true);
        $folio=$this->texto($this->datos['folio'] ?? '');
        $this->fuente($folio,7);
        $visible=$this->pdf->GetStringWidth($folio)>39 ? 'Folio en el detalle' : $folio;
        $this->celda(15,42,39,4,$visible,7);
        $this->celda(57,42,105,4,$this->texto($this->datos['fecha_emision'] ?? ''),7);
        $this->celda(15,269,160,4,'Este documento es una representación impresa de un CFDI.',6);
        $this->celda(176,269,19,4,'Página '.$this->pdf->PageNo(),6,false,'R');
        $this->y=$this->datos['tipo_documento'] === 'factura'?56:49;
        if ($this->pdf->PageNo()>1) {
            $this->textoFluido(mb_strtoupper($this->nombre()).' - CONTINUACIÓN',7,true);
            $this->y+=2;
        }
    }

    private function partesReferencia(): void
    {
        $emisor=$this->datos['emisor'] ?? [];
        $receptor=$this->datos['receptor'] ?? [];
        $inicio=$this->y;
        $fin=$inicio;
        foreach ([[15,89,'EMISOR',$emisor],[110,85,'RECEPTOR',$receptor]] as [$x,$w,$titulo,$parte]) {
            $this->celda($x,$inicio,$w,4,$titulo,7,true,'L',[16,39,72]);
            $y=$inicio+6;
            foreach (['nombre'=>'','rfc'=>'RFC','regimen'=>'Régimen fiscal','direccion'=>'','cp'=>'CP',
                'uso_cfdi'=>'Uso de CFDI','telefono'=>'Teléfono'] as $campo=>$label) {
                $valor=$this->texto($parte[$campo] ?? '');
                if ($valor==='') continue;
                $texto=$label!==''?$label.': '.$valor:$valor;
                $lineas=$this->lineas($texto,$w,7,$campo==='nombre');
                foreach ($lineas as $linea) {
                    if ($y+3.5>self::LIMITE) throw new RuntimeException('Los datos del emisor o receptor exceden el área disponible.');
                    $this->celda($x,$y,$w,3.5,$linea,7,$campo==='nombre');$y+=3.8;
                }
            }
            $fin=max($fin,$y);
        }
        $this->y=max($inicio+27,$fin+5);
    }

    private function pagoReferencia(array $pago,int $numero,int $total): void
    {
        $this->asegurar(33);
        $this->titulo('DATOS DEL PAGO'.($total>1?' '.$numero.' DE '.$total:''));
        foreach ([
            ['Fecha de pago',$pago['fecha'] ?? '',15,84],
            ['Forma de pago',$pago['forma_pago'] ?? '',100,95],
            ['Moneda del pago',$pago['moneda'] ?? '',15,64],
            ['Tipo de cambio',$pago['tipo_cambio'] ?? '',80,54],
            ['Monto recibido',\gamboamartin\facturacion\models\_importe_pdf::formatear($pago['monto'] ?? '',$this->texto($pago['moneda'] ?? '')),135,60]
        ] as $i=>[$label,$valor,$x,$ancho]) {
            $y=$this->y+($i>=2?8:0);
            $this->celda($x,$y,$ancho,3.5,$label,6.5);
            $this->bloque($this->texto($valor),$x,$y+3.5,$ancho,7);
        }
        $this->y+=18;
        $this->titulo('DOCUMENTOS RELACIONADOS');
        $filas=[];
        foreach (($pago['doctos'] ?? []) as $d) {
            $filas[] = [$d['uuid'] ?? '',$d['serie'] ?? '',$d['folio'] ?? '',$d['moneda'] ?? '',
                $d['equivalencia'] ?? '',$d['parcialidad'] ?? '',\gamboamartin\facturacion\models\_importe_pdf::formatear($d['saldo_anterior'] ?? '',$this->texto($d['moneda'] ?? '')),
                \gamboamartin\facturacion\models\_importe_pdf::formatear($d['importe_pagado'] ?? '',$this->texto($d['moneda'] ?? '')),\gamboamartin\facturacion\models\_importe_pdf::formatear($d['saldo_insoluto'] ?? '',$this->texto($d['moneda'] ?? ''))];
        }
        $this->tabla(['Folio fiscal (UUID)','Serie','Folio','Moneda','Equiv.','Núm. de parcialidad',
            'Saldo anterior','Importe pagado','Saldo insoluto'],[50,9,13,15,18,18,20,19,18],$filas);
        $this->y+=3;
        $this->titulo('IMPUESTOS DEL PAGO');
        $filas=[];
        foreach (($pago['impuestos'] ?? []) as $impuesto) $filas[]=$this->filaImpuesto($impuesto,'Pago '.$numero,$this->texto($pago['moneda'] ?? ''));
        $cabeceras=['Tipo de impuesto','Base','Impuesto','Tipo de factor','Tasa o cuota','Importe'];
        $this->tabla($cabeceras,[35,25,30,30,30,30],$filas);
        $filas=[];
        foreach (($pago['doctos'] ?? []) as $i=>$docto) {
            foreach (($docto['impuestos'] ?? []) as $impuesto) $filas[]=$this->filaImpuesto($impuesto,'Documento '.($i+1),$this->texto($docto['moneda'] ?? ''));
        }
        if ($filas!==[]) {
            $this->y+=4;$this->titulo('IMPUESTOS DE DOCUMENTOS RELACIONADOS');
            $this->tabla($cabeceras,[35,25,30,30,30,30],$filas);
        }
        $this->y+=3;
    }

    private function resumenGutell(): void
    {
        $p=$this->datos['pago'] ?? [];$impuestos=$this->datos['impuestos'] ?? [];
        $campos=[];
        foreach (['forma'=>'Forma','metodo'=>'Método','condiciones'=>'Condiciones','moneda'=>'Moneda',
            'tipo_cambio'=>'Tipo de cambio','exportacion'=>'Exportación'] as $campo=>$label) {
            if ($this->texto($p[$campo] ?? '')!=='') $campos[]=$label.': '.$this->texto($p[$campo]);
        }
        $lineas=0;foreach($campos as $c)$lineas+=count($this->lineas($c,89,7));
        if ($lineas>14 || count($impuestos)>8) {
            $this->impuestosComprobante(true);$this->resumenComun();return;
        }
        $this->asegurar(max(43,$lineas*3.5+16));$inicio=$this->y;
        $this->celda(15,$inicio,89,4,'PAGO',7,true);$this->y+=6;
        foreach($campos as $c)$this->textoFluido($c,7,false,89);
        $fin=$this->y;
        $this->y=$inicio;$i=$this->datos['importes'] ?? [];
        $filas=[['Subtotal',$i['subtotal'] ?? ''],['Descuento',$i['descuento'] ?? '']];
        $hayTraslados=false;$hayRetenciones=false;
        foreach ($impuestos as $impuesto) {
            $codigo=$this->texto($impuesto['impuesto'] ?? '');
            $label=match($codigo){'001'=>'ISR','002'=>'IVA','003'=>'IEPS',default=>$codigo};
            $retencion=str_contains(mb_strtolower($this->texto($impuesto['tipo'] ?? '')),'ret');
            if ($retencion) $hayRetenciones=true; else $hayTraslados=true;
            $filas[]=[$label.($retencion?' retenido':''),$impuesto['importe'] ?? ''];
        }
        if (!$hayTraslados) $filas[]=['Impuestos trasladados',$i['traslados'] ?? ''];
        if (!$hayRetenciones) $filas[]=['Impuestos retenidos',$i['retenciones'] ?? ''];
        $filas[]=['TOTAL',$i['total'] ?? ''];
        foreach($filas as [$label,$valor]) {
            if ($label==='TOTAL') {$this->pdf->SetDrawColor(177,192,211);$this->pdf->Line(120,$this->y,195,$this->y);$this->y+=1;}
            $this->celda(120,$this->y,44,5,$label,7.3,$label==='TOTAL');
            $this->celda(164,$this->y,31,5,$this->numero($valor),7.5,$label==='TOTAL','R');$this->y+=5;
        }
        $this->y=max($fin,$this->y)+3;
        foreach ($impuestos as $impuesto) {
            $this->textoFluido($this->texto($impuesto['tipo'] ?? '').' '.$this->texto($impuesto['impuesto'] ?? '')
                .' · Base '.$this->numero($impuesto['base'] ?? '').' · '.$this->texto($impuesto['factor'] ?? '')
                .' '.$this->texto($impuesto['tasa'] ?? '').' · Importe '.$this->numero($impuesto['importe'] ?? ''),6);
        }
        foreach(['importe_letra'=>'Importe con letra','observaciones'=>'Observaciones'] as $campo=>$label) {
            if($this->texto($this->datos[$campo] ?? '')!=='')$this->textoFluido($label.': '.$this->texto($this->datos[$campo]),6.5);
        }
        $this->y+=5;
    }

    private function resumenComplementoReferencia(): void
    {
        $this->asegurar(23);
        $this->celda(15,$this->y,90,4,'Tipo de comprobante: '.$this->texto($this->datos['tipo_comprobante'] ?? ''),7);
        $this->celda(120,$this->y,50,4,'Total del comprobante',7);
        $this->celda(170,$this->y,25,4,$this->numero($this->datos['total_comprobante'] ?? ''),7,false,'R');
        $this->y+=4;
        $this->celda(15,$this->y,90,4,'Moneda del comprobante: '.$this->texto($this->datos['moneda_comprobante'] ?? ''),7);
        $this->celda(120,$this->y,75,4,'MONTO TOTAL DE PAGOS (MXN)',7,true);
        $this->y+=4;
        $this->celda(150,$this->y,45,5,\gamboamartin\facturacion\models\_importe_pdf::formatear($this->datos['totales']['MontoTotalPagos'] ?? '','MXN'),9,true,'R');
        $this->y+=5;
        $otros=$this->datos['totales'] ?? [];unset($otros['MontoTotalPagos']);
        if ($otros!==[]) {
            $this->titulo('RESUMEN DE IMPUESTOS EN MXN');
            foreach ($otros as $campo=>$valor) $this->textoFluido($campo.': '.\gamboamartin\facturacion\models\_importe_pdf::formatear($valor,'MXN'),6.5);
            $this->y+=4;
        }
    }

    private function relacionesReferencia(): void
    {
        $relaciones=$this->datos['relaciones'] ?? [];
        if ($this->datos['tipo_documento'] !== 'factura' && $relaciones===[]) return;
        $this->asegurar(13);
        if ($relaciones===[]) {
            $this->textoFluido('Tipo de relación: —',6.6,true);
            $this->textoFluido('CFDI relacionados: —',6.6);
        } else {
            $this->titulo('CFDI RELACIONADOS');
            foreach ($relaciones as $r) $this->textoFluido('Tipo de relación: '.$this->texto($r['tipo'] ?? '').' · '.$this->texto($r['uuid'] ?? ''),6.5);
        }
        $this->y+=4;
    }

    private function fiscalesReferencia(): void
    {
        $this->asegurar(35);
        $this->pdf->SetDrawColor(177,192,211);$this->pdf->Line(15,$this->y,195,$this->y);
        $this->y+=4;
        $this->celda(43,$this->y,152,6,'Certificación fiscal',11,true);$this->y+=8;
        if (($this->datos['estado'] ?? '')!=='timbrado') {
            $this->textoFluido('Pendiente de certificación. Este documento aún no cuenta con timbre fiscal.',7);
            return;
        }
        $f=$this->datos['fiscales'] ?? [];
        $inicio=$this->y;$qr=$this->qr();
        if ($qr!=='') $this->pdf->Image($qr,15,$inicio,22,22);
        foreach (['uuid'=>'Folio SAT','fecha_certificacion'=>'Fecha y hora de certificación'] as $campo=>$label) {
            $this->bloque($label.': '.$this->texto($f[$campo] ?? ''),43,$this->y,152,7);$this->y+=6;
        }
        $this->bloque('CERTIFICADO DEL EMISOR: '.$this->texto($f['certificado_emisor'] ?? ''),43,$this->y,73,6);
        $this->bloque('CERTIFICADO DEL SAT: '.$this->texto($f['certificado_sat'] ?? ''),120,$this->y,75,6);
        $this->y=max($this->y+8,$inicio+24);
        foreach (['cadena_original'=>'Cadena original del complemento de certificación digital del SAT',
            'cfdi'=>'Sello digital del CFDI','sat'=>'Sello del SAT'] as $campo=>$label) {
            $this->titulo($label);
            $this->textoFluido($this->texto($this->datos['sellos'][$campo] ?? ''),5.8,false,180,$label);
            $this->y+=3;
        }
    }

    private function asegurar(float $alto): bool
    {
        if ($this->y+$alto<=self::LIMITE) { return false; }
        $this->pagina();
        return true;
    }

    private function titulo(string $texto,float $ancho=180): void
    {
        $this->asegurar(10);
        $this->pdf->SetDrawColor(180,204,229);
        $this->pdf->SetLineWidth(0.15);
        if (!$this->referencia()) $this->pdf->Line(15,$this->y-2,15+$ancho,$this->y-2);
        $this->celda(15,$this->y,$ancho,4,$texto,$this->referencia()?7:8.3,true,'L',[16,39,72]);
        $this->y += 5;
    }

    private function partes(): void
    {
        if ($this->referencia()) { $this->partesReferencia(); return; }
        $emisor = $this->datos['emisor'] ?? [];
        $receptor = $this->datos['receptor'] ?? [];
        $longitud=0;
        foreach ([$emisor,$receptor] as $parte) {
            foreach ($parte as $valor) {$longitud+=count($this->lineas($this->texto($valor),67,7));}
        }
        if ($longitud>55) {
            foreach (['EMISOR'=>$emisor,'RECEPTOR'=>$receptor] as $titulo=>$parte) {
                $this->titulo($titulo);
                foreach (['nombre'=>'Razón social','rfc'=>'RFC','regimen'=>'Régimen fiscal','cp'=>'Código postal',
                    'uso_cfdi'=>'Uso CFDI','direccion'=>'Domicilio','telefono'=>'Teléfono'] as $campo=>$label) {
                    $valor=$this->texto($parte[$campo] ?? '');
                    if ($valor!=='') {$this->textoFluido($label.': '.$valor,7,false,180,$titulo);}
                }
                $this->y+=4;
            }
            return;
        }
        $inicio = $this->y;
        $fin = $inicio;
        foreach ([[15,105,'EMISOR',$emisor],[128,67,'RECEPTOR',$receptor]] as [$x,$w,$titulo,$parte]) {
            $this->celda($x,$inicio,$w,4,$titulo,8.3,true,'L',[16,39,72]);
            $y = $inicio+6;
            $campos = [[$this->texto($parte['nombre'] ?? ''),true],
                [$this->etiqueta('RFC',$parte['rfc'] ?? ''),false],
                [$this->etiqueta('Régimen fiscal',$parte['regimen'] ?? ''),false],
                [$this->etiqueta($titulo==='EMISOR'?'Lugar de expedición: CP':'Domicilio fiscal: CP',$parte['cp'] ?? ''),false],
                [$this->etiqueta('Uso CFDI',$parte['uso_cfdi'] ?? ''),false],
                [$this->texto($parte['direccion'] ?? ''),false],
                [$this->etiqueta('Teléfono',$parte['telefono'] ?? ''),false]];
            foreach ($campos as [$texto,$bold]) {
                if ($texto==='') { continue; }
                foreach ($this->lineas($texto,$w,7,$bold) as $linea) {
                    if ($y+3.5>self::LIMITE) { throw new RuntimeException('Los datos del emisor o receptor exceden el área disponible.'); }
                    $this->celda($x,$y,$w,3.5,$linea,7,$bold);
                    $y += 3.5;
                }
            }
            $fin = max($fin,$y);
        }
        $this->y = max(66,$fin+6);
    }

    private function pago(array $pago, int $numero, int $total): void
    {
        if ($this->referencia()) { $this->pagoReferencia($pago,$numero,$total); return; }
        $this->asegurar(47);
        $this->titulo('DETALLE DEL PAGO'.($total>1?' '.$numero.' DE '.$total:''));
        $inicio = $this->y;
        $this->pdf->SetFillColor(244,246,250);
        $this->pdf->RoundedRect(140,$inicio-6,55,22,2,'F');
        $this->celda(143,$inicio-4,49,4,'MONTO DEL PAGO',7.5,true,'R',[16,39,72]);
        $monto = \gamboamartin\facturacion\models\_importe_pdf::formatear($pago['monto'] ?? '',$this->texto($pago['moneda'] ?? '')).' '.$this->texto($pago['moneda'] ?? '');
        $this->bloque(trim($monto),143,$inicio+2,49,9,true,'R');
        $fin = $inicio;
        foreach ([[15,68,'Fecha de pago',$pago['fecha'] ?? ''],[86,49,'Moneda',$pago['moneda'] ?? ''],
            [15,68,'Forma de pago',$pago['forma_pago'] ?? ''],[86,49,'Tipo de cambio',$pago['tipo_cambio'] ?? '']] as $i=>[$x,$w,$label,$value]) {
            $y = $inicio+($i>=2?11:0);
            $this->celda($x,$y,$w,3,$label,6.5,false,'L',[64,77,96]);
            $fin = max($fin,$this->bloque($this->texto($value),$x,$y+3.4,$w,7.5));
        }
        $this->y = max($inicio+30,$fin+5);
        $doctos = $pago['doctos'] ?? [];
        if ($doctos!==[]) {
            $this->titulo(count($doctos)===1?'DOCUMENTO PAGADO':'DOCUMENTOS PAGADOS');
            foreach ($doctos as $docto) {
                $this->asegurar(26);
                $this->textoFluido('UUID del documento: '.$this->texto($docto['uuid'] ?? ''),6.5);
                $this->y += 1;
                $serie = trim($this->texto($docto['serie'] ?? ''));
                $folio = trim($this->texto($docto['folio'] ?? ''));
                $this->tabla(['Serie / Folio','Moneda','Equivalencia','Objeto de impuesto','Parcialidad','Saldo anterior','Importe pagado','Saldo insoluto'],
                    [21,16,25,23,25,23,23,24],[[trim($serie.($serie!==''&&$folio!==''?' / ':'').$folio),
                    $docto['moneda'] ?? '',$docto['equivalencia'] ?? '',$docto['objeto_impuesto'] ?? '',$docto['parcialidad'] ?? '',
                    \gamboamartin\facturacion\models\_importe_pdf::formatear($docto['saldo_anterior'] ?? '',$this->texto($docto['moneda'] ?? '')),\gamboamartin\facturacion\models\_importe_pdf::formatear($docto['importe_pagado'] ?? '',$this->texto($docto['moneda'] ?? '')),\gamboamartin\facturacion\models\_importe_pdf::formatear($docto['saldo_insoluto'] ?? '',$this->texto($docto['moneda'] ?? ''))]]);
                $this->y += 3;
            }
        }
        $this->asegurar(29);
        $this->titulo('INFORMACIÓN DE IMPUESTOS');
        $filas=[];
        foreach ($doctos as $i=>$docto) {
            foreach (($docto['impuestos'] ?? []) as $impuesto) {
                $filas[]=$this->filaImpuesto($impuesto,'Documento '.($i+1),$this->texto($docto['moneda'] ?? ''));
            }
        }
        foreach (($pago['impuestos'] ?? []) as $impuesto) {$filas[]=$this->filaImpuesto($impuesto,'Pago '.$numero,$this->texto($pago['moneda'] ?? ''));}
        $this->tabla(['Tipo de impuesto','Base','Impuesto','Tipo de factor','Tasa o cuota','Importe'],[35,25,30,30,30,30],$filas);
        $this->y += 5;
    }

    private function filaImpuesto(array $i,string $ambito,string $moneda = ''): array
    {
        $codigo=$this->texto($i['impuesto'] ?? '');
        $etiqueta=match($codigo) {'001'=>'001 ISR','002'=>'002 IVA','003'=>'003 IEPS',default=>$codigo};
        return [$this->texto($i['tipo'] ?? '').' - '.$ambito,\gamboamartin\facturacion\models\_importe_pdf::formatear($i['base'] ?? '',$moneda!==''?$moneda:($this->texto($this->datos['moneda_comprobante'] ?? 'MXN'))),$etiqueta,
            $i['factor'] ?? '',$i['tasa'] ?? '',\gamboamartin\facturacion\models\_importe_pdf::formatear($i['importe'] ?? '',$moneda!==''?$moneda:($this->texto($this->datos['moneda_comprobante'] ?? 'MXN')))];
    }

    /** Las filas que exceden una página se continúan con cabecera repetida; no se recortan. */
    private function tabla(array $cabeceras,array $anchos,array $filas): void
    {
        $minimo=($cabeceras[0] ?? '')==='Cant'?($this->referencia()?8.0:14.0):7.0;
        $dibujar=function(float $alto)use($anchos):void {
            $this->pdf->SetDrawColor(170,188,211);
            $this->pdf->SetLineWidth(0.15);
            $x=15.0;
            foreach ($anchos as $ancho) {
                $this->pdf->Rect($x,$this->y,$ancho,$alto,'D');
                $x+=$ancho;
            }
        };
        $header=function()use($cabeceras,$anchos,$minimo,$dibujar):void {
            $lineas=[];
            foreach ($cabeceras as $i=>$texto) {$lineas[$i]=$this->lineas($texto,$anchos[$i]-2,$this->referencia()&&count($cabeceras)===9?6.2:6.7,true);}
            $alto=max(8.5,max(array_map('count',$lineas))*3.5+2);
            $this->asegurar($alto+$minimo);
            $dibujar($alto);
            $x=15.0;
            foreach ($cabeceras as $i=>$texto) {
                $y=$this->y+($alto-count($lineas[$i])*3.5)/2;
                foreach ($lineas[$i] as $linea) {
                    $this->celda($x+1,$y,$anchos[$i]-2,3.5,$linea,$this->referencia()&&count($cabeceras)===9?6.2:6.7,true,'C',[16,39,72]);
                    $y+=3.5;
                }
                $x+=$anchos[$i];
            }
            $this->y+=$alto;
        };
        $header();
        if ($filas===[]) {$dibujar($minimo);$this->y+=$minimo;return;}
        foreach ($filas as $fila) {
            $lines=[];$fonts=[];$sizes=[];
            foreach ($fila as $i=>$texte) {
                $texte=$this->texto($texte);
                $sizes[$i]=$this->referencia()&&count($cabeceras)===9&&$i===0?6.0:6.5;
                $lines[$i]=$this->lineas($texte,$anchos[$i]-2,$sizes[$i]);
                $fonts[$i]=$this->familia($texte);
            }
            $max=max(array_map('count',$lines));$offset=0;
            while ($offset<$max) {
                $restante=self::LIMITE-$this->y;
                $available=$restante<$minimo?0:(int)floor(($restante-2)/3.2);
                if ($available<1) {$this->pagina();$header();continue;}
                $take=min($max-$offset,$available);
                $alto=max($minimo,$take*3.2+2);
                $dibujar($alto);$x=15.0;
                foreach ($fila as $i=>$_) {
                    foreach (array_slice($lines[$i],$offset,$take) as $j=>$linea) {
                        $this->celda($x+1,$this->y+1+$j*3.2,$anchos[$i]-2,3.2,$linea,$sizes[$i],false,$this->referencia()&&count($cabeceras)===7&&$i===3?'L':'C',null,$fonts[$i]);
                    }
                    $x+=$anchos[$i];
                }
                $this->y+=$alto;$offset+=$take;
                if ($offset<$max) {$this->pagina();$header();}
            }
        }
    }

    private function relaciones(): void
    {
        if ($this->referencia()) { $this->relacionesReferencia(); return; }
        $relaciones=$this->datos['relaciones'] ?? [];
        $this->asegurar(10);$this->pdf->SetFillColor(244,246,250);$this->pdf->RoundedRect(15,$this->y,180,9,2,'F');
        $this->celda(17,$this->y+2,75,5,'TIPO DE RELACIÓN',8,true,'L',[16,39,72]);
        $this->celda(112,$this->y+2,80,5,'CFDI relacionados',7,false,'R',[64,77,96]);$this->y+=11;
        foreach ($relaciones as $relacion) {$this->textoFluido($this->texto($relacion['tipo'] ?? '').' - '.$this->texto($relacion['uuid'] ?? ''),7);}
        $totales=$this->datos['tipo_documento']==='complemento_pago' ? ($this->datos['totales'] ?? []) : [];
        if ($totales!==[]) {
            $this->y+=3;
            $this->titulo('TOTALES DEL COMPLEMENTO');
            $labels=['MontoTotalPagos'=>'Monto total de pagos','TotalRetencionesIVA'=>'Retención IVA',
                'TotalRetencionesISR'=>'Retención ISR','TotalRetencionesIEPS'=>'Retención IEPS',
                'TotalTrasladosBaseIVA16'=>'Base IVA 16%','TotalTrasladosImpuestoIVA16'=>'IVA 16%',
                'TotalTrasladosBaseIVA8'=>'Base IVA 8%','TotalTrasladosImpuestoIVA8'=>'IVA 8%',
                'TotalTrasladosBaseIVA0'=>'Base IVA 0%','TotalTrasladosImpuestoIVA0'=>'IVA 0%',
                'TotalTrasladosBaseIVAExento'=>'Base exenta de IVA'];
            foreach (array_chunk($totales,3,true) as $grupo) {
                $fin=$this->y;$i=0;$this->asegurar(12);
                foreach($grupo as $campo=>$valor){$fin=max($fin,$this->bloque(($labels[$campo] ?? $campo).': '.$this->numero($valor),15+$i*60,$this->y,58,6.5));$i++;}
                $this->y=$fin+1;
            }
        }
        $this->y+=3;
    }

    private function fiscales(): void
    {
        if ($this->referencia()) { $this->fiscalesReferencia(); return; }
        $this->titulo('DATOS FISCALES Y CERTIFICACIÓN SAT');
        if (($this->datos['estado'] ?? '') !== 'timbrado') {
            $this->textoFluido('Pendiente de certificación. Este documento aún no cuenta con timbre fiscal.',7);
            return;
        }
        $f=$this->datos['fiscales'] ?? [];
        foreach (['uuid'=>'UUID / Folio fiscal','fecha_certificacion'=>'Fecha y hora de certificación','certificado_emisor'=>'No. certificado emisor',
            'certificado_sat'=>'No. certificado SAT','rfc_proveedor'=>'RFC del proveedor de certificación'] as $key=>$label) {
            $this->textoFluido($label.': '.$this->texto($f[$key] ?? ''),6.6);
        }
        $this->y+=3;
        $sellos=$this->datos['sellos'] ?? [];
        $this->asegurar(46);
        $this->titulo('SELLO DIGITAL DEL CFDI');
        $inicio=$this->y;
        $paginaQr=$this->pdf->PageNo();
        $qr=$this->qr();
        if($qr!=='') {
            $this->celda(157,$inicio-6,38,4,'QR FISCAL SAT',7,true,'C',[16,39,72]);
            $this->pdf->Image($qr,158,$inicio,35,35);
        }
        $this->textoFluido($this->texto($sellos['cfdi'] ?? ''),6.1,false,138,'SELLO DIGITAL DEL CFDI');
        $this->y+=2;
        $this->titulo('SELLO DIGITAL DEL SAT',138);
        $this->textoFluido($this->texto($sellos['sat'] ?? ''),6.1,false,138,'SELLO DIGITAL DEL SAT');
        if($this->pdf->PageNo()===$paginaQr && $qr!=='') {$this->y=max($this->y,$inicio+37);}
        $this->y+=3;
        $this->titulo('CADENA ORIGINAL DEL COMPLEMENTO DE CERTIFICACIÓN DIGITAL DEL SAT');
        $this->textoFluido($this->texto($sellos['cadena_original'] ?? ''),6.1,false,180,'CADENA ORIGINAL DEL COMPLEMENTO DE CERTIFICACIÓN DIGITAL DEL SAT');
    }

    private function qr(): string
    {
        if (($this->datos['estado'] ?? '')!=='timbrado') {return '';}
        $url=$this->texto($this->datos['qr_url'] ?? '');
        if($url!=='') {
            $parts=parse_url($url);
            if(($parts['scheme'] ?? '')!=='https' || ($parts['host'] ?? '')!=='verificacfdi.facturaelectronica.sat.gob.mx'
                || ($parts['path'] ?? '')!=='/default.aspx' || isset($parts['user']) || isset($parts['pass']) || isset($parts['port']) || isset($parts['fragment'])) {
                throw new RuntimeException('La dirección del QR fiscal no corresponde al verificador del SAT.');
            }
            return (new QRCode(new QROptions(['outputType'=>QRCode::OUTPUT_IMAGE_PNG,'imageBase64'=>true,'scale'=>4])))->render($url);
        }
        return '';
    }

    private function bloque(string $texto,float $x,float $y,float $ancho,float $size,bool $bold=false,string $align='L'): float
    {
        $family=$this->familia($texto);
        foreach ($this->lineas($texto,$ancho,$size,$bold) as $linea) {$this->celda($x,$y,$ancho,3.5,$linea,$size,$bold,$align,null,$family);$y+=3.5;}
        return $y;
    }

    private function textoFluido(string $texto,float $size=7,bool $bold=false,float $ancho=180,string $continuacion=''): void
    {
        $family=$this->familia($texto);$alto=$size<6.3?2.8:3.5;
        foreach ($this->lineas($texto,$ancho,$size,$bold) as $linea) {
            if ($this->asegurar($alto) && $continuacion!=='') {$this->titulo($continuacion.' (CONTINUACIÓN)');}
            $this->celda(15,$this->y,$ancho,$alto,$linea,$size,$bold,'L',null,$family);$this->y+=$alto;
        }
    }

    private function lineas(string $texto,float $ancho,float $size,bool $bold=false): array
    {
        $this->fuente($texto,$size,$bold);$lineas=[];
        foreach (explode("\n",str_replace(["\r\n","\r"],"\n",$texto)) as $parrafo) {
            $linea='';
            foreach (preg_split('/(\s+)/u',$parrafo,-1,PREG_SPLIT_DELIM_CAPTURE|PREG_SPLIT_NO_EMPTY) ?: [] as $palabra) {
                if ($linea!=='' && $this->pdf->GetStringWidth($linea.$palabra)>$ancho-0.5) {$lineas[]=rtrim($linea);$linea='';}
                if ($this->pdf->GetStringWidth($palabra)>$ancho-0.5) {
                    foreach (preg_split('//u',$palabra,-1,PREG_SPLIT_NO_EMPTY) ?: [] as $char) {
                        if ($linea!==''&&$this->pdf->GetStringWidth($linea.$char)>$ancho-0.5) {$lineas[]=rtrim($linea);$linea='';}
                        $linea.=$char;
                    }
                } else {$linea.=$linea===''?ltrim($palabra):$palabra;}
            }
            $lineas[]=rtrim($linea);
        }
        return $lineas ?: [''];
    }

    private function celda(float $x,float $y,float $w,float $h,string $texto,float $size,bool $bold=false,string $align='L',?array $color=null,?string $family=null): void
    {
        $this->pdf->SetFont($family ?? $this->familia($texto),$bold&&($family ?? $this->familia($texto))!=='sun-exta'?'B':'',$size);
        $this->pdf->SetTextColor(...($color ?? [33,45,62]));$this->pdf->SetXY($x,$y);$this->pdf->Cell($w,$h,$texto,0,0,$align);
    }

    private function fuente(string $texto,float $size,bool $bold=false): void
    {
        $family=$this->familia($texto);$this->pdf->SetFont($family,$bold&&$family!=='sun-exta'?'B':'',$size);
    }

    private function familia(string $texto): string {return preg_match('/[\x{2e80}-\x{9fff}]/u',$texto)?'sun-exta':'dejavusans';}
    private function texto(mixed $valor): string {return is_scalar($valor)?(string)$valor:'';}
    private function etiqueta(string $nombre,mixed $valor): string {$v=$this->texto($valor);return $v===''?'':$nombre.': '.$v;}
    private function numero(mixed $valor): string
    {
        return \gamboamartin\facturacion\models\_importe_pdf::formatear($valor,
            $this->texto($this->datos['pago']['moneda'] ?? $this->datos['moneda_comprobante'] ?? 'MXN'));
    }

    private function limpiar(string $directorio): void
    {
        if (!is_dir($directorio)) {return;}
        foreach (new \FilesystemIterator($directorio,\FilesystemIterator::SKIP_DOTS) as $entry) {
            if ($entry->isDir()&&!$entry->isLink()) {$this->limpiar($entry->getPathname());} else {@unlink($entry->getPathname());}
        }
        @rmdir($directorio);
    }
}
