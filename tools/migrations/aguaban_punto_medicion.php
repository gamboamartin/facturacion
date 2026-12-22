<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/_aguaban_punto_medicion.php';

/** Operador explícito, fuera de las peticiones web y de las tareas programadas. */
final class AguabanPuntoMedicionCli
{
    public static function ejecutar(array $opciones): array
    {
        $app = realpath((string)($opciones['app'] ?? ''));
        if ($app === false || !is_file($app . '/config/database.php')) {
            throw new RuntimeException('Indica --app con la raíz de la instalación.');
        }

        require_once $app . '/config/database.php';
        $config = new config\database();
        $base = $config->db_name;
        if (($opciones['database'] ?? null) !== $base) {
            throw new RuntimeException('Indica --database con el nombre exacto de la base configurada.');
        }

        $servidor = gethostname();
        $aplicar = isset($opciones['apply']);
        if ($aplicar) {
            self::autorizaCambios($opciones, $config->db_host, $base, $servidor);
        }

        $pdo = new PDO(
            "mysql:host={$config->db_host};dbname=$base;charset=utf8mb4",
            $config->db_user,
            $config->db_password,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
        );
        return ['servidor' => $servidor, ...AguabanPuntoMedicionMigracion::ejecutar($pdo, $base, $aplicar)];
    }

    private static function autorizaCambios(array $opciones, string $host, string $base, string|false $servidor): void
    {
        $bases = ['desarrollo' => 'facturacion', 'pruebas' => 'aguaban'];
        $entorno = $opciones['entorno'] ?? '';
        if (($bases[$entorno] ?? null) !== $base || !in_array($host, ['localhost', '127.0.0.1', '::1'], true)) {
            throw new RuntimeException('Selecciona --entorno y una base local de desarrollo o Aguabán pruebas.');
        }
        if (($opciones['confirmar-base'] ?? null) !== $base
            || $servidor === false || ($opciones['confirmar-servidor'] ?? null) !== $servidor) {
            throw new RuntimeException('Confirma --confirmar-base y --confirmar-servidor con los valores del plan.');
        }
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    ini_set('display_errors', '0');
    try {
        $opciones = getopt('', ['app:', 'database:', 'apply', 'entorno:', 'confirmar-base:', 'confirmar-servidor:']);
        $resultado = AguabanPuntoMedicionCli::ejecutar($opciones);
        echo json_encode($resultado, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), PHP_EOL;
    } catch (Throwable $error) {
        $mensaje = $error instanceof PDOException ? 'revisa el esquema, la conexión y los permisos de la base.' : $error->getMessage();
        fwrite(STDERR, 'Migración de puntos: ' . $mensaje . PHP_EOL);
        exit(1);
    }
}
