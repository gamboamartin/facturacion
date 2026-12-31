<?php
declare(strict_types=1);

use Ivitec\Demo\{Entorno, Recorrido};

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
if ($argc > 2 || ($argc === 2 && $argv[1] !== '--revocar')) {
    exit(2);
}

require_once __DIR__.'/Entorno.php';
require_once __DIR__.'/Recorrido.php';

try {
    [$db, $permiso] = Entorno::cargar();
    Entorno::serializar($db);
    (new Recorrido($db, $permiso))->depurar($argc === 2);
} catch (Throwable) {
    fwrite(STDERR, 'No se pudo completar la limpieza de documentación.'.PHP_EOL);
    exit(1);
}
