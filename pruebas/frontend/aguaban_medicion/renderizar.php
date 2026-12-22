<?php
declare(strict_types=1);

$raiz = $argv[1];
$modo = $argv[2];
$controlador = new class {
    public array $medicion = [];

    public function url_medicion(string $accion, ?int $id = null, array $extra = []): string
    {
        return 'index.php?' . http_build_query(['seccion' => 'aguaban_medicion', 'accion' => $accion]
            + ($id === null ? [] : ['registro_id' => $id]) + ['session_id' => 'prueba', 'adm_menu_id' => 77]
            + $extra, '', '&', PHP_QUERY_RFC3986);
    }
};
$permisos = array_fill_keys([
    'registrar_lectura', 'adjuntar_evidencia', 'descargar_evidencia', 'revisar_lectura', 'cerrar_periodo',
    'configurar_medicion', 'resolver_intervalo', 'registrar_sustitucion', 'preparar_prefactura', 'enviar_prefactura',
], $modo !== 'sin_permiso');
$controlador->medicion = [
    'permiso' => $permisos,
    'csrf' => 'csrf-ficticio',
    'q' => '',
    'puntos' => ['registros' => [
        ['id' => 7, 'codigo' => 'TOMA-073', 'descripcion' => 'Punto Costa Norte', 'tipo_punto' => 'toma'],
        ['id' => 8, 'codigo' => 'TOMA-074', 'descripcion' => 'Punto Mirador', 'tipo_punto' => 'toma'],
        ['id' => 9, 'codigo' => 'CIS-005', 'descripcion' => 'Cisterna Avenida Sur', 'tipo_punto' => 'cisterna'],
    ], 'siguiente' => 25],
    'punto' => ['id' => 7, 'codigo' => 'TOMA-073', 'descripcion' => 'Punto Costa Norte', 'tipo_punto' => 'toma',
        'medidores' => [
            ['id' => 41, 'numero_serie' => 'AG-0041', 'propietario' => 'aguaban'],
            ['id' => 42, 'numero_serie' => 'CL-0102', 'propietario' => 'cliente'],
        ],
    ],
    'desde' => '2026-11-01',
    'hasta' => '2026-11-30',
    'modo' => 'mensual',
    'fecha_local' => '2026-11-30T16:00',
    'uuid_captura' => '86e47da0-cd44-4860-9050-4e10e92b1265',
    'tolerancia_m3' => '1.000',
    'lecturas' => ['registros' => [
        ['id' => 20, 'medidor_id' => 41, 'propietario' => 'aguaban', 'numero_serie' => 'AG-0041',
            'fecha_programada' => '2026-11-30', 'fecha_lectura_campo' => '2026-11-30 16:00:00',
            'turno' => 'tarde', 'lectura_actual' => '4388.510', 'status_proceso' => 'observada',
            'observaciones' => '<img src=x onerror=window.malicioso=1>'],
        ['id' => 21, 'medidor_id' => 42, 'propietario' => 'cliente', 'numero_serie' => 'CL-0102',
            'fecha_programada' => '2026-11-30', 'fecha_lectura_campo' => '2026-11-30 09:00:00',
            'turno' => 'manana', 'lectura_actual' => '4269.500', 'status_proceso' => 'valida'],
    ], 'siguiente' => 25],
    'concentrado' => [
        'total_m3' => '118.510',
        'pendientes' => 1,
        'total_parcial' => true,
        'registros' => [
            ['fecha' => '2026-11-30', 'control_m3' => '118.510', 'cliente_m3' => '116.500', 'diferencia_m3' => '2.010',
                'estado' => 'contraste_pendiente', 'detalle' => 'Diferencia mayor a la tolerancia.', 'huella' => str_repeat('a', 64)],
            ['fecha' => '2026-11-29', 'control_m3' => '0.000', 'cliente_m3' => null, 'diferencia_m3' => null,
                'estado' => 'completo', 'detalle' => 'Sin contraste disponible.'],
        ],
    ],
    'cierres' => ['registros' => [
        ['id' => 30, 'desde' => '2026-10-01', 'hasta' => '2026-10-31', 'volumen_m3' => '150.000', 'estado' => 'cerrado'],
        ['id' => 31, 'desde' => '2026-09-01', 'hasta' => '2026-09-30', 'volumen_m3' => '120.000', 'estado' => 'cerrado',
            'prefactura_id' => 83],
    ], 'siguiente' => null],
    'url_prefacturas' => 'index.php?seccion=fc_prefactura&accion=lista',
    'max_evidencia_bytes' => str_starts_with($modo, 'ocr') ? 20 * 1024 * 1024 : 1024,
];
$am = &$controlador->medicion;
if ($modo === 'consulta') {
    $am['url_configuracion_punto'] = 'index.php?seccion=aguaban_punto_medicion&accion=modifica&registro_id=7';
}
if (in_array($modo, ['ocr', 'ocr_solo_lectura', 'cisterna', 'sin_permiso'], true)) {
    $am['ocr'] = ['habilitado' => true, 'max_bytes' => 2 * 1024 * 1024];
}
if ($modo === 'ocr_solo_lectura') {
    $am['permiso']['adjuntar_evidencia'] = false;
}
if (in_array($modo, ['evidencia', 'evidencia_cerrada', 'sin_permiso'], true)) {
    $am['seleccion_lectura'] = 20;
    $am['evidencias'] = [
        ['id' => 56, 'mimetype' => 'image/png', 'nombre' => 'Fotografía de control', 'tamano_bytes' => 820, 'disponible' => true],
        ['id' => 57, 'mimetype' => 'video/mp4', 'nombre' => 'Video del medidor', 'tamano_bytes' => 1000, 'disponible' => true],
        ['id' => 58, 'mimetype' => 'image/jpeg', 'nombre' => 'Captura antigua', 'tamano_bytes' => 0, 'disponible' => false],
    ];
}
if ($modo === 'evidencia_cerrada') {
    $am['lectura_seleccionada'] = $am['lecturas']['registros'][0] + ['periodo_cerrado' => true];
}
if ($modo === 'cierre_listo') {
    $am['concentrado']['pendientes'] = 0;
    $am['concentrado']['total_parcial'] = false;
    $am['concentrado']['registros'][0]['estado'] = 'completo';
}
if ($modo === 'asociar') {
    $am['cierre'] = $am['cierres']['registros'][0];
    $am['borradores'] = [
        ['id' => 81, 'codigo' => 'PF-0081', 'fecha' => '2026-10-31', 'partidas' => [
            ['posicion' => 1, 'descripcion' => 'Consumo oficial', 'cantidad' => '150.000'],
            ['posicion' => 2, 'descripcion' => 'Servicio operativo', 'cantidad' => '1.000'],
        ]],
        ['id' => 82, 'codigo' => 'PF-0082', 'fecha' => '2026-10-31', 'partidas' => [
            ['posicion' => 1, 'descripcion' => 'Revisión adicional', 'cantidad' => '1.000'],
        ]],
    ];
}
if (in_array($modo, ['enviar', 'reenviar'], true)) {
    $am['cierre'] = $am['cierres']['registros'][1] + ['envio' => [
        'url_prefactura' => 'index.php?seccion=fc_prefactura&accion=consulta&registro_id=83',
        'etapas' => [
            ['codigo' => 'operacion', 'nombre' => 'Operaciones', 'documentos' => [
                ['codigo' => 'lectura', 'nombre' => 'Medidor de control', 'obligatorio' => true],
            ]],
            ['codigo' => 'contabilidad', 'nombre' => 'Contabilidad', 'documentos' => [
                ['codigo' => 'cierre', 'nombre' => 'Cierre mensual', 'obligatorio' => false],
            ]],
        ],
        'evidencias' => [['id' => 56, 'nombre' => 'Fotografía del cierre']],
    ]];
}
if ($modo === 'reenviar') {
    $am['cierre']['solicitud_id'] = 300;
    $am['cierre']['envio']['solicitud_estado'] = 'devuelta';
}
if ($modo === 'cisterna') {
    $am['punto'] = ['id' => 9, 'codigo' => 'CIS-005', 'descripcion' => 'Cisterna Avenida Sur', 'tipo_punto' => 'cisterna', 'medidores' => []];
    $am['lecturas'] = ['registros' => [], 'siguiente' => null];
}
if ($modo === 'vacio') {
    $am['puntos'] = ['registros' => [], 'siguiente' => null];
}
if ($modo === 'error') {
    $am['errores'] = ['La lectura contiene una observación inválida.'];
    $am['entrada'] = [
        'uuid' => '30972b86-3a5c-4eec-b7bf-e08a15a6bbc2', 'medidor_id' => '42',
        'fecha_programada' => '2026-11-20', 'fecha_lectura_campo' => '2026-11-20T10:00', 'turno' => 'manana',
        'lectura_actual' => '12,005', 'observaciones' => '<img src=x onerror=window.malicioso=1>',
    ];
}
?>
<!doctype html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Medición ficticia</title>
<style>body{background:#f7fafb;font:16px system-ui,sans-serif;margin:1rem 1.5rem}@media(max-width:450px){body{margin:.7rem}}</style>
</head><body>
<?php require "$raiz/views/aguaban_medicion/" . (in_array($modo, ['lista', 'vacio'], true) ? 'lista.php' : 'consulta.php'); ?>
</body></html>
