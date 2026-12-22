<?php
declare(strict_types=1);

use gamboamartin\facturacion\models\_aguaban_archivo_medicion;
use gamboamartin\facturacion\models\_aguaban_captura;

const RAIZ_CAPTURA = __DIR__ . '/../..';

spl_autoload_register(static function (string $clase): void {
    $prefijo = 'gamboamartin\\facturacion\\models\\';
    if (str_starts_with($clase, $prefijo)) {
        require_once RAIZ_CAPTURA . '/orm/' . substr($clase, strlen($prefijo)) . '.php';
    }
});
require RAIZ_CAPTURA . '/tools/migrations/_aguaban_punto_medicion.php';

function comprueba(mixed $esperado, mixed $actual, string $mensaje): void
{
    if ($esperado !== $actual) {
        throw new RuntimeException($mensaje . ' ' . json_encode(['esperado' => $esperado, 'actual' => $actual]));
    }
}

function rechaza(int $estado, callable $operacion): void
{
    try {
        $operacion();
    } catch (Throwable $error) {
        $codigo = $error instanceof InvalidArgumentException && $error->getCode() === 0 ? 422 : $error->getCode();
        comprueba($estado, $codigo, $error->getMessage());
        return;
    }
    throw new RuntimeException("Se esperaba el rechazo $estado.");
}

function instala_catalogo_seguridad(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE adm_grupo (id BIGINT PRIMARY KEY,status VARCHAR(20));
        ALTER TABLE adm_usuario ADD status VARCHAR(20) NOT NULL DEFAULT 'activo', ADD adm_grupo_id BIGINT NOT NULL DEFAULT 1;
        CREATE TABLE adm_seccion(id BIGINT PRIMARY KEY,status VARCHAR(20),descripcion VARCHAR(100));
        CREATE TABLE adm_accion (id BIGINT PRIMARY KEY,adm_seccion_id BIGINT, descripcion VARCHAR(100),
            status VARCHAR(20),seguridad VARCHAR(20));
        CREATE TABLE adm_accion_grupo(adm_accion_id BIGINT,adm_grupo_id BIGINT,status VARCHAR(20));
        INSERT INTO adm_grupo VALUES (1,'activo'),(2,'activo');
        INSERT INTO adm_usuario (id,adm_grupo_id) VALUES(2,1),(3,2);
        INSERT INTO adm_seccion VALUES(1,'activo','aguaban_medicion');
        INSERT INTO adm_accion VALUES(1,1,'lista','activo','activo'),(2,1,'registrar_lectura','activo','activo'),
            (3,1,'adjuntar_evidencia','activo','activo'),(4,1,'descargar_evidencia','activo','activo');
        INSERT INTO adm_accion_grupo VALUES(1,1,'activo'),(2,1,'activo'),(3,1,'activo'),(4,1,'activo'),(1,2,'activo');");
}

function captura(int $serie, int $medidor, array $cambios = []): array
{
    return $cambios + ['uuid' => sprintf('10000000-0000-4000-8000-%012d', $serie), 'medidor_id' => $medidor,
        'fecha_programada' => '2026-12-01', 'fecha_lectura_campo' => '2026-12-01T09:25',
        'turno' => 'manana', 'lectura_actual' => '1,25', 'observaciones' => '  Prueba de captura  '];
}

function archivo(string $raiz, string $nombre, ?string $contenido = null): array
{
    $zonaSubida = $raiz . '/subidas';
    $ruta = tempnam($zonaSubida, 'evidencia-');
    if ($contenido === null) {
        $imagen = imagecreatetruecolor(5, 5);
        imagepng($imagen, $ruta);
        imagedestroy($imagen);
    } else {
        file_put_contents($ruta, $contenido);
    }
    return ['error' => UPLOAD_ERR_OK, 'tmp_name' => $ruta, 'name' => $nombre, 'size' => filesize($ruta)];
}

function entorno(string $socket, string $raiz): array
{
    $pdo = new PDO("mysql:unix_socket=$socket;dbname=aguaban_qa;charset=utf8mb4", 'root', '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    AguabanPuntoMedicionMigracion::ejecutar($pdo, 'aguaban_qa', true);
    $pdo->exec(file_get_contents(RAIZ_CAPTURA . '/tools/migrations/sql/aguaban_operacion_medicion.sql'));
    instala_catalogo_seguridad($pdo);
    $pdo->exec("UPDATE aguaban_punto_medicion SET status='activo' WHERE aguaban_toma_origen_id=22;
        UPDATE aguaban_medidor SET propietario='aguaban' WHERE id IN (11,12);
        UPDATE aguaban_medidor SET propietario='cliente',
            aguaban_punto_medicion_id=(SELECT id FROM aguaban_punto_medicion WHERE aguaban_toma_origen_id=21) WHERE id=19;");
    $puntos = $pdo->query('SELECT aguaban_toma_origen_id,id FROM aguaban_punto_medicion')->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach (['subidas', 'privado'] as $ruta) {
        mkdir($raiz . '/' . $ruta, 0700);
    }
    $almacen = new _aguaban_archivo_medicion($raiz . '/privado', 1048576,
        static fn(string $ruta): bool => str_starts_with($ruta, $raiz . '/subidas/'), rename(...));
    return [$pdo, $puntos, $almacen];
}

function verifica_capturas(PDO $pdo, array $puntos, _aguaban_archivo_medicion $almacen): array
{
    $servicio = new _aguaban_captura($pdo, 1, $almacen);
    $punto = $puntos[21];
    comprueba($punto, $servicio->puntos('M-0011')['registros'][0]['id'], 'Busca por serie activa.');
    comprueba([], $servicio->puntos('%')['registros'], 'El comodín se compara de forma literal.');
    comprueba([], (new _aguaban_captura($pdo, 2, $almacen))->puntos()['registros'], 'La consulta excluye rutas ajenas.');
    $casos = ['catalogo_con_alcance_series_y_comodines_literales'];

    $control = $servicio->crear($punto, captura(110, 11));
    $cliente = $servicio->crear($punto, captura(111, 19));
    comprueba('aguaban', $control['propietario'], 'El medidor de control conserva su rol.');
    comprueba('cliente', $cliente['propietario'], 'El medidor de contraste conserva su rol.');
    comprueba(2, count($servicio->lecturas($punto, '2026-12-01', '2026-12-01')['registros']), 'Las lecturas se guardan por serie.');
    $otroCorte = $servicio->crear($punto, captura(112, 11, ['fecha_lectura_campo' => '2026-12-01 09:26']));
    comprueba(false, $otroCorte['reutilizada'], 'El corte de instalación y el recorrido pueden compartir turno con UUID distintos.');
    $casos[] = 'conserva_capturas_control_y_cliente_por_turno';

    $normalizada = captura(110, 11, ['lectura_actual' => '1.250', 'fecha_lectura_campo' => '2026-12-01 09:25:00']);
    comprueba(true, $servicio->crear($punto, $normalizada)['reutilizada'], 'El reintento respeta el UUID y la normalización.');
    rechaza(409, fn() => $servicio->crear($punto, captura(110, 11, ['lectura_actual' => '8.5'])));
    $casos[] = 'reintento_normalizado_rechaza_datos_distintos';

    $pdo->exec('INSERT INTO aguaban_medicion_lectura_revision
        (lectura_id,usuario_id,accion,motivo,valor_anterior,valor_nuevo,estado_anterior,estado_nuevo)
        VALUES(' . (int)$control['id'] . ",1,'corregir','Prueba',1.250,2.350,'valida','valida')");
    $pdo->exec('UPDATE aguaban_lectura SET lectura_actual=2.350 WHERE id=' . (int)$control['id']);
    $reintento = $servicio->crear($punto, $normalizada);
    comprueba(true, $reintento['reutilizada'], 'El UUID sigue enlazado tras la revisión.');
    comprueba('2.350', $reintento['lectura_actual'], 'El reintento presenta el valor vigente.');
    $casos[] = 'permite_idempotencia_despues_de_correccion';

    rechaza(404, fn() => (new _aguaban_captura($pdo, 2, $almacen))->crear($punto, captura(113, 11)));
    rechaza(403, fn() => (new _aguaban_captura($pdo, 3, $almacen))->crear($punto, captura(114, 11)));
    $casos[] = 'respeta_scope_y_permiso_de_escritura';
    return [$casos, $servicio, $control, $cliente];
}

function verifica_validaciones(_aguaban_captura $servicio, array $puntos): array
{
    rechaza(409, fn() => $servicio->crear($puntos[21], captura(115, 12)));
    rechaza(422, fn() => $servicio->crear($puntos[21], captura(115, 11, ['turno' => 'noche'])));
    rechaza(422, fn() => $servicio->crear($puntos[21], captura(115, 11, ['lectura_actual' => '-1'])));
    rechaza(422, fn() => $servicio->crear($puntos[21], captura(115, 11, ['fecha_lectura_campo' => '2026-12-02T09:25'])));
    rechaza(409, fn() => $servicio->crear($puntos[23], captura(115, 11)));
    rechaza(422, fn() => $servicio->crear($puntos[21], captura(115, 11, ['medidor_id' => null])));
    $altura = $servicio->crear($puntos[22], captura(115, 12, ['medidor_id' => null, 'lectura_actual' => 0]));
    comprueba('0.000', $altura['lectura_actual'], 'Una altura cero es distinta de una lectura faltante.');
    comprueba(null, $altura['medidor_id'], 'Sólo las cisternas permiten registrar sin medidor.');
    return ['valida_fecha_medidor_turno_decimal_y_punto_inactivo', 'acepta_altura_cisterna_sin_medidor'];
}

function verifica_archivos(_aguaban_captura $servicio, string $raiz, int $control, int $cliente): array
{
    $fotografia = $servicio->adjuntar($control, archivo($raiz, 'lectura.png'));
    $video = base64_decode(file_get_contents(__DIR__ . '/fixture_mp4.b64'), true);
    $grabacion = $servicio->adjuntar($control, archivo($raiz, 'video.mp4', $video));
    comprueba('foto', $fotografia['tipo_evidencia'], 'La foto se clasifica por su contenido.');
    comprueba('video', $grabacion['tipo_evidencia'], 'El video se clasifica por su contenido.');
    comprueba(2, count($servicio->evidencias($control)), 'Los archivos se agrupan por lectura.');
    $descarga = $servicio->descargar($control, $grabacion['id']);
    comprueba(hash('sha256', $video), $descarga['sha256'], 'La descarga confirma la huella.');
    comprueba(0600, fileperms($descarga['ruta']) & 0777, 'El archivo del servidor es privado.');
    rechaza(404, fn() => $servicio->descargar($cliente, $grabacion['id']));
    $casos = ['conserva_foto_y_video_y_limita_descarga_al_expediente'];

    comprueba(false, $servicio->evidencias(31)[0]['disponible'], 'Los archivos históricos no gestionados se conservan como referencia.');
    rechaza(404, fn() => $servicio->descargar(31, 41));
    rechaza(415, fn() => $servicio->adjuntar($control, archivo($raiz, 'foto.png', $video)));
    rechaza(415, fn() => $servicio->adjuntar($control, archivo($raiz, 'video.mp4', substr($video, 0, 100))));
    rechaza(413, fn() => $servicio->adjuntar($control, archivo($raiz, 'grande.png', str_repeat('x', 1048577))));
    $casos[] = 'no_lee_una_ruta_historica_ni_admite_archivos_incompletos';
    return [$casos, $fotografia, $grabacion['id'], $descarga];
}

function verifica_compensacion(PDO $pdo, _aguaban_captura $servicio, string $raiz, int $control, int $cliente,
    int $video, array $descarga): void
{
    $binario = file_get_contents($descarga['ruta']);
    file_put_contents($descarga['ruta'], str_repeat('X', strlen($binario)));
    rechaza(409, fn() => $servicio->descargar($control, $video));
    file_put_contents($descarga['ruta'], $binario);

    $archivosPrevios = glob($raiz . '/privado/*');
    $pdo->exec("CREATE TRIGGER captura_qa_fallo BEFORE INSERT ON aguaban_lectura_evidencia
        FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Fallo de prueba'");
    try {
        rechaza(1644, static function () use ($servicio, $cliente, $raiz): void {
            try {
                $servicio->adjuntar($cliente, archivo($raiz, 'video.mp4', base64_decode(file_get_contents(__DIR__ . '/fixture_mp4.b64'))));
            } catch (PDOException $error) {
                throw new RuntimeException('La prueba simuló un fallo al guardar.', (int)$error->errorInfo[1], $error);
            }
        });
    } finally {
        $pdo->exec('DROP TRIGGER captura_qa_fallo');
    }
    comprueba($archivosPrevios, glob($raiz . '/privado/*'), 'El fallo de inserción retira el archivo recién escrito.');
}

[$pdo, $puntos, $almacen] = entorno($argv[1], $argv[2]);
[$casos, $servicio, $control, $cliente] = verifica_capturas($pdo, $puntos, $almacen);
$casos = [...$casos, ...verifica_validaciones($servicio, $puntos)];
[$casosArchivo, $fotografia, $video, $descarga] = verifica_archivos($servicio, $argv[2], $control['id'], $cliente['id']);
$casos = [...$casos, ...$casosArchivo];
verifica_compensacion($pdo, $servicio, $argv[2], $control['id'], $cliente['id'], $video, $descarga);
$casos[] = 'comprueba_integridad_y_compensa_rollback';

$pdo->exec("INSERT INTO aguaban_medicion_cierre(punto_id,desde,hasta,volumen_m3,snapshot,usuario_id)
    VALUES(" . (int)$puntos[21] . ",'2026-12-01','2026-12-04',5.000,'{}',1)");
rechaza(409, fn() => $servicio->crear($puntos[21], captura(116, 11, ['turno' => 'tarde'])));
rechaza(409, fn() => $servicio->adjuntar($cliente['id'], archivo($argv[2], 'foto.png')));
comprueba(true, $servicio->crear($puntos[21], captura(110, 11))['reutilizada'], 'El cierre conserva los reintentos exactos.');
comprueba($fotografia['id'], $servicio->adjuntar($control['id'], archivo($argv[2], 'foto.png'))['id'],
    'Reintentar un archivo existente no altera el cierre.');
$casos[] = 'cierre_protege_capturas_y_evidencias_y_conserva_reintentos';
echo json_encode($casos, JSON_THROW_ON_ERROR);
