<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use gamboamartin\errores\errores;
use PDO;

final class _producto_impuestos_api
{
    private const EDITABLES = ['cat_sat_obj_imp_id', 'cat_sat_conf_imps_id'];
    private const ACTUALES = ['traslados' => 'fc_conf_traslado', 'retenciones' => 'fc_conf_retenido'];
    private const REGLAS = ['traslados' => 'cat_sat_traslado_conf', 'retenciones' => 'cat_sat_retencion_conf'];

    public function __construct(private readonly PDO $link, private readonly int $grupo, private readonly int $usuario)
    {
    }

    public function ejecuta(string $metodo, int $id, bool $simula, array $datos): array
    {
        $lectura = new _producto_lectura_api($this->link, $this->grupo, $this->usuario);
        $lectura->exige($metodo === 'GET' ? 'lista' : 'modifica_bd');
        $fila = $lectura->fila($id, !$simula && $metodo !== 'GET');
        if ($metodo === 'GET') {
            if ($datos !== []) {
                throw new _cliente_error_api('La consulta de impuestos no admite filtros.', 400, 'FILTRO_INVALIDO');
            }
            return [200, ['exito' => true, 'id' => $id, 'version' => $lectura->version($fila)] + $this->actuales($id, $fila)];
        }

        [$cambios, $errores] = $this->cambios($datos);
        $actual = $this->actuales($id, $fila);
        $efectivo = array_replace($fila, $cambios);
        $errores = [...$errores, ...$this->validarCatalogos(array_intersect_key($efectivo, array_flip(self::EDITABLES)))];
        if ($simula) {
            return [200, $this->simula($id, $actual, $efectivo, $cambios, $errores)];
        }
        if ($errores !== [] || $cambios === []) {
            throw new _cliente_error_api('La configuración de impuestos no es válida.', 422, 'IMPUESTOS_INVALIDOS',
                ['errores' => $errores]);
        }
        if (!$this->link->inTransaction()) {
            throw new \LogicException('La escritura fiscal requiere una transacción.');
        }
        $resultado = (new com_producto($this->link))->modifica_bd(registro: $cambios, id: $id);
        if (errores::$error || (is_array($resultado) && !empty($resultado['error']))) {
            throw new _cliente_error_api('No se pudo regenerar la configuración fiscal del producto.', 409, 'IMPUESTOS_RECHAZADOS');
        }
        $fila = $lectura->fila($id);
        return [200, ['exito' => true, 'id' => $id, 'version' => $lectura->version($fila)] + $this->actuales($id, $fila)];
    }

    /** Consulta aplicada incluso a configuraciones fiscales históricas posteriormente inactivas. */
    public function actuales(int $id, array $fila): array
    {
        $salida = [];
        foreach (self::ACTUALES as $tipo => $tabla) {
            $salida[$tipo] = $this->filasImpuesto($tabla, 'com_producto_id', $id);
        }
        $q = $this->link->prepare('SELECT id,fc_conf_automatico_id,cantidad,status
            FROM fc_conf_aut_producto WHERE com_producto_id=? ORDER BY id');
        $q->execute([$id]);
        return $salida + [
            'objeto_impuesto' => $this->identidad('cat_sat_obj_imp', $fila['cat_sat_obj_imp_id'] ?? null),
            'configuracion_impuestos' => $this->identidad('cat_sat_conf_imps', $fila['cat_sat_conf_imps_id'] ?? null),
            'configuraciones_automaticas' => $q->fetchAll(PDO::FETCH_ASSOC),
        ];
    }

    /** Los catálogos de captura siempre son explícitos y pertenecen a esta instalación. */
    public function validarCatalogos(array $datos): array
    {
        $errores = [];
        foreach (array_intersect_key(_producto_validacion_api::CATALOGOS, $datos) as $campo => $catalogo) {
            $fila = $this->identidad(_producto_catalogos_api::TABLAS[$catalogo], $datos[$campo]);
            if ($fila === null || $fila['status'] !== 'activo') {
                $errores[] = ['campo' => $campo, 'codigo' => 'CATALOGO_INVALIDO',
                    'mensaje' => 'El elemento seleccionado no existe o está inactivo.'];
                continue;
            }
            if ($campo === 'cat_sat_conf_imps_id') {
                array_push($errores, ...$this->validaConfiguracion((int)$datos[$campo]));
            }
        }
        return $errores;
    }

    private function validaConfiguracion(int $id): array
    {
        foreach (self::REGLAS as $tabla) {
            foreach ($this->filasImpuesto($tabla, 'cat_sat_conf_imps_id', $id) as $regla) {
                if ($regla['status'] !== 'activo' || $regla['impuesto']['status'] !== 'activo'
                    || $regla['tipo_factor']['status'] !== 'activo' || $regla['tasa_cuota']['status'] !== 'activo') {
                    return [['campo' => 'cat_sat_conf_imps_id', 'codigo' => 'CONFIGURACION_FISCAL_INACTIVA',
                        'mensaje' => 'La configuración refiere una regla fiscal inactiva o incompleta.']];
                }
            }
        }
        return [];
    }

    private function simula(int $id, array $actual, array $fila, array $cambios, array $errores): array
    {
        $propuesta = [
            'objeto_impuesto' => $this->identidad('cat_sat_obj_imp', $fila['cat_sat_obj_imp_id'] ?? null),
            'configuracion_impuestos' => $this->identidad('cat_sat_conf_imps', $fila['cat_sat_conf_imps_id'] ?? null),
            'configuraciones_automaticas' => $actual['configuraciones_automaticas'],
        ];
        $agregar = $retirar = $avisos = [];
        foreach (self::REGLAS as $tipo => $tabla) {
            $propuesta[$tipo] = $propuesta['configuracion_impuestos'] !== null
                ? $this->filasImpuesto($tabla, 'cat_sat_conf_imps_id', (int)$fila['cat_sat_conf_imps_id']) : [];
            $origen = self::porClave($actual[$tipo]);
            $propuestos = self::porClave($propuesta[$tipo]);
            $agregar[$tipo] = array_values(array_diff_key($propuestos, $origen));
            $retirar[$tipo] = array_values(array_diff_key($origen, $propuestos));
        }
        if (($propuesta['objeto_impuesto']['codigo'] ?? null) === '02'
            && $propuesta['traslados'] === [] && $propuesta['retenciones'] === []) {
            $avisos[] = ['codigo' => 'OBJETO_SIN_REGLAS', 'mensaje' => 'El objeto del impuesto no tiene reglas fiscales en la configuración elegida.'];
        }
        return ['exito' => true, 'id' => $id, 'listo_para_guardar' => $cambios !== [] && $errores === [],
            'actual' => $actual, 'propuesta' => $propuesta, 'agregar' => $agregar, 'retirar' => $retirar,
            'dependencias' => ['configuraciones_automaticas' => count($actual['configuraciones_automaticas'])],
            'advertencias' => $avisos, 'errores' => $errores];
    }

    private static function porClave(array $reglas): array
    {
        $indices = [];
        foreach ($reglas as $regla) {
            $clave = implode(':', [$regla['impuesto']['id'], $regla['tipo_factor']['id'], $regla['tasa_cuota']['id']]);
            $indices[$clave] = $regla;
        }
        return $indices;
    }

    private function cambios(array $datos): array
    {
        $normalizados = $errores = [];
        foreach ($datos as $campo => $valor) {
            if (!in_array($campo, self::EDITABLES, true)) {
                $errores[] = ['campo' => (string)$campo, 'codigo' => 'CAMPO_DESCONOCIDO',
                    'mensaje' => 'La configuración se cambia mediante el objeto y el catálogo fiscal.'];
                continue;
            }
            try {
                $normalizados[$campo] = _cliente_lectura_api::id($valor);
            } catch (_cliente_error_api $e) {
                $errores[] = ['campo' => $campo, 'codigo' => 'IDENTIFICADOR_INVALIDO', 'mensaje' => $e->getMessage()];
            }
        }
        return [$normalizados, $errores];
    }

    private function identidad(string $tabla, mixed $id): ?array
    {
        if ($id === null || (int)$id < 1) {
            return null;
        }
        $q = $this->link->prepare("SELECT id,codigo,descripcion,status FROM $tabla WHERE id=?");
        $q->execute([$id]);
        $fila = $q->fetch(PDO::FETCH_ASSOC);
        return $fila === false ? null : ['id' => (int)$fila['id'], 'codigo' => (string)$fila['codigo'],
            'descripcion' => (string)$fila['descripcion'], 'status' => $fila['status']];
    }

    private function filasImpuesto(string $tabla, string $columna, int $id): array
    {
        $sql = "SELECT r.status,i.id AS impuesto_id,i.codigo AS impuesto_codigo,i.descripcion AS impuesto_descripcion,
            i.status AS impuesto_status,t.id AS tipo_id,t.codigo AS tipo_codigo,t.descripcion AS tipo_descripcion,
            t.status AS tipo_status,f.id AS factor_id,f.codigo AS factor_codigo,f.descripcion_select AS factor_descripcion,
            f.status AS factor_status,f.factor
            FROM $tabla r LEFT JOIN cat_sat_tipo_impuesto i ON i.id=r.cat_sat_tipo_impuesto_id
            LEFT JOIN cat_sat_tipo_factor t ON t.id=r.cat_sat_tipo_factor_id
            LEFT JOIN cat_sat_factor f ON f.id=r.cat_sat_factor_id WHERE r.$columna=? ORDER BY r.id";
        $q = $this->link->prepare($sql);
        $q->execute([$id]);
        return array_map(static fn(array $regla): array => [
            'status' => $regla['status'], 'impuesto' => self::dim($regla, 'impuesto'),
            'tipo_factor' => self::dim($regla, 'tipo'), 'tasa_cuota' => self::dim($regla, 'factor')
                + ['valor' => $regla['factor'] === null ? null : (string)$regla['factor']],
        ], $q->fetchAll(PDO::FETCH_ASSOC));
    }

    private static function dim(array $fila, string $prefijo): array
    {
        return ['id' => $fila[$prefijo . '_id'] === null ? null : (int)$fila[$prefijo . '_id'],
            'codigo' => $fila[$prefijo . '_codigo'], 'descripcion' => $fila[$prefijo . '_descripcion'],
            'status' => $fila[$prefijo . '_status']];
    }
}
