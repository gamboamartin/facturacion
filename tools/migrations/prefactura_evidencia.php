<?php
declare(strict_types=1);

// Opt-in por interfaz. Nunca se incluye desde una acción web.
if (PHP_SAPI !== 'cli') { http_response_code(404);exit; }
ini_set('display_errors', '0');
$opciones = getopt('', ['database:', 'apply', 'journal:', 'output-private:', 'clasificar-documentos']);
require dirname(__DIR__, 2).'/config/database.php';
require __DIR__.'/_prefactura_evidencia.php';
try {
    $db = new \config\database();
    if (($opciones['database'] ?? null) !== $db->db_name) { throw new RuntimeException('Indica --database con el nombre exacto de la base configurada.'); }
    $pdo = new PDO('mysql:host='.$db->db_host.';dbname='.$db->db_name.';charset=utf8mb4', $db->db_user, $db->db_password,
        [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES=>false]);
    if (isset($opciones['journal'], $opciones['output-private'])) { throw new RuntimeException('Usa solo --journal o --output-private.'); }
    $ruta = $opciones['journal'] ?? $opciones['output-private'] ?? null;
    $guardar = null;
    if (isset($opciones['apply'])) {
        $padre = is_string($ruta) ? realpath(dirname($ruta)) : false;
        $raiz = realpath(dirname(__DIR__, 2));
        if (!is_string($ruta) || !str_starts_with($ruta, '/') || !$padre || !$raiz || !is_dir($padre)
            || $padre === $raiz || str_starts_with($padre, $raiz.'/') || (fileperms($padre)&0077) !== 0
            || is_link($ruta) || file_exists($ruta)) {
            throw new RuntimeException('Usa --journal=/directorio-privado/diario-nuevo.json fuera de la aplicación, con directorio 0700.');
        }
        $reserva = fopen($ruta, 'x');
        if ($reserva === false) { throw new RuntimeException('No se pudo reservar el diario privado.'); }
        chmod($ruta, 0600);fclose($reserva);
        $guardar = static function (array $diario) use ($ruta, $padre): void {
            $temporal = $padre.'/.pf-evidencia-'.bin2hex(random_bytes(16)).'.tmp';
            $archivo = fopen($temporal, 'x');
            if ($archivo === false) { throw new RuntimeException('No se pudo preparar el diario privado.'); }
            try {
                chmod($temporal, 0600);
                $json = json_encode($diario, JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;
                if (fwrite($archivo, $json) !== strlen($json) || !fflush($archivo) || !fsync($archivo)) {
                    throw new RuntimeException('No se pudo conservar el diario; no continúes sin revisar la instalación.');
                }
                fclose($archivo);$archivo = null;
                if (is_link($ruta) || !rename($temporal, $ruta)) { throw new RuntimeException('No se pudo confirmar el diario privado.'); }
                $dir = fopen($padre, 'r');
                if ($dir === false) { throw new RuntimeException('No se pudo sincronizar el directorio del diario.'); }
                try { if (!fsync($dir)) { throw new RuntimeException('No se pudo sincronizar el directorio del diario.'); } }
                finally { fclose($dir); }
            } finally {
                if (is_resource($archivo)) { fclose($archivo); }
                if (is_file($temporal)) { unlink($temporal); }
            }
        };
    } elseif ($ruta !== null) { throw new RuntimeException('El diario se utiliza únicamente con --apply.'); }
    echo json_encode(PrefacturaEvidenciaMigracion::preparar(
        $pdo, isset($opciones['apply']), $guardar, isset($opciones['clasificar-documentos'])
    ), JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR), PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, 'No se pudo preparar evidencias de prefactura: '.($error instanceof PDOException ? 'revisa compatibilidad y permisos de la base.' : $error->getMessage()).PHP_EOL);
    exit(1);
}
