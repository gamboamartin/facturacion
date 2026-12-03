<?php
declare(strict_types=1);
namespace gamboamartin\errores {
    class errores {public static bool $error=false;public function error(string $mensaje,mixed $data):array {self::$error=true;return ['error'=>true,'mensaje'=>$mensaje,'data'=>$data];}}
}
namespace gamboamartin\facturacion\models {
    class com_email_cte {
        public static array $escrituras=[];
        public static bool $fallar=false;
        public static int $fallarAlta=0,$intentos=0;
        public function __construct(private \PDO $link) {}
        public function alta_registro(array $registro): \stdClass|array {
            self::$escrituras[]=['alta'=>$registro];
            if(self::$fallar||++self::$intentos===self::$fallarAlta){\gamboamartin\errores\errores::$error=true;return ['error'=>true];}
            $id=count($this->link->emails)+100;$this->link->emails[$id]=['id'=>$id]+$registro;
            return (object)['registro_id'=>$id];
        }
        public function modifica_bd(array $registro,int $id): \stdClass|array {
            self::$escrituras[]=['modifica'=>[$id,$registro]];
            if(self::$fallar){\gamboamartin\errores\errores::$error=true;return ['error'=>true];}
            $this->link->emails[$id]=array_replace($this->link->emails[$id],$registro);return (object)['registro_id'=>$id];
        }
    }
}
namespace {
    class CorreosModeloPDO extends PDO {
        public array $clientes=[71=>['id'=>71,'razon_social'=>'Cliente QA','rfc'=>'XAXX010101000'],72=>['id'=>72,'razon_social'=>'Otro QA','rfc'=>'XAXX010101000']];
        public array $emails=[9=>['id'=>9,'com_cliente_id'=>71,'descripcion'=>'previo@example.invalid','status'=>'activo'],10=>['id'=>10,'com_cliente_id'=>72,'descripcion'=>'otro@example.invalid','status'=>'activo']];
        public array $consultas=[],$sucursales=[];
        public array $permisos=['correo'=>true,'guarda_correo_bd'=>true];
        private array $savepoints=[];
        public int $commits=0,$rollbacks=0;
        private bool $tx=false;
        private array $snapshot=[];
        public function __construct() {}
        public function prepare(string $query,array $options=[]): PDOStatement|false {return new CorreosModeloStatement($this,$query);}
        public function inTransaction(): bool {return $this->tx;}
        public function beginTransaction(): bool {$this->snapshot=[$this->emails,$this->clientes,$this->sucursales];$this->tx=true;return true;}
        public function exec(string $statement):int|false {
            $this->consultas[]=[$statement,[]];$name=substr($statement,strrpos($statement,' ')+1);
            if(str_starts_with($statement,'SAVEPOINT '))$this->savepoints[$name]=[$this->emails,$this->clientes,$this->sucursales];
            elseif(str_starts_with($statement,'ROLLBACK TO SAVEPOINT '))[$this->emails,$this->clientes,$this->sucursales]=$this->savepoints[$name];
            elseif(str_starts_with($statement,'RELEASE SAVEPOINT '))unset($this->savepoints[$name]);
            return 0;
        }
        public function commit(): bool {$this->tx=false;$this->commits++;return true;}
        public function rollBack(): bool {[$this->emails,$this->clientes,$this->sucursales]=$this->snapshot;$this->tx=false;$this->rollbacks++;return true;}
    }
    final class CorreosModeloStatement extends PDOStatement {
        private array $params=[];
        public function __construct(private CorreosModeloPDO $db,private string $sql) {}
        public function execute(?array $params=null): bool {$this->params=$params??[];$this->db->consultas[]=[$this->sql,$this->params];return true;}
        public function fetchColumn(int $column=0): mixed {
            if(str_contains($this->sql,'FROM adm_usuario'))return ($this->db->permisos[$this->params[1]??'']??false)?1:0;
            if(str_contains($this->sql,'FROM com_cliente'))return $this->db->clientes[$this->params[0]]['id']??false;
            foreach($this->db->emails as $r){
                if(str_contains($this->sql,'LOWER(TRIM(descripcion))')&&$r['com_cliente_id']===$this->params[0]&&strtolower(trim($r['descripcion']))===$this->params[1])return $r['id'];
                if(str_contains($this->sql,'WHERE id=? AND com_cliente_id=?')&&$r['id']===$this->params[0]&&$r['com_cliente_id']===$this->params[1])return $r['id'];
            }
            return false;
        }
        public function fetch(int $mode=PDO::FETCH_DEFAULT,int $orientation=PDO::FETCH_ORI_NEXT,int $offset=0): mixed {return $this->db->clientes[$this->params[0]]??false;}
        public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args): array {return array_values(array_map(fn($r)=>['id'=>$r['id'],'direccion'=>$r['descripcion'],'status'=>$r['status']],array_filter($this->db->emails,fn($r)=>$r['com_cliente_id']===$this->params[0])));}
    }
}

namespace config {class generales {public static bool $datos_adicionales_com_cliente=false;}}
namespace gamboamartin\comercial\controllers {
 class controlador_com_cliente {
  public \PDO $link;
  public \gamboamartin\errores\errores $errores;
  public int $registro_id=71;
  public string $accion_titulo='';
  public static array $altas=[];
  public static bool $fallar=false;
  public function alta_bd(bool $header,bool $ws=false):array|\stdClass {
   self::$altas[]=['post'=>$_POST,'files'=>$_FILES,'header'=>$header,'ws'=>$ws];
   $this->link->clientes[200]=['id'=>200,'razon_social'=>$_POST['razon_social']??'QA','rfc'=>'XAXX010101000'];
   $this->link->sucursales[200]=['com_cliente_id'=>200];
   if(self::$fallar)return $this->errores->error('Fallo nativo QA',[]);
   return (object)['registro_id'=>200];
  }
  public function retorno_error(string $mensaje,mixed $data,bool $header,bool $ws=false):array {return $this->errores->error($mensaje,$data);}
 }
}
namespace gamboamartin\facturacion\models {
 class datos_adicionales_com_cliente_artistik {
  public array $registro=[];
  public static array $altas=[];
  public function __construct(\PDO $link){}
  public function alta_bd():\stdClass {self::$altas[]=$this->registro;return (object)['registro_id'=>1];}
 }
}
