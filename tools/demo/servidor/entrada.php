<?php
declare(strict_types=1);

use Ivitec\Demo\{Entorno, Guarda, Recorrido};

require_once __DIR__.'/Entorno.php';
require_once __DIR__.'/Recorrido.php';
require_once __DIR__.'/Guarda.php';

try {
    header('Cache-Control: no-store');
    [$db, $permiso] = Entorno::cargar();
    Entorno::serializar($db);
    (new Guarda(new Recorrido($db, $permiso), $permiso))->aplicar();
} catch (Throwable $error) {
    $codigo = in_array($error->getCode(), [401,403,409], true) ? $error->getCode() : 503;
    http_response_code($codigo);
    exit('Acceso a la documentación no disponible.');
}
