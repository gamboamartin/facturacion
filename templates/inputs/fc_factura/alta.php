<?php /** @var  \gamboamartin\facturacion\controllers\controlador_fc_factura $controlador  controlador en ejecucion */ ?>
<?php use config\views; ?>
<div data-fc-create-default>
<?php $fcEsModificacion = false; include __DIR__ . '/datos_comprobante.php'; ?>
<?php include __DIR__ . '/informacion_global.php'; ?>
<div class="fc-alta-actions">
<div class="control-group btn-alta">
    <div class="controls">
        <button type="submit" class="btn btn-success" id="fc-create-submit-button">Crear y agregar conceptos <span aria-hidden="true">→</span></button><br>
    </div>
</div>
</div>
<p class="fc-create-submit-help">Después podrás agregar conceptos y revisar el comprobante antes de timbrar.</p>

<!-- Modal -->
<div id="myModal" class="modal fade" role="dialog" tabindex="-1" aria-labelledby="fc-create-payment-error-title" aria-modal="true">
    <div class="modal-dialog modal-lg" style="top: 90px;">
        <div class="modal-content">
    <div class="modal-header" style="border-top-left-radius: 8px;border-top-right-radius: 8px;">
        <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar aviso">&times;</button>
        <h4 class="modal-title" id="fc-create-payment-error-title" style="padding-bottom: 10px;">Revisa la forma de pago</h4>
    </div>
    <div class="modal-body" style = "padding: 20px !important;background-color: #fff;border-bottom-left-radius: 8px;border-bottom-right-radius: 8px;">
        <p>Selecciona una forma de pago compatible con el método de pago de la factura.</p>
        <button type="button" class="btn btn-success" data-dismiss="modal">Revisar pago</button>
    </div>
</div>
</div>
</div>



</div>
