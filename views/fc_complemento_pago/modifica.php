<?php /** @var gamboamartin\facturacion\controllers\controlador_fc_complemento_pago $controlador */ ?>
<?php
use config\views;
// This view runs before templates/principal.php emits js_view. Version the
// existing CP script only; a second script tag would bind handlers twice.
if (isset($data->js_view) && is_string($data->js_view) &&
    isset($data->js_view_aplica_include) && !$data->js_view_aplica_include) {
    $cp_script_path = __DIR__ . '/../../js/fc_complemento_pago/modifica.js';
    if (is_file($cp_script_path) && is_readable($cp_script_path)) {
        $cp_script_version = substr(hash_file('sha256', $cp_script_path), 0, 12);
        $data->js_view = str_replace(
            array('src="./js/fc_complemento_pago/modifica.js"', "src='./js/fc_complemento_pago/modifica.js'",
                'src="js/fc_complemento_pago/modifica.js"', "src='js/fc_complemento_pago/modifica.js'"),
            array('src="./js/fc_complemento_pago/modifica.js?v=' . $cp_script_version . '"',
                "src='./js/fc_complemento_pago/modifica.js?v=" . $cp_script_version . "'",
                'src="js/fc_complemento_pago/modifica.js?v=' . $cp_script_version . '"',
                "src='js/fc_complemento_pago/modifica.js?v=" . $cp_script_version . "'"),
            $data->js_view
        );
    }
}

$cpEscape = static fn ($valor): string => htmlspecialchars((string)$valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$cpPagosRegistrados = 0;
$cpDocumentosRelacionados = 0;
foreach ($controlador->fc_pagos as $cpGrupo) {
    $cpPagosRegistrados += count($cpGrupo['fc_pago_pagos']);
    foreach ($cpGrupo['fc_pago_pagos'] as $cpPago) $cpDocumentosRelacionados += count($cpPago['fc_doctos_relacionados']);
}
?>
<link rel="stylesheet" href="css/fc_factura/form-responsive.css?v=1">
<link rel="stylesheet" href="css/fc_complemento_pago/captura.css?v=2">
<div class="cp-capture cp-editor" id="cp-payment-editor">
    <input type="hidden" value="<?php echo $cpEscape($controlador->total_pagos); ?>" id="total_pagos">
    <header class="cp-heading cp-heading-editor"><div><span class="cp-eyebrow">COMPLEMENTO DE PAGO</span><h1>Registra y relaciona tu pago</h1>
        <p>Revisa el cobro, indica qué facturas cubre y confirma sus documentos antes de timbrar.</p></div>
        <a href="#cp-header-details" class="cp-header-link" data-cp-edit-header>Revisar datos del complemento ↗</a></header>
    <section class="cp-overview" aria-label="Resumen del complemento"><div><span class="cp-eyebrow">CLIENTE</span><strong id="cp-summary-client">Revisa los datos del complemento</strong><span class="cp-muted" id="cp-summary-issuer"></span></div>
        <div><span class="cp-eyebrow">SERIE Y FOLIO</span><strong id="cp-summary-folio">Complemento de pago</strong><span class="cp-muted" id="cp-summary-date"></span></div>
        <div><span class="cp-eyebrow">PAGOS REGISTRADOS</span><strong><?php echo $cpPagosRegistrados; ?></strong><span class="cp-muted"><?php echo $cpDocumentosRelacionados; ?> documentos relacionados</span></div></section>
    <p id="cp-header-dirty" class="cp-feedback" role="status" hidden>Hay cambios en los datos del complemento. Guárdalos antes de continuar. <button type="submit" form="cp-header-form" class="btn btn-success">Guardar datos</button></p>
    <details class="cp-disclosure" id="cp-header-details" open><summary><span class="cp-step" aria-hidden="true">01</span><span><strong>Datos del complemento</strong><small>Emisor, cliente y cabecera del CFDI de pago</small></span></summary>
        <div class="cp-disclosure-body widget widget-box form-main widget-form-cart" id="form">
            <form method="post" action="<?php echo $cpEscape($controlador->link_modifica_bd); ?>" class="form-additional" id="cp-header-form">
                <?php include (new views())->ruta_templates."head/title.php"; ?>
                <?php include (new views())->ruta_templates."head/subtitulo.php"; ?>
                <?php include (new views())->ruta_templates."mensajes.php"; ?>
                <?php echo $controlador->form_data_fc; ?>
                <div class="cp-header-save"><?php include (new views())->ruta_templates.'botons/submit/modifica_bd.php'; ?></div>
            </form>
        </div>
    </details>
    <section class="cp-payments" aria-labelledby="cp-payments-title">
        <div class="cp-section-heading"><div><span class="cp-eyebrow">02 · PAGOS Y FACTURAS</span><h2 id="cp-payments-title">Pagos del complemento <span class="cp-count"><?php echo $cpPagosRegistrados; ?></span></h2><p>Cada pago conserva su fecha, importe y moneda. Los montos en otra moneda se muestran como referencia del sistema.</p></div>
            <?php if (!$controlador->tiene_pago) { ?><button type="button" class="btn btn-success" data-cp-open-payment hidden>＋ Registrar pago</button><?php } ?></div>
        <?php if (!$controlador->tiene_pago) { ?>
            <section class="cp-payment-capture widget widget-box" id="cp-payment-capture" aria-labelledby="cp-payment-title">
                <div class="cp-capture-heading"><div><span class="cp-eyebrow">DATOS DEL COBRO</span><h2 id="cp-payment-title">Registrar pago</h2></div><button type="button" class="cp-close" data-cp-close-payment aria-label="Cerrar captura del pago" hidden>×</button></div>
                <p id="cp-payment-status" class="cp-feedback" role="alert" hidden></p>
                <p id="cp-payment-help" class="cp-muted">Captura la fecha real, el importe recibido y la forma de pago. Revisa la moneda y el tipo de cambio seleccionados.</p>
                <form method="post" action="<?php echo $cpEscape($controlador->link_fc_pago_pago_alta_bd); ?>" class="form-additional" id="cp-payment-form">
                    <div class="cp-payment-fields">
                        <?php echo $controlador->inputs->fecha_pago; ?>
                        <?php echo $controlador->inputs->monto; ?>
                        <?php echo $controlador->inputs->cat_sat_forma_pago_id_full; ?>
                        <?php echo $controlador->inputs->com_tipo_cambio_id; ?>
                    </div>
                    <?php echo $controlador->inputs->fc_pago_id; ?>
                    <?php echo $controlador->inputs->seccion_retorno; ?>
                    <?php echo $controlador->inputs->id_retorno; ?>
                    <div class="cp-capture-footer"><button type="button" class="btn cp-secondary" data-cp-close-payment hidden>Volver al complemento</button><button type="submit" class="btn btn-success" value="modifica" name="btn_action_next">Registrar pago</button></div>
                </form>
            </section>
        <?php } ?>
        <?php if ($cpPagosRegistrados === 0) { ?><div class="cp-empty"><strong>Comienza registrando el cobro</strong><p>Después podrás elegir las facturas que cubre y revisar sus saldos.</p></div><?php } ?>
        <form method="post" action="<?php echo $cpEscape($controlador->link_fc_docto_relacionado_alta_bd); ?>" class="form-additional" id="cp-related-form">
            <?php foreach ($controlador->fc_pagos as $fc_pago) {
                $fc_pago_totales = $fc_pago['fc_pago_totales'];
                $fc_pago_pagos = $fc_pago['fc_pago_pagos'];
                foreach ($fc_pago_pagos as $fc_pago_pago) {
                    $fc_doctos_relacionados = $fc_pago_pago['fc_doctos_relacionados'];
                    $cpPagoId = $fc_pago_pago['fc_pago_pago_id'];
            ?>
                <section class="cp-payment-card" aria-labelledby="cp-pago-<?php echo $cpEscape($cpPagoId); ?>-title">
                    <header class="cp-payment-card-heading"><div><span class="cp-eyebrow">PAGO REGISTRADO</span><h3 id="cp-pago-<?php echo $cpEscape($cpPagoId); ?>-title">Pago <?php echo $cpEscape($cpPagoId); ?></h3><p><?php echo $cpEscape($fc_pago_pago['fc_pago_pago_fecha_pago']); ?> · Forma de pago <?php echo $cpEscape($fc_pago_pago['cat_sat_forma_pago_codigo']); ?></p></div>
                        <div class="cp-payment-amount"><span class="cp-muted">Importe recibido</span><strong><?php echo $cpEscape($fc_pago_pago['fc_pago_pago_monto']); ?> <?php echo $cpEscape($fc_pago_pago['cat_sat_moneda_codigo']); ?></strong><small>Tipo de cambio: <?php echo $cpEscape($fc_pago_pago['com_tipo_cambio_monto']); ?></small></div></header>
                    <details class="cp-candidate-details"<?php echo count($fc_doctos_relacionados) === 0 ? ' open' : ''; ?>><summary><strong>Elegir facturas para este pago</strong><small><?php echo count($controlador->fc_facturas); ?> facturas disponibles para revisar</small></summary>
                        <div class="cp-payment-card-body"><p class="cp-muted">Selecciona la factura para proponer su saldo en la moneda del pago. Puedes ajustar el monto antes de guardar.</p>
                            <div class="cp-table-scroll" tabindex="0" role="region" aria-label="Facturas disponibles para el pago <?php echo $cpEscape($cpPagoId); ?>">
                                <table class="table table-striped cp-invoice-table"><thead><tr><th>Factura y referencia</th><th>Saldo de la factura</th><th>Saldo en moneda del pago</th><th>Monto a aplicar</th><th>Seleccionar</th></tr></thead><tbody>
                                <?php foreach ($controlador->fc_facturas as $fc_factura) {
                                    $cpMontoId = 'cp-monto-'.$fc_factura['fc_factura_id'].'-'.$cpPagoId;
                                ?>
                                    <tr class="cp-invoice-row"><td><strong><?php echo $cpEscape($fc_factura['fc_factura_folio']); ?></strong>
                                        <details class="cp-reference-details"><summary>Ver referencia y conversión</summary><dl><div><dt>Fecha</dt><dd><?php echo $cpEscape($fc_factura['fc_factura_fecha']); ?></dd></div><div><dt>UUID</dt><dd><?php echo $cpEscape($fc_factura['fc_factura_uuid']); ?></dd></div><div><dt>Total de la factura</dt><dd><?php echo $cpEscape($fc_factura['fc_factura_total']); ?></dd></div><div><dt>Total en moneda del pago</dt><dd><?php echo $cpEscape($fc_factura['total_factura_tc']); ?></dd></div><div><dt>Monto pagado de la factura</dt><dd><?php echo $cpEscape($fc_factura['fc_factura_monto_pagado']); ?></dd></div><div><dt>Monto pagado en moneda del pago</dt><dd><?php echo $cpEscape($fc_factura['imp_pagado_tc']); ?></dd></div></dl></details></td>
                                        <td><?php echo $cpEscape($fc_factura['fc_factura_saldo']); ?></td><td><?php echo $cpEscape($fc_factura['saldo_factura_tc']); ?></td>
                                        <td><label class="cp-sr-only" for="<?php echo $cpEscape($cpMontoId); ?>">Monto a aplicar a la factura <?php echo $cpEscape($fc_factura['fc_factura_folio']); ?></label><input type="text" class="form-text cp-invoice-amount" name="monto[][<?php echo $cpEscape($fc_factura['fc_factura_id']); ?>][<?php echo $cpEscape($cpPagoId); ?>]" value="0" id="<?php echo $cpEscape($cpMontoId); ?>"></td>
                                        <td><input type="checkbox" class="selecciona" value="<?php echo $cpEscape($fc_factura['fc_factura_id']); ?>" data-saldo="<?php echo $cpEscape($fc_factura['saldo_factura_tc']); ?>" aria-label="Aplicar pago a la factura <?php echo $cpEscape($fc_factura['fc_factura_folio']); ?>"></td></tr>
                                <?php } ?>
                                <?php if (count($controlador->fc_facturas) === 0) { ?><tr><td colspan="5" class="cp-empty-cell">No hay facturas disponibles para este pago.</td></tr><?php } ?>
                                </tbody></table>
                            </div>
                        </div>
                    </details>
                    <details class="cp-related-details"<?php echo count($fc_doctos_relacionados) > 0 ? ' open' : ''; ?>><summary><strong>Documentos relacionados</strong><small><?php echo count($fc_doctos_relacionados); ?> documentos en este pago</small></summary>
                        <div class="cp-payment-card-body"><div class="cp-table-scroll" tabindex="0" role="region" aria-label="Documentos relacionados del pago <?php echo $cpEscape($cpPagoId); ?>"><table class="table table-striped"><thead><tr><th>UUID</th><th>Total de la factura</th><th>Monto pagado</th><th>Saldo</th><th>Importe aplicado</th><th>Acciones</th></tr></thead><tbody>
                            <?php foreach ($fc_doctos_relacionados as $fc_docto_relacionado) { ?><tr><td><?php echo $cpEscape($fc_docto_relacionado['fc_factura_uuid']); ?></td><td><?php echo $cpEscape($fc_docto_relacionado['fc_factura_total']); ?></td><td><?php echo $cpEscape($fc_docto_relacionado['fc_factura_monto_pagado']); ?></td><td><?php echo $cpEscape($fc_docto_relacionado['fc_factura_saldo']); ?></td><td><?php echo $cpEscape($fc_docto_relacionado['fc_docto_relacionado_imp_pagado']); ?></td><td><?php echo $fc_docto_relacionado['elimina_bd']; ?></td></tr><?php } ?>
                            <?php if (count($fc_doctos_relacionados) === 0) { ?><tr><td colspan="6" class="cp-empty-cell">Todavía no hay documentos relacionados con este pago.</td></tr><?php } ?>
                        </tbody></table></div></div>
                    </details>
                </section>
            <?php } } ?>
            <div class="cp-related-save"<?php echo $cpPagosRegistrados === 0 ? ' hidden' : ''; ?>><p>Revisa los importes de cada factura antes de guardar los documentos relacionados.</p><button type="submit" class="btn btn-success" value="modifica" name="btn_action_next">Guardar documentos relacionados</button></div>
        </form>
    </section>
    <details class="cp-disclosure cp-secondary-actions" open><summary><span class="cp-step" aria-hidden="true">↗</span><span><strong>Archivos y otras acciones</strong><small>PDF, XML, relaciones, correo y timbrado según tus permisos</small></span></summary><div class="cp-disclosure-body"><?php echo $controlador->buttons_base; ?></div></details>
    <p id="cp-editor-status" class="cp-feedback" role="status" hidden></p>
</div>
<script src="js/fc_complemento_pago/captura.js?v=1" defer></script>
