<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/recursos_facturacion_api.php';

/** Instalación separada de la API de emisión. El DDL y los permisos tienen verificaciones propias. */
final class InstalacionEmisionFacturasApi
{
    private const TABLA = 'fc_emision_operacion_api';

    private const COLUMNAS = [
        'id' => ['bigint', false],
        'usuario_id' => ['bigint', false],
        'grupo_id' => ['bigint', false],
        'factura_id' => ['bigint', true],
        'operacion' => ['varchar(40)', false],
        'clave' => ['char(64)', false],
        'huella' => ['char(64)', false],
        'correlacion' => ['varchar(120)', true],
        'version_anterior' => ['char(64)', true],
        'version_nueva' => ['char(64)', true],
        'ajuste' => ['json', true],
        'respuesta' => ['json', true],
        'http_estado' => ['smallint unsigned', true],
        'fecha_alta' => ['datetime(6)', false],
    ];

    public static function ejecutar(PDO $db, string $base, bool $aplicar = false, ?string $diario = null): array
    {
        if ($base === '' || $db->query('SELECT DATABASE()')->fetchColumn() !== $base || $db->inTransaction()) {
            throw new RuntimeException('Indica la base exacta y usa una conexión sin transacción abierta.');
        }

        if (!$aplicar) {
            return self::plan($db, $base);
        }

        self::validarDiario($diario);
        $nombre = 'fc_emision_' . substr(hash('sha256', $base), 0, 52);
        $bloqueo = $db->prepare('SELECT GET_LOCK(?, 0)');
        $bloqueo->execute([$nombre]);
        if ((int)$bloqueo->fetchColumn() !== 1) {
            throw new RuntimeException('Ya se está preparando la API de emisión en esta base.');
        }

        try {
            $plan = self::plan($db, $base);
            $crear = $plan['tabla_auditoria'] === 'pendiente';
            if ($crear) {
                $sql = file_get_contents(__DIR__ . '/sql/fc_emision_operacion_api.sql');
                if ($sql === false || $sql === '' || $db->exec($sql) === false || !self::tablaValida($db, $base)) {
                    throw new RuntimeException('No se pudo crear y verificar la tabla de auditoría de emisión.');
                }
            }

            $permisos = RecursosFacturacionApiConfiguracion::ejecutar($db, true, $diario, soloEmision: true);
            return ['base' => $base, 'tabla_auditoria' => $crear ? 'creada' : 'existente', ...$permisos];
        } finally {
            $liberar = $db->prepare('SELECT RELEASE_LOCK(?)');
            $liberar->execute([$nombre]);
        }
    }

    private static function plan(PDO $db, string $base): array
    {
        $tabla = self::tablaValida($db, $base) ? 'existente' : 'pendiente';
        $permisos = RecursosFacturacionApiConfiguracion::ejecutar($db, false, null, soloEmision: true);
        return ['base' => $base, 'tabla_auditoria' => $tabla, ...$permisos];
    }

    private static function validarDiario(?string $diario): void
    {
        $directorio = $diario !== null ? realpath(dirname($diario)) : false;
        if ($directorio === false || !str_starts_with($directorio, '/srv/')
            || $diario !== $directorio . '/' . basename($diario) || file_exists($diario) || is_link($diario)
            || !is_writable($directorio) || (fileperms($directorio) & 0077) !== 0) {
            throw new RuntimeException('Indica un diario nuevo en un directorio privado de /srv.');
        }
    }

    private static function tablaValida(PDO $db, string $base): bool
    {
        $q = $db->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=? AND TABLE_NAME=?');
        $q->execute([$base, self::TABLA]);
        $motor = $q->fetchColumn();
        if ($motor === false) {
            return false;
        }
        if ($motor !== 'InnoDB') {
            throw new RuntimeException('La tabla de auditoría debe ser InnoDB.');
        }

        $q = $db->prepare('SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLLATION_NAME, EXTRA
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=? AND TABLE_NAME=?');
        $q->execute([$base, self::TABLA]);
        $columnas = $q->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
        self::validarColumnas($columnas);
        self::validarIndices($db, $base);
        return true;
    }

    private static function validarColumnas(array $columnas): void
    {
        if (count($columnas) !== count(self::COLUMNAS)) {
            throw new RuntimeException('El conjunto de columnas de auditoría no corresponde a la migración.');
        }
        foreach (self::COLUMNAS as $nombre => [$tipo, $admiteNulo]) {
            $columna = $columnas[$nombre] ?? [];
            if (($columna['COLUMN_TYPE'] ?? null) !== $tipo
                || ($columna['IS_NULLABLE'] ?? null) !== ($admiteNulo ? 'YES' : 'NO')
                || ($tipo === 'char(64)' && $columna['COLLATION_NAME'] !== 'ascii_bin')
                || ($nombre === 'id' && $columna['EXTRA'] !== 'auto_increment')) {
                throw new RuntimeException('La tabla de auditoría tiene una columna incompatible: ' . $nombre);
            }
        }
    }

    private static function validarIndices(PDO $db, string $base): void
    {
        $q = $db->prepare('SELECT INDEX_NAME, NON_UNIQUE, COLUMN_NAME, SUB_PART
            FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=? AND TABLE_NAME=? ORDER BY INDEX_NAME, SEQ_IN_INDEX');
        $q->execute([$base, self::TABLA]);
        $indices = [];
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $columna) {
            if ((int)$columna['NON_UNIQUE'] === 0
                && !in_array($columna['INDEX_NAME'], ['PRIMARY', 'emision_api_idempotencia'], true)) {
                throw new RuntimeException('La tabla de auditoría tiene índices únicos adicionales incompatibles.');
            }
            if ($columna['SUB_PART'] === null) {
                $indices[$columna['INDEX_NAME']][] = [(int)$columna['NON_UNIQUE'], $columna['COLUMN_NAME']];
            }
        }
        if (($indices['PRIMARY'] ?? null) !== [[0, 'id']]
            || ($indices['emision_api_idempotencia'] ?? null) !== [[0, 'usuario_id'], [0, 'clave']]
            || ($indices['emision_api_historial'] ?? null) !== [[1, 'factura_id'], [1, 'fecha_alta'], [1, 'id']]) {
            throw new RuntimeException('La tabla de auditoría tiene índices incompatibles.');
        }
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    ini_set('display_errors', '0');
    $opciones = getopt('', ['app:', 'database:', 'apply', 'diario:']);
    try {
        $app = realpath((string)($opciones['app'] ?? ''));
        if ($app === false || !is_file($app . '/config/database.php')) {
            throw new RuntimeException('Indica la raíz de la instalación mediante --app.');
        }
        require $app . '/config/database.php';
        $config = new config\database();
        if (($opciones['database'] ?? null) !== $config->db_name) {
            throw new RuntimeException('Indica mediante --database la base configurada en esa instalación.');
        }
        $db = new PDO(
            "mysql:host={$config->db_host};dbname={$config->db_name};charset=utf8mb4",
            $config->db_user,
            $config->db_password,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
        );
        $resultado = InstalacionEmisionFacturasApi::ejecutar($db, $config->db_name, isset($opciones['apply']),
            $opciones['diario'] ?? null);
        echo json_encode($resultado, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . PHP_EOL;
    } catch (Throwable $e) {
        fwrite(STDERR, 'Instalación de emisión: ' . ($e instanceof PDOException ? 'error de catálogo o base de datos' : $e->getMessage()) . PHP_EOL);
        exit(1);
    }
}
