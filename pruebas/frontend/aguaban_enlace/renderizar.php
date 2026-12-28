<?php
declare(strict_types=1);

/** Solo las vistas del enlace, sin iniciar la aplicación ni consultar la base. */
$raiz = dirname(__DIR__, 3);
$modo = $argv[1] ?? '';
$casos = ['lista', 'configurar', 'previsualizar', 'con_iva', 'sin_permiso', 'sin_datos', 'error', 'generada'];
if (!in_array($modo, $casos, true)) {
    exit(1);
}
$permisos = array_fill_keys(['lista', 'configurar', 'guardar_regla', 'previsualizar', 'generar'], true);
if ($modo === 'sin_permiso') {
    $permisos['configurar'] = $permisos['guardar_regla'] = $permisos['generar'] = false;
}
$base = ['punto_id' => 12, 'codigo' => 'TOMA-01', 'descripcion' => 'Toma ficticia',
    'desde' => '2026-12-01', 'hasta' => '2026-12-02', 'volumen_m3' => '40.000', 'precio_m3' => '12.500000',
    'cierre_id' => 7, 'servicio' => 'Suministro <norte>', 'receptor' => 'Receptor ficticio',
    'regla_id' => 19, 'estado' => 'por_vincular', 'razon' => ''];
$vinculo = ['fecha_tarifa' => '2026-12-02', 'importe_servicio' => '500.0000',
    'prefactura_codigo' => 'PF-001', 'prefactura_id' => 63,
    'prefactura_estado' => 'borrador', 'revision_estado' => 'en_revision'];
$filas = [
    $base,
    ['estado' => 'sin_cierre', 'razon' => 'Falta el cierre del periodo.', 'cierre_id' => null,
        'volumen_m3' => null, 'precio_m3' => null, 'desde' => null, 'hasta' => null] + $base,
    ['estado' => 'con_prefactura'] + $vinculo + $base,
    ['estado' => 'con_factura', 'factura_id' => 77, 'factura_folio' => 'A-17',
        'revision_estado' => 'aprobada', 'prefactura_estado' => 'facturada'] + $vinculo + $base,
    ['razon' => 'Falta una regla vigente.', 'cierre_id' => 9] + $base,
    ['razon' => 'Elige una fecha de emisión con tarifa vigente.', 'cierre_id' => 10,
        'precio_m3' => null, 'regla_id' => null, 'hay_regla_emision' => true] + $base,
];

$catalogos = [
    'puntos' => [
        ['id' => 12, 'codigo' => 'TOMA-01', 'descripcion' => 'Punto 1', 'com_cliente_id' => 7],
        ['id' => 14, 'codigo' => 'TOMA-02', 'descripcion' => 'Punto 2', 'com_cliente_id' => 8],
    ],
    'com_producto' => [['id' => 10, 'codigo' => 'E48', 'descripcion' => 'Agua potable']],
    'com_sucursal' => [
        ['id' => 30, 'cliente_id' => 7, 'descripcion' => 'Cliente A'],
        ['id' => 31, 'cliente_id' => 8, 'descripcion' => 'Cliente B'],
    ],
    'fc_csd' => [['id' => 40, 'descripcion' => 'Empresa de prueba', 'cat_sat_regimen_fiscal_id' => 6,
        'dp_calle_pertenece_id' => 5]],
    'dp_calle_pertenece' => [['id' => 5, 'descripcion' => 'Domicilio ficticio']],
    'cat_sat_regimen_fiscal' => [['id' => 6, 'descripcion' => 'Régimen ficticio']],
    'cat_sat_moneda' => [['id' => 8, 'descripcion' => 'MXN'], ['id' => 9, 'descripcion' => 'USD']],
    'com_tipo_cambio' => [
        ['id' => 50, 'descripcion' => 'MXN', 'cat_sat_moneda_id' => 8],
        ['id' => 51, 'descripcion' => 'USD', 'cat_sat_moneda_id' => 9],
    ],
];
foreach (['cat_sat_tipo_de_comprobante','cat_sat_uso_cfdi','cat_sat_metodo_pago','cat_sat_forma_pago'] as $tabla) {
    $catalogos[$tabla] = [['id' => 1, 'descripcion' => 'Opción ficticia']];
}
$regla = ['id' => 19, 'estado' => 'activo', 'vigente_desde' => '2026-11-01',
    'vigente_hasta' => null, 'fecha_tarifa' => 'fin_periodo', 'com_producto_id' => 10,
    'com_cliente_id' => 7, 'cabecera' => ['com_sucursal_id' => 30, 'cat_sat_moneda_id' => 8]] + $base;
$reglaIva = ['id' => 20, 'punto_id' => 14, 'com_cliente_id' => 8, 'iva_incluido' => 1,
    'precio_m3' => '57.470000', 'cabecera' => ['com_sucursal_id' => 31, 'cat_sat_moneda_id' => 8]] + $regla;
$filas[] = ['punto_id' => 14, 'codigo' => 'TOMA-02', 'cierre_id' => 11, 'regla_id' => 20,
    'estado' => 'con_prefactura', 'iva_incluido' => 1, 'precio_m3' => '57.470000',
    'importe_servicio' => '1981.7200', 'prefactura_codigo' => 'PF-002', 'prefactura_id' => 64] + $vinculo + $base;
$vista = [
    'cierre' => ['id' => 7, 'snapshot' => ['evidencias' => [['id' => 22, 'lectura_id' => 5]]]] + $base,
    'fecha_tarifa' => '2026-12-02', 'importe_servicio' => '500.0000',
    'regla' => $regla, 'huella' => str_repeat('a', 64),
    'captura' => [
        'snapshot' => ['receptor' => ['nombre' => 'Cliente A'], 'emisor' => ['nombre' => 'Emisor A'],
            'moneda' => ['codigo' => 'MXN']],
        'partidas' => [['descripcion' => 'Agua potable', 'cantidad' => '1.000000', 'valor_unitario' => '500.000000']],
        'totales' => ['subtotal' => '500.00', 'descuento' => '0.00', 'traslados' => '80.00',
            'retenciones' => '0.00', 'total' => '580.00'],
    ],
];
if ($modo === 'con_iva') {
    $vista['regla'] = $reglaIva;
    $vista['importe_servicio'] = '1981.7200';
    $vista['captura']['partidas'][0]['valor_unitario'] = '1981.720000';
    $vista['captura']['totales'] = ['subtotal' => '1981.72', 'traslados' => '317.08', 'total' => '2298.80']
        + $vista['captura']['totales'];
}
$controlador = new class {
    public array $enlace = [];
    public int $registro_id = 7;
    public function url_enlace(string $accion, ?int $id = null, array $filtros = []): string
    {
        $parametros = ['seccion' => 'aguaban_enlace', 'accion' => $accion, 'registro_id' => $id,
            'adm_menu_id' => 78, 'session_id' => 'QA-FICTICIA'] + $filtros;
        return 'index.php?'.http_build_query($parametros);
    }
};
$controlador->enlace = [
    'permisos' => $permisos, 'csrf' => 'QA-CSRF', 'fecha' => '2026-12-03',
    'resultado' => ['registros' => $filas, 'siguiente' => 25],
    'catalogos' => $modo === 'sin_datos' ? [] : $catalogos,
    'reglas' => $modo === 'sin_datos' ? [] : [$regla, $reglaIva],
    'documentos' => ['fc_prefactura' => 'index.php?seccion=fc_prefactura&accion=consulta'],
    'vista' => $vista,
    'error' => $modo === 'error' ? 'Los datos cambiaron. Revisa nuevamente la propuesta.' : '',
    'mensaje' => $modo === 'generada' ? 'La prefactura se creó. PF-001' : '',
];
$vistaNombre = match ($modo) {
    'sin_permiso', 'con_iva' => 'previsualizar',
    'sin_datos' => 'configurar',
    'error', 'generada' => 'generar',
    default => $modo,
};
?>
<!doctype html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<style>body{margin:1rem;font-family:Arial,sans-serif;background:#f6f8fa}</style></head>
<body><?php require $raiz.'/views/aguaban_enlace/'.$vistaNombre.'.php'; ?></body></html>
