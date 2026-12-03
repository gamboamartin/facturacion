<?php
declare(strict_types=1);
$root = $argv[1];
$caso = $argv[2] ?? 'normal';
$controlador = (object)[
    'cliente_correos' => $caso === 'vacio' ? [] : [
        ['id' => 12, 'direccion' => 'facturacion@example.test', 'status' => 'activo'],
        ['id' => 13, 'direccion' => 'anterior@example.test', 'status' => 'inactivo'],
        ['id' => 14, 'direccion' => '<img src=x onerror=alert(1)>@example.test', 'status' => 'activo'],
    ],
    'cliente_correo_cliente' => ['id' => 7, 'razon_social' => 'Cliente ficticio <script>alert(1)</script>', 'rfc' => 'XAXX010101000'],
    'cliente_correo_volver' => 'index.php?seccion=com_cliente&accion=modifica&registro_id=7&session_id=QA',
    'cliente_correo_token' => 'TOKEN-FICTICIO',
    'cliente_correo_puede_guardar' => $caso !== 'consulta',
    'link_guardar_correo_bd' => 'index.php?seccion=com_cliente&accion=guarda_correo_bd&registro_id=7&session_id=QA',
    'cliente_correo_error' => $caso === 'error' ? 'No se guardó el correo. Revisa la dirección.' : '',
    'cliente_correo_exito' => $caso === 'exito' ? 'Correo agregado.' : '',
];
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><style>body{font-family:Arial,sans-serif;background:#f7f7fa;margin:0;padding:20px}button,input{font:inherit}</style></head><body><?php
include $root . '/views/com_cliente/correo.php';
?></body></html>
