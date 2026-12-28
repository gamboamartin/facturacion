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

    public function rutas_disponibles(int $rutaActual = 0): array
    {
        $sql = "
            SELECT
                id,
                codigo,
                descripcion,
                status
            FROM aguaban_ruta
            WHERE status = :status OR id = :ruta_actual
            ORDER BY codigo ASC
        ";

        $stmt = $this->link->prepare($sql);

        $stmt->execute(array(
            'status' => 'activo',
            'ruta_actual' => $rutaActual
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
                status,
                com_cliente_id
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

    /**
     * Obtiene los puntos de medición activos para consulta móvil.
     *
     * No modifica registros ni exige una ruta asignada.
     */
    public function puntos_consulta_movil(): array
    {
        $sql = "
            SELECT
                id,
                codigo,
                descripcion,
                tipo_punto,
                direccion_servicio,
                referencia_ubicacion,
                status_servicio
            FROM aguaban_punto_medicion
            WHERE status = 'activo'
            AND tipo_punto IN ('toma', 'pozo', 'cisterna')
            AND codigo NOT IN ('SIN_PUNTO', 'POR_DEFINIR')
            ORDER BY codigo ASC, id ASC
        ";

        $stmt = $this->link->prepare($sql);
        $stmt->execute();

        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** Medidores activos actualmente asignados, indexados por su función. */
    public function medidores_asignados(int $punto): array
    {
        $consulta = $this->link->prepare("SELECT id, numero_serie, LOWER(TRIM(propietario)) AS rol
            FROM aguaban_medidor WHERE aguaban_punto_medicion_id = ? AND status = 'activo'
            AND LOWER(TRIM(propietario)) IN ('aguaban', 'cliente') ORDER BY id");
        $consulta->execute([$punto]);
        return array_column($consulta->fetchAll(PDO::FETCH_ASSOC), null, 'rol');
    }

    public function punto_activo(int $id): array
    {
        $consulta = $this->link->prepare("SELECT id, codigo, descripcion, tipo_punto
            FROM aguaban_punto_medicion WHERE id = ? AND status = 'activo'");
        $consulta->execute([$id]);
        return $consulta->fetch(PDO::FETCH_ASSOC) ?: [];
    }

}
