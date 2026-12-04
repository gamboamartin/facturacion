<?php
namespace gamboamartin\facturacion\models;

use base\orm\modelo;
use PDO;

class aguaban_sync_sesion extends modelo
{
    public function __construct(PDO $link)
    {
        $tabla = 'aguaban_sync_sesion';
        $columnas = array(
            $tabla => false,
            'app_dispositivo' => $tabla,
            'adm_usuario' => $tabla
        );
        $campos_obligatorios = array(
            'codigo',
            'app_dispositivo_id',
            'adm_usuario_id',
            'tipo_operacion',
            'fecha_hora_inicio'
        );
        $no_duplicados = array('codigo');

        parent::__construct(
            link: $link,
            tabla: $tabla,
            campos_obligatorios: $campos_obligatorios,
            columnas: $columnas,
            no_duplicados: $no_duplicados
        );

        $this->NAMESPACE = __NAMESPACE__;
        $this->etiqueta = 'Sesión de Sincronización';
    }
}