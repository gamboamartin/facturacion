<?php
declare(strict_types=1);
$raiz=dirname(__DIR__,2);
$loader=require (getenv('PDF_VENDOR') ?: $raiz.'/vendor').'/autoload.php';
$loader->addPsr4('gamboamartin\\facturacion\\models\\',$raiz.'/orm',true);
$destino=$argv[1] ?? sys_get_temp_dir().'/finarq-pdf-20261202';
if (!is_dir($destino) && !mkdir($destino,0700,true)) {throw new RuntimeException('No se pudo crear la carpeta de pruebas.');}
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
foreach (['factura','nota_credito','complemento_pago','factura_extensa','complemento_extenso','pendiente','sellos_extensos','campos_extensos','sin_conceptos'] as $caso) {
 $d=$base;$d['tipo_documento']=str_starts_with($caso,'complemento')?'complemento_pago':($caso==='nota_credito'?'nota_credito':'factura');
 $p=['fecha'=>'2026-12-02T10:00:00','forma_pago'=>'03','moneda'=>'MXN','tipo_cambio'=>'1','monto'=>'1160.00','impuestos'=>[['tipo'=>'Traslado','base'=>'1000.00','impuesto'=>'002','factor'=>'Tasa','tasa'=>'0.160000','importe'=>'160.00']],
 'doctos'=>[['uuid'=>'99999999-8888-4777-8666-555555555555','serie'=>'A','folio'=>'000001','moneda'=>'MXN','equivalencia'=>'1','objeto_impuesto'=>'02','parcialidad'=>'1','saldo_anterior'=>'2320.00','importe_pagado'=>'1160.00','saldo_insoluto'=>'1160.00','impuestos'=>[]]]];
 $d['pagos']=[$p];$d['totales']=['MontoTotalPagos'=>'1160.00','TotalTrasladosBaseIVA16'=>'1000.00','TotalTrasladosImpuestoIVA16'=>'160.00'];
 if ($caso==='factura_extensa') {for($i=2;$i<=65;$i++) {$c=$base['conceptos'][0];$c['descripcion']='Concepto '.$i.': '.str_repeat('Descripción extensa con acentos y detalle profesional. ',8);$d['conceptos'][]=$c;}}
 if ($caso==='complemento_extenso') {$d['pagos']=array_fill(0,8,$p);foreach($d['pagos'] as &$pago){$pago['doctos']=array_fill(0,9,$p['doctos'][0]);}unset($pago);}
 if ($caso==='pendiente') {$d['estado']='pendiente';$d['fiscales']=[];$d['sellos']=[];$d['qr_url']='';}
 if ($caso==='sellos_extensos') {$d['sellos']=array_fill_keys(['cfdi','sat','cadena_original'],str_repeat('ABCDEF0123456789',650));}
 if ($caso==='sin_conceptos') {$d['conceptos']=[];$d['impuestos']=[];}
 if ($caso==='campos_extensos') {$d['folio']=str_repeat('FOLIO',45);$d['emisor']['direccion']=str_repeat('Domicilio amplio de prueba. ',180);$d['pago']['condiciones']=str_repeat('Condiciones de pago detalladas. ',180);$d['conceptos'][0]['descripcion']='Caracteres literales <script> & \"cotización\" 漢字';}
 if ($d['tipo_documento']!=='complemento_pago') {$d['qr_url']=str_replace('tt=1160.000000','tt=953.330000',$d['qr_url']);}
 $pdf=(new \gamboamartin\facturacion\models\_PDF\finarq\_documento())->render($d);
 if (!str_starts_with($pdf,'%PDF-') || strlen($pdf)<10000) {throw new RuntimeException('PDF inválido: '.$caso);}
 file_put_contents($destino.'/'.$caso.'.pdf',$pdf);
 echo $caso.' '.strlen($pdf).PHP_EOL;
}
$renderer=new \gamboamartin\facturacion\models\_PDF\finarq\_documento();
foreach (['tipo','qr'] as $invalido) {
 $d=$base;$d['tipo_documento']=$invalido==='tipo'?'desconocido':'factura';
 if ($invalido==='qr') {$d['qr_url']='https://example.invalid/externo';}
 try {$renderer->render($d);throw new LogicException('Se aceptó entrada inválida: '.$invalido);}
 catch (InvalidArgumentException|RuntimeException $e) {echo 'RECHAZADO '.$invalido.PHP_EOL;}
}
foreach (['factura','nota_credito'] as $tipo) {
 $d=$base;$d['tipo_documento']=$tipo;
 if (!str_starts_with($renderer->render($d),'%PDF-')) {throw new LogicException('Estado compartido entre renderizados.');}
}
