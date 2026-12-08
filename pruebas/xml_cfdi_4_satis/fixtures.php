<?php
declare(strict_types=1);
/** Datos exclusivamente ficticios; no contiene certificados, claves ni documentos de clientes. */
function qaXmlDatos(string $tipo):array
{
    $base=(object)['tipo_de_comprobante'=>$tipo,'moneda'=>'MXN','total'=>'116.00','sub_total'=>'100.00','exportacion'=>'01','lugar_expedicion'=>'01000','folio'=>['I'=>'TEST1','E'=>'NC1','P'=>'CP1'][$tipo],'serie'=>'QA','fecha'=>'2026-12-08T12:00:00'];
    if($tipo!=='P'){$base->forma_pago='03';$base->metodo_pago='PUE';}
    $emisor=(object)['rfc'=>'AAA010101AAA','nombre'=>'EMISOR FICTICIO QA','regimen_fiscal'=>'601'];
    $receptor=(object)['rfc'=>'BBB010101BBB','nombre'=>'RECEPTOR FICTICIO QA','domicilio_fiscal_receptor'=>'01000','regimen_fiscal_receptor'=>'601','uso_cfdi'=>'G03'];
    $traslado=(object)['base'=>'100.00','impuesto'=>'002','tipo_factor'=>'Tasa','tasa_o_cuota'=>'0.160000','importe'=>'16.00'];
    $concepto=(object)['clave_prod_serv'=>'01010101','cantidad'=>'1','clave_unidad'=>'E48','descripcion'=>'Servicio QA á & "especial"','valor_unitario'=>'100.00','importe'=>'100.00','objeto_imp'=>'02','impuestos'=>[(object)['traslados'=>[clone $traslado]]]];
    $impuestos=(object)['total_impuestos_trasladados'=>'16.00','traslados'=>[clone $traslado]];
    $relacionados=(object)['tipo_relacion'=>'01','relaciones'=>[(object)['uuid'=>'11111111-1111-4111-8111-111111111111']]];
    $dr=(object)['id_documento'=>'11111111-1111-4111-8111-111111111111','folio'=>'TEST1','moneda_dr'=>'MXN','equivalencia_dr'=>'1.000000','num_parcialidad'=>'1','imp_saldo_ant'=>'116','imp_pagado'=>'116','imp_saldo_insoluto'=>'0','objeto_imp_dr'=>'02','impuestos_dr'=>[(object)['traslados_dr'=>[(object)['traslado_dr'=>[(object)['base_dr'=>'100','impuesto_dr'=>'002','tipo_factor_dr'=>'Tasa','tasa_o_cuota_dr'=>'0.16','importe_dr'=>'16']]]]]]];
    $pago=(object)['fecha_pago'=>'2026-12-08T11:00:00','forma_de_pago_p'=>'03','moneda_p'=>'MXN','tipo_cambio_p'=>'1','monto'=>'116','docto_relacionado'=>[$dr],'impuestos_p'=>[(object)['traslados_p'=>[(object)['traslado_p'=>[(object)['base_p'=>'100','impuesto_p'=>'002','tipo_factor_p'=>'Tasa','tasa_o_cuota_p'=>'0.16','importe_p'=>'16']]]]]]];
    $pagos=(object)['total_traslados_base_iva_16'=>'100','total_traslados_impuesto_iva_16'=>'16','monto_total_pagos'=>'116','pagos'=>[$pago]];
    return compact('base','emisor','receptor','concepto','impuestos','relacionados','pagos');
}
function qaXmlGenerar(string $tipo):string
{
    $d=qaXmlDatos($tipo);$f=new \gamboamartin\xml_cfdi_4\cfdis();
    $r=match($tipo){
        'I'=>$f->ingreso($d['base'],[$d['concepto']],$d['emisor'],$d['impuestos'],$d['receptor']),
        'E'=>$f->completo_nota_credito($d['base'],[$d['concepto']],$d['emisor'],$d['impuestos'],$d['receptor'],$d['relacionados']),
        'P'=>$f->complemento_pago($d['base'],$d['emisor'],$d['pagos'],$d['receptor']),
    };
    if(!is_string($r)||\gamboamartin\errores\errores::$error)throw new RuntimeException('No se generó el documento sintético '.$tipo);
    return $r;
}
function qaXmlDoc(string $texto):DOMDocument
{
    if(str_contains($texto,'<!DOCTYPE')||str_contains($texto,'<!ENTITY'))throw new RuntimeException('DTD prohibido en fixture.');
    $d=new DOMDocument();$d->preserveWhiteSpace=false;if(!$d->loadXML($texto,LIBXML_NONET))throw new RuntimeException('XML sintético no legible.');return$d;
}
/** Proyección completa: namespace, nodo, todos sus atributos y orden de hijos; no es validación XSD. */
function qaXmlArbol(DOMElement $n):array
{
    $attrs=[];foreach($n->attributes as$a)if($a->namespaceURI!=='http://www.w3.org/2000/xmlns/')$attrs[$a->nodeName]=$a->value;ksort($attrs);
    $hijos=[];foreach($n->childNodes as$h){if($h instanceof DOMElement)$hijos[]=qaXmlArbol($h);elseif(trim($h->textContent)!=='')throw new RuntimeException('Texto inesperado en árbol.');}
    return ['nodo'=>$n->nodeName,'namespace'=>$n->namespaceURI,'attrs'=>$attrs,'hijos'=>$hijos];
}
