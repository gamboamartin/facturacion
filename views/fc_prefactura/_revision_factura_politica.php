<?php $fr_politica=$pf_config['revision_factura_politica'] ?? []; if ($fr_politica['habilitado'] ?? false): ?>
<section class="pf-notice" aria-labelledby="fr-policy-title">
    <span class="pf-eyebrow">DESPUÉS DE CREAR LA FACTURA</span>
    <h3 id="fr-policy-title">¿Cómo se revisan los cambios?</h3>
    <p>La prefactura original se conserva. Las decisiones y los adjuntos quedan ligados a la versión de factura revisada.</p>
    <form method="post" action="<?= $pf_escape($pf_url('procesos_validacion')) ?>" data-pv-submit data-pv-factura-policy data-pv-confirm="¿Guardar el tratamiento de los cambios de factura? Las aprobaciones anteriores se conservarán en el historial.">
        <input type="hidden" name="csrf" value="<?= $pf_csrf ?>">
        <input type="hidden" name="op" value="guardar_revision_factura">
        <input type="hidden" name="revision_configuracion" value="<?= (int)($fr_politica['revision'] ?? 0) ?>">
        <fieldset><legend>Elige cómo se autorizan los cambios de la factura</legend>
        <?php foreach ([
            'conservar'=>['Revisar los cambios en la factura','La prefactura permanece intacta. Se solicita una nueva revisión de la factura actual con su evidencia.'],
            'coincidir'=>['Exigir coincidencia con la prefactura','Antes de solicitar revisión, deben corregirse los datos de cobro de la factura para que coincidan con el origen. No admite una rectificación para omitir esta regla.'],
            'adenda'=>['Exigir rectificación documentada','Si cambia el cobro, un administrador registra una rectificación con motivo y copia de los cambios. Después se solicita y aprueba una nueva revisión. La rectificación por sí sola no autoriza el timbrado.'],
            'propuesta'=>['Exigir una propuesta de ajuste por partida','Las cantidades, precios y descuentos se presentan en una solicitud separada con sus importes anteriores y propuestos. La factura conserva sus importes hasta la aprobación final.']
        ] as $fr_codigo=>[$fr_nombre,$fr_ayuda]): ?>
        <label class="pv-check"><input type="radio" name="politica_origen" value="<?= $fr_codigo ?>" required <?= ($fr_politica['politica_origen'] ?? '')===$fr_codigo?'checked':'' ?>> <strong><?= $pf_escape($fr_nombre) ?></strong></label>
        <p class="pv-setting-hint"><?= $pf_escape($fr_ayuda) ?></p>
        <?php if ($fr_codigo === 'propuesta'): ?>
            <div data-pv-reenvio-option>
                <label class="pv-check">
                    <input type="checkbox" name="permitir_reenvio_original" value="1" aria-describedby="fr-reenvio-ayuda" <?= ($fr_politica['permitir_reenvio_original'] ?? false) ? 'checked' : '' ?>>
                    Permitir reenviar los importes aprobados tras una devolución
                </label>
                <p class="pv-setting-hint" id="fr-reenvio-ayuda">Aplica con la modalidad de propuesta. El reenvío exige una nueva aprobación antes de timbrar.</p>
            </div>
        <?php endif; ?>
        <?php endforeach; ?></fieldset>
        <label class="pv-check"><input type="checkbox" name="revisar_cambios" value="1" <?= ($fr_politica['revisar_cambios'] ?? true)?'checked':'' ?>> Exigir nueva revisión si cambia un dato que afecta al cobro después de una aprobación</label>
        <p class="pv-setting-hint">Incluye cliente, datos fiscales, conceptos, cantidades, precios, descuentos, impuestos, moneda, tipo de cambio y condiciones de pago. Editar correos o notas internas no cambia la aprobación del cobro. Se mantienen las restricciones de los procesos y de la política general.</p>
        <details><summary>Ejemplo de uso</summary><p>Se aprueba una factura por $1,160.00 y después se cambia una cantidad. La tarjeta de revisión muestra el cambio y el timbrado queda detenido hasta aprobar la nueva versión. Los adjuntos anteriores siguen disponibles como antecedentes; no sustituyen la evidencia mínima de la nueva revisión.</p></details>
        <button class="pf-button pf-primary">Guardar tratamiento de cambios</button>
    </form>
</section>
<?php endif; ?>
