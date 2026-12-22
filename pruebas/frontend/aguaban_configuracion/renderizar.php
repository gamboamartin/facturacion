<?php
declare(strict_types=1);

namespace config {
    class views
    {
        public string $ruta_templates;

        public function __construct()
        {
            $this->ruta_templates = $GLOBALS['plantillas_ficticias'] . '/';
        }
    }
}

namespace {
    [$programa, $raiz, $modo, $GLOBALS['plantillas_ficticias']] = $argv;
    require $raiz . '/vendor/autoload.php';

    function campo(string $nombre, string $label, string $valor = '', bool $obligatorio = false): string
    {
        $valor = htmlspecialchars($valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $required = $obligatorio ? ' required' : '';
        return "<div class='control-group col-sm-12'><label for='$nombre'>$label</label>"
            . "<div class='controls'><input class='form-control' id='$nombre' name='$nombre' value='$valor'$required></div></div>";
    }

    function selector(string $nombre, string $titulo, array $opciones, string $elegida, bool $obligatorio = false): string
    {
        $valores = [];
        foreach ($opciones as $id => $descripcion) {
            $valores[] = ['id' => $id, 'descripcion' => $descripcion];
        }
        return (new \gamboamartin\template_1\html())->select(cols: 12, id_selected: $elegida, label: $titulo,
            name: $nombre, values: $valores, columns_ds: ['descripcion'], key_value_custom: 'id',
            required: $obligatorio);
    }

    function url(string $seccion, string $accion, array $extra = []): string
    {
        return '/index.php?' . http_build_query(['seccion' => $seccion, 'accion' => $accion] + $extra);
    }

    function punto(string $modo): array
    {
        $guardado = $modo !== 'punto_alta';
        $cisterna = str_starts_with($modo, 'punto_cisterna');
        $conControl = in_array($modo, ['punto_control', 'punto_restringido', 'punto_cisterna_control'], true);
        $puedeEditar = $modo !== 'punto_restringido';
        $control = ['ocupado' => $conControl, 'serie' => $conControl && $puedeEditar ? 'AG-1041' : '',
            'alta' => $guardado && !$conControl ? url('aguaban_medidor', 'alta', ['punto_configurar' => 71, 'rol' => 'aguaban']) : '',
            'editar' => $conControl && $puedeEditar ? url('aguaban_medidor', 'modifica', ['registro_id' => 41]) : ''];
        $cliente = ['ocupado' => false, 'serie' => '', 'editar' => '',
            'alta' => $guardado && $puedeEditar ? url('aguaban_medidor', 'alta', ['punto_configurar' => 71, 'rol' => 'cliente']) : ''];
        $inputs = (object)[
            'com_cliente_id' => selector('com_cliente_id', 'Cliente del servicio',
                [11 => 'CLI-11 · Asociación El Álamo · XAXX010101000', 18 => 'CLI-18 · Hotel del Sur · XEXX010101000'],
                $conControl ? '18' : ''),
            'status_servicio' => selector('status_servicio', 'Estado del servicio',
                ['activo' => 'Activo', 'pendiente' => 'Pendiente'], 'activo', true),
            'codigo' => campo('codigo', 'Código', $guardado ? 'T-071' : '', true),
            'tipo_punto' => selector('tipo_punto', 'Tipo de punto', ['toma' => 'Toma', 'cisterna' => 'Cisterna'],
                $cisterna ? 'cisterna' : 'toma', true),
            'descripcion' => campo('descripcion', 'Nombre del punto', $guardado ? 'Toma Avenida Sur' : '', true),
            'latitud' => campo('latitud', 'Latitud', '19.4285', true),
            'longitud' => campo('longitud', 'Longitud', '-99.1277', true),
            'aguaban_ruta_id' => selector('aguaban_ruta_id', 'Ruta', [5 => 'R05 · Costa Norte'], '5'),
            'secuencia_ruta' => campo('secuencia_ruta', 'Secuencia de ruta', '0'),
            'direccion_servicio' => campo('direccion_servicio', 'Dirección del servicio'),
            'referencia_ubicacion' => campo('referencia_ubicacion', 'Referencia de ubicación'),
        ];
        return [$inputs, [
            'guardado' => $guardado, 'tipo_punto' => $cisterna ? 'cisterna' : 'toma', 'cliente_id' => $conControl ? 18 : 0,
            'roles' => ['aguaban' => $control, 'cliente' => $cliente],
            'inventario' => $guardado && $puedeEditar ? url('aguaban_medidor', 'lista') : '',
            'sustitucion' => $conControl && $puedeEditar ? url('aguaban_medicion', 'consulta', ['registro_id' => 71]) : '',
        ]];
    }

    function medidor(): object
    {
        return (object)[
            'aguaban_punto_medicion_id' => selector('aguaban_punto_medicion_id', 'Punto de medición',
                [71 => 'T-071 · Toma Avenida Sur · Hotel del Sur', 77 => 'P-077 · Pozo Norte · El Álamo'], '71'),
            'propietario' => selector('propietario', 'Función del medidor',
                ['aguaban' => 'Aguabán (control)', 'cliente' => 'Cliente (contraste)'], 'aguaban', true),
            'numero_serie' => campo('numero_serie', 'Serie del medidor', 'AG-1041', true),
            'marca' => campo('marca', 'Marca', 'Marca ficticia', true),
            'diametro_pulgadas' => campo('diametro_pulgadas', 'Diámetro en pulgadas', '1/2', true),
            'modelo' => campo('modelo', 'Modelo'),
            'codigo_qr' => campo('codigo_qr', 'Código QR'),
            'digitos' => campo('digitos', 'Dígitos totales', '6', true),
            'decimales' => campo('decimales', 'Decimales', '2', true),
            'lectura_acumulada_actual' => campo('lectura_acumulada_actual', 'Lectura acumulada actual', '12.34', true),
        ];
    }

    $esMedidor = $modo === 'medidor';
    $controlador = new \stdClass();
    $controlador->accion_titulo = $esMedidor ? 'Medidores' : 'Puntos de medición';
    $controlador->mensaje_exito = $controlador->mensaje_warning = '';

    if ($esMedidor) {
        $controlador->inputs = medidor();
        $controlador->url_submit = url('aguaban_medidor', 'alta_bd');
        $controlador->url_punto_configuracion = url('aguaban_punto_medicion', 'modifica', ['registro_id' => 71]);
        $controlador->contexto_configuracion = 'T-071 · Toma Avenida Sur';
    } else {
        [$controlador->inputs, $controlador->configuracion_equipos] = punto($modo);
        $controlador->url_submit = $modo === 'punto_alta' ? url('aguaban_punto_medicion', 'alta_bd')
            : url('aguaban_punto_medicion', 'modifica_bd', ['registro_id' => 71]);
    }
    $texto_boton = 'Alta';
    ?>
<!doctype html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="/fixture/bootstrap.css">
<link rel="stylesheet" href="/fixture/bootstrap-select.css">
<title>Configuración de Aguabán</title>
</head>
<body>
<?php require $raiz . '/views/' . ($esMedidor ? 'aguaban_medidor' : 'aguaban_punto_medicion') . '/_formulario.php'; ?>
<script src="/fixture/jquery.js"></script>
<script src="/fixture/tether.js"></script>
<script src="/fixture/bootstrap.js"></script>
<script src="/fixture/bootstrap-select.js"></script>
</body>
</html>
<?php
}
