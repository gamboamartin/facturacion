<?php
$pf_correccion_estado = $pf_correccion['estado'];
$pf_factura_id = $pf_correccion['factura_id'];
$pf_factura_url = $controlador->url_factura_vinculada($pf_factura_id);
?>
<section class="pf-card">
    <h2>Revisión de la corrección</h2>
    <?php if (is_array($pf_correccion_estado)): ?>
        <p>Solicitud #<?= $pf_escape($pf_correccion_estado['id']) ?> · <?= $pf_escape($pf_estados_validacion[$pf_correccion_estado['estado']]) ?></p>
        <?php if ($pf_correccion_estado['observacion_devolucion'] !== ''): ?>
            <p><strong>Motivo de devolución</strong> <?= $pf_escape($pf_correccion_estado['observacion_devolucion']) ?></p>
        <?php endif; ?>
        <?php if ($pf_correccion_estado['puede_consultar']): ?>
            <a class="pf-button pf-secondary" href="<?= $pf_escape($pf_url('consulta_validacion', $pf_correccion_estado['id'])) ?>">Ver expediente de revisión</a>
        <?php endif; ?>
    <?php endif; ?>
    <?php if (($pf_correccion_estado['estado'] ?? null) === 'en_revision'): ?>
        <p>La factura queda bloqueada para cancelación mientras el revisor comprueba los respaldos.</p>
    <?php else: ?>
        <?php if (($pf_correccion_estado['estado'] ?? null) === 'aprobada'): ?>
            <p>La revisión autoriza el motivo y el UUID sustituto registrados. Si cambian, solicita una nueva revisión.</p>
        <?php endif; ?>
        <form method="post" data-pv-submit data-pv-correccion action="<?= $pf_escape($pf_url('enviar_validacion', $pf_correccion['prefactura']['id'])) ?>">
            <input type="hidden" name="csrf" value="<?= $pf_csrf ?>">
            <input type="hidden" name="op" value="enviar_correccion">
            <input type="hidden" name="factura_id" value="<?= $pf_escape($pf_factura_id) ?>">
            <input type="hidden" name="revision_prefactura" value="<?= $pf_escape($pf_correccion['prefactura']['revision']) ?>">
            <div class="pf-grid">
                <label class="pf-field">Motivo SAT
                    <select name="motivo_cancelacion_id" required>
                        <option value="">Selecciona un motivo</option>
                        <?php foreach ($pf_correccion['motivos'] as $pf_motivo): ?>
                            <option value="<?= $pf_escape($pf_motivo['id']) ?>" data-sat-codigo="<?= $pf_escape($pf_motivo['codigo']) ?>" <?= (int)$pf_motivo['id'] === ($pf_correccion_estado['motivo_id'] ?? 0) ? 'selected' : '' ?>><?= $pf_escape($pf_motivo['codigo'].' · '.$pf_motivo['descripcion']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="pf-field" data-pv-correccion-uuid>UUID sustituto <small>Requerido únicamente para el motivo 01</small>
                    <input type="text" name="uuid_sustitucion" autocomplete="off" maxlength="36" spellcheck="false"
                        value="<?= $pf_escape($pf_correccion_estado['uuid_sustitucion'] ?? '') ?>">
                </label>
                <label class="pf-field pf-full">Justificación para el revisor
                    <textarea name="motivo" rows="3" maxlength="500" required></textarea>
                </label>
            </div>
            <p>El revisor adjuntará los respaldos y registrará su decisión en Facturación.</p>
            <div class="pf-actions">
                <button class="pf-button pf-primary" type="submit">Enviar a revisión</button>
                <?php if ($pf_factura_url !== ''): ?><a class="pf-button pf-secondary" href="<?= $pf_escape($pf_factura_url) ?>">Volver a la factura</a><?php endif; ?>
            </div>
        </form>
    <?php endif; ?>
</section>
