<?php /** @var  gamboamartin\facturacion\controllers\controlador_fc_factura $controlador controlador en ejecucion */ ?>
<?php use config\views; ?>

<link rel="stylesheet" href="css/fc_factura/form-responsive.css?v=1">
<link rel="stylesheet" href="css/fc_factura/modifica.css?v=4">
<link rel="stylesheet" href="css/fc_factura/captura.css?v=1">
<div id="vista_fc_factura_modifica" class="fc-modifica fc-invoice-form fc-edit fc-capture">
<header class="fc-edit-heading"><span>FACTURACIÓN</span><h1>Modificar factura</h1><p>Revisa el comprobante, sus partidas y los correos asociados.</p></header>
<?php echo $controlador->inputs->registro_id; ?>

<div class="col-lg-12">

    <div class="widget  widget-box box-container form-main widget-form-cart" id="form">

        <form method="post" action="<?php echo $controlador->link_modifica_bd; ?>" class="form-additional">
            <?php include (new views())->ruta_templates . "head/title.php"; ?>
            <?php include (new views())->ruta_templates . "head/subtitulo.php"; ?>
            <?php include (new views())->ruta_templates . "mensajes.php"; ?>
            <?php $fcEsModificacion = true; include __DIR__ . '/../../templates/inputs/fc_factura/datos_comprobante.php'; ?>
            <?php include __DIR__ . '/../../templates/inputs/fc_factura/informacion_global.php'; ?>
            <div class="control-group btn-modifica">
                <div class="controls">
                    <button type="submit" class="btn btn-success">Guardar cambios</button><br>
                </div>
            </div>

        </form>
    </div>

</div>

<section class="fc-document-actions" aria-label="Acciones de la factura">
    <div class="fc-document-actions-heading"><h2>Acciones de la factura</h2>
        <p>Administra las relaciones, el timbrado y los archivos del comprobante.</p></div>
    <?php echo $controlador->buttons_base; ?>
</section>

<div class="partidas" style="margin-top: 20px;">
    <div class="col-lg-12">
        <div class="widget widget-box box-container form-main widget-form-cart" id="fc-partida-panel">
            <div class="widget-header" style="display: flex;justify-content: space-between;align-items: center;">
                <h2>Agregar partida</h2>
            </div>
            <form method="post" action="#" class="form-additional" id="frm-partida">

                <p class="fc-capture-help">Selecciona un producto, revisa su descripción y captura la cantidad. Los importes se calculan automáticamente.</p>
                <div class="fc-capture-grid fc-line-grid">
                    <?php
                    $fcCamposPartida = [
                        'com_producto_id' => 'completo', 'descripcion' => 'completo',
                        'unidad' => 'medio', 'cuenta_predial' => 'medio',
                        'cat_sat_obj_imp_id' => 'medio', 'cat_sat_conf_imps_id' => 'medio',
                        'cantidad' => 'corto', 'valor_unitario' => 'corto', 'descuento' => 'corto',
                        'subtotal' => 'corto', 'total' => 'total',
                    ];
                    foreach ($fcCamposPartida as $fcCampo => $fcAncho): ?>
                        <div class="fc-capture-field fc-field-<?php echo $fcAncho; ?> fc-field-<?php echo $fcCampo; ?>"><?php echo $controlador->inputs->partidas->$fcCampo; ?></div>
                    <?php endforeach; ?>
                </div>


                <div class="control-group btn-alta">
                    <div class="controls">
                        <button type="button" class="btn btn-success" value="modifica" name="btn_action_next"
                                id="btn-alta-partida">Agregar partida
                        </button>
                        <br>
                    </div>
                </div>

            </form>
        </div>

    </div>
</div>

<div class="col-md-12">

    <div class="widget widget-box box-container widget-mylistings">
        <div class="widget-header" style="display: flex;justify-content: space-between;align-items: center;">
            <h2>Partidas de la factura</h2>
        </div>

        <div class="table table-responsive" id="row-partida">

            <?php foreach ($controlador->partidas->registros as $partida) { ?>

                <table class='table table-striped data-partida' style='border: 2px solid'>
                    <tbody>
                    <tr class="tr_fc_partida_descripcion">
                        <td colspan='5' class="td_fc_partida_descripcion"
                            data-fc_partida_factura_id="<?php echo $partida['fc_partida_id']; ?>">
                            <input type="text" class="form-control form-control-sm fc_partida_descripcion"
                                   name="descripcion"
                                   value="<?php echo $partida['fc_partida_descripcion']; ?>"/>
                        </td>
                    </tr>

                    <tr>
                        <td><b>CVE SAT: </b>
                        <td><?php echo $partida['com_producto_codigo']; ?></td>
                        <td><b>Unidad: </b><?php echo $partida['cat_sat_unidad_descripcion']; ?></td>
                        <td><b>Obj Imp: </b><?php echo $partida['cat_sat_obj_imp_descripcion']; ?></td>
                    </tr>

                    <tr>
                        <td><b>Cantidad</b></td>
                        <td><b>Valor Unitario</b></td>
                        <td><b>Importe</b></td>
                        <td><b>Descuento</b></td>
                    </tr>

                    <tr class="tr_data_partida">
                        <td class="td_fc_partida_cantidad">
                            <input type="text" class="form-control form-control-sm fc_partida_cantidad"
                                   name="cantidad" value="<?php echo $partida['fc_partida_cantidad']; ?>"/>
                        </td>
                        <td class="td_fc_partida_valor_unitario">
                            <input type="text" class="form-control form-control-sm fc_partida_valor_unitario"
                                   name="valor_unitario"
                                   value="<?php echo $partida['fc_partida_valor_unitario']; ?>"/>
                        </td>
                        <td class="td_fc_partida_sub_total_base">
                            <input type="text" class="form-control form-control-sm fc_partida_sub_total_base"
                                   disabled value="<?php echo $partida['fc_partida_sub_total_base']; ?>"/>
                        </td>
                        <td class="td_fc_partida_descuento">
                            <input type="text" class="form-control form-control-sm fc_partida_descuento"
                                   name="descuento" value="<?php echo $partida['fc_partida_descuento']; ?>"/>
                        </td>

                    </tr>

                    <tr class="tr_data_partida_rs">
                        <td class="td_fc_partida_sub_total"><b>Sub
                                Total: </b><?php echo $partida['fc_partida_sub_total']; ?></td>
                        <td class="td_fc_partida_traslados">
                            <b>Traslados: </b><?php echo $partida['fc_partida_total_traslados']; ?></td>
                        <td class="td_fc_partida_retenciones">
                            <b>Retenciones: </b><?php echo $partida['fc_partida_total_retenciones']; ?></td>
                        <td class="td_fc_partida_total">
                            <b>Total: </b><?php echo $partida['fc_partida_total']; ?></td>
                    </tr>
                    <tr class='tr_elimina_partida'>
                        <td colspan='5' class='td_elimina_partida'>
                            <button type='button' class='btn btn-danger col-md-12 elimina_partida'
                                    data-fc_partida_factura_id='<?php echo $partida['fc_partida_id']; ?>'
                                    value='elimina' name='btn_action_next'>Elimina
                            </button>
                        </td>
                    </tr>
                    </tbody>
                </table>


            <?php } ?>

        </div>
    </div>
</div>

<div class="col-md-12">
    <div class="widget widget-box box-container widget-mylistings">
        <div class="widget-header"
             style="display: flex;justify-content: space-between;align-items: center;">
            <h2>Correos asociados</h2>
        </div>
        <div class="table-responsive">
            <table class="table table-striped">
                <thead>
                <tr>
                    <th>Id</th>
                    <th>Correo</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($controlador->registros['fc_emails'] as $fc_email) { ?>
                    <tr>
                        <td><?php echo $fc_email['fc_email_id']; ?></td>
                        <td><?php echo $fc_email['com_email_cte_descripcion']; ?></td>
                    </tr>
                <?php } ?>
                </tbody>
            </table>

        </div>
    </div>
</div>





</div>

<script src="<?php echo (new \config\generales())->url_base . "js/_facturacion.js" ?>"></script>
