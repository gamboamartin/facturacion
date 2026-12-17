<?php
require "init.php";
require 'vendor/autoload.php';

use base\controller\init;
use config\generales;
use gamboamartin\facturacion\controllers\_sesion_http;
use gamboamartin\errores\errores;

_sesion_http::procesa_peticion();

$inicio = microtime(true); // inicia la medicion del tiempo de carga

$data_session_get = (new init())->asigna_session_get();
if(errores::$error){
    $error = (new errores())->error(mensaje: 'Error al inicializar datos',data:  $data_session_get, params: get_defined_vars());
    print_r($error);
    die('Error');
}



$data = (new init())->index(aplica_seguridad: (new generales())->aplica_seguridad);
if(errores::$error){
    $error = (new errores())->error(mensaje: 'Error al inicializar datos',data:  $data);
    print_r($error);
    die('Error');
}


$controlador = $data->controlador;

$link = $data->link;
$conf_generales = $data->conf_generales;
if($conf_generales->muestra_index) {
    include "principal.php";
}

//finaliza la medición esto no afecta en nada el funcionamiento
$fin = microtime(true);
$tiempo = microtime(true) - $inicio;
echo '<script>
    console.log("tiempo total: ' . number_format($tiempo, 4) . ' segundos");
</script>';
