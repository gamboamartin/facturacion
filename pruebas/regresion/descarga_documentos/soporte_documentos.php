<?php
declare(strict_types=1);
namespace gamboamartin\errores { final class errores { public static bool $error=false; } }
namespace gamboamartin\facturacion\models {
 class _transacciones_fc {
  public array $consultas=[],$respuestas=[];
  public function __construct(public string $tabla='fc_factura'){}
  public function filtro_and(...$parametros):\stdClass {
   $this->consultas[]=$parametros;
   $respuesta=array_shift($this->respuestas)??['registros'=>[]];
   \gamboamartin\errores\errores::$error=$respuesta['error']??false;
   return (object)['registros'=>$respuesta['registros']??[]];
  }
 }
 class _doc extends _transacciones_fc {}
}
