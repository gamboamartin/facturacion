<?php
namespace gamboamartin\facturacion\models;

use base\orm\modelo;
use PDO;

class aguaban_cat_anomalia extends modelo
{
    public function __construct(PDO $link)
    {
        $tabla = 'aguaban_cat_anomalia';
        $columnas = array($tabla => false);
        $campos_obligatorios = array('codigo', 'descripcion');
        $no_duplicados = array('codigo');

        parent::__construct(
            link: $link,
            tabla: $tabla,
            campos_obligatorios: $campos_obligatorios,
            columnas: $columnas,
            no_duplicados: $no_duplicados
        );

        $this->NAMESPACE = __NAMESPACE__;
        $this->etiqueta = 'Catálogo de Anomalías';
    }
}