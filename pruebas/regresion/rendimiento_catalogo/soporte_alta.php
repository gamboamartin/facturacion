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
 class _base_system {
 public \PDO $link;public int $registro_id=1;public string $tabla='';
 public \stdClass $row_upd,$inputs,$html_base;public array $keys_selects=[];
 public array $parents_verifica=[];
 public function alta(bool $header,bool $ws=false):array|string{return'TEMPLATE';}
 public function asignar_propiedad(string $identificador,array $propiedades):array{return[];}
 public function genera_inputs(array $keys_selects):array{return[];}
}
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

namespace gamboamartin\facturacion\models {
 class fc_csd {public static array $filas=[];public static int $lecturas=0;public function __construct(\PDO $link){}public function registros_activos():array{self::$lecturas++;return self::$filas;}}
 class _transacciones_fc {public string $key_id;public function __construct(public string $tabla){$this->key_id=$tabla.'_id';}public function filtro_and(array $filtro):\stdClass{return(object)['n_registros'=>0,'registros'=>[]];}}
}
namespace gamboamartin\comercial\models {class com_tipo_cambio {public static int $lecturas=0;public function __construct(\PDO $link){}public function registros_activos():array{self::$lecturas++;return[];}}}
namespace gamboamartin\cat_sat\models {class cat_sat_tipo_de_comprobante {public function __construct(\PDO $link){}public function filtro_and(array $filtro):\stdClass{return(object)['n_registros'=>1,'registros'=>[['cat_sat_tipo_de_comprobante_id'=>1]]];}}}
namespace gamboamartin\facturacion\html {
 class _base_fc_html {public function input_observaciones(int $cols,\stdClass $row_upd,bool $value_vacio):string{return'OBS';}}
 class fc_csd_html extends _base_fc_html {
  public function __construct(mixed $html){}
  public function select_catalogo(int $cols,bool $con_registros,int $id_selected,object $modelo,string $label,array $registros=[]):string {if($registros===[]&&$con_registros)$registros=$modelo->registros_activos();return json_encode(['id_selected'=>$id_selected,'filas'=>$registros,'label'=>$label,'cols'=>$cols]);}
 }
}
namespace gamboamartin\system {class html_controler {public function __construct(mixed $html){}public function select_catalogo(mixed ...$options):string{return'PLANTILLAS';}}}

namespace gamboamartin\comercial\models {class com_sucursal {public function __construct(\PDO $link){}}}
namespace gamboamartin\direccion_postal\models {class dp_calle_pertenece {public function __construct(\PDO $link){}}}
namespace gamboamartin\cat_sat\models {
 class cat_sat_regimen_fiscal extends cat_sat_tipo_de_comprobante {}
 class cat_sat_uso_cfdi extends cat_sat_tipo_de_comprobante {}
 class cat_sat_moneda extends cat_sat_tipo_de_comprobante {}
 class cat_sat_metodo_pago extends cat_sat_tipo_de_comprobante {}
 class cat_sat_forma_pago extends cat_sat_tipo_de_comprobante {}
}
