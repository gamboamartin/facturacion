<?php
declare(strict_types=1);

[, $raiz, $modo] = $argv;
$formato = match ($modo) {
    'diario' => 'diario',
    'mensual' => 'mensual',
    default => 'semanal',
};
$columnas = [
    ['clave' => 'codigo', 'etiqueta' => 'Código', 'tipo' => 'texto'],
    ['clave' => 'punto', 'etiqueta' => 'Punto de medición', 'tipo' => 'texto'],
    ['clave' => 'cliente', 'etiqueta' => 'Cliente', 'tipo' => 'texto'],
    ['clave' => 'serie', 'etiqueta' => 'Serie', 'tipo' => 'texto'],
];
$medidas = match ($formato) {
    'diario' => ['aguaban_manana' => 'Aguabán mañana', 'aguaban_tarde' => 'Aguabán tarde'],
    'mensual' => ['anterior' => 'Acumulado anterior', 'actual' => 'Acumulado final', 'precio' => 'Precio por m³'],
    default => ['cierre_2026-11-30' => '30/11', 'cierre_2026-12-01' => '01/12', 'cierre_2026-12-02' => '02/12'],
};
foreach ($medidas + ['consumo' => 'Consumo (m³)'] as $clave => $etiqueta) {
    $columnas[] = ['clave' => $clave, 'etiqueta' => $etiqueta, 'tipo' => 'numero'];
}
$variables = [
    'desde' => match ($formato) {
        'mensual' => '2026-11-01',
        'semanal' => '2026-11-30',
        default => '2026-12-02',
    },
    'hasta' => $formato === 'mensual' ? '2026-11-30' : '2026-12-02',
    'q' => 'Ruta 8',
    'formato' => $formato,
];
$fecha = $formato === 'mensual' ? '2026-11-27' : '2026-12-02';
$filas = [];
foreach ([
    ['P-021', 'Toma Parque de prueba', 'Asociación Horizonte', '000975'],
    ['P-032', 'Toma Calle Norte', 'Clínica Ficticia', '002230'],
    ['P-045', 'Toma Mercado de prueba', 'Mercado <central>', '000501'],
    ['C-071', 'Cisterna vecinal', null, null],
] as $i => [$codigo, $punto, $cliente, $serie]) {
    $celdas = compact('codigo', 'punto', 'cliente', 'serie');
    foreach (array_keys($medidas) as $indice => $clave) {
        $celdas[$clave] = $i === 3 || $clave === 'precio' ? null : sprintf('%0.3f', 800 + $i * 511 + $indice * 12.25);
    }
    $celdas['consumo'] = match ($i) {
        0 => '0.000',
        1 => '24.500',
        default => null,
    };
    $alertas = match ($i) {
        1 => ['consumo' => ['nivel' => 'revision', 'motivo' => 'El contraste del cliente excede la tolerancia del punto.',
            'fecha' => $fecha, 'accion' => 'aclarar']],
        2 => ['consumo' => ['nivel' => 'critico', 'motivo' => 'El acumulado final es menor que el inicial.',
            'fecha' => $fecha, 'accion' => 'revisar', 'lectura_id' => 804]],
        default => [],
    };
    if ($i === 2) {
        $alertas[array_key_first($medidas)] = ['nivel' => 'revision', 'motivo' => 'Falta la lectura de inicio.',
            'fecha' => $fecha, 'fecha_captura' => '2026-12-01', 'turno_captura' => 'tarde', 'accion' => 'capturar'];
    }
    $filas[] = ['punto_id' => 21 + $i, 'tipo_punto' => $i === 3 ? 'cisterna' : 'toma', 'celdas' => $celdas, 'alertas' => $alertas];
}

$controlador = new class ($variables, $modo, $columnas, $filas) {
    public array $medicion;

    public function __construct(array $variables, string $modo, array $columnas, array $filas)
    {
        $this->medicion = $variables + [
            'permiso' => [
                'consulta' => $modo !== 'vacio',
                'registrar_lectura' => $modo !== 'restringido',
                'resolver_intervalo' => $modo !== 'restringido',
                'revisar_lectura' => $modo !== 'restringido',
            ],
            'fecha_hoy' => '2026-12-02',
            'errores' => $modo === 'error' ? ['El reporte contiene filtros desconocidos.'] : [],
            'hoja' => $modo === 'error' ? null : $variables + [
                'columnas' => $columnas,
                'filas' => $modo === 'vacio' ? [] : $filas,
                'offset' => $modo === 'mensual' ? 25 : 0,
                'siguiente' => $modo === 'semanal' ? 25 : null,
                'resumen' => [
                    'total_m3' => '24.500', 'completos' => 1, 'pendientes' => 2,
                    'dias' => $variables['formato'] === 'semanal'
                        ? [['fecha' => '2026-12-02', 'consumo_m3' => '24.500', 'caudal_lps' => '0.283',
                            'completos' => 1, 'pendientes' => 2]]
                        : [],
                ],
            ],
        ];
    }

    public function url_medicion(string $accion, ?int $id, array $extra): string
    {
        $ruta = ['seccion' => 'aguaban_medicion', 'accion' => $accion, 'session_id' => 'sesion-ficticia', 'adm_menu_id' => 7];
        if ($id !== null) {
            $ruta['registro_id'] = $id;
        }
        return 'index.php?' . http_build_query($ruta + $extra);
    }
};
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Reportes de lecturas de Aguabán</title>
    <style>html{font:100% Arial,sans-serif}body{margin:clamp(10px,2vw,24px)}</style>
</head>
<body><?php require $raiz . '/views/aguaban_medicion/reporte.php'; ?></body>
</html>
