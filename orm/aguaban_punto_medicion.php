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
        $this->NAMESPACE = __NAMESPACE__;

        $this->etiqueta = 'Punto de Medición';
    }

    public function rutas_disponibles(): array
    {
        $sql = "
            SELECT
                id,
                codigo,
                descripcion
            FROM aguaban_ruta
            WHERE status = :status
            ORDER BY codigo ASC
        ";

        $stmt = $this->link->prepare($sql);

        $stmt->execute(array(
            'status' => 'activo'
        ));

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function puntos_disponibles(int $punto_actual = 0): array
    {
        $sql = "
            SELECT
                id,
                codigo,
                descripcion,
                status
            FROM aguaban_punto_medicion
            WHERE status = :status OR id = :punto_actual
            ORDER BY codigo ASC
        ";

        $stmt = $this->link->prepare($sql);

        $stmt->execute(array(
            'status' => 'activo',
            'punto_actual' => $punto_actual
        ));

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

}
