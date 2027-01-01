<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use gamboamartin\cat_sat\models\_validacion;
use gamboamartin\errores\errores;
use gamboamartin\validacion\validacion;
use PDO;
use Yosymfony\Toml\Toml;

final class _cliente_validacion_api
{
    private const TEXTOS = [
        'razon_social', 'rfc', 'telefono', 'calle', 'numero_exterior', 'numero_interior', 'cp', 'colonia',
    ];
    private const CATALOGOS = [
        'com_tipo_cliente_id' => 'tipos-cliente',
        'cat_sat_tipo_persona_id' => 'tipos-persona',
        'cat_sat_regimen_fiscal_id' => 'regimenes-fiscales',
        'cat_sat_moneda_id' => 'monedas',
        'cat_sat_forma_pago_id' => 'formas-pago',
        'cat_sat_metodo_pago_id' => 'metodos-pago',
        'cat_sat_uso_cfdi_id' => 'usos-cfdi',
        'cat_sat_tipo_de_comprobante_id' => 'tipos-comprobante',
        'dp_municipio_id' => 'municipios',
    ];
    /** Modelos de catálogo consultados por com_cliente::alta_bd para completar llaves omitidas. */
    private const TABLAS_DEFAULT = [
        'com_tipo_cliente', 'cat_sat_regimen_fiscal', 'cat_sat_moneda', 'cat_sat_forma_pago',
        'cat_sat_metodo_pago', 'cat_sat_uso_cfdi', 'cat_sat_tipo_de_comprobante', 'dp_calle_pertenece',
    ];
    private const NECESARIOS_ALTA = [
        'rfc', 'razon_social', 'telefono', 'cp', 'calle', 'colonia', 'numero_exterior',
        'dp_municipio_id', 'dp_calle_pertenece_id', 'cat_sat_tipo_persona_id',
    ];

    public function __construct(
        private readonly PDO $link,
        private readonly int $grupo,
        private readonly int $usuario,
    ) {
    }

    /** Cada lote conserva solo las consultas comunes a sus altas y se descarta después. */
    private ?com_cliente $modeloLote = null;
    private array $defectosLote = [];
    private array $municipiosLote = [];
    private array $catalogosLote = [];
    private array $fiscalesLote = [];
    private array $rfcLote = [];

    public function iniciarLote(array $filas): void
    {
        $this->permiso('alta_bd');
        $this->modeloLote = new com_cliente($this->link);
        $this->defectosLote = $this->predeterminados();
        $this->municipiosLote = $this->catalogosLote = $this->fiscalesLote = [];
        $this->rfcLote = [];
        $rfcs = array_unique(array_map(static fn($fila)=>mb_strtoupper($fila['rfc']), $filas));
        foreach (array_chunk($rfcs, 500) as $grupo) {
            $marcas = implode(',', array_fill(0, count($grupo), '?'));
            $q = $this->link->prepare("SELECT rfc FROM com_cliente WHERE rfc IN ($marcas)");
            $q->execute($grupo);
            foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $rfc) $this->rfcLote[mb_strtoupper($rfc)] = true;
        }
    }

    public function validar(array $entrada): array
    {
        $operacion = $entrada['operacion'] ?? null;
        $datos = $entrada['datos'] ?? null;
        if (!is_string($operacion) || !is_array($datos) || ($datos !== [] && array_is_list($datos))
            || array_diff(array_keys($entrada), ['operacion', 'id', 'version', 'datos'])) {
            throw new _cliente_error_api('Indique la operación y el objeto datos.', 400, 'SOLICITUD_INVALIDA');
        }
        $id = self::id($entrada['id'] ?? null);
        $version = $entrada['version'] ?? null;
        if ($version !== null && (!is_string($version) || !preg_match('/\A[a-f0-9]{64}\z/D', $version))) {
            throw new _cliente_error_api('La versión del cliente no es válida.', 400, 'VERSION_INVALIDA');
        }
        if ($operacion === 'alta' && (array_key_exists('id', $entrada) || $version !== null)) {
            throw new _cliente_error_api('El alta no recibe ID ni versión.', 400, 'SOLICITUD_INVALIDA');
        }
        $resultado = $this->validar_datos($operacion, $datos, $id, $version);
        $resultado['datos'] = (object)$resultado['datos'];
        return $resultado;
    }

    public function validar_datos(string $operacion, array $datos, ?int $id = null, ?string $version = null): array
    {
        $alta = $operacion === 'alta';
        if (!$alta && ($operacion !== 'modificacion' || $id === null || $id < 1)) {
            throw new _cliente_error_api('Indique alta o modificación con ID válido.', 400, 'OPERACION_INVALIDA');
        }
        if (!$alta || !$this->modeloLote) $this->permiso($alta ? 'alta_bd' : 'modifica_bd');
        $lectura = new _cliente_lectura_api($this->link, $this->grupo, $this->usuario);
        $anterior = $alta ? [] : $lectura->registroVisible($id);
        if ($version !== null && $id !== null) {
            _cliente_version_api::verifica(_cliente_version_api::desde($anterior, $this->link), $version);
        }

        $modelo = $this->modeloLote ?? new com_cliente($this->link);
        $textos = in_array('nombre_comercial', $modelo->campos_tabla, true)
            ? [...self::TEXTOS, 'nombre_comercial'] : self::TEXTOS;
        $campos = [...$textos, ...array_keys(self::CATALOGOS)];
        if ($alta) {
            $campos[] = 'dp_calle_pertenece_id';
        }
        [$normalizados, $errores] = $this->normalizar($datos, $campos, $textos);
        $registro = array_replace(array_intersect_key($anterior, array_fill_keys($campos, true)), $normalizados);
        $predeterminados = $alta ? ($this->modeloLote ? $this->defectosLote : $this->predeterminados()) : [];
        $predeterminados = array_diff_key($predeterminados, $datos);
        $registro += $predeterminados;
        $domicilio = $alta || array_intersect(['cp', 'dp_municipio_id', 'colonia'], array_keys($normalizados));
        $municipio = $domicilio ? $this->valida_domicilio($registro, $errores) : null;
        $sugeridos = $alta ? $this->sugerencias($registro, $municipio) : [];
        $registro += $sugeridos;
        $this->valida_catalogos($alta ? $registro : $normalizados, $errores);
        $this->valida_fiscal($registro, $errores);

        $requeridos = $this->requeridos($modelo, $campos, $alta);
        $a_comprobar = $alta ? $requeridos : array_intersect($requeridos, array_keys($normalizados));
        $faltantes = array_values(array_filter($a_comprobar, fn(string $campo): bool => self::sin_valor($registro[$campo] ?? null)));
        [$duplicados, $bloquea_duplicado] = $this->duplicados($registro['rfc'] ?? null, $anterior, $id, $lectura);
        return [
            'exito' => true,
            'listo_para_guardar' => $faltantes === [] && $errores === [] && !$bloquea_duplicado,
            'datos' => $registro,
            'requeridos' => $requeridos,
            'opcionales' => array_values(array_diff($campos, $requeridos)),
            'faltantes' => $faltantes,
            'errores' => $errores,
            'invalidos' => array_values(array_unique(array_column($errores, 'campo'))),
            'advertencias' => $duplicados && !$bloquea_duplicado ? ['Hay coincidencias visibles para este RFC.'] : [],
            'duplicados' => $duplicados,
            'duplicado_detectado' => $bloquea_duplicado,
            'valores_predeterminados' => (object)$predeterminados,
            'valores_sugeridos' => (object)$sugeridos,
            'catalogos' => self::CATALOGOS,
            'dependencias' => [
                'cat_sat_regimen_fiscal_id' => ['cat_sat_tipo_persona_id'],
                'cat_sat_forma_pago_id' => ['cat_sat_metodo_pago_id'],
                'dp_municipio_id' => ['cp'],
                'colonia' => ['cp', 'dp_municipio_id'],
            ],
        ];
    }

    public function permiso(string $accion): void
    {
        $q = $this->link->prepare("SELECT 1 FROM adm_usuario WHERE id=? AND adm_grupo_id=? AND status='activo'");
        $q->execute([$this->usuario, $this->grupo]);
        if (!$q->fetchColumn()) {
            throw new _cliente_error_api('La sesión ya no es válida.', 401, 'SESION_INVALIDA');
        }
        if (!(new _permiso_accion_api($this->link))->permite($this->grupo, 'com_cliente', $accion)) {
            throw new _cliente_error_api('Sin permiso para esta operación de clientes.', 403, 'SIN_PERMISO');
        }
    }

    private function normalizar(array $datos, array $campos, array $textos): array
    {
        $entrada = $errores = [];
        $validacion = new validacion();
        foreach ($datos as $campo => $valor) {
            [$normalizado, $error] = $this->campo($campo, $valor, $campos, $textos, $validacion);
            if ($error !== null) {
                $errores[] = $error;
            } else {
                $entrada[$campo] = $normalizado;
            }
        }
        return [$entrada, $errores];
    }

    private function campo(string|int $campo, mixed $valor, array $campos, array $textos, validacion $validador): array
    {
        if (!is_string($campo) || !in_array($campo, $campos, true)) {
            return [null, self::error((string)$campo, 'CAMPO_DESCONOCIDO', 'El campo no está permitido.')];
        }
        if (!in_array($campo, $textos, true)) {
            $id = self::id($valor);
            return [$id, $id === null ? self::error($campo, 'IDENTIFICADOR_INVALIDO', 'Indique un ID positivo.') : null];
        }
        if ($valor === null && in_array($campo, ['numero_interior', 'nombre_comercial'], true)) {
            return ['', null];
        }
        if (!is_string($valor) || !mb_check_encoding($valor, 'UTF-8') || mb_strlen($valor) > 255
            || preg_match('/[\x00-\x1f\x7f]/', $valor)) {
            return [null, self::error($campo, 'TEXTO_INVALIDO', 'Indique texto de hasta 255 caracteres sin caracteres de control.')];
        }
        $valor = trim($valor);
        return match ($campo) {
            'rfc' => [$rfc = mb_strtoupper($valor), $valor === '' || $validador->rfc($rfc)
                ? null : self::error($campo, 'RFC_INVALIDO', 'El RFC no tiene el formato requerido.')],
            'cp' => [$valor, $valor === '' || preg_match('/\A[0-9]{5}\z/D', $valor)
                ? null : self::error($campo, 'CODIGO_POSTAL_INVALIDO', 'Indique un código postal de cinco dígitos.')],
            'telefono' => [$valor, $valor === '' || $validador->valida_pattern('telefono_mx', $valor)
                ? null : self::error($campo, 'TELEFONO_INVALIDO', 'Indique un teléfono mexicano de diez dígitos.')],
            default => [$valor, null],
        };
    }

    private function requeridos(com_cliente $modelo, array $campos, bool $alta): array
    {
        $por_defecto = array_map(static fn(string $tabla): string => $tabla . '_id', self::TABLAS_DEFAULT);
        $base = $alta ? [...self::NECESARIOS_ALTA, ...$por_defecto]
            : array_diff(self::NECESARIOS_ALTA, ['dp_calle_pertenece_id']);
        return array_values(array_unique([...$base, ...array_intersect($modelo->campos_obligatorios, $campos)]));
    }

    private function predeterminados(): array
    {
        $selects = [];
        foreach (self::TABLAS_DEFAULT as $tabla) {
            $selects[] = "SELECT '$tabla' AS catalogo, MIN(id) AS id FROM {$tabla}
                WHERE predeterminado='activo' HAVING COUNT(*)=1 AND MIN(status)='activo'";
        }
        $valores = ['numero_interior' => ''];
        foreach ($this->link->query(implode(' UNION ALL ', $selects))->fetchAll(PDO::FETCH_ASSOC) as $fila) {
            $valores[$fila['catalogo'] . '_id'] = (int)$fila['id'];
        }
        return $valores;
    }

    private function valida_domicilio(array $registro, array &$errores): ?int
    {
        if (self::sin_valor($registro['cp'] ?? null)) {
            return null;
        }
        $municipios = $this->municipiosLote[$registro['cp']] ?? $this->municipios($registro['cp']);
        if ($this->modeloLote) $this->municipiosLote[$registro['cp']] = $municipios;

        if (!$municipios) {
            $errores[] = self::error('cp', 'CODIGO_POSTAL_INVALIDO', 'El código postal no existe en el catálogo activo.');
        } elseif (!self::sin_valor($registro['dp_municipio_id'] ?? null)
            && !in_array((int)$registro['dp_municipio_id'], $municipios, true)) {
            $errores[] = self::error('dp_municipio_id', 'MUNICIPIO_NO_CORRESPONDE', 'El municipio no corresponde al código postal.');
        }
        return count($municipios) === 1 ? $municipios[0] : null;
    }

    private function municipios(string $cp): array
    {
        $q = $this->link->prepare("SELECT DISTINCT dp_municipio_id FROM dp_cp WHERE descripcion=? AND status='activo'");
        $q->execute([$cp]);
        return array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN));
    }

    private function sugerencias(array $registro, ?int $municipio): array
    {
        $sugeridos = [];
        if ($municipio !== null && !array_key_exists('dp_municipio_id', $registro)) {
            $sugeridos['dp_municipio_id'] = $municipio;
        }
        $rfc = $registro['rfc'] ?? '';
        if ($rfc !== '' && !array_key_exists('cat_sat_tipo_persona_id', $registro)
            && !in_array($rfc, ['XAXX010101000', 'XEXX010101000'], true)) {
            $q = $this->link->prepare("SELECT id FROM cat_sat_tipo_persona WHERE codigo=? AND status='activo' LIMIT 2");
            $q->execute([mb_strlen($rfc) === 12 ? 'PM' : 'PF']);
            $ids = $q->fetchAll(PDO::FETCH_COLUMN);
            if (count($ids) === 1) {
                $sugeridos['cat_sat_tipo_persona_id'] = (int)$ids[0];
            }
        }
        return $sugeridos;
    }

    private function valida_catalogos(array $registro, array &$errores): void
    {
        $selects = $params = [];
        foreach ([...array_keys(self::CATALOGOS), 'dp_calle_pertenece_id'] as $campo) {
            if (!isset($registro[$campo])) {
                continue;
            }
            $tabla = substr($campo, 0, -3);
            $selects[] = "SELECT '$campo' AS campo WHERE NOT EXISTS(SELECT 1 FROM {$tabla} WHERE id=? AND status='activo')";
            $params[] = $registro[$campo];
        }
        if (!$selects) {
            return;
        }
        $clave = implode('|', $selects).'|'.implode(',', $params);
        $invalidos = $this->catalogosLote[$clave] ?? $this->catalogosInvalidos($selects, $params);
        if ($this->modeloLote) $this->catalogosLote[$clave] = $invalidos;
        foreach ($invalidos as $campo) {
            $errores[] = self::error($campo, 'CATALOGO_INVALIDO', 'La opción no existe o está inactiva.');
        }
    }

    private function catalogosInvalidos(array $selects, array $params): array
    {
        $q = $this->link->prepare(implode(' UNION ALL ', $selects));
        $q->execute($params);
        return $q->fetchAll(PDO::FETCH_COLUMN);
    }

    private function valida_fiscal(array $registro, array &$errores): void
    {
        $reglas = [
            'valida_conf_tipo_persona' => ['cat_sat_regimen_fiscal_id', 'cat_sat_tipo_persona_id'],
            'valida_metodo_pago' => ['cat_sat_forma_pago_id', 'cat_sat_metodo_pago_id'],
        ];
        $invalidos = array_column($errores, 'campo');
        $validador = new _validacion();
        foreach ($reglas as $metodo => $campos) {
            if (array_diff($campos, array_keys(array_filter($registro))) || array_intersect($campos, $invalidos)) {
                continue;
            }
            $clave = $metodo.':'.$registro[$campos[0]].':'.$registro[$campos[1]];
            errores::$error = false;
            try {
                $valido = $this->fiscalesLote[$clave] ?? ($validador->{$metodo}($this->link, $registro) === true && !errores::$error);
                if ($this->modeloLote) $this->fiscalesLote[$clave] = $valido;
                if (!$valido) {
                    $errores[] = self::error($campos[0], 'COMBINACION_FISCAL_INVALIDA', 'La combinación no está permitida.');
                }
            } finally {
                errores::$error = false;
            }
        }
    }

    private function duplicados(?string $rfc, array $anterior, ?int $id, _cliente_lectura_api $lectura): array
    {
        if ($rfc === null || $rfc === '' || $rfc === ($anterior['rfc'] ?? null)) {
            return [[], false];
        }
        if ($this->modeloLote) return [[], isset($this->rfcLote[$rfc])];
        $visibles = $lectura->duplicados($rfc, $id);
        $archivo = dirname(__DIR__) . '/config/escenario/alta_cliente.toml';
        $bloquear = !is_file($archivo) || (Toml::parseFile($archivo)['comportamiento']['verificar_duplicado'] ?? true);
        if (!$bloquear) {
            return [$visibles, false];
        }
        $q = $this->link->prepare('SELECT 1 FROM com_cliente WHERE rfc=? AND id<>? LIMIT 1');
        $q->execute([$rfc, $id ?? 0]);
        return [$visibles, $q->fetchColumn() !== false];
    }

    private static function id(mixed $valor): ?int
    {
        if (!is_string($valor) && !is_int($valor)) {
            return null;
        }
        $id = filter_var($valor, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $id === false ? null : $id;
    }

    private static function sin_valor(mixed $valor): bool
    {
        return $valor === null || $valor === '' || $valor === 0;
    }

    private static function error(string $campo, string $codigo, string $mensaje): array
    {
        return ['campo' => $campo, 'codigo' => $codigo, 'mensaje' => $mensaje];
    }
}
