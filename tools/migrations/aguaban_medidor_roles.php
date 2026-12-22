<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/_aguaban_medidor_roles.php';

/** Entrada explícita de operación para desarrollo y Aguabán pruebas. */
final class AguabanMedidorRolesCli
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
        $modo = self::modo($opciones, $config->db_host, $base, $servidor);
        $pdo = new PDO(
            "mysql:host={$config->db_host};dbname=$base;charset=utf8mb4",
            $config->db_user,
            $config->db_password,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
        );
        return ['servidor' => $servidor, ...AguabanMedidorRolesMigracion::ejecutar($pdo, $base, $modo)];
    }

    private static function modo(array $opciones, string $host, string $base, string|false $servidor): string
    {
        $aplicar = isset($opciones['apply']);
        $revertir = isset($opciones['revert']);
        if ($aplicar && $revertir) {
            throw new RuntimeException('Elige aplicar o revertir en ejecuciones separadas.');
        }
        if (!$aplicar && !$revertir) {
            return 'plan';
        }

        self::confirmaDestino($opciones, $host, $base, $servidor);
        return $aplicar ? 'apply' : 'revert';
    }

    private static function confirmaDestino(array $opciones, string $host, string $base, string|false $servidor): void
    {
        $bases = ['desarrollo' => 'facturacion', 'pruebas' => 'aguaban'];
        $entorno = $opciones['entorno'] ?? '';
        if (($bases[$entorno] ?? null) !== $base || !in_array($host, ['localhost', '127.0.0.1', '::1'], true)) {
            throw new RuntimeException('Selecciona --entorno y una base local de desarrollo o Aguabán pruebas.');
        }
        if (($opciones['confirmar-base'] ?? null) !== $base || $servidor === false
            || ($opciones['confirmar-servidor'] ?? null) !== $servidor) {
            throw new RuntimeException('Confirma --confirmar-base y --confirmar-servidor con los valores del plan.');
        }
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    ini_set('display_errors', '0');
    try {
        $opciones = getopt('', ['app:', 'database:', 'apply', 'revert', 'entorno:', 'confirmar-base:', 'confirmar-servidor:']);
        echo json_encode(AguabanMedidorRolesCli::ejecutar($opciones),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), PHP_EOL;
    } catch (Throwable $error) {
        $mensaje = $error instanceof PDOException ? 'revisa MySQL 8, el esquema y los permisos.' : $error->getMessage();
        fwrite(STDERR, 'Migración de roles de medidor: ' . $mensaje . PHP_EOL);
        exit(1);
    }
}
