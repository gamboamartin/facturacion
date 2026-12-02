<?php /** @var \gamboamartin\facturacion\controllers\controlador_fc_factura $controlador */ ?>
<?php use config\generales;
use config\views; ?>
<link rel="stylesheet" href="css/fc_factura/alta.css?v=3">
<link rel="stylesheet" href="css/fc_factura/form-responsive.css?v=1">
<link rel="stylesheet" href="css/fc_factura/captura.css?v=1">
<link rel="stylesheet" href="css/fc_factura/crear.css?v=1">
<div id="vista_fc_factura_alta" class="fc-alta fc-invoice-form fc-capture fc-create">
    <header class="fc-alta-heading fc-create-heading">
        <span class="fc-alta-eyebrow">FACTURACIÓN</span>
        <h1>Comienza tu factura</h1>
        <p>Elige quién factura y a quién. Después podrás agregar los productos o servicios.</p>
    </header>
    <ol class="fc-create-steps" aria-label="Proceso de facturación">
        <li aria-current="step"><span aria-hidden="true">1</span><div><strong>Datos de la factura</strong><small>Estás aquí</small></div></li>
        <li><span aria-hidden="true">2</span><div><strong>Agregar conceptos</strong><small>Productos y servicios</small></div></li>
        <li><span aria-hidden="true">3</span><div><strong>Revisar y timbrar</strong><small>Cuando esté lista</small></div></li>
    </ol>
    <div class="widget widget-box box-container form-main widget-form-cart fc-alta-form" id="form">
        <?php include (new views())->ruta_templates."head/subtitulo.php"; ?>
        <?php include (new views())->ruta_templates."mensajes.php"; ?>
        <form method="post" action="<?php echo $controlador->link_alta_bd; ?>" class="form-additional fc-create-layout" enctype="multipart/form-data" id="<?php echo 'form_'.$controlador->seccion."_".$controlador->accion; ?>" data-fc-create-form>
            <div class="fc-create-fields">
                <?php if ((new generales())->aplica_relacion_layout_factura): ?>
                    <section class="fc-alta-section" id="fc-create-layout-product" aria-labelledby="fc-alta-layout-title">
                        <h2 id="fc-alta-layout-title">Tipo de producto</h2>
                        <div class="fc-alta-fields">
                            <input type="hidden" id="aplica_relacion" value="1">
                            <?php //echo $controlador->inputs->input_select_layout; ?>
                            <?php echo $controlador->inputs->input_select_com_tipo_producto; ?>
                        </div>
                    </section>
                <?php endif; ?>
                <?php include $controlador->include_inputs_alta; ?>
            </div>
            <aside class="fc-create-review" aria-labelledby="fc-create-review-title" hidden>
                <div class="fc-create-review-header"><span class="fc-alta-eyebrow">ANTES DE CONTINUAR</span><h2 id="fc-create-review-title">Tu nueva factura</h2><p>Revisa los datos que vas a guardar.</p></div>
                <dl class="fc-create-summary">
                    <div><dt>Emisor</dt><dd id="fc-create-summary-issuer">Selecciona la empresa que factura</dd></div>
                    <div><dt>Cliente</dt><dd id="fc-create-summary-client">Selecciona a quién vas a facturar</dd></div>
                    <div><dt>Fecha de emisión</dt><dd id="fc-create-summary-date">Revisa la fecha del comprobante</dd></div>
                    <div><dt>Pago</dt><dd id="fc-create-summary-payment">Revisa la forma y el método de pago</dd></div>
                </dl>
                <div class="fc-create-next"><span aria-hidden="true">＋</span><p><strong>Siguiente: agregar conceptos</strong>Selecciona los productos, ajusta las cantidades y revisa el total en el siguiente paso.</p></div>
                <div id="fc-create-submit"></div>
            </aside>
        </form>
    </div>
    <p id="fc-create-status" class="fc-create-status" role="status" hidden></p>
</div>
<script src="js/fc_factura/crear.js?v=1" defer></script>
