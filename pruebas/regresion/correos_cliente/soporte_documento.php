<?php
declare(strict_types=1);
namespace gamboamartin\errores {class errores {public static bool $error=false;public function error(string $mensaje,mixed $data):array {self::$error=true;return ['error'=>true,'mensaje'=>$mensaje,'data'=>$data];}}}
namespace gamboamartin\facturacion\models {
    class _data_mail {
        public string $tabla='fc_email';
        public array $filtros=[],$filas=[];
        public function filtro_and(array $filtro):\stdClass {$this->filtros[]=$filtro;return (object)['n_registros'=>count($this->filas),'registros'=>$this->filas];}
    }
}
