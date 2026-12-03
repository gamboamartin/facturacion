<?php
declare(strict_types=1);
use PHPUnit\Framework\TestCase;
use gamboamartin\facturacion\models\_importe_pdf;
require_once dirname(__DIR__,3).'/orm/_importe_pdf.php';
final class ImportePdfTest extends TestCase {
 public function testAgregaSimboloMilesYDosDecimalesSinRecalcular():void {
  self::assertSame('$1,160.00',_importe_pdf::formatear('1160','MXN'));
  self::assertSame('$580.00',_importe_pdf::formatear('580.00','MXN'));
  self::assertSame('$0.00',_importe_pdf::formatear('0','XXX'));
 }
 public function testConservaPrecisionSignificativaSinFloatNiRedondeo():void {
  self::assertSame('$1,000.123456',_importe_pdf::formatear('1000.123456'));
  self::assertSame('$9,007,199,254,740,993.123456',_importe_pdf::formatear('9007199254740993.123456'));
  self::assertSame('$0.000001',_importe_pdf::formatear('0.000001'));
 }
 public function testMonedasDePagoSeIdentificanSinConvertirElMonto():void {
  self::assertSame('$100.12 USD',_importe_pdf::formatear('100.12','USD',true));
  self::assertSame('€100.12 EUR',_importe_pdf::formatear('100.12','EUR',true));
  self::assertSame('£100.12 GBP',_importe_pdf::formatear('100.12','GBP',true));
  self::assertSame('CHF 100.12',_importe_pdf::formatear('100.12','CHF'));
  self::assertSame('CHF 100.12',_importe_pdf::formatear('100.12','CHF',true));
  self::assertSame(chr(128).'100.12',_importe_pdf::paraFpdi('100.12','EUR'));
  self::assertSame(chr(163).'100.12',_importe_pdf::paraFpdi('100.12','GBP'));
  self::assertSame('$100.12',_importe_pdf::paraFpdi('100.12','USD'));
 }
 public function testSimboloHeredadoNoSeDuplica():void {
  self::assertSame('$1,160.00',_importe_pdf::formatear('$1,160.00'));
  self::assertSame('$100.12 USD',_importe_pdf::formatear('$100.12 USD','USD',true));
  self::assertSame('1,160.00',_importe_pdf::sinSimbolo('$1,160.00'));
 }
 public function testNegativosYValoresAusentesNoInventanImportes():void {
  self::assertSame('-$12.34',_importe_pdf::formatear('-12.3400'));
  foreach([null,[],true,''] as $v)self::assertSame('',_importe_pdf::formatear($v));
  self::assertSame('No disponible',_importe_pdf::formatear('No disponible'));
 }
}
