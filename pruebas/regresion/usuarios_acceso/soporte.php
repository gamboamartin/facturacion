<?php
namespace gamboamartin\errores {
    class errores {
        public static bool $error = false;
        public function error(string $mensaje, mixed $data): array {
            self::$error = true;
            return ['error' => $mensaje];
        }
    }
}
namespace gamboamartin\administrador\models {
    class adm_usuario {
        public array $registro = [];
        public array $actual = [];
        public \gamboamartin\errores\errores $error;
        public function __construct() { $this->error = new \gamboamartin\errores\errores(); }
        public function alta_bd(): array|\stdClass { return $this->registro; }
        public function modifica_bd(array $registro, int $id, bool $reactiva = false): array|\stdClass {
            return $registro;
        }
        public function registro(int $registro_id, bool $columnas_en_bruto, bool $retorno_obj): \stdClass {
            return (object) $this->actual;
        }
    }
}
