<?php

use gamboamartin\administrador\models\adm_accion_grupo;
use gamboamartin\errores\errores;

/** Los permisos de operaciones internas no habilitan un enlace al listado de su sección. */
function secciones_menu_con_listado(PDO $link, array $secciones, int $grupo_id): array
{
    if ($grupo_id <= 0 || $secciones === []) {
        return [];
    }

    $permisos = (new adm_accion_grupo($link))->filtro_and(
        columnas: ['adm_seccion_descripcion'],
        filtro: [
            'adm_accion_grupo.adm_grupo_id' => $grupo_id,
            'adm_accion_grupo.status' => 'activo',
            'adm_accion.descripcion' => 'lista',
            'adm_accion.status' => 'activo',
            'adm_seccion.status' => 'activo',
            'adm_grupo.status' => 'activo',
        ]
    );
    if (errores::$error) {
        return [];
    }

    $listados = array_count_values(array_column($permisos->registros, 'adm_seccion_descripcion'));
    return array_values(array_filter(
        $secciones,
        static fn(array $seccion): bool =>
            ($listados[$seccion['adm_seccion_descripcion']] ?? 0) === 1
    ));
}
