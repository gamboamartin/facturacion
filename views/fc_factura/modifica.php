<?php /** @var gamboamartin\facturacion\controllers\controlador_fc_factura $controlador */ ?>
<?php use config\views;
$fcEditorEscape = static fn ($valor): string => htmlspecialchars((string)$valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<link rel="stylesheet" href="css/fc_factura/form-responsive.css?v=1">
<link rel="stylesheet" href="css/fc_factura/modifica.css?v=4">
<link rel="stylesheet" href="css/fc_factura/captura.css?v=1">
<link rel="stylesheet" href="css/fc_factura/editor.css?v=1">
<div id="vista_fc_factura_modifica" class="fc-modifica fc-invoice-form fc-edit fc-capture fc-editor">
    <?php echo $controlador->inputs->registro_id; ?>
    <header class="fc-editor-heading">
        <div><span class="fc-editor-eyebrow">FACTURACIÓN</span><h1>Prepara tu factura</h1>
            <p>Revisa los datos, agrega los conceptos y emite cuando esté lista.</p></div>
        <a class="fc-editor-link" href="#fc-document-details" data-fc-edit-header>Revisar datos de factura <span aria-hidden="true">↗</span></a>
    </header>

    <?php include __DIR__ . '/../../templates/fc_factura/recuperacion_timbrado.php'; ?>

    <section class="fc-editor-overview" aria-label="Resumen de la factura">
        <div class="fc-editor-recipient"><span class="fc-editor-eyebrow">CLIENTE</span><strong id="fc-summary-client">Consulta los datos de la factura</strong>
            <span id="fc-summary-payment" class="fc-editor-muted"></span></div>
        <div class="fc-editor-identifier"><span class="fc-editor-eyebrow">FOLIO</span><strong id="fc-summary-folio">—</strong>
            <span class="fc-editor-muted">Revisa el comprobante antes de timbrar</span></div>
        <div class="fc-editor-overview-total"><span class="fc-editor-eyebrow">TOTAL DE LA FACTURA</span><strong id="fc-summary-total">—</strong>
            <span id="fc-summary-count" class="fc-editor-muted">Conceptos de la factura</span></div>
    </section>
    <?php
    include __DIR__ . '/../../templates/fc_factura/revision_documental.php';
    $fcEdicionPartidasBloqueada = ($fcr['edicion_partidas_bloqueada'] ?? false) === true;
    ?>
    <p id="fc-editor-status" class="fc-editor-feedback" role="status" aria-live="polite" hidden></p>
    <?php if (!$fcEdicionPartidasBloqueada): ?>
    <div id="fc-header-dirty" class="fc-editor-notice" role="status" hidden>
        <strong>Tienes cambios en los datos de la factura.</strong> Guárdalos antes de continuar.
        <button type="submit" form="fc-header-form" class="btn btn-success">Guardar cambios</button>
    </div>
    <?php endif; ?>

    <details id="fc-document-details" class="fc-editor-disclosure" open>
        <summary><span class="fc-editor-section-icon" aria-hidden="true">01</span><span><strong>Datos de la factura</strong>
            <span>Cliente, fecha, pago e información fiscal</span></span><span class="fc-editor-disclosure-hint" aria-hidden="true">Revisar o editar</span></summary>
        <div class="fc-editor-disclosure-body">
            <div class="widget widget-box box-container form-main widget-form-cart" id="form">
                <form method="post" action="<?php echo $controlador->link_modifica_bd; ?>" class="form-additional" id="fc-header-form">
                    <?php include (new views())->ruta_templates . "head/title.php"; ?>
                    <?php include (new views())->ruta_templates . "head/subtitulo.php"; ?>
                    <?php include (new views())->ruta_templates . "mensajes.php"; ?>
                    <?php if ($fcEdicionPartidasBloqueada): ?>
                    <p class="fc-editor-inline-help">Los datos fiscales aprobados están protegidos. Puedes guardar las observaciones.</p>
                    <fieldset disabled>
                    <?php endif; ?>
                    <?php $fcEsModificacion = true; include __DIR__ . '/../../templates/inputs/fc_factura/datos_comprobante.php'; ?>
                    <?php include __DIR__ . '/../../templates/inputs/fc_factura/informacion_global.php'; ?>
                    <?php if ($fcEdicionPartidasBloqueada): ?>
                    </fieldset>
                    <?php if (!empty($controlador->inputs->observaciones)): ?>
                    <div class="fc-editor-save">
                        <?= $controlador->inputs->observaciones ?>
                        <button type="submit" class="btn btn-success">Guardar observaciones</button>
                    </div>
                    <?php endif; ?>
                    <?php else: ?>
                    <div class="fc-editor-save"><p>Guarda aquí los cambios de cliente, pago o información fiscal.</p>
                        <button type="submit" class="btn btn-success">Guardar cambios</button></div>
                    <?php endif; ?>
                </form>
            </div>
        </div>
    </details>

    <section class="fc-editor-lines" aria-labelledby="fc-lines-title">
        <div class="fc-editor-section-heading"><div><span class="fc-editor-eyebrow">02 · CONCEPTOS</span>
            <h2 id="fc-lines-title">¿Qué vas a facturar? <span id="fc-partida-count" class="fc-editor-count"><?php echo count($controlador->partidas->registros); ?></span></h2>
            <p><?= $fcEdicionPartidasBloqueada ? 'Los ajustes de cantidad, precio y descuento se tramitan desde Evidencias y aprobación.' : 'Agrega productos o servicios. Puedes editar la descripción y los importes de cada concepto.' ?></p></div>
            <?php if (!$fcEdicionPartidasBloqueada): ?>
                <button type="button" class="btn btn-success" data-fc-open-partida hidden><span aria-hidden="true">＋</span> Agregar concepto</button>
            <?php endif; ?>
        </div>
        <?php if (!$fcEdicionPartidasBloqueada): ?>
        <div class="fc-editor-empty" id="fc-lines-empty"<?php echo count($controlador->partidas->registros) > 0 ? ' hidden' : ''; ?>>
            <span class="fc-editor-empty-icon" aria-hidden="true">＋</span><strong>Tu factura comienza con un concepto</strong>
            <p>Selecciona un producto, ajusta su descripción e indica la cantidad.</p>
            <button type="button" class="btn btn-success" data-fc-open-partida hidden>Agregar el primer concepto</button>
        </div>
        <?php endif; ?>
        <div class="table table-responsive" id="row-partida">
            <?php foreach ($controlador->partidas->registros as $partida) { ?>

                <table class='table table-striped data-partida' style='border: 2px solid'>
                    <tbody>
                    <tr class="tr_fc_partida_descripcion">
                        <td colspan='5' class="td_fc_partida_descripcion"
                            data-fc_partida_factura_id="<?php echo $fcEditorEscape($partida['fc_partida_id']); ?>">
                            <input type="text" class="form-control form-control-sm fc_partida_descripcion"
                                   name="descripcion" <?= $fcEdicionPartidasBloqueada ? 'readonly' : '' ?>
                                   value="<?php echo $fcEditorEscape($partida['fc_partida_descripcion']); ?>"/>
                        </td>
                    </tr>

                    <tr>
                        <td><b>CVE SAT: </b></td>
                        <td><?php echo $fcEditorEscape($partida['com_producto_codigo']); ?></td>
                        <td><b>Unidad: </b><?php echo $fcEditorEscape($partida['cat_sat_unidad_descripcion']); ?></td>
                        <td><b>Obj Imp: </b><?php echo $fcEditorEscape($partida['cat_sat_obj_imp_descripcion']); ?></td>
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
                                   name="cantidad" <?= $fcEdicionPartidasBloqueada ? 'readonly' : '' ?> value="<?php echo $fcEditorEscape($partida['fc_partida_cantidad']); ?>"/>
                        </td>
                        <td class="td_fc_partida_valor_unitario">
                            <input type="text" class="form-control form-control-sm fc_partida_valor_unitario"
                                   name="valor_unitario" <?= $fcEdicionPartidasBloqueada ? 'readonly' : '' ?>
                                   value="<?php echo $fcEditorEscape($partida['fc_partida_valor_unitario']); ?>"/>
                        </td>
                        <td class="td_fc_partida_sub_total_base">
                            <input type="text" class="form-control form-control-sm fc_partida_sub_total_base"
                                   disabled value="<?php echo $fcEditorEscape($partida['fc_partida_sub_total_base']); ?>"/>
                        </td>
                        <td class="td_fc_partida_descuento">
                            <input type="text" class="form-control form-control-sm fc_partida_descuento"
                                   name="descuento" <?= $fcEdicionPartidasBloqueada ? 'readonly' : '' ?> value="<?php echo $fcEditorEscape($partida['fc_partida_descuento']); ?>"/>
                        </td>

                    </tr>

                    <tr class="tr_data_partida_rs">
                        <td class="td_fc_partida_sub_total"><b>Sub
                                Total: </b><?php echo $fcEditorEscape($partida['fc_partida_sub_total']); ?></td>
                        <td class="td_fc_partida_traslados">
                            <b>Traslados: </b><?php echo $fcEditorEscape($partida['fc_partida_total_traslados']); ?></td>
                        <td class="td_fc_partida_retenciones">
                            <b>Retenciones: </b><?php echo $fcEditorEscape($partida['fc_partida_total_retenciones']); ?></td>
                        <td class="td_fc_partida_total">
                            <b>Total: </b><?php echo $fcEditorEscape($partida['fc_partida_total']); ?></td>
                    </tr>
                    <?php if (!$fcEdicionPartidasBloqueada): ?>
                    <tr class='tr_elimina_partida'>
                        <td colspan='5' class='td_elimina_partida'>
                            <button type='button' class='btn btn-danger col-md-12 elimina_partida'
                                    data-fc_partida_factura_id='<?php echo $fcEditorEscape($partida['fc_partida_id']); ?>'
                                    value='elimina' name='btn_action_next'>Elimina
                            </button>
                        </td>
                    </tr>
                    <?php endif; ?>
                    </tbody>
                </table>


            <?php } ?>


        </div>
        <?php if (!$fcEdicionPartidasBloqueada): ?>
        <p class="fc-editor-inline-help">Los cambios en las partidas se guardan al editar cada campo.</p>
        <?php endif; ?>
    </section>

    <?php if (!$fcEdicionPartidasBloqueada): ?>
    <div class="partidas fc-editor-add-inline">
        <div class="widget widget-box box-container form-main widget-form-cart" id="fc-partida-panel">
            <div class="fc-editor-dialog-heading"><div><span class="fc-editor-eyebrow">NUEVO CONCEPTO</span><h2 id="fc-partida-title">Agregar partida</h2></div>
                <button type="button" class="fc-editor-close" data-fc-close-partida aria-label="Cerrar captura del concepto" hidden>×</button></div>
            <p id="fc-partida-status" class="fc-editor-feedback fc-editor-feedback-error" role="alert" hidden></p>
            <form method="post" action="#" class="form-additional" id="frm-partida">
                <p class="fc-capture-help" id="fc-partida-help">Selecciona un producto. La descripción, unidad e impuestos se cargarán con su configuración; revisa la cantidad y el precio.</p>
                <div class="fc-capture-grid fc-line-grid">
                    <?php $fcCamposPartida = [
                        'com_producto_id' => 'completo', 'descripcion' => 'completo',
                        'unidad' => 'medio', 'cuenta_predial' => 'medio',
                        'cat_sat_obj_imp_id' => 'medio', 'cat_sat_conf_imps_id' => 'medio',
                        'cantidad' => 'corto', 'valor_unitario' => 'corto', 'descuento' => 'corto',
                        'subtotal' => 'corto', 'total' => 'total',
                    ]; foreach ($fcCamposPartida as $fcCampo => $fcAncho): ?>
                        <?php if ($fcCampo === 'unidad') { ?>
                        <details id="fc-line-options" class="fc-editor-line-options" open>
                            <summary><strong>Unidad e impuestos</strong><span id="fc-line-config-summary">Revisa la configuración del producto</span></summary>
                            <div class="fc-capture-grid">
                        <?php } ?>
                        <div class="fc-capture-field fc-field-<?php echo $fcAncho; ?> fc-field-<?php echo $fcCampo; ?>"><?php echo $controlador->inputs->partidas->$fcCampo; ?></div>
                        <?php if ($fcCampo === 'cat_sat_conf_imps_id') { ?></div></details><?php } ?>
                    <?php endforeach; ?>
                </div>
                <div class="fc-editor-dialog-footer">
                    <button type="button" class="btn fc-editor-secondary" data-fc-close-partida hidden>Volver a la factura</button>
                    <button type="button" class="btn btn-success" value="modifica" name="btn_action_next" id="btn-alta-partida">Agregar partida</button>
                </div>
            </form>
        </div>
    </div>

    <?php endif; ?>

    <div class="fc-editor-secondary-grid">
        <details class="fc-editor-disclosure" id="fc-secondary-actions" open>
            <summary><span class="fc-editor-section-icon" aria-hidden="true">↗</span><span><strong>Archivos y otras acciones</strong><span>Descargas, relaciones, documentos y envío</span></span></summary>
            <section class="fc-document-actions fc-editor-disclosure-body" aria-label="Acciones de la factura">
                <?php echo $controlador->buttons_base; ?>
            </section>
        </details>
        <details class="fc-editor-disclosure" id="fc-email-details">
            <summary><span class="fc-editor-section-icon" aria-hidden="true">@</span><span><strong>Correos asociados</strong><span><?php echo count($controlador->registros['fc_emails']); ?> destinatarios en esta factura</span></span></summary>
            <div class="fc-editor-disclosure-body table-responsive">
                <table class="table table-striped"><thead><tr><th>Id</th><th>Correo</th></tr></thead><tbody>
                <?php foreach ($controlador->registros['fc_emails'] as $fc_email) { ?>
                    <tr><td><?php echo $fc_email['fc_email_id']; ?></td><td><?php echo htmlspecialchars($fc_email['com_email_cte_descripcion'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></td></tr>
                <?php } ?>
                </tbody></table>
                <?php if (count($controlador->registros['fc_emails']) === 0) { ?><p class="fc-editor-muted">Aún no hay correos asociados a esta factura.</p><?php } ?>
            </div>
        </details>
    </div>
    <section class="fc-editor-finish" aria-label="Emisión de la factura" hidden>
        <div><span class="fc-editor-eyebrow">03 · REVISAR Y EMITIR</span><strong>¿Todo listo?</strong><p>Confirma el cliente, los conceptos y el total antes de timbrar.</p></div>
        <div id="fc-primary-action"></div>
    </section>
</div>
<script src="<?php echo (new \config\generales())->url_base . "js/_facturacion.js" ?>"></script>
<script src="js/fc_factura/editor.js?v=1" defer></script>
