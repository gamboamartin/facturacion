<?php
declare(strict_types=1);
namespace gamboamartin\errores {
    class errores {
        public static bool $error=false;
        public function error(string $mensaje,mixed $data): array {self::$error=true;return ['error'=>true,'mensaje'=>$mensaje,'data'=>$data];}
    }
}
namespace gamboamartin\comercial\controllers {
    class controlador_com_cliente {
        public \PDO $link;
        public \gamboamartin\errores\errores $errores;
        public int $registro_id=71;
        public string $accion_titulo='';
    }
}
namespace gamboamartin\facturacion\models {
    class _correos_cliente {
        public static array $llamadas=[];
        public static bool $fallar=false;
        public function __construct(\PDO $link) {}
        public function cliente(int $id): array {self::$llamadas[]=['cliente',$id];return ['id'=>$id,'razon_social'=>'Cliente ficticio'];}
        public function listar(int $id): array {self::$llamadas[]=['listar',$id];return [['id'=>9,'descripcion'=>'qa@example.invalid','status'=>'activo']];}
        public function guardar(int $id,array $post): array {self::$llamadas[]=['guardar',$id,$post];if(self::$fallar)throw new \InvalidArgumentException('Datos de prueba inválidos.');return ['id'=>9];}
    }
}
namespace {
    final class CorreoAclPDO extends PDO {
        public array $permisos=[];
        public array $consultas=[];
        public function __construct() {}
        public function prepare(string $query,array $options=[]): PDOStatement|false {return new CorreoAclStatement($this,$query);}
    }
    final class CorreoAclStatement extends PDOStatement {
        private array $params=[];
        public function __construct(private CorreoAclPDO $db,private string $sql) {}
        public function execute(?array $params=null): bool {$this->params=$params??[];$this->db->consultas[]=[$this->sql,$this->params];return true;}
        public function fetchColumn(int $column=0): mixed {return ($this->db->permisos[$this->params[1]??'']??false)?1:0;}
    }
}
