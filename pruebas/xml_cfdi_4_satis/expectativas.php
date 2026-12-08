<?php
declare(strict_types=1);
/** Árboles esperados escritos por lectura del contrato; no se extraen de la salida bajo prueba. */
function qaXmlNodo(string $n,array $attrs=[],array $hijos=[]):array
{
    ksort($attrs);return['nodo'=>$n,'namespace'=>str_starts_with($n,'pago20:')?'http://www.sat.gob.mx/Pagos20':'http://www.sat.gob.mx/cfd/4','attrs'=>$attrs,'hijos'=>$hijos];
}
function qaXmlEsperado(string $tipo):array
{
    $root=['Version'=>'4.0','Fecha'=>'2026-12-08T12:00:00','Folio'=>['I'=>'TEST1','E'=>'NC1','P'=>'CP1'][$tipo],'Serie'=>'QA','LugarExpedicion'=>'01000','Exportacion'=>'01','TipoDeComprobante'=>$tipo,'Moneda'=>$tipo==='P'?'XXX':'MXN','SubTotal'=>$tipo==='P'?'0':'100.00','Total'=>$tipo==='P'?'0':'116.00','xsi:schemaLocation'=>'http://www.sat.gob.mx/cfd/4 http://www.sat.gob.mx/sitio_internet/cfd/4/cfdv40.xsd'.($tipo==='P'?' http://www.sat.gob.mx/Pagos20 http://www.sat.gob.mx/sitio_internet/cfd/Pagos/Pagos20.xsd':'')];
    if($tipo!=='P')$root+=['FormaPago'=>'03','MetodoPago'=>'PUE'];
    $h=[];
    if($tipo==='E')$h[]=qaXmlNodo('cfdi:CfdiRelacionados',['TipoRelacion'=>'01'],[qaXmlNodo('cfdi:CfdiRelacionado',['UUID'=>'11111111-1111-4111-8111-111111111111'])]);
    $h[]=qaXmlNodo('cfdi:Emisor',['Rfc'=>'AAA010101AAA','Nombre'=>'EMISOR FICTICIO QA','RegimenFiscal'=>'601']);
    $h[]=qaXmlNodo('cfdi:Receptor',['Rfc'=>'BBB010101BBB','Nombre'=>'RECEPTOR FICTICIO QA','DomicilioFiscalReceptor'=>'01000','RegimenFiscalReceptor'=>'601','UsoCFDI'=>$tipo==='P'?'CP01':'G03']);
    $traslado=['Base'=>'100.00','Impuesto'=>'002','TipoFactor'=>'Tasa','TasaOCuota'=>'0.160000','Importe'=>'16.00'];
    $concepto=$tipo==='P'?['ClaveProdServ'=>'84111506','Cantidad'=>'1','ClaveUnidad'=>'ACT','Descripcion'=>'Pago','ValorUnitario'=>'0','Importe'=>'0','ObjetoImp'=>'01']:['ClaveProdServ'=>'01010101','Cantidad'=>'1','ClaveUnidad'=>'E48','Descripcion'=>'Servicio QA á & "especial"','ValorUnitario'=>'100.00','Importe'=>'100.00','ObjetoImp'=>'02'];
    $h[]=qaXmlNodo('cfdi:Conceptos',[],[qaXmlNodo('cfdi:Concepto',$concepto,$tipo==='P'?[]:[qaXmlNodo('cfdi:Impuestos',[],[qaXmlNodo('cfdi:Traslados',[],[qaXmlNodo('cfdi:Traslado',$traslado)])])])]);
    if($tipo!=='P')$h[]=qaXmlNodo('cfdi:Impuestos',['TotalImpuestosTrasladados'=>'16.00'],[qaXmlNodo('cfdi:Traslados',[],[qaXmlNodo('cfdi:Traslado',$traslado)])]);
    if($tipo==='P'){
        $dr=qaXmlNodo('pago20:DoctoRelacionado',['IdDocumento'=>'11111111-1111-4111-8111-111111111111','Folio'=>'TEST1','MonedaDR'=>'MXN','EquivalenciaDR'=>'1','NumParcialidad'=>'1','ImpSaldoAnt'=>'116.00','ImpPagado'=>'116.00','ImpSaldoInsoluto'=>'0.00','ObjetoImpDR'=>'02'],[qaXmlNodo('pago20:ImpuestosDR',[],[qaXmlNodo('pago20:TrasladosDR',[],[qaXmlNodo('pago20:TrasladoDR',['BaseDR'=>'100.00','ImpuestoDR'=>'002','TipoFactorDR'=>'Tasa','TasaOCuotaDR'=>'0.160000','ImporteDR'=>'16.00'])])])]);
        $ip=qaXmlNodo('pago20:ImpuestosP',[],[qaXmlNodo('pago20:TrasladosP',[],[qaXmlNodo('pago20:TrasladoP',['BaseP'=>'100.00','ImpuestoP'=>'002','TipoFactorP'=>'Tasa','TasaOCuotaP'=>'0.160000','ImporteP'=>'16.00'])])]);
        $p=qaXmlNodo('pago20:Pago',['FechaPago'=>'2026-12-08T11:00:00','FormaDePagoP'=>'03','MonedaP'=>'MXN','TipoCambioP'=>'1','Monto'=>'116.00'],[$dr,$ip]);
        $h[]=qaXmlNodo('cfdi:Complemento',[],[qaXmlNodo('pago20:Pagos',['Version'=>'2.0'],[qaXmlNodo('pago20:Totales',['TotalTrasladosBaseIVA16'=>'100.00','TotalTrasladosImpuestoIVA16'=>'16.00','MontoTotalPagos'=>'116.00']),$p])]);
    }
    return qaXmlNodo('cfdi:Comprobante',$root,$h);
}
