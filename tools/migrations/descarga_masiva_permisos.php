<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
ini_set('display_errors', '0');
require dirname(__DIR__,2).'/config/database.php';
require __DIR__.'/_descarga_masiva_permisos.php';
$options = getopt('', ['database:', 'groups:', 'apply', 'journal:']);
try {
    $db = new \config\database();
    if (($options['database'] ?? null) !== $db->db_name || !preg_match('/^[1-9][0-9]*(,[1-9][0-9]*)*$/D', $options['groups'] ?? '')) {
        throw new RuntimeException('Indica la base exacta y --groups con perfiles explícitos.');
    }
    $aplicar = isset($options['apply']); $diario = $options['journal'] ?? null;
    if ($aplicar) {
        $dir = is_string($diario) ? realpath(dirname($diario)) : false;
        if ($dir === false || !str_starts_with($diario, '/') || file_exists($diario)
            || str_starts_with($dir.'/', realpath(dirname(__DIR__,2)).'/') || (fileperms($dir) & 0077) !== 0) {
            throw new RuntimeException('El diario debe ser nuevo, privado y estar fuera de la web.');
        }
    }
    $pdo = new PDO('mysql:host='.$db->db_host.';dbname='.$db->db_name.';charset=utf8mb4',$db->db_user,$db->db_password,
        [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
    $guardar = $aplicar ? static function(array $r) use ($diario): void {
        umask(0077); $f=fopen($diario,'x');
        if (!$f) throw new RuntimeException('No se pudo crear el diario.');
        try {
            $contenido=json_encode($r,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n";
            if (fwrite($f,$contenido)!==strlen($contenido) || !fflush($f) || !fsync($f)) throw new RuntimeException('Diario incompleto.');
        } finally { fclose($f); }
    } : null;
    echo json_encode(DescargaMasivaPermisos::preparar($pdo,array_map('intval',explode(',',$options['groups'])),$aplicar,$guardar),JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR,'No se pudieron preparar los permisos: '.($e instanceof PDOException ? 'error de catálogo o base de datos' : $e->getMessage()).PHP_EOL);
    exit(1);
}
