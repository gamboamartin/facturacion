<?php
$sa_config=$controlador->seguridad_usuario??[];
if(($sa_config['habilitado']??false)!==true){require (new \config\views())->ruta_template_base.'views/basics/modifica.php';return;}
require dirname(__DIR__).'/seguridad/usuario.php';
