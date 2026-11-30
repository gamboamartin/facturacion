<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use base\orm\modelo;
use PDO;

class base_movil_incidencia extends modelo
{
    public function __construct(PDO $link)
    {
        $tabla = 'base_movil_incidencia';
        $columnas = array($tabla => false);
        $campos_obligatorios = array('base_movil_dispositivo_id', 'tipo_incidencia', 'fecha_hora_dispositivo');

        parent::__construct(link: $link, tabla: $tabla);

        $this->columnas = $columnas;
        $this->campos_obligatorios = $campos_obligatorios;
        $this->NAMESPACE = __NAMESPACE__;
        $this->etiqueta = 'Incidencia Móvil';
    }
}
