<?php
/** @var \gamboamartin\facturacion\controllers\controlador_com_producto $controlador */
$producto_configuraciones = $controlador->botones_configuracion_producto ?? [];
?>
<?php if ($producto_configuraciones !== []): ?>
<section class="com-cliente-card com-cliente-section" aria-labelledby="producto-configuraciones-titulo">
    <div class="com-cliente-section-heading">
        <span class="com-cliente-step" aria-hidden="true">03</span>
        <div><h2 id="producto-configuraciones-titulo">Configuración fiscal del producto</h2>
            <p>Administra los impuestos trasladados y las retenciones de este producto.</p></div>
    </div>
    <nav class="com-cliente-actions" aria-label="Configuraciones fiscales del producto">
        <?php foreach ($producto_configuraciones as $producto_boton): ?>
            <?php echo $producto_boton; ?>
        <?php endforeach; ?>
    </nav>
</section>
<?php endif; ?>
