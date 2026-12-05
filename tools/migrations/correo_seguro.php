<?php

declare (strict_types=1);
// Migración aditiva explícita. No cambia permisos ni registros fiscales existentes.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/_esquema_correo_seguro.php';
try {
    $opciones = getopt('', ['database:', 'apply']);
    require dirname(__DIR__, 2) . '/config/database.php';
    $config = new \config\database();
    if (!isset($opciones['database']) || $opciones['database'] !== $config->db_name) {
        throw new RuntimeException('Indica --database con la base exacta de esta instalación.');
    }
    $sql = file_get_contents(__DIR__ . '/sql/fc_correo_seguro.sql');
    $manifest = json_decode(file_get_contents(__DIR__ . '/manifest.json'), true, 32, JSON_THROW_ON_ERROR);
    $registradas = array_values(array_filter($manifest['migrations'], static fn(array $m): bool => $m['id'] === 'fc_correo_seguro'));
    if (!is_string($sql) || count($registradas) !== 1 || !hash_equals($registradas[0]['sha256'], hash('sha256', $sql))) {
        throw new RuntimeException('La migración no coincide con el manifiesto.');
    }
    $pdo = new PDO('mysql:host=' . $config->db_host . ';dbname=' . $config->db_name . ';charset=utf8mb4', $config->db_user, $config->db_password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $lock = 'fc_correo_setup_' . substr(hash('sha256', $config->db_name), 0, 40);
    $q = $pdo->prepare('SELECT GET_LOCK(?,0)');
    $q->execute([$lock]);
    if ((int) $q->fetchColumn() !== 1) {
        throw new RuntimeException('Otra migración está preparando el correo seguro.');
    }
    try {
        $q = $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('fc_correo_intento','fc_correo_evento')");
        $cantidad = (int) $q->fetchColumn();
        if ($cantidad === 1) {
            throw new RuntimeException('Esquema parcial; requiere revisión explícita.');
        }
        $existe = $cantidad === 2;
        if ($existe) {
            EsquemaCorreoSeguro::validar($pdo);
        }
        $aplicar = isset($opciones['apply']);
        if ($aplicar && !$existe) {
            $pdo->exec($sql);
            EsquemaCorreoSeguro::validar($pdo);
        }
        echo json_encode(['estado' => $aplicar ? 'PASS_CORREO_SEGURO' : 'PLAN_SOLO_LECTURA', 'crear_tablas' => !$existe, 'cambios_fiscales' => false, 'cambios_permisos' => false, 'sql_sha256' => hash('sha256', $sql)], JSON_THROW_ON_ERROR), PHP_EOL;
    } finally {
        $q = $pdo->prepare('SELECT RELEASE_LOCK(?)');
        $q->execute([$lock]);
        if ((int) $q->fetchColumn() !== 1) {
            throw new RuntimeException('Verifica el cierre de la migración.');
        }
    }
} catch (Throwable) {
    fwrite(STDERR, "Migración detenida. Revisa el destino, conexión, manifiesto y esquema; no se modificaron comprobantes ni permisos.\n");
    exit(1);
}
