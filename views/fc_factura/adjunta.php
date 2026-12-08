<?php /** @var gamboamartin\facturacion\controllers\controlador_fc_factura $controlador  controlador en ejecucion */ ?>
<?php use config\views; ?>
<?php $documentTaskAction = 'adjunta'; include dirname(__DIR__, 2).'/templates/documentos/tarea_inicio.php'; ?>
<main class="main section-color-primary">
    <div class="container">
        <div class="row">
            <div class="col-lg-12">
                <?php include (new views())->ruta_templates."head/title.php"; ?>

                <?php include (new views())->ruta_templates."mensajes.php"; ?>

                <div class="widget  widget-box box-container form-main widget-form-cart" id="form">
                    <form method="post" action="<?php echo $controlador->link_adjunta_bd; ?>" class="form-additional" enctype="multipart/form-data">
                        <?php include (new views())->ruta_templates."head/subtitulo.php"; ?>

                        <?php echo $controlador->inputs->fc_factura_id; ?>
                        <?php echo $controlador->inputs->fc_factura_folio; ?>
                        <?php echo $controlador->inputs->adjunto; ?>


                        <?php echo $controlador->inputs->hidden_row_id; ?>
                        <?php echo $controlador->inputs->hidden_seccion_retorno; ?>
                        <?php echo $controlador->inputs->hidden_id_retorno; ?>
                        <div class="controls">
                            <button type="submit" class="btn btn-success" value="correo" name="btn_action_next">Adjuntar archivo</button><br>
                        </div>
                    </form>

                </div>


            </div>
            <div class="container">
                <?php echo $controlador->buttons_base; ?>
            </div>
        </div>
        <div class="col-md-12 buttons-form fc-task-return">
            <?php echo $controlador->button_fc_factura_modifica; ?>
        </div>
    </div>

</main>

<main class="main section-color-primary">
    <div class="container">
        <div class="row">
            <div class="col-md-12">
                <div class="widget widget-box box-container widget-mylistings">
                    <h2>Archivos del comprobante</h2>
                    <?php $evidenciasPrefacturaUrl=method_exists($controlador,'enlace_adjuntos_prefactura')?$controlador->enlace_adjuntos_prefactura():''; ?>
                    <?php if ($evidenciasPrefacturaUrl !== ''): ?>
                    <aside class="fc-task-empty" aria-label="Evidencias de la revisión">
                        <strong>Evidencias de la prefactura</strong>
                        <p>Los soportes de revisión se conservan en su expediente privado, con su etapa e historial.</p>
                        <a class="btn btn-default" href="<?= htmlspecialchars($evidenciasPrefacturaUrl,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8') ?>">Consultar evidencias y adjuntos de la prefactura →</a>
                    </aside>
                    <?php endif; ?>
                    <?php if (count($controlador->documentos) === 0) { ?><p class="fc-task-empty">Aún no hay documentos adjuntos.</p><?php } ?>
                    <table class="table table-striped">
                        <thead>
                        <tr>
                            <th>Id</th>
                            <th>Documento</th>
                            <th>Quitar adjunto</th>
                            <th>Descargar archivo</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php
                        foreach ($controlador->documentos as $documento){
                        ?>
                        <tr>
                            <td><?php echo htmlspecialchars((string)$documento['id'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?php echo htmlspecialchars((string)$documento['doc_documento_name_out'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?php echo $documento['del'] ?></td>
                            <td><?php echo $documento['descarga'] ?></td>
                        </tr>
                        <?php } ?>
                        </tbody>
                    </table>
                </div> <!-- /. widget-table-->
            </div><!-- /.center-content -->
        </div>
        <div class="col-md-12 buttons-form fc-task-return">
            <?php echo $controlador->button_fc_factura_modifica; ?>
        </div>
    </div>
</main>


</div>
