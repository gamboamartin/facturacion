<?php
declare(strict_types=1);

use gamboamartin\facturacion\models\_aguaban_medicion;
use gamboamartin\facturacion\models\_prefactura_validacion;
use gamboamartin\facturacion\models\aguaban_punto_medicion;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$pdo = new PDO('mysql:unix_socket='.$argv[1].';dbname=aguaban_qa;charset=utf8mb4', 'root', '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
if ((int)$pdo->query('SELECT @@skip_networking')->fetchColumn() !== 1) {
    throw new RuntimeException('Se requiere el laboratorio local sin red.');
}

switch ($argv[2]) {
    case 'hojas_reportes_lecturas':
        $medicion = new _aguaban_medicion($pdo, 1);
        $filtro = ['desde' => '2026-12-17', 'hasta' => '2026-12-17', 'q' => 'QA-CONTROL'];
        $resultado = [
            'diario' => $medicion->hoja_reporte(['formato' => 'diario'] + $filtro),
            'semanal' => $medicion->hoja_reporte_completa(['formato' => 'semanal', 'offset' => 25] + $filtro),
            'mensual' => $medicion->hoja_reporte(['formato' => 'mensual', 'q' => 'Receptor ficticio'] + $filtro),
        ];
        try {
            (new _aguaban_medicion($pdo, 3))->hoja_reporte(['formato' => 'diario'] + $filtro);
            $resultado['denegado'] = false;
        } catch (RuntimeException $e) {
            $resultado['denegado'] = $e->getCode() === 403;
        }
        $pdo->exec("UPDATE aguaban_lectura SET lectura_actual=90
            WHERE aguaban_punto_medicion_id=901 AND fecha_programada='2026-12-17' AND turno='tarde'");
        try {
            $resultado['descenso'] = $medicion->hoja_reporte(['formato' => 'semanal'] + $filtro);
        } finally {
            $pdo->exec("UPDATE aguaban_lectura SET lectura_actual=110
                WHERE aguaban_punto_medicion_id=901 AND fecha_programada='2026-12-17' AND turno='tarde'");
        }
        break;
    case 'configuracion_del_punto':
        // Este diagnóstico prueba las consultas del modelo con el PDO aislado.
        $estructura = new ReflectionClass(aguaban_punto_medicion::class);
        $modelo = $estructura->newInstanceWithoutConstructor();
        $estructura->getProperty('link')->setValue($modelo, $pdo);
        $pdo->beginTransaction();
        try {
            $pdo->exec("INSERT INTO aguaban_medidor (numero_serie, marca, propietario, aguaban_punto_medicion_id)
                VALUES ('QA-CONTRASTE', 'Ficticia', 'cliente', 901)");
            $inicial = $modelo->medidores_asignados(901);
            $pdo->exec("UPDATE aguaban_medidor SET status='inactivo' WHERE numero_serie='QA-CONTRASTE'");
            $pdo->exec("UPDATE aguaban_punto_medicion SET status='inactivo' WHERE id=901");
            $resultado = ['inicial' => array_column($inicial, 'numero_serie', 'rol'),
                'activos' => array_keys($modelo->medidores_asignados(901)),
                'punto_para_alta' => $modelo->punto_activo(901),
                'punto_actual' => array_column($modelo->puntos_disponibles(901), 'status', 'codigo'),
                'otros_puntos' => array_column($modelo->puntos_disponibles(), 'status', 'codigo')];
        } finally {
            $pdo->rollBack();
        }
        break;
    case 'lecturas_y_evidencias':
        $resultado = ['lecturas' => (int)$pdo->query('SELECT COUNT(*) FROM aguaban_lectura')->fetchColumn(),
            'evidencias' => (int)$pdo->query('SELECT COUNT(*) FROM aguaban_lectura_evidencia')->fetchColumn()];
        break;
    case 'activar_falla_foto':
        $pdo->exec("CREATE TRIGGER qa_foto_falla BEFORE INSERT ON aguaban_lectura_evidencia
            FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Fallo sintético en evidencia'");
        $resultado = ['ok' => true];
        break;
    case 'retirar_falla_foto':
        $pdo->exec('DROP TRIGGER qa_foto_falla');
        $resultado = ['ok' => true];
        break;
    case 'envio_nativo':
        try {
            $resultado = (new _prefactura_validacion($pdo, 1))->enviar((int)($argv[3] ?? 1), 1);
            $resultado = ['solicitud_id' => $resultado['solicitud']['id']];
        } catch (RuntimeException $error) {
            $resultado = ['rechazo' => $error->getCode(), 'mensaje' => $error->getMessage()];
        }
        break;
    case 'borradores':
        $resultado = ['cantidad' => (int)$pdo->query('SELECT COUNT(*) FROM fc_prefactura')->fetchColumn(),
            'folio_siguiente' => (int)$pdo->query('SELECT siguiente FROM fc_prefactura_folio_config WHERE id=1')->fetchColumn()];
        break;
    case 'expediente':
        $servicio = new _prefactura_validacion($pdo, 2);
        $solicitud = (int)$argv[3];
        $detalle = $servicio->detalle($solicitud);
        $mime = [];
        $huellas = [];
        foreach ($detalle['etapas'][0]['evidencia']['archivos'] as $archivo) {
            $archivo = $servicio->descargar_evidencia($solicitud, (int)$archivo['id'], $argv[4]);
            $mime[] = $archivo['mime'];
            $huellas[] = hash_file('sha256', $archivo['ruta']);
        }
        $resultado = ['mime' => $mime, 'huellas' => $huellas,
            'solicitudes' => (int)$pdo->query('SELECT COUNT(*) FROM fc_prefactura_validacion_solicitud')->fetchColumn(),
            'facturas' => (int)$pdo->query('SELECT COUNT(*) FROM fc_factura')->fetchColumn()];
        break;
    case 'activar_falla':
        $pdo->exec("CREATE TRIGGER qa_fallo_origen BEFORE UPDATE ON aguaban_medicion_prefactura
            FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Fallo sintético después de adjuntar'");
        $resultado = ['ok' => true];
        break;
    case 'retirar_falla':
        $pdo->exec('DROP TRIGGER qa_fallo_origen');
        $resultado = ['solicitudes' => (int)$pdo->query('SELECT COUNT(*) FROM fc_prefactura_validacion_solicitud')->fetchColumn(),
            'archivos' => (int)$pdo->query('SELECT COUNT(*) FROM fc_prefactura_validacion_evidencia')->fetchColumn()];
        break;
    case 'devolver':
        $operaciones = new _prefactura_validacion($pdo, 2);
        $id = (int)$argv[3];
        $vigente = $operaciones->detalle($id);
        $devuelta = $operaciones->resolver($id, 'OPS', 'devolver', 'Aclaración pendiente de la medición',
            $vigente['solicitud']['revision'], $argv[4]);
        $resultado = ['estado' => $devuelta['solicitud']['estado']];
        break;
    case 'aprobaciones':
        $id = (int)$argv[3];
        $operaciones = new _prefactura_validacion($pdo, 2);
        $contabilidad = new _prefactura_validacion($pdo, 3);
        $inicial = $contabilidad->detalle($id);
        $segundoPudoAprobarAntes = $inicial['etapas'][1]['puede_aprobar'];
        $primero = $operaciones->resolver($id, 'OPS', 'aprobar', 'Evidencia revisada',
            $inicial['solicitud']['revision'], $argv[4]);
        $despues = $contabilidad->detalle($id);
        $segundo = $contabilidad->resolver($id, 'CONT', 'aprobar', 'Volumen revisado',
            $primero['solicitud']['revision'], $argv[4]);
        $resultado = ['contabilidad_antes' => $segundoPudoAprobarAntes,
            'contabilidad_despues' => $despues['etapas'][1]['puede_aprobar'],
            'estado' => $segundo['solicitud']['estado']];
        break;
    default:
        throw new InvalidArgumentException('Diagnóstico desconocido.');
}
echo json_encode($resultado, JSON_THROW_ON_ERROR);
