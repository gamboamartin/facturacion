<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use InvalidArgumentException;
use PDO;
use PDOStatement;
use RuntimeException;
use Throwable;

/** Operación compartida por la interfaz de medición y sus endpoints. */
final class _aguaban_cierre
{
    private readonly _aguaban_medicion_acceso $acceso;

    public function __construct(private readonly PDO $link, private readonly int $usuarioId)
    {
        $this->acceso = new _aguaban_medicion_acceso($link, $usuarioId);
    }

    public function concentrado(int $punto, string $desde, string $hasta, string $modo): array
    {
        $registro = $this->acceso->punto($punto, 'lista');
        _aguaban_consumo::dias($desde, $hasta);
        if ($modo === 'mensual') {
            $cierre = $this->sql('SELECT id,snapshot FROM aguaban_medicion_cierre WHERE punto_id=? AND desde=? AND hasta=?',
                [$punto, $desde, $hasta])->fetch(PDO::FETCH_ASSOC);
            if ($cierre) {
                return ['cierre_id' => (int)$cierre['id'],
                    ...json_decode($cierre['snapshot'], true, 512, JSON_THROW_ON_ERROR)];
            }
        }
        return $this->calcular($registro, $punto, $desde, $hasta, $modo);
    }

    public function configurar_tolerancia(int $punto, array $datos): array
    {
        self::campos($datos, ['tolerancia_m3']);
        $valor = _aguaban_consumo::volumen(_aguaban_consumo::litros($datos['tolerancia_m3'] ?? null));
        return $this->transaccion(function () use ($punto, $valor): array {
            $this->acceso->punto($punto, 'configurar_medicion', true);
            $this->sql('INSERT INTO aguaban_medicion_config(punto_id,tolerancia_m3,usuario_id) VALUES(?,?,?)
                ON DUPLICATE KEY UPDATE tolerancia_m3=?,usuario_id=?', [$punto, $valor, $this->usuarioId, $valor, $this->usuarioId]);
            return ['punto_id' => $punto, 'tolerancia_m3' => $valor];
        });
    }

    public function resolver_intervalo(int $punto, array $datos): array
    {
        self::campos($datos, ['fecha', 'modo', 'huella', 'motivo']);
        $motivo = self::motivo($datos['motivo'] ?? null);
        $fecha = self::texto($datos['fecha'] ?? null, 'fecha');
        $modo = $datos['modo'] ?? 'diario';
        if (!in_array($modo, ['diurno', 'diario', 'mensual'], true)) {
            throw new InvalidArgumentException('Selecciona un modo de conciliación válido.');
        }
        return $this->transaccion(function () use ($punto, $fecha, $modo, $motivo, $datos): array {
            $registro = $this->acceso->punto($punto, 'resolver_intervalo', true);
            self::exigir_periodo_abierto($this->link, $punto, $fecha);
            $fila = $this->calcular($registro, $punto, $fecha, $fecha, $modo, true)['registros'][0];
            if ($fila['estado'] === 'aclarado' && $fila['huella'] === ($datos['huella'] ?? null)
                && $fila['motivo_revision'] === $motivo) {
                return $fila;
            }
            $this->exigir_contraste_vigente($fila, $datos['huella'] ?? null);
            $this->sql('INSERT INTO aguaban_medicion_intervalo_revision(punto_id,fecha,modo,huella,motivo,usuario_id)
                VALUES(?,?,?,?,?,?)', [$punto, $fecha, self::modo_intervalo($modo), $fila['huella'], $motivo, $this->usuarioId]);
            $fila['estado'] = 'aclarado';
            $fila['motivo_revision'] = $motivo;
            return $fila;
        });
    }

    private function exigir_contraste_vigente(array $fila, mixed $huella): void
    {
        if ($fila['estado'] !== 'contraste_pendiente') {
            throw new RuntimeException('Solo se puede aclarar un contraste pendiente con consumo de control válido.', 409);
        }
        if (!is_string($huella) || !hash_equals($fila['huella'], $huella)) {
            throw new RuntimeException('Las lecturas o la tolerancia cambiaron. Vuelve a consultar el intervalo.', 409);
        }
    }

    public function resolver_lectura(int $id, array $datos): array
    {
        self::campos($datos, ['accion', 'motivo', 'lectura_actual']);
        $accion = $datos['accion'] ?? null;
        if (!in_array($accion, ['validar', 'corregir', 'rechazar'], true)) {
            throw new InvalidArgumentException('Selecciona validar, corregir o rechazar la lectura.');
        }
        $motivo = self::motivo($datos['motivo'] ?? null);
        $correccion = $this->valor_correccion($accion, $datos);
        return $this->transaccion(fn(): array => $this->registrar_revision($id, $accion, $motivo, $correccion));
    }

    private function registrar_revision(int $id, string $accion, string $motivo, ?string $correccion): array
    {
        $this->acceso->exigir('revisar_lectura');
        $referencia = $this->lectura_actual($id);
        $punto = (int)$referencia['punto_id'];
        $this->acceso->punto($punto, 'revisar_lectura', true);
        $anterior = $this->lectura_actual($id, true);
        self::exigir_periodo_abierto($this->link, $punto, (string)$anterior['fecha']);
        $estado = $accion === 'rechazar' ? 'rechazada' : 'valida';
        $valor = $correccion ?? $anterior['lectura_actual'];
        if ($estado === 'valida' && $valor === null) {
            throw new InvalidArgumentException('Indica el acumulado mediante una corrección antes de validar.');
        }
        $this->sql('INSERT INTO aguaban_medicion_lectura_revision
            (lectura_id,usuario_id,accion,motivo,valor_anterior,valor_nuevo,estado_anterior,estado_nuevo)
            VALUES(?,?,?,?,?,?,?,?)', [$id, $this->usuarioId, $accion, $motivo, $anterior['lectura_actual'], $valor,
                $anterior['status_proceso'], $estado]);
        $revision = (int)$this->link->lastInsertId();
        $this->sql('UPDATE aguaban_lectura SET lectura_actual=?,status_proceso=?,usuario_update_id=? WHERE id=?',
            [$valor, $estado, $this->usuarioId, $id]);
        return ['id' => $id, 'lectura_id' => $id, 'revision_id' => $revision, 'status_proceso' => $estado, 'lectura_actual' => $valor, 'motivo' => $motivo];
    }

    private function valor_correccion(string $accion, array $datos): ?string
    {
        if ($accion === 'corregir') {
            return _aguaban_consumo::volumen(_aguaban_consumo::litros($datos['lectura_actual'] ?? null));
        }
        if (array_key_exists('lectura_actual', $datos)) {
            throw new InvalidArgumentException('La lectura nueva solo se admite en una corrección.');
        }
        return null;
    }

    public function registrar_sustitucion(int $punto, array $datos): array
    {
        self::campos($datos, ['lectura_retiro_id', 'lectura_instalacion_id', 'motivo']);
        $retiro = self::id($datos['lectura_retiro_id'] ?? null);
        $instalacion = self::id($datos['lectura_instalacion_id'] ?? null);
        $motivo = self::motivo($datos['motivo'] ?? null);
        return $this->transaccion(fn(): array => $this->guardar_sustitucion($punto, $retiro, $instalacion, $motivo));
    }

    private function guardar_sustitucion(int $punto, int $retiro, int $instalacion, string $motivo): array
    {
        $this->acceso->punto($punto, 'registrar_sustitucion', true);
        $origen = $this->lectura_actual($retiro, true);
        $destino = $this->lectura_actual($instalacion, true);
        $this->valida_sustitucion($punto, $origen, $destino);
        self::exigir_periodo_abierto($this->link, $punto, $origen['fecha']);
        self::exigir_periodo_abierto($this->link, $punto, $destino['fecha']);
        $existente = $this->sql('SELECT id,lectura_retiro_id,lectura_instalacion_id,motivo FROM aguaban_medicion_sustitucion
            WHERE lectura_retiro_id=? OR lectura_instalacion_id=? FOR UPDATE', [$retiro, $instalacion])->fetch(PDO::FETCH_ASSOC);
        if ($existente) {
            return $this->sustitucion_existente($existente, $retiro, $instalacion, $motivo);
        }
        $this->sql('INSERT INTO aguaban_medicion_sustitucion(punto_id,lectura_retiro_id,lectura_instalacion_id,motivo,usuario_id)
            VALUES(?,?,?,?,?)', [$punto, $retiro, $instalacion, $motivo, $this->usuarioId]);
        return ['id' => (int)$this->link->lastInsertId(), 'punto_id' => $punto,
            'lectura_retiro_id' => $retiro, 'lectura_instalacion_id' => $instalacion, 'motivo' => $motivo];
    }

    private function sustitucion_existente(array $existente, int $retiro, int $instalacion, string $motivo): array
    {
        if ((int)$existente['lectura_retiro_id'] !== $retiro || (int)$existente['lectura_instalacion_id'] !== $instalacion
            || $existente['motivo'] !== $motivo) {
            throw new RuntimeException('Alguno de los cortes ya forma parte de otra sustitución.', 409);
        }
        return $existente;
    }

    private function valida_sustitucion(int $punto, array $retiro, array $instalacion): void
    {
        $this->exigir_corte_identificado($punto, $retiro);
        $this->exigir_corte_identificado($punto, $instalacion);
        if ($retiro['medidor_id'] === $instalacion['medidor_id'] || $retiro['propietario'] !== $instalacion['propietario']
            || $retiro['fecha'] !== $instalacion['fecha'] || $retiro['marca_hora'] > $instalacion['marca_hora']) {
            throw new InvalidArgumentException('Usa dos series del mismo rol y fecha, con el corte de retiro antes del de instalación.');
        }
    }

    private function exigir_corte_identificado(int $punto, array $corte): void
    {
        if ((int)$corte['punto_id'] !== $punto || $corte['status_proceso'] !== 'valida'
            || $corte['lectura_actual'] === null || $corte['medidor_id'] === null || $corte['marca_hora'] === null
            || !in_array($corte['propietario'], ['aguaban', 'cliente'], true)) {
            throw new InvalidArgumentException('Los cortes deben ser lecturas confirmadas con medidor identificado y hora en el mismo punto.');
        }
    }

    public function cerrar(int $punto, array $datos): array
    {
        self::campos($datos, ['desde', 'hasta', 'observaciones']);
        $desde = self::texto($datos['desde'] ?? null, 'fecha inicial');
        $hasta = self::texto($datos['hasta'] ?? null, 'fecha final');
        $observaciones = isset($datos['observaciones']) ? self::motivo($datos['observaciones'], false) : null;
        return $this->transaccion(fn(): array => $this->guardar_cierre($punto, $desde, $hasta, $observaciones));
    }

    private function guardar_cierre(int $punto, string $desde, string $hasta, ?string $observaciones): array
    {
        $registro = $this->acceso->punto($punto, 'cerrar_periodo', true);
        _aguaban_consumo::dias($desde, $hasta);
        $existente = $this->sql('SELECT * FROM aguaban_medicion_cierre
            WHERE punto_id=? AND desde<=? AND hasta>=? ORDER BY id LIMIT 1 FOR UPDATE', [$punto, $hasta, $desde])->fetch(PDO::FETCH_ASSOC);
        if ($existente) {
            return $this->cierre_existente($existente, $desde, $hasta);
        }
        $resumen = $this->calcular($registro, $punto, $desde, $hasta, 'mensual', true);
        if ($resumen['pendientes'] > 0) {
            throw new RuntimeException('El periodo tiene intervalos pendientes. Revisa los cortes antes de cerrar.', 409);
        }
        $snapshot = $this->snapshot($resumen);
        $this->sql('INSERT INTO aguaban_medicion_cierre(punto_id,desde,hasta,volumen_m3,snapshot,usuario_id,observaciones)
            VALUES(?,?,?,?,?,?,?)', [$punto, $desde, $hasta, $resumen['total_m3'],
                json_encode($snapshot, JSON_THROW_ON_ERROR), $this->usuarioId, $observaciones]);
        return $this->cierre_dto($this->cierre_bd((int)$this->link->lastInsertId()));
    }

    private function cierre_existente(array $existente, string $desde, string $hasta): array
    {
        if ($existente['desde'] !== $desde || $existente['hasta'] !== $hasta) {
            throw new RuntimeException('El periodo se traslapa con un cierre previo.', 409);
        }
        return $this->cierre_dto($existente) + ['reutilizado' => true];
    }

    private function snapshot(array $resumen): array
    {
        $ids = array_values(array_unique(array_merge(...array_column($resumen['registros'], 'lectura_ids'))));
        sort($ids, SORT_NUMERIC);
        $marcas = implode(',', array_fill(0, count($ids), '?'));
        $soportes = $ids === [] ? [] : $this->sql("SELECT id,aguaban_lectura_id AS lectura_id,
            sha256_hash AS sha256 FROM aguaban_lectura_evidencia WHERE aguaban_lectura_id IN ($marcas)
            AND status='activo' ORDER BY id FOR SHARE", $ids)->fetchAll(PDO::FETCH_ASSOC);
        return [...$resumen, 'lectura_ids' => $ids, 'evidencias' => $soportes];
    }

    public function obtener(int $cierre): array
    {
        $this->acceso->exigir('lista');
        $fila = $this->cierre_bd($cierre);
        $this->acceso->punto((int)$fila['punto_id'], 'lista');
        return $this->cierre_dto($fila);
    }

    public function listar(int $punto, int $limite = 25, int $offset = 0): array
    {
        $this->acceso->punto($punto, 'lista');
        if ($limite < 1 || $limite > 100 || $offset < 0 || $offset > 100000) {
            throw new InvalidArgumentException('La paginación no es válida.');
        }
        $maximo = $limite + 1;
        $filas = $this->sql("SELECT id,punto_id,desde,hasta,volumen_m3,estado,usuario_id,fecha_alta,observaciones
            FROM aguaban_medicion_cierre WHERE punto_id=? ORDER BY hasta DESC,id DESC
            LIMIT $maximo OFFSET $offset", [$punto])->fetchAll(PDO::FETCH_ASSOC);
        $siguiente = count($filas) > $limite && $offset + $limite <= 100000 ? $offset + $limite : null;
        return ['registros' => array_map($this->cierre_dto(...), array_slice($filas, 0, $limite)), 'siguiente' => $siguiente];
    }

    /** Invocar bajo el bloqueo del punto para congelar el periodo y su corte base. */
    public static function exigir_periodo_abierto(PDO $link, int $punto, string $fecha): void
    {
        _aguaban_consumo::fecha($fecha);
        $consulta = $link->prepare('SELECT id FROM aguaban_medicion_cierre
            WHERE punto_id=? AND desde<=DATE_ADD(?, INTERVAL 1 DAY) AND hasta>=? LIMIT 1 FOR UPDATE');
        if (!$consulta || !$consulta->execute([$punto, $fecha, $fecha])) {
            throw new RuntimeException('No se pudo comprobar si existe un cierre para esta fecha.');
        }
        if ($consulta->fetchColumn() !== false) {
            throw new RuntimeException('La fecha forma parte de un cierre o de su corte base. La lectura se conserva.', 409);
        }
    }

    private function calcular(array $punto, int $id, string $desde, string $hasta, string $modo, bool $actual = false): array
    {
        _aguaban_consumo::dias($desde, $hasta);
        if (($punto['tipo_punto'] ?? '') === 'cisterna') {
            throw new RuntimeException('Las alturas de cisterna se consultan como lecturas y requieren calibración para calcular volumen.', 422);
        }
        $previa = _aguaban_consumo::fecha($desde)->modify('-1 day')->format('Y-m-d');
        $inicio = $modo === 'diurno' ? $desde : $previa;
        $lecturas = $this->lecturas($id, $inicio, $hasta, $actual);
        $tolerancia = $this->sql('SELECT tolerancia_m3 FROM aguaban_medicion_config WHERE punto_id=?', [$id], $actual)->fetchColumn();
        $revisiones = $this->revisiones($id, $desde, $hasta, $modo, $actual);
        $sustituciones = $this->sustituciones($id, $inicio, $hasta, $lecturas, $actual);
        $analisis = _aguaban_consumo::analizar($desde, $hasta, $modo, $lecturas, $sustituciones, $revisiones,
            $tolerancia === false ? 0 : _aguaban_consumo::litros($tolerancia));
        return ['punto_id' => $id, 'desde' => $desde, 'hasta' => $hasta, 'modo' => $modo,
            'tolerancia_m3' => $tolerancia === false ? null : $tolerancia, ...$analisis];
    }

    private function lecturas(int $punto, string $desde, string $hasta, bool $actual): array
    {
        $filas = $this->sql("SELECT l.id,l.aguaban_medidor_id AS medidor_id,l.fecha_programada AS fecha,
            l.turno,l.lectura_actual,l.status_proceso,l.fecha_lectura_campo AS marca_hora,LOWER(TRIM(m.propietario)) AS propietario
            FROM aguaban_lectura l JOIN aguaban_medidor m ON m.id=l.aguaban_medidor_id
            WHERE l.aguaban_punto_medicion_id=? AND l.fecha_programada BETWEEN ? AND ? AND l.status='activo'
            AND l.turno IN ('manana','tarde') AND l.fecha_lectura_campo IS NOT NULL
            AND LOWER(TRIM(m.propietario)) IN ('aguaban','cliente')
            ORDER BY l.fecha_lectura_campo,l.id", [$punto, $desde, $hasta], $actual)->fetchAll(PDO::FETCH_ASSOC);
        return array_map(self::identificadores_lectura(...), $filas);
    }

    private function revisiones(int $punto, string $desde, string $hasta, string $modo, bool $actual): array
    {
        $filas = $this->sql('SELECT fecha,huella,motivo FROM aguaban_medicion_intervalo_revision
            WHERE punto_id=? AND modo=? AND fecha BETWEEN ? AND ?', [$punto, self::modo_intervalo($modo), $desde, $hasta], $actual)
            ->fetchAll(PDO::FETCH_ASSOC);
        $revisiones = [];
        foreach ($filas as $fila) {
            $revisiones[$fila['fecha']][$fila['huella']] = $fila['motivo'];
        }
        return $revisiones;
    }

    private function sustituciones(int $punto, string $desde, string $hasta, array $lecturas, bool $actual): array
    {
        $filas = $this->sql('SELECT s.lectura_retiro_id,s.lectura_instalacion_id
            FROM aguaban_medicion_sustitucion s JOIN aguaban_lectura l ON l.id=s.lectura_retiro_id
            WHERE s.punto_id=? AND l.fecha_programada BETWEEN ? AND ? ORDER BY l.fecha_lectura_campo,s.id',
            [$punto, $desde, $hasta], $actual)->fetchAll(PDO::FETCH_ASSOC);
        $porId = array_column($lecturas, null, 'id');
        $resultado = [];
        foreach ($filas as $fila) {
            $retiro = $porId[$fila['lectura_retiro_id']] ?? null;
            $instalacion = $porId[$fila['lectura_instalacion_id']] ?? null;
            if ($retiro !== null && $instalacion !== null) {
                $resultado[] = ['retiro' => $retiro, 'instalacion' => $instalacion];
            }
        }
        return $resultado;
    }

    private function lectura_actual(int $id, bool $bloquear = false): array
    {
        $sql = "SELECT l.id,l.aguaban_punto_medicion_id AS punto_id,l.aguaban_medidor_id AS medidor_id,
            l.fecha_programada AS fecha,l.fecha_lectura_campo AS marca_hora,l.lectura_actual,l.status_proceso,
            LOWER(TRIM(m.propietario)) AS propietario FROM aguaban_lectura l
            LEFT JOIN aguaban_medidor m ON m.id=l.aguaban_medidor_id WHERE l.id=? AND l.status='activo'";
        $fila = $this->sql($sql . ($bloquear ? ' FOR UPDATE' : ''), [$id])->fetch(PDO::FETCH_ASSOC);
        if (!$fila || $fila['fecha'] === null || $fila['punto_id'] === null) {
            throw new RuntimeException('La lectura no está disponible para revisión en este punto.', 404);
        }
        return self::identificadores_lectura($fila);
    }

    private function cierre_bd(int $id): array
    {
        $fila = $this->sql('SELECT * FROM aguaban_medicion_cierre WHERE id=?', [$id])->fetch(PDO::FETCH_ASSOC);
        if (!$fila) {
            throw new RuntimeException('No se encontró el cierre.', 404);
        }
        return $fila;
    }

    private function cierre_dto(array $fila): array
    {
        foreach (['id', 'punto_id', 'usuario_id'] as $campo) {
            $fila[$campo] = (int)$fila[$campo];
        }
        if (isset($fila['snapshot'])) {
            $fila['snapshot'] = json_decode($fila['snapshot'], true, 512, JSON_THROW_ON_ERROR);
        }
        return $fila;
    }

    private static function identificadores_lectura(array $fila): array
    {
        $fila['id'] = (int)$fila['id'];
        $fila['medidor_id'] = $fila['medidor_id'] === null ? null : (int)$fila['medidor_id'];
        return $fila;
    }

    private static function modo_intervalo(string $modo): string
    {
        return $modo === 'mensual' ? 'diario' : $modo;
    }

    private static function campos(array $datos, array $permitidos): void
    {
        if (array_diff(array_keys($datos), $permitidos) !== []) {
            throw new InvalidArgumentException('La solicitud contiene campos desconocidos.');
        }
    }

    private static function texto(mixed $valor, string $nombre): string
    {
        if (!is_string($valor) || trim($valor) === '') {
            throw new InvalidArgumentException("Indica $nombre.");
        }
        return trim($valor);
    }

    private static function motivo(mixed $valor, bool $requerido = true): ?string
    {
        if (!$requerido && $valor === '') {
            return null;
        }
        $texto = self::texto($valor, 'el motivo');
        if (mb_strlen($texto) > 500) {
            throw new InvalidArgumentException('El texto admite como máximo 500 caracteres.');
        }
        return $texto;
    }

    private static function id(mixed $valor): int
    {
        $id = is_string($valor) || is_int($valor) ? filter_var($valor, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
        if ($id === false) {
            throw new InvalidArgumentException('Identifica ambas lecturas de la sustitución.');
        }
        return $id;
    }

    private function sql(string $sql, array $argumentos, bool $actual = false): PDOStatement
    {
        $q = $this->link->prepare($actual ? $sql . ' FOR SHARE' : $sql);
        if (!$q || !$q->execute($argumentos)) {
            throw new RuntimeException('No se pudo completar la operación de medición.');
        }
        return $q;
    }

    private function transaccion(callable $operacion): array
    {
        $propia = !$this->link->inTransaction();
        if ($propia) {
            $this->link->beginTransaction();
        }
        try {
            $resultado = $operacion();
            if ($propia) {
                $this->link->commit();
            }
            return $resultado;
        } catch (Throwable $error) {
            if ($propia && $this->link->inTransaction()) {
                $this->link->rollBack();
            }
            throw $error;
        }
    }
}
