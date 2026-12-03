<?php
declare(strict_types=1);
use PHPUnit\Framework\TestCase;
use gamboamartin\facturacion\controllers\_base_system_fc;
use gamboamartin\facturacion\models\{fc_csd,_transacciones_fc};
use gamboamartin\comercial\models\com_tipo_cambio;
final class AltaCatalogosTest extends TestCase {
 protected function setUp():void {require __DIR__.'/soporte_alta.php';}
 private function comprobar(string $modulo):void {
  $class='gamboamartin\\facturacion\\controllers\\controlador_'.$modulo;$r=new ReflectionClass(_base_system_fc::class);$ctl=(new ReflectionClass($class))->newInstanceWithoutConstructor();
  $ctl->link=new class extends PDO{public function __construct(){}};$ctl->tabla=$modulo;$ctl->row_upd=new stdClass();$ctl->inputs=new stdClass();$ctl->html_base=new stdClass();$ctl->modelo_entidad=new _transacciones_fc($modulo);
  $r->getProperty('cat_sat_tipo_de_comprobante')->setValue($ctl,'Ingreso');$r->getProperty('html_fc')->setValue($ctl,new \gamboamartin\facturacion\html\_base_fc_html());
  foreach([[],[['fc_csd_id'=>24,'fc_csd_descripcion_select'=>'CSD QA']], [['fc_csd_id'=>24,'fc_csd_descripcion_select'=>'CSD QA'],['fc_csd_id'=>25,'fc_csd_descripcion_select'=>'OTRO CSD QA']]]as$filas){
   fc_csd::$filas=$filas;fc_csd::$lecturas=0;com_tipo_cambio::$lecturas=0;
   self::assertSame('TEMPLATE',$r->getMethod('alta')->invoke($ctl,false,false));$select=json_decode($ctl->inputs->fc_csd_id,true);
   self::assertSame(['id_selected'=>count($filas)===1?24:-1,'filas'=>$filas,'label'=>'Empresa','cols'=>6],$select);
   self::assertSame(1,fc_csd::$lecturas);self::assertSame(0,com_tipo_cambio::$lecturas);
  }
 }
 public function testAltaFacturaReutilizaCsdVacioUnicoYMultiple():void {$this->comprobar('fc_factura');}
 public function testAltaNotaCreditoReutilizaCsdVacioUnicoYMultiple():void {$this->comprobar('fc_nota_credito');}
 public function testAltaComplementoReutilizaCsdVacioUnicoYMultiple():void {$this->comprobar('fc_complemento_pago');}
}
