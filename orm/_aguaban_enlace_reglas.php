<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use Closure;
use InvalidArgumentException;
use PDO;
use PDOStatement;
use RuntimeException;

/** Reglas de un punto y una vigencia. El historial de reglas no se sobrescribe. */
final class _aguaban_enlace_reglas
{
    private _aguaban_enlace_acceso $acceso;
    private _aguaban_medicion_acceso $medicion;
    private fc_prefactura $prefacturas;

    public function __construct(private readonly PDO $link, private readonly int $usuario)
    {
        $this->acceso = new _aguaban_enlace_acceso($link, $usuario);
        $this->medicion = new _aguaban_medicion_acceso($link, $usuario);
        $this->prefacturas = new fc_prefactura($link, $usuario);
    }

    public function catalogos(): array
    {
        $this->acceso->exigir('configurar');
        $this->medicion->exigir('lista');
        [$alcance, $parametros] = $this->medicion->alcance();
        $puntos = $this->sql("SELECT p.id,p.codigo,p.descripcion,p.com_cliente_id
            FROM aguaban_punto_medicion p
            JOIN com_cliente c ON c.id=p.com_cliente_id AND c.status='activo'
            WHERE p.status='activo' AND p.tipo_punto<>'cisterna' AND ($alcance)
            ORDER BY p.codigo,p.id", $parametros)->fetchAll(PDO::FETCH_ASSOC);
        $catalogos = $this->prefacturas->catalogos();
        $clientes = array_map('intval', array_column($puntos, 'com_cliente_id'));
        $catalogos['com_sucursal'] = array_values(array_filter($catalogos['com_sucursal'],
            static fn(array $s): bool => in_array((int)$s['cliente_id'], $clientes, true)));
        $catalogos['com_producto'] = array_values(array_filter($catalogos['com_producto'], self::es_servicio(...)));
        $tablas = array_map(static fn(string $campo): string => substr($campo, 0, -3), _prefactura::CABECERA_IDS);
        return ['puntos' => $puntos] + array_intersect_key($catalogos, array_flip([...$tablas, 'com_producto']));
    }

    public function reglas(): array
    {
        $this->acceso->exigir('configurar');
        $this->medicion->exigir('lista');
        [$alcance, $parametros] = $this->medicion->alcance();
        $filas = $this->sql("SELECT r.* FROM aguaban_enlace_regla r
            JOIN aguaban_punto_medicion p ON p.id=r.punto_id
            WHERE $alcance ORDER BY r.vigente_desde DESC,r.id DESC", $parametros)->fetchAll(PDO::FETCH_ASSOC);
        return array_map(self::dto(...), $filas);
    }

    public function guardar(array $datos): array
    {
        return $this->transaccion(function () use ($datos): array {
            $regla = $this->normalizar($datos);
            $this->acotar_anterior($regla, $datos['sustituye_regla_id'] ?? null);
            $this->validar_vigencia($regla);
            $this->validar_configuracion($regla);
            $this->sql('INSERT INTO aguaban_enlace_regla
                (servicio,punto_id,com_cliente_id,com_producto_id,cabecera,vigente_desde,vigente_hasta,fecha_tarifa,precio_m3,iva_incluido,estado,usuario_id)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?)', [
                $regla['servicio'], $regla['punto_id'], $regla['com_cliente_id'], $regla['com_producto_id'],
                json_encode($regla['cabecera'], JSON_THROW_ON_ERROR), $regla['vigente_desde'],
                $regla['vigente_hasta'], $regla['fecha_tarifa'], $regla['precio_m3'], $regla['iva_incluido'],
                $regla['estado'], $this->usuario,
            ]);
            return $this->regla((int)$this->link->lastInsertId());
        });
    }

    public function cambiar_estado(int $id, string $estado): array
    {
        return $this->transaccion(function () use ($id, $estado): array {
            $regla = $this->regla($id);
            $punto = $this->medicion->punto($regla['punto_id'], 'lista', true);
            $regla['estado'] = self::estado($estado);
            if ($estado === 'activo') {
                $this->validar_punto($punto, $regla['com_cliente_id']);
                $this->validar_vigencia($regla);
                $this->validar_configuracion($regla);
            }
            $this->sql('UPDATE aguaban_enlace_regla SET estado=? WHERE id=?', [$estado, $id]);
            return $regla;
        });
    }

    public function aplicable(array $cierre, string $fecha): array
    {
        $punto = $this->medicion->punto($cierre['punto_id'], 'lista', $this->link->inTransaction());
        $this->validar_punto($punto);
        $bloqueo = $this->link->inTransaction() ? ' FOR SHARE' : '';
        $filas = $this->sql("SELECT * FROM aguaban_enlace_regla
            WHERE punto_id=? AND com_cliente_id=? AND estado='activo'
            AND vigente_desde<=CASE WHEN fecha_tarifa='emision' THEN ? ELSE ? END
            AND (vigente_hasta IS NULL OR vigente_hasta>=CASE WHEN fecha_tarifa='emision' THEN ? ELSE ? END)$bloqueo",
            [$punto['id'], $punto['com_cliente_id'], $fecha, $cierre['hasta'], $fecha, $cierre['hasta']])->fetchAll(PDO::FETCH_ASSOC);
        if (count($filas) !== 1) {
            throw new RuntimeException('Se requiere una sola regla vigente para la fecha de tarifa y el receptor del punto.', 409);
        }
        return self::dto($filas[0]);
    }

    /** El enlace determina el precio del servicio. Prefacturas valida la captura y calcula impuestos. */
    public function captura(array $regla, string $volumen, string $fecha, string $hasta): array
    {
        $fechaTarifa = $regla['fecha_tarifa'] === 'fin_periodo' ? $hasta : $fecha;
        $resultado = $this->captura_comercial($regla, $fecha, $volumen);
        $precio = $resultado['datos']['partidas'][0]['valor_unitario'];
        return $resultado + ['importe_servicio' => $precio, 'fecha_tarifa' => $fechaTarifa];
    }

    /** Comprueba la cabecera y el concepto sin suponer un consumo para el periodo. */
    private function validar_configuracion(array $regla): void
    {
        $this->captura_comercial($regla, $regla['vigente_desde'], null);
    }

    private function captura_comercial(array $regla, string $fecha, ?string $volumen): array
    {
        $catalogos = $this->prefacturas->catalogos();
        $producto = self::buscar($catalogos['com_producto'], $regla['com_producto_id'], 'producto');
        $sucursal = self::buscar($catalogos['com_sucursal'], $regla['cabecera']['com_sucursal_id'], 'sucursal');
        if ((int)$sucursal['cliente_id'] !== $regla['com_cliente_id']) {
            throw new RuntimeException('La sucursal debe pertenecer al receptor del punto.', 409);
        }
        if (!self::es_servicio($producto)) {
            throw new InvalidArgumentException('El producto debe usar la unidad de servicio E48.');
        }
        $precio = '1';
        if ($volumen !== null && !$regla['iva_incluido']) {
            $precio = _aguaban_enlace_tarifa::importe($volumen, $regla['precio_m3']);
        }
        $datos = ['cabecera' => $regla['cabecera'] + ['fecha' => $fecha], 'partidas' => [[
            'com_producto_id' => $regla['com_producto_id'], 'cantidad' => '1', 'valor_unitario' => $precio,
        ]]];
        if ($regla['iva_incluido']) {
            return $this->captura_con_iva($datos, $catalogos, $regla['precio_m3'], $volumen);
        }
        if ($precio === '0.0000') {
            throw new InvalidArgumentException('El importe del servicio debe ser mayor que cero con cuatro decimales.');
        }
        return ['datos' => $datos, 'captura' => (new _prefactura())->normalizar($datos, $catalogos)];
    }

    /** La primera normalización consulta el impuesto efectivo sin usar el importe bruto como base. */
    private function captura_con_iva(array $datos, array $catalogos, string $tarifa, ?string $volumen): array
    {
        $modelo = new _prefactura();
        $captura = $modelo->normalizar($datos, $catalogos);
        $partida = $captura['partidas'][0];
        if ($volumen === null) {
            _aguaban_enlace_tarifa::tasa_iva($partida);
            return compact('datos', 'captura');
        }
        $base = _aguaban_enlace_tarifa::base_iva_incluido($volumen, $tarifa, $partida);
        if ($base === '0.0000') {
            throw new InvalidArgumentException('El importe del servicio con IVA debe ser mayor que cero.');
        }
        $datos['partidas'][0]['valor_unitario'] = $base;
        $captura = $modelo->normalizar($datos, $catalogos);
        _aguaban_enlace_tarifa::validar_total($volumen, $tarifa, $captura['partidas'][0]);
        return compact('datos', 'captura');
    }

    private function normalizar(array $datos): array
    {
        $campos = ['servicio', 'punto_id', 'com_producto_id', 'cabecera', 'vigente_desde', 'vigente_hasta',
            'fecha_tarifa', 'precio_m3', 'iva_incluido', 'estado', 'sustituye_regla_id'];
        if (array_diff(array_keys($datos), $campos)) {
            throw new InvalidArgumentException('La regla contiene campos desconocidos.');
        }
        $servicio = _aguaban_medicion::texto($datos['servicio'] ?? null, 120);
        if ($servicio === '') {
            throw new InvalidArgumentException('Indica el servicio.');
        }
        $puntoId = _aguaban_medicion::id($datos['punto_id'] ?? null, 'El punto');
        $punto = $this->medicion->punto($puntoId, 'lista', true);
        $this->validar_punto($punto);
        $datos += ['fecha_tarifa' => 'fin_periodo', 'estado' => 'activo', 'iva_incluido' => 0];
        if (!in_array($datos['iva_incluido'], [0, 1, '0', '1'], true)) {
            throw new InvalidArgumentException('Indica si la tarifa incluye IVA.');
        }
        $tarifa = $datos['fecha_tarifa'];
        if (!in_array($tarifa, ['fin_periodo', 'emision'], true)) {
            throw new InvalidArgumentException('Selecciona la fecha de referencia de la tarifa.');
        }
        return [
            'servicio' => $servicio, 'punto_id' => $puntoId, 'com_cliente_id' => (int)$punto['com_cliente_id'],
            'com_producto_id' => _aguaban_medicion::id($datos['com_producto_id'] ?? null, 'El producto'),
            'cabecera' => self::cabecera($datos['cabecera'] ?? null),
            'fecha_tarifa' => $tarifa, 'precio_m3' => _aguaban_enlace_tarifa::precio($datos['precio_m3'] ?? null),
            'estado' => self::estado($datos['estado']), 'iva_incluido' => (int)$datos['iva_incluido'],
        ] + self::vigencia($datos);
    }

    private static function vigencia(array $datos): array
    {
        $desde = self::fecha($datos['vigente_desde'] ?? null);
        $hasta = $datos['vigente_hasta'] ?? null;
        $hasta = $hasta === null || $hasta === '' ? null : self::fecha($hasta);
        if ($hasta !== null && $hasta < $desde) {
            throw new InvalidArgumentException('La vigencia final debe ser igual o posterior a la inicial.');
        }
        return ['vigente_desde' => $desde, 'vigente_hasta' => $hasta];
    }

    private static function cabecera(mixed $datos): array
    {
        if (!is_array($datos) || array_diff(array_keys($datos), _prefactura::CABECERA_IDS)) {
            throw new InvalidArgumentException('Revisa los datos comerciales de la regla.');
        }
        $cabecera = [];
        foreach (_prefactura::CABECERA_IDS as $campo) {
            $cabecera[$campo] = _aguaban_medicion::id($datos[$campo] ?? null, $campo);
        }
        return $cabecera;
    }

    private static function estado(mixed $estado): string
    {
        if (!in_array($estado, ['activo', 'inactivo'], true)) {
            throw new InvalidArgumentException('Selecciona un estado válido.');
        }
        return $estado;
    }

    private static function fecha(mixed $fecha): string
    {
        if (!is_string($fecha)) {
            throw new InvalidArgumentException('Indica la fecha de vigencia.');
        }
        return _aguaban_medicion::fecha($fecha);
    }

    private function validar_punto(array $punto, ?int $cliente = null): void
    {
        if ($punto['status'] !== 'activo' || $punto['tipo_punto'] === 'cisterna') {
            throw new RuntimeException('Selecciona un punto activo de consumo por volumen.', 409);
        }
        if ((int)$punto['com_cliente_id'] <= 0 || ($cliente !== null && (int)$punto['com_cliente_id'] !== $cliente)) {
            throw new RuntimeException('Revisa el cliente asignado al punto de medición.', 409);
        }
    }

    /** La regla anterior conserva su precio y las fechas ya aplicadas a borradores. */
    private function acotar_anterior(array $nueva, mixed $id): void
    {
        if ($id === null || $id === '') {
            return;
        }
        $id = _aguaban_medicion::id($id, 'La regla anterior');
        $anterior = $this->sql("SELECT vigente_desde FROM aguaban_enlace_regla
            WHERE id=? AND punto_id=? AND fecha_tarifa=? AND estado='activo' AND vigente_hasta IS NULL FOR UPDATE",
            [$id, $nueva['punto_id'], $nueva['fecha_tarifa']])->fetchColumn();
        if ($nueva['estado'] !== 'activo' || !$anterior || $anterior >= $nueva['vigente_desde']) {
            throw new RuntimeException('Selecciona una regla activa abierta del mismo punto y criterio, anterior a la nueva.', 409);
        }
        $usada = $this->sql('SELECT 1 FROM aguaban_enlace_origen
            WHERE regla_id=? AND fecha_tarifa>=? LIMIT 1 FOR UPDATE', [$id, $nueva['vigente_desde']]);
        if ($usada->fetchColumn() !== false) {
            throw new RuntimeException('La nueva vigencia afectaría una fecha de tarifa ya utilizada.', 409);
        }
        $this->sql('UPDATE aguaban_enlace_regla SET vigente_hasta=DATE_SUB(?, INTERVAL 1 DAY) WHERE id=?',
            [$nueva['vigente_desde'], $id]);
    }

    private function validar_vigencia(array $regla): void
    {
        if ($regla['estado'] !== 'activo') {
            return;
        }
        // El bloqueo del punto serializa la alta y la reactivación de sus reglas.
        $consulta = $this->sql("SELECT fecha_tarifa FROM aguaban_enlace_regla
            WHERE punto_id=? AND estado='activo' AND id<>?
              AND (fecha_tarifa<>? OR (vigente_desde<=COALESCE(?, '9999-12-31')
              AND (vigente_hasta IS NULL OR vigente_hasta>=?))) LIMIT 1 FOR UPDATE",
            [$regla['punto_id'], $regla['id'] ?? 0, $regla['fecha_tarifa'], $regla['vigente_hasta'], $regla['vigente_desde']]);
        $criterio = $consulta->fetchColumn();
        if ($criterio !== false && $criterio !== $regla['fecha_tarifa']) {
            throw new RuntimeException('Las reglas activas del punto deben utilizar el mismo criterio de fecha.', 409);
        }
        if ($criterio !== false) {
            throw new RuntimeException('El punto ya tiene una regla activa para parte de esta vigencia.', 409);
        }
    }

    private static function buscar(array $filas, int $id, string $nombre): array
    {
        foreach ($filas as $fila) {
            if ((int)$fila['id'] === $id) {
                return $fila;
            }
        }
        throw new InvalidArgumentException('Selecciona un '.$nombre.' vigente del catálogo.');
    }

    private static function es_servicio(array $producto): bool
    {
        return str_starts_with($producto['unidad'], 'E48 ');
    }

    private function regla(int $id): array
    {
        $fila = $this->sql('SELECT * FROM aguaban_enlace_regla WHERE id=?', [$id])->fetch(PDO::FETCH_ASSOC);
        if (!$fila) {
            throw new RuntimeException('No se encontró la regla.', 404);
        }
        return self::dto($fila);
    }

    private static function dto(array $fila): array
    {
        foreach (['id', 'punto_id', 'com_cliente_id', 'com_producto_id', 'usuario_id', 'iva_incluido'] as $campo) {
            $fila[$campo] = (int)$fila[$campo];
        }
        $fila['cabecera'] = self::cabecera(json_decode($fila['cabecera'], true, 16, JSON_THROW_ON_ERROR));
        return $fila;
    }

    private function transaccion(Closure $operacion): array
    {
        $this->link->beginTransaction();
        try {
            $this->acceso->exigir('guardar_regla');
            $resultado = $operacion();
            $this->link->commit();
            return $resultado;
        } finally {
            if ($this->link->inTransaction()) {
                $this->link->rollBack();
            }
        }
    }

    private function sql(string $consulta, array $datos): PDOStatement
    {
        $q = $this->link->prepare($consulta);
        $q->execute($datos);
        return $q;
    }
}
