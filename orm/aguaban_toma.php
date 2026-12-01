<?php
namespace gamboamartin\facturacion\models;

use base\orm\modelo;
use PDO;

class aguaban_toma extends modelo
{
    public function __construct(PDO $link)
    {
        $tabla = 'aguaban_toma';
        $columnas = array(
            $tabla => false,
            'com_cliente' => $tabla,
            'aguaban_medidor' => $tabla,
            'aguaban_ruta' => $tabla
        );
        $campos_obligatorios = array(
            'codigo_toma',
            'com_cliente_id',
            'aguaban_ruta_id',
            'direccion_servicio'
        );
        $no_duplicados = array('codigo_toma');

        parent::__construct(
            link: $link,
            tabla: $tabla,
            campos_obligatorios: $campos_obligatorios,
            columnas: $columnas,
            no_duplicados: $no_duplicados
        );

        $this->NAMESPACE = __NAMESPACE__;
        $this->etiqueta = 'Toma de Agua';
    }
}