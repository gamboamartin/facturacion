<?php
declare(strict_types=1);
namespace gamboamartin\errores {class errores {public static bool $error=false;public function error(string $mensaje,mixed $data):array{self::$error=true;return ['error'=>true,'mensaje'=>$mensaje,'data'=>$data];}}}
namespace gamboamartin\validacion {class validacion {public function valida_ids(array $keys,array $registro):bool{return true;}}}
namespace gamboamartin\comercial\models {
 class com_tmp_prod_cs {public static int $existe=0,$lecturas=0;public static bool $temporal=false;public function __construct(\PDO $link){}public function existe(array $filtro):bool{self::$existe++;return self::$temporal;}public function filtro_and(array $filtro):\stdClass{self::$lecturas++;return(object)['registros'=>[['com_tmp_prod_cs_cat_sat_producto'=>'QA']]];}}
}
namespace gamboamartin\facturacion\models {
 class com_producto {public static int $n=0,$catalogos=0,$individuales=0,$lotes=0;public function __construct(\PDO $link){}public function registros_activos():array{self::$catalogos++;return array_map(fn($id)=>['com_producto_id'=>$id,'descripcion'=>'Producto '.$id,'com_producto_precio'=>100,'cat_sat_conf_imps_id'=>3],range(1,self::$n));}public function precio_aplicable_row(int $com_cliente_id,int $com_producto_id):array{self::$individuales++;return['com_producto_precio'=>$com_producto_id*1.1,'cat_sat_conf_imps_id'=>$com_producto_id%2+1];}public function precios_para_alta(array $productos,int $com_cliente_id):array{self::$lotes++;foreach($productos as&$p){$p['com_producto_precio']=$p['com_producto_id']*1.1;$p['cat_sat_conf_imps_id']=$p['com_producto_id']%2+1;}return$productos;}}
}
namespace gamboamartin\facturacion\controllers {
 class _base_system {public \PDO $link;public int $registro_id=1;}
 class _ctl_partida {public static int $altas=0,$selects=0,$preparaciones=0;public function alta(bool $header):array{self::$altas++;return[];}public function init_selects_inputs():array{self::$selects++;return array_fill_keys(['fc_factura_id','com_producto_id','cat_sat_conf_imps_id','cat_sat_obj_imp_id'],new \stdClass());}public function prepara_alta(bool $header):\stdClass{self::$preparaciones++;return(object)['keys_selects'=>$this->init_selects_inputs()];}public function inputs(array $keys_selects):\stdClass{return(object)['keys_selects'=>$keys_selects];}}
 class controlador_fc_partida extends _ctl_partida{}
 class controlador_fc_partida_nc extends _ctl_partida{}
 class controlador_fc_partida_cp extends _ctl_partida{}
 \spl_autoload_register(static function(string $class):void {if(str_starts_with($class,__NAMESPACE__.'\\')){$path=RAIZ_REPOSITORIO_PRUEBAS.'/controllers/'.substr($class,strrpos($class,'\\')+1).'.php';if(is_file($path))require_once$path;}});
 require RAIZ_REPOSITORIO_PRUEBAS.'/controllers/_base_system_fc.php';
 class controlador_fc_factura extends _base_system_fc{}
 class controlador_fc_nota_credito extends _base_system_fc{}
 class controlador_fc_complemento_pago extends _base_system_fc{}
 class controlador_factura_custom extends controlador_fc_factura{}
 class controlador_partida_custom extends controlador_fc_partida{}
}
