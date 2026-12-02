<?php
declare(strict_types=1);
use gamboamartin\facturacion\models\_datos_pdf_finarq;
use PHPUnit\Framework\TestCase;
final class DatosPdfFinarqTest extends TestCase
{
 protected function setUp():void{
  require_once RAIZ_REPOSITORIO_PRUEBAS.'/orm/_datos_pdf_complemento.php';
  require_once RAIZ_REPOSITORIO_PRUEBAS.'/orm/_datos_pdf_finarq.php';
  require_once __DIR__.'/fixture.php';
 }
 private function adaptar(?array$args=null,string$tabla='fc_factura'):array{
  [$f,$d,$rel,$em,$re]=$args??facturaFinarqPrueba($tabla);
  return _datos_pdf_finarq::desde_factura($f,$tabla,$tabla==='fc_factura'?'fc_partida':'fc_partida_nc',$d,$rel,$em,$re,'45020','/tmp/qr-ficticio.png');
 }
 public function testMapeaSerieFolioYMetadatosDeNombreSinUsarUuid():void{
  $r=$this->adaptar();self::assertSame('F-000042',$r['folio']);self::assertSame('F000042',$r['nombre_documento']);self::assertSame('218.40',$r['total_comprobante']);self::assertNotSame($r['fiscales']['uuid'],$r['folio']);
 }
 public function testFolioConSerieIntegradaNoSeDuplica():void{
  $a=facturaFinarqPrueba();$a[0]['fc_factura_folio']='F-000042';self::assertSame('F-000042',$this->adaptar($a)['folio']);
 }
 public function testEmisionYCertificacionMantienenFechasDiferentes():void{
  $r=$this->adaptar();self::assertSame('2026-12-02T10:11:12',$r['fecha_emision']);self::assertSame('2026-12-02T10:15:00',$r['fiscales']['fecha_certificacion']);
 }
 public function testConservaDatosFiscalesYSellosSinCambiarCadena():void{
  $r=$this->adaptar();self::assertSame('timbrado',$r['estado']);self::assertSame('00000000000000000001',$r['fiscales']['certificado_emisor']);self::assertSame('00000000000000000002',$r['fiscales']['certificado_sat']);self::assertSame('CCC010101CCC',$r['fiscales']['rfc_proveedor']);self::assertSame('||CADENA ORIGINAL FICTICIA||',$r['sellos']['cadena_original']);
 }
 public function testPendienteNoInventaUuidSellosCertificadosNiQr():void{
  $a=facturaFinarqPrueba();$a[1]->folio_fiscal='-----';$r=$this->adaptar($a);self::assertSame('pendiente',$r['estado']);foreach($r['fiscales']as$v)self::assertSame('',$v);foreach($r['sellos']as$v)self::assertSame('',$v);self::assertSame('',$r['qr']);self::assertSame('',$r['qr_url']);
 }
 public function testQrUsaTotalComprobanteRfcYUltimosOchoCaracteresSello():void{
  $r=$this->adaptar();parse_str((string)parse_url($r['qr_url'],PHP_URL_QUERY),$q);self::assertSame('218.400000',$q['tt']);self::assertSame('AAA010101AAA',$q['re']);self::assertSame('BBB010101BBB',$q['rr']);self::assertSame(substr('SELLO+FICTICIO/QA==',-8),$q['fe']);self::assertSame('verificacfdi.facturaelectronica.sat.gob.mx',parse_url($r['qr_url'],PHP_URL_HOST));
 }
 public function testConceptosConservanImporteBrutoYDescuentoSeparadoSinCalcular():void{
  $r=$this->adaptar();$c=$r['conceptos'][0];self::assertSame('200.0000',$c['importe']);self::assertSame('10.0000',$c['descuento']);self::assertSame('100.0000',$c['valor_unitario']);self::assertSame('2.0000',$c['cantidad']);self::assertSame('80101500',$c['clave']);self::assertSame('E48 Servicio',$c['unidad']);self::assertStringStartsWith('02',$c['objeto_impuesto']);
 }
 public function testImportesRetencionesTrasladosYDescuentoNoSeRecalculan():void{
  self::assertSame(['subtotal'=>'200.0000','descuento'=>'10.0000','traslados'=>'30.40','retenciones'=>'2.00','total'=>'218.40'],$this->adaptar()['importes']);
 }
 public function testRelacionesInternasExternasYFacturasDeNcSeConservanTodas():void{
  $a=facturaFinarqPrueba('fc_nota_credito');$a[2]=[['cat_sat_tipo_relacion_codigo'=>'01','fc_facturas_relacionadas'=>[['fc_nota_credito_uuid'=>'UUID-NC']],
   'fc_facturas_externas_relacionadas'=>[['fc_uuid_uuid'=>'UUID-EXTERNO']],'fc_facturas_relacionadas_nc'=>[['fc_factura_uuid'=>'UUID-FACTURA']]],['cat_sat_tipo_relacion_codigo'=>'04','fc_facturas_relacionadas'=>[['fc_nota_credito_uuid'=>'UUID-NC-2']]]];
  self::assertSame([['tipo'=>'01','uuid'=>'UUID-NC'],['tipo'=>'01','uuid'=>'UUID-EXTERNO'],['tipo'=>'01','uuid'=>'UUID-FACTURA'],['tipo'=>'04','uuid'=>'UUID-NC-2']],$this->adaptar($a,'fc_nota_credito')['relaciones']);
 }
 public function testEmisorReceptorUnicodeYDireccionesNoSonHardcodes():void{
  $r=$this->adaptar();self::assertSame('EMISOR FICTICIO QA',$r['emisor']['nombre']);self::assertSame('45010',$r['emisor']['cp']);self::assertSame('45020',$r['receptor']['cp']);self::assertSame('Av. QA 20 C2 Centro Zapopan Jalisco',$r['receptor']['direccion']);self::assertSame('Prueba ficticia & Unicode: Muñoz <Norte>',$r['observaciones']);self::assertSame('Servicio ficticio ñ & <literal>',$r['conceptos'][0]['descripcion']);
 }
 public function testPagoYMonedaConservanCodigosYDescripcion():void{
  $p=$this->adaptar()['pago'];self::assertSame('03 Transferencia',$p['forma']);self::assertSame('PPD Parcialidades',$p['metodo']);self::assertSame('MXN Peso mexicano',$p['moneda']);self::assertSame('1.0000',$p['tipo_cambio']);self::assertSame('30 días',$p['condiciones']);self::assertSame('01',$p['exportacion']);
 }
 public function testNotaCreditoUsaSuPropioPrefijoYConceptos():void{
  $r=$this->adaptar(null,'fc_nota_credito');self::assertSame('nota_credito',$r['tipo_documento']);self::assertSame('200.0000',$r['conceptos'][0]['importe']);self::assertSame('218.40',$r['total_comprobante']);
 }
 public function testImporteLetraRespetaDatoExplicitoYMonedaExtranjera():void{
  $a=facturaFinarqPrueba();$a[0]['importe_letra']='TEXTO ORIGINAL';self::assertSame('TEXTO ORIGINAL',$this->adaptar($a)['importe_letra']);unset($a[0]['importe_letra']);$a[0]['cat_sat_moneda_codigo']='USD';$r=$this->adaptar($a);self::assertStringContainsString('DÓLARES 40/100',$r['importe_letra']);self::assertStringNotContainsString('M.N.',$r['importe_letra']);
 }
 public function testEntradaNoSeModificaYNoSeNecesitaConfiguracion():void{
  $a=facturaFinarqPrueba();$antes=serialize($a);$this->adaptar($a);self::assertSame($antes,serialize($a));self::assertFalse(class_exists('config\\generales',false));
 }
 public function testCombinacionTablaPartidaIncompatibleEsRechazada():void{
  $this->expectException(InvalidArgumentException::class);_datos_pdf_finarq::desde_factura([],'fc_factura','fc_partida_nc',new stdClass(),[],[],[],'','');
 }
 public function testUuidDesconocidoNoSePresentaComoComprobantePendiente():void{
  $a=facturaFinarqPrueba();$a[1]->folio_fiscal='UUID INVALIDO';$this->expectException(InvalidArgumentException::class);$this->adaptar($a);
 }
 public function testTotalesConMilesYDescuentoNativoNoSeConviertenAFloat():void{
  $a=facturaFinarqPrueba();$a[0]['fc_factura_sub_total_base']='1,234,567.89';$a[0]['fc_factura_total_descuento']='1,000.25';$a[0]['total_descuento']='VALOR NO AUTORITATIVO';
  $r=$this->adaptar($a);self::assertSame('1234567.89',$r['importes']['subtotal']);self::assertSame('1000.25',$r['importes']['descuento']);
 }
 public function testDetalleImpuestosDistingueIsrIvaYSinDatosNoInventa():void{
  $a=facturaFinarqPrueba();$a[0]['traslados']=[(object)['base'=>'200.00','impuesto'=>'002','tipo_factor'=>'Tasa','tasa_o_cuota'=>'0.160000','importe'=>'30.40']];
  $a[0]['retenidos']=[(object)['base'=>'200.00','impuesto'=>'001','tipo_factor'=>'Tasa','tasa_o_cuota'=>'0.010000','importe'=>'2.00'],(object)['base'=>'500.00','impuesto'=>'002','tipo_factor'=>'Exento']];
  $i=$this->adaptar($a)['impuestos'];self::assertCount(3,$i);self::assertSame('Traslado',$i[0]['tipo']);self::assertSame('001',$i[1]['impuesto']);self::assertSame('Retención',$i[1]['tipo']);self::assertSame('',$i[2]['importe']);self::assertSame('',$i[2]['tasa']);self::assertSame([],$this->adaptar()['impuestos']);
 }
 public function testImporteConSeparadoresAmbiguosEsRechazado():void{
  $a=facturaFinarqPrueba();$a[0]['fc_factura_sub_total_base']='1,23.45';$this->expectException(InvalidArgumentException::class);$this->adaptar($a);
 }
}
