<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use gamboamartin\comercial\models\com_conf_precio;
use gamboamartin\comercial\models\com_precio_cliente;
use gamboamartin\errores\errores;
use InvalidArgumentException;
use PDO;

/** Servicio de precios. Las escrituras participan en la transacción y auditoría del API. */
final class _producto_precios_api
{
    private const CAMPOS = ['tipo','com_cliente_id','com_tipo_cliente_id','precio','fecha_inicio','fecha_fin','cat_sat_conf_imps_id'];
    private readonly _producto_precio_datos $datos;
    private readonly _producto_precio_calculo $calculo;
    private readonly _permiso_accion_api $permisos;
    private ?array $accionesLectura = null;

    public function __construct(private readonly PDO $link, private readonly int $grupo, private readonly int $usuario)
    {
        $this->datos = new _producto_precio_datos($link, $grupo, $usuario);
        $this->calculo = new _producto_precio_calculo($link);
        $this->permisos = new _permiso_accion_api($link);
    }

    private function permiso(string $accion): bool
    {
        return $this->permisos->permite($this->grupo, 'com_producto', $accion);
    }

    public function autoriza(string $metodo, string $subrecurso, array $datos): void
    {
        $activo = $this->datos->consulta("SELECT 1 FROM adm_usuario WHERE id=? AND adm_grupo_id=? AND status='activo'",
            [$this->usuario,$this->grupo])->fetchColumn();
        if (!$activo) {
            throw new _cliente_error_api('La sesión del usuario no está vigente.', 401, 'SESION_INVALIDA');
        }
        $escritura = $metodo !== 'GET' && $subrecurso !== 'precios-validar';
        $accion = $subrecurso === 'precios-estado' && ($datos['status'] ?? '') === 'inactivo'
            ? 'desactivar_precio_bd' : 'aplicar_precio_bd';
        if (!$this->permiso('lista') || !$this->permiso('aplicar_precio') || ($escritura && !$this->permiso($accion))) {
            throw new _cliente_error_api('No tiene permiso para esta operación de precios.', 403, 'SIN_PERMISO');
        }
    }

    public function auditable(int $id, string $precioId): array
    {
        $producto = $this->datos->producto($id);
        return $this->presenta($this->datos->fila($id, $precioId), $producto['status'] === 'activo');
    }

    public function verificaCliente(int $id): void
    {
        $this->datos->cliente($id);
    }

    public function ejecuta(string $metodo, int $id, string $subrecurso, ?string $precioId, array $datos): array
    {
        $this->autoriza($metodo, $subrecurso, $datos);
        return match ([$subrecurso,$metodo]) {
            ['precio-aplicable','GET'] => [200, $this->aplicable($id, $datos)],
            ['precios-validar','POST'] => [200, $this->validacion($id, $precioId, $datos)],
            ['precios','GET'] => [200, $precioId === null ? $this->lista($id, $datos) : $this->detalle($id, $precioId, $datos)],
            ['precios','POST'], ['precios','PATCH'] => $this->guardar($id, $precioId, $datos, $metodo),
            ['precios-estado','PATCH'] => $this->estado($id, $precioId, $datos),
            default => throw new _cliente_error_api('Método no permitido para precios.', 405, 'METODO_NO_PERMITIDO'),
        };
    }

    private function aplicable(int $id, array $datos): array
    {
        $this->solo($datos, ['com_cliente_id','fecha','cantidad']);
        $producto = $this->datos->producto($id);
        $cliente = 0;
        if (array_key_exists('com_cliente_id', $datos)) {
            $cliente = _producto_precio_datos::id($datos['com_cliente_id'], 'com_cliente_id');
            $this->datos->cliente($cliente);
        }
        $fecha = _producto_precio_datos::fecha($datos['fecha'] ?? _precio_producto_vigente::fecha_actual(), 'fecha');
        $respuesta = $this->calculo->aplicable($id, $cliente, $fecha, $datos['cantidad'] ?? '1');
        if ($producto['status'] !== 'activo') {
            $respuesta['advertencias'][] = 'El producto está inactivo y no se encuentra disponible para nuevas partidas.';
        }
        return $respuesta;
    }

    private function lista(int $id, array $datos): array
    {
        $producto = $this->datos->producto($id);
        [$filas,$limite,$offset,$siguiente] = $this->datos->lista($id, $datos);
        $this->accionesLectura = [$this->permiso('aplicar_precio_bd'), $this->permiso('desactivar_precio_bd')];
        try {
            $registros = array_map(fn(array $fila): array => $this->presenta($fila, $producto['status'] === 'activo'), $filas);
        } finally {
            $this->accionesLectura = null;
        }
        return ['exito' => true, 'registros' => $registros, 'limite' => $limite, 'offset' => $offset, 'siguiente' => $siguiente];
    }

    private function detalle(int $id, string $precio, array $datos): array
    {
        $this->solo($datos, []);
        $dto = $this->auditable($id, $precio);
        return ['exito' => true, 'registro' => $dto, 'version' => $dto['version']];
    }

    private function presenta(array $fila, bool $productoActivo): array
    {
        $tipo = $fila['tipo'];
        $futuro = $fila['estado_vigencia'] === 'programado'
            || (_producto_precio_datos::esVigencia($tipo) && $fila['fecha_inicio'] > _precio_producto_vigente::fecha_actual());
        $habilitado = _producto_precio_datos::esVigencia($tipo) ? $fila['status'] === 'activo' : $fila['marca_status'] !== 'inactivo';
        [$aplica,$desactiva] = $this->accionesLectura
            ?? [$this->permiso('aplicar_precio_bd'), $this->permiso('desactivar_precio_bd')];
        $permiteEstado = $productoActivo && $tipo !== 'base' && (_producto_precio_datos::esVigencia($tipo)
            || $this->datos->disponible('com_producto_precio_estado'));
        return [
            'id' => $tipo === 'base' ? 'base' : $tipo . ':' . $fila['precio_id'],
            'registro_id' => (int)$fila['precio_id'], 'tipo' => $tipo, 'producto_id' => (int)$fila['com_producto_id'],
            'com_cliente_id' => $fila['com_cliente_id'] === null ? null : (int)$fila['com_cliente_id'],
            'com_tipo_cliente_id' => $fila['com_tipo_cliente_id'] === null ? null : (int)$fila['com_tipo_cliente_id'],
            'precio' => (string)$fila['precio'],
            'cat_sat_conf_imps_id' => $fila['cat_sat_conf_imps_id'] === null ? null : (int)$fila['cat_sat_conf_imps_id'],
            'fecha_inicio' => $fila['fecha_inicio'], 'fecha_fin' => $fila['fecha_fin'],
            'status' => $fila['status'], 'estado_vigencia' => $fila['estado_vigencia'],
            'habilitado_en_motor' => $tipo === 'base' ? $fila['status'] === 'activo' : $habilitado,
            'fecha_alta' => $fila['fecha_alta'], 'fecha_modificacion' => $fila['marca_cambio'] ?? $fila['fecha_update'],
            'version' => _producto_precio_datos::version($fila),
            'acciones_disponibles' => [
                'consultar' => true,
                'modificar' => $productoActivo && $aplica && (!_producto_precio_datos::esVigencia($tipo) || $futuro),
                'desactivar' => $permiteEstado && $habilitado && $desactiva,
                'reactivar' => $permiteEstado && !$habilitado && (!_producto_precio_datos::esVigencia($tipo) || $futuro)
                    && $aplica,
            ],
        ];
    }

    private function validacion(int $id, ?string $precioId, array $datos): array
    {
        $this->solo($datos, [...self::CAMPOS, 'operacion','precio_id','version']);
        $operacion = $datos['operacion'] ?? 'alta';
        if (!in_array($operacion, ['alta','modificacion'], true)) {
            throw new _cliente_error_api('La operación debe ser alta o modificacion.', 400, 'OPERACION_INVALIDA');
        }
        $producto = $this->datos->producto($id);
        $anterior = null;
        if ($operacion === 'modificacion') {
            $token = $precioId ?? ($datos['precio_id'] ?? null);
            if (!is_string($token)) {
                throw new _cliente_error_api('Indique el identificador de precio que desea modificar.', 400, 'PRECIO_ID_INVALIDO');
            }
            $anterior = $this->datos->fila($id, $token);
            if (isset($datos['version']) && (!is_string($datos['version']) || $datos['version'] !== _producto_precio_datos::version($anterior))) {
                throw new _cliente_error_api('El precio cambió. Consulte su versión vigente.', 412, 'VERSION_DESACTUALIZADA');
            }
        }
        $resultado = $this->evalua($producto, $anterior, array_intersect_key($datos, array_fill_keys(self::CAMPOS, true)), true);
        if (!$this->permiso('aplicar_precio_bd')) {
            $resultado['listo_para_guardar'] = false;
            $resultado['advertencias'][] = 'El grupo puede simular precios, pero no tiene permiso de guardado.';
        }
        return $resultado;
    }

    private function evalua(array $producto, ?array $anterior, array $solicitud, bool $simula = false): array
    {
        $datos = array_replace($anterior ? array_intersect_key($anterior, array_fill_keys(self::CAMPOS, true)) : [], $solicitud);
        $tipo = $datos['tipo'] ?? null;
        $requeridos = $this->requeridos($tipo);
        $faltantes = array_values(array_filter($requeridos, static fn(string $campo): bool => !isset($datos[$campo]) || $datos[$campo] === ''));
        $errores = $this->normaliza($datos);
        $conflictos = [];
        if ($producto['status'] !== 'activo') {
            $errores[] = $this->error('producto', 'PRODUCTO_INACTIVO', 'El producto está inactivo.');
        }
        if ($anterior && array_key_exists('tipo', $solicitud) && $tipo !== $anterior['tipo']) {
            $errores[] = $this->error('tipo', 'ALCANCE_PRECIO_INMUTABLE', 'El tipo de precio no puede cambiar.');
        }
        if (!$faltantes && !$errores) {
            [$datos, $errores, $conflictos] = $this->reglas($producto, $anterior, $datos, $solicitud, !$simula);
        }
        $actual = $anterior['precio'] ?? _producto_precio_calculo::decimal($producto['precio']);
        $propuesto = $errores ? null : ($datos['precio'] ?? null);
        $listo = !$faltantes && !$errores && !$conflictos;
        $aplicable = $listo ? $propuesto : null;
        if ($listo && $simula) {
            [$actual,$aplicable] = $this->calculo->proyecta((int)$producto['id'], $datos, $anterior);
        }
        $resultado = $this->calculo->diferencia($actual, $propuesto);
        return [
            'exito' => true, 'listo_para_guardar' => $listo,
            'datos' => $datos, 'requeridos' => $requeridos, 'faltantes' => $faltantes,
            'errores' => $errores, 'invalidos' => array_values(array_unique(array_column($errores, 'campo'))),
            'conflictos' => $conflictos, 'advertencias' => $this->advertencias($tipo),
            'precio_actual' => $actual, 'precio_propuesto' => $propuesto, ...$resultado,
            'precio_resultante' => $aplicable,
            'periodo' => ['fecha_inicio' => $datos['fecha_inicio'] ?? null, 'fecha_fin' => $datos['fecha_fin'] ?? null],
            'alcance' => ['tipo' => $tipo, 'com_cliente_id' => $datos['com_cliente_id'] ?? null,
                'com_tipo_cliente_id' => $datos['com_tipo_cliente_id'] ?? null],
        ];
    }

    private function requeridos(mixed $tipo): array
    {
        return match ($tipo) {
            'cliente' => ['tipo','precio','com_cliente_id'],
            'tipo_cliente' => ['tipo','precio','com_tipo_cliente_id'],
            'general_vigencia' => ['tipo','precio','fecha_inicio'],
            'cliente_vigencia' => ['tipo','precio','com_cliente_id','fecha_inicio'],
            default => ['tipo','precio'],
        };
    }

    private function normaliza(array &$datos): array
    {
        $errores = [];
        foreach ($datos as $campo => $valor) {
            if ($valor === null || $valor === '') {
                if ($campo === 'fecha_fin') {
                    $datos[$campo] = null;
                }
                continue;
            }
            try {
                $datos[$campo] = match ($campo) {
                    'tipo' => in_array($valor, _producto_precio_datos::TIPOS, true) ? $valor
                        : throw new _cliente_error_api('El tipo de precio no es válido.', 422, 'TIPO_PRECIO_INVALIDO'),
                    'precio' => _precio_producto_vigente::normalizar_precio($valor),
                    'fecha_inicio','fecha_fin' => _producto_precio_datos::fecha($valor, $campo),
                    default => _producto_precio_datos::id($valor, $campo),
                };
            } catch (InvalidArgumentException $e) {
                $errores[] = $this->error($campo, 'PRECIO_INVALIDO', $e->getMessage());
            } catch (_cliente_error_api $e) {
                $errores[] = $this->error($campo, $e->codigo, $e->getMessage());
            }
        }
        return $errores;
    }

    private function reglas(array $producto, ?array $anterior, array $datos, array $solicitud, bool $bloquea): array
    {
        $tipo = $datos['tipo'];
        $errores = $this->alcances($tipo, $anterior, $solicitud, $datos);
        if ($tipo === 'cliente' && ($datos['cat_sat_conf_imps_id'] ?? null) === null) {
            $datos['cat_sat_conf_imps_id'] = (int)$producto['cat_sat_conf_imps_id'];
        }
        foreach (['com_tipo_cliente_id' => 'com_tipo_cliente', 'cat_sat_conf_imps_id' => 'cat_sat_conf_imps'] as $campo => $tabla) {
            if ($campo === 'cat_sat_conf_imps_id' && $tipo !== 'cliente') {
                continue;
            }
            if (isset($datos[$campo]) && !$this->datos->consulta("SELECT 1 FROM $tabla WHERE id=? AND status='activo'", [$datos[$campo]])->fetchColumn()) {
                $errores[] = $this->error($campo, 'CATALOGO_INACTIVO', 'El catálogo seleccionado no existe o está inactivo.');
            }
        }
        if (isset($datos['com_cliente_id'])) {
            try {
                if ($this->datos->cliente($datos['com_cliente_id'])['status'] !== 'activo') {
                    $errores[] = $this->error('com_cliente_id', 'CLIENTE_INACTIVO', 'El cliente está inactivo.');
                }
            } catch (_cliente_error_api $error) {
                if ($error->getCode() !== 404) {
                    throw $error;
                }
                $errores[] = $this->error('com_cliente_id', 'CLIENTE_NO_ENCONTRADO', 'El cliente no existe o no se encuentra en su alcance.');
            }
        }
        if (_producto_precio_datos::esVigencia($tipo)) {
            $errores = [...$errores, ...$this->fechasVigencia($datos, $anterior)];
            $conflictos = $errores ? [] : $this->solapes((int)$producto['id'], $datos, (int)($anterior['precio_id'] ?? 0), $bloquea);
        } else {
            $conflictos = $errores || $anterior || $tipo === 'base' ? [] : $this->conflictosLegado((int)$producto['id'], $datos, $bloquea);
        }
        return [$datos,$errores,$conflictos];
    }

    private function alcances(string $tipo, ?array $anterior, array $solicitud, array $datos): array
    {
        $permitidos = match ($tipo) {
            'cliente' => ['com_cliente_id','cat_sat_conf_imps_id'],
            'tipo_cliente' => ['com_tipo_cliente_id'],
            'general_vigencia' => ['fecha_inicio','fecha_fin'],
            'cliente_vigencia' => ['com_cliente_id','fecha_inicio','fecha_fin'],
            default => [],
        };
        $errores = [];
        foreach (array_diff(array_keys($solicitud), ['tipo','precio',...$permitidos]) as $campo) {
            $errores[] = $this->error($campo, 'ALCANCE_PRECIO_INVALIDO', 'El campo no corresponde a este tipo de precio.');
        }
        foreach (['com_cliente_id','com_tipo_cliente_id'] as $campo) {
            if ($anterior && isset($solicitud[$campo]) && $datos[$campo] !== (int)($anterior[$campo] ?? 0)) {
                $errores[] = $this->error($campo, 'ALCANCE_PRECIO_INMUTABLE', 'Cree un precio para el nuevo alcance.');
            }
        }
        return $errores;
    }

    private function fechasVigencia(array $datos, ?array $anterior): array
    {
        if (!$this->datos->disponible('com_precio_producto_vigencia')) {
            return [$this->error('tipo', 'PRECIOS_NO_INSTALADOS', 'Las vigencias aún no se encuentran instaladas.')];
        }
        if (isset($datos['fecha_fin']) && $datos['fecha_fin'] < $datos['fecha_inicio']) {
            return [$this->error('fecha_fin', 'FECHAS_INVERTIDAS', 'La fecha final no puede ser anterior a la inicial.')];
        }
        if ($anterior && ($anterior['fecha_inicio'] <= _precio_producto_vigente::fecha_actual()
                || $datos['fecha_inicio'] <= _precio_producto_vigente::fecha_actual())) {
            return [$this->error('fecha_inicio', 'VIGENCIA_NO_EDITABLE', 'Conserve la vigencia existente y programe un periodo nuevo.')];
        }
        return [];
    }

    private function solapes(int $producto, array $datos, int $excluir, bool $bloquea): array
    {
        $sql = "SELECT id, vigente_desde AS fecha_inicio, vigente_hasta AS fecha_fin
            FROM com_precio_producto_vigencia WHERE com_producto_id=? AND status='activo'
            AND com_cliente_id <=> ? AND id<>? AND (vigente_hasta IS NULL OR vigente_hasta>=?)";
        $params = [$producto,$datos['com_cliente_id'] ?? null,$excluir,$datos['fecha_inicio']];
        if (isset($datos['fecha_fin'])) {
            $sql .= ' AND vigente_desde<=?';
            $params[] = $datos['fecha_fin'];
        }
        $sql .= ' ORDER BY vigente_desde,id LIMIT 100';
        if ($bloquea) {
            $sql .= ' FOR UPDATE';
        }
        $filas = $this->datos->consulta($sql, $params)->fetchAll(PDO::FETCH_ASSOC);
        return array_map(static fn(array $r): array => ['id' => $datos['tipo'] . ':' . $r['id'],
            'codigo' => 'VIGENCIA_SOLAPADA', 'fecha_inicio' => $r['fecha_inicio'], 'fecha_fin' => $r['fecha_fin']], $filas);
    }

    private function conflictosLegado(int $producto, array $datos, bool $bloquea): array
    {
        $tabla = _producto_precio_datos::tabla($datos['tipo']);
        $campo = $datos['tipo'] === 'cliente' ? 'com_cliente_id' : 'com_tipo_cliente_id';
        $sql = "SELECT id FROM $tabla WHERE com_producto_id=? AND $campo=? LIMIT 1";
        $fila = $this->datos->consulta($sql . ($bloquea ? ' FOR UPDATE' : ''),
            [$producto,$datos[$campo]])->fetchColumn();
        return $fila ? [['id' => $datos['tipo'] . ':' . $fila, 'codigo' => 'PRECIO_DUPLICADO']] : [];
    }

    private function guardar(int $id, ?string $token, array $datos, string $metodo): array
    {
        $this->solo($datos, self::CAMPOS);
        $producto = $this->productoParaEscritura($id);
        $token ??= ($datos['tipo'] ?? null) === 'base' ? 'base' : null;
        if ($metodo === 'PATCH' && $token === null) {
            throw new _cliente_error_api('Indique el identificador del precio.', 400, 'PRECIO_ID_INVALIDO');
        }
        $anterior = $token === null ? null : $this->datos->fila($id, $token, true);
        if ($anterior) {
            $this->exigeVersion($anterior);
        }
        $validacion = $this->evalua($producto, $anterior, $datos);
        if (!$validacion['listo_para_guardar']) {
            throw new _cliente_error_api('El precio requiere correcciones.', $validacion['conflictos'] ? 409 : 422,
                $validacion['conflictos'] ? 'PRECIO_INCOMPATIBLE' : 'PRECIO_INVALIDO',
                array_intersect_key($validacion, array_fill_keys(['faltantes','errores','conflictos'], true)));
        }
        $datos = $validacion['datos'];
        $precioId = match ($datos['tipo']) {
            'base' => $this->modificaBase($id, $datos),
            'cliente','tipo_cliente' => $this->guardaLegado($id, $datos, $anterior),
            default => $this->guardaVigencia($id, $datos, $anterior),
        };
        $dto = $this->auditable($id, $precioId);
        return [$anterior ? 200 : 201, ['exito' => true, 'id' => $precioId, 'version' => $dto['version'], 'registro' => $dto]];
    }

    private function modificaBase(int $id, array $datos): string
    {
        $res = (new com_producto($this->link))->cambia_precio_base($id, $datos['precio']);
        $this->verificaModelo($res);
        return 'base';
    }

    private function guardaLegado(int $producto, array $datos, ?array $anterior): string
    {
        $esCliente = $datos['tipo'] === 'cliente';
        $modelo = $esCliente ? new com_precio_cliente($this->link) : new com_conf_precio($this->link);
        $cambios = ['precio' => $datos['precio']];
        if ($esCliente) {
            $cambios['cat_sat_conf_imps_id'] = $datos['cat_sat_conf_imps_id'];
        }
        if ($anterior) {
            $id = (int)$anterior['precio_id'];
            $res = $modelo->modifica_bd(registro: $cambios, id: $id);
        } else {
            $campo = $esCliente ? 'com_cliente_id' : 'com_tipo_cliente_id';
            $res = $modelo->alta_registro(registro: $cambios + ['com_producto_id' => $producto, $campo => $datos[$campo]]);
            $id = (int)($res->registro_id ?? 0);
        }
        $this->verificaModelo($res);
        return $datos['tipo'] . ':' . $id;
    }

    private function guardaVigencia(int $producto, array $datos, ?array $anterior): string
    {
        if (!$anterior) {
            $nuevo = (new com_precio_producto_vigencia($this->link))->aplicar([
                'com_producto_id' => $producto, 'com_cliente_id' => $datos['com_cliente_id'] ?? null,
                'precio' => $datos['precio'], 'vigente_desde' => $datos['fecha_inicio'],
                'vigente_hasta' => $datos['fecha_fin'] ?? null, 'usuario_id' => $this->usuario,
            ]);
            $this->verificaModelo($nuevo);
            return $datos['tipo'] . ':' . $nuevo['id'];
        }
        $this->datos->consulta('UPDATE com_precio_producto_vigencia SET precio=?,vigente_desde=?,vigente_hasta=?,usuario_update_id=?
            WHERE id=? AND com_producto_id=?', [$datos['precio'], $datos['fecha_inicio'], $datos['fecha_fin'] ?? null,
            $this->usuario, $anterior['precio_id'], $producto]);
        return $datos['tipo'] . ':' . $anterior['precio_id'];
    }

    private function estado(int $id, ?string $precioId, array $datos): array
    {
        $this->solo($datos, ['status']);
        $status = $datos['status'] ?? null;
        if (!in_array($status, ['activo','inactivo'], true) || $precioId === null) {
            throw new _cliente_error_api('Indique un precio y su estado activo o inactivo.', 422, 'ESTADO_INVALIDO');
        }
        $this->productoParaEscritura($id);
        $anterior = $this->datos->fila($id, $precioId, true);
        $this->exigeVersion($anterior);
        if ($anterior['tipo'] === 'base') {
            throw new _cliente_error_api('El estado del precio base se administra con el estado del producto.', 409, 'PRECIO_BASE');
        }
        if (_producto_precio_datos::esVigencia($anterior['tipo'])) {
            $this->estadoVigencia($id, $status, $anterior);
        } else {
            $this->marca($id, $status, $anterior);
        }
        $dto = $this->auditable($id, $precioId);
        return [200, ['exito' => true, 'id' => $precioId, 'version' => $dto['version'], 'registro' => $dto]];
    }

    private function estadoVigencia(int $producto, string $status, array $fila): void
    {
        if ($fila['status'] === $status) {
            return;
        }
        if ($status === 'inactivo') {
            $res = (new com_precio_producto_vigencia($this->link))->desactivar((int)$fila['precio_id'], $producto, $this->usuario);
            $this->verificaModelo($res);
            return;
        }
        $inicio = _precio_producto_vigente::fecha_actual();
        if ($fila['fecha_inicio'] <= $inicio) {
            throw new _cliente_error_api('La vigencia ya pudo utilizarse. Programe una nueva para conservar el historial.', 409, 'VIGENCIA_NO_EDITABLE');
        }
        if ($fila['com_cliente_id'] !== null && $this->datos->cliente((int)$fila['com_cliente_id'])['status'] !== 'activo') {
            throw new _cliente_error_api('El cliente está inactivo.', 409, 'CLIENTE_INACTIVO');
        }
        if ($this->solapes($producto, $fila, (int)$fila['precio_id'], true)) {
            throw new _cliente_error_api('Existe otra vigencia activa para ese periodo y alcance.', 409, 'VIGENCIA_SOLAPADA');
        }
        $this->datos->consulta("UPDATE com_precio_producto_vigencia SET status='activo',usuario_update_id=?
            WHERE id=? AND com_producto_id=?", [$this->usuario, $fila['precio_id'], $producto]);
    }

    private function marca(int $producto, string $status, array $fila): void
    {
        if (!$this->datos->disponible('com_producto_precio_estado')) {
            throw new _cliente_error_api('El catálogo de estados de precios aún no se encuentra instalado.', 503, 'PRECIOS_NO_INSTALADOS');
        }
        if ($fila['marca_status'] === $status) {
            return;
        }
        if ($status === 'activo' && $fila['com_cliente_id'] !== null && $this->datos->cliente((int)$fila['com_cliente_id'])['status'] !== 'activo') {
            throw new _cliente_error_api('El cliente está inactivo.', 409, 'CLIENTE_INACTIVO');
        }
        if ($status === 'activo' && $fila['com_tipo_cliente_id'] !== null
            && !$this->datos->consulta("SELECT 1 FROM com_tipo_cliente WHERE id=? AND status='activo'", [$fila['com_tipo_cliente_id']])->fetchColumn()) {
            throw new _cliente_error_api('El tipo de cliente no existe o está inactivo.', 409, 'CATALOGO_INACTIVO');
        }
        $this->datos->consulta('INSERT INTO com_producto_precio_estado (tipo,precio_id,com_producto_id,status,usuario_update_id)
            VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE status=VALUES(status),usuario_update_id=VALUES(usuario_update_id)',
            [$fila['tipo'],$fila['precio_id'],$producto,$status,$this->usuario]);
    }

    private function productoParaEscritura(int $id): array
    {
        if (!$this->link->inTransaction()) {
            throw new \LogicException('La operación de precios requiere una transacción abierta.');
        }
        $producto = $this->datos->producto($id, true);
        if ($producto['status'] !== 'activo') {
            throw new _cliente_error_api('El producto está inactivo.', 409, 'PRODUCTO_INACTIVO');
        }
        return $producto;
    }

    private function verificaModelo(mixed $resultado): void
    {
        if (errores::$error || $resultado === false || $resultado === null) {
            throw new _cliente_error_api('El sistema no confirmó la escritura del precio.', 409, 'PRECIO_NO_GUARDADO');
        }
    }

    private function exigeVersion(array $fila): void
    {
        $header = $_SERVER['HTTP_IF_MATCH'] ?? null;
        if (!is_string($header)) {
            throw new _cliente_error_api('Consulte el precio y envíe su versión en If-Match.', 412, 'VERSION_REQUERIDA');
        }
        if (!preg_match('/\A"([a-f0-9]{64})"\z/D', $header, $m)) {
            throw new _cliente_error_api('If-Match requiere un ETag de precio entre comillas.', 400, 'ETAG_INVALIDO');
        }
        if (!hash_equals(_producto_precio_datos::version($fila), $m[1])) {
            throw new _cliente_error_api('El precio cambió. Consulte su versión actual.', 412, 'VERSION_DESACTUALIZADA');
        }
    }

    private function advertencias(mixed $tipo): array
    {
        return match ($tipo) {
            'base', 'tipo_cliente', 'general_vigencia' => ['El cambio respeta los precios de mayor prioridad que apliquen a cada cliente.'],
            default => [],
        };
    }

    private function solo(array $datos, array $campos): void
    {
        if (array_diff(array_keys($datos), $campos)) {
            throw new _cliente_error_api('La solicitud contiene campos desconocidos.', 400, 'FILTRO_DESCONOCIDO');
        }
    }

    private function error(string $campo, string $codigo, string $mensaje): array
    {
        return ['campo' => $campo, 'codigo' => $codigo, 'mensaje' => $mensaje];
    }
}
