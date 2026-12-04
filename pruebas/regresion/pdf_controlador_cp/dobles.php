<?php
declare(strict_types=1);
namespace gamboamartin\errores {final class errores {public static bool $error=false;}}
namespace gamboamartin\facturacion\controllers {
 class _base_system_fc {
  public object $conf_generales;public \PDO $link;public int $registro_id=42;public array $padre=[],$erroresPrueba=[];
  public \gamboamartin\facturacion\models\fc_complemento_pago_documento $modelo_documento;
  public \gamboamartin\facturacion\models\fc_complemento_pago $modelo_entidad;
  public \gamboamartin\facturacion\models\fc_partida_cp $modelo_partida;
  public \gamboamartin\facturacion\models\fc_cuenta_predial_cp $modelo_predial;
  public \gamboamartin\facturacion\models\fc_relacion_cp $modelo_relacion;
  public \gamboamartin\facturacion\models\fc_complemento_pago_relacionada $modelo_relacionada;
  public \gamboamartin\facturacion\models\fc_retenido_cp $modelo_retencion;
  public \gamboamartin\facturacion\models\fc_cfdi_sellado_cp $modelo_sello;
  public \gamboamartin\facturacion\models\fc_traslado_cp $modelo_traslado;
  public \gamboamartin\facturacion\models\fc_uuid_cp $modelo_uuid_ext;
  public function genera_pdf(bool $header,bool $ws=false,bool $descarga=true,bool $guarda=false){
   foreach(['modelo_documento','modelo_entidad','modelo_partida','modelo_predial','modelo_relacion','modelo_relacionada','modelo_retencion','modelo_sello','modelo_traslado','modelo_uuid_ext']as$prop){
    // Lectura real de propiedad tipada: no precarga ni disimula una inicialización ausente.
    $obj=$this->$prop;if($obj->link!==$this->link)throw new \LogicException('Conexion distinta en '.$prop);
   }
   $flags=compact('header','ws','descarga','guarda');$this->padre[]=$flags;return ['ruta'=>'PADRE','flags'=>$flags];
  }
  public function retorno_error(string $mensaje,mixed $data,bool $header,bool $ws){$this->erroresPrueba[]=compact('mensaje','data','header','ws');}
 }
}
namespace gamboamartin\facturacion\models {
 class ModeloPdfCP {public static array $creados=[];public string $tabla;public function __construct(public \PDO $link){$this->tabla=substr(strrchr(static::class,"\\"),1);self::$creados[]=static::class;}}
 final class fc_complemento_pago_documento extends ModeloPdfCP {}
 final class fc_complemento_pago extends ModeloPdfCP {}
 final class fc_partida_cp extends ModeloPdfCP {}
 final class fc_cuenta_predial_cp extends ModeloPdfCP {}
 final class fc_relacion_cp extends ModeloPdfCP {}
 final class fc_complemento_pago_relacionada extends ModeloPdfCP {}
 final class fc_retenido_cp extends ModeloPdfCP {}
 final class fc_cfdi_sellado_cp extends ModeloPdfCP {}
 final class fc_traslado_cp extends ModeloPdfCP {}
 final class fc_uuid_cp extends ModeloPdfCP {}

 final class _pdf {
  public static array $llamadas=[];
  public function pdf_complemento_pago_aguaban(bool $descarga,bool $guarda,\PDO $link,int $registro_id){self::$llamadas[]=compact('descarga','guarda','registro_id');return '%PDF-FICTICIO';}
 }
}
namespace {final class RutaEstandarAlcanzada extends \RuntimeException {}}
