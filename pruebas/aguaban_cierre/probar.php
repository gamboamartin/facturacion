<?php
declare(strict_types=1);

use gamboamartin\facturacion\models\_aguaban_cierre;
use gamboamartin\facturacion\models\_aguaban_reporte;

$raiz = dirname(__DIR__, 2);
foreach (['tools/migrations/_aguaban_punto_medicion.php',
    'orm/_aguaban_medicion_acceso.php', 'orm/_aguaban_consumo.php', 'orm/_aguaban_cierre.php',
    'orm/_aguaban_captura.php', 'orm/_aguaban_reporte.php'] as $ruta) {
    require $raiz . '/' . $ruta;
}

function conectar(string $socket): PDO
{
    return new PDO('mysql:unix_socket=' . $socket . ';dbname=aguaban_qa;charset=utf8mb4', 'root', '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}

function igual(mixed $esperado, mixed $actual, string $mensaje): void
{
    if ($esperado !== $actual) {
        throw new RuntimeException($mensaje . ' ' . json_encode(compact('esperado', 'actual'), JSON_THROW_ON_ERROR));
    }
}

function rechaza(int $codigo, callable $accion): void
{
    try {
        $accion();
    } catch (RuntimeException $e) {
        igual($codigo, $e->getCode(), 'Código HTTP esperado: ' . $e->getMessage());
        return;
    }
    throw new RuntimeException('La operación debió ser rechazada.');
}

function permisos(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE adm_grupo(id BIGINT PRIMARY KEY,status VARCHAR(20));
        CREATE TABLE adm_seccion(id BIGINT PRIMARY KEY,descripcion VARCHAR(50),status VARCHAR(20));
        CREATE TABLE adm_accion(id BIGINT PRIMARY KEY,adm_seccion_id BIGINT,descripcion VARCHAR(50),status VARCHAR(20),seguridad VARCHAR(20));
        CREATE TABLE adm_accion_grupo(adm_grupo_id BIGINT,adm_accion_id BIGINT,status VARCHAR(20),PRIMARY KEY(adm_grupo_id,adm_accion_id));
        ALTER TABLE adm_usuario ADD COLUMN adm_grupo_id BIGINT NOT NULL DEFAULT 1, ADD COLUMN status VARCHAR(20) NOT NULL DEFAULT 'activo';
        INSERT INTO adm_grupo VALUES (1,'activo'),(2,'activo'); INSERT INTO adm_seccion VALUES (1,'aguaban_medicion','activo');
        INSERT INTO adm_usuario(id,adm_grupo_id) VALUES(2,2);
        INSERT INTO adm_accion VALUES (1,1,'lista','activo','activo'),(2,1,'revisar_lectura','activo','activo'),
            (3,1,'configurar_medicion','activo','activo'),(4,1,'cerrar_periodo','activo','activo'),
            (5,1,'todas_rutas','activo','activo'),(6,1,'resolver_intervalo','activo','activo'),
            (7,1,'registrar_sustitucion','activo','activo');
        INSERT INTO adm_accion_grupo SELECT 1,id,'activo' FROM adm_accion;
        INSERT INTO adm_accion_grupo VALUES (2,1,'activo')");
}

function punto(PDO $pdo, int $id, string $tipo = 'toma'): void
{
    $q = $pdo->prepare("INSERT INTO aguaban_punto_medicion(id,codigo,descripcion,tipo_punto,aguaban_ruta_id)
        VALUES(?,?,?, ?,1)");
    $q->execute([$id, 'P-QA-'.$id, 'Punto ficticio', $tipo]);
}

function medidor(PDO $pdo, int $id, int $punto, string $rol): void
{
    $q = $pdo->prepare("INSERT INTO aguaban_medidor(id,numero_serie,marca,propietario,aguaban_punto_medicion_id)
        VALUES(?,?,'QA',?,?)");
    $q->execute([$id, 'SERIE-'.$id, $rol, $punto]);
}

function captura(PDO $pdo, int $id, int $punto, ?int $medidor, string $fecha, string $turno, string $valor, ?string $hora = null): void
{
    $marca = $fecha . ' ' . ($hora ?? ($turno === 'manana' ? '08:00:00' : '16:00:00'));
    $q = $pdo->prepare("INSERT INTO aguaban_lectura(id,uuid,aguaban_punto_medicion_id,aguaban_medidor_id,
        adm_usuario_id,periodo_anio,periodo_mes,turno,lectura_actual,fecha_programada,fecha_lectura_campo)
        VALUES(?,?,?,?,1,2026,12,?,?,?,?)");
    $q->execute([$id, sprintf('10000000-0000-4000-8000-%012d', $id), $punto, $medidor, $turno, $valor, $fecha, $marca]);
}

function soportes(PDO $pdo, int $lectura): void
{
    $q = $pdo->prepare("INSERT INTO aguaban_lectura_evidencia (id,uuid,aguaban_lectura_id,aguaban_lectura_uuid,
        sha256_hash,ruta_almacenamiento,tamano_bytes) SELECT 81,'10000000-0000-4000-9000-000000000081',id,uuid,
        REPEAT('f',64),'ficticia',12 FROM aguaban_lectura WHERE id=?");
    $q->execute([$lectura]);
}

function siembra(PDO $pdo): void
{
    foreach ([101, 102] as $id) {
        punto($pdo, $id);
        medidor($pdo, $id, $id, 'aguaban');
    }
    punto($pdo, 103, 'cisterna');
    medidor($pdo, 201, 101, 'cliente');
    medidor($pdo, 202, 102, 'aguaban');
    captura($pdo, 1011, 101, 101, '2026-12-04', 'tarde', '100.001');
    captura($pdo, 1012, 101, 101, '2026-12-05', 'manana', '103.500');
    captura($pdo, 1013, 101, 101, '2026-12-05', 'tarde', '105.001');
    captura($pdo, 1014, 101, 101, '2026-12-06', 'tarde', '105.001');
    captura($pdo, 1015, 101, 201, '2026-12-04', 'tarde', '90.001');
    captura($pdo, 1016, 101, 201, '2026-12-05', 'manana', '93.700');
    captura($pdo, 1017, 101, 201, '2026-12-05', 'tarde', '95.101');
    captura($pdo, 1018, 101, 201, '2026-12-06', 'tarde', '95.101');
    soportes($pdo, 1013);
}

function verifica_sustitucion(PDO $pdo, _aguaban_cierre $servicio): void
{
    captura($pdo, 1021, 102, 102, '2026-12-04', 'tarde', '500.000');
    captura($pdo, 1022, 102, 102, '2026-12-05', 'manana', '505.000');
    captura($pdo, 1023, 102, 102, '2026-12-05', 'tarde', '508.000', '12:00:00');
    captura($pdo, 1024, 102, 202, '2026-12-05', 'tarde', '10.000', '12:15:00');
    captura($pdo, 1025, 102, 202, '2026-12-05', 'tarde', '14.000');
    captura($pdo, 1026, 102, 202, '2026-12-06', 'tarde', '16.000');
    $sustitucion = ['lectura_retiro_id' => 1023, 'lectura_instalacion_id' => 1024, 'motivo' => 'Equipo sustituido en pruebas.'];
    igual('pendiente', $servicio->concentrado(102, '2026-12-05', '2026-12-05', 'diario')['registros'][0]['estado'],
        'El salto de serie requiere sus cortes.');
    $servicio->registrar_sustitucion(102, $sustitucion);
    $reporte = $servicio->concentrado(102, '2026-12-05', '2026-12-06', 'diario');
    igual('14.000', $reporte['total_m3'], 'Los tramos válidos del ejemplo suman 8 + 4 + 2.');
    igual(['12.000', '2.000'], array_column($reporte['registros'], 'control_m3'), 'El segundo día inicia con la serie nueva.');
    igual(0, $reporte['pendientes'], 'El corte confirmado resuelve la sustitución.');
}

function verifica_transversal(PDO $pdo): void
{
    $servicio = new _aguaban_reporte($pdo, 1);
    $filtros = ['desde' => '2026-12-05', 'hasta' => '2026-12-06', 'modo' => 'mensual', 'q' => 'P-QA', 'limite' => 2];
    $pagina = $servicio->listar($filtros);
    igual('19.000', $pagina['total_pagina_m3'], 'El total suma el cierre y el punto conciliado.');
    igual([101, 102], array_column($pagina['registros'], 'punto_id'), 'El reporte conserva el orden de los puntos.');
    igual(2, $pagina['siguiente'], 'El siguiente desplazamiento pertenece a la misma búsqueda.');
    $resto = $servicio->listar($filtros + ['offset' => 2]);
    igual('no_aplica', $resto['registros'][0]['estado'], 'La altura de cisterna no se suma al volumen.');
    igual(null, $resto['registros'][0]['total_m3'], 'El volumen de cisterna está sin determinar.');
    igual(0, $resto['pendientes_pagina'], 'La falta de calibración de cisterna no invalida otros puntos.');
    igual([], (new _aguaban_reporte($pdo, 2))->listar($filtros)['registros'], 'Se respeta el alcance de rutas.');
}

function mide_pagina(PDO $pdo): void
{
    for ($id = 110; $id < 135; $id++) {
        punto($pdo, $id);
    }
    $consultasPrevias = (int)$pdo->query("SHOW SESSION STATUS LIKE 'Questions'")->fetchColumn(1);
    $inicio = hrtime(true);
    $pagina = (new _aguaban_reporte($pdo, 1))->listar([
        'desde' => '2026-12-05', 'hasta' => '2026-12-06', 'modo' => 'diario', 'q' => 'P-QA', 'offset' => 2,
    ]);
    $milisegundos = (hrtime(true) - $inicio) / 1000000;
    $consultas = (int)$pdo->query("SHOW SESSION STATUS LIKE 'Questions'")->fetchColumn(1) - $consultasPrevias - 1;
    igual(25, count($pagina['registros']), 'El reporte acota el trabajo a la página solicitada.');
    igual(true, $pagina['total_parcial'], 'El total indica la presencia de puntos pendientes.');
    if (in_array('--medir', $_SERVER['argv'] ?? [], true)) {
        fwrite(STDERR, sprintf("25 puntos: %.1f ms, %d consultas MySQL\n", $milisegundos, $consultas));
    }
}

$pdo = conectar($argv[1]);
permisos($pdo);
AguabanPuntoMedicionMigracion::ejecutar($pdo, 'aguaban_qa', true);
$pdo->exec(file_get_contents($raiz . '/tools/migrations/sql/aguaban_operacion_medicion.sql'));
siembra($pdo);
$servicio = new _aguaban_cierre($pdo, 1);
$casos = [];

$diurno = $servicio->concentrado(101, '2026-12-05', '2026-12-05', 'diurno')['registros'][0];
$diario = $servicio->concentrado(101, '2026-12-05', '2026-12-05', 'diario')['registros'][0];
igual('1.501', $diurno['control_m3'], 'El diurno compara mañana y tarde.');
igual('5.000', $diario['control_m3'], 'El diario compara el cierre previo.');
igual(86400, $diario['segundos'], 'La duración usa la hora efectiva.');
igual('0.057', $diario['caudal_lps'], 'Caudal de ejemplo con precisión de tres decimales.');
$casos[] = 'cortes_diurnos_y_diarios_precision';

igual('0.100', $diario['diferencia_m3'], 'La diferencia usa consumos, no los acumulados.');
igual('contraste_pendiente', $diario['estado'], 'La diferencia se aclara antes de cerrar.');
$servicio->configurar_tolerancia(101, ['tolerancia_m3' => '0,040']);
$hueco = ['fecha' => '2026-12-05', 'huella' => $diario['huella'], 'motivo' => 'Aclaración con registro de campo.'];
rechaza(409, fn() => $servicio->resolver_intervalo(101, $hueco));
$actual = $servicio->concentrado(101, '2026-12-05', '2026-12-05', 'diario')['registros'][0];
$hueco['huella'] = $actual['huella'];
igual('aclarado', $servicio->resolver_intervalo(101, $hueco)['estado'], 'Aclaración válida con huella actual.');
igual('aclarado', $servicio->resolver_intervalo(101, $hueco)['estado'], 'Reintento idempotente.');
$casos[] = 'contraste_tolerancia_y_huella';

$reporte = $servicio->concentrado(101, '2026-12-06', '2026-12-07', 'diario');
igual(['0.000', null], array_column($reporte['registros'], 'control_m3'), 'Cero observado y dato faltante difieren.');
rechaza(409, fn() => $servicio->cerrar(101, ['desde' => '2026-12-05', 'hasta' => '2026-12-07']));
$casos[] = 'faltante_no_es_cero';

captura($pdo, 1019, 101, 101, '2026-12-06', 'tarde', '30.000');
igual('pendiente', $servicio->concentrado(101, '2026-12-06', '2026-12-06', 'diario')['registros'][0]['estado'],
    'Una captura adicional debe aclararse.');
$servicio->resolver_lectura(1019, ['accion' => 'corregir', 'lectura_actual' => '32.100', 'motivo' => 'Prueba de corrección.']);
$servicio->resolver_lectura(1019, ['accion' => 'rechazar', 'motivo' => 'Registro de prueba duplicado.']);
igual('30.000', $pdo->query("SELECT valor_anterior FROM aguaban_medicion_lectura_revision
    WHERE lectura_id=1019 AND accion='corregir'")->fetchColumn(), 'El acumulado original queda auditado.');
igual('completo', $servicio->concentrado(101, '2026-12-06', '2026-12-06', 'diario')['registros'][0]['estado'],
    'La lectura rechazada no entra en el intervalo.');
$casos[] = 'correccion_y_rechazo_con_auditoria';

verifica_sustitucion($pdo, $servicio);
$casos[] = 'sustitucion_por_series_y_cortes';

$rango = ['desde' => '2026-12-05', 'hasta' => '2026-12-06'];
$cierre = $servicio->cerrar(101, $rango);
// El SQL es repetible en despliegues y no reescribe el histórico.
$pdo->exec(file_get_contents($raiz . '/tools/migrations/sql/aguaban_operacion_medicion.sql'));
igual('5.000', $cierre['volumen_m3'], 'El cierre conserva el volumen aprobado.');
igual([1011,1013,1014,1015,1017,1018], $cierre['snapshot']['lectura_ids'], 'El cierre conserva las capturas usadas.');
igual(81, (int)$cierre['snapshot']['evidencias'][0]['id'], 'El cierre registra la evidencia de las lecturas usadas.');
igual($cierre['id'], $servicio->cerrar(101, $rango)['id'], 'El reintento no duplica cierres.');
igual($cierre, $servicio->obtener($cierre['id']), 'El cierre se recupera íntegro.');
igual($cierre['id'], $servicio->concentrado(101, $rango['desde'], $rango['hasta'], 'mensual')['cierre_id'],
    'El concentrado cerrado muestra la versión autorizada.');
$casos[] = 'cierre_snapshot_y_reintento';

rechaza(409, fn() => $servicio->resolver_lectura(1011, ['accion' => 'rechazar', 'motivo' => 'Fecha ya usada.']));
rechaza(409, fn() => $servicio->cerrar(101, ['desde' => '2026-12-06', 'hasta' => '2026-12-07']));
$casos[] = 'cierre_congela_periodo_y_corte_base';

$operador = new _aguaban_cierre($pdo, 2);
rechaza(404, fn() => $operador->obtener($cierre['id']));
rechaza(403, fn() => $operador->cerrar(101, $rango));
$casos[] = 'alcance_actual_y_accion_especifica';

rechaza(422, fn() => $servicio->concentrado(103, '2026-12-05', '2026-12-05', 'diurno'));
$casos[] = 'cisterna_conserva_altura';

verifica_transversal($pdo);
mide_pagina($pdo);
$casos[] = 'transversal_acotado_por_puntos_y_alcance';

echo json_encode($casos, JSON_THROW_ON_ERROR) . PHP_EOL;
