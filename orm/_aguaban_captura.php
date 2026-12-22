<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use Closure;
use DateTimeImmutable;
use InvalidArgumentException;
use PDO;
use PDOException;
use PDOStatement;
use RuntimeException;
use Throwable;

/** La interfaz de Facturación y la API comparten lectura, permisos y custodia de archivos. */
final class _aguaban_captura
{
    private readonly _aguaban_medicion_acceso $acceso;
    private const CAMPOS_CAPTURA = [
        'uuid', 'medidor_id', 'fecha_programada', 'fecha_lectura_campo', 'turno', 'lectura_actual', 'observaciones',
    ];
    private const SELECT_LECTURAS = "SELECT l.id,l.uuid,l.aguaban_punto_medicion_id,l.adm_usuario_id,
        l.aguaban_medidor_id AS medidor_id,l.fecha_programada,l.fecha_lectura_campo,l.turno,l.lectura_actual,
        l.status_proceso,l.observaciones,m.numero_serie,LOWER(TRIM(m.propietario)) AS propietario
        FROM aguaban_lectura l LEFT JOIN aguaban_medidor m ON m.id=l.aguaban_medidor_id";

    public function __construct(
        private readonly PDO $link,
        private readonly int $usuarioId,
        private ?_aguaban_archivo_medicion $almacenPrivado = null
    ) {
        $this->acceso = new _aguaban_medicion_acceso($link, $usuarioId);
    }

    public function puntos(string $q = '', int $limite = 25, int $offset = 0): array
    {
        $this->acceso->exigir('lista');
        $q = trim($q);
        if (!mb_check_encoding($q, 'UTF-8') || mb_strlen($q) > 100) {
            throw new InvalidArgumentException('La búsqueda admite hasta 100 caracteres.', 422);
        }
        [$alcance, $parametros] = $this->acceso->alcance('p');
        $condicion = "p.status='activo' AND ($alcance)";
        if ($q !== '') {
            $texto = '%' . strtr($q, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $condicion .= " AND (p.codigo LIKE ? ESCAPE '!' OR p.descripcion LIKE ? ESCAPE '!'
                OR EXISTS (SELECT 1 FROM aguaban_medidor m WHERE m.aguaban_punto_medicion_id=p.id
                    AND m.status='activo' AND m.numero_serie LIKE ? ESCAPE '!'))";
            array_push($parametros, $texto, $texto, $texto);
        }
        $sql = "SELECT p.id,p.codigo,p.descripcion,p.tipo_punto FROM aguaban_punto_medicion p
            WHERE $condicion ORDER BY p.codigo,p.id";
        return $this->pagina($sql, $parametros, $limite, $offset);
    }

    /** Catálogo acotado por los mismos permisos y rutas que el concentrado. */
    public function puntos_hoja(string $q, int $limite, int $offset): array
    {
        $this->acceso->exigir('lista');
        $this->acceso->exigir('reporte');
        [$alcance, $parametros] = $this->acceso->alcance('p');
        [$busqueda, $filtros] = self::filtro_hoja($q);
        $sql = "SELECT p.id,p.codigo,p.descripcion,p.tipo_punto,c.razon_social AS cliente,
            r.descripcion AS ruta,
            (SELECT m.numero_serie FROM aguaban_medidor m WHERE m.aguaban_punto_medicion_id=p.id
                AND m.status='activo' AND LOWER(TRIM(m.propietario))='aguaban' ORDER BY m.id LIMIT 1) AS serie
            FROM aguaban_punto_medicion p
            LEFT JOIN com_cliente c ON c.id=p.com_cliente_id
            LEFT JOIN aguaban_ruta r ON r.id=p.aguaban_ruta_id
            WHERE p.status='activo' AND ($alcance)$busqueda ORDER BY p.codigo,p.id";
        return $this->pagina($sql, [...$parametros, ...$filtros], $limite, $offset);
    }

    /** Lee los turnos de cisternas de una página, sin interpretar alturas como consumos. */
    public function alturas_hoja(array $ids, string $fecha): array
    {
        $this->acceso->exigir('lista');
        $this->acceso->exigir('reporte');
        if ($ids === []) {
            return [];
        }

        [$alcance, $parametros] = $this->acceso->alcance('p');
        $marcas = implode(',', array_fill(0, count($ids), '?'));
        $sql = "SELECT p.id AS punto_id,l.turno,l.lectura_actual,l.status_proceso
            FROM aguaban_lectura l JOIN aguaban_punto_medicion p ON p.id=l.aguaban_punto_medicion_id
            WHERE p.tipo_punto='cisterna' AND ($alcance) AND p.id IN ($marcas)
            AND (l.fecha_programada=? OR (l.fecha_programada IS NULL AND DATE(l.fecha_lectura_campo)=?))
            AND l.status='activo' AND l.status_proceso<>'rechazada' AND l.turno IN ('manana','tarde')
            ORDER BY l.id";
        $filas = $this->sql($sql, [...$parametros, ...$ids, $fecha, $fecha])->fetchAll(PDO::FETCH_ASSOC);
        $alturas = [];
        foreach ($filas as $fila) {
            $alturas[$fila['punto_id']][$fila['turno']][] = $fila;
        }
        return $alturas;
    }

    private static function filtro_hoja(string $q): array
    {
        if ($q === '') {
            return ['', []];
        }

        $texto = '%' . strtr($q, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
        $filtro = " AND (p.codigo LIKE ? ESCAPE '!' OR p.descripcion LIKE ? ESCAPE '!'
            OR c.razon_social LIKE ? ESCAPE '!' OR r.descripcion LIKE ? ESCAPE '!' OR r.codigo LIKE ? ESCAPE '!'
            OR p.tipo_punto LIKE ? ESCAPE '!'
            OR EXISTS (SELECT 1 FROM aguaban_medidor m WHERE m.aguaban_punto_medicion_id=p.id
                AND m.numero_serie LIKE ? ESCAPE '!'))";
        return [$filtro, array_fill(0, 7, $texto)];
    }

    public function punto(int $id): array
    {
        $punto = $this->acceso->punto($id, 'lista');
        $punto['medidores'] = $this->sql("SELECT id,numero_serie,LOWER(TRIM(propietario)) AS propietario
            FROM aguaban_medidor WHERE aguaban_punto_medicion_id=? AND status='activo'
            ORDER BY CASE WHEN LOWER(TRIM(propietario))='aguaban' THEN 0 ELSE 1 END,id", [$id])->fetchAll(PDO::FETCH_ASSOC);
        return $punto;
    }

    public function lecturas(int $punto, string $desde, string $hasta, int $limite = 25, int $offset = 0): array
    {
        $this->acceso->punto($punto, 'lista');
        $desde = self::fecha($desde);
        $hasta = self::fecha($hasta);
        if ($desde > $hasta) {
            throw new InvalidArgumentException('La fecha final debe ser igual o posterior a la inicial.', 422);
        }
        $fecha = 'COALESCE(l.fecha_programada,DATE(l.fecha_lectura_campo))';
        $sql = self::SELECT_LECTURAS . " WHERE l.aguaban_punto_medicion_id=? AND $fecha BETWEEN ? AND ?
            AND l.status='activo' ORDER BY $fecha DESC,l.fecha_lectura_campo DESC,l.id DESC";
        return $this->pagina($sql, [$punto, $desde, $hasta], $limite, $offset);
    }

    public function crear(int $punto, array $datos, ?array $foto = null): array
    {
        $this->acceso->exigir('registrar_lectura');
        $datos = self::datos($datos);
        if ($foto === null) {
            return $this->transaccion(fn(): array => $this->crear_bloqueada($punto, $datos));
        }
        $this->acceso->punto($punto, 'adjuntar_evidencia');
        $almacen = $this->almacen();
        $validado = $almacen->validar($foto);
        if (!in_array($validado['mime'], ['image/jpeg','image/png','image/webp'], true)) {
            throw new InvalidArgumentException('Adjunta una foto JPG, PNG o WebP al guardar la lectura.', 415);
        }
        $clave = null;
        return $this->transaccion(
            function () use ($punto, $datos, $validado, $almacen, &$clave): array {
                $lectura = $this->crear_bloqueada($punto, $datos);
                $lectura['evidencia'] = $this->adjuntar_bloqueado(
                    (int)$lectura['id'], $validado, $almacen, $clave, $lectura['reutilizada']
                );
                return $lectura;
            },
            static function () use ($almacen, &$clave): void {
                if ($clave !== null) {
                    $almacen->compensar($clave);
                }
            }
        );
    }

    private function crear_bloqueada(int $punto, array $datos): array
    {
        $puntoActual = $this->acceso->punto($punto, 'registrar_lectura', true);
        $existente = $this->sql(self::SELECT_LECTURAS . ' WHERE l.uuid=? FOR UPDATE', [$datos['uuid']])
            ->fetch(PDO::FETCH_ASSOC);
        if ($existente !== false) {
            return $this->reintento($existente, $datos, $punto);
        }
        if ($puntoActual['status'] !== 'activo') {
            throw new RuntimeException('El punto está inactivo. No se pueden agregar lecturas.', 409);
        }
        _aguaban_cierre::exigir_periodo_abierto($this->link, $punto, $datos['fecha_programada']);
        $this->valida_medidor($punto, $puntoActual['tipo_punto'], $datos['medidor_id']);
        return $this->insertar_lectura($punto, $datos);
    }

    public function evidencias(int $lectura): array
    {
        $this->lectura_accesible($lectura, 'lista');
        $filas = $this->sql("SELECT * FROM aguaban_lectura_evidencia
            WHERE aguaban_lectura_id=? AND status='activo' ORDER BY id", [$lectura])->fetchAll(PDO::FETCH_ASSOC);
        $almacen = null;
        if ($filas !== []) {
            try {
                $almacen = $this->almacen();
            } catch (RuntimeException) {
                // El expediente conserva sus metadatos aun si el almacén está fuera de servicio.
            }
        }
        return array_map(fn(array $fila): array => $this->evidencia_visible($fila, $almacen), $filas);
    }

    public function detalle(int $lectura, int $punto): array
    {
        $vinculo = $this->lectura_accesible($lectura, 'lista');
        if ((int)$vinculo['aguaban_punto_medicion_id'] !== $punto) {
            throw new RuntimeException('La lectura no pertenece al punto seleccionado.', 404);
        }
        $fila = $this->sql(self::SELECT_LECTURAS . " WHERE l.id=? AND l.aguaban_punto_medicion_id=? AND l.status='activo'",
            [$lectura, $punto])->fetch(PDO::FETCH_ASSOC);
        if (!$fila) {
            throw new RuntimeException('La lectura ya no está disponible en este punto.', 404);
        }
        $fecha = $fila['fecha_programada'] ?? substr((string)$fila['fecha_lectura_campo'], 0, 10);
        $fila['periodo_cerrado'] = $this->sql('SELECT 1 FROM aguaban_medicion_cierre
            WHERE punto_id=? AND desde<=DATE_ADD(?, INTERVAL 1 DAY) AND hasta>=? LIMIT 1',
            [$punto, $fecha, $fecha])->fetchColumn() !== false;
        return $fila;
    }

    public function adjuntar(int $lectura, array $archivo): array
    {
        $this->lectura_accesible($lectura, 'adjuntar_evidencia');
        $almacen = $this->almacen();
        $validado = $almacen->validar($archivo);
        $clave = null;
        return $this->transaccion(
            function () use ($lectura, $validado, $almacen, &$clave): array {
                return $this->adjuntar_bloqueado($lectura, $validado, $almacen, $clave);
            },
            static function () use ($almacen, &$clave): void {
                if ($clave !== null) {
                    $almacen->compensar($clave);
                }
            }
        );
    }

    public function descargar(int $lectura, int $evidencia): array
    {
        $this->lectura_accesible($lectura, 'descargar_evidencia');
        $fila = $this->sql("SELECT * FROM aguaban_lectura_evidencia
            WHERE id=? AND aguaban_lectura_id=? AND status='activo'", [$evidencia, $lectura])->fetch(PDO::FETCH_ASSOC);
        if ($fila === false) {
            throw new RuntimeException('La evidencia no existe en esta lectura.', 404);
        }
        return $this->almacen()->obtener($fila);
    }

    private function adjuntar_bloqueado(
        int $lectura, array $validado, _aguaban_archivo_medicion $almacen, ?string &$clave, bool $reintento = false
    ): array
    {
        $fila = $this->lectura_accesible($lectura, 'adjuntar_evidencia', true);
        $previa = $this->sql("SELECT * FROM aguaban_lectura_evidencia
            WHERE aguaban_lectura_id=? AND sha256_hash=? AND status='activo' AND ruta_almacenamiento LIKE 'medicion:%'
            ORDER BY id LIMIT 1 FOR UPDATE", [$lectura, $validado['sha256']])->fetch(PDO::FETCH_ASSOC);
        if ($previa !== false) {
            $almacen->obtener($previa);
            return $this->evidencia_visible($previa, $almacen) + ['reutilizada' => true];
        }
        if ($reintento) {
            throw new RuntimeException('El identificador de esta lectura ya se utilizó. Agrega otra foto desde sus evidencias.', 409);
        }
        $fecha = $fila['fecha_programada'] ?? substr((string)$fila['fecha_lectura_campo'], 0, 10);
        _aguaban_cierre::exigir_periodo_abierto($this->link, (int)$fila['aguaban_punto_medicion_id'], $fecha);

        $clave = $almacen->guardar($validado);
        $creada = $this->insertar_evidencia($fila, $validado, $clave);
        return $this->evidencia_visible($creada, $almacen) + ['reutilizada' => false];
    }

    private function insertar_evidencia(array $lectura, array $archivo, string $clave): array
    {
        $campos = 'uuid,aguaban_lectura_id,aguaban_lectura_uuid,tipo_evidencia,sha256_hash,
            ruta_almacenamiento,tamano_bytes,mimetype,usuario_alta_id,usuario_update_id';
        $valores = [self::generar_uuid(), $lectura['id'], $lectura['uuid'], self::tipo_evidencia($archivo['mime']),
            $archivo['sha256'], 'medicion:' . $clave, $archivo['tamano'], $archivo['mime'], $this->usuarioId, $this->usuarioId];
        $campo = $this->sql("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
            AND TABLE_NAME='aguaban_lectura_evidencia' AND COLUMN_NAME='nombre_original'")->fetchColumn();
        if ($campo !== false) {
            $campos .= ',nombre_original';
            $valores[] = $archivo['nombre_original'];
        }
        $marcas = implode(',', array_fill(0, count($valores), '?'));
        $this->sql("INSERT INTO aguaban_lectura_evidencia($campos) VALUES($marcas)", $valores);
        return $this->sql('SELECT * FROM aguaban_lectura_evidencia WHERE id=?', [(int)$this->link->lastInsertId()])
            ->fetch(PDO::FETCH_ASSOC);
    }

    private static function tipo_evidencia(string $mime): string
    {
        return $mime === 'video/mp4' ? 'video' : 'foto';
    }

    private function evidencia_visible(array $fila, ?_aguaban_archivo_medicion $almacen): array
    {
        $disponible = false;
        if ($almacen !== null) {
            try {
                $almacen->obtener($fila, false);
                $disponible = true;
            } catch (RuntimeException) {
                // La descarga vuelve a comprobar tamaño y huella antes de abrir el archivo.
            }
        }
        return ['id' => (int)$fila['id'], 'nombre' => _aguaban_archivo_medicion::nombre($fila),
            'tipo_evidencia' => $fila['tipo_evidencia'], 'mimetype' => $fila['mimetype'],
            'tamano_bytes' => (int)$fila['tamano_bytes'], 'fecha_alta' => $fila['fecha_alta'], 'disponible' => $disponible];
    }

    private function lectura_accesible(int $id, string $accion, bool $bloquear = false): array
    {
        $this->acceso->exigir($accion);
        $sql = "SELECT id,uuid,aguaban_punto_medicion_id,fecha_programada,fecha_lectura_campo
            FROM aguaban_lectura WHERE id=? AND status='activo'";
        $fila = $this->sql($sql, [$id])->fetch(PDO::FETCH_ASSOC);
        if ($fila === false || (int)$fila['aguaban_punto_medicion_id'] <= 0) {
            throw new RuntimeException('La lectura no existe o no está disponible.', 404);
        }
        $punto = (int)$fila['aguaban_punto_medicion_id'];
        $this->acceso->punto($punto, $accion, $bloquear);
        if (!$bloquear) {
            return $fila;
        }
        $fila = $this->sql($sql . ' FOR UPDATE', [$id])->fetch(PDO::FETCH_ASSOC);
        if ($fila === false || (int)$fila['aguaban_punto_medicion_id'] !== $punto) {
            throw new RuntimeException('La lectura cambió. Vuelve a consultar el punto.', 409);
        }
        return $fila;
    }

    private function valida_medidor(int $punto, string $tipoPunto, ?int $medidor): void
    {
        if ($medidor === null) {
            if ($tipoPunto !== 'cisterna') {
                throw new InvalidArgumentException('Selecciona el medidor antes de guardar.', 422);
            }
            return;
        }
        $fila = $this->sql("SELECT id FROM aguaban_medidor WHERE id=? AND aguaban_punto_medicion_id=?
            AND status='activo' AND LOWER(TRIM(propietario)) IN ('aguaban','cliente') FOR SHARE",
            [$medidor, $punto])->fetchColumn();
        if ($fila === false) {
            throw new RuntimeException('El medidor debe estar activo y clasificado en este punto.', 409);
        }
    }

    private function insertar_lectura(int $punto, array $datos): array
    {
        $fecha = $datos['fecha_programada'];
        $this->sql("INSERT INTO aguaban_lectura(uuid,aguaban_punto_medicion_id,aguaban_medidor_id,adm_usuario_id,
            periodo_anio,periodo_mes,fecha_programada,fecha_lectura_campo,turno,lectura_actual,observaciones,
            metodo_captura,status_proceso,usuario_alta_id,usuario_update_id)
            VALUES(?,?,?,?,?,?,?,?,?,?,?,'manual','valida',?,?)",
            [$datos['uuid'], $punto, $datos['medidor_id'], $this->usuarioId, substr($fecha, 0, 4), substr($fecha, 5, 2),
                $fecha, $datos['fecha_lectura_campo'], $datos['turno'], $datos['lectura_actual'], $datos['observaciones'],
                $this->usuarioId, $this->usuarioId]);
        $id = (int)$this->link->lastInsertId();
        return $this->sql(self::SELECT_LECTURAS . ' WHERE l.id=?', [$id])->fetch(PDO::FETCH_ASSOC) + ['reutilizada' => false];
    }

    private function reintento(array $existente, array $datos, int $punto): array
    {
        if ((int)$existente['adm_usuario_id'] !== $this->usuarioId || (int)$existente['aguaban_punto_medicion_id'] !== $punto) {
            throw new RuntimeException('El identificador de captura ya está en uso.', 409);
        }
        $original = array_intersect_key($existente, $datos);
        $original['medidor_id'] = $original['medidor_id'] === null ? null : (int)$original['medidor_id'];
        $revision = $this->sql('SELECT valor_anterior FROM aguaban_medicion_lectura_revision
            WHERE lectura_id=? ORDER BY id LIMIT 1', [$existente['id']])->fetch(PDO::FETCH_ASSOC);
        if ($revision !== false) {
            $original['lectura_actual'] = $revision['valor_anterior'];
        }
        if (array_replace($datos, $original) !== $datos) {
            throw new RuntimeException('La captura cambió respecto al intento anterior.', 409);
        }
        return $existente + ['reutilizada' => true];
    }

    private static function datos(array $datos): array
    {
        if (array_diff(array_keys($datos), self::CAMPOS_CAPTURA) !== []) {
            throw new InvalidArgumentException('La solicitud contiene datos de captura no reconocidos.', 422);
        }
        $fecha = self::fecha($datos['fecha_programada'] ?? null);
        $turno = $datos['turno'] ?? null;
        if (!in_array($turno, ['manana', 'tarde'], true)) {
            throw new InvalidArgumentException('Selecciona el turno de mañana o tarde.', 422);
        }
        $observaciones = $datos['observaciones'] ?? '';
        if (!is_string($observaciones) || !mb_check_encoding($observaciones, 'UTF-8') || mb_strlen($observaciones) > 2000) {
            throw new InvalidArgumentException('Las observaciones admiten hasta 2,000 caracteres.', 422);
        }
        return ['uuid' => self::uuid($datos['uuid'] ?? null), 'medidor_id' => self::medidor($datos['medidor_id'] ?? null),
            'fecha_programada' => $fecha, 'fecha_lectura_campo' => self::hora_captura($datos['fecha_lectura_campo'] ?? null, $fecha),
            'turno' => $turno, 'lectura_actual' => self::decimal($datos['lectura_actual'] ?? null),
            'observaciones' => trim($observaciones) === '' ? null : trim($observaciones)];
    }

    private static function fecha(mixed $texto): string
    {
        if (!is_string($texto)) {
            throw new InvalidArgumentException('Ingresa una fecha válida en formato AAAA-MM-DD.', 422);
        }
        return _aguaban_consumo::fecha($texto)->format('Y-m-d');
    }

    private static function hora_captura(mixed $texto, string $fechaProgramada): string
    {
        if (!is_string($texto) || !preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(?::\d{2})?\z/D', $texto)) {
            throw new InvalidArgumentException('Ingresa la fecha y hora efectiva de la lectura.', 422);
        }
        $texto = str_replace('T', ' ', $texto);
        $texto .= strlen($texto) === 16 ? ':00' : '';
        $hora = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $texto);
        if ($hora === false || $hora->format('Y-m-d H:i:s') !== $texto || substr($texto, 0, 10) !== $fechaProgramada) {
            throw new InvalidArgumentException('La hora de captura debe corresponder al día de la lectura.', 422);
        }
        return $texto;
    }

    private static function decimal(mixed $valor): string
    {
        if (!is_string($valor) && !is_int($valor)) {
            throw new InvalidArgumentException('Ingresa la lectura en texto decimal o como entero.', 422);
        }
        return _aguaban_consumo::volumen(_aguaban_consumo::litros(str_replace(',', '.', trim((string)$valor))));
    }

    private static function medidor(mixed $id): ?int
    {
        if ($id === null || $id === '') {
            return null;
        }
        $valor = is_string($id) || is_int($id)
            ? filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
        if ($valor === false) {
            throw new InvalidArgumentException('El medidor no es válido.', 422);
        }
        return $valor;
    }

    private static function uuid(mixed $texto): string
    {
        if (!is_string($texto) || !preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/iD', $texto)) {
            throw new InvalidArgumentException('El identificador de captura debe ser un UUID válido.', 422);
        }
        return strtolower($texto);
    }

    public static function generar_uuid(): string
    {
        $datos = random_bytes(16);
        $datos[6] = chr((ord($datos[6]) & 0x0f) | 0x40);
        $datos[8] = chr((ord($datos[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($datos), 4));
    }

    private function pagina(string $sql, array $parametros, int $limite, int $offset): array
    {
        if ($limite < 1 || $limite > 100 || $offset < 0 || $offset > 100000) {
            throw new InvalidArgumentException('La paginación indicada no es válida.', 422);
        }
        $maximo = $limite + 1;
        $filas = $this->sql("$sql LIMIT $maximo OFFSET $offset", $parametros)->fetchAll(PDO::FETCH_ASSOC);
        $siguiente = count($filas) > $limite && ($offset + $limite) <= 100000 ? $offset + $limite : null;
        return ['registros' => array_slice($filas, 0, $limite), 'siguiente' => $siguiente];
    }

    private function almacen(): _aguaban_archivo_medicion
    {
        try {
            return $this->almacenPrivado ??= _aguaban_archivo_medicion::configurado();
        } catch (RuntimeException) {
            throw new RuntimeException('El almacén privado de medición no está disponible.', 503);
        }
    }

    private function sql(string $sql, array $valores = []): PDOStatement
    {
        $consulta = $this->link->prepare($sql);
        if (!$consulta || !$consulta->execute($valores)) {
            throw new RuntimeException('No se pudo completar la operación de medición.', 503);
        }
        return $consulta;
    }

    private function transaccion(Closure $operacion, ?Closure $alRevertir = null): array
    {
        if ($this->link->inTransaction() || !$this->link->beginTransaction()) {
            throw new RuntimeException('No se pudo iniciar la operación de medición.', 503);
        }
        $termino = false;
        try {
            $resultado = $operacion();
            $termino = true;
            if (!$this->link->commit()) {
                throw new RuntimeException('No se pudo confirmar el guardado de medición.', 503);
            }
            return $resultado;
        } catch (Throwable $error) {
            if ($this->link->inTransaction() && $this->link->rollBack() && !$termino) {
                $alRevertir?->__invoke();
            }
            if ($error instanceof PDOException && in_array((int)($error->errorInfo[1] ?? 0), [1062, 1205, 1213], true)) {
                throw new RuntimeException('La lectura cambió durante el guardado. Vuelve a intentarlo.', 409);
            }
            throw $error;
        }
    }
}
