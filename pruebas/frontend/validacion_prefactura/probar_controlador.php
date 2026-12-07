<?php
declare(strict_types=1);
/** Prueba del método real y sus filtros; dobles únicamente en sus dependencias, sin BD/ORM/PAC. */
namespace base\controller { class controler { public \PDO $link; } }
namespace gamboamartin\facturacion\models {
 final class _prefactura_acceso {
  public function __construct(\PDO $link,int $usuario){}
  public static function usuario_sesion():int{return 11;}
  public function exigir(string $accion):void{if($accion!=='mis_validaciones')throw new \RuntimeException('Acción inesperada');}
 }
 final class fc_prefactura {public function permisos():array{return ['mis_validaciones'=>true];}}
 final class _prefactura_validacion {
  public static array $llamadas=[];
  public function __construct(\PDO $link,int $usuario){}
  public function pendientes(array $filtros=[]):array{self::$llamadas[]=$filtros;return ['registros'=>[],'total'=>0];}
 }
}
namespace {
 require $argv[1].'/controllers/controlador_fc_prefactura.php';
 final class ConexionSinDatos extends PDO {public function __construct(){}}
 $clase=new ReflectionClass(\gamboamartin\facturacion\controllers\controlador_fc_prefactura::class);
 $crear=static function()use($clase){$c=$clase->newInstanceWithoutConstructor();$c->link=new ConexionSinDatos();$c->prefactura_config=['permisos'=>['mis_validaciones'=>true]];$p=$clase->getProperty('prefacturas');$p->setValue($c,new \gamboamartin\facturacion\models\fc_prefactura());return $c;};
 $_GET=[];$c=$crear();$r=$c->mis_validaciones();if(($r['ok']??false)!==true)throw new RuntimeException('No funcionó el filtro por defecto');
 $_GET=['estado'=>'todos'];$c=$crear();$r=$c->mis_validaciones();if(($r['ok']??false)!==true)throw new RuntimeException('No funcionó todas mis revisiones');
 $esperadas=[['estado'=>'en_revision'],['estado'=>'todos']];if(\gamboamartin\facturacion\models\_prefactura_validacion::$llamadas!==$esperadas)throw new RuntimeException('El controlador no pasó los filtros exactos al servicio');
 $_GET=['estado'=>['todos']];$c=$crear();$r=$c->mis_validaciones();if(($r['ok']??true)!==false||count(\gamboamartin\facturacion\models\_prefactura_validacion::$llamadas)!==2)throw new RuntimeException('El filtro array llegó al servicio');
 echo "PASS_CONTROLADOR_BANDEJA 3\n";
}
