<?php
declare(strict_types=1);
namespace gamboamartin\errores {
    class errores {
        public static bool $error = false;
        public function error(string $mensaje, mixed $data): array { self::$error = true; return ['error'=>true,'mensaje'=>$mensaje,'data'=>$data]; }
    }
}
namespace gamboamartin\facturacion\models {
    class com_precio_producto_vigencia {
        public static array $escrituras = [];
        public static array $historial = [];
        public function __construct(\PDO $link) {}
        public function historial_producto(int $producto): array { return self::$historial; }
        public function aplicar(array $row): \stdClass { self::$escrituras[]=['aplicar'=>$row];return (object)['registro_id'=>31]; }
        public function desactivar(int $id, int $producto, int $actor): \stdClass {self::$escrituras[]=['desactivar'=>[$id,$producto,$actor]];return (object)['registro_id'=>$id];}
    }
}
namespace {
    final class PrecioAclStatement extends PDOStatement {
        private array $params = [];
        public function __construct(private PrecioAclPDO $db, private string $sql) {}
        public function execute(?array $params=null): bool {$this->params=$params??[];$this->db->consultas[]=[$this->sql,$this->params];return true;}
        public function fetchColumn(int $column=0): mixed {return ($this->db->permisos[$this->params[1]??'']??false)?1:0;}
        public function fetch(int $mode=PDO::FETCH_DEFAULT, int $orientation=PDO::FETCH_ORI_NEXT, int $offset=0): mixed {return $this->db->producto;}
        public function fetchAll(int $mode=PDO::FETCH_DEFAULT, mixed ...$args): array {return [['id'=>21,'razon_social'=>'Persona QA','rfc'=>'XAXX010101000']];}
    }
    final class PrecioAclPDO extends PDO {
        public array $permisos=[];
        public array $consultas=[];
        public array|false $producto=['id'=>71,'codigo'=>'QA71','descripcion'=>'Producto ficticio','precio_base'=>'100.00'];
        public function __construct() {}
        public function prepare(string $query, array $options=[]): PDOStatement|false {return new PrecioAclStatement($this,$query);}
        public function query(string $query, ?int $fetchMode=null, mixed ...$fetchModeArgs): PDOStatement|false {return new PrecioAclStatement($this,$query);}
    }
}
