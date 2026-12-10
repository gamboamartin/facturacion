<?php
namespace gamboamartin\errores {
 class errores {public static bool $error=false;public function error(string $mensaje,mixed$data=[]):array{self::$error=true;return ['error'=>1,'mensaje'=>$mensaje,'data'=>$data];}}
}
namespace base_movil\v1\src {
 class app_sesion {public array$claims=['sub'=>7];public function __construct(\PDO$p){}public function valida_token():array{return$this->claims;}public function usuario_para_modelos(int$usuario_id):void{if(!isset($_SESSION['usuario_id']))$_SESSION['usuario_id']=$usuario_id;}}
}
namespace gamboamartin\facturacion\models {
 class aguaban_lectura {public array$registro=[];public array$campos_tabla=[];public static int$altas=0;public function __construct(\PDO$link){}public function alta_bd():object{self::$altas++;return(object)['registro_id'=>50];}}
 class aguaban_lectura_evidencia {public array$registro=[];public array$campos_tabla=[];public static int$altas=0;public function __construct(\PDO$link){}public function alta_bd():object{self::$altas++;return(object)['registro_id'=>80];}}
}
namespace base_movil\v1\proyectos\aguaban {
 function file_get_contents(string$p):string{return \SyncFixture::$body;}
}
namespace {
 final class SyncFixture {public static string$body='';}
 final class SyncPDO extends PDO {
  public bool$activo=true;public bool$adminActual=false;public bool$guardAdmin=false;public array$toma=['id'=>10,'adm_usuario_id'=>7];public array$lectura=[];public array$evidencia=[];public array$sql=[];public bool$tx=true;public int$commits=0;public int$rollbacks=0;
  public array $rutaExplicita = [["id"=>22]]; public array $rutasAsignadas = [["id"=>12]]; public array $parametros = [];
  public function __construct(){}
  public function prepare(string$query,array$options=[]):PDOStatement|false{$this->sql[]=$query;return new SyncStatement($this,$query);}
  public function inTransaction():bool{return$this->tx;}
  public function beginTransaction():bool{$this->tx=true;return true;}
  public function commit():bool{$this->tx=false;$this->commits++;return true;}
  public function rollBack():bool{$this->tx=false;$this->rollbacks++;return true;}
  public function filas(string$q):array{
   if(str_contains($q,'SELECT DISTINCT a.descripcion'))return$this->guardAdmin?[['descripcion'=>'modifica_bd']]:[];
   if(str_contains($q,'SELECT ag.id'))return$this->adminActual?[['id'=>1]]:[];
   if(str_contains($q,'SELECT u.id FROM'))return$this->activo?[['id'=>7]]:[];
   if(str_contains($q,'FROM aguaban_ruta r WHERE r.id=?'))return $this->rutaExplicita;
   if(str_contains($q,'FROM aguaban_ruta r WHERE r.adm_usuario_id=?'))return $this->rutasAsignadas;
   if(str_contains($q,'FROM aguaban_toma t'))return$this->toma?[$this->toma]:[];
   if(str_contains($q,'FROM aguaban_lectura_evidencia'))return$this->evidencia?[$this->evidencia]:[];
   if(str_contains($q,'FROM aguaban_lectura WHERE'))return$this->lectura?[$this->lectura]:[];
   throw new RuntimeException('Unexpected SQL fixture');
  }
 }
 final class SyncStatement extends PDOStatement {
  public function __construct(private SyncPDO$p,private string$q){}
  public function execute(?array$params=null):bool{$this->p->parametros[]=$params;return true;}
  public function fetchAll(int$mode=PDO::FETCH_DEFAULT,mixed...$args):array{$r=$this->p->filas($this->q);return$mode===PDO::FETCH_COLUMN?array_column($r,'descripcion'):$r;}
 }
}
