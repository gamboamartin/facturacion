<?php /** @var \gamboamartin\facturacion\controllers\controlador_fc_nota_credito $controlador */ ?>
<?php use config\views; ?>
<link rel="stylesheet" href="css/fc_factura/alta.css?v=2">
<link rel="stylesheet" href="css/fc_factura/form-responsive.css?v=1">
<link rel="stylesheet" href="css/fc_nota_credito/alta-contraste.css?v=1">
<link rel="stylesheet" href="css/fc_nota_credito/captura.css?v=1">
<div id="vista_fc_nota_credito_alta" class="fc-alta fc-invoice-form nc-capture nc-create">
<div class="fc-alta-heading">
    <span class="fc-alta-eyebrow">NOTAS DE CRÉDITO</span>
    <h1>Nueva nota de crédito</h1>
    <p>Selecciona el emisor y el cliente. Después podrás agregar los conceptos y relacionar el comprobante.</p>
</div>
<ol class="nc-steps" aria-label="Preparación de una nota de crédito"><li aria-current="step"><span>1</span><div><strong>Datos de la nota</strong><small>Estás aquí</small></div></li><li><span>2</span><div><strong>Agregar conceptos</strong><small>Productos y servicios</small></div></li><li><span>3</span><div><strong>Relacionar y revisar</strong><small>Antes de timbrar</small></div></li></ol>
<div class="widget widget-box box-container form-main widget-form-cart fc-alta-form" id="form">

    <?php include (new views())->ruta_templates."head/subtitulo.php"; ?>
    <?php include (new views())->ruta_templates."mensajes.php"; ?>

    <form method="post" action="<?php echo $controlador->link_alta_bd; ?>" class="form-additional" data-nc-create enctype="multipart/form-data" id="<?php echo 'form_'.$controlador->seccion."_".$controlador->accion; ?>">
        <?php include $controlador->include_inputs_alta; ?>
    </form>
</div>



</div>

<script src="js/fc_nota_credito/captura.js?v=1" defer></script>
