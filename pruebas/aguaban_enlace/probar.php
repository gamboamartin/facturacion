<?php
declare(strict_types=1);

use gamboamartin\facturacion\models\_aguaban_enlace;
use gamboamartin\facturacion\models\_aguaban_enlace_tarifa;
use gamboamartin\facturacion\models\_aguaban_medicion;
use gamboamartin\facturacion\models\_aguaban_prefactura;
use gamboamartin\facturacion\models\_prefactura;
use gamboamartin\facturacion\models\fc_prefactura;

require dirname(__DIR__, 2) . '/vendor/autoload.php';
require dirname(__DIR__, 2) . '/tools/migrations/_aguaban_enlace.php';

function conexion_pruebas(string $socket): PDO
{
    if (!str_starts_with(basename(dirname($socket)), 'aguaban-punto-qa-')
        || !is_file(dirname($socket) . '/mysql.pid') || filetype($socket) !== 'socket') {
        throw new RuntimeException('La prueba requiere el socket efímero del laboratorio.');
    }
    $db = new PDO('mysql:unix_socket=' . $socket . ';dbname=aguaban_qa;charset=utf8mb4', 'root', '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    if ((int)$db->query('SELECT @@skip_networking')->fetchColumn() !== 1) {
        throw new RuntimeException('La prueba requiere un motor sin red.');
    }
    return $db;
}

function verificar(bool $condicion, string $caso): void
{
    if (!$condicion) {
        throw new RuntimeException('Falló la comprobación ' . $caso);
    }
}

function rechazo(callable $operacion, int $codigo): void
{
    try {
        $operacion();
    } catch (RuntimeException|InvalidArgumentException $error) {
        if (!$error instanceof PDOException && ($error->getCode() === $codigo
            || ($codigo === 422 && $error instanceof InvalidArgumentException))) {
            return;
        }
        throw $error;
    }
    throw new RuntimeException('Se esperaba un rechazo ' . $codigo);
}

function preparar(PDO $db): void
{
    $db->exec("INSERT INTO adm_usuario(id,adm_grupo_id) VALUES (4,1);
        ALTER TABLE fc_factura ADD folio VARCHAR(255), ADD serie VARCHAR(255), ADD codigo VARCHAR(255),
            ADD com_sucursal_id BIGINT, ADD fc_csd_id BIGINT, ADD folio_fiscal VARCHAR(36),
            ADD etapa VARCHAR(20) DEFAULT 'ALTA', ADD status VARCHAR(20) DEFAULT 'activo';
        INSERT INTO adm_seccion VALUES (4,1,'fc_factura','activo');
        UPDATE cat_sat_unidad SET codigo='E48',descripcion='Unidad de servicio' WHERE id=1;
        UPDATE com_producto SET codigo='QA-E48',descripcion='Servicio de agua',precio=90 WHERE id=1;
        INSERT INTO cat_sat_unidad(id,codigo,descripcion) VALUES (2,'MTQ','Metro cúbico');
        INSERT INTO com_producto(id,codigo,descripcion,precio,aplica_predial,cat_sat_obj_imp_id,cat_sat_conf_imps_id,
            cat_sat_unidad_id,cat_sat_producto_id,codigo_sat)
        VALUES (2,'QA-MTQ','Producto de control',17,'inactivo',1,1,2,1,'99999999');
        CREATE TABLE com_precio_producto_vigencia (
            com_producto_id BIGINT, com_cliente_id BIGINT, precio DECIMAL(10,2),
            vigente_desde DATE, vigente_hasta DATE, status VARCHAR(20)
        );
        INSERT INTO com_precio_producto_vigencia VALUES
            (1,1,77,'2026-12-01','2026-12-02','activo'),
            (1,1,99,'2026-12-03',NULL,'activo')");
    $db->exec("INSERT INTO adm_accion (adm_seccion_id,descripcion,status,seguridad) VALUES (4,'consulta','activo','activo')");
    $db->exec("INSERT INTO adm_accion_grupo VALUES (1,LAST_INSERT_ID(),'activo')");
    instalar_enlace($db);
}

/** Completa los metadatos administrativos mínimos del laboratorio de Medición. */
function instalar_enlace(PDO $db): void
{
    // El fixture compartido registra una acción por grupo. El catálogo real comparte
    // la acción de lista y distingue los grupos por su relación en adm_accion_grupo.
    $db->exec("UPDATE adm_accion_grupo SET adm_accion_id=(SELECT MIN(id) FROM adm_accion
        WHERE adm_seccion_id=1 AND descripcion='lista') WHERE adm_grupo_id=3
        AND adm_accion_id IN (SELECT id FROM adm_accion WHERE adm_seccion_id=1 AND descripcion='lista')");
    $db->exec("DELETE FROM adm_accion WHERE adm_seccion_id=1 AND descripcion='lista'
        AND id NOT IN (SELECT adm_accion_id FROM adm_accion_grupo)");
    $db->exec("ALTER TABLE adm_grupo ADD codigo VARCHAR(60), ADD descripcion VARCHAR(100);
        UPDATE adm_grupo SET codigo='PA',descripcion='Administrador Sistema' WHERE id=1;
        ALTER TABLE adm_menu ADD codigo VARCHAR(100);
        UPDATE adm_menu SET codigo='aguaban' WHERE id=1;
        CREATE TABLE adm_sistema LIKE adm_menu;
        INSERT INTO adm_sistema(id,status,codigo) VALUES (1,'activo','facturacion');
        ALTER TABLE adm_seccion MODIFY id BIGINT AUTO_INCREMENT;
        ALTER TABLE adm_accion ADD titulo VARCHAR(100), ADD visible VARCHAR(20), ADD es_view VARCHAR(20);
        ALTER TABLE adm_accion_grupo ADD predeterminado VARCHAR(20);
        CREATE TABLE adm_seccion_pertenece LIKE adm_seccion;
        ALTER TABLE adm_seccion_pertenece ADD adm_seccion_id BIGINT, ADD adm_sistema_id BIGINT;
        INSERT INTO adm_seccion_pertenece (adm_menu_id,descripcion,status,adm_seccion_id,adm_sistema_id)
            VALUES (1,'Medición','activo',1,1)");
    foreach (['adm_seccion', 'adm_seccion_pertenece', 'adm_accion', 'adm_accion_grupo'] as $tabla) {
        $db->exec("ALTER TABLE $tabla ADD codigo VARCHAR(120), ADD codigo_bis VARCHAR(120),
            ADD descripcion_select VARCHAR(120), ADD usuario_alta_id BIGINT, ADD usuario_update_id BIGINT");
    }
    $db->exec("ALTER TABLE adm_accion_grupo ADD descripcion VARCHAR(100);
        ALTER TABLE adm_seccion ADD icono VARCHAR(100), ADD etiqueta_label VARCHAR(100);
        ALTER TABLE adm_accion ADD etiqueta_label VARCHAR(100);
        UPDATE adm_seccion SET usuario_alta_id=1,usuario_update_id=1 WHERE id=1");
    foreach (['adm_seccion', 'adm_seccion_pertenece', 'adm_accion'] as $tabla) {
        $db->exec("ALTER TABLE $tabla ADD alias VARCHAR(100)");
    }
    $migracion = new AguabanEnlaceMigracion($db);
    $plan = $migracion->ejecutar('aguaban_qa');
    verificar(count($plan['tablas_pendientes']) === 2 && $plan['registrar_seccion'], 'plan inicial');
    $aplicado = $migracion->ejecutar('aguaban_qa', true);
    verificar(!$aplicado['tablas_pendientes'] && !$aplicado['registrar_seccion'], 'instalación');
    verificar($migracion->ejecutar('aguaban_qa', true) === $aplicado, 'instalación repetible');
}

function regla(): array
{
    return [
        'servicio' => 'QA-AGUA-40', 'punto_id' => 901, 'com_producto_id' => 1,
        'cabecera' => array_fill_keys(_prefactura::CABECERA_IDS, 1),
        'vigente_desde' => '2026-12-01', 'vigente_hasta' => null, 'precio_m3' => '25',
        'fecha_tarifa' => 'fin_periodo', 'estado' => 'activo',
    ];
}

/** Configuración fiscal de prueba con IVA trasladado a tasa y sin retenciones. */
function configurar_iva(PDO $db): void
{
    $db->exec("INSERT INTO cat_sat_obj_imp(id,codigo,descripcion) VALUES (2,'02','Con desglose');
        INSERT INTO cat_sat_conf_imps(id,codigo,descripcion) VALUES (2,'QA-IVA','IVA de prueba');
        INSERT INTO cat_sat_tipo_factor(id,codigo,descripcion) VALUES (1,'Tasa','Tasa');
        INSERT INTO cat_sat_tipo_impuesto(id,codigo,descripcion) VALUES (1,'002','IVA');
        INSERT INTO cat_sat_factor(id,codigo,factor) VALUES (1,'QA-IVA',0.160000);
        INSERT INTO cat_sat_traslado_conf(id,cat_sat_conf_imps_id,cat_sat_tipo_factor_id,cat_sat_factor_id,
            cat_sat_tipo_impuesto_id) VALUES (1,2,1,1,1);
        UPDATE com_producto SET cat_sat_obj_imp_id=2,cat_sat_conf_imps_id=2 WHERE id=1");
}

/** Actualización de una instalación anterior ya configurada, dentro del laboratorio efímero. */
function actualizar_iva(PDO $db): void
{
    $acl = $db->query('SELECT * FROM adm_accion_grupo ORDER BY adm_grupo_id,adm_accion_id')->fetchAll();
    $db->exec('ALTER TABLE aguaban_enlace_regla DROP COLUMN iva_incluido');
    $migracion = new AguabanEnlaceMigracion($db);
    $plan = $migracion->ejecutar('aguaban_qa');
    verificar($plan['agregar_iva_incluido'] && !$plan['registrar_seccion'] && !$plan['tablas_pendientes'],
        'plan de actualización de la instalación existente');
    $aplicado = $migracion->ejecutar('aguaban_qa', true);
    verificar(!$aplicado['agregar_iva_incluido'] && $migracion->ejecutar('aguaban_qa', true) === $aplicado,
        'actualización repetible');
    $regla = $db->query('SELECT precio_m3,iva_incluido FROM aguaban_enlace_regla')->fetch(PDO::FETCH_ASSOC);
    verificar($regla['precio_m3'] === '25.000000' && (int)$regla['iva_incluido'] === 0, 'tarifa histórica neta');
    verificar($acl === $db->query('SELECT * FROM adm_accion_grupo ORDER BY adm_grupo_id,adm_accion_id')->fetchAll(),
        'permisos preservados en la actualización');
}

function configurar(PDO $db, _aguaban_enlace $enlace): array
{
    preparar($db);
    $otro = new _aguaban_enlace($db, 4);
    verificar($enlace->permisos()['configurar'] && $otro->permisos()['configurar'], 'grupo administrador');
    $productos = $otro->catalogos()['com_producto'];
    verificar(count($productos) === 1 && (int)$productos[0]['id'] === 1, 'solo servicio E48');
    rechazo(fn() => $enlace->guardar_regla(array_replace(regla(), ['com_producto_id' => 2])), 422);
    foreach ([null, '0', '-1', '1.2345678', '1000000000000', 1.2] as $tarifa) {
        rechazo(fn() => $enlace->guardar_regla(array_replace(regla(), ['precio_m3' => $tarifa])), 422);
    }
    verificar(_aguaban_enlace_tarifa::importe('1.234', '2.345678') === '2.8946', 'redondeo del servicio');
    $sinAcceso = new _aguaban_enlace($db, 2);
    rechazo(fn() => $sinAcceso->listar(), 403);
    rechazo(fn() => $sinAcceso->guardar_regla(regla()), 403);
    rechazo(fn() => $sinAcceso->catalogos(), 403);
    rechazo(fn() => $sinAcceso->reglas(), 403);
    $datos = regla();
    $datos['cabecera']['com_sucursal_id'] = 2;
    rechazo(fn() => $enlace->guardar_regla($datos), 409);
    $regla = $otro->guardar_regla(regla());
    actualizar_iva($db);
    verificar((int)$regla['usuario_id'] === 4, 'autoría del segundo administrador');
    verificar($regla['precio_m3'] === '25.000000', 'tarifa normalizada');
    verificar(count($enlace->reglas()) === 1 && (int)$regla['com_cliente_id'] === 1, 'receptor configurado');
    rechazo(fn() => $enlace->guardar_regla(regla()), 409);
    verificar(count($enlace->reglas()) === 1, 'vigencia sin traslape');
    $permiso = "UPDATE adm_accion_grupo SET status=? WHERE adm_grupo_id=1
        AND adm_accion_id=(SELECT id FROM adm_accion WHERE codigo='aguaban_enlace.guardar_regla')";
    $db->prepare($permiso)->execute(['inactivo']);
    (new AguabanEnlaceMigracion($db))->ejecutar('aguaban_qa', true);
    rechazo(fn() => $otro->cambiar_estado((int)$regla['id'], 'inactivo'), 403);
    rechazo(fn() => $enlace->cambiar_estado((int)$regla['id'], 'inactivo'), 403);
    $db->prepare($permiso)->execute(['activo']);
    $pendientes = $enlace->listar(['punto_id' => 901, 'estado' => 'sin_cierre', 'q' => 'QA-AGUA-40',
        'desde' => '2026-12-01', 'hasta' => '2026-12-02']);
    verificar(count($pendientes['registros']) === 1 && $pendientes['registros'][0]['servicio'] === 'QA-AGUA-40',
        'búsqueda por servicio sin cierre');
    verificar((int)$pendientes['registros'][0]['iva_incluido'] === 0, 'regla sin IVA incluido');
    $incluida = array_replace(regla(), ['precio_m3' => '57.47', 'iva_incluido' => 1, 'estado' => 'inactivo']);
    rechazo(fn() => $enlace->guardar_regla($incluida), 422);
    configurar_iva($db);
    rechazo(fn() => $enlace->guardar_regla(array_replace($incluida, ['iva_incluido' => '2'])), 422);
    $opcion = $enlace->guardar_regla($incluida);
    verificar((int)$opcion['iva_incluido'] === 1 && $opcion['precio_m3'] === '57.470000', 'tarifa con IVA');
    $db->exec('UPDATE com_producto SET cat_sat_obj_imp_id=1,cat_sat_conf_imps_id=1 WHERE id=1');
    return ['configuracion_por_grupo_y_revocacion_de_acl', 'regla_vigente_y_receptor_del_punto'];
}

function saldos(PDO $db): array
{
    return $db->query("SELECT (SELECT COUNT(*) FROM fc_prefactura) AS borradores,
        (SELECT siguiente FROM fc_prefactura_folio_config WHERE id=1) AS folio,
        (SELECT COUNT(*) FROM aguaban_medicion_prefactura) AS asociaciones,
        (SELECT COUNT(*) FROM aguaban_enlace_origen) AS origenes,
        (SELECT COUNT(*) FROM fc_prefactura_validacion_solicitud) AS solicitudes,
        (SELECT COUNT(*) FROM fc_factura) AS facturas")->fetch(PDO::FETCH_ASSOC);
}

function previsualizar(PDO $db, _aguaban_enlace $enlace, int $cierre, string $fecha): array
{
    $antes = saldos($db);
    $vista = $enlace->previsualizar($cierre, $fecha);
    $captura = $vista['captura'];
    verificar($antes === saldos($db), 'vista previa sin escritura');
    verificar($vista['cierre']['desde'] === '2026-12-01' && $vista['cierre']['hasta'] === '2026-12-02'
        && count($vista['cierre']['snapshot']['evidencias']) === 2, 'periodo y soportes');
    verificar($vista['cierre']['volumen_m3'] === '40.000' && $vista['regla']['precio_m3'] === '25.000000'
        && $vista['fecha_tarifa'] === '2026-12-02' && $vista['importe_servicio'] === '1000.0000',
        'volumen y tarifa del cierre');
    verificar($captura['partidas'][0]['cantidad'] === '1.000000'
        && $captura['partidas'][0]['valor_unitario'] === '1000.000000'
        && $captura['totales']['total'] === '1000.00', 'una unidad de servicio');
    verificar(substr($captura['cabecera']['fecha'], 0, 10) === $fecha, 'fecha de emisión independiente');
    verificar(strlen($vista['huella']) === 64, 'huella de la vista previa');
    return $vista;
}

function verificar_revalidacion(PDO $db, _aguaban_enlace $enlace, int $cierre, string $fecha, string $huella): void
{
    $antes = saldos($db);
    $permiso = "UPDATE adm_accion_grupo SET status=? WHERE adm_grupo_id=1
        AND adm_accion_id=(SELECT id FROM adm_accion WHERE adm_seccion_id=2 AND descripcion='alta_bd')";
    $db->prepare($permiso)->execute(['inactivo']);
    rechazo(fn() => $enlace->generar($cierre, $fecha, $huella), 403);
    $db->prepare($permiso)->execute(['activo']);
    $db->exec('UPDATE com_precio_producto_vigencia SET precio=30 WHERE vigente_hasta IS NOT NULL');
    $vista = $enlace->previsualizar($cierre, $fecha);
    verificar($vista['huella'] === $huella, 'precio comercial independiente del enlace');
    $id = (int)$vista['regla']['id'];
    $enlace->cambiar_estado($id, 'inactivo');
    $nueva = $enlace->guardar_regla(array_replace(regla(), ['precio_m3' => '30']));
    rechazo(fn() => $enlace->generar($cierre, $fecha, $huella), 409);
    $enlace->cambiar_estado((int)$nueva['id'], 'inactivo');
    $enlace->cambiar_estado($id, 'activo');
    verificar(saldos($db) === $antes, 'revalidación sin escrituras');
}

/** El total pactado se conserva al volver a normalizar la captura fiscal. */
function verificar_iva(array $captura): void
{
    $partida = $captura['partidas'][0];
    $iva = $partida['traslados'][0];
    verificar($partida['cantidad'] === '1.000000' && $partida['valor_unitario'] === '1981.720000'
        && $iva['impuesto'] === '002' && $iva['tasa'] === '0.160000' && $iva['base'] === '1981.72'
        && $iva['total'] === '317.08' && $captura['totales']['subtotal'] === '1981.72'
        && $captura['totales']['traslados'] === '317.08' && $captura['totales']['total'] === '2298.80',
        '40 m³ a 57.47 con IVA incluido');
}

function previsualizar_iva(PDO $db, _aguaban_enlace $enlace, int $cierre, string $fecha): array
{
    $db->exec('UPDATE com_producto SET cat_sat_obj_imp_id=2,cat_sat_conf_imps_id=2 WHERE id=1');
    $regla = $enlace->guardar_regla(array_replace(regla(), ['precio_m3' => '57.47', 'iva_incluido' => '1']));
    $antes = saldos($db);
    $vista = $enlace->previsualizar($cierre, $fecha);
    verificar($vista['regla']['id'] === $regla['id'] && $vista['regla']['iva_incluido'] === 1
        && $vista['importe_servicio'] === '1981.7200' && $antes === saldos($db), 'vista con IVA sin escrituras');
    verificar_iva($vista['captura']);
    $db->exec('UPDATE cat_sat_factor SET factor=0.080000 WHERE id=1');
    $otra = $enlace->previsualizar($cierre, $fecha);
    verificar($otra['captura']['totales']['total'] === '2298.80'
        && $otra['captura']['totales']['traslados'] === '170.28'
        && $otra['huella'] !== $vista['huella'], 'tasa del catálogo y nueva huella');
    rechazo(fn() => $enlace->generar($cierre, $fecha, $vista['huella']), 409);
    $db->exec('UPDATE cat_sat_factor SET factor=0.160000 WHERE id=1');
    return $vista;
}

function verificar_reversion(PDO $db, _aguaban_enlace $enlace, int $cierre, string $fecha, string $huella): void
{
    $antes = saldos($db);
    $db->exec("CREATE TRIGGER qa_enlace_falla BEFORE INSERT ON aguaban_enlace_origen
        FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Falla ficticia de asociación'");
    try {
        $enlace->generar($cierre, $fecha, $huella);
        throw new LogicException('La falla de origen no interrumpió el alta.');
    } catch (PDOException $error) {
        verificar($error->getCode() === '45000', 'origen rechazado por el laboratorio');
    } finally {
        $db->exec('DROP TRIGGER qa_enlace_falla');
    }
    verificar(saldos($db) === $antes && !$db->inTransaction(), 'reversión completa');
}
function seguimiento(_aguaban_enlace $enlace, int $cierre, string $estado): array
{
    $datos = $enlace->listar(['desde' => '2026-12-01', 'hasta' => '2026-12-02',
        'punto_id' => 901, 'estado' => $estado]);
    verificar(count($datos['registros']) === 1, 'filtro de seguimiento ' . $estado);
    $fila = $datos['registros'][0];
    verificar((int)$fila['cierre_id'] === $cierre && $fila['estado'] === $estado, 'cierre y estado');
    return $fila;
}

function preparar_alta(PDO $db, _aguaban_enlace $enlace, int $cierre): string
{
    $fecha = '2026-12-17';
    $fila = seguimiento($enlace, $cierre, 'por_vincular');
    verificar($fila['prefactura_id'] === null, 'sin vínculo inicial');
    $vista = previsualizar($db, $enlace, $cierre, $fecha);
    $idRegla = (int)$vista['regla']['id'];
    $enlace->cambiar_estado($idRegla, 'inactivo');
    rechazo(fn() => $enlace->previsualizar($cierre, $fecha), 409);
    $otra = $enlace->guardar_regla(array_replace(regla(), ['fecha_tarifa' => 'emision',
        'vigente_desde' => $fecha, 'vigente_hasta' => $fecha, 'precio_m3' => '33']));
    if (_aguaban_medicion::hoy()->format('Y-m-d') !== $fecha) {
        $fila = seguimiento($enlace, $cierre, 'por_vincular');
        verificar($fila['regla_id'] === null && $fila['hay_regla_emision'],
            'la tarifa de emisión no corresponde al día actual');
    }
    rechazo(fn() => $enlace->previsualizar($cierre, '2026-12-18'), 409);
    $emitida = $enlace->previsualizar($cierre, $fecha);
    verificar($emitida['fecha_tarifa'] === $fecha && $emitida['importe_servicio'] === '1320.0000',
        'tarifa a la fecha de emisión');
    $enlace->cambiar_estado((int)$otra['id'], 'inactivo');
    $minima = $enlace->guardar_regla(array_replace(regla(), ['precio_m3' => '0.000001']));
    verificar($minima['precio_m3'] === '0.000001', 'tarifa de seis decimales');
    rechazo(fn() => $enlace->previsualizar($cierre, $fecha), 422);
    $enlace->cambiar_estado($minima['id'], 'inactivo');
    $enlace->cambiar_estado($idRegla, 'activo');
    previsualizar($db, $enlace, $cierre, $fecha);
    $enlace->cambiar_estado($idRegla, 'inactivo');
    $vista = previsualizar_iva($db, $enlace, $cierre, $fecha);
    $huella = $vista['huella'];
    verificar_revalidacion($db, $enlace, $cierre, $fecha, $huella);
    verificar_reversion($db, $enlace, $cierre, $fecha, $huella);
    return $huella;
}

function verificar_rechazo_iva(PDO $db, int $cierre, int $id): void
{
    $modelo = new fc_prefactura($db, 1);
    $original = $modelo->obtener($id);
    $datos = _prefactura::datos_captura($original);
    $alterado = $datos;
    $alterado['partidas'][0]['traslados'] = [];
    $cambio = $modelo->actualizar($id, $original['revision'], $alterado);
    $envio = new _aguaban_prefactura($db, 1);
    rechazo(fn() => $envio->enviar($cierre, ['asignaciones' => []]), 409);
    verificar((int)saldos($db)['solicitudes'] === 0, 'sin solicitud con IVA alterado');
    $restaurado = $modelo->actualizar($id, $cambio['revision'], $datos);
    verificar_iva($restaurado);
}

function comprobar_alta(PDO $db, _aguaban_enlace $enlace, int $cierre, string $huella): array
{
    $fecha = '2026-12-17';
    $reintento = $enlace->generar($cierre, $fecha, $huella);
    $id = (int)$reintento['prefactura_id'];
    verificar($id > 0 && $reintento['reutilizado'], 'reintento');
    rechazo(fn() => $enlace->generar($cierre, $fecha, str_repeat('0', 64)), 409);
    rechazo(fn() => $enlace->previsualizar($cierre, $fecha), 409);
    verificar(array_map('intval', saldos($db)) === [
        'borradores' => 4, 'folio' => 2, 'asociaciones' => 1, 'origenes' => 1,
        'solicitudes' => 0, 'facturas' => 0,
    ], 'único borrador, folio y origen');
    $registro = $db->query("SELECT captura,estado,codigo FROM fc_prefactura WHERE id=$id")->fetch(PDO::FETCH_ASSOC);
    $captura = json_decode($registro['captura'], true, flags: JSON_THROW_ON_ERROR);
    verificar_iva($captura);
    verificar($registro['estado'] === 'borrador', 'borrador coherente');
    $fila = seguimiento($enlace, $cierre, 'con_prefactura');
    verificar((int)$fila['prefactura_id'] === $id && $fila['prefactura_codigo'] === $registro['codigo'],
        'seguimiento del folio');
    verificar_sustitucion($enlace, $fila['regla_id']);
    $enlace->cambiar_estado($fila['regla_id'], 'inactivo');
    $historial = seguimiento($enlace, $cierre, 'con_prefactura');
    verificar($historial['prefactura_id'] === $id && $historial['precio_m3'] === '57.470000'
        && (int)$historial['iva_incluido'] === 1
        && $historial['volumen_m3'] === '40.000' && $historial['importe_servicio'] === '1981.7200'
        && $historial['fecha_tarifa'] === '2026-12-02', 'historial de la tarifa y el volumen');
    verificar_rechazo_iva($db, $cierre, $id);
    return ['prefactura' => $id, 'casos' => [
        'vista_previa_40_m3_sin_escrituras', 'tarifa_al_fin_del_periodo_y_fecha_comercial',
        'revalidacion_de_permisos_y_huella', 'reversion_de_folio_y_borrador_al_fallar_origen',
        'alta_nativa_unica_y_reintento', 'seguimiento_de_cierre_y_prefactura', 'regla_inactiva_conserva_historial',
    ]];
}

function verificar_sustitucion(_aguaban_enlace $enlace, int $id): void
{
    $nueva = array_replace(regla(), ['vigente_desde' => '2026-12-03', 'precio_m3' => '2.345678']);
    rechazo(fn() => $enlace->guardar_regla($nueva), 409);
    $nueva['sustituye_regla_id'] = $id;
    rechazo(fn() => $enlace->guardar_regla(array_replace($nueva, ['vigente_desde' => '2026-12-02'])), 409);
    verificar(array_column($enlace->reglas(), null, 'id')[$id]['vigente_hasta'] === null,
        'rechazo sin modificar la regla ya utilizada');
    rechazo(fn() => $enlace->guardar_regla(array_replace($nueva, ['fecha_tarifa' => 'emision'])), 409);
    $futura = $enlace->guardar_regla($nueva);
    $reglas = array_column($enlace->reglas(), null, 'id');
    verificar($reglas[$id]['vigente_hasta'] === '2026-12-02' && $reglas[$id]['estado'] === 'activo'
        && $futura['vigente_desde'] === '2026-12-03' && $futura['precio_m3'] === '2.345678',
        'programar tarifa sin recortar el día utilizado');
    rechazo(fn() => $enlace->guardar_regla(array_replace($nueva, ['vigente_desde' => '2026-12-04'])), 409);
}

function comprobar_minima(_aguaban_enlace $enlace, int $cierre): bool
{
    $fecha = '2026-12-17';
    $id = $enlace->previsualizar($cierre, $fecha)['regla']['id'];
    $minima = $enlace->guardar_regla(array_replace(regla(), ['precio_m3' => '0.010000',
        'sustituye_regla_id' => $id, 'vigente_desde' => '2026-12-04']));
    rechazo(fn() => $enlace->previsualizar($cierre, $fecha), 422);
    $enlace->cambiar_estado($minima['id'], 'inactivo');
    $imposible = $enlace->guardar_regla(array_replace(regla(), ['precio_m3' => '40',
        'iva_incluido' => 1, 'vigente_desde' => '2026-12-04']));
    // Cuatro centavos brutos al 16 % no se alcanzan con una base en centavos y el IVA redondeado.
    rechazo(fn() => $enlace->previsualizar($cierre, $fecha), 422);
    $enlace->cambiar_estado($imposible['id'], 'inactivo');
    $enlace->guardar_regla(array_replace(regla(), ['precio_m3' => '57.47',
        'iva_incluido' => 1, 'vigente_desde' => '2026-12-04']));
    $vista = $enlace->previsualizar($cierre, $fecha);
    verificar($vista['captura']['totales']['total'] === '0.06'
        && $vista['captura']['totales']['traslados'] === '0.01', 'fracción de m³ con IVA incluido');
    return true;
}

function factura_ficticia(PDO $db, _aguaban_enlace $enlace, int $cierre, int $prefactura): array
{
    $fila = seguimiento($enlace, $cierre, 'con_prefactura');
    verificar($fila['revision_estado'] === 'aprobada', 'aprobación visible');
    // Se simula únicamente el resultado de la conversión. No se invoca PAC ni emisión fiscal.
    $db->exec("INSERT INTO fc_factura(id,serie,folio,com_sucursal_id,fc_csd_id) VALUES (810,'QA','QA-810',1,1)");
    $sql = "INSERT INTO fc_prefactura_factura(prefactura_id,factura_id,origen,revision_prefactura,huella,usuario_alta_id)
        SELECT id,810,'creada',revision,huella,1 FROM fc_prefactura WHERE id=?";
    $db->prepare($sql)->execute([$prefactura]);
    $db->prepare("UPDATE fc_prefactura SET estado='facturada',revision=revision+1 WHERE id=?")->execute([$prefactura]);
    $fila = seguimiento($enlace, $cierre, 'con_factura');
    verificar((int)$fila['factura_id'] === 810 && str_contains($fila['factura_folio'], '810'), 'factura visible');
    verificar((int)$fila['prefactura_id'] === $prefactura, 'origen preservado');
    $db->exec("UPDATE adm_accion SET status='inactivo' WHERE adm_seccion_id=4 AND descripcion='consulta'");
    $oculta = seguimiento($enlace, $cierre, 'con_factura');
    verificar($oculta['factura_id'] === null && $oculta['factura_folio'] === null, 'factura sin permiso de consulta');
    $db->exec("UPDATE adm_accion SET descripcion='modifica',status='activo' WHERE adm_seccion_id=4 AND descripcion='consulta'");
    $db->exec("UPDATE aguaban_punto_medicion SET com_cliente_id=2 WHERE id=901");
    $vigente = seguimiento($enlace, $cierre, 'con_factura');
    verificar($vigente['factura_id'] === 810 && $vigente['receptor'] === $fila['receptor'], 'permiso nativo y receptor original');
    return ['factura_ficticia_vinculada_sin_timbrado'];
}

$db = conexion_pruebas($argv[1]);
$enlace = new _aguaban_enlace($db, 1);
$resultado = match ($argv[2]) {
    'configurar' => configurar($db, $enlace),
    'previsualizar' => preparar_alta($db, $enlace, (int)$argv[3]),
    'futura' => $enlace->previsualizar((int)$argv[3], '2026-12-17'),
    'minima' => comprobar_minima($enlace, (int)$argv[3]),
    'generar' => $enlace->generar((int)$argv[3], '2026-12-17', $argv[4]),
    'comprobar' => comprobar_alta($db, $enlace, (int)$argv[3], $argv[4]),
    'factura' => factura_ficticia($db, $enlace, (int)$argv[3], (int)$argv[4]),
    default => throw new RuntimeException('Fase desconocida.'),
};
echo json_encode($resultado, JSON_THROW_ON_ERROR);
