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
            $port = filter_var(getenv('BUSQUEDA_API_MYSQL_PORT'), FILTER_VALIDATE_INT);
            if (!$port || $port < 1024 || $port > 65535) {
                throw new \RuntimeException('Laboratorio sin puerto local de MySQL');
            }
            $this->db_host = '127.0.0.1;port=' . $port;
        }
    }
    final class generales { public bool $aplica_seguridad = true; }
}

namespace {
    if (PHP_SAPI !== 'cli-server') {
        http_response_code(404);
        exit;
    }
    spl_autoload_register(static function (string $clase): void {
        $prefijo = 'gamboamartin\\facturacion\\';
        if (!str_starts_with($clase, $prefijo)) {
            return;
        }
        [$categoria, $nombre] = explode('\\', substr($clase, strlen($prefijo)), 2);
        $carpeta = $categoria === 'models' ? 'orm' : 'controllers';
        require dirname(__DIR__, 2) . '/' . $carpeta . '/' . $nombre . '.php';
    });
    $_SERVER['HTTPS'] = 'on';
    \gamboamartin\facturacion\controllers\_sesion_http::procesa_peticion();
    http_response_code(404);
}
