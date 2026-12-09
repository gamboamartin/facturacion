<?php
declare(strict_types=1);

/** Sólo decide la presentación. No concede permisos ni cambia operaciones del listado. */
return static function (array $configuracion, string $seccion, string $accion, bool $vistaLocal): bool {
    if ($seccion === 'adm_session' && $accion === 'login') {
        return false;
    }
    if (array_key_exists('listados_experiencia', $configuracion)
        && $configuracion['listados_experiencia'] !== true) {
        return false;
    }
    // Estas opciones ya seleccionan la presentación clásica en sus respectivas vistas.
    if ($accion === 'lista' && !$vistaLocal && !(bool)($configuracion['lista_v2'] ?? true)) {
        return false;
    }
    if ($seccion === 'com_agente' && !(bool)($configuracion['com_agente_v2'] ?? false)) {
        return false;
    }
    if (in_array($seccion, ['adm_usuario', 'adm_grupo'], true)
        && ($configuracion['seguridad_experiencia'] ?? false) !== true) {
        return false;
    }
    return true;
};
