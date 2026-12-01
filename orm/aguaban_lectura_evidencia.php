<?php
namespace gamboamartin\facturacion\models;

use base\orm\modelo;
use PDO;

class aguaban_lectura_evidencia extends modelo
{
    public function __construct(PDO $link)
    {
        $tabla = 'aguaban_lectura_evidencia';
        $columnas = array(
            $tabla => false,
            'aguaban_lectura' => $tabla
        );
        $campos_obligatorios = array(
            'uuid',
            'aguaban_lectura_id',
            'aguaban_lectura_uuid',
            'tipo_evidencia',
            'sha256_hash',
            'ruta_almacenamiento',
            'tamano_bytes',
            'mimetype'
        );
        $no_duplicados = array('uuid');

        parent::__construct(
            link: $link,
            tabla: $tabla,
            campos_obligatorios: $campos_obligatorios,
            columnas: $columnas,
            no_duplicados: $no_duplicados
        );

        $this->NAMESPACE = __NAMESPACE__;
        $this->etiqueta = 'Evidencia de Lectura';
    }
}