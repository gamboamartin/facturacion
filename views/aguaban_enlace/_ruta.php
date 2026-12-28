<?php
parse_str((string)parse_url($ae_destino, PHP_URL_QUERY), $ae_parametros);
foreach (['seccion', 'accion', 'registro_id', 'session_id', 'adm_menu_id'] as $ae_clave):
    if (isset($ae_parametros[$ae_clave])): ?>
        <input type="hidden" name="<?= $ae_e($ae_clave) ?>" value="<?= $ae_e($ae_parametros[$ae_clave]) ?>">
    <?php endif;
endforeach;
