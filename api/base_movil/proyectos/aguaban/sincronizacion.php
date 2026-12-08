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
            if (in_array($e->getCode(), [403, 409], true)) {
                return $this->error_http($e->getCode(), $e->getMessage());
            }
            error_log('base_movil aguaban_sincroniza_lecturas: autorización no disponible');
            return $this->error_http(500, 'Error interno al sincronizar lecturas');
        } catch (Throwable $e) {
            $this->revierte_transaccion();
            errores::$error = false;
            error_log('base_movil aguaban_sincroniza_lecturas: ' . $e->getMessage() . ' en ' . $e->getFile() . ':' . $e->getLine());
            return $this->error_http(500, 'Error interno al sincronizar lecturas');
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
                return $this->error_http(500, 'Error al registrar lectura en base de datos');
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

        return array(
            'uuid' => $uuid,
            'aguaban_toma_id' => (int)$aguaban_toma_id,
            'lectura_actual' => $lectura_actual,
            'fecha_lectura_campo' => $fecha_lectura_campo,
            'timestamp' => $timestamp,
        );
    }

    /** Los bloqueos se conservan hasta confirmar o revertir el lote. */
    private function autoriza_toma(int $usuario_id, int $toma_id): bool
    {
        if (!$this->link->inTransaction()) throw new RuntimeException('La autorización requiere una transacción.');
        if ($this->administrador_sincronizacion === null) {
            $actor = $this->consulta_actual("SELECT u.id FROM adm_usuario u
                INNER JOIN adm_grupo g ON g.id=u.adm_grupo_id
                WHERE u.id=? AND u.status='activo' AND g.status='activo' LOCK IN SHARE MODE", [$usuario_id]);
            if (!$actor) throw new RuntimeException('No tienes permiso para sincronizar lecturas.', 403);
            // Revalidación actual de la política compartida: una instantánea anterior
            // del ORM nunca puede mantener un permiso ya revocado.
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
        }
        $filas = $this->consulta_actual("SELECT t.id,r.adm_usuario_id FROM aguaban_toma t
            INNER JOIN aguaban_ruta r ON r.id=t.aguaban_ruta_id
            WHERE t.id=? AND t.status='activo' AND r.status='activo' LOCK IN SHARE MODE", [$toma_id]);
        if (count($filas) !== 1 || (!$this->administrador_sincronizacion && (int)$filas[0]['adm_usuario_id'] !== $usuario_id)) {
            throw new RuntimeException('No tienes permiso para sincronizar lecturas de esta toma.', 403);
        }
        return $this->administrador_sincronizacion;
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
        if (isset($item['turno']) && trim((string)$item['turno']) === 'tarde') {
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

        $this->asigna_entero_positivo($registro, $campos_tabla, $item, array('aguaban_medidor_id', 'medidor_id'), array('aguaban_medidor_id'));
        $this->asigna_entero_positivo($registro, $campos_tabla, $item, array('aguaban_cat_anomalia_id', 'anomalia_id', 'cat_anomalia_id'), array('aguaban_cat_anomalia_id'));
        $this->asigna_flotante($registro, $campos_tabla, $item, array('consumo_m3', 'consumo_calculado', 'consumo', 'consumo_agua'), array('consumo_m3', 'consumo_calculado', 'consumo'));
        $this->asigna_flotante($registro, $campos_tabla, $item, array('consumo_facturado'), array('consumo_facturado'));
        $this->asigna_flotante($registro, $campos_tabla, $item, array('latitud', 'lat'), array('latitud'));
        $this->asigna_flotante($registro, $campos_tabla, $item, array('longitud', 'lng', 'lon'), array('longitud'));
        $this->asigna_flotante($registro, $campos_tabla, $item, array('precision_gps', 'exactitud_gps', 'gps_precision'), array('precision_gps', 'exactitud_gps'));
        $this->asigna_texto($registro, $campos_tabla, $item, array('observaciones', 'observacion', 'comentarios'), array('observaciones', 'comentarios'));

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

            $this->asigna_texto($registro, $modelo_evidencia->campos_tabla, $evidencia, array('nombre_original'), array('nombre_original'));
            $this->asigna_texto($registro, $modelo_evidencia->campos_tabla, $evidencia, array('fecha_captura'), array('fecha_captura'));
            $this->asigna_texto($registro, $modelo_evidencia->campos_tabla, $evidencia, array('observaciones', 'observacion'), array('observaciones'));
            $this->asigna_json_opcional($registro, $modelo_evidencia->campos_tabla, $evidencia, array('metadatos', 'metadata'), array('metadatos'));

            $modelo_evidencia->registro = $registro;
            $r_alta = $modelo_evidencia->alta_bd();
            if (errores::$error || !is_object($r_alta)) {
                return $this->error_http(500, 'Error al registrar evidencia en base de datos');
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

        $sha256_raw = $evidencia['sha256_hash'] ?? null;
        $sha256_hash = is_string($sha256_raw) ? strtolower(trim($sha256_raw)) : '';
        if (preg_match('/^[a-f0-9]{64}$/', $sha256_hash) !== 1) {
            return $this->error_http(400, 'Error cada evidencia debe tener un "sha256_hash" SHA-256 valido');
        }

        $ruta_raw = $evidencia['ruta_almacenamiento'] ?? $evidencia['ruta_relativa'] ?? null;
        $ruta_almacenamiento = is_string($ruta_raw) ? trim($ruta_raw) : '';
        if ($ruta_almacenamiento === '') {
            return $this->error_http(400, 'Error cada evidencia debe tener "ruta_almacenamiento"');
        }

        $tamano_bytes = filter_var($evidencia['tamano_bytes'] ?? null, FILTER_VALIDATE_INT);
        if ($tamano_bytes === false || $tamano_bytes <= 0) {
            return $this->error_http(400, 'Error cada evidencia debe tener "tamano_bytes" entero positivo');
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
            'tamano_bytes' => (int)$tamano_bytes,
            'mimetype' => $mimetype,
        );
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

    private function error_http(int $http_code, string $mensaje, array $data = array()): array
    {
        $error = $this->errores->error(mensaje: $mensaje, data: $data);
        $error['http_code'] = $http_code;
        return $error;
    }
}
