<?php
declare(strict_types=1);
use PHPUnit\Framework\TestCase;
use gamboamartin\facturacion\controllers\{_base_system_fc,_ctl_partida};
use gamboamartin\facturacion\models\com_producto;
final class CatalogoDocumentosTest extends TestCase {
 protected function setUp():void {require __DIR__.'/soporte.php';com_producto::$n=100;}
 private function ejecutar(string $modulo,string $partida):stdClass {
  $prefix='gamboamartin\\facturacion\\controllers\\';$r=new ReflectionClass(_base_system_fc::class);
  $ctl=(new ReflectionClass($prefix.$modulo))->newInstanceWithoutConstructor();$ctl->link=new class extends PDO{public function __construct(){}};$ctl->registro_id=71;
  $class=$prefix.$partida;$r->getProperty('ctl_partida')->setValue($ctl,new $class());
  return$r->getMethod('nueva_partida_inicializa')->invoke($ctl,17);
 }
 private function verificarLote(string $modulo,string $partida):void {
  $r=$this->ejecutar($modulo,$partida);self::assertSame(0,com_producto::$individuales);self::assertSame(1,com_producto::$lotes);self::assertSame(1,com_producto::$catalogos);self::assertSame(0,_ctl_partida::$altas);self::assertSame(1,_ctl_partida::$preparaciones);
  self::assertCount(100,$r->keys_selects['com_producto_id']->registros);
  $esperados=array_map(static fn($id)=>['com_producto_id'=>$id,'descripcion'=>'Producto '.$id,'com_producto_precio'=>$id*1.1,'cat_sat_conf_imps_id'=>$id%2+1],range(1,100));
  self::assertSame($esperados,$r->keys_selects['com_producto_id']->registros);
  self::assertSame(71,$r->keys_selects['fc_factura_id']->id_selected);self::assertSame(['fc_factura.id'=>71],$r->keys_selects['fc_factura_id']->filtro);self::assertTrue($r->keys_selects['fc_factura_id']->disabled);
 }
 public function testFacturaPreparaUnaVezYResuelveCatalogoCompleto():void {$this->verificarLote('controlador_fc_factura','controlador_fc_partida');}
 public function testNotaCreditoEvitaConsultaPorProducto():void {$this->verificarLote('controlador_fc_nota_credito','controlador_fc_partida_nc');}
 public function testComplementoEvitaConsultaPorProducto():void {$this->verificarLote('controlador_fc_complemento_pago','controlador_fc_partida_cp');}
 public function testControladorPersonalizadoConservaFallback():void {$this->ejecutar('controlador_factura_custom','controlador_fc_partida');self::assertSame(100,com_producto::$individuales);self::assertSame(0,com_producto::$lotes);self::assertSame(1,_ctl_partida::$altas);}
 public function testPartidaPersonalizadaConservaFallback():void {$this->ejecutar('controlador_fc_factura','controlador_partida_custom');self::assertSame(100,com_producto::$individuales);self::assertSame(0,com_producto::$lotes);self::assertSame(1,_ctl_partida::$altas);}
 public function testParNativoDiferenteConservaFallback():void {$this->ejecutar('controlador_fc_nota_credito','controlador_fc_partida_cp');self::assertSame(100,com_producto::$individuales);self::assertSame(0,com_producto::$lotes);}
}
