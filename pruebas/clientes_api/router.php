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
            $port = filter_var(getenv('CLIENTES_QA_MYSQL_PORT'), FILTER_VALIDATE_INT);
            if (!$port || $port < 1024 || $port > 65535) {
                throw new \RuntimeException('Se requiere la BD del laboratorio.');
            }
            $this->db_host = '127.0.0.1;port=' . $port;
        }
    }

    final class generales
    {
        public bool $aplica_seguridad = true;
        public string $url_base = 'https://clientes.example.test/';
        public string $path_base;

        public function __construct()
        {
            $this->path_base = sys_get_temp_dir();
        }
    }
}

namespace gamboamartin\errores {
    final class errores
    {
        public static bool $error = false;
    }
}

namespace gamboamartin\facturacion\models {
    /** Sustituye la frontera ORM de cambio de estado y eliminación de clientes. */
    final class com_cliente
    {
        public array $campos_tabla = ['id', 'rfc', 'razon_social'];
        public array $campos_obligatorios = ['razon_social', 'rfc'];

        public function __construct(private readonly \PDO $link)
        {
        }

        public function status(string $campo, int $registro_id): object
        {
            if (!$this->link->inTransaction() || $campo !== 'status') {
                throw new \RuntimeException('El doble requiere una escritura transaccional.');
            }
            if (($_SERVER['HTTP_X_QA_DESFASE'] ?? '') === '1') usleep(150000);
            $q = $this->link->prepare("UPDATE com_cliente SET status=IF(status='activo','inactivo','activo') WHERE id=?");
            $q->execute([$registro_id]);
            if ($registro_id === 2 && ($_SERVER['HTTP_X_QA_TERMINA'] ?? '') === '1') {
                echo 'diagnostico interno del modelo simulado';
                exit;
            }
            return (object)['registro_id'=>$registro_id];
        }

        public function elimina_bd(int $id): object
        {
            if (!$this->link->inTransaction()) {
                throw new \RuntimeException('El doble requiere una escritura transaccional.');
            }
            $q = $this->link->prepare('DELETE FROM com_cliente WHERE id=?');
            $q->execute([$id]);
            return (object)['registro_id'=>$id];
        }
    }

    final class com_email_cte
    {
        public function __construct(private readonly \PDO $link)
        {
        }

        public function elimina_bd(int $id): object
        {
            if (!$this->link->inTransaction()) {
                throw new \RuntimeException('El doble requiere una escritura transaccional.');
            }
            $q = $this->link->prepare('DELETE FROM com_email_cte WHERE id=?');
            $q->execute([$id]);
            return (object)['registro_id' => $id];
        }
    }
}

namespace {
    if (PHP_SAPI !== 'cli-server' || !is_file(sys_get_temp_dir() . '/qa-clientes-api')) {
        http_response_code(404);
        exit;
    }
    spl_autoload_register(static function (string $clase): void {
        $prefijo = 'gamboamartin\\facturacion\\';
        if (str_starts_with($clase, $prefijo)) {
            [$categoria,$nombre] = explode('\\', substr($clase, strlen($prefijo)), 2);
            $carpeta = $categoria === 'models' ? 'orm' : 'controllers';
            $archivo = dirname(__DIR__, 2) . '/' . $carpeta . '/' . $nombre . '.php';
            if (is_file($archivo)) require $archivo;
        }
    });
    $_SERVER['HTTPS'] = 'on';
    \gamboamartin\facturacion\controllers\_sesion_http::procesa_peticion();
    http_response_code(404);
}
