<?php
declare(strict_types=1);

require dirname(__DIR__, 2).'/tools/migrations/_aguaban_punto_medicion.php';

const BASE_DE_PRUEBAS = 'aguaban_qa';

function iguales(mixed $esperado, mixed $actual, string $afirmacion): void
{
    if ($esperado !== $actual) {
        throw new RuntimeException($afirmacion.' '.json_encode(['esperado' => $esperado, 'actual' => $actual],
            JSON_THROW_ON_ERROR));
    }
}

function migra(PDO $pdo, bool $aplica = true): array
{
    return AguabanPuntoMedicionMigracion::ejecutar($pdo, BASE_DE_PRUEBAS, $aplica);
}

function existePunto(PDO $pdo): bool
{
    return (bool)$pdo->query(
        "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()
            AND table_name = 'aguaban_punto_medicion'"
    )->fetchColumn();
}

function exigeRechazo(PDO $pdo, string $motivo): void
{
    try {
        migra($pdo);
    } catch (RuntimeException $error) {
        iguales(false, $error instanceof PDOException, 'El conflicto tiene un diagnóstico de migración.');
        iguales(true, stripos($error->getMessage(), $motivo) !== false, 'Motivo del rechazo.');
        return;
    }
    throw new RuntimeException('Se esperaba rechazo por '.$motivo);
}

function planSoloLectura(PDO $pdo): void
{
    iguales('PLAN_SOLO_LECTURA', migra($pdo, false)['estado'], 'El plan declara solo lectura.');
    iguales(false, existePunto($pdo), 'El plan conserva el esquema original.');
}

function medidorCompartido(PDO $pdo): void
{
    $pdo->exec('UPDATE aguaban_toma SET aguaban_medidor_id = 11 WHERE id = 22');
    exigeRechazo($pdo, 'medidor');
    iguales(false, existePunto($pdo), 'Un medidor compartido detiene el DDL.');
    $pdo->exec("UPDATE aguaban_toma SET aguaban_medidor_id = 12, fecha_update = '2026-01-01 00:00:00' WHERE id = 22");
}

function lecturaHuerfana(PDO $pdo): void
{
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    $pdo->exec('UPDATE aguaban_lectura SET aguaban_toma_id = 8000 WHERE id = 33');
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    exigeRechazo($pdo, 'lectura');
    iguales(false, existePunto($pdo), 'Una lectura huérfana detiene el DDL.');
    $pdo->exec("UPDATE aguaban_lectura SET aguaban_toma_id = 23, fecha_update = '2026-01-03 00:00:00' WHERE id = 33");
}

function auditoriaLegadaIncompleta(PDO $pdo): void
{
    $pdo->exec('ALTER TABLE aguaban_toma DROP COLUMN usuario_update_id');
    exigeRechazo($pdo, 'usuario_update_id');
    iguales(false, existePunto($pdo), 'Un campo de auditoría faltante detiene el DDL.');
    $pdo->exec('ALTER TABLE aguaban_toma ADD COLUMN usuario_update_id BIGINT DEFAULT NULL');
}

function lecturaConMedidorHuerfano(PDO $pdo): void
{
    $pdo->exec('ALTER TABLE aguaban_lectura ADD COLUMN aguaban_medidor_id BIGINT DEFAULT NULL');
    $pdo->exec("UPDATE aguaban_lectura SET aguaban_medidor_id = 8000, fecha_update = '2026-01-03 00:00:00' WHERE id = 33");
    exigeRechazo($pdo, 'medidor');
    iguales(false, existePunto($pdo), 'Un medidor huérfano en lectura detiene el DDL.');
    $pdo->exec('ALTER TABLE aguaban_lectura DROP COLUMN aguaban_medidor_id');
}

function evidenciaConUuidDiscordante(PDO $pdo): void
{
    $pdo->exec("UPDATE aguaban_lectura_evidencia
        SET aguaban_lectura_uuid = '10000000-0000-4000-8000-000000000032' WHERE id = 41");
    exigeRechazo($pdo, 'evidencia');
    iguales(false, existePunto($pdo), 'Un UUID de evidencia discordante detiene el DDL.');
    $pdo->exec("UPDATE aguaban_lectura_evidencia
        SET aguaban_lectura_uuid = '10000000-0000-4000-8000-000000000031' WHERE id = 41");
}

function incorporaPuntos(PDO $pdo): void
{
    iguales('MIGRACION_APLICADA', migra($pdo)['estado'], 'Migración aplicada.');
    $resultado = $pdo->query('SELECT aguaban_toma_origen_id, codigo, tipo_punto, com_cliente_id,
            aguaban_ruta_id, latitud, longitud, status, status_servicio, fecha_update
        FROM aguaban_punto_medicion ORDER BY aguaban_toma_origen_id')->fetchAll(PDO::FETCH_NUM);
    iguales([
        [21, 'T-021', 'toma', 1, 1, '25.00200000', '-103.00100000', 'activo', 'activo', '2026-01-01 00:00:00'],
        [22, 'T-022', 'cisterna', 1, 1, null, null, 'inactivo', 'suspendido', '2026-01-01 00:00:00'],
        [23, 'T-023', 'pozo', 1, 1, null, null, 'inactivo', 'activo', '2026-01-01 00:00:00'],
    ], $resultado, 'Se conservan las tomas, sus datos y la ausencia de coordenadas.');
    $claves = $pdo->query("SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE
        WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_SCHEMA = DATABASE()
        AND ((TABLE_NAME = 'aguaban_punto_medicion' AND REFERENCED_TABLE_NAME IN
              ('aguaban_toma', 'com_cliente', 'aguaban_ruta'))
            OR (TABLE_NAME = 'aguaban_medidor' AND REFERENCED_TABLE_NAME = 'aguaban_punto_medicion')
            OR (TABLE_NAME = 'aguaban_lectura' AND REFERENCED_TABLE_NAME IN
              ('aguaban_punto_medicion', 'aguaban_medidor')))")->fetchColumn();
    iguales(6, (int)$claves, 'Existen las seis claves foráneas nuevas.');
    $tomas = $pdo->query('SELECT id, codigo_toma FROM aguaban_toma ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
    iguales([21 => 'T-021', 22 => 'T-022', 23 => 'T-023'], $tomas, 'El padrón legado se conserva.');
}

function asignaMedidores(PDO $pdo): void
{
    $resultado = $pdo->query('SELECT m.id, p.aguaban_toma_origen_id, m.propietario, m.fecha_update
        FROM aguaban_medidor m LEFT JOIN aguaban_punto_medicion p ON p.id = m.aguaban_punto_medicion_id
        ORDER BY m.id')->fetchAll(PDO::FETCH_NUM);
    iguales([[11, 21, null, '2026-01-02 00:00:00'], [12, 22, null, '2026-01-02 00:00:00'],
        [19, null, null, '2026-01-02 00:00:00']], $resultado,
        'Vincula medidores instalados y conserva el stock y propietario sin atribuir.');
}

function conservaLecturasYEvidencias(PDO $pdo): void
{
    $lecturas = $pdo->query('SELECT l.id, l.uuid, p.aguaban_toma_origen_id, l.aguaban_toma_id,
            l.aguaban_medidor_id, l.lectura_anterior, l.lectura_actual, l.consumo_calculado_m3, l.fecha_update
        FROM aguaban_lectura l JOIN aguaban_punto_medicion p ON p.id = l.aguaban_punto_medicion_id
        ORDER BY l.id')->fetchAll(PDO::FETCH_NUM);
    iguales([
        [31, '10000000-0000-4000-8000-000000000031', 21, 21, null, '100.000', '120.000', '20.00', '2026-01-03 00:00:00'],
        [32, '10000000-0000-4000-8000-000000000032', 22, 22, null, '19.000', null, null, '2026-01-03 00:00:00'],
        [33, '10000000-0000-4000-8000-000000000033', 23, 23, null, '0.000', '5.000', '5.00', '2026-01-03 00:00:00'],
    ], $lecturas, 'Se preserva el historial sin atribuir el medidor actual a capturas previas.');
    $evidencias = $pdo->query('SELECT id, aguaban_lectura_id, aguaban_lectura_uuid, sha256_hash,
            ruta_almacenamiento, tamano_bytes FROM aguaban_lectura_evidencia')->fetchAll(PDO::FETCH_NUM);
    iguales([[41, 31, '10000000-0000-4000-8000-000000000031', str_repeat('a', 64),
        'prueba/fixture.jpg', 20]], $evidencias, 'La evidencia sigue asociada a la misma lectura.');
}

function insertaPuntoModerno(PDO $pdo): int
{
    $pdo->exec("INSERT INTO aguaban_punto_medicion (codigo, descripcion, tipo_punto, com_cliente_id,
        aguaban_ruta_id, latitud, longitud) VALUES ('P-110', 'Punto nuevo', 'pozo', 1, 1, 25.003, -103.002)");
    return (int)$pdo->lastInsertId();
}

function insertaCapturasModernas(PDO $pdo): void
{
    $punto = insertaPuntoModerno($pdo);
    $medidor = $pdo->prepare('INSERT INTO aguaban_medidor (id, numero_serie, marca,
        aguaban_punto_medicion_id) VALUES (?, ?, ?, ?)');
    $medidor->execute([111, 'M-0111', 'Pruebas', $punto]);
    $medidor->execute([112, 'M-0112', 'Pruebas', $punto]);

    $captura = $pdo->prepare("INSERT INTO aguaban_lectura (uuid, aguaban_punto_medicion_id,
        aguaban_medidor_id, adm_usuario_id, aguaban_cat_anomalia_id, periodo_anio, periodo_mes, turno,
        lectura_anterior, lectura_actual, fecha_programada, fecha_lectura_campo,
        fecha_sincronizacion, status_sync, status_proceso)
        VALUES (?, ?, ?, 1, ?, 2026, 12, 'matutino', NULL, ?, '2026-12-21', ?, NOW(),
            'sincronizado', 'observada')");
    $captura->execute(['10000000-0000-4000-8000-000000000111', $punto, 111, null, '14.000', '2026-12-21 08:00:00']);
    $captura->execute(['10000000-0000-4000-8000-000000000112', $punto, 112, null, '16.000', '2026-12-21 08:05:00']);
    $captura->execute(['10000000-0000-4000-8000-000000000113', $punto, null, 1, null, null]);

    $resultado = $pdo->query("SELECT aguaban_toma_id, aguaban_medidor_id, lectura_anterior,
            turno, fecha_programada FROM aguaban_lectura WHERE aguaban_punto_medicion_id = $punto
        ORDER BY uuid")->fetchAll(PDO::FETCH_NUM);
    iguales([
        [null, 111, null, 'matutino', '2026-12-21'],
        [null, 112, null, 'matutino', '2026-12-21'],
        [null, null, null, 'matutino', '2026-12-21'],
    ], $resultado, 'Dos medidores en un punto y una anomalía sin lectura son compatibles con main.');
}

function reejecutaSinDuplicar(PDO $pdo): void
{
    migra($pdo);
    iguales(4, (int)$pdo->query('SELECT COUNT(*) FROM aguaban_punto_medicion')->fetchColumn(),
        'La reejecución conserva los tres puntos migrados y el moderno.');
    iguales(6, (int)$pdo->query('SELECT COUNT(*) FROM aguaban_lectura')->fetchColumn(),
        'La reejecución conserva las lecturas históricas y modernas.');
    $captura = $pdo->query("SELECT l.aguaban_toma_id, l.aguaban_medidor_id, p.aguaban_toma_origen_id
        FROM aguaban_lectura l JOIN aguaban_punto_medicion p ON p.id = l.aguaban_punto_medicion_id
        WHERE l.uuid = '10000000-0000-4000-8000-000000000112'")->fetch(PDO::FETCH_NUM);
    iguales([null, 112, null], $captura, 'La reejecución conserva el medidor de una captura moderna.');
    $vinculos = $pdo->query('SELECT m.id, p.aguaban_toma_origen_id
        FROM aguaban_medidor m JOIN aguaban_punto_medicion p ON p.id = m.aguaban_punto_medicion_id
        WHERE m.id IN (11, 12) ORDER BY m.id')->fetchAll(PDO::FETCH_KEY_PAIR);
    iguales([11 => 21, 12 => 22], $vinculos, 'La asignación histórica permanece.');
}

function conflictoCodigo(PDO $pdo): void
{
    $pdo->exec("INSERT INTO aguaban_toma (id, codigo_toma, com_cliente_id, cliente_nombre,
        aguaban_ruta_id, direccion_servicio) VALUES (90, 'P-110', 1, 'Ficticio', 1, 'Origen ficticio')");
    exigeRechazo($pdo, 'código');
    iguales(0, (int)$pdo->query('SELECT COUNT(*) FROM aguaban_punto_medicion
        WHERE aguaban_toma_origen_id = 90')->fetchColumn(), 'No adopta un punto moderno por código.');
    $pdo->exec('DELETE FROM aguaban_toma WHERE id = 90');
}

function conflictoAsignacion(PDO $pdo): void
{
    $pdo->exec('UPDATE aguaban_medidor m JOIN aguaban_punto_medicion p ON p.aguaban_toma_origen_id = 22
        SET m.aguaban_punto_medicion_id = p.id WHERE m.id = 11');
    exigeRechazo($pdo, 'medidor');
    $origen = $pdo->query('SELECT p.aguaban_toma_origen_id FROM aguaban_medidor m
        JOIN aguaban_punto_medicion p ON p.id = m.aguaban_punto_medicion_id WHERE m.id = 11')->fetchColumn();
    iguales(22, $origen, 'No sobrescribe una asignación preexistente discrepante.');
}

$pdo = new PDO('mysql:unix_socket='.$argv[1].';dbname='.BASE_DE_PRUEBAS.';charset=utf8mb4', 'root', '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]);
$casos = ['planSoloLectura', 'medidorCompartido', 'lecturaHuerfana', 'auditoriaLegadaIncompleta',
    'lecturaConMedidorHuerfano', 'evidenciaConUuidDiscordante', 'incorporaPuntos', 'asignaMedidores',
    'conservaLecturasYEvidencias', 'insertaCapturasModernas', 'reejecutaSinDuplicar', 'conflictoCodigo',
    'conflictoAsignacion'];
foreach ($casos as $caso) {
    $caso($pdo);
}
echo json_encode($casos, JSON_THROW_ON_ERROR), PHP_EOL;
