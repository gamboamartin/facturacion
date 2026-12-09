<?php
declare(strict_types=1);
namespace config;
/** Únicamente datos públicos ficticios de pruebas, nunca configuración de una interfaz. */
final class generales
{
    public static string $escenario='normal';
    public string $clave='0123456789abcdef0123456789abcdef';
    public string $iv_encripta='0123456789abcdef';
    public string $metodo_encriptacion='AES-256-CBC';
    public function __construct(){
        if(self::$escenario==='deshabilitado'){$this->clave='';$this->iv_encripta='';$this->metodo_encriptacion='';}
        if(self::$escenario==='faltante')unset($this->iv_encripta);
    }
}
