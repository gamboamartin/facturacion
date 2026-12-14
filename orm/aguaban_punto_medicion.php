<?php

namespace gamboamartin\facturacion\models;

use base\orm\modelo;
use PDO;

class aguaban_punto_medicion extends modelo
{
    public function __construct(PDO $link)
    {
        $tabla = 'aguaban_punto_medicion';

        $columnas = array(
            $tabla => false,
            'com_cliente' => $tabla,
            'aguaban_ruta' => $tabla
        );

        $campos_obligatorios = array(
            'codigo',
            'descripcion',
            'tipo_punto',
            'latitud',
            'longitud'
        );

        $no_duplicados = array(
            'codigo'
        );

        parent::__construct(
            link: $link,
            tabla: $tabla,
            campos_obligatorios: $campos_obligatorios,
            columnas: $columnas,
            no_duplicados: $no_duplicados
        );

        $this->etiqueta = 'Punto de Medición';
    }
}
