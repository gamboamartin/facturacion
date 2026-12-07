<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/** Captura comercial pura: no conoce PDO, archivos fiscales, folios ni PAC. */
final class _prefactura
{
    private const int ESCALA = 1000000;
    private const int MAXIMO = 999999999999999;
    public const array CABECERA_IDS = ['fc_csd_id','com_sucursal_id','cat_sat_forma_pago_id',
        'cat_sat_metodo_pago_id','cat_sat_moneda_id','com_tipo_cambio_id','cat_sat_uso_cfdi_id',
        'cat_sat_tipo_de_comprobante_id','dp_calle_pertenece_id','cat_sat_regimen_fiscal_id'];

    public function normalizar(array $datos, array $catalogos): array
    {
        $this->campos($datos, ['cabecera','partidas','correos','relaciones']);
        $entrada = $datos['cabecera'] ?? null;
        $this->exigir(is_array($entrada), 'Completa los datos de la prefactura.');
        $this->campos($entrada, [...self::CABECERA_IDS,'fecha','exportacion','observaciones',
            'global_periodicidad','global_meses','global_anio','com_tipo_producto_id']);
        $cabecera = [];
        $snapshot = [];
        foreach (self::CABECERA_IDS as $campo) {
            $tabla = substr($campo, 0, -3);
            $item = $this->item($catalogos[$tabla] ?? [], $entrada[$campo] ?? null, $tabla);
            $cabecera[$campo] = (int)$item['id'];
            $snapshot[$tabla] = $item;
        }
        $csd = $snapshot['fc_csd'];
        $cliente = $snapshot['com_sucursal'];
        $snapshot['emisor'] = ['id'=>(int)$csd['empresa_id'],'rfc'=>$csd['emisor_rfc'],'nombre'=>$csd['emisor']];
        $snapshot['receptor'] = ['id'=>(int)$cliente['cliente_id'],'rfc'=>$cliente['receptor_rfc'],'nombre'=>$cliente['receptor']];
        $snapshot['moneda'] = $snapshot['cat_sat_moneda'];
        $snapshot['emisor']['domicilio'] = $snapshot['dp_calle_pertenece']['descripcion'];
        $snapshot['emisor']['regimen_fiscal'] = $snapshot['cat_sat_regimen_fiscal']['codigo'].' '.$snapshot['cat_sat_regimen_fiscal']['descripcion'];
        if (isset($cliente['dp_calle_pertenece_id'], $cliente['cat_sat_regimen_fiscal_id'])) {
            $direccion = $this->item($catalogos['dp_calle_pertenece'] ?? [], $cliente['dp_calle_pertenece_id'], 'domicilio del receptor');
            $regimen = $this->item($catalogos['cat_sat_regimen_fiscal'] ?? [], $cliente['cat_sat_regimen_fiscal_id'], 'régimen del receptor');
            $snapshot['receptor']['domicilio'] = $direccion['descripcion'];
            $snapshot['receptor']['regimen_fiscal'] = $regimen['codigo'].' '.$regimen['descripcion'];
        }
        $this->exigir((int)($csd['dp_calle_pertenece_id'] ?? 0) === $cabecera['dp_calle_pertenece_id']
            && (int)($csd['cat_sat_regimen_fiscal_id'] ?? 0) === $cabecera['cat_sat_regimen_fiscal_id'],
            'El domicilio y régimen del emisor deben corresponder al CSD seleccionado.');
        $this->exigir($snapshot['cat_sat_tipo_de_comprobante']['codigo'] === 'I', 'La prefactura corresponde a un comprobante de ingreso.');
        $this->exigir((int)$snapshot['com_tipo_cambio']['cat_sat_moneda_id'] === $cabecera['cat_sat_moneda_id'],
            'El tipo de cambio no corresponde a la moneda seleccionada.');
        $cabecera['fecha'] = self::fecha($entrada['fecha'] ?? '');
        $cabecera['exportacion'] = $this->texto($entrada['exportacion'] ?? '01', 2, 'Exportación');
        $this->exigir(in_array($cabecera['exportacion'], ['01','02','03','04'], true), 'Selecciona una clave de exportación válida.');
        $cabecera['observaciones'] = $this->texto($entrada['observaciones'] ?? '', 4000, 'Observaciones', false);
        if (($entrada['com_tipo_producto_id'] ?? '') !== '') {
            $tipo = $this->item($catalogos['com_tipo_producto'] ?? [], $entrada['com_tipo_producto_id'], 'tipo de producto');
            $cabecera['com_tipo_producto_id'] = (int)$tipo['id'];
        }
        $metodo = $snapshot['cat_sat_metodo_pago']['codigo'];
        $forma = $snapshot['cat_sat_forma_pago']['codigo'];
        $this->exigir($metodo !== 'PPD' || $forma === '99', 'Para pago diferido o en parcialidades usa la forma de pago 99 Por definir.');
        $this->global($entrada, $cabecera, $snapshot);

        $filas = $datos['partidas'] ?? [];
        $this->exigir(is_array($filas) && array_is_list($filas) && count($filas) <= 500,
            'La prefactura admite hasta 500 conceptos.');
        $partidas = [];
        $sumas = ['subtotal'=>0,'descuento'=>0,'traslados'=>0,'retenciones'=>0,'total'=>0];
        foreach ($filas as $fila) {
            $this->exigir(is_array($fila), 'Revisa los conceptos de la prefactura.');
            $partida = $this->partida($fila, $catalogos, $cliente, substr($cabecera['fecha'], 0, 10));
            foreach (array_keys($sumas) as $campo) {
                $suma = self::micro($partida[in_array($campo, ['traslados','retenciones'], true) ? $campo.'_total' : $campo]);
                $this->exigir($sumas[$campo] <= self::MAXIMO - $suma, 'El total excede el importe admitido.');
                $sumas[$campo] += $suma;
            }
            $partidas[] = $partida;
        }
        $correos = $datos['correos'] ?? [];
        $this->exigir(is_array($correos) && array_is_list($correos) && count($correos) <= 30, 'Admite hasta 30 correos por prefactura.');
        $emails = [];
        foreach ($correos as $correo) {
            if ($correo === '') { continue; }
            $correo = strtolower($this->texto($correo, 254, 'Correo'));
            $this->exigir(filter_var($correo, FILTER_VALIDATE_EMAIL) !== false, 'Captura direcciones de correo válidas.');
            $emails[$correo] = $correo;
        }
        sort($emails);
        $relaciones = $datos['relaciones'] ?? [];
        $this->exigir(is_array($relaciones) && array_is_list($relaciones) && count($relaciones) <= 100, 'Admite hasta 100 comprobantes relacionados.');
        $referencias = [];
        foreach ($relaciones as $relacion) {
            $this->exigir(is_array($relacion), 'Revisa los comprobantes relacionados.');
            $this->campos($relacion, ['cat_sat_tipo_relacion_id','fc_factura_id']);
            if (($relacion['cat_sat_tipo_relacion_id'] ?? '') === '' && ($relacion['fc_factura_id'] ?? '') === '') { continue; }
            $tipo = $this->item($catalogos['cat_sat_tipo_relacion'] ?? [], $relacion['cat_sat_tipo_relacion_id'] ?? null, 'tipo de relación');
            $factura = $this->item($catalogos['fc_factura'] ?? [], $relacion['fc_factura_id'] ?? null, 'factura relacionada');
            $this->exigir(($factura['uuid_valido'] ?? false) === true, 'Los comprobantes relacionados deben estar timbrados, activos y sin cancelación.');
            $this->exigir((int)$factura['empresa_id'] === (int)$csd['empresa_id'] && (int)$factura['cliente_id'] === (int)$cliente['cliente_id'],
                'La factura relacionada debe pertenecer al mismo emisor y cliente.');
            $key = $tipo['id'].':'.$factura['id'];
            $this->exigir(!isset($referencias[$key]), 'No repitas el mismo comprobante relacionado.');
            $referencias[$key] = ['cat_sat_tipo_relacion_id'=>(int)$tipo['id'],'fc_factura_id'=>(int)$factura['id'],
                'tipo'=>$tipo['descripcion'],'folio'=>$factura['folio'],'uuid'=>$factura['uuid']];
        }
        $totales = array_map(static fn(int $v): string => self::importe($v), $sumas);
        return ['cabecera'=>$cabecera,'partidas'=>$partidas,'correos'=>array_values($emails),
            'relaciones'=>array_values($referencias),'totales'=>$totales,'snapshot'=>$snapshot];
    }

    private function partida(array $entrada, array $catalogos, array $cliente, string $fecha): array
    {
        $this->campos($entrada, ['com_producto_id','descripcion','cantidad','valor_unitario','descuento',
            'cat_sat_obj_imp_id','cat_sat_conf_imps_id','cuenta_predial','traslados','retenciones']);
        $producto = $this->item($catalogos['com_producto'] ?? [], $entrada['com_producto_id'] ?? null, 'producto');
        $objeto = $this->item($catalogos['cat_sat_obj_imp'] ?? [], $entrada['cat_sat_obj_imp_id'] ?? $producto['cat_sat_obj_imp_id'], 'objeto de impuesto');
        $configId = $producto['cat_sat_conf_imps_id'];
        foreach ($catalogos['precios_cliente'] ?? [] as $precioCliente) {
            if ((int)$precioCliente['com_producto_id'] === (int)$producto['id'] && (int)$precioCliente['com_cliente_id'] === (int)$cliente['cliente_id']) {
                $configId = $precioCliente['cat_sat_conf_imps_id'];
            }
        }
        $config = $this->item($catalogos['cat_sat_conf_imps'] ?? [], $entrada['cat_sat_conf_imps_id'] ?? $configId, 'configuración de impuestos');
        $cantidad = intdiv(self::micro($entrada['cantidad'] ?? '1') + 50, 100) * 100;
        $precio = intdiv(self::micro($entrada['valor_unitario'] ?? self::precio_propuesto($producto, $cliente, $catalogos, $fecha)) + 50, 100) * 100;
        $this->exigir($cantidad <= self::MAXIMO && $precio <= self::MAXIMO, 'La cantidad o precio exceden el máximo admitido.');
        $descuento = self::micro($entrada['descuento'] ?? '0');
        $this->exigir($cantidad > 0, 'La cantidad debe ser mayor que cero.');
        // Mantiene el redondeo de cantidad/precio a 4 decimales del modelo nativo de partida.
        $bruto4 = self::multiplicar(intdiv($cantidad + 50, 100) * 100, intdiv($precio + 50, 100) * 100, 4);
        $bruto = self::redondear($bruto4);
        $descuento = self::redondear($descuento);
        $this->exigir($descuento <= $bruto4, 'El descuento no puede superar el importe del concepto.');
        $base = $bruto - $descuento;
        $descripcion = $this->texto($entrada['descripcion'] ?? $producto['descripcion'], 4000, 'Descripción del concepto');
        $predial = $this->texto($entrada['cuenta_predial'] ?? '', 150, 'Cuenta predial', false);
        $this->exigir(($producto['aplica_predial'] ?? 'inactivo') !== 'activo' || $predial !== '', 'Captura la cuenta predial de este producto.');
        $partida = ['com_producto_id'=>(int)$producto['id'],'descripcion'=>$descripcion,
            'cantidad'=>self::decimal($cantidad),'valor_unitario'=>self::decimal($precio),
            'descuento'=>self::importe($descuento),'cat_sat_obj_imp_id'=>(int)$objeto['id'],
            'cat_sat_conf_imps_id'=>(int)$config['id'],'cuenta_predial'=>$predial,
            'unidad'=>$producto['unidad'],'clave_sat'=>$producto['clave_sat'],'codigo_producto'=>$producto['codigo'],
            'cat_sat_unidad_id'=>(int)$producto['cat_sat_unidad_id'],'cat_sat_producto_id'=>(int)$producto['cat_sat_producto_id'],
            'aplica_predial'=>$producto['aplica_predial'] ?? 'inactivo',
            'objeto_impuesto'=>$objeto['codigo'].' '.$objeto['descripcion'],'subtotal'=>self::importe($bruto),
            'sub_total_base'=>self::decimal($bruto4),'sub_total'=>self::decimal($bruto4 - $descuento)];
        $sumas = ['traslados'=>0,'retenciones'=>0];
        foreach (array_keys($sumas) as $clase) {
            $manual = array_key_exists($clase, $entrada);
            $impuestos = $manual ? $entrada[$clase] : ($config[$clase] ?? []);
            $this->exigir(is_array($impuestos) && array_is_list($impuestos) && count($impuestos) <= 20, 'Revisa los impuestos del concepto.');
            if (!in_array($objeto['codigo'], ['02','04','06','07','08'], true)) {
                $this->exigir(!$manual || $impuestos === [], 'El objeto seleccionado no permite impuestos desglosados.');
                $impuestos = [];
            }
            $partida[$clase] = [];
            $usados = [];
            foreach ($impuestos as $impuesto) {
                $this->exigir(is_array($impuesto), 'La selección de impuestos no es válida.');
                $this->campos($impuesto, ['cat_sat_tipo_factor_id','cat_sat_factor_id','cat_sat_tipo_impuesto_id']);
                $tipo = $this->item($catalogos['cat_sat_tipo_factor'] ?? [], $impuesto['cat_sat_tipo_factor_id'] ?? null, 'tipo de factor');
                $factor = $this->item($catalogos['cat_sat_factor'] ?? [], $impuesto['cat_sat_factor_id'] ?? null, 'tasa o cuota');
                $tributo = $this->item($catalogos['cat_sat_tipo_impuesto'] ?? [], $impuesto['cat_sat_tipo_impuesto_id'] ?? null, 'impuesto');
                $key = $tipo['id'].':'.$factor['id'].':'.$tributo['id'];
                $this->exigir(!isset($usados[$key]), 'No repitas el mismo impuesto en un concepto.');
                $usados[$key] = true;
                $tasa = self::micro($factor['factor']);
                $exento = strcasecmp($tipo['codigo'], 'Exento') === 0 || strcasecmp($tipo['descripcion'], 'Exento') === 0;
                $cuota = strcasecmp($tipo['codigo'], 'Cuota') === 0 || strcasecmp($tipo['descripcion'], 'Cuota') === 0;
                $this->exigir(!$exento || $tasa === 0, 'La configuración exenta debe usar un factor de cero para conservarse al crear la factura.');
                $this->exigir($clase !== 'retenciones' || !$exento, 'Una retención no puede ser exenta.');
                $valor = $exento ? 0 : self::multiplicar($cuota ? $cantidad : $base, $tasa, 2);
                $sumas[$clase] += $valor;
                $partida[$clase][] = ['cat_sat_tipo_factor_id'=>(int)$tipo['id'],'cat_sat_factor_id'=>(int)$factor['id'],
                    'cat_sat_tipo_impuesto_id'=>(int)$tributo['id'],'tipo_factor'=>$tipo['codigo'],'tipo_factor_descripcion'=>$tipo['descripcion'],'impuesto'=>$tributo['codigo'],
                    'tasa'=>self::decimal($tasa),'base'=>self::importe($cuota ? $cantidad : $base),'total'=>self::importe($valor)];
            }
            $partida[$clase.'_manuales'] = $manual;
        }
        $this->exigir($base + $sumas['traslados'] >= $sumas['retenciones'], 'Las retenciones exceden el importe del concepto.');
        $partida['traslados_total'] = self::importe($sumas['traslados']);
        $partida['retenciones_total'] = self::importe($sumas['retenciones']);
        // Los arreglos de impuestos se conservan; los acumulados tienen nombres propios.
        $partida['total_calculo'] = self::decimal($bruto4 - $descuento + $sumas['traslados'] - $sumas['retenciones']);
        $partida['total'] = self::importe($bruto4 - $descuento + $sumas['traslados'] - $sumas['retenciones']);
        return $partida;
    }

    /** La misma precedencia comercial: catálogo, global vigente, tipo, cliente, cliente vigente. */
    public static function precio_propuesto(array $producto, array $cliente, array $catalogos, string $fecha): string
    {
        $precio = (string)$producto['precio'];
        $vigentes = ['global'=>[], 'cliente'=>[]];
        foreach ($catalogos['precios_vigentes'] ?? [] as $r) {
            if ((int)$r['com_producto_id'] !== (int)$producto['id'] || (isset($r['status']) && $r['status'] !== 'activo')
                || ($r['com_cliente_id'] !== null && (int)$r['com_cliente_id'] !== (int)$cliente['cliente_id'])) { continue; }
            foreach (['vigente_desde','vigente_hasta'] as $campo) {
                if ($campo === 'vigente_hasta' && $r[$campo] === null) { continue; }
                if (!is_string($r[$campo]) || preg_match('/^\d{4}-\d{2}-\d{2}$/D', $r[$campo]) !== 1) {
                    throw new InvalidArgumentException('Existe un precio con una vigencia no válida.');
                }
                self::fecha($r[$campo]);
            }
            if ($r['vigente_hasta'] !== null && $r['vigente_hasta'] < $r['vigente_desde']) {
                throw new InvalidArgumentException('Existe un precio con una vigencia no válida.');
            }
            if ($fecha < $r['vigente_desde'] || ($r['vigente_hasta'] !== null && $fecha > $r['vigente_hasta'])) { continue; }
            if ($r['com_cliente_id'] === null) { $vigentes['global'][] = $r; }
            else { $vigentes['cliente'][] = $r; }
        }
        foreach ($vigentes as $filas) {
            if (count($filas) > 1) { throw new InvalidArgumentException('Existe más de un precio vigente para el mismo producto y alcance.'); }
        }
        if ($vigentes['global']) { $precio = (string)$vigentes['global'][0]['precio']; }
        foreach (['precios_tipo_cliente'=>'com_tipo_cliente_id','precios_cliente'=>'com_cliente_id'] as $clase=>$campo) {
            $clave = $campo === 'com_cliente_id' ? 'cliente_id' : $campo;
            $filas = array_values(array_filter($catalogos[$clase] ?? [], static fn(array $r): bool =>
                (int)$r['com_producto_id'] === (int)$producto['id'] && (int)$r[$campo] === (int)($cliente[$clave] ?? 0)));
            if (count($filas) > 1) { throw new InvalidArgumentException('Existe más de un precio para este producto y cliente.'); }
            if ($filas) { $precio = (string)$filas[0]['precio']; }
        }
        if ($vigentes['cliente']) { $precio = (string)$vigentes['cliente'][0]['precio']; }
        self::micro($precio);
        return $precio;
    }

    /** Devuelve exclusivamente los campos editables para reabrir una captura guardada. */
    public static function datos_captura(array $registro): array
    {
        $partidas = [];
        foreach ($registro['partidas'] as $partida) {
            $fila = array_intersect_key($partida, array_flip(['com_producto_id','descripcion','cantidad','valor_unitario',
                'descuento','cat_sat_obj_imp_id','cat_sat_conf_imps_id','cuenta_predial']));
            foreach (['traslados','retenciones'] as $clase) {
                if ($partida[$clase.'_manuales'] ?? false) {
                    $fila[$clase] = array_map(static fn(array $imp): array => array_intersect_key($imp,
                        array_flip(['cat_sat_tipo_factor_id','cat_sat_factor_id','cat_sat_tipo_impuesto_id'])), $partida[$clase]);
                }
            }
            $partidas[] = $fila;
        }
        return ['cabecera'=>$registro['cabecera'],'partidas'=>$partidas,'correos'=>$registro['correos'],'relaciones'=>array_map(
            static fn(array $r): array => array_intersect_key($r, array_flip(['cat_sat_tipo_relacion_id','fc_factura_id'])), $registro['relaciones'])];
    }

    public static function huella(array $registro): string
    {
        return hash('sha256', json_encode($registro, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    public static function fecha(mixed $valor): string
    {
        if (!is_string($valor)) { throw new InvalidArgumentException('La fecha no es válida.'); }
        $valor = str_replace('T', ' ', trim($valor));
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $valor)) { $valor .= ' 00:00:00'; }
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/D', $valor)) { $valor .= ':00'; }
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $valor) !== 1) { throw new InvalidArgumentException('La fecha no es válida.'); }
        $fecha = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $valor);
        if ($fecha === false || $fecha->format('Y-m-d H:i:s') !== $valor) { throw new InvalidArgumentException('La fecha no es válida.'); }
        return $valor;
    }

    public static function micro(mixed $valor): int
    {
        if ((!is_string($valor) && !is_int($valor)) || !preg_match('/^\d{1,9}(?:\.\d{1,6})?$/D', (string)$valor)) {
            throw new InvalidArgumentException('Usa importes positivos, sin separadores y con hasta seis decimales.');
        }
        [$entero, $fraccion] = array_pad(explode('.', (string)$valor, 2), 2, '');
        return ((int)$entero * self::ESCALA) + (int)str_pad($fraccion, 6, '0');
    }

    public static function decimal(int $valor): string
    {
        return intdiv($valor, self::ESCALA).'.'.str_pad((string)($valor % self::ESCALA), 6, '0', STR_PAD_LEFT);
    }

    public static function importe(int $valor): string
    {
        $valor = self::redondear($valor);
        return intdiv($valor, self::ESCALA).'.'.str_pad((string)intdiv($valor % self::ESCALA, 10000), 2, '0', STR_PAD_LEFT);
    }

    private static function redondear(int $valor): int
    {
        return intdiv($valor + 5000, 10000) * 10000;
    }

    private static function multiplicar(int $a, int $b, int $decimales = 6): int
    {
        $entero = intdiv($a, self::ESCALA);
        if ($entero > 0 && $b > intdiv(self::MAXIMO, $entero)) { throw new InvalidArgumentException('El importe del concepto excede el máximo permitido.'); }
        $fraccion = ($a % self::ESCALA) * ($b % self::ESCALA);
        $piso = $entero * $b + ($a % self::ESCALA) * intdiv($b, self::ESCALA) + intdiv($fraccion, self::ESCALA);
        // Redondeo único a la precisión de destino; evita el doble redondeo 6→4/2.
        $paso = 10 ** (6 - $decimales);
        $residuo = ($piso % $paso) * self::ESCALA + ($fraccion % self::ESCALA);
        $valor = intdiv($piso, $paso) * $paso + ($residuo * 2 >= $paso * self::ESCALA ? $paso : 0);
        if ($valor > self::MAXIMO) { throw new InvalidArgumentException('El importe del concepto excede el máximo permitido.'); }
        return $valor;
    }

    private function global(array $entrada, array &$cabecera, array $snapshot): void
    {
        $valores = [];
        foreach (['global_periodicidad','global_meses','global_anio'] as $campo) {
            $valor = $entrada[$campo] ?? '';
            $this->exigir(is_string($valor) || is_int($valor) || $valor === null, 'La información global no es válida.');
            $valores[$campo] = trim((string)$valor);
        }
        $publico = strtoupper(trim($snapshot['receptor']['rfc'])) === 'XAXX010101000'
            && strtoupper(preg_replace('/\s+/u', ' ', trim($snapshot['receptor']['nombre']))) === 'PUBLICO EN GENERAL';
        $hay = count(array_filter($valores, static fn(string $v): bool => $v !== '')) > 0;
        $this->exigir($publico || !$hay, 'La información global corresponde únicamente a PUBLICO EN GENERAL.');
        if (!$publico && !$hay) { return; }
        $p = $valores['global_periodicidad'];$m = $valores['global_meses'];$a = $valores['global_anio'];
        $this->exigir(in_array($p, ['01','02','03','04','05'], true), 'Selecciona la periodicidad de información global.');
        $this->exigir(preg_match('/^\d{2}$/D', $m) === 1 && ($p === '05' ? (int)$m >= 13 && (int)$m <= 18 : (int)$m >= 1 && (int)$m <= 12), 'Selecciona el mes o bimestre compatible con la periodicidad.');
        $anio = (int)(new DateTimeImmutable('now', new DateTimeZone('America/Mexico_City')))->format('Y');
        $this->exigir(preg_match('/^\d{4}$/D', $a) === 1 && (int)$a >= max(2019, $anio - 5) && (int)$a <= $anio, 'El año global debe pertenecer al ejercicio actual o a los cinco anteriores.');
        $this->exigir($p !== '05' || ($snapshot['fc_csd']['regimen_codigo'] ?? '') === '621', 'La periodicidad bimestral requiere régimen 621 del emisor.');
        $cabecera += $valores;
    }

    private function item(array $catalogo, mixed $id, string $nombre): array
    {
        $this->exigir((is_int($id) || is_string($id)) && preg_match('/^[1-9]\d{0,15}$/D', (string)$id) === 1, 'Selecciona '.$nombre.'.');
        foreach ($catalogo as $item) { if ((string)$item['id'] === (string)$id) { return $item; } }
        throw new InvalidArgumentException('La selección de '.$nombre.' no está disponible.');
    }

    private function texto(mixed $valor, int $maximo, string $campo, bool $obligatorio = true): string
    {
        $this->exigir(is_string($valor) && mb_check_encoding($valor, 'UTF-8'), $campo.' no es válido.');
        $valor = trim($valor);
        $this->exigir((!$obligatorio || $valor !== '') && mb_strlen($valor) <= $maximo
            && preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', $valor) === 0, 'Revisa '.$campo.'.');
        return $valor;
    }

    private function campos(array $datos, array $permitidos): void
    {
        $this->exigir(array_diff(array_keys($datos), $permitidos) === [], 'La captura contiene campos que no se pueden modificar.');
    }

    private function exigir(bool $condicion, string $mensaje): void
    {
        if (!$condicion) { throw new InvalidArgumentException($mensaje); }
    }
}
