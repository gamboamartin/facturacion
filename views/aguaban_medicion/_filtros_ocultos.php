<?php
parse_str((string)parse_url($am_formulario_url, PHP_URL_QUERY), $am_parametros);
foreach (['seccion', 'accion', 'registro_id', 'session_id', 'adm_menu_id'] as $am_campo):
    if (isset($am_parametros[$am_campo]) && is_scalar($am_parametros[$am_campo])): ?>
        <input type="hidden" name="<?= $am_e($am_campo) ?>" value="<?= $am_e($am_parametros[$am_campo]) ?>">
    <?php endif;
endforeach;
?>
