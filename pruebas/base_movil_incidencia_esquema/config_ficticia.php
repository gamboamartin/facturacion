<?php
declare(strict_types=1);
namespace config;
/** Configuración exclusiva del laboratorio; nunca incluye secretos de la aplicación. */
final class database
{
    public string $db_name;
    public string $db_host='localhost';
    public string $db_user='QA-SIN-VALIDEZ';
    public string $db_password='QA-SIN-VALIDEZ';
    public function __construct() {$this->db_name=$GLOBALS['QA_BMI_DB_NAME'];}
}
final class generales
{
    public string $path_base;
    public string $sistema='facturacion';
    public bool $aplica_seguridad=true;
    public string $session_id='';
    public function __construct() {$this->path_base=$GLOBALS['QA_BMI_DEPS'].'/';}
}
