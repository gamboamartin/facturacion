<?php
/** @var \gamboamartin\facturacion\controllers\controlador_fc_factura $controlador */
$fcEsModificacion = $fcEsModificacion ?? false;
$fcSecciones = [
    'participantes' => ['Emisor y cliente', 'Selecciona quién emite la factura y a quién se factura.', [
        'plantillas' => 'completo', 'fc_csd_id' => 'completo', 'com_sucursal_id' => 'completo']],
    'comprobante' => ['Datos del comprobante', 'Revisa la identificación y la fecha de la factura.', [
        'serie' => 'corto', 'folio' => 'corto', 'fecha' => 'medio',
        'exportacion' => 'corto', 'cat_sat_tipo_de_comprobante_id' => 'amplio']],
    'pago' => ['Pago y datos fiscales', 'Confirma cómo se pagará la factura y el uso del CFDI.', [
        'cat_sat_metodo_pago_id' => 'medio', 'cat_sat_forma_pago_id' => 'medio',
        'cat_sat_moneda_id' => 'medio', 'com_tipo_cambio_id' => 'medio',
        'cat_sat_uso_cfdi_id' => 'completo', 'observaciones' => 'completo',
        'input_select_agente_operador' => 'medio', 'input_select_agente_asesor' => 'medio']],
];
if ($fcEsModificacion) {
    unset($fcSecciones['participantes'][2]['plantillas']);
    unset($fcSecciones['pago'][2]['input_select_agente_operador'], $fcSecciones['pago'][2]['input_select_agente_asesor']);
    $fcSecciones['importes'] = ['Resumen de importes', 'Los importes se calculan con las partidas de la factura.', [
        'subtotal' => 'importe', 'descuento' => 'importe', 'impuestos_trasladados' => 'importe',
        'impuestos_retenidos' => 'importe', 'total' => 'total']];
}
if ($fcEdicionPartidasBloqueada ?? false) {
    unset($fcSecciones['pago'][2]['observaciones']);
}
$fcPaso = 0;
foreach ($fcSecciones as $fcClave => [$fcTitulo, $fcAyuda, $fcCampos]):
    $fcPaso++;
?>
<section class="fc-capture-section fc-capture-<?php echo $fcClave; ?>" aria-labelledby="fc-capture-<?php echo $fcClave; ?>-title">
    <div class="fc-capture-section-heading">
        <span class="fc-capture-step" aria-hidden="true"><?php echo sprintf('%02d', $fcPaso); ?></span>
        <div><h2 id="fc-capture-<?php echo $fcClave; ?>-title"><?php echo $fcTitulo; ?></h2><p><?php echo $fcAyuda; ?></p></div>
    </div>
    <div class="fc-capture-grid">
        <?php foreach ($fcCampos as $fcCampo => $fcAncho): ?>
            <?php if (!isset($controlador->inputs->$fcCampo) || $controlador->inputs->$fcCampo === '') { continue; } ?>
            <div class="fc-capture-field fc-field-<?php echo $fcAncho; ?> fc-field-<?php echo $fcCampo; ?>"><?php echo $controlador->inputs->$fcCampo; ?></div>
        <?php endforeach; ?>
    </div>
</section>
<?php endforeach; ?>
