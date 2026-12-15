<?php
declare(strict_types=1);
/** Métodos y vistas reales; dobles únicamente en dependencias, sin BD/ORM/PAC. */
namespace base\controller {
 class controler { public \PDO $link; public string $session_id='sesion-sintetica'; }
}
namespace gamboamartin\facturacion\models {
 final class _prefactura_acceso {
  public static array $permitidas=['mis_validaciones','enviar_validacion'];
  public const ACCIONES=['mis_validaciones','enviar_validacion','consulta_validacion','procesos_validacion','lista','alta','configurar_folios'];
  public function __construct(\PDO $link,int $usuario){}
  public static function usuario_sesion():int{return 11;}
  public function exigir(string $accion):void{if(!in_array($accion,self::$permitidas,true))throw new \RuntimeException('No tienes permiso para esta acción.',403);}
  public function permisos_factura():array{return [];}
 }
 final class fc_prefactura {
  public static array $permisos=['mis_validaciones'=>true];
  public function permisos():array{return self::$permisos;}
 }
 final class _prefactura_validacion {
  public static array $llamadas=[];
  public static array $envios=[];
  public static array $detalle=[];
  public function __construct(\PDO $link,int $usuario,?\Closure $almacen=null){}
  public function pendientes(array $filtros=[]):array{self::$llamadas[]=$filtros;return ['registros'=>[],'total'=>0];}
  public function enviar(int $id,int $revision):array{self::$envios[]=[$id,$revision];return ['solicitud'=>['id'=>91]];}
  public function detalle(int $id):array{return self::$detalle;}
 }
 final class _factura_revision {
  public static bool $habilitado=true;
  public static bool $acceso=true;
  public static array $consultas=[];
  public static array $expedientes=[];
  public static array $resumen=[];
  public function __construct(\PDO $link,int $usuario){}
  public static function disponible(\PDO $link):bool{return self::$habilitado;}
  public function resumen(int $id):array{
   self::$consultas[]=$id;
   if(!self::$acceso)throw new \RuntimeException('No tienes acceso a esta factura.',403);
   return self::$resumen;
  }
  public function expediente(int $id):array{
   if(empty(self::$resumen['puede_ver_expediente']))throw new \RuntimeException('No tienes acceso al expediente.',403);
   self::$expedientes[]=$id;
   return ['archivos'=>[['solicitud_id'=>71,'id'=>4,'nombre'=>'Orden sintética.pdf','mime'=>'application/pdf','origen'=>'prefactura']]];
  }
 }
}
namespace {
 require $argv[1].'/controllers/controlador_fc_prefactura.php';
 require $argv[1].'/orm/_prefactura_evidencia_http.php';
 require $argv[1].'/orm/_prefactura_evidencia_archivo.php';
 use gamboamartin\facturacion\models\_factura_revision as Revision;
 use gamboamartin\facturacion\models\_prefactura_acceso as Acceso;
 use gamboamartin\facturacion\models\_prefactura_validacion as Validacion;
 use gamboamartin\facturacion\models\fc_prefactura as Prefactura;
 final class ConexionSinDatos extends PDO {public function __construct(){}}
 function comprobar(bool $ok,string $mensaje):void{if(!$ok)throw new RuntimeException($mensaje);}
 $clase=new ReflectionClass(\gamboamartin\facturacion\controllers\controlador_fc_prefactura::class);
 $crear=static function()use($clase){
  $c=$clase->newInstanceWithoutConstructor();$c->link=new ConexionSinDatos();
  $c->prefactura_config=['permisos'=>Prefactura::$permisos,'csrf'=>str_repeat('a',64),'catalogos'=>[]];
  $p=$clase->getProperty('prefacturas');$p->setValue($c,new Prefactura());return $c;
 };
 // Casos históricos de filtros: se mantienen sin cambios de expectativa.
 $_GET=[];$c=$crear();$r=$c->mis_validaciones();comprobar(($r['ok']??false)===true,'No funcionó el filtro por defecto');
 $_GET=['estado'=>'todos'];$c=$crear();$r=$c->mis_validaciones();comprobar(($r['ok']??false)===true,'No funcionó todas mis revisiones');
 $esperadas=[['estado'=>'en_revision'],['estado'=>'todos']];comprobar(Validacion::$llamadas===$esperadas,'El controlador no pasó los filtros exactos al servicio');
 $_GET=['estado'=>['todos']];$c=$crear();$r=$c->mis_validaciones();comprobar(($r['ok']??true)===false&&count(Validacion::$llamadas)===2,'El filtro array llegó al servicio');

 Prefactura::$permisos=['enviar_validacion'=>true,'mis_validaciones'=>false,'consulta_validacion'=>true,'procesos_validacion'=>false];
 $_SERVER['REQUEST_METHOD']='GET';$_GET=['registro_id'=>'23','factura_id'=>'42'];$_POST=[];$_SESSION=[];
 Revision::$resumen=['habilitado'=>true,'factura_id'=>42,'prefactura'=>['id'=>23,'revision'=>5],
  'estado'=>'requiere_revision','puede_enviar'=>true,'puede_ver_expediente'=>true,
  'politica'=>['politica_origen'=>'conservar','revision'=>1],
  'control_revision'=>['exigir_prefactura'=>true,'modo_proceso'=>'bloquear_timbrado'],
  'solicitud'=>['solicitud'=>['id'=>71,'estado'=>'aprobada']],'cambio_cobro'=>true,'origen_compatible'=>false];
 // GET real: prepara la vista existente, con factura, motivo y expediente coherentes; no envía.
 $c=$crear();$r=$c->enviar_validacion();
 comprobar(($r['ok']??false)===true&&($c->prefactura_config['solicitud_factura']??false),'El GET no abrió la solicitud de factura');
 comprobar(Revision::$consultas===[42]&&Revision::$expedientes===[42]&&Validacion::$envios===[],'El GET no consultó el expediente autorizado o envió una revisión');
 $controlador=$c;ob_start();require $argv[1].'/views/fc_prefactura/enviar_validacion.php';$html=(string)ob_get_clean();
 comprobar(str_contains($html,'name="factura_id" value="42"')&&str_contains($html,'name="revision_prefactura" value="5"')&&str_contains($html,'name="motivo"'),'El formulario perdió factura, revisión o motivo');
 comprobar(str_contains($html,'Orden sintética.pdf'),'El formulario ocultó las evidencias autorizadas');

 // Enlace alterado: no obtiene expediente ni prepara un formulario para otra prefactura.
 $_GET['registro_id']='24';$c=$crear();$r=$c->enviar_validacion();
 comprobar(($r['ok']??true)===false&&http_response_code()===409&&empty($c->prefactura_config['solicitud_factura'])&&Revision::$expedientes===[42],'El GET aceptó una factura de otra prefactura');

 // Permiso de acción revocado: ni siquiera consulta la factura.
 $_GET['registro_id']='23';Acceso::$permitidas=['mis_validaciones'];$antes=count(Revision::$consultas);$c=$crear();$r=$c->enviar_validacion();
 comprobar(($r['ok']??true)===false&&http_response_code()===403&&count(Revision::$consultas)===$antes,'El GET consultó una factura sin permiso de acción');
 Acceso::$permitidas=['mis_validaciones','enviar_validacion'];

 // Permiso documental: el servicio rechaza y nunca se entrega el expediente.
 Revision::$acceso=false;$c=$crear();$r=$c->enviar_validacion();
 comprobar(($r['ok']??true)===false&&http_response_code()===403&&Revision::$expedientes===[42]&&empty($c->prefactura_config['solicitud_factura']),'El GET ignoró el permiso de factura');
 Revision::$acceso=true;

 // Puede solicitar sin leer el expediente: la vista mantiene su reserva y no filtra nombres.
 Revision::$resumen['puede_ver_expediente']=false;$c=$crear();$r=$c->enviar_validacion();
 comprobar(($r['ok']??false)===true&&Revision::$expedientes===[42]&&!$c->revision_factura_config['puede_ver_evidencias'],'El GET consultó un expediente reservado');
 $controlador=$c;ob_start();require $argv[1].'/views/fc_prefactura/enviar_validacion.php';$reservado=(string)ob_get_clean();
 comprobar(!str_contains($reservado,'Orden sintética.pdf')&&str_contains($reservado,'reservado a los responsables'),'La vista expuso archivos sin permiso');

 // Módulo opcional ausente: GET falla sin escrituras y el formulario legado sigue enviando.
 Revision::$habilitado=false;$c=$crear();$antes=count(Revision::$consultas);$r=$c->enviar_validacion();
 comprobar(($r['ok']??true)===false&&count(Revision::$consultas)===$antes&&Validacion::$envios===[],'El módulo ausente provocó consultas/envíos');
 Prefactura::$permisos=['enviar_validacion'=>true,'mis_validaciones'=>false,'consulta_validacion'=>false,'procesos_validacion'=>false];
 $_SERVER['REQUEST_METHOD']='POST';$_POST=['csrf'=>str_repeat('a',64),'revision'=>'5'];$_SESSION['fc_prefactura_csrf']=str_repeat('a',64);
 $c=$crear();$r=$c->enviar_validacion();
 comprobar(Validacion::$envios===[[23,5]]&&!empty($_SESSION['fc_prefactura_exito']),'El envío legado dejó de funcionar sin módulo de factura');

 // El retorno al adjunto usa el flash existente, solo en la solicitud y etapa correspondientes.
 Acceso::$permitidas=['consulta_validacion']; Prefactura::$permisos=['consulta_validacion'=>true];
 Validacion::$detalle=['solicitud'=>['id'=>91], 'etapas'=>[['codigo'=>'REVISION','evidencia'=>['disponible'=>false]]]];
 $_SERVER['REQUEST_METHOD']='GET'; $_GET=['registro_id'=>'91'];
 $configuracion=$clase->getMethod('configuracion');
 foreach ([
  [['solicitud_id'=>91,'etapa'=>'REVISION'],'exito','Se adjuntó 1 archivo a la etapa.','REVISION'],
  [['solicitud_id'=>91,'etapa'=>'REVISION'],'error','Selecciona un archivo válido.','REVISION'],
  [['solicitud_id'=>90,'etapa'=>'REVISION'],'exito','Mensaje de otra solicitud.',null],
  [['solicitud_id'=>91,'etapa'=>'OTRA'],'error','Mensaje de otra etapa.',null],
 ] as [$marca,$tipo,$mensaje,$esperada]){
  $_SESSION=['fc_prefactura_'.$tipo=>$mensaje,'fc_prefactura_retorno_evidencia'=>$marca];
  $c=$crear();$c->prefactura_config=$configuracion->invoke($c);$r=$c->consulta_validacion();
  comprobar(($r['ok']??false)===true&&($c->prefactura_config['evidencia_retorno']??null)===$esperada,'La consulta localizó el mensaje en otra etapa o solicitud');
  comprobar($c->prefactura_config[$tipo]===$mensaje&&!isset($_SESSION['fc_prefactura_retorno_evidencia']),'El flash se perdió o la marca quedó en sesión');
  comprobar($c->prefactura_config['evidencia_carga']['almacen_disponible']===false,'La consulta anunció un almacén que no está instalado');
 }
 echo "PASS_CONTROLADOR_BANDEJA 3\nPASS_CONTROLADOR_SOLICITUD_FACTURA 7\nPASS_CONTROLADOR_RETORNO_EVIDENCIA 4\n";
}
