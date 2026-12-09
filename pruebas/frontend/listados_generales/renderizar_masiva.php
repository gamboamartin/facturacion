<?php
declare(strict_types=1);
$root=$argv[1];
$controlador=(object)['descarga_masiva_config'=>[
    'url'=>'index.php?seccion=fc_factura&accion=descarga_masiva&session_id=QA',
    'csrf'=>'QA-CSRF-FICTICIO','formatos'=>['xml','pdf','ambos'],'limite'=>1000]];
require $root.'/templates/listados/_descarga_masiva.php';
