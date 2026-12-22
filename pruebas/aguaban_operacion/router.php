<?php
declare(strict_types=1);

namespace config {
    final class database
    {
        public string $db_host = 'localhost';
        public string $db_name = 'aguaban_qa';
        public string $db_user = 'root';
        public string $db_password = '';
    }

    final class generales
    {
        public readonly string $path_base;
        public readonly string $path_evidencias_prefactura;

        public function __construct()
        {
            $this->path_base = dirname(__DIR__, 2);
            $this->path_evidencias_prefactura = (string)getenv('QA_AGUABAN_EXPEDIENTE');
        }
    }
}

namespace {
    require dirname(__DIR__, 2).'/vendor/autoload.php';

    if (getenv('QA_AGUABAN_HTTP') !== '1' || PHP_SAPI !== 'cli-server') {
        http_response_code(404);
        exit;
    }

    // La prueba HTTP local simula la marca que coloca TLS al entregar la petición a PHP.
    $_SERVER['HTTPS'] = 'on';
    \gamboamartin\facturacion\controllers\_sesion_http::procesa_peticion();
    http_response_code(404);
}
