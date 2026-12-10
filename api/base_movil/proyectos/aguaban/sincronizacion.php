<?php
namespace base_movil\v1\proyectos\aguaban;

use base_movil\v1\src\app_sesion;
use gamboamartin\errores\errores;
use gamboamartin\facturacion\models\aguaban_lectura;
use gamboamartin\facturacion\models\aguaban_lectura_evidencia;
use PDO;
use RuntimeException;
use gamboamartin\facturacion\models\_aguaban_ruta_acceso;
use Throwable;

/**
 * Servicio de sincronización en lote de lecturas de campo y sus evidencias
 * para el proyecto Aguaban.
 *
 * - Exige HTTP POST y sesión JWT válida (app_sesion::valida_token).
 * - Propaga el usuario autenticado para auditoría en los modelos del framework.
 * - Garantiza idempotencia por UUID en aguaban_lectura y aguaban_lectura_evidencia
 *   dentro de una transacción PDO atómica.
 */
class sincronizacion
{
    private const LARGO_MAX_IP = 45;
    private const METODO_CAPTURA_DEFAULT = 'movil';

    private PDO $link;
    private errores $errores;
    private app_sesion $sesion;
    private ?bool $administrador_sincronizacion = null;
    private ?array $columnas_toma_cache = null;

    public function __construct(PDO $link, ?errores $errores = null, ?app_sesion $sesion = null)
    {
        $this->link = $link;
        $this->errores = $errores ?? new errores();
        $this->sesion = $sesion ?? new app_sesion($this->link);
    }

    /**
     * Recibe un lote JSON { lecturas: [...] }, valida cada lectura y sus evidencias,
     * inserta de forma idempotente por UUID y retorna los IDs procesados.
     */
    public function aguaban_sincroniza_lecturas(): array
    {
        if (isset($_SERVER['REQUEST_METHOD']) && strtoupper((string)$_SERVER['REQUEST_METHOD']) !== 'POST') {
            return $this->error_http(405, 'Método HTTP no permitido; se requiere POST');
        }

        $claims = $this->sesion->valida_token();
        if (isset($claims['error'])) {
            errores::$error = false;
            return $this->error_http(401, 'Sesión no válida o expirada');
        }

        $usuario_id = (int)($claims['sub'] ?? 0);
        if ($usuario_id <= 0) {
            return $this->error_http(401, 'Sesión no válida o expirada');
        }
        $this->sesion->usuario_para_modelos(usuario_id: $usuario_id);
        // La auditoría del lote pertenece al JWT, no a una sesión PHP previa.
        $_SESSION['usuario_id'] = $usuario_id;

        $raw_input = file_get_contents('php://input');
        $body = json_decode((string)$raw_input, true);
        if (!is_array($body)) {
            return $this->error_http(400, 'Error el body debe ser un objeto JSON');
        }

        $lecturas = $body['lecturas'] ?? null;
        if (!is_array($lecturas) || $lecturas === array()) {
            return $this->error_http(400, 'Error el payload debe contener un arreglo "lecturas" no vacio');
        }

        $fecha_sincronizacion = date('Y-m-d H:i:s');
        $ip_sincronizacion = $this->obten_ip_cliente();

        try {
            if (!$this->link->beginTransaction()) {
                return $this->error_http(500, 'Error al iniciar la transacción en base de datos');
            }

            $this->administrador_sincronizacion = null;
            $this->columnas_toma_cache = null;
            $modelo_lectura = new aguaban_lectura(link: $this->link);
            if (errores::$error) {
                return $this->rollback_error(500, 'Error al inicializar aguaban_lectura');
            }

            $modelo_evidencia = new aguaban_lectura_evidencia(link: $this->link);
            if (errores::$error) {
                return $this->rollback_error(500, 'Error al inicializar aguaban_lectura_evidencia');
            }

            $procesadas = array();
            foreach ($lecturas as $indice => $item) {
                if (!is_array($item)) {
                    $this->revierte_transaccion();
                    return $this->error_http(400, "Error la lectura en la posición $indice debe ser un objeto");
                }

                $resultado_lectura = $this->procesa_lectura(
                    item: $item,
                    usuario_id: $usuario_id,
                    fecha_sincronizacion: $fecha_sincronizacion,
                    ip_sincronizacion: $ip_sincronizacion,
                    modelo_lectura: $modelo_lectura,
                    modelo_evidencia: $modelo_evidencia
                );
                if (isset($resultado_lectura['error'])) {
                    $this->revierte_transaccion();
                    errores::$error = false;
                    return $resultado_lectura;
                }

                $procesadas[] = $resultado_lectura;
            }

            if (!$this->link->commit()) {
                return $this->rollback_error(500, 'Error al confirmar la transacción en base de datos');
            }
        } catch (RuntimeException $e) {
            $this->revierte_transaccion();
            errores::$error = false;
            if (in_array($e->getCode(), [403, 404, 409], true)) {
                return $this->error_http($e->getCode(), $e->getMessage());
            }
            error_log('base_movil aguaban_sincroniza_lecturas: autorización no disponible');
            return $this->error_http(500, 'Error interno al sincronizar lecturas');
        } catch (Throwable $e) {
            $this->revierte_transaccion();
            errores::$error = false;
            $detalle = $e->getMessage();
            error_log('base_movil aguaban_sincroniza_lecturas: ' . $detalle . ' en ' . $e->getFile() . ':' . $e->getLine());
            return $this->error_http(500, 'Error interno al sincronizar lecturas: ' . $detalle, array('detalle' => $detalle));
        }

        return array(
            'exito' => true,
            'fecha_sincronizacion' => $fecha_sincronizacion,
            'registros_procesados' => count($procesadas),
            'lecturas' => $procesadas,
        );
    }

    private function procesa_lectura(
        array $item,
        int $usuario_id,
        string $fecha_sincronizacion,
        string $ip_sincronizacion,
        aguaban_lectura $modelo_lectura,
        aguaban_lectura_evidencia $modelo_evidencia
    ): array {
        $resolucion = $this->resuelve_toma_item($item, $usuario_id);
        if (isset($resolucion['error'])) {
            return $resolucion;
        }
        $item = $resolucion['item'];

        $validacion = $this->valida_lectura($item);
        if (isset($validacion['error'])) {
            return $validacion;
        }

        $administrador = $this->autoriza_toma($usuario_id, $validacion['aguaban_toma_id']);
        $uuid = $validacion['uuid'];
        $existente = $this->busca_lectura_por_uuid($modelo_lectura, $uuid);
        if (isset($existente['error'])) {
            return $existente;
        }

        $lectura_id = $existente['id'];
        $duplicada = $lectura_id > 0;
        if ($duplicada && ((int)$existente['aguaban_toma_id'] !== $validacion['aguaban_toma_id']
            || (!$administrador && (int)$existente['adm_usuario_id'] !== $usuario_id))) {
            return $this->error_http(409, 'El UUID de lectura ya pertenece a otro registro.');
        }

        if (!$duplicada) {
            $modelo_lectura->registro = $this->construye_registro_lectura(
                item: $item,
                validado: $validacion,
                usuario_id: $usuario_id,
                fecha_sincronizacion: $fecha_sincronizacion,
                ip_sincronizacion: $ip_sincronizacion,
                campos_tabla: $modelo_lectura->campos_tabla
            );

            $r_alta = $modelo_lectura->alta_bd();
            if (errores::$error || !is_object($r_alta)) {
                $detalle = $this->extrae_detalle_error_modelo($r_alta);
                error_log('base_movil aguaban_lectura alta_bd: ' . $detalle);
                return $this->error_http(
                    500,
                    'Error al registrar lectura en base de datos: ' . $detalle,
                    array('detalle' => $detalle)
                );
            }

            $lectura_id = (int)($r_alta->registro_id ?? 0);
            if ($lectura_id <= 0) {
                return $this->error_http(500, 'Error al obtener el identificador de la lectura registrada');
            }
        }

        $evidencias_procesadas = $this->procesa_evidencias_lectura(
            item: $item,
            lectura_id: $lectura_id,
            lectura_uuid: $uuid,
            modelo_evidencia: $modelo_evidencia
        );
        if (isset($evidencias_procesadas['error'])) {
            return $evidencias_procesadas;
        }

        return array(
            'uuid' => $uuid,
            'aguaban_lectura_id' => $lectura_id,
            'duplicada' => $duplicada,
            'evidencias' => $evidencias_procesadas,
        );
    }

    private function valida_lectura(array $item): array
    {
        $uuid = trim((string)($item['uuid'] ?? ''));
        if ($uuid === '' || !is_string($item['uuid'] ?? null)) {
            return $this->error_http(400, 'Error cada lectura debe tener un "uuid" valido');
        }

        $aguaban_toma_id = filter_var($item['aguaban_toma_id'] ?? null, FILTER_VALIDATE_INT);
        if ($aguaban_toma_id === false || $aguaban_toma_id <= 0) {
            return $this->error_http(400, 'Error cada lectura debe tener un "aguaban_toma_id" entero positivo');
        }

        if (!isset($item['lectura_actual']) || is_bool($item['lectura_actual']) || !is_numeric($item['lectura_actual'])) {
            return $this->error_http(400, 'Error cada lectura debe tener "lectura_actual" numerico');
        }
        $lectura_actual = (float)$item['lectura_actual'];
        if ($lectura_actual < 0) {
            return $this->error_http(400, 'Error "lectura_actual" no puede ser negativo');
        }

        $fecha_lectura_campo = trim((string)($item['fecha_lectura_campo'] ?? ''));
        if ($fecha_lectura_campo === '' || !is_string($item['fecha_lectura_campo'] ?? null)) {
            return $this->error_http(400, 'Error cada lectura debe tener "fecha_lectura_campo"');
        }

        $timestamp = strtotime($fecha_lectura_campo);
        if ($timestamp === false) {
            return $this->error_http(400, 'Error "fecha_lectura_campo" no tiene un formato de fecha valido');
        }

        $fecha_normalizada = date('Y-m-d H:i:s', $timestamp);

        return array(
            'uuid' => $uuid,
            'aguaban_toma_id' => (int)$aguaban_toma_id,
            'lectura_actual' => $lectura_actual,
            'fecha_lectura_campo' => $fecha_normalizada,
            'timestamp' => $timestamp,
        );
    }

    /** Los bloqueos se conservan hasta confirmar o revertir el lote. */
    private function autoriza_toma(int $usuario_id, int $toma_id): bool
    {
        $es_administrador = $this->verifica_actor_y_administrador($usuario_id);

        // Cualquier operador activo puede capturar en una toma de cualquier ruta activa.
        $filas = $this->consulta_actual("SELECT t.id FROM aguaban_toma t
            INNER JOIN aguaban_ruta r ON r.id=t.aguaban_ruta_id
            WHERE t.id=? AND t.status='activo' AND r.status='activo' LOCK IN SHARE MODE", [$toma_id]);

        if (count($filas) !== 1) {
            throw new RuntimeException('La toma no existe o no pertenece a una ruta activa.', 404);
        }

        return $es_administrador;
    }

    /**
     * Valida que el actor tenga cuenta y grupo activos dentro de una transacción
     * abierta y determina si cuenta con permiso administrativo vigente.
     */
    private function verifica_actor_y_administrador(int $usuario_id): bool
    {
        if (!$this->link->inTransaction()) {
            throw new RuntimeException('La autorización requiere una transacción.');
        }

        if ($this->administrador_sincronizacion !== null) {
            return $this->administrador_sincronizacion;
        }

        $actor = $this->consulta_actual("SELECT u.id FROM adm_usuario u
            INNER JOIN adm_grupo g ON g.id=u.adm_grupo_id
            WHERE u.id=? AND u.status='activo' AND g.status='activo' LOCK IN SHARE MODE", [$usuario_id]);

        if (count($actor) === 0) {
            throw new RuntimeException('No tienes permiso para sincronizar lecturas.', 403);
        }

        $actual = $this->consulta_actual("SELECT ag.id FROM adm_usuario u
            INNER JOIN adm_grupo g ON g.id=u.adm_grupo_id
            INNER JOIN adm_accion_grupo ag ON ag.adm_grupo_id=g.id
            INNER JOIN adm_accion a ON a.id=ag.adm_accion_id
            INNER JOIN adm_seccion s ON s.id=a.adm_seccion_id
            WHERE u.id=? AND u.status='activo' AND g.status='activo'
              AND g.codigo='PA' AND g.descripcion='Administrador Sistema'
              AND ag.status='activo' AND a.status='activo' AND s.status='activo'
              AND s.descripcion='aguaban_ruta' AND a.descripcion='modifica_bd' LOCK IN SHARE MODE", [$usuario_id]);

        $this->administrador_sincronizacion = $actual !== []
            && (new _aguaban_ruta_acceso($this->link, $usuario_id))->puede('modifica_bd');

        return $this->administrador_sincronizacion;
    }

    /**
     * Resuelve aguaban_toma_id a partir de codigo_toma y/o numero_serie_medidor.
     * Si no existe una toma activa en MySQL, registra una toma de contingencia.
     */
    private function resuelve_toma_item(array $item, int $usuario_id): array
    {
        $codigo_toma = $this->extrae_texto_no_vacio($item, 'codigo_toma');
        $numero_serie_medidor = $this->extrae_texto_no_vacio($item, 'numero_serie_medidor');

        if ($codigo_toma === '' && $numero_serie_medidor === '') {
            return array('item' => $item);
        }

        $this->verifica_actor_y_administrador($usuario_id);
        $toma_id = $this->busca_toma_activa_por_codigo_o_serie($codigo_toma, $numero_serie_medidor);
        if ($toma_id > 0) {
            $item['aguaban_toma_id'] = $toma_id;
            return array('item' => $item);
        }

        $toma_contingencia = $this->inserta_toma_contingencia(
            item: $item,
            usuario_id: $usuario_id,
            codigo_toma: $codigo_toma,
            numero_serie_medidor: $numero_serie_medidor
        );
        if (isset($toma_contingencia['error'])) {
            return $toma_contingencia;
        }

        $item['aguaban_toma_id'] = (int)$toma_contingencia['id'];
        return array('item' => $item);
    }

    private function extrae_texto_no_vacio(array $item, string $clave): string
    {
        if (!isset($item[$clave]) || is_bool($item[$clave]) || !is_scalar($item[$clave])) {
            return '';
        }

        return trim((string)$item[$clave]);
    }

    /**
     * Obtiene metadatos de columnas de aguaban_toma para compatibilidad de esquema.
     *
     * @return array<string, array{null: string, default: mixed, extra: string}>
     */
    private function columnas_tabla_toma(): array
    {
        if ($this->columnas_toma_cache !== null) {
            return $this->columnas_toma_cache;
        }

        $columnas = array();
        try {
            $stmt = $this->link->query('SHOW COLUMNS FROM aguaban_toma');
            if ($stmt !== false) {
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $col) {
                    $nombre = (string)($col['Field'] ?? '');
                    if ($nombre !== '') {
                        $columnas[$nombre] = array(
                            'type' => strtolower((string)($col['Type'] ?? '')),
                            'null' => strtoupper((string)($col['Null'] ?? 'YES')),
                            'default' => $col['Default'] ?? null,
                            'extra' => strtolower((string)($col['Extra'] ?? '')),
                        );
                    }
                }
            }
        } catch (Throwable) {
            $columnas = array();
        }

        $this->columnas_toma_cache = $columnas;
        return $this->columnas_toma_cache;
    }

    private function busca_toma_activa_por_codigo_o_serie(string $codigo_toma, string $numero_serie_medidor): int
    {
        $columnas = $this->columnas_tabla_toma();
        $tiene_col_serie = $columnas === array() || isset($columnas['numero_serie_medidor']);
        $tiene_col_medidor_id = isset($columnas['aguaban_medidor_id']);

        $terminos = array();
        if ($codigo_toma !== '') {
            $terminos[] = $codigo_toma;
        }
        if ($numero_serie_medidor !== '' && $numero_serie_medidor !== $codigo_toma) {
            $terminos[] = $numero_serie_medidor;
        }

        if ($terminos === array()) {
            return 0;
        }

        $join = '';
        if ($tiene_col_medidor_id) {
            $join = " LEFT JOIN aguaban_medidor m ON m.id=t.aguaban_medidor_id AND m.status='activo'";
        }

        $condiciones = array();
        $valores = array();
        foreach ($terminos as $termino) {
            $sub = array('t.codigo_toma=?');
            $valores[] = $termino;
            if ($tiene_col_serie) {
                $sub[] = 't.numero_serie_medidor=?';
                $valores[] = $termino;
            }
            if ($tiene_col_medidor_id) {
                $sub[] = 'm.numero_serie=?';
                $valores[] = $termino;
            }
            $condiciones[] = '(' . implode(' OR ', $sub) . ')';
        }

        $orden = array();
        if ($codigo_toma !== '') {
            $orden[] = '(t.codigo_toma=?) DESC';
            $valores[] = $codigo_toma;
        }
        if ($numero_serie_medidor !== '' && $tiene_col_serie) {
            $orden[] = '(t.numero_serie_medidor=?) DESC';
            $valores[] = $numero_serie_medidor;
        }
        if ($numero_serie_medidor !== '' && $tiene_col_medidor_id) {
            $orden[] = '(m.numero_serie=?) DESC';
            $valores[] = $numero_serie_medidor;
        }
        $orden[] = 't.id ASC';

        $sql = "SELECT t.id FROM aguaban_toma t{$join} WHERE t.status='activo' AND ("
            . implode(' OR ', $condiciones)
            . ') ORDER BY ' . implode(', ', $orden) . ' LIMIT 1 LOCK IN SHARE MODE';

        $filas = $this->consulta_actual($sql, $valores);
        if (count($filas) === 0) {
            return 0;
        }

        return (int)($filas[0]['id'] ?? 0);
    }

    /** La captura entre rutas está permitida; la asociación de una toma nueva debe ser inequívoca. */
    private function resuelve_ruta_contingencia(int $usuario_id, array $item): array
    {
        if (array_key_exists('aguaban_ruta_id', $item)) {
            $ruta_id = $item['aguaban_ruta_id'];
            if ((!is_int($ruta_id) && !is_string($ruta_id))
                || !preg_match('/^[1-9][0-9]*$/D', (string)$ruta_id)
                || filter_var($ruta_id, FILTER_VALIDATE_INT) === false) {
                return $this->error_http(400, 'La ruta de la toma de contingencia debe ser un identificador entero positivo');
            }

            $rutas = $this->consulta_actual(
                "SELECT r.id FROM aguaban_ruta r WHERE r.id=? AND r.status='activo' LOCK IN SHARE MODE",
                [(int)$ruta_id]
            );
            if (count($rutas) !== 1) {
                return $this->error_http(404, 'La ruta seleccionada no existe o está inactiva');
            }

            return array('id' => (int)$rutas[0]['id']);
        }

        $asignadas = $this->consulta_actual(
            "SELECT r.id FROM aguaban_ruta r WHERE r.adm_usuario_id=? AND r.status='activo' ORDER BY r.id ASC LIMIT 2 LOCK IN SHARE MODE",
            [$usuario_id]
        );
        if (count($asignadas) === 1 && (int)($asignadas[0]['id'] ?? 0) > 0) {
            return array('id' => (int)$asignadas[0]['id']);
        }

        return $this->error_http(400, 'Selecciona una ruta activa para registrar la toma de contingencia');
    }

    private function resuelve_cliente_contingencia(): array
    {
        $clientes = $this->consulta_actual(
            "SELECT c.id FROM com_cliente c WHERE c.status='activo' ORDER BY c.id ASC LIMIT 1 LOCK IN SHARE MODE",
            []
        );
        if (count($clientes) > 0 && (int)($clientes[0]['id'] ?? 0) > 0) {
            return array('id' => (int)$clientes[0]['id']);
        }

        return $this->error_http(500, 'No existe un cliente activo por defecto para registrar la toma');
    }

    private function inserta_toma_contingencia(
        array $item,
        int $usuario_id,
        string $codigo_toma,
        string $numero_serie_medidor
    ): array {
        $ruta = $this->resuelve_ruta_contingencia($usuario_id, $item);
        if (isset($ruta['error'])) {
            return $ruta;
        }

        $cliente = $this->resuelve_cliente_contingencia();
        if (isset($cliente['error'])) {
            return $cliente;
        }

        $codigo_final = $codigo_toma !== '' ? $codigo_toma : $numero_serie_medidor;

        $previas = $this->consulta_actual(
            'SELECT id, status FROM aguaban_toma WHERE codigo_toma=? LIMIT 1 LOCK IN SHARE MODE',
            [$codigo_final]
        );
        if (count($previas) > 0) {
            return $this->error_http(409, 'La toma existe con estado no activo y no puede sincronizarse');
        }

        $direccion = $this->extrae_texto_no_vacio($item, 'direccion_servicio');
        if ($direccion === '') {
            $direccion = $this->extrae_texto_no_vacio($item, 'direccion');
        }
        if ($direccion === '') {
            $direccion = 'PENDIENTE DE CAPTURA (CONTINGENCIA MOVIL)';
        }

        $datos = $this->construye_datos_toma_contingencia(
            codigo_final: $codigo_final,
            numero_serie_medidor: $numero_serie_medidor,
            cliente_id: (int)$cliente['id'],
            ruta_id: (int)$ruta['id'],
            direccion: $direccion,
            usuario_id: $usuario_id,
            item: $item
        );

        $columnas_sql = implode(', ', array_keys($datos));
        $marcadores = implode(', ', array_fill(0, count($datos), '?'));
        $sql = "INSERT INTO aguaban_toma ({$columnas_sql}) VALUES ({$marcadores})";

        try {
            $stmt = $this->link->prepare($sql);
            $ejecutado = $stmt && $stmt->execute(array_values($datos));
            if (!$ejecutado) {
                $info = $stmt ? $stmt->errorInfo() : $this->link->errorInfo();
                $detalle = trim((string)($info[2] ?? 'No se pudo ejecutar INSERT en aguaban_toma'));
                error_log('base_movil inserta_toma_contingencia: ' . $detalle);
                return $this->error_http(
                    500,
                    'Error al registrar toma de contingencia en base de datos: ' . $detalle,
                    array('detalle' => $detalle)
                );
            }
        } catch (Throwable $e) {
            $detalle = $e->getMessage();
            error_log('base_movil inserta_toma_contingencia: ' . $detalle);
            return $this->error_http(
                500,
                'Error al registrar toma de contingencia en base de datos: ' . $detalle,
                array('detalle' => $detalle)
            );
        }

        $toma_id = (int)$this->link->lastInsertId();
        if ($toma_id <= 0) {
            return $this->error_http(500, 'Error al obtener el identificador de la toma registrada');
        }

        return array('id' => $toma_id);
    }

    private function construye_datos_toma_contingencia(
        string $codigo_final,
        string $numero_serie_medidor,
        int $cliente_id,
        int $ruta_id,
        string $direccion,
        int $usuario_id,
        array $item
    ): array {
        $columnas = $this->columnas_tabla_toma();

        $candidatos = array(
            'codigo_toma' => $codigo_final,
            'numero_serie_medidor' => $numero_serie_medidor,
            'com_cliente_id' => $cliente_id,
            'aguaban_ruta_id' => $ruta_id,
            'direccion_servicio' => $direccion,
            'status' => 'activo',
            'usuario_alta_id' => $usuario_id,
            'usuario_update_id' => $usuario_id,
        );

        if ($columnas === array()) {
            return $candidatos;
        }

        if (isset($columnas['numero_serie_medidor'])
            && $numero_serie_medidor === ''
            && $columnas['numero_serie_medidor']['null'] === 'YES') {
            $candidatos['numero_serie_medidor'] = null;
        }

        $tipo_punto = $this->extrae_texto_no_vacio($item, 'tipo_punto');
        if ($tipo_punto === '') {
            $tipo_punto = $this->valor_enum_o_default($columnas['tipo_punto']['type'] ?? '', 'toma');
        }

        $cliente_nombre = $this->extrae_texto_no_vacio($item, 'cliente_nombre');
        if ($cliente_nombre === '') {
            $cliente_nombre = 'CONTINGENCIA MOVIL';
        }

        $secuencia_ruta = filter_var($item['secuencia_ruta'] ?? null, FILTER_VALIDATE_INT);
        if ($secuencia_ruta === false || $secuencia_ruta <= 0) {
            $secuencia_ruta = 1;
        }

        $extras = array(
            'codigo' => $codigo_final,
            'descripcion' => 'Toma contingencia ' . $codigo_final,
            'codigo_bis' => $codigo_final,
            'descripcion_select' => 'Toma contingencia ' . $codigo_final,
            'alias' => $codigo_final,
            'tipo_punto' => $tipo_punto,
            'cliente_nombre' => $cliente_nombre,
            'secuencia_ruta' => (int)$secuencia_ruta,
            'status_servicio' => $this->valor_enum_o_default($columnas['status_servicio']['type'] ?? '', 'activo'),
            'status_lectura' => $this->valor_enum_o_default($columnas['status_lectura']['type'] ?? '', 'pendiente'),
        );

        $medidor_id = filter_var($item['aguaban_medidor_id'] ?? $item['medidor_id'] ?? null, FILTER_VALIDATE_INT);
        if ($medidor_id !== false && $medidor_id > 0) {
            $extras['aguaban_medidor_id'] = (int)$medidor_id;
        }

        $todos = array_merge($candidatos, $extras);
        $datos = array();
        foreach ($todos as $columna => $valor) {
            if (isset($columnas[$columna])) {
                $datos[$columna] = $valor;
            }
        }

        foreach ($columnas as $columna => $meta) {
            if (isset($datos[$columna])) {
                continue;
            }
            if ($meta['null'] !== 'NO' || $meta['default'] !== null || str_contains($meta['extra'], 'auto_increment')) {
                continue;
            }
            $datos[$columna] = $this->valor_default_columna_obligatoria($columna, $meta['type'] ?? '');
        }

        return $datos;
    }

    private function valor_enum_o_default(string $type, string $preferido): string
    {
        if (!str_starts_with($type, 'enum(')) {
            return $preferido;
        }

        if (preg_match_all("/'((?:[^'\\\\]|\\\\.)*)'/", $type, $matches) < 1 || !isset($matches[1][0])) {
            return $preferido;
        }

        $opciones = array_map(
            static fn(string $op): string => stripcslashes($op),
            $matches[1]
        );
        if (in_array($preferido, $opciones, true)) {
            return $preferido;
        }

        return $opciones[0];
    }

    private function valor_default_columna_obligatoria(string $columna, string $type): mixed
    {
        if (str_starts_with($type, 'enum(')) {
            return $this->valor_enum_o_default($type, '');
        }
        if (str_contains($type, 'int')) {
            if (str_contains($columna, 'secuencia') || str_contains($columna, 'orden')) {
                return 1;
            }
            return 0;
        }
        if (str_contains($type, 'decimal') || str_contains($type, 'float') || str_contains($type, 'double')) {
            return 0;
        }
        if ($type === 'date') {
            return date('Y-m-d');
        }
        if (str_starts_with($type, 'datetime') || str_starts_with($type, 'timestamp')) {
            return date('Y-m-d H:i:s');
        }
        if ($type === 'time') {
            return date('H:i:s');
        }
        if (str_contains($type, 'json')) {
            return '{}';
        }
        if ($columna === 'status' || str_starts_with($columna, 'status_')) {
            return 'activo';
        }

        return '';
    }

    private function consulta_actual(string $sql, array $valores): array
    {
        $q = $this->link->prepare($sql);
        if (!$q || !$q->execute($valores)) throw new RuntimeException('No se pudo verificar la sincronización.');
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    private function busca_lectura_por_uuid(aguaban_lectura $modelo_lectura, string $uuid): array
    {
        $filas = $this->consulta_actual('SELECT id,aguaban_toma_id,adm_usuario_id FROM aguaban_lectura WHERE uuid=? LOCK IN SHARE MODE', [$uuid]);
        if (!$filas) return ['id'=>0];
        if (count($filas) !== 1 || (int)$filas[0]['id'] <= 0) return $this->error_http(500, 'Error al consultar lectura en base de datos');
        return $filas[0];
    }

    private function construye_registro_lectura(
        array $item,
        array $validado,
        int $usuario_id,
        string $fecha_sincronizacion,
        string $ip_sincronizacion,
        array $campos_tabla
    ): array {
        $timestamp = (int)$validado['timestamp'];

        $periodo_anio = filter_var($item['periodo_anio'] ?? null, FILTER_VALIDATE_INT);
        if ($periodo_anio === false || $periodo_anio <= 0) {
            $periodo_anio = (int)date('Y', $timestamp);
        }

        $periodo_mes = filter_var($item['periodo_mes'] ?? null, FILTER_VALIDATE_INT);
        if ($periodo_mes === false || $periodo_mes < 1 || $periodo_mes > 12) {
            $periodo_mes = (int)date('m', $timestamp);
        }

        $lectura_anterior = 0;
        if (isset($item['lectura_anterior']) && !is_bool($item['lectura_anterior']) && is_numeric($item['lectura_anterior'])) {
            $lectura_anterior = (float)$item['lectura_anterior'];
        }

        $metodo_captura = trim((string)($item['metodo_captura'] ?? ''));
        if ($metodo_captura === '') {
            $metodo_captura = self::METODO_CAPTURA_DEFAULT;
        }

        $turno = 'manana';
        if (isset($item['turno']) && strtolower(trim((string)$item['turno'])) === 'tarde') {
            $turno = 'tarde';
        }

        $registro = array(
            'uuid' => $validado['uuid'],
            'aguaban_toma_id' => $validado['aguaban_toma_id'],
            'adm_usuario_id' => $usuario_id,
            'periodo_anio' => (int)$periodo_anio,
            'periodo_mes' => (int)$periodo_mes,
            'turno' => $turno,
            'lectura_anterior' => $lectura_anterior,
            'lectura_actual' => $validado['lectura_actual'],
            'metodo_captura' => $metodo_captura,
            'fecha_lectura_campo' => $validado['fecha_lectura_campo'],
            'fecha_sincronizacion' => $fecha_sincronizacion,
            'ip_sincronizacion' => $ip_sincronizacion,
        );

        if (in_array('codigo', $campos_tabla, true)) {
            $registro['codigo'] = $validado['uuid'];
        }
        if (in_array('descripcion', $campos_tabla, true)) {
            $registro['descripcion'] = 'Lectura ' . $validado['uuid'];
        }

        $this->asigna_entero_positivo($registro, $campos_tabla, $item, array('aguaban_medidor_id', 'medidor_id'), array('aguaban_medidor_id'));
        $this->asigna_entero_positivo($registro, $campos_tabla, $item, array('aguaban_cat_anomalia_id', 'anomalia_id', 'cat_anomalia_id'), array('aguaban_cat_anomalia_id'));
        $this->asigna_flotante($registro, $campos_tabla, $item, array('consumo_m3', 'consumo_calculado', 'consumo', 'consumo_agua'), array('consumo_m3', 'consumo_calculado', 'consumo'));
        $this->asigna_flotante($registro, $campos_tabla, $item, array('consumo_facturado'), array('consumo_facturado'));
        $this->asigna_flotante($registro, $campos_tabla, $item, array('latitud', 'lat'), array('latitud'));
        $this->asigna_flotante($registro, $campos_tabla, $item, array('longitud', 'lng', 'lon'), array('longitud'));
        $this->asigna_flotante($registro, $campos_tabla, $item, array('precision_gps', 'exactitud_gps', 'gps_precision'), array('precision_gps', 'exactitud_gps'));
        $this->asigna_texto($registro, $campos_tabla, $item, array('observaciones', 'observacion', 'comentarios'), array('observaciones', 'comentarios'));
        $this->asigna_lectura_cliente($registro, $campos_tabla, $item);

        return $registro;
    }

    private function procesa_evidencias_lectura(
        array $item,
        int $lectura_id,
        string $lectura_uuid,
        aguaban_lectura_evidencia $modelo_evidencia
    ): array {
        if (!isset($item['evidencias'])) {
            return array();
        }

        if (!is_array($item['evidencias'])) {
            return $this->error_http(400, 'Error el campo "evidencias" debe ser un arreglo');
        }

        $procesadas = array();
        foreach ($item['evidencias'] as $evidencia) {
            if (!is_array($evidencia)) {
                return $this->error_http(400, 'Error cada elemento de "evidencias" debe ser un objeto');
            }

            $resultado = $this->procesa_evidencia(
                evidencia: $evidencia,
                lectura_id: $lectura_id,
                lectura_uuid: $lectura_uuid,
                modelo_evidencia: $modelo_evidencia
            );
            if (isset($resultado['error'])) {
                return $resultado;
            }

            $procesadas[] = $resultado;
        }

        return $procesadas;
    }

    private function procesa_evidencia(
        array $evidencia,
        int $lectura_id,
        string $lectura_uuid,
        aguaban_lectura_evidencia $modelo_evidencia
    ): array {
        $validacion = $this->valida_evidencia($evidencia);
        if (isset($validacion['error'])) {
            return $validacion;
        }

        $uuid = $validacion['uuid'];
        $existente = $this->busca_evidencia_por_uuid($modelo_evidencia, $uuid);
        if (isset($existente['error'])) {
            return $existente;
        }

        $evidencia_id = $existente['id'];
        $duplicada = $evidencia_id > 0;
        if ($duplicada && ((int)$existente['aguaban_lectura_id'] !== $lectura_id
            || strcasecmp((string)$existente['aguaban_lectura_uuid'], $lectura_uuid) !== 0)) {
            return $this->error_http(409, 'El UUID de evidencia ya pertenece a otra lectura.');
        }

        if (!$duplicada) {
            $registro = array(
                'uuid' => $uuid,
                'aguaban_lectura_id' => $lectura_id,
                'aguaban_lectura_uuid' => $lectura_uuid,
                'tipo_evidencia' => $validacion['tipo_evidencia'],
                'sha256_hash' => $validacion['sha256_hash'],
                'ruta_almacenamiento' => $validacion['ruta_almacenamiento'],
                'tamano_bytes' => $validacion['tamano_bytes'],
                'mimetype' => $validacion['mimetype'],
            );

            $fecha_captura_raw = $evidencia['fecha_captura'] ?? null;
            if (is_string($fecha_captura_raw) && trim($fecha_captura_raw) !== '') {
                $ts_captura = strtotime(trim($fecha_captura_raw));
                if ($ts_captura !== false) {
                    $evidencia['fecha_captura'] = date('Y-m-d H:i:s', $ts_captura);
                }
            }

            if (in_array('codigo', $modelo_evidencia->campos_tabla, true)) {
                $registro['codigo'] = $uuid;
            }
            if (in_array('descripcion', $modelo_evidencia->campos_tabla, true)) {
                $registro['descripcion'] = 'Evidencia ' . $uuid;
            }

            $this->asigna_texto($registro, $modelo_evidencia->campos_tabla, $evidencia, array('nombre_original'), array('nombre_original'));
            $this->asigna_texto($registro, $modelo_evidencia->campos_tabla, $evidencia, array('fecha_captura'), array('fecha_captura'));
            $this->asigna_texto($registro, $modelo_evidencia->campos_tabla, $evidencia, array('observaciones', 'observacion'), array('observaciones'));
            $this->asigna_json_opcional($registro, $modelo_evidencia->campos_tabla, $evidencia, array('metadatos', 'metadata'), array('metadatos'));

            $modelo_evidencia->registro = $registro;
            $r_alta = $modelo_evidencia->alta_bd();
            if (errores::$error || !is_object($r_alta)) {
                $detalle = $this->extrae_detalle_error_modelo($r_alta);
                error_log('base_movil aguaban_lectura_evidencia alta_bd: ' . $detalle);
                return $this->error_http(
                    500,
                    'Error al registrar evidencia en base de datos: ' . $detalle,
                    array('detalle' => $detalle)
                );
            }

            $evidencia_id = (int)($r_alta->registro_id ?? 0);
            if ($evidencia_id <= 0) {
                return $this->error_http(500, 'Error al obtener el identificador de la evidencia registrada');
            }
        }

        return array(
            'uuid' => $uuid,
            'aguaban_lectura_evidencia_id' => $evidencia_id,
            'duplicada' => $duplicada,
        );
    }

    private function valida_evidencia(array $evidencia): array
    {
        $uuid = trim((string)($evidencia['uuid'] ?? ''));
        if ($uuid === '' || !is_string($evidencia['uuid'] ?? null)) {
            return $this->error_http(400, 'Error cada evidencia debe tener un "uuid" valido');
        }

        $tipo_evidencia = trim((string)($evidencia['tipo_evidencia'] ?? ''));
        if ($tipo_evidencia === '' || !is_string($evidencia['tipo_evidencia'] ?? null)) {
            return $this->error_http(400, 'Error cada evidencia debe tener "tipo_evidencia"');
        }

        $binario = $this->decodifica_evidencia_base64($evidencia);

        $ruta_raw = $evidencia['ruta_almacenamiento'] ?? $evidencia['ruta_relativa'] ?? null;
        $ruta_almacenamiento = is_string($ruta_raw) ? trim($ruta_raw) : '';
        if ($ruta_almacenamiento === '' && $binario !== null) {
            $ruta_almacenamiento = 'offline/' . $uuid;
        }
        if ($ruta_almacenamiento === '') {
            return $this->error_http(400, 'Error cada evidencia debe tener "ruta_almacenamiento"');
        }

        $sha256_hash = $this->resuelve_sha256_evidencia($evidencia, $uuid, $ruta_almacenamiento, $binario);
        if ($sha256_hash === '') {
            return $this->error_http(400, 'Error cada evidencia debe tener un "sha256_hash" SHA-256 valido');
        }

        $tamano_bytes = $this->resuelve_tamano_evidencia($evidencia, $binario);
        if ($tamano_bytes === null) {
            return $this->error_http(400, 'Error cada evidencia debe tener "tamano_bytes" entero mayor o igual a cero');
        }

        $mimetype = trim((string)($evidencia['mimetype'] ?? ''));
        if ($mimetype === '' || !is_string($evidencia['mimetype'] ?? null)) {
            return $this->error_http(400, 'Error cada evidencia debe tener "mimetype"');
        }

        return array(
            'uuid' => $uuid,
            'tipo_evidencia' => $tipo_evidencia,
            'sha256_hash' => $sha256_hash,
            'ruta_almacenamiento' => $ruta_almacenamiento,
            'tamano_bytes' => $tamano_bytes,
            'mimetype' => $mimetype,
        );
    }

    private function decodifica_evidencia_base64(array $evidencia): ?string
    {
        $contenido = $evidencia['contenido_base64'] ?? $evidencia['base64'] ?? null;
        if (!is_string($contenido)) {
            return null;
        }

        $limpio = trim($contenido);
        if ($limpio === '') {
            return null;
        }

        if (preg_match('/^data:[^;]+;base64,(.+)$/is', $limpio, $coincidencias) === 1) {
            $limpio = trim($coincidencias[1]);
        }

        $decodificado = base64_decode($limpio, true);
        if (!is_string($decodificado)) {
            return null;
        }

        return $decodificado;
    }

    private function resuelve_sha256_evidencia(
        array $evidencia,
        string $uuid,
        string $ruta_almacenamiento,
        ?string $binario
    ): string {
        $sha256_raw = $evidencia['sha256_hash'] ?? null;
        if ($sha256_raw !== null && !is_string($sha256_raw)) {
            return '';
        }

        $sha256_hash = is_string($sha256_raw) ? strtolower(trim($sha256_raw)) : '';
        if ($sha256_hash !== '') {
            if (preg_match('/^[a-f0-9]{64}$/', $sha256_hash) !== 1) {
                return '';
            }
            return $sha256_hash;
        }

        if ($binario !== null) {
            return hash('sha256', $binario);
        }

        return hash('sha256', $uuid . '|' . $ruta_almacenamiento);
    }

    private function resuelve_tamano_evidencia(array $evidencia, ?string $binario): ?int
    {
        if (!array_key_exists('tamano_bytes', $evidencia) || $evidencia['tamano_bytes'] === null || $evidencia['tamano_bytes'] === '') {
            if ($binario !== null) {
                return strlen($binario);
            }
            return 0;
        }

        $tamano_bytes = filter_var($evidencia['tamano_bytes'], FILTER_VALIDATE_INT);
        if ($tamano_bytes === false || $tamano_bytes < 0) {
            return null;
        }

        if ($tamano_bytes === 0 && $binario !== null) {
            return strlen($binario);
        }

        return (int)$tamano_bytes;
    }

    private function busca_evidencia_por_uuid(aguaban_lectura_evidencia $modelo_evidencia, string $uuid): array
    {
        $filas = $this->consulta_actual('SELECT id,aguaban_lectura_id,aguaban_lectura_uuid FROM aguaban_lectura_evidencia WHERE uuid=? LOCK IN SHARE MODE', [$uuid]);
        if (!$filas) return ['id'=>0];
        if (count($filas) !== 1 || (int)$filas[0]['id'] <= 0) return $this->error_http(500, 'Error al consultar evidencia en base de datos');
        return $filas[0];
    }

    private function asigna_entero_positivo(
        array &$registro,
        array $campos_tabla,
        array $item,
        array $claves_origen,
        array $columnas_destino
    ): void {
        $valor = $this->obten_valor_origen($item, $claves_origen);
        if ($valor === null) {
            return;
        }

        $entero = filter_var($valor, FILTER_VALIDATE_INT);
        if ($entero === false || $entero <= 0) {
            return;
        }

        $destino = $this->resuelve_columna_destino($campos_tabla, $columnas_destino);
        if ($destino === null) {
            return;
        }

        $registro[$destino] = (int)$entero;
    }

    private function asigna_flotante(
        array &$registro,
        array $campos_tabla,
        array $item,
        array $claves_origen,
        array $columnas_destino
    ): void {
        $valor = $this->obten_valor_origen($item, $claves_origen);
        if ($valor === null || is_bool($valor) || !is_numeric($valor)) {
            return;
        }

        $destino = $this->resuelve_columna_destino($campos_tabla, $columnas_destino);
        if ($destino === null) {
            return;
        }

        $registro[$destino] = (float)$valor;
    }

    private function asigna_texto(
        array &$registro,
        array $campos_tabla,
        array $item,
        array $claves_origen,
        array $columnas_destino
    ): void {
        $valor = $this->obten_valor_origen($item, $claves_origen);
        if (!is_string($valor)) {
            return;
        }

        $limpio = trim($valor);
        if ($limpio === '') {
            return;
        }

        $destino = $this->resuelve_columna_destino($campos_tabla, $columnas_destino);
        if ($destino === null) {
            return;
        }

        $registro[$destino] = $limpio;
    }

    private function asigna_lectura_cliente(array &$registro, array $campos_tabla, array $item): void
    {
        $valor = $this->obten_valor_origen($item, array('lectura_cliente'));
        if ($valor === null || is_bool($valor) || !is_numeric($valor)) {
            return;
        }

        if (in_array('lectura_cliente', $campos_tabla, true)) {
            $registro['lectura_cliente'] = (float)$valor;
            return;
        }

        $destino_obs = $this->resuelve_columna_destino($campos_tabla, array('observaciones', 'comentarios'));
        if ($destino_obs === null) {
            return;
        }

        $etiqueta = 'Lectura cliente: ' . (float)$valor;
        $actual = trim((string)($registro[$destino_obs] ?? ''));
        if ($actual === '') {
            $registro[$destino_obs] = $etiqueta;
            return;
        }

        $registro[$destino_obs] = $actual . ' | ' . $etiqueta;
    }

    private function asigna_json_opcional(
        array &$registro,
        array $campos_tabla,
        array $item,
        array $claves_origen,
        array $columnas_destino
    ): void {
        $valor = $this->obten_valor_origen($item, $claves_origen);
        if ($valor === null) {
            return;
        }

        $destino = $this->resuelve_columna_destino($campos_tabla, $columnas_destino);
        if ($destino === null) {
            return;
        }

        if (is_string($valor)) {
            $limpio = trim($valor);
            if ($limpio !== '') {
                $registro[$destino] = $limpio;
            }
            return;
        }

        $json = json_encode($valor, JSON_UNESCAPED_UNICODE);
        if (is_string($json) && $json !== '') {
            $registro[$destino] = $json;
        }
    }

    private function obten_valor_origen(array $item, array $claves): mixed
    {
        foreach ($claves as $clave) {
            if (array_key_exists($clave, $item) && $item[$clave] !== null) {
                return $item[$clave];
            }
        }
        return null;
    }

    private function resuelve_columna_destino(array $campos_tabla, array $columnas_destino): ?string
    {
        if ($campos_tabla === array()) {
            return $columnas_destino[0] ?? null;
        }

        foreach ($columnas_destino as $columna) {
            if (in_array($columna, $campos_tabla, true)) {
                return $columna;
            }
        }

        return null;
    }

    private function obten_ip_cliente(): string
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        if (!is_string($ip)) {
            return '';
        }
        return substr(trim($ip), 0, self::LARGO_MAX_IP);
    }

    private function revierte_transaccion(): void
    {
        if ($this->link->inTransaction()) {
            $this->link->rollBack();
        }
    }

    private function rollback_error(int $http_code, string $mensaje): array
    {
        $this->revierte_transaccion();
        errores::$error = false;
        return $this->error_http($http_code, $mensaje);
    }

    private function extrae_detalle_error_modelo(mixed $resultado): string
    {
        $partes = array();
        $actual = $resultado;
        for ($nivel = 0; $nivel < 6; $nivel++) {
            if (!is_array($actual)) {
                break;
            }
            $texto = trim(strip_tags((string)($actual['mensaje_limpio'] ?? $actual['mensaje'] ?? '')));
            if ($texto !== '' && !in_array($texto, $partes, true)) {
                $partes[] = $texto;
            }
            if (isset($actual['sql']) && is_string($actual['sql']) && trim($actual['sql']) !== '') {
                $partes[] = 'SQL: ' . trim($actual['sql']);
            }
            if (isset($actual['data']) && is_string($actual['data']) && trim($actual['data']) !== '') {
                $partes[] = trim($actual['data']);
            }
            if (!isset($actual['data']) || !is_array($actual['data'])) {
                break;
            }
            $actual = $actual['data'];
        }

        if ($partes === array()) {
            return 'Error desconocido al ejecutar alta_bd';
        }

        return implode(' | ', $partes);
    }

    private function error_http(int $http_code, string $mensaje, array $data = array()): array
    {
        $error = $this->errores->error(mensaje: $mensaje, data: $data);
        $error['http_code'] = $http_code;
        if (isset($data['detalle']) && is_string($data['detalle']) && $data['detalle'] !== '') {
            $error['detalle'] = $data['detalle'];
        }
        return $error;
    }
}
