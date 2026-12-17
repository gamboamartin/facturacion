<?php
namespace gamboamartin\facturacion\models;

use base\orm\modelo;
use PDO;

class aguaban_lectura extends modelo
{
    public function __construct(PDO $link)
    {
        $tabla = 'aguaban_lectura';
        $columnas = array(
            $tabla => false,
            'aguaban_punto_medicion' => $tabla,
            'aguaban_medidor' => $tabla,
            'adm_usuario' => $tabla,
            'aguaban_cat_anomalia' => $tabla
        );
        $campos_obligatorios = array(
            'uuid',
            'aguaban_punto_medicion_id',
            'adm_usuario_id',
            'periodo_anio',
            'periodo_mes',
            'turno',
            'metodo_captura',
            'fecha_programada'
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
        $this->etiqueta = 'Lectura de Medición';
    }
}
