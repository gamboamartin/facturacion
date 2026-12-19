<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use InvalidArgumentException;
use PDO;

final class _producto_validacion_api
{
    public const CATALOGOS = [
        'cat_sat_cve_prod_id' => 'claves-sat',
        'cat_sat_unidad_id' => 'unidades',
        'cat_sat_obj_imp_id' => 'objetos-impuesto',
        'cat_sat_conf_imps_id' => 'configuraciones-impuestos',
        'com_tipo_producto_id' => 'tipos-producto',
    ];
    private const TEXTOS = ['codigo', 'descripcion'];

    public function __construct(private readonly PDO $link, private readonly int $grupo, private readonly int $usuario)
    {
    }

    public function validar(array $entrada): array
    {
        $operacion = $entrada['operacion'] ?? null;
        $datos = $entrada['datos'] ?? [];
        if (!is_string($operacion) || !is_array($datos) || ($datos !== [] && array_is_list($datos))
            || array_diff(array_keys($entrada), ['operacion', 'id', 'version', 'datos'])
            || ($operacion === 'alta' && (array_key_exists('id', $entrada) || array_key_exists('version', $entrada)))) {
            throw new _cliente_error_api('Indique la operación y el objeto datos del producto.', 400, 'SOLICITUD_INVALIDA');
        }
        $id = array_key_exists('id', $entrada) ? _cliente_lectura_api::id($entrada['id']) : null;
        $version = $entrada['version'] ?? null;
        if ($version !== null && (!is_string($version) || !preg_match('/\A[a-f0-9]{64}\z/D', $version))) {
            throw new _cliente_error_api('La versión del producto no es válida.', 400, 'VERSION_INVALIDA');
        }
        $salida = $this->validarDatos($operacion, $datos, $id, $version);
        $salida['datos'] = (object)$salida['datos'];
        return $salida;
    }

    /** Se emplea también en cada escritura, sobre la fila bloqueada por el llamador. */
    public function validarDatos(string $operacion, array $entrada, ?int $id = null, ?string $version = null): array
    {
        $alta = $operacion === 'alta';
        if (!$alta && ($operacion !== 'modificacion' || $id === null)) {
            throw new _cliente_error_api('Indique alta o modificación con ID válido.', 400, 'OPERACION_INVALIDA');
        }
        $lectura = new _producto_lectura_api($this->link, $this->grupo, $this->usuario);
        $lectura->exige($alta ? 'alta_bd' : 'modifica_bd');
        $anterior = $alta ? [] : $lectura->fila($id);
        if ($version !== null && !hash_equals($lectura->version($anterior), $version)) {
            throw new _cliente_error_api('El producto cambió. Consulta su versión actual.', 412, 'VERSION_DESACTUALIZADA');
        }
        $requeridos = [...self::TEXTOS, 'precio', ...array_keys(self::CATALOGOS)];
        [$normalizados, $errores] = self::normalizados($entrada);
        $registro = array_replace(array_intersect_key($anterior, array_fill_keys($requeridos, true)), $normalizados);
        [$predeterminados, $sugeridos] = $alta ? $this->sugerencias($entrada) : [[], []];
        $registro += $predeterminados;
        $faltantes = $alta ? array_values(array_diff($requeridos, array_keys($registro))) : [];
        $catalogo = new _producto_impuestos_api($this->link, $this->grupo, $this->usuario);
        $errores = [...$errores, ...$catalogo->validarCatalogos($alta ? $registro : $normalizados)];
        [$duplicados, $bloquea] = $this->duplicados($normalizados, $id, $lectura->permite('lista'));
        $cambios = self::cambios($normalizados, $anterior);
        $avisos = [];
        if (!$alta && $cambios === []) {
            $avisos[] = ['codigo' => 'SIN_CAMBIOS', 'mensaje' => 'La captura aún no cambia el producto.'];
        }
        if (array_filter($duplicados, static fn(array $d): bool => $d['campo'] === 'descripcion')) {
            $avisos[] = ['codigo' => 'DESCRIPCION_DUPLICADA', 'mensaje' => 'Ya existe un producto con esa descripción.'];
        }
        return ['exito' => true,
            'listo_para_guardar' => $faltantes === [] && $errores === [] && !$bloquea && $normalizados !== [],
            'datos' => $registro, 'requeridos' => $requeridos, 'opcionales' => [], 'faltantes' => $faltantes,
            'errores' => $errores, 'invalidos' => array_values(array_unique(array_column($errores, 'campo'))),
            'advertencias' => $avisos, 'duplicados' => $duplicados, 'duplicado_detectado' => $bloquea,
            'valores_predeterminados' => (object)$predeterminados, 'valores_sugeridos' => (object)$sugeridos,
            'catalogos' => self::CATALOGOS, 'dependencias' => (object)['cat_sat_conf_imps_id' => ['cat_sat_obj_imp_id']],
            'cambios' => $cambios];
    }

    private static function normalizados(array $entrada): array
    {
        $registro = $errores = [];
        foreach ($entrada as $campo => $valor) {
            try {
                if (in_array($campo, self::TEXTOS, true)) {
                    $registro[$campo] = self::normalizarTexto($valor);
                } elseif (isset(self::CATALOGOS[$campo])) {
                    $registro[$campo] = _cliente_lectura_api::id($valor);
                } elseif ($campo === 'precio') {
                    $registro[$campo] = _precio_producto_vigente::normalizar_precio($valor);
                } else {
                    $errores[] = self::error((string)$campo, 'CAMPO_DESCONOCIDO', 'El campo no está permitido.');
                }
            } catch (InvalidArgumentException | _cliente_error_api $e) {
                $codigo = match ($campo) {
                    'precio' => 'PRECIO_INVALIDO', 'codigo', 'descripcion' => 'TEXTO_INVALIDO',
                    default => 'IDENTIFICADOR_INVALIDO',
                };
                $errores[] = self::error((string)$campo, $codigo, $e->getMessage());
            }
        }
        return [$registro, $errores];
    }

    private static function normalizarTexto(mixed $valor): string
    {
        if (!is_string($valor) || !mb_check_encoding($valor, 'UTF-8') || preg_match('/[\x00-\x1f\x7f]/', $valor)
            || trim($valor) === '' || mb_strlen(trim($valor)) > 200) {
            throw new InvalidArgumentException('Indique texto de uno a 200 caracteres sin caracteres de control.');
        }
        return trim($valor);
    }

    private function duplicados(array $datos, ?int $id, bool $visible): array
    {
        $coincidencias = [];
        $bloquea = false;
        foreach (self::TEXTOS as $campo) {
            if (!isset($datos[$campo])) {
                continue;
            }
            $params = [$datos[$campo]];
            $sql = "SELECT id FROM com_producto WHERE $campo=?";
            if ($id !== null) {
                $sql .= ' AND id<>?';
                $params[] = $id;
            }
            $q = $this->link->prepare($sql . ' ORDER BY id LIMIT 5');
            $q->execute($params);
            $filas = $q->fetchAll(PDO::FETCH_COLUMN);
            $bloquea = $bloquea || ($campo === 'codigo' && $filas !== []);
            foreach ($filas as $coincidencia) {
                $coincidencias[] = $visible ? ['campo' => $campo, 'id' => (int)$coincidencia] : ['campo' => $campo];
                if (!$visible) {
                    break;
                }
            }
        }
        return [$coincidencias, $bloquea];
    }

    private function sugerencias(array $entrada): array
    {
        $predeterminados = $sugeridos = [];
        if (!array_diff_key(self::CATALOGOS, $entrada)) {
            return [[], []];
        }
        $q = $this->link->query("SELECT TABLE_NAME FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA=DATABASE() AND COLUMN_NAME='predeterminado'");
        $tablasDefault = array_flip($q->fetchAll(PDO::FETCH_COLUMN));
        foreach (array_diff_key(self::CATALOGOS, $entrada) as $campo => $catalogo) {
            $tabla = _producto_catalogos_api::TABLAS[$catalogo];
            $sql = "SELECT id FROM $tabla WHERE status='activo'";
            if (isset($tablasDefault[$tabla])) {
                $default = $this->link->query($sql . " AND predeterminado='activo' ORDER BY id LIMIT 2")
                    ->fetchAll(PDO::FETCH_COLUMN);
                if (count($default) === 1) {
                    $predeterminados[$campo] = (int)$default[0];
                    continue;
                }
            }
            $opciones = $this->link->query($sql . ' ORDER BY id LIMIT 2')->fetchAll(PDO::FETCH_COLUMN);
            if (count($opciones) === 1) {
                $sugeridos[$campo] = (int)$opciones[0];
            }
        }
        return [$predeterminados, $sugeridos];
    }

    private static function cambios(array $datos, array $anteriores): array
    {
        $cambios = [];
        foreach ($datos as $campo => $nuevo) {
            $anterior = $anteriores[$campo] ?? null;
            if ($campo === 'precio' && $anterior !== null) {
                $anterior = number_format((float)$anterior, 2, '.', '');
            }
            if ((string)$anterior !== (string)$nuevo) {
                $cambios[] = ['campo' => $campo, 'anterior' => $anterior, 'nuevo' => $nuevo];
            }
        }
        return $cambios;
    }

    private static function error(string $campo, string $codigo, string $mensaje): array
    {
        return ['campo' => $campo, 'codigo' => $codigo, 'mensaje' => $mensaje];
    }
}
