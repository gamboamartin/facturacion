<?php
$sa_config=$controlador->seguridad_lista??[];
if(($sa_config['activo']??false)!==true){
    require dirname(__DIR__,2).'/init.php';
    require (new \config\views())->ruta_template_base.'views/basics/lista.php';
    return;
}
require dirname(__DIR__).'/seguridad/lista.php';
