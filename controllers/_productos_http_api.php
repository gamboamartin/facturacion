<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\controllers;

use Closure;
use config\generales;
use gamboamartin\errores\errores;
use gamboamartin\facturacion\models\{
    _cliente_error_api, _permiso_accion_api, _producto_catalogos_api, _producto_dependencias_api,
    _producto_guardado_api, _producto_impuestos_api, _producto_lectura_api, _producto_operacion_api,
    _producto_precios_api, _producto_validacion_api, com_producto
};
use PDO;
use Throwable;

final class _productos_http_api
{
    public const ACCION_ESTADO = 'estado_producto_api';
    public const ACCION_HISTORIAL = 'historial_producto_api';
    private const CAMPOS_AUDITADOS = ['id','codigo','descripcion','precio','codigo_sat','status','com_tipo_producto_id',
        'cat_sat_cve_prod_id','cat_sat_unidad_id','cat_sat_obj_imp_id','cat_sat_conf_imps_id'];

    private readonly _permiso_accion_api $permisos;
    private readonly _producto_lectura_api $lectura;

    public function __construct(private readonly PDO $link, private readonly int $grupo, private readonly int $usuario)
    {
        $this->permisos = new _permiso_accion_api($link);
        $this->lectura = new _producto_lectura_api($link, $grupo, $usuario);
    }

    /** Devuelve ID, subrecurso e identificador específico si la ruta es válida. */
    public static function ruta(string $ruta): ?array
    {
        $base = '/api/v1/productos';
        if ($ruta === $base) {
            return ['', '', ''];
        }
        if (preg_match('#\A/api/v1/productos/(validar|capacidades|catalogos/([a-z-]+))\z#D', $ruta, $m)) {
            return ['', isset($m[2]) ? 'catalogos' : $m[1], $m[2] ?? ''];
        }
        if (preg_match('#\A/api/v1/productos/([1-9][0-9]*)(?:/(estado|precio-aplicable|historial|impuestos|precios)(?:/([^/]+)(/estado)?)?)?\z#D',
            $ruta, $m) !== 1) {
            return null;
        }
        [$id,$sub,$parte,$estado] = [$m[1],$m[2] ?? '',rawurldecode($m[3] ?? ''),isset($m[4])];
        if (!$estado && $parte === 'validar' && in_array($sub, ['precios','impuestos'], true)) {
            return [$id,$sub . '-validar',''];
        }
        if ($parte === '') {
            return [$id,$sub,''];
        }
        if ($sub !== 'precios' || !preg_match('/\A(?:base|(?:tipo_cliente|cliente|general_vigencia|cliente_vigencia):[1-9][0-9]*)\z/D', $parte)) {
            return null;
        }
        return [$id,$estado ? 'precios-estado' : 'precios',$parte];
    }

    public static function metodos(?int $id, string $subrecurso, ?string $parte): array
    {
        return match ($subrecurso) {
            'validar', 'precios-validar', 'impuestos-validar' => ['POST'],
            'capacidades', 'catalogos', 'precio-aplicable', 'historial' => ['GET'],
            'estado', 'precios-estado' => ['PATCH'],
            'impuestos' => ['GET','PATCH'],
            'precios' => $parte === null ? ['GET','POST'] : ['GET','PATCH'],
            default => $id === null ? ['GET','POST'] : ['GET','PATCH','PUT','DELETE'],
        };
    }

    public function ejecuta(string $metodo, ?int $id, string $sub, ?string $parte, array $datos, Closure $revalida): array
    {
        if ($metodo === 'GET' || in_array($sub, ['validar','precios-validar','impuestos-validar'], true)) {
            $this->link->exec('START TRANSACTION READ ONLY');
            try {
                return $this->lee($metodo, $id, $sub, $parte, $datos);
            } finally {
                if ($this->link->inTransaction()) {
                    $this->link->rollBack();
                }
            }
        }
        return $this->escribe($metodo, $id, $sub, $parte, $datos, $revalida);
    }

    private function lee(string $metodo, ?int $id, string $sub, ?string $parte, array $datos): array
    {
        return match ($sub) {
            'capacidades' => [200,$this->capacidades($datos)],
            'catalogos' => [200,(new _producto_catalogos_api($this->link,$this->grupo,$this->usuario))->catalogo((string)$parte,$datos)],
            'validar' => [200,(new _producto_validacion_api($this->link,$this->grupo,$this->usuario))->validar($datos)],
            'precios', 'precios-validar', 'precio-aplicable' => $this->precios()->ejecuta($metodo,$id,$sub,$parte,$datos),
            'impuestos', 'impuestos-validar' => $this->impuestos()->ejecuta($metodo,$id,$sub === 'impuestos-validar',$datos),
            'historial' => [200,$this->historial($id,$datos)],
            default => [200,$id === null ? $this->lectura->lista($datos) : $this->detalle($id,$datos)],
        };
    }

    private function detalle(int $id, array $datos): array
    {
        if ($datos === []) {
            return $this->lectura->detalle($id);
        }
        if ($datos !== ['incluir'=>'impacto_eliminacion']) {
            throw new _cliente_error_api('El parámetro incluir no es válido.', 400, 'FILTRO_INVALIDO');
        }
        $this->exige($this->permite('lista'));
        $elimina = $this->permite('elimina_bd');
        $desactiva = $this->permiteEstado();
        $this->exige($elimina || $desactiva);
        $producto = $this->lectura->fila($id);
        $motivos = $elimina ? [] : ['No tiene permiso para eliminar el producto.'];
        try {
            [$dependencias,$incompatibles] = (new _producto_dependencias_api($this->link))->impacto($id);
            if ($incompatibles) {
                $motivos[] = 'El producto tiene registros relacionados que deben conservarse.';
            }
        } catch (_cliente_error_api $e) {
            if ($e->codigo !== 'RELACIONES_NO_VERIFICADAS') {
                throw $e;
            }
            $dependencias = [];
            $motivos[] = $e->getMessage();
        }
        return ['exito'=>true,'id'=>$id,'puede_eliminar'=>$motivos === [],
            'puede_desactivar'=>$desactiva && $producto['status'] === 'activo'
                && !(new _producto_dependencias_api($this->link))->automaticoActivo($id),'dependencias'=>$dependencias,
            'motivos_bloqueo'=>$motivos,'version'=>$this->lectura->version($producto)];
    }

    private function historial(int $id, array $datos): array
    {
        $this->exige($this->permite('lista') && $this->permite(self::ACCION_HISTORIAL));
        $this->exigeInstalado('com_producto_operacion_api');
        $historial = $this->auditoria()->historial($id, $datos);
        if (!$historial['registros']) {
            $q = $this->link->prepare('SELECT 1 FROM com_producto_operacion_api WHERE producto_id=? AND interfaz=? LIMIT 1');
            $q->execute([$id,$this->interfaz()]);
            if (!$q->fetchColumn()) {
                $this->lectura->fila($id);
            }
        }
        return $historial + ['producto_id'=>$id];
    }

    private function capacidades(array $datos): array
    {
        if ($datos !== []) {
            throw new _cliente_error_api('Capacidades no admite filtros.', 400, 'FILTRO_INVALIDO');
        }
        $lista = $this->permite('lista');
        $auditoria = $this->instalado('com_producto_operacion_api');
        $precios = $lista && $this->permite('aplicar_precio');
        $vigencia = $this->instalado('com_precio_producto_vigencia');
        return ['exito'=>true,'version_api'=>'1.0','capacidades'=>[
            'buscar'=>$lista,'consultar'=>$lista,'crear'=>$auditoria && $this->permite('alta_bd'),
            'modificar'=>$auditoria && $this->permite('modifica_bd'),'desactivar'=>$auditoria && $this->permiteEstado(),
            'reactivar'=>$auditoria && $this->permiteEstado(),'eliminar'=>$auditoria && $this->permite('elimina_bd'),
            'precios_base'=>$precios,'precios_cliente'=>$precios && $this->instalado('com_precio_cliente'),
            'precios_tipo_cliente'=>$precios && $this->instalado('com_conf_precio'),'precios_vigencia'=>$precios && $vigencia,
            'modificar_precios'=>$precios && $auditoria && $this->permite('aplicar_precio_bd'),
            'programar_precios'=>$precios && $auditoria && $vigencia && $this->permite('aplicar_precio_bd'),
            'simular_precios'=>$precios,'consultar_impuestos'=>$lista,
            'administrar_impuestos'=>$auditoria && $this->permite('modifica_bd'),
            'consultar_historial'=>$lista && $auditoria && $this->permite(self::ACCION_HISTORIAL),
        ],'filtros_disponibles'=>$this->lectura->filtrosDisponibles(),
            'catalogos_disponibles'=>$lista || $this->permite('alta_bd') || $this->permite('modifica_bd')
                ? array_keys(_producto_catalogos_api::TABLAS) : [],
            'limite_maximo'=>100,'limite_sugerido'=>5];
    }

    private function escribe(string $metodo, ?int $id, string $sub, ?string $parte, array $datos, Closure $revalida): array
    {
        $this->exigeInstalado('com_producto_operacion_api');
        $autoriza = function () use ($metodo,$sub,$datos,$revalida): void {
            $revalida();
            if (str_starts_with($sub, 'precios')) {
                $this->precios()->autoriza($metodo,$sub,$datos);
                return;
            }
            $this->exige(match ($sub) {
                'estado' => $this->permiteEstado(),
                'impuestos' => $this->permite('modifica_bd'),
                default => $this->permite(match ($metodo) {
                    'POST'=>'alta_bd','DELETE'=>'elimina_bd',default=>'modifica_bd',
                }),
            });
        };
        $version = $_SERVER['HTTP_IF_MATCH'] ?? null;
        $operacion = match ($sub) {
            'estado' => ($datos['status'] ?? null) === 'activo' ? 'reactivacion' : 'baja',
            'precios-estado'=>'estado_precio', 'precios'=>$metodo === 'POST' ? 'alta_precio' : 'modificacion_precio',
            'impuestos'=>'impuestos',default=>match ($metodo) {'POST'=>'alta','DELETE'=>'eliminacion',default=>'modificacion'},
        };
        return $this->auditoria()->ejecuta($operacion, $id, $parte, ['datos'=>$datos,'if_match'=>$version],
            $_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? null,$autoriza,
            fn(): array => $this->aplica($metodo,$id,$sub,$parte,$datos,$version,$autoriza));
    }

    private function aplica(string $metodo, ?int $id, string $sub, ?string $parte, array $datos, ?string $version,
        Closure $autoriza): array
    {
        $fila = $id === null ? null : $this->lectura->fila($id,true);
        $esPrecio = str_starts_with($sub, 'precios');
        if ($fila !== null && !$esPrecio) {
            $this->compruebaVersion($fila,$version,$metodo === 'DELETE' || in_array($sub,['estado','impuestos'],true));
        }
        $anterior = $this->estadoAuditable($id,$fila,$sub,$parte ?? (($datos['tipo'] ?? '') === 'base' ? 'base' : null));
        $autoriza();
        [$http,$cuerpo] = match ($sub) {
            'estado' => $this->estado($id,$fila,$datos),
            'precios','precios-estado' => $this->precios()->ejecuta($metodo,$id,$sub,$parte,$datos),
            'impuestos' => $this->impuestos()->ejecuta($metodo,$id,false,$datos),
            default => $metodo === 'DELETE' ? $this->elimina($id) :
                (new _producto_guardado_api($this->link,$this->grupo,$this->usuario))->guarda($id,$datos),
        };
        $id ??= (int)($cuerpo['id'] ?? $cuerpo['registro']['id'] ?? 0);
        $cuerpo['id'] ??= $id;
        $nueva = $metodo === 'DELETE' ? null : $this->lectura->fila($id);
        if ($nueva !== null && !$esPrecio) {
            $cuerpo['version'] = $this->lectura->version($nueva);
        }
        $referencia = $parte ?? ($esPrecio ? ($cuerpo['registro']['id'] ?? $cuerpo['precio_id'] ?? null) : null);
        $posterior = $this->estadoAuditable($id,$nueva,$sub,is_string($referencia) ? $referencia : null);
        if ($esPrecio && $referencia === null) {
            $posterior = $cuerpo['registro'] ?? $posterior;
        }
        return [$http,$cuerpo,$anterior,$posterior];
    }

    private function estadoAuditable(?int $id, ?array $fila, string $sub, ?string $parte): ?array
    {
        if ($id === null || $fila === null) {
            return null;
        }
        if (str_starts_with($sub, 'precios')) {
            return $parte === null ? null : $this->precios()->auditable($id,$parte);
        }
        $estado = array_intersect_key($fila, array_flip(self::CAMPOS_AUDITADOS));
        if ($sub === 'impuestos') {
            foreach (['fc_conf_traslado'=>'traslados','fc_conf_retenido'=>'retenciones'] as $tabla=>$tipo) {
                $q = $this->link->prepare("SELECT cat_sat_tipo_factor_id,cat_sat_factor_id,cat_sat_tipo_impuesto_id
                    FROM $tabla WHERE com_producto_id=? ORDER BY id");
                $q->execute([$id]);
                $estado[$tipo] = $q->fetchAll(PDO::FETCH_ASSOC);
            }
        }
        return $estado;
    }

    private function compruebaVersion(array $fila, ?string $version, bool $obligatoria): void
    {
        if ($version === null) {
            if ($obligatoria) {
                throw new _cliente_error_api('Consulta el producto y envía su versión en If-Match.', 412, 'VERSION_REQUERIDA');
            }
            return;
        }
        if (preg_match('/\A"([a-f0-9]{64})"\z/D', $version,$m) !== 1) {
            throw new _cliente_error_api('If-Match requiere el ETag del producto entre comillas.',400,'ETAG_INVALIDO');
        }
        if (!hash_equals($this->lectura->version($fila),$m[1])) {
            throw new _cliente_error_api('El producto cambió. Consulta su versión actual.',412,'VERSION_DESACTUALIZADA');
        }
    }

    private function estado(int $id, array $fila, array $datos): array
    {
        $estado = $datos['status'] ?? null;
        if (array_keys($datos) !== ['status'] || !in_array($estado,['activo','inactivo'],true)) {
            throw new _cliente_error_api('Indica un estado activo o inactivo.',422,'ESTADO_INVALIDO');
        }
        if (!in_array($fila['status'],['activo','inactivo'],true)) {
            throw new _cliente_error_api('El estado actual no admite la transición.',409,'ESTADO_NO_TRANSICIONABLE');
        }
        if ($estado !== $fila['status']) {
            if ($estado === 'inactivo' && (new _producto_dependencias_api($this->link))->automaticoActivo($id)) {
                throw new _cliente_error_api('Desactiva primero las configuraciones automáticas activas del producto.',409,
                    'PRODUCTO_CON_PROGRAMACION_ACTIVA');
            }
            $resultado = (new com_producto($this->link))->status(campo:'status',registro_id:$id);
            if (errores::$error || (is_array($resultado) && !empty($resultado['error']))) {
                throw new _cliente_error_api('El sistema rechazó el cambio de estado.',409,'ESTADO_NO_TRANSICIONABLE');
            }
        }
        if ($this->lectura->fila($id)['status'] !== $estado) {
            throw new _cliente_error_api('El sistema no confirmó el cambio de estado.',409,'ESTADO_NO_TRANSICIONABLE');
        }
        return [200,['exito'=>true,'id'=>$id,'status_anterior'=>$fila['status'],'status'=>$estado]];
    }

    private function elimina(int $id): array
    {
        [$dependencias,$bloquea] = (new _producto_dependencias_api($this->link))->impacto($id);
        if ($bloquea) {
            throw new _cliente_error_api('El producto tiene registros relacionados que deben conservarse.',409,
                'PRODUCTO_CON_DEPENDENCIAS',['dependencias'=>$dependencias,'puede_desactivar'=>$this->permiteEstado()]);
        }
        $resultado = (new com_producto($this->link))->elimina_bd($id);
        if (errores::$error || (is_array($resultado) && !empty($resultado['error']))) {
            throw new _cliente_error_api('El sistema rechazó la eliminación del producto.',409,'PRODUCTO_CON_DEPENDENCIAS');
        }
        $q = $this->link->prepare('SELECT 1 FROM com_producto WHERE id=?');
        $q->execute([$id]);
        if ($q->fetchColumn()) {
            throw new _cliente_error_api('El sistema no confirmó la eliminación.',409,'PRODUCTO_CON_DEPENDENCIAS');
        }
        return [200,['exito'=>true,'id'=>$id,'mensaje'=>'Producto eliminado.']];
    }

    private function exigeInstalado(string $tabla): void
    {
        if (!$this->instalado($tabla)) {
            throw new _cliente_error_api('La instalación requiere habilitar la administración de productos.',503,'ESCRITURA_NO_DISPONIBLE');
        }
    }

    private function instalado(string $tabla): bool
    {
        $q = $this->link->prepare("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
            AND TABLE_NAME=? AND TABLE_TYPE='BASE TABLE'");
        $q->execute([$tabla]);
        return (bool)$q->fetchColumn();
    }

    private function exige(bool $permitido): void
    {
        if (!$permitido) {
            throw new _cliente_error_api('Sin permiso para esta operación de productos.',403,'SIN_PERMISO');
        }
    }

    private function permiteEstado(): bool
    {
        return $this->permite(self::ACCION_ESTADO) || $this->permite('status');
    }

    private function permite(string $accion): bool
    {
        return $this->permisos->permite($this->grupo,'com_producto',$accion);
    }

    private function auditoria(): _producto_operacion_api
    {
        return new _producto_operacion_api($this->link,$this->usuario,$this->grupo,$this->interfaz());
    }

    private function interfaz(): string
    {
        return hash('sha256',(new generales())->url_base);
    }

    private function precios(): _producto_precios_api
    {
        return new _producto_precios_api($this->link,$this->grupo,$this->usuario);
    }

    private function impuestos(): _producto_impuestos_api
    {
        return new _producto_impuestos_api($this->link,$this->grupo,$this->usuario);
    }
}
