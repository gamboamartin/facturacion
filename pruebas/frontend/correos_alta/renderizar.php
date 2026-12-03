<?php
declare(strict_types=1);
$root = $argv[1];
$controlador = (object)['cliente_correo_puede_guardar' => ($argv[2] ?? '') !== 'sin_permiso', 'cliente_correo_token' => 'TOKEN-FICTICIO'];
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="stylesheet" href="css/com_cliente/clientes.css"><style>body{font-family:Arial,sans-serif;background:#f7f7fa;margin:0;padding:20px}button,input{font:inherit}</style></head><body><section class="com-cliente"><form method="post" action="index.php?accion=alta_bd" id="form_com_cliente_alta"><label for="qa-nombre">Nombre ficticio</label><input id="qa-nombre" name="razon_social" value="Cliente QA"><?php include $root . '/views/com_cliente/_correos_alta.php'; ?><button type="submit">Guardar cliente</button></form></section></body></html>
