<?php $pf_tax_prefix=$pf_line_prefix.'['.$pf_clase.']['.$pf_tax_index.']'; ?>
<div class="pf-tax-row" data-pf-tax-row>
    <?php foreach (['cat_sat_tipo_impuesto'=>['Impuesto','impuesto'],'cat_sat_tipo_factor'=>['Tipo de factor','tipo'],'cat_sat_factor'=>['Tasa o cuota','factor']] as $pf_tabla=>[$pf_label,$pf_suffix]): $pf_input='pf-tax-'.$pf_index.'-'.$pf_clase.'-'.$pf_tax_index.'-'.$pf_suffix; ?>
    <div class="pf-field"><label for="<?= $pf_escape($pf_input) ?>"><?= $pf_label ?></label><?php $pf_select($pf_tabla,$pf_tax_prefix.'['.$pf_tabla.'_id]',$pf_input,$pf_impuesto[$pf_tabla.'_id'] ?? ''); ?></div>
    <?php endforeach; ?>
    <button class="pf-button pf-danger" type="button" data-pf-remove-tax hidden>Quitar impuesto</button>
</div>
