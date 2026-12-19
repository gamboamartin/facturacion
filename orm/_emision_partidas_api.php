<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use PDO;
use PDOStatement;

final class _emision_partidas_api
{
    private const ACCIONES = [
        'POST' => 'alta_partida_bd', 'PATCH' => 'modifica_partida_bd',
        'PUT' => 'modifica_partida_bd', 'DELETE' => 'elimina_partida_api',
    ];
    private const CAMPOS = [
        'com_producto_id', 'cantidad', 'valor_unitario', 'descuento', 'descuento_porcentaje',
        'restaurar_precio_automatico', 'motivo', 'codigo', 'descripcion',
    ];
    private const IMPORTES = [
        'base' => 'sub_total_base', 'descuento' => 'descuento', 'subtotal' => 'sub_total',
        'impuestos_trasladados' => 'total_traslados', 'impuestos_retenidos' => 'total_retenciones',
        'total' => 'total',
    ];

    private readonly _permiso_accion_api $permisos;
    private readonly _producto_precio_calculo $motor;

    public function __construct(private readonly PDO $link, private readonly int $grupo, private readonly int $usuario)
    {
        $this->permisos = new _permiso_accion_api($link);
        $this->motor = new _producto_precio_calculo($link);
    }

    /** Simula las operaciones nativas de partida sin abrir una transacción de escritura. */
    public function valida(int $id, array $solicitud): array
    {
        $this->exige('lista');
        self::campos($solicitud, ['operacion', 'partida_id', 'datos']);
        $metodo = match ($solicitud['operacion'] ?? null) {
            'alta' => 'POST',
            'edicion', 'modificacion' => 'PATCH',
            'retiro', 'eliminacion' => 'DELETE',
            default => throw new _cliente_error_api('La operación de partida es inválida.', 400, 'OPERACION_INVALIDA'),
        };
        $datos = array_key_exists('datos', $solicitud) ? $solicitud['datos'] : [];
        if (!is_array($datos)) {
            throw new _cliente_error_api('Indica los datos de la partida como un objeto.', 400, 'DATOS_INVALIDOS');
        }
        $partidaId = array_key_exists('partida_id', $solicitud) ? self::id($solicitud['partida_id'], 'partida_id') : null;
        $factura = $this->cabecera($id);
        try {
            $propuesta = $this->prepara($factura, $metodo, $partidaId, $datos);
        } catch (_cliente_error_api $error) {
            if ($error->getCode() !== 422) {
                throw $error;
            }
            return ['exito' => true, 'listo_para_guardar' => false, 'errores' => [
                ['codigo' => $error->codigo, 'mensaje' => $error->getMessage(), ...$error->detalle],
            ]];
        }
        $agrupadas = $this->totales($id, $partidaId, $propuesta['partida']);
        return [
            'exito' => true, 'listo_para_guardar' => true, 'datos' => $propuesta['datos'],
            'partida_anterior' => $propuesta['anterior'], 'partida' => $propuesta['partida'],
            'totales_factura' => $agrupadas, 'errores' => [],
        ];
    }

    /**
     * Devuelve únicamente campos nativos para persistir y el ajuste para auditoría.
     * El consumidor de escritura debe bloquear la factura y guardar ambas cosas en su transacción.
     */
    public function prepara(array $factura, string $metodo, ?int $partidaId, array $datos): array
    {
        $this->exige(self::ACCIONES[$metodo]);
        $this->exige_borrador($factura);
        self::campos($datos, self::CAMPOS);
        if (array_key_exists('valor_unitario', $datos)) {
            $this->exige('precio_manual_api');
        }
        if (array_intersect(['descuento', 'descuento_porcentaje'], array_keys($datos))) {
            $this->exige('descuento_partida_api');
        }
        if (($metodo === 'POST') !== ($partidaId === null)) {
            throw new _cliente_error_api('El identificador de partida no corresponde a la operación.', 400, 'PARTIDA_ID_INVALIDO');
        }
        $factura = isset($factura['com_cliente_id']) ? $factura : $this->cabecera((int)$factura['id']);
        $anterior = $partidaId === null ? null : $this->partida((int)$factura['id'], $partidaId);
        if ($metodo === 'DELETE') {
            self::campos($datos, []);
            return ['datos' => [], 'anterior' => $anterior, 'partida' => null, 'auditoria' => []];
        }
        return $this->propuesta($factura, $anterior, $datos);
    }

    /** Datos y sumas globales del documento, con una sola consulta para la página de partidas. */
    public function resumen(int $id, array $filtros): array
    {
        $this->exige('lista');
        self::campos($filtros, ['limite', 'offset']);
        [$limite, $offset] = _catalogo_facturacion_api::pagina($filtros);
        $factura = $this->cabecera($id);
        $partidas = $this->partidas($id, $limite + 1, $offset);
        $borrador = $this->es_borrador($factura);
        $acciones = ['consultar' => true];
        foreach ([
            'agregar_partida' => 'alta_partida_bd', 'modificar_partida' => 'modifica_partida_bd',
            'retirar_partida' => 'elimina_partida_api', 'precio_manual' => 'precio_manual_api',
            'descuento' => 'descuento_partida_api',
        ] as $operacion => $accion) {
            $acciones[$operacion] = $borrador && $this->permite($accion);
        }
        return [
            'exito' => true,
            'encabezado' => array_intersect_key($factura, array_flip([
                'id', 'serie', 'folio', 'fecha_emision', 'uuid', 'status', 'etapa', 'fc_csd_id', 'com_sucursal_id',
            ])),
            'emisor' => ['id' => $factura['emisor_id'], 'razon_social' => $factura['emisor_razon_social'], 'rfc' => $factura['emisor_rfc']],
            'receptor' => ['id' => $factura['com_cliente_id'], 'razon_social' => $factura['receptor_razon_social'], 'rfc' => $factura['receptor_rfc']],
            'moneda' => $factura['moneda'],
            'partidas' => ['registros' => array_slice($partidas, 0, $limite), 'offset' => $offset,
                'limite' => $limite, 'siguiente' => count($partidas) > $limite && $offset + $limite <= 100000 ? $offset + $limite : null],
            'totales' => $this->totales($id),
            'acciones_disponibles' => $acciones,
        ];
    }

    /** Simula el recálculo sobre una versión y conserva precios salvo selección explícita. */
    public function recalcula(int $id, array $datos, ?string $version): array
    {
        $opciones = $this->opcionesRecalculo($datos, false);
        $resumen = new _emision_resumen_api($this->link, $this->grupo, $this->usuario);
        $vigente = $resumen->version($id);
        if ($version !== null && !hash_equals($vigente, _emision_borrador_api::versionSolicitada($id, $version))) {
            throw new _cliente_error_api('Consulta la versión vigente de la factura.', 412, 'VERSION_DESACTUALIZADA');
        }
        [$plan] = $this->proyectaRecalculo($id, $vigente, $opciones);
        if (!hash_equals($vigente, $resumen->version($id))) {
            throw new _cliente_error_api('La factura cambió durante el recálculo. Repite la simulación.', 409, 'FACTURA_EN_CAMBIO');
        }
        return $plan;
    }

    /** Aplica el plan dentro de la transacción y el cerrojo del borrador REST. */
    public function aplicaRecalculo(int $id, array $datos): array
    {
        if (!$this->link->inTransaction()) {
            throw new \LogicException('Aplicar recálculo requiere la transacción del borrador.');
        }
        $opciones = $this->opcionesRecalculo($datos, true);
        $resumen = new _emision_resumen_api($this->link, $this->grupo, $this->usuario);
        $vigente = $resumen->version($id);
        [$plan, $escrituras] = $this->proyectaRecalculo($id, $vigente, $opciones);
        if (!hash_equals($plan['referencia_recalculo'], $datos['referencia_recalculo'])) {
            throw new _cliente_error_api('Los datos del recálculo cambiaron. Repite la simulación.', 412, 'RECALCULO_DESACTUALIZADO');
        }
        if ($escrituras !== []) {
            $this->persisteRecalculo($id, $escrituras);
        }
        $total = $this->totales($id);
        if (!self::mismos_totales($total, $plan['totales_propuestos'])) {
            throw new _cliente_error_api('El modelo nativo calculó totales distintos. Se canceló el cambio.', 409,
                'RECALCULO_TOTALES_DISTINTOS');
        }
        return array_replace($plan, [
            'simulado'=>false, 'version'=>$resumen->version($id), 'totales'=>$total,
        ]);
    }

    private function opcionesRecalculo(array $datos, bool $aplicar): array
    {
        $this->exige('lista');
        $this->exige('modifica_partida_bd');
        $campos = ['simular', 'recalcular_precios', 'recalcular_impuestos', 'restaurar_precios'];
        self::campos($datos, $aplicar ? [...$campos, 'confirmar', 'referencia_recalculo'] : $campos);
        if (self::bandera($datos, 'simular', true) === $aplicar) {
            throw new _cliente_error_api('Confirma el recálculo usando el contrato de borradores.', 409, 'RECALCULO_CONFIRMACION_REQUERIDA');
        }

        $referencia = $datos['referencia_recalculo'] ?? null;
        if ($aplicar && (!self::bandera($datos, 'confirmar') || !is_string($referencia)
            || !preg_match('/\A[a-f0-9]{64}\z/D', $referencia))) {
            throw new _cliente_error_api('Confirma el recálculo y envía la referencia devuelta por la simulación.',
                400, 'RECALCULO_CONFIRMACION_REQUERIDA');
        }

        $precios = self::bandera($datos, 'recalcular_precios', true);
        $impuestos = self::bandera($datos, 'recalcular_impuestos', true);
        $restaurar = $datos['restaurar_precios'] ?? [];
        if (!is_array($restaurar) || !array_is_list($restaurar) || count($restaurar) > 500
            || (!$precios && $restaurar !== [])) {
            throw new _cliente_error_api('Indica una lista de partidas para restaurar su precio automático.',
                400, 'RECALCULO_PARTIDAS_INVALIDAS');
        }
        $ids = array_map(static fn(mixed $id): int => self::id($id, 'restaurar_precios'), $restaurar);
        sort($ids, SORT_NUMERIC);
        if (count($ids) !== count(array_unique($ids))) {
            throw new _cliente_error_api('Los identificadores de partida deben ser únicos.', 400, 'RECALCULO_PARTIDAS_INVALIDAS');
        }
        if ($ids !== []) {
            $this->exige('precio_manual_api');
        }
        return ['precios'=>$precios, 'impuestos'=>$impuestos, 'restaurar'=>$ids];
    }

    private function proyectaRecalculo(int $id, string $version, array $opciones): array
    {
        $factura = $this->cabecera($id);
        $this->exige_borrador($factura);
        $partidas = $this->partidas($id, 501, 0, paraRecalculo: true);
        if (count($partidas) > 500) {
            throw new _cliente_error_api('El borrador supera el máximo de 500 partidas por recálculo.',
                409, 'RECALCULO_DEMASIADAS_PARTIDAS');
        }
        $activas = array_filter($partidas, static fn(array $partida): bool => $partida['status'] === 'activo');
        if (array_diff($opciones['restaurar'], array_column($activas, 'id')) !== []) {
            throw new _cliente_error_api('Una partida seleccionada no está activa en el borrador.', 404, 'PARTIDA_NO_ENCONTRADA');
        }
        $anteriores = $this->totales($id);
        $cambios = $proyectadas = $escrituras = [];
        foreach ($opciones['precios'] || $opciones['impuestos'] ? $partidas : [] as $partida) {
            [$cambio, $nuevo, $escritura] = $this->proyectaPartida($factura, $partida, $opciones);
            if ($cambio !== null) {
                $cambios[] = $cambio;
            }
            if ($escritura !== null) {
                $escrituras[$partida['id']] = $escritura;
            }
            $proyectadas[] = $nuevo;
        }
        $propuestos = $proyectadas === [] ? $anteriores : $this->suma($proyectadas);
        $referencia = hash('sha256', json_encode([$id, $version, $this->grupo, $this->usuario, $opciones, $cambios,
            $escrituras, $propuestos], JSON_THROW_ON_ERROR));
        return [[
            'exito'=>true, 'simulado'=>true, 'version'=>$version, 'referencia_recalculo'=>$referencia,
            'partidas_afectadas'=>$cambios, 'totales_anteriores'=>$anteriores, 'totales_propuestos'=>$propuestos,
            'advertencias'=>$opciones['precios'] ? ['Los precios almacenados se conservan salvo selección explícita.'] : [],
        ], $escrituras];
    }

    private function proyectaPartida(array $factura, array $partida, array $opciones): array
    {
        $anterior = array_intersect_key($partida, self::IMPORTES);
        if ($partida['status'] !== 'activo') {
            return [null, $anterior, null];
        }
        $actual = (string)$partida['valor_unitario'];
        $restaurar = in_array($partida['id'], $opciones['restaurar'], true);
        $calculada = $this->cotiza($factura, $partida, $partida['com_producto_id'], (string)$partida['cantidad'],
            $restaurar ? null : $actual, (string)$partida['descuento'], null, $opciones['impuestos'], $opciones['impuestos']);
        $nueva = array_intersect_key($calculada, self::IMPORTES);
        $precioCambia = !self::mismo_importe($actual, $calculada['valor_unitario']);
        $candidato = $opciones['precios'] && !self::mismo_importe($actual, $calculada['precio_automatico']);
        $impuestos = $opciones['impuestos'] ? _emision_impuestos_partida::reglas($calculada['reglas_fiscales']) : null;
        $impuestosPrevios = $impuestos === null ? null : _emision_impuestos_partida::reglas($this->impuestos($partida['id']));
        $cambianImpuestos = $impuestos !== $impuestosPrevios;
        $cambianTotales = !self::mismos_totales($anterior, $nueva);
        if (!$candidato && !$cambianTotales && !$cambianImpuestos && !$precioCambia) {
            return [null, $nueva, null];
        }
        $cambio = [
            'partida_id'=>$partida['id'], 'requiere_revision_precio'=>$candidato && !$restaurar,
            'valor_unitario'=>$actual, 'valor_unitario_propuesto'=>$calculada['valor_unitario'],
            'precio_automatico'=>$opciones['precios'] ? $calculada['precio_automatico'] : null,
            'anterior'=>$anterior, 'propuesto'=>$nueva,
        ];
        if ($cambianImpuestos) {
            $cambio += ['impuestos_anteriores'=>$impuestosPrevios, 'impuestos_propuestos'=>$impuestos];
        }
        $escritura = $precioCambia || $cambianImpuestos || $cambianTotales ? [
            'valor_unitario'=>$calculada['valor_unitario'], 'totales'=>$nueva,
            'impuestos'=>$cambianImpuestos ? $impuestos : null,
        ] : null;
        return [$cambio, $nueva, $escritura];
    }

    private function persisteRecalculo(int $id, array $escrituras): void
    {
        $modelo = new fc_partida($this->link);
        $impuestos = new _emision_impuestos_partida($this->link);
        foreach ($escrituras as $partida => $nueva) {
            if ($nueva['impuestos'] !== null) {
                $impuestos->reemplaza($partida, $nueva['impuestos']);
            }
            $r = $modelo->modifica_bd(['valor_unitario'=>$nueva['valor_unitario']], $partida);
            _emision_impuestos_partida::verifica($r);
            $actual = $this->partida($id, $partida);
            if (!self::mismo_importe($actual['valor_unitario'], $nueva['valor_unitario'])
                || !self::mismos_totales($actual, $nueva['totales'])
                || ($nueva['impuestos'] !== null
                    && _emision_impuestos_partida::reglas($this->impuestos($partida)) !== $nueva['impuestos'])) {
                throw new _cliente_error_api('Los importes o impuestos registrados difieren de la simulación.', 409,
                    'RECALCULO_PARTIDA_DISTINTA');
            }
        }
    }

    private function propuesta(array $factura, ?array $anterior, array $datos): array
    {
        [$producto, $descripcion] = $this->producto($datos, $anterior);
        if ($anterior === null && !array_key_exists('descripcion', $datos)) {
            $datos['descripcion'] = $descripcion;
        }
        $cantidad = self::importe(array_key_exists('cantidad', $datos) ? $datos['cantidad'] : ($anterior['cantidad'] ?? null),
            'cantidad', 4, true);
        $manual = $this->precio_solicitado($datos, $anterior);
        [$descuento, $porcentaje] = $this->descuento($datos, $anterior);
        $partida = $this->cotiza($factura, $anterior, $producto, $cantidad, $manual, $descuento, $porcentaje);
        $origen = $this->origen($datos, $anterior, $partida);
        $auditoria = $this->ajuste($datos, $anterior, $partida, $origen);
        $nativos = $this->datos_nativos($datos, $anterior, $partida, $producto, $cantidad);
        return [
            'datos' => $nativos, 'anterior' => $anterior,
            'partida' => ['com_producto_id' => $producto, 'cantidad' => $cantidad, 'origen_precio' => $origen, ...$partida],
            'auditoria' => $auditoria,
        ];
    }

    private function producto(array $datos, ?array $anterior): array
    {
        $id = self::id(array_key_exists('com_producto_id', $datos) ? $datos['com_producto_id'] : ($anterior['com_producto_id'] ?? null),
            'com_producto_id');
        if ($anterior !== null && $id !== (int)$anterior['com_producto_id']) {
            throw new _cliente_error_api('Para cambiar el producto, retira la partida y agrega otra con el nuevo producto.',
                409, 'PRODUCTO_PARTIDA_REEMPLAZAR');
        }
        if ($anterior !== null) {
            return [$id, $anterior['descripcion']];
        }
        $bloqueo = $this->link->inTransaction() ? ' FOR UPDATE' : '';
        $descripcion = $this->sql("SELECT descripcion FROM com_producto WHERE id=? AND status='activo'" . $bloqueo, [$id])->fetchColumn();
        if ($descripcion === false) {
            throw new _cliente_error_api('El producto no está disponible para una nueva partida.', 422, 'PRODUCTO_NO_DISPONIBLE');
        }
        return [$id, $descripcion];
    }

    private function precio_solicitado(array $datos, ?array $anterior): ?string
    {
        if (self::bandera($datos, 'restaurar_precio_automatico')) {
            if (array_key_exists('valor_unitario', $datos)) {
                throw new _cliente_error_api('Elige un precio manual o restaurar el automático.', 400, 'PRECIOS_INCOMPATIBLES');
            }
            return null;
        }
        return array_key_exists('valor_unitario', $datos)
            ? self::importe($datos['valor_unitario'], 'valor_unitario', 4)
            : ($anterior === null ? null : (string)$anterior['valor_unitario']);
    }

    private function descuento(array $datos, ?array $anterior): array
    {
        $importe = array_key_exists('descuento', $datos);
        $porcentaje = array_key_exists('descuento_porcentaje', $datos);
        if ($importe && $porcentaje) {
            throw new _cliente_error_api('Elige descuento por importe o porcentaje.', 400, 'DESCUENTOS_INCOMPATIBLES');
        }
        $tasa = $porcentaje ? self::importe($datos['descuento_porcentaje'], 'descuento_porcentaje', 4) : null;
        if ($tasa !== null && strcmp(self::decimal_fijo($tasa, 4), self::decimal_fijo('100', 4)) > 0) {
            throw new _cliente_error_api('El descuento no puede exceder 100%.', 422, 'DESCUENTO_PORCENTAJE_INVALIDO');
        }
        return [
            $importe ? self::importe($datos['descuento'], 'descuento', 2) : (string)($anterior['descuento'] ?? '0'),
            $tasa,
        ];
    }

    private function origen(array $datos, ?array $anterior, array $partida): string
    {
        if ($anterior !== null && !array_key_exists('valor_unitario', $datos) && empty($datos['restaurar_precio_automatico'])) {
            return 'conservado';
        }
        return self::mismo_importe($partida['valor_unitario'], $partida['precio_automatico'])
            ? $partida['origen_automatico'] : 'manual';
    }

    private function ajuste(array $datos, ?array $anterior, array $partida, string $origen): array
    {
        $previo = $anterior['valor_unitario'] ?? $partida['precio_automatico'];
        $descuentoPrevio = $anterior['descuento'] ?? '0';
        $precioCambia = !self::mismo_importe($previo, $partida['valor_unitario']);
        $descuentoCambia = !self::mismo_importe($descuentoPrevio, $partida['descuento']);
        $motivo = array_key_exists('motivo', $datos) ? self::texto($datos['motivo'], 'motivo', 500) : null;
        if (!$precioCambia && !$descuentoCambia) {
            return [];
        }
        if (($origen === 'manual' || $descuentoCambia) && $motivo === null) {
            throw new _cliente_error_api('Indica el motivo del ajuste.', 422, 'MOTIVO_AJUSTE_REQUERIDO', ['campo' => 'motivo']);
        }
        return [
            'usuario_id' => $this->usuario, 'origen_precio' => $origen,
            'valor_unitario_anterior' => (string)$previo, 'valor_unitario_nuevo' => $partida['valor_unitario'],
            'descuento_anterior' => (string)$descuentoPrevio, 'descuento_nuevo' => $partida['descuento'],
            'motivo' => $motivo ?? 'Restauración del precio automático',
        ];
    }

    private function datos_nativos(array $datos, ?array $anterior, array $partida, int $producto, string $cantidad): array
    {
        $nativos = ['com_producto_id' => $producto, 'cantidad' => $cantidad,
            'valor_unitario' => $partida['valor_unitario'], 'descuento' => $partida['descuento']];
        foreach (['codigo', 'descripcion'] as $campo) {
            if (array_key_exists($campo, $datos)) {
            $nativos[$campo] = self::texto($datos[$campo], $campo, $campo === 'codigo' ? 200 : 255);
            }
        }
        if ($anterior === null && $partida['cat_sat_conf_imps_id'] > 0) {
            $nativos['cat_sat_conf_imps_id'] = $partida['cat_sat_conf_imps_id'];
        }
        return $nativos;
    }

    private function cotiza(array $factura, ?array $anterior, int $producto, string $cantidad, ?string $precio,
        string $descuento, ?string $porcentaje, bool $impuestoActual = false, bool $incluirReglas = false): array
    {
        $impuestos = $anterior !== null && !$impuestoActual ? $this->impuestos((int)$anterior['id']) : null;
        return $this->motor->partida($producto, (int)$factura['com_cliente_id'], substr($factura['fecha_emision'], 0, 10),
            $cantidad, $precio, $descuento, $porcentaje, $impuestos, $incluirReglas);
    }

    private function impuestos(int $id): array
    {
        $resultados = [];
        foreach (['fc_traslado', 'fc_retenido'] as $tabla) {
            $resultados[] = $this->sql("SELECT i.cat_sat_tipo_factor_id,i.cat_sat_factor_id,i.cat_sat_tipo_impuesto_id,
                f.factor AS cat_sat_factor_factor, tf.codigo AS cat_sat_tipo_factor_codigo
                FROM $tabla i JOIN cat_sat_factor f ON f.id=i.cat_sat_factor_id
                JOIN cat_sat_tipo_factor tf ON tf.id=i.cat_sat_tipo_factor_id WHERE i.fc_partida_id=?", [$id])
                ->fetchAll(PDO::FETCH_ASSOC);
        }
        return $resultados;
    }

    private function cabecera(int $id): array
    {
        $r = $this->sql("SELECT f.id,f.serie,f.folio,f.folio_fiscal,f.fecha AS fecha_emision,f.etapa,f.status,
            f.fc_csd_id,f.com_sucursal_id,e.id AS emisor_id,e.razon_social AS emisor_razon_social,e.rfc AS emisor_rfc,
            c.id AS com_cliente_id,c.razon_social AS receptor_razon_social,c.rfc AS receptor_rfc,m.codigo AS moneda
            FROM fc_factura f JOIN fc_csd sd ON sd.id=f.fc_csd_id JOIN org_sucursal os ON os.id=sd.org_sucursal_id
            JOIN org_empresa e ON e.id=os.org_empresa_id JOIN com_sucursal cs ON cs.id=f.com_sucursal_id
            JOIN com_cliente c ON c.id=cs.com_cliente_id JOIN cat_sat_moneda m ON m.id=f.cat_sat_moneda_id
            WHERE f.id=? AND COALESCE(f.es_plantilla,'inactivo')<>'activo'", [$id])->fetch(PDO::FETCH_ASSOC);
        if (!$r) {
            throw new _cliente_error_api('Factura no encontrada.', 404, 'FACTURA_NO_ENCONTRADA');
        }
        foreach (['id', 'fc_csd_id', 'com_sucursal_id', 'emisor_id', 'com_cliente_id'] as $campo) {
            $r[$campo] = (int)$r[$campo];
        }
        $r['uuid'] = self::uuid($r['folio_fiscal']) ? $r['folio_fiscal'] : null;
        return $r;
    }

    private function partida(int $id, int $partida): array
    {
        $filtro = $this->link->inTransaction() ? ' FOR UPDATE' : '';
        $r = $this->sql($this->seleccion_partidas() . ' AND p.id=?' . $filtro, [$id, $partida])->fetch(PDO::FETCH_ASSOC);
        if (!$r) {
            throw new _cliente_error_api('Partida no encontrada en la factura.', 404, 'PARTIDA_NO_ENCONTRADA');
        }
        return self::tipos_partida($r);
    }

    private function partidas(int $id, int $limite, int $offset, bool $paraRecalculo = false): array
    {
        $bloqueo = $paraRecalculo && $this->link->inTransaction() ? ' FOR UPDATE' : '';
        $r = $this->sql($this->seleccion_partidas($paraRecalculo) . " ORDER BY p.id LIMIT $limite OFFSET $offset" . $bloqueo, [$id])
            ->fetchAll(PDO::FETCH_ASSOC);
        return array_map(self::tipos_partida(...), $r);
    }

    private function seleccion_partidas(bool $incluyeEstado = false): string
    {
        $montos = [];
        foreach (self::IMPORTES as $nombre => $campo) {
            $montos[] = "CAST(ROUND(CAST(COALESCE(p.$campo,0) AS DECIMAL(40,4)),2) AS DECIMAL(36,2)) AS $nombre";
        }
        $estado = $incluyeEstado ? 'p.status,' : '';
        return 'SELECT p.id,p.com_producto_id,p.codigo,p.descripcion,p.cantidad,p.valor_unitario,' . $estado . implode(',', $montos)
            . ',u.id AS unidad_id,u.codigo AS unidad_codigo,u.descripcion AS unidad_descripcion
            FROM fc_partida p LEFT JOIN com_producto prod ON prod.id=p.com_producto_id
            LEFT JOIN cat_sat_unidad u ON u.id=prod.cat_sat_unidad_id WHERE p.fc_factura_id=?';
    }

    private static function tipos_partida(array $r): array
    {
        $r['id'] = (int)$r['id'];
        $r['com_producto_id'] = (int)$r['com_producto_id'];
        $r['unidad'] = $r['unidad_id'] === null ? null : [
            'id' => (int)$r['unidad_id'], 'codigo' => $r['unidad_codigo'], 'descripcion' => $r['unidad_descripcion'],
        ];
        unset($r['unidad_id'], $r['unidad_codigo'], $r['unidad_descripcion']);
        return $r;
    }

    private function totales(int $id, ?int $excluida = null, ?array $nueva = null): array
    {
        $campos = [];
        $parametros = [];
        foreach (self::IMPORTES as $nombre => $campo) {
            $campos[] = "CAST(COALESCE(SUM(ROUND(CAST($campo AS DECIMAL(40,4)),2)),0)
                +CAST(? AS DECIMAL(36,2)) AS DECIMAL(36,2)) AS $nombre";
            $parametros[] = $nueva[$nombre] ?? '0';
        }
        $parametros[] = $id;
        if ($excluida !== null) {
            $parametros[] = $excluida;
        }
        return $this->sql('SELECT ' . implode(',', $campos) . ' FROM fc_partida WHERE fc_factura_id=?'
            . ($excluida !== null ? ' AND id<>?' : ''), $parametros)->fetch(PDO::FETCH_ASSOC);
    }

    private function suma(array $partidas): array
    {
        $columnas = array_keys(self::IMPORTES);
        $seleccion = implode(',', array_map(static fn(string $campo): string => "CAST(? AS DECIMAL(36,2)) AS $campo", $columnas));
        $sumas = implode(',', array_map(static fn(string $campo): string => "SUM($campo) AS $campo", $columnas));
        $parametros = [];
        foreach ($partidas as $partida) {
            foreach ($columnas as $columna) {
                $parametros[] = $partida[$columna];
            }
        }
        return $this->sql('SELECT ' . $sumas . ' FROM (' . implode(' UNION ALL ',
            array_fill(0, count($partidas), 'SELECT ' . $seleccion)) . ') AS partidas', $parametros)->fetch(PDO::FETCH_ASSOC);
    }

    private function permite(string $accion): bool
    {
        return $this->permisos->permite($this->grupo, 'fc_factura', $accion);
    }

    private function exige(string $accion): void
    {
        if (!$this->permite($accion)) {
            throw new _cliente_error_api('No tienes permiso para realizar esta operación en la factura.', 403, 'PERMISO_INSUFICIENTE');
        }
    }

    private function exige_borrador(array $factura): void
    {
        if (!$this->es_borrador($factura)) {
            throw new _cliente_error_api('La operación requiere una factura activa en borrador.', 409, 'FACTURA_NO_EDITABLE');
        }
    }

    private function es_borrador(array $factura): bool
    {
        return $factura['status'] === 'activo' && $factura['etapa'] === 'ALTA'
            && in_array(strtoupper(trim((string)$factura['folio_fiscal'])), ['', 'SIN UUID'], true);
    }

    private static function uuid(mixed $valor): bool
    {
        return is_string($valor) && preg_match('/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/i', $valor) === 1;
    }

    private static function campos(array $datos, array $permitidos): void
    {
        if (array_diff(array_keys($datos), $permitidos)) {
            throw new _cliente_error_api('La solicitud contiene campos desconocidos.', 400, 'CAMPOS_DESCONOCIDOS');
        }
    }

    private static function id(mixed $valor, string $campo): int
    {
        if (is_string($valor) && preg_match('/\A[0-9]+\z/', $valor)) {
            $valor = ltrim($valor, '0');
        }
        $id = is_int($valor) || is_string($valor)
            ? filter_var($valor, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
        if ($id === false) {
            throw new _cliente_error_api('Indica un identificador positivo.', 422, 'IDENTIFICADOR_INVALIDO', ['campo' => $campo]);
        }
        return $id;
    }

    private static function importe(mixed $valor, string $campo, int $decimales, bool $positivo = false): string
    {
        if ((!is_string($valor) && !is_int($valor) && !is_float($valor))
            || !preg_match('/\A[0-9]{1,12}(?:\.[0-9]{1,' . $decimales . '})?\z/', (string)$valor)
            || ($positivo && !preg_match('/[1-9]/', (string)$valor))) {
            throw new _cliente_error_api('El importe o cantidad no tiene la precisión permitida.', 422,
                'DECIMAL_INVALIDO', ['campo' => $campo]);
        }
        return (string)$valor;
    }

    private static function bandera(array $datos, string $campo, bool $predeterminado = false): bool
    {
        if (!array_key_exists($campo, $datos)) {
            return $predeterminado;
        }
        if (!is_bool($datos[$campo])) {
            throw new _cliente_error_api('El campo ' . $campo . ' debe ser booleano.', 400, 'BOOLEANO_INVALIDO');
        }
        return $datos[$campo];
    }

    private static function texto(mixed $valor, string $campo, int $maximo): string
    {
        if (!is_string($valor) || trim($valor) === '' || !mb_check_encoding($valor, 'UTF-8')
            || mb_strlen(trim($valor)) > $maximo) {
            throw new _cliente_error_api('El texto del campo no es válido.', 422, 'TEXTO_INVALIDO', ['campo' => $campo]);
        }
        return trim($valor);
    }

    private static function decimal_fijo(mixed $valor, int $decimales): string
    {
        [$entero, $fraccion] = array_pad(explode('.', (string)$valor, 2), 2, '');
        return str_pad($entero, 12, '0', STR_PAD_LEFT) . '.' . str_pad($fraccion, $decimales, '0');
    }

    private static function mismo_importe(mixed $a, mixed $b): bool
    {
        return self::decimal_fijo($a, 4) === self::decimal_fijo($b, 4);
    }

    private static function mismos_totales(array $a, array $b): bool
    {
        foreach (array_keys(self::IMPORTES) as $campo) {
            if (!self::mismo_importe($a[$campo], $b[$campo])) {
                return false;
            }
        }
        return true;
    }

    private function sql(string $sql, array $parametros): PDOStatement
    {
        $q = $this->link->prepare($sql);
        $q->execute($parametros);
        return $q;
    }
}
