<?php /** @var  \gamboamartin\facturacion\controllers\controlador_fc_factura $controlador  controlador en ejecucion */ ?>
<?php use config\views; ?>
<?php $fcEsModificacion = false; include __DIR__ . '/datos_comprobante.php'; ?>
<?php include __DIR__ . '/informacion_global.php'; ?>
<div class="fc-alta-actions">
<div class="control-group btn-alta">
    <div class="controls">
        <button type="submit" class="btn btn-success">Crear factura</button><br>
    </div>
</div>
</div>

<!-- Modal -->
<div id="myModal" class="modal fade" role="dialog">
    <div class="modal-dialog modal-lg" style="top: 90px;">
        <div class="modal-content">
    <div class="modal-header bg-danger" style="border-top-left-radius: 8px;border-top-right-radius: 8px;">
        <button type="button" class="close" data-dismiss="modal">&times;</button>
        <h4 class="modal-title" style="padding-bottom: 10px;">Error</h4>
    </div>
    <div class="modal-body" style = "padding: 20px !important;background-color: #fff;border-bottom-left-radius: 8px;border-bottom-right-radius: 8px;">
        <h5>Seleccione una forma de pago valida</h5>
    </div>
</div>
</div>
</div>


