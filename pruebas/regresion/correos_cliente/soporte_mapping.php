<?php
declare(strict_types=1);
namespace gamboamartin\errores {class errores {public static bool $error=false;}}
namespace base\orm {
    class _modelo_parent_sin_codigo {
        public \PDO $link;
        public array $registro=[];
        public object $validacion;
        public function alta_bd(array $keys_integra_ds=['descripcion']):array|\stdClass {return (object)['registro'=>$this->registro];}
    }
}
namespace gamboamartin\comercial\models {
    class com_email_cte {public static string $direccion='qa@example.invalid';public function __construct(\PDO $link){}public function registro(int $registro_id):array {return ['com_email_cte_descripcion'=>self::$direccion];}}
}
namespace gamboamartin\notificaciones\models {
    class not_receptor {public static string $direccion='qa@example.invalid';public function __construct(\PDO $link){}public function registro(int $registro_id):array {return ['not_receptor_email'=>self::$direccion];}}
}
