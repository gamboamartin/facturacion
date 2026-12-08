<?php
$sa_config=$controlador->seguridad_usuario??[];
if(($sa_config['habilitado']??false)!==true){require dirname(__DIR__,2).'/init.php';require (new \config\views())->ruta_template_base.'views/basics/alta.php';return;}
require dirname(__DIR__).'/seguridad/usuario.php';
