<?php
declare(strict_types=1);
namespace gamboamartin\errores {
    class errores {
        public static bool $error = false;
        public function error(string $mensaje, mixed $data): array {
            self::$error = true;
            return ['mensaje' => $mensaje, 'data' => $data];
        }
    }
}
namespace gamboamartin\facturacion\models {
    class fc_nc_rel {
        public static array $consultas = [];
        public static array $respuestas = [];
        public static bool $respuesta = false;
        public static bool $fallo = false;
        public function __construct(public \PDO $link) {}
        public function existe(array $filtro): bool|array {
            self::$consultas[] = $filtro;
            if (self::$fallo) {
                \gamboamartin\errores\errores::$error = true;
                return ['mensaje' => 'Fallo simulado de consulta'];
            }
            $key = $filtro['fc_relacion_nc.id'] . ':' . $filtro['fc_factura.id'];
            return self::$respuestas[$key] ?? self::$respuesta;
        }
    }
}
namespace gamboamartin\template {
    class html {}
}
namespace gamboamartin\facturacion\html {
    class fc_nota_credito_html {
        public function __construct(\gamboamartin\template\html $html) {}
        public function input_monto_aplicado_factura(array $class_css, int $cols, \stdClass $row_upd,
                                                     bool $value_vacio, string $name): string {
            return '<input name="' . $name . '" value="">';
        }
    }
}
namespace {
    final class ConexionRelacionesSinRed extends \PDO {
        public function __construct() {}
    }
}
