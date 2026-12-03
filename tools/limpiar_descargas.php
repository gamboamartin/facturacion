<?php
declare(strict_types=1);
/**
 * Limpia trabajos de descarga vencidos de esta instalación, sin información personal.
 * Ejecutar con el usuario del servidor PHP; cada 30 minutos es suficiente.
 * php tools/limpiar_descargas.php          # sólo conteos, sin eliminar
 * php tools/limpiar_descargas.php --apply  # elimina exclusivamente trabajos válidos vencidos
 * No elimina directorios desconocidos, enlaces, trabajos vigentes ni bloqueados.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
ini_set('display_errors', '0');
require dirname(__DIR__).'/vendor/autoload.php';
try {
    $opciones = getopt('', ['apply','limit:','help']);
    if (isset($opciones['help'])) {
        echo "Uso: php tools/limpiar_descargas.php [--apply] [--limit=100]\nSin --apply sólo informa conteos; no muestra rutas, usuarios ni documentos.\n";
        exit(0);
    }
    $limite = filter_var($opciones['limit'] ?? 100, FILTER_VALIDATE_INT);
    if (!$limite || $limite < 1 || $limite > 10000) throw new InvalidArgumentException('Límite no válido.');
    $base = realpath((new \config\generales())->path_base);
    if ($base === false) throw new RuntimeException('Instalación no disponible.');
    $raiz = sys_get_temp_dir().'/ivitec-descargas-'.substr(hash('sha256', $base), 0, 20);
    if (str_starts_with($raiz.'/', rtrim($base, '/').'/')) throw new RuntimeException('La carpeta debe estar fuera de la aplicación.');
    $resultado = \gamboamartin\facturacion\models\_descarga_lote::limpiar_vencidos($raiz, $limite, isset($opciones['apply']));
    echo json_encode($resultado, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)."\n";
    exit($resultado['errores'] > 0 ? 1 : 0);
} catch (Throwable $e) {
    fwrite(STDERR, "No se pudo completar la limpieza de descargas. Revisa la instalación y los permisos del usuario de PHP.\n");
    exit(1);
}
