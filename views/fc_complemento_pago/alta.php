<?php /** @var \gamboamartin\facturacion\controllers\controlador_fc_complemento_pago $controlador */ ?>
<?php use config\views; ?>
<link rel="stylesheet" href="css/fc_factura/alta.css?v=2">
<link rel="stylesheet" href="css/fc_factura/form-responsive.css?v=1">
<link rel="stylesheet" href="css/fc_complemento_pago/alta-contraste.css?v=1">
<link rel="stylesheet" href="css/fc_complemento_pago/captura.css?v=2">
<div class="fc-alta fc-invoice-form cp-capture cp-create" id="cp-payment-create">
    <header class="cp-heading"><span class="cp-eyebrow">COMPLEMENTO DE PAGO</span><h1>Comienza tu complemento</h1>
        <p>Define el emisor y el cliente. Después podrás registrar el pago y vincular las facturas que cubre.</p></header>
    <ol class="cp-steps" aria-label="Proceso del complemento de pago">
        <li aria-current="step"><span aria-hidden="true">1</span><div><strong>Datos del complemento</strong><small>Estás aquí</small></div></li>
        <li><span aria-hidden="true">2</span><div><strong>Registrar el pago</strong><small>Fecha, importe y moneda</small></div></li>
        <li><span aria-hidden="true">3</span><div><strong>Vincular y revisar</strong><small>Facturas y documentos</small></div></li>
    </ol>
    <div class="widget widget-box box-container form-main widget-form-cart fc-alta-form" id="form">
        <?php include (new views())->ruta_templates."head/subtitulo.php"; ?>
        <?php include (new views())->ruta_templates."mensajes.php"; ?>
        <form method="post" action="<?php echo htmlspecialchars((string)$controlador->link_alta_bd, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>" class="form-additional cp-create-layout" enctype="multipart/form-data" id="<?php echo 'form_'.$controlador->seccion."_".$controlador->accion; ?>" data-cp-create-form>
            <div class="cp-create-fields"><?php include $controlador->include_inputs_alta; ?></div>
            <aside class="cp-create-review" aria-labelledby="cp-create-review-title" hidden>
                <span class="cp-eyebrow">ANTES DE CONTINUAR</span><h2 id="cp-create-review-title">Tu complemento</h2>
                <dl class="cp-summary"><div><dt>Emisor</dt><dd id="cp-summary-issuer">Selecciona el certificado</dd></div>
                    <div><dt>Cliente</dt><dd id="cp-summary-client">Selecciona el cliente</dd></div>
                    <div><dt>Emisión</dt><dd id="cp-summary-date">Revisa la fecha</dd></div></dl>
                <p class="cp-next"><strong>Siguiente: registrar el pago</strong>La cabecera identifica el CFDI. El importe y la moneda del cobro se registran en el siguiente paso.</p>
                <div id="cp-create-submit"></div>
            </aside>
        </form>
    </div>
    <p id="cp-create-status" class="cp-feedback" role="status" hidden></p>
</div>
<script src="js/fc_complemento_pago/captura.js?v=1" defer></script>
