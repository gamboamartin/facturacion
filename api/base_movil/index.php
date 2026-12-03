<?php
namespace base_movil\v1;

use base\conexion;
use base_movil\v1\src\app_archivo;
use base_movil\v1\src\app_config;
use base_movil\v1\src\app_dispositivo;
use base_movil\v1\src\app_push;
use base_movil\v1\src\app_screens;
use base_movil\v1\src\app_sesion;
use config\generales;
use ReflectionMethod;
use Throwable;

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Accept, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

/**
 * Única salida de error del API: código HTTP real + cuerpo {error, mensaje}.
 * Prototipo #4: el cliente decide qué mostrar según el código.
 */
function responde_error(int $codigo, string $mensaje): void
{
    http_response_code($codigo);
    echo json_encode(array('error' => 1, 'mensaje' => $mensaje), JSON_UNESCAPED_UNICODE);
    exit;
}

chdir(__DIR__ . '/../..');
require 'init.php';

// init.php (compartido) enciende display_errors. En el API un warning
// impreso rompe el JSON y puede mostrar rutas del servidor: aquí los
// errores van solo al log.
ini_set('display_errors', '0');
ini_set('log_errors', '1');

require 'vendor/autoload.php';
require_once __DIR__ . '/src/app_archivo.php';
require_once __DIR__ . '/src/app_config.php';
require_once __DIR__ . '/src/app_dispositivo.php';
require_once __DIR__ . '/src/app_screens.php';
require_once __DIR__ . '/src/app_sesion.php';
require_once __DIR__ . '/src/fcm_envio.php';
require_once __DIR__ . '/src/app_push.php';
require_once __DIR__ . '/src/proyecto.php';

/**
 * Busca el método solicitado en las clases de servicio del proyecto activo
 * configuradas en api/base_movil/proyectos/{proyecto}/*.php (excluye pantallas.php).
 */
function resuelve_clase_proyecto(string $method): ?string
{
    if (preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $method) !== 1 || str_starts_with($method, '__')) {
        return null;
    }

    if (!class_exists(generales::class)) {
        return null;
    }

    $proyecto = (new generales())->base_movil_proyecto ?? null;
    if (!is_string($proyecto) || preg_match('/^[a-z][a-z0-9_]*$/', $proyecto) !== 1) {
        return null;
    }

    $directorio = __DIR__ . '/proyectos/' . $proyecto;
    if (!is_dir($directorio)) {
        return null;
    }

    $archivos = glob($directorio . '/*.php');
    if (!is_array($archivos)) {
        return null;
    }

    sort($archivos);
    foreach ($archivos as $archivo) {
        $nombre_clase = basename($archivo, '.php');
        if ($nombre_clase === 'pantallas' || !is_file($archivo)) {
            continue;
        }
        if (preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $nombre_clase) !== 1) {
            continue;
        }

        require_once $archivo;
        $fqcn = 'base_movil\\v1\\proyectos\\' . $proyecto . '\\' . $nombre_clase;
        if (!class_exists($fqcn, false) || !method_exists($fqcn, $method)) {
            continue;
        }

        $reflexion = new ReflectionMethod($fqcn, $method);
        if (!$reflexion->isPublic() || $reflexion->isStatic()) {
            continue;
        }

        return $fqcn;
    }

    return null;
}

if (!isset($_GET['method']) || !is_string($_GET['method']) || trim($_GET['method']) === '') {
    responde_error(400, 'Error $_GET[method] debe existir.');
}

$method = trim($_GET['method']);

$rutas = array(
    'obten_pantalla' => app_screens::class,
    'guarda_registro' => app_screens::class,
    'login' => app_sesion::class,
    'logout' => app_sesion::class,
    'pantallas_offline' => app_screens::class,
    'configuracion_app' => app_config::class,
    'registra_push_token' => app_push::class,
    'envia_notificacion_prueba' => app_push::class,
    'valida_dispositivo' => app_dispositivo::class,
    'sincroniza_incidencias' => app_dispositivo::class,
    'sube_archivo' => app_archivo::class,
);

try {
    $clase = $rutas[$method] ?? resuelve_clase_proyecto($method);
    if ($clase === null) {
        responde_error(404, 'Error metodo no habilitado en el router.');
    }

    $con = new conexion();
    $link = conexion::$link;

    $app = new $clase($link);

    if (!method_exists($app, $method)) {
        responde_error(500, 'Error el metodo no existe en la clase.');
    }

    $resultado = $app->$method();
} catch (Throwable $e) {
    // El detalle nunca sale al cliente: queda en el log del servidor.
    error_log('base_movil ' . $method . ': ' . $e->getMessage() . ' en ' . $e->getFile() . ':' . $e->getLine());
    responde_error(500, 'Error interno del servidor.');
}

if (isset($resultado['error'])) {
    $codigo = (int)($resultado['http_code'] ?? 500);
    $mensaje = $resultado['mensaje_limpio'] ?? 'Error al procesar la solicitud';
    responde_error($codigo, $mensaje);
}

echo json_encode($resultado, JSON_UNESCAPED_UNICODE);