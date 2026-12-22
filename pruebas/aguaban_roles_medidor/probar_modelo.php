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
    use gamboamartin\facturacion\models\aguaban_medidor;
    use gamboamartin\facturacion\models\aguaban_punto_medicion;

    $socket = $argv[1] ?? '';
    if (!str_starts_with(basename(dirname($socket)), 'aguaban-punto-qa-') || !is_file(dirname($socket) . '/mysql.pid')
        || !file_exists($socket) || filetype($socket) !== 'socket') {
        throw new RuntimeException('La prueba de medidores requiere el socket efímero del ejecutor.');
    }

    $raiz = dirname(__DIR__, 2);
    require $argv[2] ?? $raiz . '/vendor/autoload.php';
    require_once $raiz . '/orm/aguaban_medidor.php';
    require_once $raiz . '/orm/aguaban_punto_medicion.php';

    function conecta(string $socket): PDO
    {
        return new PDO('mysql:unix_socket=' . $socket . ';dbname=aguaban_qa;charset=utf8mb4', 'root', '', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }

    function exige(mixed $esperado, mixed $real, string $descripcion): void
    {
        if ($esperado !== $real) {
            throw new RuntimeException($descripcion . ' ' . var_export(['esperado' => $esperado, 'real' => $real], true));
        }
    }

    function alta(string $serie, string $propietario, array $adicional = []): array|stdClass
    {
        global $pdo;

        return (new aguaban_medidor($pdo))->alta_registro([
            'numero_serie' => $serie,
            'marca' => 'Medidor ficticio',
            'propietario' => $propietario,
        ] + $adicional);
    }

    function cambio(int $id, array $registro): array|stdClass
    {
        global $pdo;

        return (new aguaban_medidor($pdo))->modifica_bd(registro: $registro, id: $id);
    }

    function exito(array|stdClass $resultado): int
    {
        if (errores::$error || !is_object($resultado)) {
            throw new RuntimeException('No se realizó la operación nativa: ' . var_export($resultado, true));
        }

        return (int)$resultado->registro_id;
    }

    function rechazo(array|stdClass $resultado, string $motivo): void
    {
        exige(true, errores::$error, 'La operación debió ser rechazada: ' . $motivo);
        $encontrado = false;
        while (is_array($resultado)) {
            if (str_contains($resultado['mensaje_limpio'] ?? '', $motivo)) {
                $encontrado = true;
                break;
            }
            $resultado = $resultado['data'] ?? $resultado[0] ?? [];
            if ($resultado === []) {
                break;
            }
        }
        errores::$error = false;
        exige(true, $encontrado, 'No se encontró el rechazo esperado: ' . $motivo);
    }

    function asignacion(int $id): array
    {
        global $pdo;

        $sentencia = $pdo->prepare('SELECT propietario, status, aguaban_punto_medicion_id FROM aguaban_medidor WHERE id = ?');
        $sentencia->execute([$id]);

        return $sentencia->fetch(PDO::FETCH_NUM);
    }

    function lectura(int $punto, int $medidor, string $uuid, string $valor): void
    {
        global $pdo;

        $sentencia = $pdo->prepare("INSERT INTO aguaban_lectura (uuid, aguaban_punto_medicion_id, aguaban_medidor_id,
            adm_usuario_id, periodo_anio, periodo_mes, turno, lectura_actual, fecha_programada, fecha_lectura_campo)
            VALUES (?, ?, ?, 1, 2026, 12, 'matutino', ?, '2026-12-01', '2026-12-01 08:00:00')");
        $sentencia->execute([$uuid, $punto, $medidor, $valor]);
    }

    function prueba_historial(int $control, int $contraste): void
    {
        global $pdo;

        lectura(901, $control, 'a0f00000-0000-4000-8000-000000000901', '121.000');
        lectura(901, $contraste, 'a0f00000-0000-4000-8000-000000000902', '116.000');
        rechazo(cambio($control, ['propietario' => 'cliente']), 'ya tiene lecturas');
        rechazo(cambio($control, ['propietario ' => 'cliente']), 'espacios en el nombre');
        exige(false, $pdo->inTransaction(), 'Una modificación rechazada no conserva una transacción propia.');
        exito(cambio($control, ['status' => ' Inactivo ']));
        $repuesto = exito(alta('MODELO-REPOSICION', 'aguaban', ['aguaban_punto_medicion_id' => 901]));
        exige(['aguaban', 'activo', 901], asignacion($repuesto), 'El nuevo control se puede instalar.');
        exige(['aguaban', 'inactivo', 901], asignacion($control), 'Se conserva el propietario del control anterior.');
        $capturas = $pdo->query('SELECT aguaban_medidor_id, lectura_actual FROM aguaban_lectura
            WHERE aguaban_punto_medicion_id = 901 ORDER BY uuid')->fetchAll(PDO::FETCH_NUM);
        exige([[$control, '121.000'], [$contraste, '116.000']], $capturas, 'Se conservan las dos lecturas del periodo.');
    }

    function prueba_indice_desde_modelo(string $socket): void
    {
        global $pdo;

        /** Simula una validación que conserva una vista anterior a la asignación competidora. */
        $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $pdo->beginTransaction();
        try {
            $pdo->query('SELECT COUNT(*) FROM aguaban_medidor')->fetchColumn();
            $competidor = conecta($socket);
            $competidor->exec("INSERT INTO aguaban_medidor (numero_serie, propietario, marca, aguaban_punto_medicion_id)
                VALUES ('MODELO-COMPETIDOR', 'aguaban', 'Medidor ficticio', 903)");
            rechazo(alta('MODELO-EN-CONFLICTO', 'aguaban', ['aguaban_punto_medicion_id' => 903]), 'medidor activo');
            exige(true, $pdo->inTransaction(), 'La transacción prestada queda bajo control del llamador.');
        } finally {
            $pdo->rollBack();
        }

        exige(1, $pdo->query('SELECT COUNT(*) FROM aguaban_medidor WHERE aguaban_punto_medicion_id = 903')->fetchColumn(),
            'El índice mantiene una sola asignación incluso tras la prevalidación concurrente.');
    }

    function prueba_puntos_disponibles(): void
    {
        global $pdo;

        $pdo->exec("UPDATE aguaban_punto_medicion SET status = 'inactivo' WHERE id IN (902, 903)");
        $modelo = new aguaban_punto_medicion($pdo);
        $lista_alta = array_column($modelo->puntos_disponibles(), 'status', 'id');
        $lista_edicion = array_column($modelo->puntos_disponibles(902), 'status', 'id');

        exige('activo', $lista_alta[901] ?? null, 'Se ofrecen los puntos activos.');
        exige(null, $lista_alta[902] ?? null, 'El alta excluye un punto inactivo.');
        exige('inactivo', $lista_edicion[902] ?? null, 'Editar conserva como opción el punto inactivo asociado.');
        exige(null, $lista_edicion[903] ?? null, 'Editar excluye los demás puntos inactivos.');
    }

    $pdo = conecta($socket);
    $_SESSION['usuario_id'] = 1;
    $pdo->exec("INSERT INTO aguaban_punto_medicion (id, codigo, descripcion, tipo_punto, com_cliente_id, aguaban_ruta_id)
        VALUES (901, 'ROL-901', 'Punto ficticio 901', 'toma', 1, 1), (902, 'ROL-902', 'Punto ficticio 902', 'toma', 1, 1),
        (903, 'ROL-903', 'Punto ficticio 903', 'toma', 1, 1)");

    $control = exito(alta('MODELO-CONTROL', ' Aguaban ', ['aguaban_punto_medicion_id' => '901']));
    $contraste = exito(alta('MODELO-CONTRASTE', 'cliente', ['aguaban_punto_medicion_id' => 901]));
    exige(['aguaban', 'activo', 901], asignacion($control), 'Se normaliza y guarda el control.');
    exige(['cliente', 'activo', 901], asignacion($contraste), 'El contraste puede coexistir en el mismo punto.');
    rechazo(alta('MODELO-DUPLICADO', 'cliente', ['aguaban_punto_medicion_id' => 901]), 'medidor activo');
    rechazo(alta('MODELO-INVALIDO', 'tercero'), 'propietario');

    $stock = exito(alta('MODELO-STOCK-OMITIDO', 'aguaban'));
    $stock_select = exito(alta('MODELO-STOCK-SELECT', 'aguaban', ['aguaban_punto_medicion_id' => '-1']));
    exige(['aguaban', 'activo', null], asignacion($stock), 'Se puede registrar un medidor de almacén.');
    exige(['aguaban', 'activo', null], asignacion($stock_select), 'La opción sin punto se guarda como NULL.');
    exito(cambio($stock_select, ['aguaban_punto_medicion_id' => '-1']));
    exito(cambio($stock_select, ['aguaban_punto_medicion_id' => '-1', 'marca' => 'Edición de almacén']));
    exige(['aguaban', 'activo', null], asignacion($stock_select), 'Editar un medidor almacenado conserva el punto vacío.');
    exige('Edición de almacén', $pdo->query("SELECT marca FROM aguaban_medidor WHERE numero_serie = 'MODELO-STOCK-SELECT'")
        ->fetchColumn(), 'La edición de almacén persiste otros campos.');
    rechazo(cambio($stock, ['aguaban_punto_medicion_id' => 901]), 'medidor activo');
    rechazo(cambio($stock, ['aguaban_punto_medicion_id' => false]), 'punto de medición válido');
    rechazo(cambio($stock, ['status' => 'suspendido']), 'activo o inactivo');
    exige(['aguaban', 'activo', null], asignacion($stock), 'Las modificaciones inválidas no reasignan ni desactivan.');
    exito(cambio($stock, ['aguaban_punto_medicion_id' => '902']));
    exige(['aguaban', 'activo', 902], asignacion($stock), 'Se asigna un medidor de almacén a un punto que tiene el rol libre.');
    exito(cambio($stock, ['aguaban_punto_medicion_id' => '']));
    exige(['aguaban', 'activo', null], asignacion($stock), 'Se desasigna el punto sin eliminar el medidor.');

    $inactivo = exito(alta('MODELO-INACTIVO', 'aguaban', ['aguaban_punto_medicion_id' => 901, 'status' => 'inactivo']));
    rechazo((new aguaban_medidor($pdo))->activa_bd(reactiva: true, registro_id: $inactivo), 'medidor activo');
    rechazo((new aguaban_medidor($pdo))->status(campo: 'status', registro_id: $inactivo), 'medidor activo');
    exige(['aguaban', 'inactivo', 901], asignacion($inactivo), 'Un conflicto no reactiva el medidor.');

    prueba_historial($control, $contraste);
    prueba_indice_desde_modelo($socket);
    prueba_puntos_disponibles();

    echo "PASS_AGUABAN_ROLES_MODELO altas, reasignaciones, reactivaciones, historial y concurrencia\n";
}
