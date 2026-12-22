<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__.'/_aguaban_operacion_medicion.php';

function instalar_medicion(array $opciones): array
{
    $app = realpath((string)($opciones['app'] ?? ''));
    if (!$app || !is_file($app.'/config/database.php')) {
        throw new RuntimeException('Indica --app con la raíz de la instalación.');
    }
    require $app.'/config/database.php';
    $config = new config\database();
    if (($opciones['database'] ?? null) !== $config->db_name) {
        throw new RuntimeException('Confirma el nombre exacto de la base de la instalación.');
    }
    $aplicar = isset($opciones['apply']);
    if ($aplicar) {
        confirmar_medicion($opciones, $config->db_name, $config->db_host);
    }
    $link = new PDO("mysql:host={$config->db_host};dbname={$config->db_name};charset=utf8mb4",
        $config->db_user, $config->db_password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    return ['servidor' => gethostname(), ...(new AguabanOperacionMedicionMigracion($link))->ejecutar($config->db_name, $aplicar)];
}

function confirmar_medicion(array $opciones, string $base, string $host): void
{
    $entornos = ['desarrollo' => 'facturacion', 'pruebas' => 'aguaban'];
    if (!in_array($host, ['localhost', '127.0.0.1', '::1'], true)
        || ($entornos[$opciones['entorno'] ?? ''] ?? null) !== $base
        || ($opciones['confirmar-servidor'] ?? null) !== gethostname()) {
        throw new RuntimeException('La aplicación requiere desarrollo o pruebas y el servidor local confirmado.');
    }
}

try {
    $resultado = instalar_medicion(getopt('', ['app:', 'database:', 'apply', 'entorno:', 'confirmar-servidor:']));
    echo json_encode($resultado, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, ($error instanceof PDOException ? 'Revisa el esquema y los permisos de la instalación.' : $error->getMessage()).PHP_EOL);
    exit(1);
}
