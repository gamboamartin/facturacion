<?php
declare(strict_types=1);
namespace config { final class generales {public static string $base='',$custom='',$formato='';public string $path_base,$proyecto_custom_pdf,$formato_pdf_factura_nota;public function __construct(){$this->path_base=self::$base;$this->proyecto_custom_pdf=self::$custom;$this->formato_pdf_factura_nota=self::$formato;}} }
namespace gamboamartin\errores { final class errores {public static bool $error=false;} }
namespace gamboamartin\facturacion\models {
 class _transacciones_fc {}
 class _doc {public function __construct(\PDO $link){}}
 class fc_factura_documento extends _doc {}
 class fc_nota_credito_documento extends _doc {}
 class fc_complemento_pago_documento extends _doc {}
 final class _descarga_documentos {
  public static array $calls=[];
  public function __construct(...$arguments){}
  public function seleccionar(array $f):array {self::$calls[]=['filtrados',$f];return[3,4];}
  public function validar_seleccion(array $ids):array {self::$calls[]=['manual',$ids];return$ids;}
  public function resolver(int $id,string $modo):array {self::$calls[]=['resolver',$id,$modo];return[];}
 }
 final class _descarga_lote {
  public const MAXIMO=1000;
  public static array $calls=[];
  public static string $modo='xml';
  private $permitir;
  private string $section;
  public function __construct(...$arguments){self::$calls[]=['construct',$arguments[1],$arguments[2],$arguments[6]];$this->permitir=$arguments[3];$this->section=$arguments[2];}
  public function iniciar(array $ids,string $modo):array {self::$calls[]=['iniciar',$ids,$modo];if(!($this->permitir)($this->section,$modo))throw new \RuntimeException('ACL');return['token'=>str_repeat('a',64),'estado'=>'pendiente','modo'=>$modo];}
  public function estado(string $token):array {self::$calls[]=['estado',$token];return['token'=>$token,'estado'=>'pendiente','modo'=>self::$modo];}
  public function procesar(string $token):array {self::$calls[]=['procesar',$token];return['token'=>$token,'estado'=>'listo','modo'=>'xml'];}
  public function cancelar(string $token):array {self::$calls[]=['cancelar',$token];return['token'=>$token,'estado'=>'cancelado'];}
 }
}
namespace {
 final class DescargaAclPDO extends PDO {
  public array $permisos=['lista','descarga_masiva','descarga_xml','genera_pdf'],$consultas=[];
  public function __construct(){}
  public function prepare(string $query,array $options=[]):PDOStatement|false {return new DescargaAclStatement($this,$query);}
 }
 final class DescargaAclStatement extends PDOStatement {
  public function __construct(private DescargaAclPDO $db,private string $sql){}
  public function execute(?array $params=null):bool {$this->db->consultas[]=[$this->sql,$params];return true;}
  public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array {return$this->db->permisos;}
 }
}
namespace gamboamartin\facturacion\models {
 class ModeloPdfDescargaQA {public function __construct(\PDO $link){_descarga_lote::$calls[]=['modelo_pdf'];}}
 foreach(['fc_partida','fc_cuenta_predial','fc_relacion','fc_factura_relacionada','fc_retenido','fc_cfdi_sellado','fc_traslado','fc_uuid_fc',
  'fc_partida_nc','fc_cuenta_predial_nc','fc_relacion_nc','fc_nota_credito_relacionada','fc_retenido_nc','fc_cfdi_sellado_nc','fc_traslado_nc','fc_uuid_nc',
  'fc_partida_cp','fc_cuenta_predial_cp','fc_relacion_cp','fc_complemento_pago_relacionada','fc_retenido_cp','fc_cfdi_sellado_cp','fc_traslado_cp','fc_uuid_cp']as$name)class_alias(ModeloPdfDescargaQA::class,__NAMESPACE__.'\\'.$name);
}
