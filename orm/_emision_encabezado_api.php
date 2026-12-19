<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use DateTimeImmutable;
use DateTimeZone;
use PDO;

/** Validación incremental del encabezado sin persistencia ni llamadas al PAC. */
final class _emision_encabezado_api
{
    private const REQUERIDOS = [
        'fc_csd_id', 'com_sucursal_id', 'cat_sat_forma_pago_id', 'cat_sat_metodo_pago_id',
        'cat_sat_moneda_id', 'com_tipo_cambio_id', 'cat_sat_uso_cfdi_id',
    ];
    private const OPCIONALES = [
        'com_cliente_id', 'cat_sat_regimen_fiscal_id', 'dp_calle_pertenece_id', 'fecha',
        'serie', 'folio', 'exportacion', 'observaciones',
    ];
    private const CATALOGOS = [
        'fc_csd_id' => 'certificados', 'cat_sat_forma_pago_id' => 'formas-pago',
        'cat_sat_metodo_pago_id' => 'metodos-pago', 'cat_sat_moneda_id' => 'monedas',
        'com_tipo_cambio_id' => 'tipos-cambio', 'cat_sat_uso_cfdi_id' => 'usos-cfdi',
    ];
    private const DEPENDENCIAS = [
        'fc_csd_id' => ['cat_sat_regimen_fiscal_id', 'dp_calle_pertenece_id', 'serie', 'folio'],
        'com_cliente_id' => ['com_sucursal_id', 'cat_sat_uso_cfdi_id'],
        'com_sucursal_id' => ['com_cliente_id', 'cat_sat_uso_cfdi_id'],
        'cat_sat_metodo_pago_id' => ['cat_sat_forma_pago_id'],
        'cat_sat_moneda_id' => ['com_tipo_cambio_id'],
    ];
    private readonly _emision_catalogos_api $catalogos;

    public function __construct(private readonly PDO $link, private readonly int $grupo, private readonly int $usuario)
    {
        $this->catalogos = new _emision_catalogos_api($link, $grupo, $usuario);
    }

    public function validar(array $entrada): array
    {
        [$operacion, $recibidos] = self::solicitud($entrada);
        $esAlta = $operacion === 'alta';
        $this->catalogos->exige('fc_factura', $esAlta ? 'alta_bd' : 'modifica_bd');
        $existente = $esAlta ? [] : $this->borrador($entrada);
        [$datos, $errores] = self::normaliza($recibidos + $existente);
        $emisor = $this->validaEmisor($datos, $errores);
        $sucursal = $this->validaSucursal($datos, $errores);
        $this->validaCatalogos($datos, $errores);
        $this->validaFolio($datos, $errores, $emisor, $esAlta ? null : (int)$entrada['id']);
        $faltantes = array_values(array_diff(self::REQUERIDOS, array_keys($datos), array_keys($errores)));
        $sugeridos = $this->sugeridos($datos, $emisor, $sucursal);
        $predeterminados = $esAlta ? self::porDefecto($emisor, $sucursal) : [];
        $revisar = self::revisar($recibidos, $existente);
        return [
            'exito' => true, 'operacion' => $operacion, 'datos' => (object)$datos,
            'requeridos' => self::REQUERIDOS, 'faltantes' => $faltantes, 'opcionales' => self::OPCIONALES,
            'invalidos' => array_keys($errores), 'errores' => array_values($errores),
            'advertencias' => $sucursal !== null ? [['codigo'=>'USO_CFDI_POR_CONFIRMAR',
                'mensaje'=>'Confirma que el uso de CFDI corresponda al régimen fiscal del receptor.']] : [],
            'valores_predeterminados' => (object)$predeterminados, 'valores_sugeridos' => (object)$sugeridos,
            'catalogos' => self::CATALOGOS, 'dependencias' => self::DEPENDENCIAS, 'revisar' => $revisar,
            'emisor' => $emisor, 'receptor' => $sucursal['cliente'] ?? null,
            'resolucion_folio' => $esAlta ? 'al_guardar' : 'asignado',
            'listo_para_guardar' => !$faltantes && !$errores,
        ];
    }

    private static function solicitud(array $entrada): array
    {
        $operacion = $entrada['operacion'] ?? null;
        if (!in_array($operacion, ['alta', 'modificacion'], true)) {
            throw new _cliente_error_api('Selecciona alta o modificacion.', 400, 'OPERACION_INVALIDA');
        }
        _emision_catalogos_api::compruebaFiltros($entrada, $operacion === 'alta'
            ? ['operacion', 'datos'] : ['operacion', 'datos', 'id', 'version']);
        $datos = $entrada['datos'] ?? null;
        if (!is_array($datos) || ($datos && array_is_list($datos))) {
            throw new _cliente_error_api('El campo datos debe ser un objeto.', 400, 'DATOS_INVALIDOS');
        }
        return [$operacion, $datos];
    }

    private function borrador(array $entrada): array
    {
        $id = _cliente_lectura_api::id($entrada['id'] ?? null);
        $q = $this->link->prepare("SELECT id,status,etapa,folio_fiscal,fecha_update,
            fc_csd_id,com_sucursal_id,cat_sat_forma_pago_id,cat_sat_metodo_pago_id,cat_sat_moneda_id,
            com_tipo_cambio_id,cat_sat_uso_cfdi_id,cat_sat_regimen_fiscal_id,dp_calle_pertenece_id,
            fecha,serie,folio,exportacion,observaciones
            FROM fc_factura WHERE id=? AND COALESCE(es_plantilla,'inactivo')<>'activo'");
        $q->execute([$id]);
        $fila = $q->fetch(PDO::FETCH_ASSOC);
        if ($fila === false) {
            throw new _cliente_error_api('Factura no encontrada.', 404, 'FACTURA_NO_ENCONTRADA');
        }
        try {
            $this->catalogos->sucursal((int)$fila['com_sucursal_id']);
        } catch (_cliente_error_api $error) {
            if ($error->getCode() === 404) {
                throw new _cliente_error_api('Factura no encontrada.', 404, 'FACTURA_NO_ENCONTRADA');
            }
            throw $error;
        }
        if ($fila['status'] !== 'activo' || $fila['etapa'] !== 'ALTA'
            || !in_array(strtoupper(trim((string)$fila['folio_fiscal'])), ['', 'SIN UUID'], true)) {
            throw new _cliente_error_api('La factura no es un borrador editable.', 409, 'FACTURA_NO_EDITABLE');
        }
        $version = $entrada['version'] ?? null;
        if (!is_string($version) || !hash_equals((new _emision_resumen_api($this->link, $this->grupo, $this->usuario))->version($id), $version)) {
            throw new _cliente_error_api('Consulta la versión actual de la factura.', 412, 'VERSION_DESACTUALIZADA');
        }
        return array_intersect_key($fila, array_flip([...self::REQUERIDOS, ...self::OPCIONALES]));
    }

    private static function normaliza(array $entrada): array
    {
        $datos = $errores = [];
        $permitidos = [...self::REQUERIDOS, ...self::OPCIONALES];
        foreach ($entrada as $campo => $valor) {
            if (!in_array($campo, $permitidos, true)) {
                $errores[$campo] = self::error((string)$campo, 'CAMPO_DESCONOCIDO', 'El campo no pertenece al encabezado.');
                continue;
            }
            if ($valor === null || $valor === '') {
                if (in_array($campo, self::REQUERIDOS, true)) {
                    continue;
                }
                if ($campo === 'observaciones') {
                    $datos[$campo] = '';
                }
                continue;
            }
            try {
                $datos[$campo] = self::normalizaCampo($campo, $valor);
            } catch (_cliente_error_api) {
                $errores[$campo] = self::error($campo, 'VALOR_INVALIDO', 'Revisa el formato del valor capturado.');
            }
        }
        return [$datos, $errores];
    }

    private static function normalizaCampo(string $campo, mixed $valor): int|string
    {
        if (str_ends_with($campo, '_id')) {
            return _cliente_lectura_api::id($valor);
        }
        $longitud = match ($campo) {
            'observaciones' => 255, 'exportacion' => 2, 'fecha' => 19, default => 255,
        };
        if (!is_string($valor) || !mb_check_encoding($valor, 'UTF-8') || str_contains($valor, "\0")
            || mb_strlen($valor) > $longitud) {
            throw new _cliente_error_api('Valor inválido.', 400, 'VALOR_INVALIDO');
        }
        $valor = trim($valor);
        if ($campo === 'fecha') {
            return self::fecha($valor);
        }
        if ($campo === 'exportacion' && !in_array($valor, ['01', '02', '03', '04'], true)) {
            throw new _cliente_error_api('Exportación inválida.', 400, 'EXPORTACION_INVALIDA');
        }
        return $valor;
    }

    private static function fecha(string $fecha): string
    {
        $valor = new DateTimeZone(date_default_timezone_get());
        foreach (['Y-m-d', 'Y-m-d H:i:s'] as $formato) {
            $interpretada = DateTimeImmutable::createFromFormat('!' . $formato, $fecha, $valor);
            if ($interpretada && $interpretada->format($formato) === $fecha) {
                return $interpretada->format('Y-m-d');
            }
        }
        throw new _cliente_error_api('Fecha inválida.', 400, 'FECHA_INVALIDA');
    }

    private function validaEmisor(array $datos, array &$errores): ?array
    {
        if (!isset($datos['fc_csd_id'])) {
            return null;
        }
        $emisor = $this->catalogos->emisor($datos['fc_csd_id']);
        if ($emisor === null || !$emisor['cat_sat_regimen_fiscal_id'] || !$emisor['codigo_postal']
            || trim($emisor['serie']) === '') {
            $errores['fc_csd_id'] = self::error('fc_csd_id', 'EMISOR_NO_DISPONIBLE',
                'Selecciona un CSD activo con domicilio, régimen fiscal y serie configurados.');
            return null;
        }
        foreach (['cat_sat_regimen_fiscal_id', 'dp_calle_pertenece_id', 'serie'] as $campo) {
            if (isset($datos[$campo]) && $datos[$campo] !== $emisor[$campo]) {
                $errores[$campo] = self::error($campo, 'DATOS_EMISOR_INCOMPATIBLES', 'El valor debe corresponder al CSD.');
            }
        }
        return $emisor;
    }

    private function validaSucursal(array $datos, array &$errores): ?array
    {
        try {
            if (!isset($datos['com_sucursal_id'])) {
                if (isset($datos['com_cliente_id'])) {
                    $this->catalogos->cliente($datos['com_cliente_id']);
                }
                return null;
            }
            $sucursal = $this->catalogos->sucursal($datos['com_sucursal_id'], $datos['com_cliente_id'] ?? null);
        } catch (_cliente_error_api $error) {
            if ($error->getCode() !== 404) {
                throw $error;
            }
            $campo = isset($datos['com_sucursal_id']) ? 'com_sucursal_id' : 'com_cliente_id';
            $errores[$campo] = self::error($campo, 'RECEPTOR_NO_DISPONIBLE',
                'Selecciona una sucursal activa que pertenezca al cliente elegido.');
            return null;
        }
        if (!$sucursal['codigo_postal']
            || $this->catalogos->filaFiscal('regimenes-fiscales', $sucursal['cliente']['cat_sat_regimen_fiscal_id']) === null) {
            $errores['com_sucursal_id'] = self::error('com_sucursal_id', 'RECEPTOR_INCOMPLETO',
                'Completa el domicilio fiscal y el régimen del receptor.');
        }
        return $sucursal;
    }

    private function validaFolio(array $datos, array &$errores, ?array $emisor, ?int $id): void
    {
        if (!isset($datos['folio']) || $emisor === null) {
            return;
        }
        $consulta = $this->link->prepare('SELECT 1 FROM fc_factura WHERE fc_csd_id=? AND folio=? AND id<>? LIMIT 1');
        if (!$consulta->execute([$emisor['id'], $datos['folio'], $id ?? 0])) {
            throw new _cliente_error_api('No se pudo validar la disponibilidad del folio.', 503, 'FOLIO_NO_VERIFICADO');
        }
        if ($consulta->fetchColumn() !== false) {
            $errores['folio'] = self::error('folio', 'FOLIO_DUPLICADO', 'La serie ya tiene una factura con ese folio.');
        }
    }

    private function validaCatalogos(array $datos, array &$errores): void
    {
        $filas = [];
        foreach (array_diff_key(self::CATALOGOS, ['fc_csd_id' => true]) as $campo => $catalogo) {
            if (!isset($datos[$campo])) {
                continue;
            }
            $filas[$campo] = $this->catalogos->filaFiscal($catalogo, $datos[$campo]);
            if ($filas[$campo] === null) {
                $errores[$campo] = self::error($campo, 'OPCION_NO_DISPONIBLE', 'Selecciona una opción activa del catálogo.');
            }
        }
        $monedaTipoCambio = $filas['com_tipo_cambio_id']['cat_sat_moneda_id'] ?? null;
        if ($monedaTipoCambio !== null && isset($datos['cat_sat_moneda_id']) && $monedaTipoCambio !== $datos['cat_sat_moneda_id']) {
            $errores['com_tipo_cambio_id'] = self::error('com_tipo_cambio_id', 'MONEDA_INCOMPATIBLE',
                'El tipo de cambio debe corresponder a la moneda elegida.');
        }
        if (($filas['cat_sat_metodo_pago_id']['codigo'] ?? null) === 'PPD'
            && isset($filas['cat_sat_forma_pago_id']) && $filas['cat_sat_forma_pago_id']['codigo'] !== '99') {
            $errores['cat_sat_forma_pago_id'] = self::error('cat_sat_forma_pago_id', 'FORMA_PAGO_INCOMPATIBLE',
                'Para pago diferido o en parcialidades selecciona la forma de pago 99.');
        }
    }

    private function sugeridos(array $datos, ?array $emisor, ?array $sucursal): array
    {
        $sugeridos = [];
        if (!isset($datos['fc_csd_id']) && $emisor === null) {
            $sugeridos['fc_csd_id'] = $this->catalogos->emisorPredeterminado()['id'] ?? null;
        }
        if (!isset($datos['com_sucursal_id']) && isset($datos['com_cliente_id'])) {
            try {
                $sugeridos['com_sucursal_id'] = $this->catalogos->sucursalPredeterminada($datos['com_cliente_id']);
            } catch (_cliente_error_api $error) {
                if ($error->getCode() !== 404) {
                    throw $error;
                }
            }
        }
        if (!isset($datos['com_tipo_cambio_id']) && isset($datos['cat_sat_moneda_id'])) {
            $pagina = $this->catalogos->catalogo('tipos-cambio', ['cat_sat_moneda_id' => $datos['cat_sat_moneda_id'], 'limite' => 2]);
            if (count($pagina['registros']) === 1) {
                $sugeridos['com_tipo_cambio_id'] = $pagina['registros'][0]['id'];
            }
        }
        return array_filter($sugeridos + ($sucursal['valores_predeterminados'] ?? []), static fn(mixed $v): bool => $v !== null);
    }

    private static function porDefecto(?array $emisor, ?array $sucursal): array
    {
        $valores = ['fecha' => (new DateTimeImmutable())->format('Y-m-d'), 'exportacion' => '01'];
        foreach (['cat_sat_regimen_fiscal_id', 'dp_calle_pertenece_id', 'serie'] as $campo) {
            if (isset($emisor[$campo])) {
                $valores[$campo] = $emisor[$campo];
            }
        }
        return $valores + ($sucursal['valores_predeterminados'] ?? []);
    }

    private static function revisar(array $recibidos, array $existente): array
    {
        if (!$existente) {
            return [];
        }
        $revisar = [];
        foreach (self::DEPENDENCIAS as $campo => $dependencias) {
            if (array_key_exists($campo, $recibidos)
                && is_scalar($recibidos[$campo]) && (string)$recibidos[$campo] !== (string)($existente[$campo] ?? '')) {
                array_push($revisar, ...array_intersect($dependencias, array_keys($existente)));
            }
        }
        return array_values(array_unique($revisar));
    }

    private static function error(string $campo, string $codigo, string $mensaje): array
    {
        return ['campo' => $campo, 'codigo' => $codigo, 'mensaje' => $mensaje];
    }
}
