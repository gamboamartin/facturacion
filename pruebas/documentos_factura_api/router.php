<?php
declare(strict_types=1);

namespace config {
    final class database
    {
        public string $db_host;
        public string $db_name = 'busqueda_ficticia';
        public string $db_user = 'root';
        public string $db_password = '';

        public function __construct()
        {
            $port = filter_var(getenv('DOCUMENTOS_QA_MYSQL_PORT'), FILTER_VALIDATE_INT);
            if (!$port || $port < 1024 || $port > 65535) {
                throw new \RuntimeException('Se requiere el MySQL local del escenario');
            }
            $this->db_host = '127.0.0.1;port=' . $port;
        }
    }

    final class generales
    {
        public bool $aplica_seguridad = true;
        public string $path_base;

        public function __construct()
        {
            $this->path_base = sys_get_temp_dir() . '/';
        }
    }
}

namespace {
    if (PHP_SAPI !== 'cli-server' || !is_file(sys_get_temp_dir() . '/qa-documentos-api')) {
        http_response_code(404);
        exit;
    }

    spl_autoload_register(static function (string $clase): void {
        $prefijo = 'gamboamartin\\facturacion\\';
        if (str_starts_with($clase, $prefijo)) {
            [$categoria, $nombre] = explode('\\', substr($clase, strlen($prefijo)), 2);
            $carpeta = $categoria === 'models' ? 'orm' : 'controllers';
            $archivo = dirname(__DIR__, 2) . '/' . $carpeta . '/' . $nombre . '.php';
            if (is_file($archivo)) {
                require $archivo;
            }
        }
    });

    require __DIR__ . '/modelos_qa.php';
    $_SERVER['HTTPS'] = 'on';
    \gamboamartin\facturacion\controllers\_sesion_http::procesa_peticion();
    http_response_code(404);
}
