<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
ini_set('display_errors', '0');
require dirname(__DIR__, 2).'/config/database.php';
require __DIR__.'/_autorizacion_reintento_permisos.php';
try {
    $o = getopt('', ['database:', 'group-id:', 'group-code:', 'apply', 'journal:']);
    $c = new \config\database();
    if (($o['database'] ?? null) !== $c->db_name || !is_string($o['group-id'] ?? null)
        || !preg_match('/^[1-9][0-9]*$/D', $o['group-id']) || !is_string($o['group-code'] ?? null)) {
        throw new RuntimeException('Indica --database exacta, --group-id y --group-code del perfil autorizado.');
    }
    $aplicar = isset($o['apply']); $diario = $o['journal'] ?? null;
    if ($aplicar) {
        $dir = is_string($diario) ? realpath(dirname($diario)) : false;
        if ($dir === false || !str_starts_with($diario, '/') || file_exists($diario) || is_link($diario)
            || str_starts_with($dir.'/', realpath(dirname(__DIR__, 2)).'/') || (fileperms($dir) & 0077) !== 0) {
            throw new RuntimeException('El diario debe ser nuevo, privado y estar fuera de la web.');
        }
    }
    $pdo = new PDO('mysql:host='.$c->db_host.';dbname='.$c->db_name.';charset=utf8mb4', $c->db_user, $c->db_password,
        [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES=>false]);
    $guardar = $aplicar ? static function(array $r) use ($diario): void {
        umask(0077); $f = fopen($diario, 'x');
        if (!$f) throw new RuntimeException('No se pudo crear el diario.');
        try {
            $contenido = json_encode($r, JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n";
            if (fwrite($f, $contenido) !== strlen($contenido) || !fflush($f) || !fsync($f)) throw new RuntimeException('Diario incompleto.');
        } finally { fclose($f); }
    } : null;
    echo json_encode(AutorizacionReintentoPermisos::preparar($pdo, (int)$o['group-id'], $o['group-code'], $aplicar, $guardar), JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, 'Permisos no aplicados: '.($e instanceof PDOException ? 'error de catálogo o base de datos' : $e->getMessage()).PHP_EOL);
    exit(1);
}
