<?php
declare(strict_types=1);
/** Cargador real restringido; config se resuelve solo desde el fixture explícito. */
function cargar_encripta(string $vendor):array
{
    require __DIR__.'/config_sintetica.php';
    $fuentes=['gamboamartin\\encripta\\encriptador'=>'gamboa.martin/encripta/src/encriptador.php','gamboamartin\\errores\\errores'=>'gamboa.martin/errores/src/errores.php','gamboamartin\\validacion\\validacion'=>'gamboa.martin/validacion/src/validacion.php','gamboamartin\\validacion\\_codigos'=>'gamboa.martin/validacion/src/_codigos.php'];
    require $vendor.'/composer/ClassLoader.php';$map=require $vendor.'/composer/autoload_psr4.php';$loader=new Composer\Autoload\ClassLoader();
    foreach(['gamboamartin\\encripta\\','gamboamartin\\errores\\','gamboamartin\\validacion\\']as$p){if(!isset($map[$p]))throw new RuntimeException('Namespace real ausente.');$loader->addPsr4($p,$map[$p]);}
    spl_autoload_register(static function(string $c)use($fuentes,$loader,$vendor):void{if(!isset($fuentes[$c]))throw new RuntimeException('Clase fuera de aislamiento.');$f=$loader->findFile($c);if(!$f||realpath($f)!==realpath($vendor.'/'.$fuentes[$c]))throw new RuntimeException('Fuente inesperada.');require $f;});
    return $fuentes;
}
