<?php
namespace gamboamartin\facturacion\models;

use base\orm\modelo;
use PDO;

class aguaban_medidor extends modelo
{
    public function __construct(PDO $link)
    {
        $tabla = 'aguaban_medidor';
        $columnas = array($tabla => false);
        $campos_obligatorios = array('numero_serie', 'marca');
        $no_duplicados = array('numero_serie');

        parent::__construct(
            link: $link,
            tabla: $tabla,
            campos_obligatorios: $campos_obligatorios,
            columnas: $columnas,
            no_duplicados: $no_duplicados
        );

        $this->NAMESPACE = __NAMESPACE__;
        $this->etiqueta = 'Medidor';
    }
}