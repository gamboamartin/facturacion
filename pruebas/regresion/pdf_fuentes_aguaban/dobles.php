<?php
declare(strict_types=1);
namespace config {
    final class generales {
        public mixed $formato_fuentes_pdf;
    }
}
namespace gamboamartin\errores {
    final class errores {
        public static bool $error = false;
        public function error(string $mensaje, array $data = []): array {
            self::$error = true;
            return ['error'=>true, 'mensaje'=>$mensaje, 'data'=>$data];
        }
    }
}
namespace gamboamartin\facturacion\models\_PDF {
    final class __CUSTOM_FPDI {
        public array $fuentes = [];
        public function AddFont(string $familia, string $estilo, string $archivo): void {
            $this->fuentes[] = [$familia, $estilo, $archivo];
        }
    }
}
