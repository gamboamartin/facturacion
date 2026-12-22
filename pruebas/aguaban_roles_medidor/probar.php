<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/tools/migrations/_aguaban_punto_medicion.php';
require dirname(__DIR__, 2) . '/tools/migrations/_aguaban_medidor_roles.php';

const BASE_QA = 'aguaban_qa';

function conectar(string $socket): PDO
{
    return new PDO("mysql:unix_socket=$socket;dbname=" . BASE_QA . ';charset=utf8mb4', 'root', '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}

function verifica(mixed $esperado, mixed $actual, string $afirmacion): void
{
    if ($esperado !== $actual) {
        throw new RuntimeException($afirmacion . ' ' . json_encode(
            ['esperado' => $esperado, 'actual' => $actual], JSON_THROW_ON_ERROR
        ));
    }
}

function migraRoles(PDO $pdo, string $modo = 'plan'): array
{
    return AguabanMedidorRolesMigracion::ejecutar($pdo, BASE_QA, $modo);
}

function rechazoSql(PDO $pdo, string $sql, int $codigo = 1062): void
{
    try {
        $pdo->exec($sql);
    } catch (PDOException $error) {
        verifica($codigo, (int)$error->errorInfo[1], 'Código MySQL esperado.');
        if ($codigo === 1062) {
            verifica(true, str_contains($error->getMessage(), 'uq_aguaban_medidor_punto_propietario_activo'),
                'Rechazo debido al índice de roles, no a otra restricción.');
        }
        return;
    }
    throw new RuntimeException('Se esperaba que MySQL rechazara la operación.');
}

function rechazoMigracion(PDO $pdo, string $modo, string $causa): void
{
    try {
        migraRoles($pdo, $modo);
    } catch (RuntimeException $error) {
        verifica(false, $error instanceof PDOException, 'La migración controla el rechazo.');
        verifica(true, str_contains($error->getMessage(), $causa), 'Diagnóstico de migración esperado.');
        return;
    }
    throw new RuntimeException('Se esperaba que la migración rechazara el esquema o los datos.');
}

function insertaMedidor(PDO $pdo, int $id, ?int $punto, ?string $propietario, string $status = 'activo'): void
{
    $consulta = $pdo->prepare("INSERT INTO aguaban_medidor
        (id, numero_serie, marca, aguaban_punto_medicion_id, propietario, status) VALUES (?, ?, 'Pruebas', ?, ?, ?)");
    $consulta->execute([$id, 'ROL-' . $id, $punto, $propietario, $status]);
}

function punto(PDO $pdo, int $toma): int
{
    $consulta = $pdo->prepare('SELECT id FROM aguaban_punto_medicion WHERE aguaban_toma_origen_id = ?');
    $consulta->execute([$toma]);
    return (int)$consulta->fetchColumn();
}

function lecturas(PDO $pdo): array
{
    return $pdo->query('SELECT * FROM aguaban_lectura ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
}

function evidencias(PDO $pdo): array
{
    return $pdo->query('SELECT * FROM aguaban_lectura_evidencia ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
}

function esquema(PDO $pdo): string
{
    return $pdo->query('SHOW CREATE TABLE aguaban_medidor')->fetch(PDO::FETCH_NUM)[1];
}

function esquemaNormalizado(PDO $pdo): string
{
    return preg_replace('/ AUTO_INCREMENT=\d+/', '', esquema($pdo));
}

function unaPareja(PDO $pdo, int $punto): void
{
    $consulta = $pdo->prepare("SELECT propietario, id FROM aguaban_medidor
        WHERE aguaban_punto_medicion_id = ? AND status = 'activo' AND propietario IN ('aguaban', 'cliente')
        ORDER BY propietario");
    $consulta->execute([$punto]);
    verifica(['aguaban' => 101, 'cliente' => 102], $consulta->fetchAll(PDO::FETCH_KEY_PAIR),
        'El punto conserva los dos medidores con propietarios diferenciados.');
}

function captura(PDO $pdo, int $punto, int $medidor, string $uuid, string $lectura): void
{
    $consulta = $pdo->prepare("INSERT INTO aguaban_lectura (uuid, aguaban_punto_medicion_id, aguaban_medidor_id,
        adm_usuario_id, periodo_anio, periodo_mes, turno, lectura_actual, fecha_programada, fecha_lectura_campo,
        fecha_sincronizacion, status_sync, status_proceso) VALUES (?, ?, ?, 1, 2026, 12, 'matutino',
        ?, '2026-12-21', '2026-12-21 08:00:00', NOW(), 'sincronizado', 'valida')");
    $consulta->execute([$uuid, $punto, $medidor, $lectura]);
}

function compruebaConcurrencia(PDO $pdo, PDO $otra, int $punto): void
{
    $otra->exec('SET SESSION innodb_lock_wait_timeout = 1');
    $pdo->beginTransaction();
    try {
        insertaMedidor($pdo, 120, $punto, 'aguaban');
        rechazoSql($otra, "UPDATE aguaban_medidor SET aguaban_punto_medicion_id = $punto WHERE id = 109", 1205);
        $pdo->commit();
    } finally {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }
    rechazoSql($otra, "UPDATE aguaban_medidor SET aguaban_punto_medicion_id = $punto WHERE id = 109");
}

$pdo = conectar($argv[1]);
$casos = [];
rechazoMigracion($pdo, 'plan', 'Aplica primero');
$casos[] = 'requiere_esquema_de_puntos';

AguabanPuntoMedicionMigracion::ejecutar($pdo, BASE_QA, true);
$anteriorEsquema = esquemaNormalizado($pdo);
$anteriorLecturas = lecturas($pdo);
$anterioresEvidencias = evidencias($pdo);
$punto = punto($pdo, 21);
$otro = punto($pdo, 22);
$vacio = punto($pdo, 23);

verifica(['indice_pendiente'], migraRoles($pdo)['cambios'], 'El plan reporta índice pendiente.');
verifica($anteriorEsquema, esquemaNormalizado($pdo), 'El plan no cambia el esquema.');
$casos[] = 'plan_no_muta';

insertaMedidor($pdo, 101, $punto, 'aguaban');
insertaMedidor($pdo, 112, $punto, ' AGUABAN ');
rechazoMigracion($pdo, 'plan', "El punto $punto tiene 2 medidores activos");
rechazoMigracion($pdo, 'apply', "El punto $punto tiene 2 medidores activos");
verifica($anteriorEsquema, esquemaNormalizado($pdo), 'El rechazo por datos evita el DDL.');
$pdo->exec("UPDATE aguaban_medidor SET status = 'inactivo' WHERE id = 112");
$casos[] = 'duplicados_preexistentes_diagnostico_sin_ddl';

$pdo->exec('CREATE INDEX uq_aguaban_medidor_punto_propietario_activo ON aguaban_medidor (status)');
rechazoMigracion($pdo, 'apply', 'índice incompatible');
rechazoMigracion($pdo, 'revert', 'índice incompatible');
$pdo->exec('DROP INDEX uq_aguaban_medidor_punto_propietario_activo ON aguaban_medidor');
$casos[] = 'rechaza_indice_homonimo_incompatible';

verifica(['indice_creado'], migraRoles($pdo, 'apply')['cambios'], 'La aplicación crea el índice.');
verifica(true, migraRoles($pdo, 'apply')['instalado'], 'El índice queda activo.');
verifica([], migraRoles($pdo, 'apply')['cambios'], 'La segunda aplicación es idempotente.');
$casos[] = 'aplica_y_reintenta';

verifica($anteriorLecturas, lecturas($pdo), 'La migración conserva todas las lecturas históricas.');
verifica($anterioresEvidencias, evidencias($pdo), 'La migración conserva las evidencias históricas.');
verifica([11 => null, 12 => null, 19 => null], $pdo->query('SELECT id, propietario
    FROM aguaban_medidor WHERE id IN (11, 12, 19) ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR),
    'Los medidores previos sin propietario permanecen sin atribuir.');
$casos[] = 'preserva_historial_sin_atribuir';

insertaMedidor($pdo, 102, $punto, 'cliente');
unaPareja($pdo, $punto);
insertaMedidor($pdo, 103, $otro, 'aguaban');
verifica(0, (int)$pdo->query("SELECT COUNT(*) FROM aguaban_medidor WHERE aguaban_punto_medicion_id = $vacio")
    ->fetchColumn(), 'Un punto puede existir antes de instalar sus medidores.');
$casos[] = 'admite_control_opcional_contraste_y_punto_sin_medidores';

rechazoSql($pdo, "INSERT INTO aguaban_medidor (numero_serie, marca, aguaban_punto_medicion_id, propietario)
    VALUES ('ROL-104', 'Pruebas', $punto, ' AGUABAN ')");
rechazoSql($pdo, "INSERT INTO aguaban_medidor (numero_serie, marca, aguaban_punto_medicion_id, propietario)
    VALUES ('ROL-105', 'Pruebas', $punto, 'cliente')");
$casos[] = 'segundo_control_y_segundo_contraste_se_rechazan';

insertaMedidor($pdo, 106, $punto, 'aguaban', 'inactivo');
insertaMedidor($pdo, 107, $punto, 'cliente', 'inactivo');
insertaMedidor($pdo, 108, null, 'aguaban');
insertaMedidor($pdo, 109, null, 'aguaban');
insertaMedidor($pdo, 110, $punto, null);
insertaMedidor($pdo, 111, $punto, null);
rechazoSql($pdo, "UPDATE aguaban_medidor SET aguaban_punto_medicion_id = $punto WHERE id = 108");
rechazoSql($pdo, "UPDATE aguaban_medidor SET status = 'activo' WHERE id = 106");
rechazoSql($pdo, "UPDATE aguaban_medidor SET propietario = 'cliente' WHERE id = 101");
rechazoSql($pdo, "UPDATE aguaban_medidor SET aguaban_punto_medicion_id = $otro WHERE id = 101");
unaPareja($pdo, $punto);
$casos[] = 'stock_neutros_inactivos_y_reasignacion_segura';

captura($pdo, $punto, 101, '00000000-0000-4000-8000-000000000101', '120.000');
captura($pdo, $punto, 102, '00000000-0000-4000-8000-000000000102', '122.000');
$mediciones = $pdo->query("SELECT aguaban_medidor_id, lectura_actual FROM aguaban_lectura
    WHERE aguaban_medidor_id IN (101, 102) ORDER BY aguaban_medidor_id")->fetchAll(PDO::FETCH_KEY_PAIR);
verifica([101 => '120.000', 102 => '122.000'], $mediciones, 'Las dos capturas se guardan separadas.');
$casos[] = 'guarda_lecturas_independientes_por_medidor';

compruebaConcurrencia($pdo, conectar($argv[1]), $vacio);
$casos[] = 'escrituras_concurrentes_no_generan_dos_controles';

verifica(['indice_eliminado'], migraRoles($pdo, 'revert')['cambios'], 'La reversión elimina solo el índice.');
verifica([], migraRoles($pdo, 'revert')['cambios'], 'La reversión se puede repetir.');
verifica($anteriorEsquema, esquemaNormalizado($pdo), 'DDL original exacto al revertir, sin considerar secuencia.');
verifica($mediciones, $pdo->query("SELECT aguaban_medidor_id, lectura_actual FROM aguaban_lectura
    WHERE aguaban_medidor_id IN (101, 102) ORDER BY aguaban_medidor_id")->fetchAll(PDO::FETCH_KEY_PAIR),
    'Revertir no elimina ni modifica lecturas.');
verifica(['indice_creado'], migraRoles($pdo, 'apply')['cambios'], 'Permite reinstalación después de revertir.');
$casos[] = 'reversion_focal_reinstalable_sin_perdida';

echo json_encode($casos, JSON_THROW_ON_ERROR), PHP_EOL;
