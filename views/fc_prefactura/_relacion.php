<?php
$pf_relation_prefix='relaciones['.$pf_relation_index.']';
$pf_relation_selected=$pf_texto($pf_relacion['fc_factura_id'] ?? '');
$pf_relation_found=false;
foreach ($pf_catalogos['fc_factura'] ?? [] as $pf_relation_item) {
    if ($pf_texto($pf_relation_item['id'] ?? '') === $pf_relation_selected) { $pf_relation_found=true; break; }
}
$pf_relation_saved = !$pf_relation_found && preg_match('/^[1-9][0-9]*$/D',$pf_relation_selected) === 1
    && $pf_texto($pf_relacion['folio'] ?? '') !== '';
?>
<div class="pf-relation-row" data-pf-relation>
    <div class="pf-field"><label for="pf-relacion-<?= $pf_escape($pf_relation_index) ?>">Tipo de relación fiscal</label><?php $pf_select('cat_sat_tipo_relacion',$pf_relation_prefix.'[cat_sat_tipo_relacion_id]','pf-relacion-'.$pf_relation_index,$pf_relacion['cat_sat_tipo_relacion_id'] ?? '',false); ?></div>
    <div class="pf-field"><label for="pf-relacion-factura-<?= $pf_escape($pf_relation_index) ?>">Factura relacionada</label>
        <select id="pf-relacion-factura-<?= $pf_escape($pf_relation_index) ?>" name="<?= $pf_escape($pf_relation_prefix) ?>[fc_factura_id]" data-pf-select="fc_factura">
            <option value="">Selecciona una opción</option>
            <?php foreach ($pf_catalogos['fc_factura'] ?? [] as $pf_relation_item): ?><option value="<?= $pf_escape($pf_relation_item['id'] ?? '') ?>" <?= $pf_relation_selected === $pf_texto($pf_relation_item['id'] ?? '') ? 'selected' : '' ?>><?= $pf_escape(trim($pf_texto($pf_relation_item['codigo'] ?? '').' '.$pf_texto($pf_relation_item['descripcion'] ?? ''))) ?></option><?php endforeach; ?>
            <?php if ($pf_relation_saved): ?><option value="<?= $pf_escape($pf_relation_selected) ?>" selected data-pf-guardada="1" data-pf-empresa="<?= $pf_escape($pf_registro['snapshot']['emisor']['id'] ?? '') ?>" data-pf-sucursal="<?= $pf_escape($pf_cabecera['com_sucursal_id'] ?? '') ?>"><?= $pf_escape(trim($pf_texto($pf_relacion['folio']).' · '.$pf_texto($pf_relacion['uuid'] ?? '')).' (relación guardada)') ?></option><?php endif; ?>
        </select>
    </div>
    <button class="pf-button pf-danger" type="button" data-pf-remove-relation hidden>Quitar relación</button>
</div>
