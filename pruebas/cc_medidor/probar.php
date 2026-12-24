<?php
declare(strict_types=1);

namespace config {
    final class database
    {
        public string $db_name = 'aguaban_qa';
    }

    final class generales
    {
        public string $path_base;

        public function __construct()
        {
            $this->path_base = dirname($_SERVER['argv'][1]) . '/';
        }
    }
}

namespace {
    use gamboamartin\errores\errores;
    use gamboamartin\facturacion\controllers\controlador_cc_medidor;
    use gamboamartin\facturacion\models\cc_medidor;
    use gamboamartin\system\html_controler;
    use gamboamartin\template_1\html;

    function exige(bool $ok, string $caso): void
    {
        if (!$ok || errores::$error) {
            throw new RuntimeException('Falló ' . $caso);
        }
    }

    function migrar(string $modo): array
    {
        global $pdo;
        return CcMedidorMigracion::ejecutar($pdo, 'aguaban_qa', $modo);
    }

    function rechaza_esquema(): bool
    {
        try {
            migrar('apply');
        } catch (RuntimeException $error) {
            return !$error instanceof PDOException;
        }
        return false;
    }

    function filas(): array
    {
        global $pdo;
        return $pdo->query('SELECT * FROM cc_medidor ORDER BY id')->fetchAll(PDO::FETCH_NUM);
    }

    function verifica_selector(PDO $pdo, int $tipo): void
    {
        // El laboratorio del modelo no necesita una sesión web ni el menú de administración.
        $clase = new ReflectionClass(controlador_cc_medidor::class);
        $controlador = $clase->newInstanceWithoutConstructor();
        $controlador->link = $pdo;
        $controlador->html = new html_controler(new html());
        $controlador->inputs = new stdClass();
        $clase->getMethod('selector_tipo')->invoke($controlador, [], $tipo, false, false);
        $dom = new DOMDocument();
        $dom->loadHTML($controlador->inputs->input_select_tipo_medidor, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $consulta = new DOMXPath($dom);
        $selector = '//select[@name="cc_tipo_medidor_id" and @required]';
        exige($consulta->query($selector . '/option[@selected and @value="' . $tipo . '"]')->length === 1,
            'tipo_actual_preseleccionado');
        exige($consulta->query($selector . '/option[@value="20"]')->length === 1, 'tipo_alternativo_disponible');
    }

    function verifica_crud(PDO $pdo): array
    {
        $modelo = new cc_medidor($pdo);
        $alta = $modelo->alta_registro(['descripcion' => 'Medidor de prueba', 'cc_tipo_medidor_id' => '10']);
        exige($alta instanceof stdClass && $alta->registro_id > 90, 'alta_nativa_con_tipo');
        $id = (int)$alta->registro_id;
        $lista = $modelo->get_data_lista(['cc_tipo_medidor.descripcion' => 'Analógico']);
        $detalle = $modelo->registro($id);
        exige((int)$lista['n_registros'] === 2 && (int)$detalle['cc_tipo_medidor_id'] === 10
            && $detalle['cc_tipo_medidor_descripcion'] === 'Analógico', 'lista_filtro_y_detalle_con_tipo');

        verifica_selector($pdo, (int)$detalle['cc_tipo_medidor_id']);
        $modelo->modifica_bd(['descripcion' => 'Medidor modificado', 'cc_tipo_medidor_id' => 20], $id);
        $detalle = $modelo->registro($id);
        exige($detalle['cc_medidor_descripcion'] === 'Medidor modificado'
            && $detalle['cc_tipo_medidor_descripcion'] === 'Digital', 'cambio_de_tipo_y_descripcion');
        $modelo->status('status', $id);
        exige($modelo->registro($id)['cc_medidor_status'] === 'inactivo', 'baja');
        $modelo->status('status', $id);
        exige($modelo->registro($id)['cc_medidor_status'] === 'activo', 'reactivacion');
        try {
            $pdo->exec('DELETE FROM cc_tipo_medidor WHERE id=20');
            throw new RuntimeException('La clave foránea permitió borrar un tipo utilizado.');
        } catch (PDOException $e) {
            exige((int)$e->errorInfo[1] === 1451, 'fk_restrictiva');
        }
        $modelo->elimina_bd($id);
        exige(count(filas()) === 1, 'eliminacion');
        return ['alta_nativa_con_tipo', 'lista_filtro_y_detalle_con_tipo', 'cambio_de_tipo_y_descripcion',
            'baja_y_reactivacion', 'fk_restrictiva_y_eliminacion'];
    }

    $socket = $argv[1] ?? '';
    if (!str_starts_with(basename(dirname($socket)), 'aguaban-punto-qa-') || !is_file(dirname($socket) . '/mysql.pid')
        || !file_exists($socket) || filetype($socket) !== 'socket') {
        throw new RuntimeException('La prueba requiere el socket efímero del ejecutor.');
    }

    $raiz = dirname(__DIR__, 2);
    require $raiz . '/vendor/autoload.php';
    require $raiz . '/tools/migrations/_cc_medidor.php';
    $_SESSION['usuario_id'] = 1;
    $pdo = new PDO('mysql:unix_socket=' . $socket . ';dbname=aguaban_qa;charset=utf8mb4', 'root', '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $pdo->exec(file_get_contents(__DIR__ . '/legado.sql'));
    $original = filas();
    $plan = migrar('plan');
    exige($plan['pendiente'] && !$plan['aplicado'] && filas() === $original, 'plan_legado_sin_escrituras');
    $aplica = migrar('apply');
    exige($aplica['aplicado'] && filas() === $original && $aplica['relacion'] === $plan['relacion'],
        'renombrado_conserva_filas_indice_y_fk');
    exige(!migrar('apply')['aplicado'] && !migrar('plan')['pendiente'], 'reaplicacion_sin_cambios');
    $casos = ['plan_legado_sin_escrituras', 'renombrado_conserva_filas_indice_y_fk', 'reaplicacion_sin_cambios'];
    array_push($casos, ...verifica_crud($pdo));

    exige(migrar('revert')['aplicado'] && filas() === $original && migrar('apply')['aplicado']
        && filas() === $original, 'reversion_y_reaplicacion_sin_perdida');
    $casos[] = 'reversion_y_reaplicacion_sin_perdida';
    $pdo->exec('ALTER TABLE cc_medidor ADD COLUMN tipo_medidor_id BIGINT NOT NULL DEFAULT 10');
    exige(rechaza_esquema(), 'ambiguedad_rechazada');
    $pdo->exec('ALTER TABLE cc_medidor MODIFY COLUMN tipo_medidor_id BIGINT NULL');
    exige(rechaza_esquema(), 'ambiguedad_con_columna_opcional');
    $casos[] = 'ambiguedad_rechazada';
    $pdo->exec('ALTER TABLE cc_medidor DROP COLUMN tipo_medidor_id, DROP FOREIGN KEY cc_medidor_ibfk_1');
    exige(rechaza_esquema(), 'sin_fk_rechazado');
    $casos[] = 'sin_fk_rechazado';
    $pdo->exec('DROP TABLE cc_medidor, cc_tipo_medidor');
    foreach (['cc_tipo_medidor', 'cc_medidor'] as $tabla) {
        $pdo->exec(file_get_contents($raiz . '/tools/migrations/applier/package/' . $tabla . '.sql'));
    }
    exige(!migrar('plan')['pendiente'] && !migrar('apply')['aplicado'], 'paquete_canonico_sin_cambios');
    $casos[] = 'paquete_canonico_sin_cambios';
    echo json_encode($casos, JSON_THROW_ON_ERROR);
}
