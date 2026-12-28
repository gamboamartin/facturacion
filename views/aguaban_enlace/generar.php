<?php
$ae_titulo = 'Generación de prefactura';
require __DIR__.'/_inicio.php';
?>
    <?php if (!empty($ae['error']) && $ae_puede('previsualizar') && $controlador->registro_id > 0): ?>
        <a class="ae-boton" href="<?= $ae_e($ae_url('previsualizar', $controlador->registro_id)) ?>">Revisar de nuevo</a>
    <?php endif; ?>
</section>
