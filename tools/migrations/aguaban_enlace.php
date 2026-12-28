<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__.'/_aguaban_enlace.php';

try {
    $opciones = getopt('', ['app:', 'database:', 'apply', 'entorno:', 'confirmar-servidor:']);
    $app = realpath((string)($opciones['app'] ?? ''));
    if (!$app || !is_file($app.'/config/database.php')) {
        throw new RuntimeException('Indica la raíz de la instalación con --app.');
    }
    require $app.'/config/database.php';
    $config = new config\database();
    $base = $config->db_name;
    if (($opciones['database'] ?? null) !== $base) {
        throw new RuntimeException('Confirma el nombre exacto de la base configurada.');
    }
    $aplicar = isset($opciones['apply']);
    $bases = ['pruebas'=>'aguaban', 'desarrollo'=>'facturacion'];
    if ($aplicar && (($bases[$opciones['entorno'] ?? ''] ?? null) !== $base
        || !in_array($config->db_host, ['localhost', '127.0.0.1', '::1'], true)
        || ($opciones['confirmar-servidor'] ?? null) !== gethostname())) {
        throw new RuntimeException('Confirma servidor y entorno local de pruebas o desarrollo.');
    }
    $db = new PDO("mysql:host={$config->db_host};dbname=$base;charset=utf8mb4",
        $config->db_user, $config->db_password, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $plan = (new AguabanEnlaceMigracion($db))->ejecutar($base, $aplicar);
    echo json_encode(['servidor'=>gethostname(), ...$plan], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, ($error instanceof PDOException ? 'Comprueba el esquema y los permisos de la base.'
        : $error->getMessage()).PHP_EOL);
    exit(1);
}
