<?php /** @var gamboamartin\facturacion\controllers\controlador_fc_factura $controlador  controlador en ejecucion */ ?>
<?php use config\views; ?>
<?php $documentTaskAction = 'correo'; include dirname(__DIR__, 2).'/templates/documentos/tarea_inicio.php'; ?>
<main class="main section-color-primary">

    <div class="container">
        <div class="row">
            <div class="col-lg-12">
                <?php include (new views())->ruta_templates."head/title.php"; ?>

                <?php include (new views())->ruta_templates."mensajes.php"; ?>

                <div class="widget  widget-box box-container form-main widget-form-cart" id="form">
                    <form method="post" action="<?php echo $controlador->link_fc_email_alta_bd; ?>" class="form-additional">
                        <?php include (new views())->ruta_templates."head/subtitulo.php"; ?>

                        <?php echo $controlador->inputs->fc_factura_id; ?>
                        <?php echo $controlador->inputs->fc_factura_folio; ?>
                        <?php echo $controlador->inputs->com_email_cte_descripcion; ?>


                        <?php echo $controlador->inputs->hidden_row_id; ?>
                        <?php echo $controlador->inputs->hidden_seccion_retorno; ?>
                        <?php echo $controlador->inputs->hidden_id_retorno; ?>
                        <div class="controls">
                            <button type="submit" class="btn btn-success" value="correo" name="btn_action_next">Agregar correo</button><br>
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
                    <h2>Destinatarios registrados</h2>
                    <?php if (count($controlador->registros['emails_facturas']) === 0) { ?><p class="fc-task-empty">Aún no hay correos agregados a este comprobante.</p><?php } ?>
                    <table class="table table-striped">
                        <thead>
                        <tr>
                            <th>Id</th>
                            <th>Correo</th>
                            <th>Quitar correo</th>
                            <th>Estado</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php
                        foreach ($controlador->registros['emails_facturas'] as $fc_email){
                        ?>
                        <tr>
                            <td><?php echo htmlspecialchars((string)$fc_email['fc_email_id'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?php echo htmlspecialchars((string)$fc_email['com_email_cte_descripcion'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?php echo $fc_email['elimina_bd'] ?></td>
                            <td><?php echo $fc_email['status'] ?></td>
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
