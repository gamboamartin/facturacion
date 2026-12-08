<?php
declare(strict_types=1);
// Comprobantes sintéticos. Sin configuración privada, BD, correo o PAC.
$raiz=dirname(__DIR__,2);
$loader=require (getenv('PDF_VENDOR') ?: $raiz.'/vendor').'/autoload.php';
$loader->addPsr4('gamboamartin\\facturacion\\models\\',$raiz.'/orm',true);
require $raiz.'/pruebas/regresion/pdf_complemento/fixture.php';
use gamboamartin\facturacion\models\_PDF\ivitec\_documento;
use gamboamartin\facturacion\models\_datos_pdf_complemento;
use gamboamartin\facturacion\models\_formato_pdf_comprobante;
use gamboamartin\facturacion\models\_formato_pdf_complemento;
$destino=$argv[1];
if (!is_dir($destino) && !mkdir($destino,0700,true)) throw new RuntimeException('Sin carpeta de pruebas');
$base=['folio'=>'A-000042','fecha_emision'=>'2026-12-02T12:30:00','estado'=>'timbrado',
 'emisor'=>['nombre'=>'EMISOR DEMOSTRACIÓN SA DE CV','rfc'=>'AAA010101AAA','regimen'=>'601 General de Ley Personas Morales','cp'=>'45010','direccion'=>'Calle Ejemplo 123, Zapopan, Jalisco','telefono'=>'3312345678'],
 'receptor'=>['nombre'=>'CLIENTE DE PRUEBA & ASOCIADOS','rfc'=>'BBB010101BBB','regimen'=>'601','cp'=>'44100','uso_cfdi'=>'G03 Gastos en general','direccion'=>'Domicilio de prueba, Guadalajara, Jalisco'],
 'fiscales'=>['uuid'=>'11111111-2222-4333-8444-555555555555','fecha_certificacion'=>'2026-12-02T12:31:00','certificado_emisor'=>'00001000000712345678','certificado_sat'=>'00001000000787654321','rfc_proveedor'=>'AAA010101AAA'],
 'sellos'=>['cfdi'=>str_repeat('AbCdEf0123456789',22),'sat'=>str_repeat('ZyXwVu9876543210',22),'cadena_original'=>'||1.1|11111111-2222-4333-8444-555555555555|2026-12-02T12:31:00|'.str_repeat('SELLO',70).'||'],
 'qr_url'=>'https://verificacfdi.facturaelectronica.sat.gob.mx/default.aspx?id=11111111-2222-4333-8444-555555555555&re=AAA010101AAA&rr=BBB010101BBB&tt=1160.000000&fe=12345678',
 'relaciones'=>[['tipo'=>'01 Nota de crédito de los documentos relacionados','uuid'=>'99999999-8888-4777-8666-555555555555']],
 'pago'=>['forma'=>'03 Transferencia electrónica de fondos','metodo'=>'PUE Pago en una sola exhibición','moneda'=>'MXN','tipo_cambio'=>'1','condiciones'=>'Contado','exportacion'=>'01 No aplica'],
 'impuestos'=>[['tipo'=>'Retención','base'=>'1000.00','impuesto'=>'001','factor'=>'Tasa','tasa'=>'0.100000','importe'=>'100.00'],['tipo'=>'Retención','base'=>'1000.00','impuesto'=>'002','factor'=>'Tasa','tasa'=>'0.106667','importe'=>'106.67']],
 'importes'=>['subtotal'=>'1000.00','descuento'=>'0.00','traslados'=>'160.00','retenciones'=>'206.67','total'=>'953.33'],
 'importe_letra'=>'NOVECIENTOS CINCUENTA Y TRES PESOS 33/100 M.N.','observaciones'=>'Documento sintético para validar el formato; no tiene efectos fiscales.',
 'conceptos'=>[['cantidad'=>'1','unidad'=>'E48 Unidad de servicio','clave'=>'80101500','descripcion'=>'Servicios profesionales de consultoría y arquitectura financiera.','objeto_impuesto'=>'02 Sí objeto de impuesto','valor_unitario'=>'1000.00','importe'=>'1000.00','descuento'=>'0.00']]];

$base['conceptos'][0]['identificacion']='SERV-QA-42';
$base['conceptos'][0]['valor_unitario']='1000.123456';
foreach (['factura','nota_credito'] as $tipo) {
 foreach (['normal','extensa','pendiente'] as $modo) {
  $d=$base;$d['tipo_documento']=$tipo;
  if($modo==='extensa') for($i=2;$i<=60;$i++) {
   $c=$base['conceptos'][0];$c['descripcion']='CONCEPTO-IVITEC-'.$i.' '.str_repeat('Descripción amplia con acentos y detalle del servicio. ',5);$d['conceptos'][]=$c;
  }
  if($modo==='pendiente') {$d['estado']='pendiente';$d['fiscales']=[];$d['sellos']=[];$d['qr_url']='';}
  file_put_contents($destino.'/'.$tipo.'_'.$modo.'.pdf',(new _documento())->render($d));
 }
}
foreach(['multimoneda','extenso','pendiente'] as $modo) {
 $xml=xmlComplementoPrueba($modo!=='pendiente');
 $xml=str_replace('Moneda="XXX"','Moneda="XXX" Exportacion="01"',$xml);
 $xml=str_replace('Monto="730.00"','Monto="730.00" NumOperacion="OP-QA-042"',$xml);
 $d=_datos_pdf_complemento::desde_xml($xml);
 $d['tipo_documento']='complemento_pago';
 if($modo==='extenso') foreach($d['pagos']as &$pago){$original=$pago['doctos'][0];$pago['doctos']=[];for($i=1;$i<=36;$i++){$row=$original;$row['folio']='DOC-IVITEC-'.$i;$pago['doctos'][]=$row;}}unset($pago);
 file_put_contents($destino.'/complemento_'.$modo.'.pdf',(new _documento())->render($d));
}
$config=(object)['formato_pdf_factura'=>'ivitec','formato_pdf_nota_credito'=>'ivitec','formato_pdf_complemento_pago'=>'ivitec'];
if (_formato_pdf_comprobante::seleccionar($config,'fc_factura')!=='ivitec'
 || _formato_pdf_comprobante::seleccionar($config,'fc_nota_credito')!=='ivitec'
 || _formato_pdf_complemento::seleccionar($config)!=='ivitec') throw new RuntimeException('Selectores IVITEC no disponibles');
$independiente=(object)['formato_pdf_factura'=>'ivitec'];
if (_formato_pdf_comprobante::seleccionar($independiente,'fc_nota_credito')!=='estandar'
 || _formato_pdf_complemento::seleccionar($independiente)!=='estandar') throw new RuntimeException('Selector cruza módulos');
foreach(['finarq','gutell','aguaban','estandar'] as $perfil) {
 $c=(object)['formato_pdf_factura'=>$perfil,'formato_pdf_nota_credito'=>$perfil,'formato_pdf_complemento_pago'=>$perfil];
 if(_formato_pdf_comprobante::seleccionar($c,'fc_factura')!==$perfil
 ||_formato_pdf_comprobante::seleccionar($c,'fc_nota_credito')!==$perfil
 ||_formato_pdf_complemento::seleccionar($c)!==$perfil) throw new RuntimeException('Selección ajena alterada');
}
echo "PASS_SELECTORES_INDEPENDIENTES\n";
$rechazado=false;
try{$d=$base;$d['tipo_documento']='nomina';(new _documento())->render($d);}catch(InvalidArgumentException $e){$rechazado=true;}
if(!$rechazado)throw new RuntimeException('Tipo inválido aceptado');
echo "PASS_TIPO_INVALIDO\n";
