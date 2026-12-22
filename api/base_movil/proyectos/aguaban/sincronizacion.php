<?php
namespace base_movil\v1\proyectos\aguaban;

use base_movil\v1\src\app_sesion;
use gamboamartin\errores\errores;
use gamboamartin\facturacion\models\aguaban_lectura;
use gamboamartin\facturacion\models\aguaban_lectura_evidencia;
use gamboamartin\facturacion\models\_aguaban_cierre;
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

    private PDO $link;
    private errores $errores;
    private app_sesion $sesion;
    private ?bool $administrador_sincronizacion = null;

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
        $resolucion = $this->resuelve_punto_medicion_item(
            $item,
            $usuario_id
        );

        if (isset($resolucion['error'])) {
            return $resolucion;
        }

        $item = $resolucion['item'];

        $validacion = $this->valida_lectura($item);

        if (isset($validacion['error'])) {
            return $validacion;
        }

        $punto_id = $validacion['aguaban_punto_medicion_id'];
        $medidor_id = $validacion['aguaban_medidor_id'];

        $administrador = $this->autoriza_punto_medicion(
            $usuario_id,
            $punto_id
        );

        if (
            $medidor_id !== null
            && !$this->valida_medidor_del_punto(
                $punto_id,
                $medidor_id
            )
        ) {
            return $this->error_http(
                409,
                'El medidor no pertenece al punto de medición o está inactivo.'
            );
        }

        $uuid = $validacion['uuid'];

        $existente = $this->busca_lectura_por_uuid(
            $modelo_lectura,
            $uuid
        );

        if (isset($existente['error'])) {
            return $existente;
        }

        $lectura_id = (int)$existente['id'];
        $duplicada = $lectura_id > 0;

        if ($duplicada) {
            $medidor_existente =
                $existente['aguaban_medidor_id'] !== null
                    ? (int)$existente['aguaban_medidor_id']
                    : null;

            if (
                (int)$existente['aguaban_punto_medicion_id'] !== $punto_id
                || $medidor_existente !== $medidor_id
                || $existente['fecha_programada'] !== $validacion['fecha_programada']
                || $existente['turno'] !== $validacion['turno']
                || (
                    !$administrador
                    && (int)$existente['adm_usuario_id'] !== $usuario_id
                )
            ) {
                return $this->error_http(
                    409,
                    'El UUID de lectura ya pertenece a otro registro.'
                );
            }
        }

        // Registrar la lectura únicamente cuando no existe.
        if (!$duplicada) {
            $this->exige_periodo_abierto($punto_id, $validacion['fecha_programada']);
            $modelo_lectura->registro =
                $this->construye_registro_lectura(
                    item: $item,
                    validado: $validacion,
                    usuario_id: $usuario_id,
                    fecha_sincronizacion: $fecha_sincronizacion,
                    ip_sincronizacion: $ip_sincronizacion,
                    campos_tabla: $modelo_lectura->campos_tabla
                );

            $r_alta = $modelo_lectura->alta_bd();

            if (errores::$error || !is_object($r_alta)) {
                $detalle = $this->extrae_detalle_error_modelo(
                    $r_alta
                );

                error_log(
                    'base_movil aguaban_lectura alta_bd: ' . $detalle
                );

                return $this->error_http(
                    500,
                    'Error al registrar lectura en base de datos.'
                );
            }

            $lectura_id = (int)($r_alta->registro_id ?? 0);

            if ($lectura_id <= 0) {
                return $this->error_http(
                    500,
                    'Error al obtener el identificador de la lectura registrada.'
                );
            }
        }

        // Procesar evidencias de una lectura existente o recién creada.
        $evidencias_procesadas = $this->procesa_evidencias_lectura(
            item: $item,
            lectura_id: $lectura_id,
            lectura_uuid: $uuid,
            modelo_evidencia: $modelo_evidencia,
            antes_de_guardar: fn() => $this->exige_periodo_abierto($punto_id, $validacion['fecha_programada'])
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
        $uuid = $item['uuid'] ?? null;

        if (!is_string($uuid) || !preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i',
            $uuid
        )) {
            return $this->error_http(
                400,
                'La lectura debe tener un UUID v4 válido.'
            );
        }

        $punto_id = $this->id_positivo($item['aguaban_punto_medicion_id'] ?? null);

        if ($punto_id === false) {
            return $this->error_http(
                400,
                'El identificador del punto de medición no es válido.'
            );
        }

        $medidor_id = null;

        if (isset($item['aguaban_medidor_id'])) {
            $medidor_id = $this->id_positivo($item['aguaban_medidor_id']);

            if ($medidor_id === false) {
                return $this->error_http(
                    400,
                    'El identificador del medidor no es válido.'
                );
            }
        }

        $anomalia_id = null;

        if (isset($item['aguaban_cat_anomalia_id'])) {
            $anomalia_id = $this->id_positivo($item['aguaban_cat_anomalia_id']);

            if ($anomalia_id === false) {
                return $this->error_http(
                    400,
                    'El identificador de la anomalía no es válido.'
                );
            }
        }

        $lectura_actual = null;

        if (isset($item['lectura_actual'])) {
            if (
                is_bool($item['lectura_actual'])
                || !is_numeric($item['lectura_actual'])
            ) {
                return $this->error_http(
                    400,
                    'La lectura actual debe ser numérica.'
                );
            }

            $lectura_actual = (float)$item['lectura_actual'];

            if (
                !is_finite($lectura_actual)
                || $lectura_actual < 0
                || $lectura_actual > 999999999.999
            ) {
                return $this->error_http(
                    400,
                    'La lectura actual está fuera del rango permitido.'
                );
            }
        }

        if ($lectura_actual === null && $anomalia_id === null) {
            return $this->error_http(
                400,
                'Debe registrar una anomalía cuando no exista lectura.'
            );
        }

        $fecha_programada = $item['fecha_programada'] ?? null;

        if (
            !is_string($fecha_programada)
            || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha_programada)
            || !checkdate(
                (int)substr($fecha_programada, 5, 2),
                (int)substr($fecha_programada, 8, 2),
                (int)substr($fecha_programada, 0, 4)
            )
        ) {
            return $this->error_http(
                400,
                'La fecha programada debe tener formato YYYY-MM-DD válido.'
            );
        }

        $fecha_lectura_campo = null;

        if (isset($item['fecha_lectura_campo'])) {
            if (!is_string($item['fecha_lectura_campo'])) {
                return $this->error_http(
                    400,
                    'La fecha de captura no es válida.'
                );
            }

            $timestamp = strtotime($item['fecha_lectura_campo']);

            if ($timestamp === false) {
                return $this->error_http(
                    400,
                    'La fecha de captura no es válida.'
                );
            }

            $fecha_lectura_campo = date('Y-m-d H:i:s', $timestamp);
        }

        if ($lectura_actual !== null && $fecha_lectura_campo === null) {
            return $this->error_http(
                400,
                'Una lectura realizada debe tener fecha de captura.'
            );
        }

        $turno = $item['turno'] ?? 'manana';

        if (!in_array($turno, array('manana', 'tarde'), true)) {
            return $this->error_http(400, 'El turno no es válido.');
        }

        $metodo_captura = $item['metodo_captura'] ?? 'manual';

        if (!in_array(
            $metodo_captura,
            array('manual', 'ocr', 'qr'),
            true
        )) {
            return $this->error_http(
                400,
                'El método de captura no es válido.'
            );
        }

        return array(
            'uuid' => strtolower($uuid),
            'aguaban_punto_medicion_id' => $punto_id,
            'aguaban_medidor_id' => $medidor_id,
            'aguaban_cat_anomalia_id' => $anomalia_id,
            'lectura_actual' => $lectura_actual,
            'fecha_programada' => $fecha_programada,
            'fecha_lectura_campo' => $fecha_lectura_campo,
            'turno' => $turno,
            'metodo_captura' => $metodo_captura,
            'periodo_anio' => (int)substr($fecha_programada, 0, 4),
            'periodo_mes' => (int)substr($fecha_programada, 5, 2)
        );
    }


    private function id_positivo(mixed $valor): int|false
    {
        if (!is_int($valor) && !is_string($valor)) {
            return false;
        }

        return filter_var($valor, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    }

    /** Los bloqueos se conservan hasta confirmar o revertir el lote. */

    private function autoriza_punto_medicion(
        int $usuario_id,
        int $punto_id
    ): bool {
        $es_administrador =
            $this->verifica_actor_y_administrador($usuario_id);

        $filas = $this->consulta_actual(
            "SELECT p.id
            FROM aguaban_punto_medicion p
            INNER JOIN aguaban_ruta r
                ON r.id = p.aguaban_ruta_id
            WHERE p.id = ?
            AND p.status = 'activo'
            AND r.status = 'activo'
            AND p.tipo_punto IN ('toma', 'cisterna', 'pozo')
            AND p.codigo NOT IN ('SIN_PUNTO', 'POR_DEFINIR')
            LOCK IN SHARE MODE",
            array($punto_id)
        );

        if (count($filas) !== 1) {
            throw new RuntimeException(
                'El punto de medición no pertenece a una ruta activa.',
                404
            );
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
     * Resuelve un punto de medición existente y activo.
     * No permite crear puntos automáticamente ni utilizar
     * puntos especiales de clasificación administrativa.
     */

    private function resuelve_punto_medicion_item(
        array $item,
        int $usuario_id
    ): array {
        $this->verifica_actor_y_administrador($usuario_id);

        $punto_id = $this->id_positivo($item['aguaban_punto_medicion_id'] ?? null);

        if ($punto_id === false) {
            return $this->error_http(
                400,
                'El identificador del punto de medición es obligatorio.'
            );
        }

        $filas = $this->consulta_actual(
            "SELECT p.id, p.codigo, p.tipo_punto
            FROM aguaban_punto_medicion p
            WHERE p.id = ?
            AND p.status = 'activo'
            AND p.tipo_punto IN ('toma', 'cisterna', 'pozo')
            AND p.codigo NOT IN ('SIN_PUNTO', 'POR_DEFINIR')
            LOCK IN SHARE MODE",
            array($punto_id)
        );

        if (count($filas) !== 1) {
            return $this->error_http(
                404,
                'El punto de medición no existe o no está disponible.'
            );
        }

        $item['aguaban_punto_medicion_id'] = (int)$filas[0]['id'];

        return array('item' => $item);
    }


    private function valida_medidor_del_punto(
        int $punto_id,
        int $medidor_id
    ): bool {
        $filas = $this->consulta_actual(
            "SELECT m.id
            FROM aguaban_medidor m
            WHERE m.id = ?
            AND m.aguaban_punto_medicion_id = ?
            AND m.status = 'activo'
            LOCK IN SHARE MODE",
            array($medidor_id, $punto_id)
        );

        return count($filas) === 1;
    }


    private function consulta_actual(string $sql, array $valores): array
    {
        $q = $this->link->prepare($sql);
        if (!$q || !$q->execute($valores)) throw new RuntimeException('No se pudo verificar la sincronización.');
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }


    private function busca_lectura_por_uuid(
        aguaban_lectura $modelo_lectura,
        string $uuid
    ): array {
        $filas = $this->consulta_actual(
            "SELECT
                id,
                aguaban_punto_medicion_id,
                aguaban_medidor_id,
                adm_usuario_id,
                fecha_programada,
                turno
            FROM aguaban_lectura
            WHERE uuid = ?
            LOCK IN SHARE MODE",
            array($uuid)
        );

        if ($filas === array()) {
            return array('id' => 0);
        }

        if (count($filas) !== 1 || (int)$filas[0]['id'] <= 0) {
            return $this->error_http(
                500,
                'Error al consultar la lectura en base de datos.'
            );
        }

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
        $registro = array(
            'uuid' => $validado['uuid'],
            'aguaban_punto_medicion_id' =>
                $validado['aguaban_punto_medicion_id'],
            'aguaban_medidor_id' =>
                $validado['aguaban_medidor_id'],
            'adm_usuario_id' => $usuario_id,
            'aguaban_cat_anomalia_id' =>
                $validado['aguaban_cat_anomalia_id'],

            'periodo_anio' => $validado['periodo_anio'],
            'periodo_mes' => $validado['periodo_mes'],
            'turno' => $validado['turno'],

            'lectura_anterior' => null,
            'lectura_actual' => $validado['lectura_actual'],
            'consumo_calculado_m3' => null,

            'metodo_captura' => $validado['metodo_captura'],
            'confianza_ocr' => null,

            'latitud_captura' => null,
            'longitud_captura' => null,
            'precision_gps_metros' => null,
            'distancia_calculada_metros' => null,

            'fecha_programada' => $validado['fecha_programada'],
            'fecha_lectura_campo' =>
                $validado['fecha_lectura_campo'],
            'fecha_sincronizacion' => $fecha_sincronizacion,
            'ip_sincronizacion' => $ip_sincronizacion,

            'observaciones' => null,
            'status_sync' => 'sincronizado',
            'reintentos_sync' => 0,
            'sync_error_mensaje' => null,
            'status_proceso' => 'observada',
            'status' => 'activo'
        );

        $campos_numericos = array(
            'lectura_anterior',
            'confianza_ocr',
            'latitud_captura',
            'longitud_captura',
            'precision_gps_metros',
            'distancia_calculada_metros'
        );

        foreach ($campos_numericos as $campo) {
            if (!isset($item[$campo])) {
                continue;
            }

            if (
                !is_bool($item[$campo])
                && is_numeric($item[$campo])
                && is_finite((float)$item[$campo])
            ) {
                $registro[$campo] = (float)$item[$campo];
            }
        }

        if (
            isset($item['observaciones'])
            && is_string($item['observaciones'])
        ) {
            $observaciones = trim($item['observaciones']);

            $registro['observaciones'] =
                $observaciones !== '' ? $observaciones : null;
        }

        return $registro;
    }


    private ?bool $cierres_instalados = null;

    private function exige_periodo_abierto(int $punto_id, string $fecha): void
    {
        $this->cierres_instalados ??= (bool)$this->link->query("SELECT COUNT(*) FROM information_schema.TABLES
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'aguaban_medicion_cierre'")->fetchColumn();
        if ($this->cierres_instalados) {
            _aguaban_cierre::exigir_periodo_abierto($this->link, $punto_id, $fecha);
        }
    }

    private function procesa_evidencias_lectura(
        array $item,
        int $lectura_id,
        string $lectura_uuid,
        aguaban_lectura_evidencia $modelo_evidencia,
        ?\Closure $antes_de_guardar = null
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
                modelo_evidencia: $modelo_evidencia,
                antes_de_guardar: $antes_de_guardar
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
        aguaban_lectura_evidencia $modelo_evidencia,
        ?\Closure $antes_de_guardar = null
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
            $antes_de_guardar?->__invoke();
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
