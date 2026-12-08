<?php
declare(strict_types=1);
use PHPUnit\Framework\TestCase;
use gamboamartin\facturacion\controllers\controlador_fc_complemento_pago;
final class GeneraPdfComplementoTest extends TestCase {
 private object $ctl;
 protected function setUp():void {
  require_once __DIR__.'/dobles.php';
  require_once RAIZ_REPOSITORIO_PRUEBAS.'/orm/_formato_pdf_complemento.php';
  require_once RAIZ_REPOSITORIO_PRUEBAS.'/controllers/controlador_fc_complemento_pago.php';
  $this->ctl=new class extends controlador_fc_complemento_pago {
   public int $reportes=0;
   public function __construct(){}
   public function datos_reporte(){$this->reportes++;throw new RutaEstandarAlcanzada('Legado');}
  };
  $this->ctl->conf_generales=(object)['formato_pdf_complemento_pago'=>'finarq'];
  $this->ctl->link=new class extends PDO{public function __construct(){}};
  \gamboamartin\facturacion\models\ModeloPdfCP::$creados=[];\gamboamartin\errores\errores::$error=false;\gamboamartin\facturacion\models\_pdf::$llamadas=[];
 }
 public function testFinarqDelegaAlPadreConTodasLasBanderasSinReporteDompdf():void {
  self::assertFalse(isset($this->ctl->modelo_documento));self::assertSame([],\gamboamartin\facturacion\models\ModeloPdfCP::$creados);
  foreach([false,true]as$header)foreach([false,true]as$ws)foreach([false,true]as$descarga)foreach([false,true]as$guarda){
   $flags=compact('header','ws','descarga','guarda');$resultado=$this->ctl->genera_pdf(...$flags);
   self::assertSame(['ruta'=>'PADRE','flags'=>$flags],$resultado);
   self::assertSame($flags,end($this->ctl->padre));
  }
  self::assertSame(0,$this->ctl->reportes);self::assertSame([],\gamboamartin\facturacion\models\_pdf::$llamadas);
 }
 public function testIvitecDelegaLaDescargaIndividualAlFormatoConfiguradoSinDompdf():void {
  $this->ctl->conf_generales->formato_pdf_complemento_pago='ivitec';
  self::assertFalse(isset($this->ctl->modelo_documento));
  foreach([false,true]as$header)foreach([false,true]as$ws)foreach([false,true]as$descarga)foreach([false,true]as$guarda){
   $flags=compact('header','ws','descarga','guarda');
   self::assertSame(['ruta'=>'PADRE','flags'=>$flags],$this->ctl->genera_pdf(...$flags));
   self::assertSame($flags,end($this->ctl->padre));
  }
  self::assertCount(16,$this->ctl->padre);
  self::assertSame(0,$this->ctl->reportes);
  self::assertSame([],\gamboamartin\facturacion\models\_pdf::$llamadas);
 }
 public function testEstandarConservaLaRutaDatosReporteAnterior():void {
  $this->ctl->conf_generales->formato_pdf_complemento_pago='estandar';
  try{$this->ctl->genera_pdf(false,false,false,false);self::fail('No ejecutó reporte estándar');}
  catch(RutaEstandarAlcanzada $e){self::assertSame(1,$this->ctl->reportes);self::assertSame([],$this->ctl->padre);self::assertSame([],\gamboamartin\facturacion\models\_pdf::$llamadas);}
 }
 public function testAguabanConservaElRenderizadorPersonalizado():void {
  $this->ctl->conf_generales->formato_pdf_complemento_pago='aguaban';$this->ctl->genera_pdf(false,false,false,false);
  self::assertSame([['descarga'=>false,'guarda'=>false,'registro_id'=>42]],\gamboamartin\facturacion\models\_pdf::$llamadas);
  self::assertSame([],$this->ctl->padre);self::assertSame(0,$this->ctl->reportes);
 }
 public function testGuardarSinDescargaConservaLaDelegacionComunParaCadaFormato():void {
  foreach(['finarq','aguaban','estandar']as$formato){$this->ctl->conf_generales->formato_pdf_complemento_pago=$formato;$r=$this->ctl->genera_pdf(true,true,false,true);self::assertSame(['ruta'=>'PADRE','flags'=>['header'=>true,'ws'=>true,'descarga'=>false,'guarda'=>true]],$r);}
  self::assertSame(0,$this->ctl->reportes);self::assertSame([],\gamboamartin\facturacion\models\_pdf::$llamadas);
 }
}
