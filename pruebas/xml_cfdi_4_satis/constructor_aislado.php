<?php
declare(strict_types=1);

use gamboamartin\errores\errores;
use gamboamartin\xml_cfdi_4\xml;

set_error_handler(static function (int $nivel, string $mensaje, string $archivo, int $linea): never {
    throw new ErrorException($mensaje, 0, $nivel, $archivo, $linea);
});
if ($argc !== 3 || !is_dir($argv[1]) || !in_array($argv[2], ['limpio','previo'], true)) {
    throw new RuntimeException('Se requieren vendor QA y escenario aislado explícitos.');
}
$vendor = realpath($argv[1]);
$modo = $argv[2];
$fuentes = [
    'gamboamartin\\xml_cfdi_4\\xml' => 'gamboa.martin/xml_cfdi_4/src/xml.php',
    'gamboamartin\\xml_cfdi_4\\validacion' => 'gamboa.martin/xml_cfdi_4/src/validacion.php',
    'gamboamartin\\errores\\errores' => 'gamboa.martin/errores/src/errores.php',
    'gamboamartin\\validacion\\validacion' => 'gamboa.martin/validacion/src/validacion.php',
    'gamboamartin\\validacion\\_codigos' => 'gamboa.martin/validacion/src/_codigos.php',
];
require $vendor.'/composer/ClassLoader.php';
$mapa = require $vendor.'/composer/autoload_psr4.php';
$cargador = new \Composer\Autoload\ClassLoader();
foreach (['gamboamartin\\xml_cfdi_4\\','gamboamartin\\validacion\\','gamboamartin\\errores\\'] as $prefijo) {
    if (!isset($mapa[$prefijo])) { throw new RuntimeException('Namespace real requerido.'); }
    $cargador->addPsr4($prefijo, $mapa[$prefijo]);
}
spl_autoload_register(static function (string $clase) use ($cargador, $fuentes, $vendor): void {
    if (!isset($fuentes[$clase])) { throw new RuntimeException('Clase fuera del aislamiento: '.$clase); }
    $archivo = $cargador->findFile($clase);
    if ($archivo === false || realpath($archivo) !== realpath($vendor.'/'.$fuentes[$clase])) {
        throw new RuntimeException('Fuente distinta de la clase real.');
    }
    require $archivo;
});
foreach ($fuentes as $clase => $archivo) {
    if (!class_exists($clase) || realpath((new ReflectionClass($clase))->getFileName()) !== realpath($vendor.'/'.$archivo)) {
        throw new RuntimeException('No se acreditó una fuente real.');
    }
}
errores::$error = $modo === 'previo';
errores::$out = [];
$_SESSION = [];
$despues = false;
$instanciaValida = false;
$salidaLegacy = '';
$nivelBuffer = ob_get_level();
// Observador del proceso, no de la biblioteca: sigue ejecutándose cuando el constructor hace exit.
register_shutdown_function(static function () use (&$despues, &$instanciaValida, &$salidaLegacy, $nivelBuffer, $vendor, $fuentes): void {
    if (ob_get_level() > $nivelBuffer) { $salidaLegacy = (string)ob_get_clean(); }
    $permitidos = [realpath(__FILE__), realpath($vendor.'/composer/ClassLoader.php'), realpath($vendor.'/composer/autoload_psr4.php')];
    $hashes = [];
    foreach ($fuentes as $archivo) {
        $permitidos[] = realpath($vendor.'/'.$archivo);
        $hashes[$archivo] = hash_file('sha256', $vendor.'/'.$archivo);
    }
    // Se imprime sin modificar el dump original; el padre lo conserva íntegro en evidencia privada.
    echo $salidaLegacy;
    preg_match('/^    \[mensaje_limpio\] => ([^\r\n]*)$/m', $salidaLegacy, $mensajeLegacy);
    $reporte = [
        'despues' => $despues,
        'instancia_valida' => $instanciaValida,
        'estado_error' => errores::$error,
        'mensaje_legacy' => $mensajeLegacy[1] ?? null,
        'salida_legacy_sha256' => hash('sha256', $salidaLegacy),
        'fuentes_sha256' => $hashes,
        'solo_fuentes_permitidas' => array_diff(array_map('realpath', get_included_files()), $permitidos) === [],
        'sin_configuracion' => !class_exists('config\\database', false) && !class_exists('config\\generales', false),
        'sin_sesion_php' => session_status() === PHP_SESSION_NONE,
        'sin_extensiones_bd' => !extension_loaded('pdo') && !extension_loaded('mysqli'),
        'ultimo_error_php' => error_get_last(),
    ];
    echo 'OBSERVADOR='.json_encode($reporte, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
});
echo "ANTES\nESTADO_PREVIO=".($modo === 'previo' ? '1' : '0')."\n";
ob_start();
$validador = new xml();
$salidaLegacy = (string)ob_get_clean();
$instanciaValida = $validador instanceof xml
    && (new ReflectionClass($validador))->getName() === xml::class;
$despues = true;
echo "DESPUES\n";
