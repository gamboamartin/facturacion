<?php /** @var  \gamboamartin\facturacion\controllers\controlador_fc_factura $controlador  controlador en ejecucion */ ?>
<?php use config\views; ?>
<?php
// This view runs before templates/principal.php emits js_view. Version the
// existing NC script only; a second script tag would bind handlers twice.
if (isset($data->js_view) && is_string($data->js_view) &&
    isset($data->js_view_aplica_include) && !$data->js_view_aplica_include) {
    $nc_script_path = __DIR__ . '/../../js/fc_nota_credito/modifica.js';
    if (is_file($nc_script_path) && is_readable($nc_script_path)) {
        $nc_script_version = substr(hash_file('sha256', $nc_script_path), 0, 12);
        $data->js_view = str_replace(
            array('src="./js/fc_nota_credito/modifica.js"', "src='./js/fc_nota_credito/modifica.js'",
                'src="js/fc_nota_credito/modifica.js"', "src='js/fc_nota_credito/modifica.js'"),
            array('src="./js/fc_nota_credito/modifica.js?v=' . $nc_script_version . '"',
                "src='./js/fc_nota_credito/modifica.js?v=" . $nc_script_version . "'",
                'src="js/fc_nota_credito/modifica.js?v=' . $nc_script_version . '"',
                "src='js/fc_nota_credito/modifica.js?v=" . $nc_script_version . "'"),
            $data->js_view
        );
    }
}
?>

<?php $ncEscape = static fn ($valor): string => htmlspecialchars((string)$valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>
<link rel="stylesheet" href="css/fc_factura/form-responsive.css?v=1">
<link rel="stylesheet" href="css/fc_factura/modifica.css?v=2">
<link rel="stylesheet" href="css/fc_nota_credito/modifica-contraste.css?v=1">
<link rel="stylesheet" href="css/fc_nota_credito/captura.css?v=1">
<div id="vista_fc_nota_credito_modifica" class="fc-modifica fc-invoice-form fc-edit nc-capture nc-edit">
    <?php echo $controlador->inputs->registro_id; ?>
    <header class="nc-heading"><div><span class="nc-eyebrow">NOTAS DE CRÉDITO</span><h1>Prepara tu nota de crédito</h1><p>Revisa los conceptos, los importes y la relación con el comprobante correspondiente.</p></div>
        <button type="button" class="nc-header-open" data-nc-edit-header hidden>Revisar datos de la nota ↗</button></header>
    <section class="nc-overview" aria-label="Resumen de la nota de crédito">
        <div><span class="nc-eyebrow">CLIENTE</span><strong id="nc-summary-client">Revisa los datos del comprobante</strong><small id="nc-summary-payment"></small></div>
        <div><span class="nc-eyebrow">FOLIO</span><strong id="nc-summary-folio">—</strong><small>Nota de crédito</small></div>
        <div class="nc-overview-total"><span class="nc-eyebrow">TOTAL</span><strong id="nc-summary-total">—</strong><small id="nc-summary-count">Conceptos del comprobante</small></div>
    </section>
    <p id="nc-editor-status" class="nc-feedback" role="status" hidden></p>
    <div id="nc-header-dirty" class="nc-notice" role="status" hidden><strong>Tienes cambios sin guardar en los datos de la nota.</strong><button type="submit" class="btn btn-success" form="nc-header-form">Guardar cambios</button></div>
    <details id="nc-header-details" class="nc-disclosure" open>
        <summary><span class="nc-section-icon" aria-hidden="true">01</span><span><strong>Datos de la nota de crédito</strong><small>Cliente, fecha, pago y datos fiscales</small></span></summary>
        <div class="nc-disclosure-body"><div class="widget widget-box box-container form-main widget-form-cart" id="form">
            <form method="post" action="<?php echo $controlador->link_modifica_bd; ?>" class="form-additional" id="nc-header-form">
                <?php include (new views())->ruta_templates."head/title.php"; ?>
                <?php include (new views())->ruta_templates."head/subtitulo.php"; ?>
                <?php include (new views())->ruta_templates."mensajes.php"; ?>
                <div class="nc-form-fields" id="nc-header-fields"><?php echo $controlador->form_data_fc; ?></div>
                <div class="nc-save"><?php include (new views())->ruta_templates.'botons/submit/modifica_bd.php'; ?></div>
            </form>
        </div></div>
    </details>
    <section class="nc-lines" aria-labelledby="nc-lines-title">
        <div class="nc-section-heading"><div><span class="nc-eyebrow">02 · CONCEPTOS</span><h2 id="nc-lines-title">Conceptos de la nota <span id="nc-line-count" class="nc-count"><?php echo count($controlador->partidas->registros); ?></span></h2><p>Agrega productos o servicios y ajusta su descripción, cantidad y precio.</p></div><button type="button" class="btn btn-success" data-nc-open-line hidden>＋ Agregar concepto</button></div>
        <div class="nc-empty" id="nc-lines-empty"<?php echo count($controlador->partidas->registros) ? ' hidden' : ''; ?>><strong>Agrega el primer concepto</strong><p>Elige un producto y revisa los importes de la nota de crédito.</p><button type="button" class="btn btn-success" data-nc-open-line hidden>Agregar concepto</button></div>
        <div class="table table-responsive" id="row-partida">
                        <?php    foreach ($controlador->partidas->registros as $partida){ ?>

                            <table class='table table-striped data-partida' style='border: 2px solid'>
                                <tbody>
                                <tr class="tr_fc_partida_descripcion">
                                    <td colspan='5' class="td_fc_partida_descripcion" data-fc_partida_factura_id="<?php echo $ncEscape($partida['fc_partida_nc_id']); ?>">
                                        <input type="text" class="form-control form-control-sm fc_partida_descripcion" name="descripcion" value="<?php echo $ncEscape($partida['fc_partida_nc_descripcion']); ?>" />
                                    </td>
                                </tr>

                                <tr>
                                    <td><b>CVE SAT: </b></td><td><?php echo $ncEscape($partida['com_producto_codigo']); ?></td>
                                    <td><b>Unidad: </b><?php echo $ncEscape($partida['cat_sat_unidad_descripcion']); ?></td>
                                    <td><b>Obj Imp: </b><?php echo $ncEscape($partida['cat_sat_obj_imp_descripcion']); ?></td>
                                </tr>

                                <tr>
                                    <td><b>Cantidad</b></td>
                                    <td><b>Valor Unitario</b></td>
                                    <td><b>Importe</b></td>
                                    <td><b>Descuento</b></td>
                                </tr>

                                <tr class="tr_data_partida">
                                    <td class="td_fc_partida_cantidad">
                                        <input type="text" class="form-control form-control-sm fc_partida_cantidad" name="cantidad" value="<?php echo $ncEscape($partida['fc_partida_nc_cantidad']); ?>" />
                                    </td>
                                    <td class="td_fc_partida_valor_unitario">
                                        <input type="text" class="form-control form-control-sm fc_partida_valor_unitario" name="valor_unitario" value="<?php echo $ncEscape($partida['fc_partida_nc_valor_unitario']); ?>" />
                                    </td>
                                    <td class="td_fc_partida_sub_total_base">
                                        <input type="text" class="form-control form-control-sm fc_partida_sub_total_base" disabled value="<?php echo $ncEscape($partida['fc_partida_nc_sub_total_base']); ?>" />
                                    </td>
                                    <td class="td_fc_partida_descuento">
                                        <input type="text" class="form-control form-control-sm fc_partida_descuento" name="descuento" value="<?php echo $ncEscape($partida['fc_partida_nc_descuento']); ?>" />
                                    </td>

                                </tr>

                                <tr>
                                    <td><b>Sub Total: </b><?php echo $ncEscape($partida['fc_partida_nc_sub_total']); ?></td>
                                    <td><b>Traslados: </b><?php echo $ncEscape($partida['fc_partida_nc_total_traslados']); ?></td>
                                    <td><b>Retenciones: </b><?php echo $ncEscape($partida['fc_partida_nc_total_retenciones']); ?></td>
                                    <td><b>Total: </b><?php echo $ncEscape($partida['fc_partida_nc_total']); ?></td>
                                </tr>
                                <tr class='tr_elimina_partida'>
                                    <td colspan='5' class='td_elimina_partida'>
                                        <button type='button' class='btn btn-danger col-md-12 elimina_partida' data-fc_partida_factura_id='<?php echo $ncEscape($partida['fc_partida_nc_id']); ?>' value='elimina' name='btn_action_next'>Elimina</button>
                                    </td>
                                </tr>
                                </tbody>
                            </table>


                        <?php }  ?>


        </div>
        <p class="nc-help">Los cambios en cada concepto se guardan al editar sus campos.</p>
    </section>
    <div class="partidas nc-line-capture">
        <div class="widget widget-box box-container form-main widget-form-cart" id="nc-line-panel">
            <div class="nc-dialog-heading"><div><span class="nc-eyebrow">NUEVO CONCEPTO</span><h2 id="nc-line-title">Agregar concepto a la nota</h2></div><button type="button" class="nc-close" data-nc-close-line aria-label="Cerrar captura del concepto" hidden>×</button></div>
            <p id="nc-line-status" class="nc-feedback nc-feedback-error" role="alert" hidden></p>
            <form method="post" action="<?php echo $controlador->link_fc_partida_alta_bd; ?>" class="form-additional" id="nc-line-form">
                <p class="nc-help" id="nc-line-help">Selecciona el producto y revisa su descripción y cantidad. La unidad y los impuestos provienen de su configuración.</p>
                <div class="nc-form-fields">
                <?php $ncCampos = ['com_producto_id'=>'full','descripcion'=>'full','cantidad'=>'short','valor_unitario'=>'short','descuento'=>'short','subtotal'=>'short','total'=>'full']; foreach ($ncCampos as $ncCampo=>$ncAncho) { ?>
                    <div class="nc-field nc-field-<?php echo $ncAncho; ?> nc-field-<?php echo $ncCampo; ?>"><?php echo $controlador->inputs->partidas->$ncCampo; ?></div>
                <?php } ?>
                </div>
                <details class="nc-line-options" id="nc-line-options" open><summary><strong>Unidad e impuestos</strong><small id="nc-line-config">Revisa la configuración del producto</small></summary><div class="nc-form-fields">
                <?php foreach (['unidad','cuenta_predial','impuesto','cat_sat_conf_imps_id'] as $ncCampo) { ?><div class="nc-field nc-field-half"><?php echo $controlador->inputs->partidas->$ncCampo; ?></div><?php } ?>
                </div></details>
                <div class="nc-dialog-footer"><button type="button" class="btn nc-secondary" data-nc-close-line hidden>Volver a la nota</button><button type="button" class="btn btn-success" value="modifica" name="btn_action_next" id="btn-alta-partida">Agregar concepto</button></div>
            </form>
        </div>
    </div>
    <div class="nc-secondary-grid">
        <details class="nc-disclosure" id="nc-secondary-actions" open><summary><span class="nc-section-icon" aria-hidden="true">↗</span><span><strong>Archivos y otras acciones</strong><small>Relaciones, documentos, descargas y envío</small></span></summary><section class="nc-disclosure-body" id="nc-action-source" aria-label="Acciones de la nota de crédito"><?php echo $controlador->buttons_base; ?></section></details>
        <details class="nc-disclosure" id="nc-email-details"><summary><span class="nc-section-icon" aria-hidden="true">@</span><span><strong>Correos asociados</strong><small><?php echo count($controlador->registros['fc_emails']); ?> destinatarios</small></span></summary><div class="nc-disclosure-body table-responsive"><table class="table table-striped"><thead><tr><th>Id</th><th>Correo</th></tr></thead><tbody>
            <?php foreach ($controlador->registros['fc_emails'] as $fc_email) { ?><tr><td><?php echo $ncEscape($fc_email['fc_email_nc_id']); ?></td><td><?php echo $ncEscape($fc_email['com_email_cte_descripcion']); ?></td></tr><?php } ?>
        </tbody></table><?php if (!count($controlador->registros['fc_emails'])) { ?><p class="nc-help">Aún no hay correos asociados.</p><?php } ?></div></details>
    </div>
    <section class="nc-finish" hidden><div><span class="nc-eyebrow">03 · REVISAR Y EMITIR</span><strong>Revisa tu nota antes de timbrar</strong><p>Confirma el cliente, los conceptos, el total y la relación con el comprobante correspondiente.</p></div><div id="nc-primary-action"></div></section>
    <div class="nc-parent-links"><?php foreach ($controlador->buttons_parents_alta as $button) { ?><div><?php echo $button; ?></div><?php } ?></div>
</div>
<script src="<?php echo (new \config\generales())->url_base."js/_facturacion.js" ?>?v=405ec9a8ad26"></script>
<script src="js/fc_nota_credito/captura.js?v=1" defer></script>
