<?php $pf_linea = is_array($pf_linea) ? $pf_linea : []; $pf_line_prefix = 'partidas['.$pf_index.']'; ?>
<article class="pf-line" data-pf-line>
    <div class="pf-line-heading"><h3>Concepto <span data-pf-line-number><?= is_int($pf_index) ? $pf_index+1 : '' ?></span></h3><button class="pf-button pf-danger" type="button" data-pf-remove-line hidden>Quitar concepto</button></div>
    <div class="pf-grid">
        <div class="pf-field pf-full"><label for="pf-producto-<?= $pf_escape($pf_index) ?>">Producto o servicio *</label><?php $pf_select('com_producto', $pf_line_prefix.'[com_producto_id]', 'pf-producto-'.$pf_index, $pf_linea['com_producto_id'] ?? ''); ?></div>
        <div class="pf-field pf-full"><label for="pf-descripcion-<?= $pf_escape($pf_index) ?>">Descripción que verá el cliente *</label><textarea id="pf-descripcion-<?= $pf_escape($pf_index) ?>" name="<?= $pf_escape($pf_line_prefix) ?>[descripcion]" rows="2" maxlength="4000" data-pf-description required placeholder="Selecciona un producto o escribe la descripción del concepto"><?= $pf_escape($pf_linea['descripcion'] ?? '') ?></textarea></div>
        <div class="pf-line-meta pf-full"><span><strong>Unidad:</strong> <span data-pf-unit><?= $pf_escape($pf_linea['unidad'] ?? 'Se obtiene del producto') ?></span></span><span><strong>Clave SAT:</strong> <span data-pf-sat><?= $pf_escape($pf_linea['clave_sat'] ?? 'Se obtiene del producto') ?></span></span></div>
        <div class="pf-field"><label for="pf-objeto-<?= $pf_escape($pf_index) ?>">Objeto de impuesto *</label><?php $pf_select('cat_sat_obj_imp', $pf_line_prefix.'[cat_sat_obj_imp_id]', 'pf-objeto-'.$pf_index, $pf_linea['cat_sat_obj_imp_id'] ?? ''); ?></div>
        <div class="pf-field"><label for="pf-impuestos-<?= $pf_escape($pf_index) ?>">Configuración de impuestos *</label><?php $pf_select('cat_sat_conf_imps', $pf_line_prefix.'[cat_sat_conf_imps_id]', 'pf-impuestos-'.$pf_index, $pf_linea['cat_sat_conf_imps_id'] ?? ''); ?></div>
        <div class="pf-grid pf-three pf-full">
            <div class="pf-field"><label for="pf-cantidad-<?= $pf_escape($pf_index) ?>">Cantidad *</label><input id="pf-cantidad-<?= $pf_escape($pf_index) ?>" name="<?= $pf_escape($pf_line_prefix) ?>[cantidad]" type="text" inputmode="decimal" step="0.0001" pattern="[0-9]+(?:\.[0-9]{1,4})?" maxlength="24" required value="<?= $pf_escape($pf_decimal($pf_linea['cantidad'] ?? '1')) ?>" data-pf-quantity></div>
            <div class="pf-field"><label for="pf-precio-<?= $pf_escape($pf_index) ?>">Precio unitario *</label><input id="pf-precio-<?= $pf_escape($pf_index) ?>" name="<?= $pf_escape($pf_line_prefix) ?>[valor_unitario]" type="text" inputmode="decimal" step="0.0001" pattern="[0-9]+(?:\.[0-9]{1,4})?" maxlength="24" required value="<?= $pf_escape($pf_decimal($pf_linea['valor_unitario'] ?? '0',true)) ?>" data-pf-price></div>
            <div class="pf-field"><label for="pf-descuento-<?= $pf_escape($pf_index) ?>">Descuento del concepto</label><input id="pf-descuento-<?= $pf_escape($pf_index) ?>" name="<?= $pf_escape($pf_line_prefix) ?>[descuento]" type="text" inputmode="decimal" pattern="[0-9]+(?:\.[0-9]{1,6})?" maxlength="24" value="<?= $pf_escape($pf_linea['descuento'] ?? '0') ?>" data-pf-discount></div>
        </div>
        <p class="pf-help pf-full">Cantidad y precio unitario admiten hasta 4 decimales. Los importes monetarios se calculan con 2 decimales.</p>
        <div class="pf-field pf-full"><label for="pf-predial-<?= $pf_escape($pf_index) ?>">Cuenta predial <span class="pf-optional">(cuando corresponda)</span></label><input id="pf-predial-<?= $pf_escape($pf_index) ?>" name="<?= $pf_escape($pf_line_prefix) ?>[cuenta_predial]" maxlength="150" value="<?= $pf_escape($pf_linea['cuenta_predial'] ?? '') ?>"></div>
    </div>
    <details class="pf-disclosure pf-line-taxes"><summary>Personalizar impuestos del concepto</summary><div class="pf-disclosure-body">
        <p class="pf-help">La configuración del producto aplica por defecto. Activa una sustitución solo si necesitas definir los impuestos de este concepto.</p>
        <?php foreach (['traslados'=>'Traslados','retenciones'=>'Retenciones'] as $pf_clase=>$pf_clase_label): $pf_manual=array_key_exists($pf_clase.'_manuales', $pf_linea) ? $pf_linea[$pf_clase.'_manuales'] === true : array_key_exists($pf_clase, $pf_linea); ?>
        <div data-pf-tax-group="<?= $pf_clase ?>"><label class="pf-check"><input type="checkbox" name="<?= $pf_escape($pf_line_prefix) ?>[_manual_<?= $pf_clase ?>]" value="1" data-pf-tax-manual <?= $pf_manual ? 'checked' : '' ?>> Definir <?= strtolower($pf_clase_label) ?> de este concepto</label>
            <div data-pf-tax-rows><?php if ($pf_manual): ?><?php foreach (array_values($pf_linea[$pf_clase] ?? []) as $pf_tax_index=>$pf_impuesto): ?><?php require __DIR__.'/_impuesto.php'; ?><?php endforeach; ?><?php endif; ?></div>
            <button class="pf-button pf-secondary" type="button" data-pf-add-tax hidden>＋ Agregar <?= strtolower($pf_clase_label) ?></button>
            <small class="pf-help" data-pf-tax-help><?= $pf_manual ? 'Sustitución activa. Sin filas significa que no se aplican impuestos de este tipo.' : 'Se aplicará la configuración de impuestos seleccionada.' ?></small>
        </div>
        <?php endforeach; ?>
    </div></details>
</article>
