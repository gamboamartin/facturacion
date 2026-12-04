<?php
declare(strict_types=1);
// Fixtures totalmente sintéticos: ningún acceso a configuración, BD, SMTP o PAC.
require dirname(__DIR__).'/pdf_finarq/renderizar.php';
require dirname(__DIR__).'/regresion/pdf_complemento/fixture.php';
use gamboamartin\facturacion\models\_PDF\finarq\_documento;
use gamboamartin\facturacion\models\_datos_pdf_complemento;
foreach (['gutell','gutell_extensa','gutell_pendiente'] as $caso) {
    $d=$base;$d['tipo_documento']='factura';
    $d['conceptos'][0]['valor_unitario']='1000.123456';
    if ($caso==='gutell_extensa') {
        for($i=2;$i<=60;$i++) {
            $c=$d['conceptos'][0];$c['descripcion']='CONCEPTO-QA-'.$i.' '.str_repeat('Servicio dinámico con información extensa. ',6);
            $d['conceptos'][]=$c;
        }
    }
    if($caso==='gutell_pendiente') {$d['estado']='pendiente';$d['fiscales']=[];$d['sellos']=[];$d['qr_url']='';}
    file_put_contents($destino.'/'.$caso.'.pdf',(new _documento(null,null,'gutell'))->render($d));
}
$xml=xmlComplementoPrueba();
$xml=str_replace('<c:Complemento>','<c:Conceptos><c:Concepto ClaveProdServ="10102030" Cantidad="1" ClaveUnidad="ACT" Descripcion="Pago QA dinámico" ValorUnitario="0" Importe="0" ObjetoImp="01"/></c:Conceptos><c:Complemento>',$xml);
$d=_datos_pdf_complemento::desde_xml($xml);
file_put_contents($destino.'/finarq_cp_multimoneda.pdf',(new _documento())->render($d));
foreach($d['pagos'] as &$pago) {
    $original=$pago['doctos'][0];$pago['doctos']=[];
    for($i=1;$i<=36;$i++) {$row=$original;$row['folio']='DOC-QA-'.$i;$pago['doctos'][]=$row;}
}unset($pago);
file_put_contents($destino.'/finarq_cp_extenso.pdf',(new _documento())->render($d));
echo "PASS_FIXTURES_GUTELL_FINARQ\n";

// Logo sintético: se conserva la proporción y se repite en las continuaciones.
$imagen=imagecreatetruecolor(240,80);$fondo=imagecolorallocate($imagen,255,255,255);imagefill($imagen,0,0,$fondo);
$azul=imagecolorallocate($imagen,16,39,72);imagestring($imagen,5,20,25,'LOGO QA', $azul);
$rutaLogo=$destino.'/logo-qa.png';imagepng($imagen,$rutaLogo);imagedestroy($imagen);
$logo=['ruta'=>$rutaLogo,'ancho'=>240,'alto'=>80,'tipo'=>'PNG'];
$d=$base;$d['tipo_documento']='factura';$d['conceptos'][0]['valor_unitario']='1000.123456';
file_put_contents($destino.'/gutell_logo.pdf',(new _documento(perfil:'gutell',logoEmisor:$logo))->render($d));

foreach(['gutell_nc','gutell_nc_extensa'] as $caso){
 $d=$base;$d['tipo_documento']='nota_credito';$d['conceptos'][0]['valor_unitario']='1000.123456';
 if($caso==='gutell_nc_extensa')for($i=2;$i<=60;$i++){$c=$d['conceptos'][0];$c['descripcion']='CONCEPTO-QA-'.$i.' '.str_repeat('Servicio dinámico con información extensa. ',6);$d['conceptos'][]=$c;}
 file_put_contents($destino.'/'.$caso.'.pdf',(new _documento(perfil:'gutell',logoEmisor:$logo))->render($d));
}
foreach(['gutell_cp_multimoneda','gutell_cp_extenso'] as $caso){
 $d=_datos_pdf_complemento::desde_xml($xml);
 if($caso==='gutell_cp_extenso')foreach($d['pagos']as&$pago){$original=$pago['doctos'][0];$pago['doctos']=[];for($i=1;$i<=36;$i++){$row=$original;$row['folio']='DOC-QA-'.$i;$pago['doctos'][]=$row;}}unset($pago);
 file_put_contents($destino.'/'.$caso.'.pdf',(new _documento(perfil:'gutell',logoEmisor:$logo))->render($d));
}
