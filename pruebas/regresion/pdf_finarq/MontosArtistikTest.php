<?php
declare(strict_types=1);
namespace {
 use PHPUnit\Framework\TestCase;
 final class MontosArtistikTest extends TestCase {
  public function testTotalConFondoMonetarioConservaImporteConLetraSinVariableIndefinida():void {
   require_once __DIR__.'/doble_artistik.php';
   require_once RAIZ_REPOSITORIO_PRUEBAS.'/orm/_importe_pdf.php';
   require_once RAIZ_REPOSITORIO_PRUEBAS.'/orm/_pdf.php';
   $r=(new ReflectionClass(\gamboamartin\facturacion\models\_pdf::class))->newInstanceWithoutConstructor();
   $m=new ReflectionMethod($r,'montos_artistik');
   foreach(['fc_factura','fc_nota_credito']as$tabla){
    $pdf=new \setasign\Fpdi\Fpdi();$m->invoke($r,$tabla,[$tabla.'_total'=>'1160.00'],$pdf);
    self::assertSame(['1,160.00'],$pdf->escritos);
    self::assertSame(['MIL CIENTO SESENTA PESOS 00/100 M.N.'],$pdf->multilineas);
   }
  }
 }
}
