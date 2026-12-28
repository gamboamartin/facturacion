<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use Closure;
use InvalidArgumentException;
use PDO;
use PDOException;
use PDOStatement;
use RuntimeException;

/** Entrega el cierre de Medición al flujo nativo de prefacturas y RF-04. */
final class _aguaban_prefactura
{
    private _aguaban_medicion_acceso $acceso;
    private _aguaban_cierre $cierres;
    private _aguaban_captura $captura;
    private fc_prefactura $prefacturas;

    public function __construct(private readonly PDO $link, private readonly int $usuario)
    {
        $this->acceso = new _aguaban_medicion_acceso($link, $usuario);
        $this->cierres = new _aguaban_cierre($link, $usuario);
        $this->captura = new _aguaban_captura($link, $usuario);
        $this->prefacturas = new fc_prefactura($link, $usuario);
    }

    public function asociar(int $cierreId, array $datos): array
    {
        if (array_keys($datos) === ['captura'] && is_array($datos['captura'])) {
            return $this->crear_borrador($cierreId, $datos['captura']);
        }
        if (array_diff(array_keys($datos), ['prefactura_id', 'partida'])) {
            throw new InvalidArgumentException('Revisa los datos de la asociación.');
        }
        $prefacturaId = _aguaban_medicion::id($datos['prefactura_id'] ?? null, 'La prefactura');
        $partida = _aguaban_medicion::id($datos['partida'] ?? null, 'La posición del concepto');
        return $this->con_bloqueo($prefacturaId, fn(): array => $this->asociar_borrador($cierreId, $prefacturaId, $partida));
    }

    /** Registra el origen adicional del enlace junto con la partida y el folio nativos. */
    public function crear_borrador(int $cierreId, array $captura, ?callable $registrarEnlace = null): array
    {
        $cierre = $this->cierre($cierreId, 'preparar_prefactura');
        if ($this->relacion($cierreId) !== null) {
            throw new RuntimeException('Este cierre ya tiene una prefactura. Consulta su asociación.', 409);
        }
        if (!is_array($captura['partidas'] ?? null) || !array_is_list($captura['partidas'])
            || count($captura['partidas']) !== 1 || !is_array($captura['partidas'][0])) {
            throw new InvalidArgumentException('Para crear desde un cierre, envía la captura de un solo concepto.');
        }
        if ($registrarEnlace === null) {
            $captura['partidas'][0]['cantidad'] = $cierre['volumen_m3'];
        }
        $borrador = $this->prefacturas->crear($captura, function (array $registro) use ($cierre, $cierreId, $registrarEnlace): void {
            $this->guarda_vinculo($cierreId, $registro['id'], 1);
            if ($registrarEnlace !== null) {
                $registrarEnlace($registro);
            }
            $this->valida_partida($cierre, $registro, 1);
        });
        return ['cierre_id' => $cierreId, 'prefactura_id' => $borrador['id'], 'codigo' => $borrador['codigo'],
            'partida' => 1, 'revision' => $borrador['revision'], 'creada' => true];
    }

    private function asociar_borrador(int $cierreId, int $prefacturaId, int $partida): array
    {
        $this->link->beginTransaction();
        try {
            (new _prefactura_validacion($this->link, $this->usuario))->bloquear_operacion_documento();
            $this->sql('SELECT id FROM fc_prefactura WHERE id = ? FOR UPDATE', [$prefacturaId]);
            $cierre = $this->cierre($cierreId, 'preparar_prefactura');
            $prefactura = $this->prefacturas->obtener($prefacturaId, 'modifica_bd');
            $this->valida_partida($cierre, $prefactura, $partida);
            $this->exigir_borrador_sin_revision($prefactura);
            $resultado = $this->guarda_vinculo($cierreId, $prefacturaId, $partida);
            $this->link->commit();
            return $resultado;
        } finally {
            if ($this->link->inTransaction()) {
                $this->link->rollBack();
            }
        }
    }

    public static function asociada(PDO $link, int $prefactura): bool
    {
        $tabla = $link->query("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME = 'aguaban_medicion_prefactura'")->fetchColumn();
        if ($tabla === false) {
            return false;
        }
        $consulta = $link->prepare('SELECT 1 FROM aguaban_medicion_prefactura WHERE prefactura_id = ? LIMIT 1');
        $consulta->execute([$prefactura]);
        return $consulta->fetchColumn() !== false;
    }

    public static function exigir_envio_vigente(PDO $link, int $prefactura, int $revision): void
    {
        if (!self::asociada($link, $prefactura)) {
            return;
        }
        $consulta = $link->prepare("SELECT 1 FROM aguaban_medicion_prefactura a
            LEFT JOIN fc_prefactura_validacion_solicitud v ON v.id=a.solicitud_id
            WHERE a.prefactura_id=? AND (a.revision_envio IS NULL OR a.revision_envio<>?
                OR v.id IS NULL OR v.estado IN ('invalidada','devuelta')) LIMIT 1");
        $consulta->execute([$prefactura, $revision]);
        if ($consulta->fetchColumn() !== false) {
            throw new RuntimeException('Envía la versión vigente desde Medición para conservar el cierre y sus evidencias.', 409);
        }
    }

    private function guarda_vinculo(int $cierre, int $prefactura, int $partida): array
    {
        $previo = $this->relacion($cierre);
        if ($previo !== null && (int)$previo['prefactura_id'] === $prefactura && (int)$previo['partida'] === $partida) {
            return $previo + ['reutilizado' => true];
        }
        if ($previo !== null) {
            throw new RuntimeException('El cierre ya está asociado a una partida de prefactura.', 409);
        }
        try {
            $this->sql('INSERT INTO aguaban_medicion_prefactura (cierre_id,prefactura_id,partida,usuario_id)
                        VALUES (?,?,?,?)', [$cierre, $prefactura, $partida, $this->usuario]);
        } catch (PDOException $error) {
            if ((int)($error->errorInfo[1] ?? 0) === 1062) {
                throw new RuntimeException('La partida o el cierre se asociaron en otra operación.', 409);
            }
            throw $error;
        }
        return ['cierre_id' => $cierre, 'prefactura_id' => $prefactura, 'partida' => $partida, 'reutilizado' => false];
    }

    public function opciones(int $cierreId): array
    {
        $this->cierre($cierreId, 'enviar_prefactura');
        $vinculo = $this->relacion($cierreId);
        if ($vinculo === null) {
            return ['prefactura_id' => null, 'etapas' => [], 'evidencias' => []];
        }
        $id = (int)$vinculo['prefactura_id'];
        $prefactura = $this->prefacturas->obtener($id);
        $evidencias = $this->evidencias_autorizadas($prefactura);
        $etapas = (new _prefactura_validacion($this->link, $this->usuario))->etapas_carga_prefactura($id);
        return [
            'prefactura_id' => $id,
            'solicitud_id' => $vinculo['solicitud_id'],
            'solicitud_estado' => $this->estado_solicitud($vinculo, (int)$prefactura['revision']),
            'etapas' => array_map(static fn(array $e): array => [
                'codigo' => $e['codigo'], 'nombre' => $e['nombre'], 'documentos' => $e['evidencia']['documentos'] ?? [],
            ], $etapas),
            'evidencias' => array_values($evidencias),
        ];
    }

    private function estado_solicitud(array $vinculo, int $revision): ?string
    {
        if ($vinculo['solicitud_id'] === null) {
            return null;
        }
        if ((int)$vinculo['revision_envio'] !== $revision) {
            return 'invalidada';
        }
        return $this->sql('SELECT estado FROM fc_prefactura_validacion_solicitud WHERE id=?',
            [$vinculo['solicitud_id']])->fetchColumn() ?: null;
    }

    public function enriquecer(array $resultado): array
    {
        $ids = array_column($resultado['registros'], 'id');
        if ($ids === []) {
            return $resultado;
        }
        $marcas = implode(',', array_fill(0, count($ids), '?'));
        $filas = $this->sql("SELECT cierre_id,prefactura_id,solicitud_id FROM aguaban_medicion_prefactura
            WHERE cierre_id IN ($marcas)", $ids)->fetchAll(PDO::FETCH_ASSOC);
        $vinculos = array_column($filas, null, 'cierre_id');
        foreach ($resultado['registros'] as &$registro) {
            $vinculo = $vinculos[$registro['id']] ?? [];
            $registro['prefactura_id'] = isset($vinculo['prefactura_id']) ? (int)$vinculo['prefactura_id'] : null;
            $registro['solicitud_id'] = isset($vinculo['solicitud_id']) ? (int)$vinculo['solicitud_id'] : null;
        }
        unset($registro);
        return $resultado;
    }

    public function borradores(int $puntoId): array
    {
        $punto = $this->acceso->punto($puntoId, 'preparar_prefactura');
        (new _prefactura_acceso($this->link, $this->usuario))->exigir('lista');
        if (empty($punto['com_cliente_id'])) {
            return ['registros' => []];
        }
        $filas = $this->sql("SELECT p.id,p.codigo,p.fecha,p.captura,p.huella
            FROM fc_prefactura p JOIN com_sucursal s ON s.id = p.com_sucursal_id
            LEFT JOIN fc_prefactura_factura f ON f.prefactura_id = p.id
            WHERE s.com_cliente_id = ? AND p.estado = 'borrador' AND f.factura_id IS NULL
            ORDER BY p.id DESC LIMIT 30", [$punto['com_cliente_id']])->fetchAll(PDO::FETCH_ASSOC);
        return ['registros' => array_map($this->borrador_dto(...), $filas)];
    }

    private function borrador_dto(array $fila): array
    {
        $captura = json_decode($fila['captura'], true, 64, JSON_THROW_ON_ERROR);
        if (!is_array($captura) || !hash_equals($fila['huella'], _prefactura::huella($captura))) {
            throw new RuntimeException('La captura de la prefactura no es consistente.');
        }
        $partidas = [];
        foreach ($captura['partidas'] as $posicion => $partida) {
            $partidas[] = ['posicion' => $posicion + 1, 'descripcion' => $partida['descripcion'],
                'cantidad' => $partida['cantidad']];
        }
        return ['id' => (int)$fila['id'], 'codigo' => $fila['codigo'], 'fecha' => $fila['fecha'], 'partidas' => $partidas];
    }

    public function enviar(int $cierreId, array $datos): array
    {
        $this->cierre($cierreId, 'enviar_prefactura');
        $vinculo = $this->relacion($cierreId);
        if ($vinculo === null) {
            throw new RuntimeException('Asocia el cierre a la prefactura antes de enviarla.', 409);
        }
        return $this->con_bloqueo((int)$vinculo['prefactura_id'],
            fn(): array => $this->enviar_borrador((int)$vinculo['prefactura_id'], $datos));
    }

    private function enviar_borrador(int $id, array $datos): array
    {
        if (array_diff(array_keys($datos), ['asignaciones'])) {
            throw new InvalidArgumentException('Revisa la selección de evidencias.');
        }
        $prefactura = $this->prefacturas->obtener($id);
        $candidatas = $this->evidencias_autorizadas($prefactura);
        $revision = (int)$prefactura['revision'];
        $previo = $this->revision_reutilizable($id, $revision);
        if ($previo !== null) {
            return ['solicitud_id' => $previo, 'prefactura_id' => $id, 'reutilizado' => true];
        }
        [$evidencias, $rutas] = $this->archivos($datos['asignaciones'] ?? [], $candidatas);
        $resultado = (new _prefactura_validacion($this->link, $this->usuario, $this->almacen_origen($rutas)))
            ->enviar($id, $revision, evidencias: $evidencias, storageRoot: $this->directorio(),
                registrarOrigen: fn(int $solicitud, int $version) => $this->registra_revision($id, $solicitud, $version));
        return ['prefactura_id' => $id, 'solicitud_id' => (int)$resultado['solicitud']['id'], 'reutilizado' => false];
    }

    private function revision_reutilizable(int $id, int $revision): ?int
    {
        $valor = $this->sql("SELECT v.id FROM aguaban_medicion_prefactura a
            JOIN fc_prefactura_validacion_solicitud v ON v.id = a.solicitud_id
            WHERE a.prefactura_id = ? AND a.revision_envio = ? AND v.estado IN ('en_revision','aprobada','exceptuada')
            LIMIT 1", [$id, $revision])->fetchColumn();
        return $valor === false ? null : (int)$valor;
    }

    private function registra_revision(int $id, int $solicitud, int $revision): void
    {
        $this->sql('UPDATE aguaban_medicion_prefactura SET solicitud_id = ?, revision_envio = ? WHERE prefactura_id = ?',
            [$solicitud, $revision, $id]);
    }

    private function evidencias_autorizadas(array $prefactura): array
    {
        $candidatas = [];
        $asociaciones = $this->sql('SELECT cierre_id,partida FROM aguaban_medicion_prefactura
            WHERE prefactura_id = ? ORDER BY partida', [$prefactura['id']])->fetchAll(PDO::FETCH_ASSOC);
        foreach ($asociaciones as $asociacion) {
            $cierre = $this->cierre((int)$asociacion['cierre_id'], 'enviar_prefactura');
            $this->valida_partida($cierre, $prefactura, (int)$asociacion['partida']);
            foreach ($cierre['snapshot']['evidencias'] ?? [] as $item) {
                $indice = (int)$item['id'];
                $candidatas[$indice] = $item + ['nombre' => "Evidencia $indice · ".$cierre['desde'].' a '.$cierre['hasta']];
            }
        }
        return $candidatas;
    }

    private function archivos(mixed $asignaciones, array $candidatas): array
    {
        if (!is_array($asignaciones) || count($asignaciones) > 200) {
            throw new InvalidArgumentException('La selección de evidencias no es válida.');
        }
        $archivos = [];
        $rutas = [];
        foreach ($asignaciones as $id => $seleccion) {
            if (!is_array($seleccion) || array_diff(array_keys($seleccion), ['etapa', 'documento_codigo'])) {
                throw new InvalidArgumentException('Revisa la etapa y el tipo de documento de la evidencia.');
            }
            $etapa = $seleccion['etapa'] ?? '';
            if ($etapa === '') {
                continue;
            }
            [$archivo, $ruta] = $this->archivo_expediente(_aguaban_medicion::id($id), $seleccion, $candidatas);
            $archivos[] = $archivo;
            $rutas[$ruta['ruta']] = $ruta['sha256'];
        }
        return [$archivos, $rutas];
    }

    private function archivo_expediente(int $id, array $seleccion, array $candidatas): array
    {
        if (!isset($candidatas[$id])) {
            throw new RuntimeException('La evidencia no pertenece a un cierre asociado a esta prefactura.', 404);
        }
        $origen = $candidatas[$id];
        $ruta = $this->captura->descargar((int)$origen['lectura_id'], $id);
        if (!is_string($origen['sha256'] ?? null) || !hash_equals($origen['sha256'], $ruta['sha256'])) {
            throw new RuntimeException('La evidencia cambió desde el cierre. Debe verificarse antes del envío.', 409);
        }
        $archivo = ['error' => UPLOAD_ERR_OK, 'size' => $ruta['tamano'], 'name' => $ruta['nombre'],
            'tmp_name' => $ruta['ruta']];
        return [['etapa' => $seleccion['etapa'], 'documento_codigo' => $seleccion['documento_codigo'] ?? null,
            'archivo' => $archivo], $ruta];
    }

    private function almacen_origen(array $rutas): Closure
    {
        return static fn(string $root): _prefactura_evidencia_archivo => new _prefactura_evidencia_archivo(
            $root,
            static fn(string $ruta): bool => isset($rutas[$ruta]) && realpath($ruta) === $ruta
                && hash_equals($rutas[$ruta], (string)hash_file('sha256', $ruta)),
            static fn(string $ruta, string $destino): bool => isset($rutas[$ruta]) && copy($ruta, $destino),
            aceptaVideoPrivado: true
        );
    }

    private function cierre(int $id, string $accion): array
    {
        $cierre = $this->cierres->obtener($id);
        $this->acceso->punto((int)$cierre['punto_id'], $accion);
        return $cierre;
    }

    private function valida_partida(array $cierre, array $prefactura, int $partida): void
    {
        if ($prefactura['estado'] !== 'borrador' || $prefactura['fc_factura_id'] !== null) {
            throw new RuntimeException('Selecciona una prefactura en borrador y sin factura vinculada.', 409);
        }
        $punto = $this->acceso->punto((int)$cierre['punto_id'], 'lista');
        if ((int)$punto['com_cliente_id'] <= 0
            || (int)$punto['com_cliente_id'] !== (int)$prefactura['snapshot']['receptor']['id']) {
            throw new RuntimeException('El receptor de la prefactura debe corresponder al punto de medición.', 409);
        }
        $concepto = $prefactura['partidas'][$partida - 1] ?? [];
        $origen = $this->origen_servicio((int)$cierre['id']);
        if ($origen !== null) {
            $this->validar_servicio($cierre, $concepto, $origen);
            return;
        }
        $cantidad = (string)($concepto['cantidad'] ?? '');
        if ($cantidad === '' || $this->decimal($cantidad) !== $this->decimal((string)$cierre['volumen_m3'])) {
            throw new RuntimeException('La cantidad del concepto debe coincidir con el volumen del cierre.', 409);
        }
    }

    /** La instalación de Mediciones puede operar sin el módulo de enlace. */
    private function origen_servicio(int $cierre): ?array
    {
        $instalado = $this->sql("SELECT 1 FROM information_schema.TABLES
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='aguaban_enlace_origen'", [])->fetchColumn();
        if (!$instalado) {
            return null;
        }
        $fila = $this->sql('SELECT o.volumen_m3,o.precio_m3,o.importe_servicio,r.com_producto_id,r.iva_incluido
            FROM aguaban_enlace_origen o JOIN aguaban_enlace_regla r ON r.id=o.regla_id
            WHERE o.cierre_id=?', [$cierre])->fetch(PDO::FETCH_ASSOC);
        return $fila ?: null;
    }

    /** Al enviar a RF-04 se contrasta el concepto con el origen congelado, incluso si cambió la vigencia. */
    private function validar_servicio(array $cierre, array $concepto, array $origen): void
    {
        $importe = $this->importe_original($origen, $concepto);
        $concepto += ['com_producto_id' => 0, 'unidad' => '', 'cantidad' => '', 'valor_unitario' => '', 'descuento' => ''];
        if ($this->decimal((string)$cierre['volumen_m3']) !== $this->decimal($origen['volumen_m3'])
            || $importe !== $origen['importe_servicio']
            || (int)$concepto['com_producto_id'] !== (int)$origen['com_producto_id']
            || !str_starts_with($concepto['unidad'], 'E48 ')
            || $this->decimal($concepto['cantidad']) !== '1'
            || $this->decimal($concepto['valor_unitario']) !== $this->decimal($importe)
            || $this->decimal($concepto['descuento']) !== '0') {
            throw new RuntimeException('La partida de servicio debe conservar el importe y los datos de su cierre.', 409);
        }
    }

    private function importe_original(array $origen, array $concepto): string
    {
        $volumen = $origen['volumen_m3'];
        $tarifa = $origen['precio_m3'];
        if (!(int)$origen['iva_incluido']) {
            return _aguaban_enlace_tarifa::importe($volumen, $tarifa);
        }
        try {
            $base = _aguaban_enlace_tarifa::base_iva_incluido($volumen, $tarifa, $concepto);
            _aguaban_enlace_tarifa::validar_total($volumen, $tarifa, $concepto);
            return $base;
        } catch (InvalidArgumentException $error) {
            throw new RuntimeException('La partida debe conservar el IVA y el total originales del cierre.', 409, $error);
        }
    }

    private function decimal(string $valor): string
    {
        return str_contains($valor, '.') ? rtrim(rtrim($valor, '0'), '.') : $valor;
    }

    private function exigir_borrador_sin_revision(array $prefactura): void
    {
        $estado = $this->sql("SELECT estado FROM fc_prefactura_validacion_solicitud
            WHERE prefactura_id = ? AND tipo_documento = 'prefactura' ORDER BY id DESC LIMIT 1",
            [$prefactura['id']])->fetchColumn();
        if (in_array($estado, ['en_revision', 'aprobada', 'exceptuada'], true)) {
            throw new RuntimeException('La prefactura ya está en revisión o autorizada.', 409);
        }
    }

    private function relacion(int $id): ?array
    {
        return $this->sql('SELECT * FROM aguaban_medicion_prefactura WHERE cierre_id = ?', [$id])
            ->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    private function con_bloqueo(int $id, Closure $operacion): array
    {
        $base = (string)$this->link->query('SELECT DATABASE()')->fetchColumn();
        $clave = 'aguaban:prefactura:'.substr(hash('sha256', $base.':'.$id), 0, 40);
        if ((int)$this->sql('SELECT GET_LOCK(?, 5)', [$clave])->fetchColumn() !== 1) {
            throw new RuntimeException('Otra operación está preparando la misma prefactura. Intenta nuevamente.', 409);
        }
        try {
            return $operacion();
        } finally {
            $this->sql('SELECT RELEASE_LOCK(?)', [$clave]);
        }
    }

    private function directorio(): string
    {
        $config = new \config\generales();
        return _prefactura_evidencia_http::directorio((string)$config->path_base, $config->path_evidencias_prefactura ?? null);
    }

    private function sql(string $sql, array $datos): PDOStatement
    {
        $consulta = $this->link->prepare($sql);
        $consulta->execute($datos);
        return $consulta;
    }
}
