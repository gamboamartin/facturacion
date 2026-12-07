<?php
$pf_edita = $pf_modo === 'modifica';
$pf_accion = $pf_edita ? 'modifica_bd' : 'alta_bd';
$pf_form_id = $pf_edita ? $pf_id : null;
$pf_select = static function (string $tabla, string $nombre, string $id, mixed $valor, bool $requerido = true, string $placeholder = 'Selecciona una opción') use ($pf_catalogos, $pf_escape, $pf_texto): void { ?>
    <select id="<?= $pf_escape($id) ?>" name="<?= $pf_escape($nombre) ?>" <?= $requerido ? 'required' : '' ?> data-pf-select="<?= $pf_escape($tabla) ?>">
        <option value=""><?= $pf_escape($placeholder) ?></option>
        <?php foreach ($pf_catalogos[$tabla] ?? [] as $item): ?>
            <option value="<?= $pf_escape($item['id'] ?? '') ?>" <?= $pf_texto($valor) === $pf_texto($item['id'] ?? '') ? 'selected' : '' ?>><?= $pf_escape(trim($pf_texto($item['codigo'] ?? '').' '.$pf_texto($item['descripcion'] ?? ''))) ?></option>
        <?php endforeach; ?>
    </select>
<?php };
$pf_partidas = is_array($pf_registro['partidas'] ?? null) ? array_values($pf_registro['partidas']) : [];

?>
<ol class="pf-steps" aria-label="Preparación de la prefactura"><li aria-current="step"><span>1</span> Captura los datos</li><li><span>2</span> Revisa tu prefactura</li><li><span>3</span> Crea o vincula la factura</li></ol>
<form method="post" action="<?= $pf_escape($pf_url($pf_accion, $pf_form_id)) ?>" id="prefactura-form" data-pf-form>
    <input type="hidden" name="csrf" value="<?= $pf_csrf ?>">
    <input type="hidden" name="pf_partidas_esperadas" value="<?= count($pf_partidas) ?>" data-pf-expected-count>
    <?php if ($pf_edita): ?><input type="hidden" name="revision" value="<?= $pf_escape($pf_registro['revision'] ?? '') ?>"><?php endif; ?>
    <div class="pf-editor-layout"><div class="pf-editor-main">
    <section class="pf-card" aria-labelledby="pf-participantes"><div class="pf-section-heading"><div><span class="pf-eyebrow">01 · DATOS GENERALES</span><h2 id="pf-participantes">Emisor y cliente</h2><p>Los campos con * son obligatorios. La prefactura tiene su propia identificación; aún no consume un folio de factura.</p></div></div>
        <div class="pf-grid">
            <div class="pf-field pf-full"><label for="pf-csd">Empresa que facturará *</label><?php $pf_select('fc_csd', 'cabecera[fc_csd_id]', 'pf-csd', $pf_cabecera['fc_csd_id'] ?? ''); ?></div>
            <div class="pf-field pf-full"><label for="pf-cliente">Cliente y sucursal *</label><?php $pf_select('com_sucursal', 'cabecera[com_sucursal_id]', 'pf-cliente', $pf_cabecera['com_sucursal_id'] ?? ''); ?></div>
            <div class="pf-field"><label for="pf-fecha">Fecha prevista *</label><input id="pf-fecha" type="date" name="cabecera[fecha]" required value="<?= $pf_escape(substr($pf_texto($pf_cabecera['fecha'] ?? date('Y-m-d')),0,10)) ?>"><small>La fecha de la factura se confirma al crearla.</small></div>
            <div class="pf-field"><label for="pf-tipo-comprobante">Tipo de comprobante *</label><?php $pf_select('cat_sat_tipo_de_comprobante', 'cabecera[cat_sat_tipo_de_comprobante_id]', 'pf-tipo-comprobante', $pf_cabecera['cat_sat_tipo_de_comprobante_id'] ?? ''); ?></div>
            <div class="pf-field"><label for="pf-domicilio">Domicilio de expedición *</label><?php $pf_select('dp_calle_pertenece', 'cabecera[dp_calle_pertenece_id]', 'pf-domicilio', $pf_cabecera['dp_calle_pertenece_id'] ?? ''); ?></div>
            <div class="pf-field"><label for="pf-regimen">Régimen fiscal del emisor *</label><?php $pf_select('cat_sat_regimen_fiscal', 'cabecera[cat_sat_regimen_fiscal_id]', 'pf-regimen', $pf_cabecera['cat_sat_regimen_fiscal_id'] ?? ''); ?></div>
        </div>
    </section>
    <section class="pf-card" aria-labelledby="pf-pago"><div class="pf-section-heading"><div><span class="pf-eyebrow">02 · PAGO Y DATOS FISCALES</span><h2 id="pf-pago">¿Cómo se pagará?</h2><p>Confirma los datos antes de convertir la prefactura.</p></div></div>
        <div class="pf-grid">
            <?php foreach (['cat_sat_metodo_pago'=>['Método de pago','pf-metodo'],'cat_sat_forma_pago'=>['Forma de pago','pf-forma'],'cat_sat_moneda'=>['Moneda','pf-moneda'],'com_tipo_cambio'=>['Tipo de cambio','pf-cambio']] as $tabla=>[$label,$input]): ?>
            <div class="pf-field"><label for="<?= $input ?>"><?= $label ?> *</label><?php $pf_select($tabla,'cabecera['.$tabla.'_id]',$input,$pf_cabecera[$tabla.'_id'] ?? ''); ?></div><?php endforeach; ?>
            <div class="pf-field pf-full"><label for="pf-uso">Uso del CFDI *</label><?php $pf_select('cat_sat_uso_cfdi','cabecera[cat_sat_uso_cfdi_id]','pf-uso',$pf_cabecera['cat_sat_uso_cfdi_id'] ?? ''); ?></div>
            <div class="pf-field"><label for="pf-exportacion">Exportación *</label><select name="cabecera[exportacion]" id="pf-exportacion" required><?php foreach (['01'=>'01 · No aplica','02'=>'02 · Definitiva','03'=>'03 · Temporal','04'=>'04 · Definitiva con clave distinta a A1'] as $key=>$label): ?><option value="<?= $key ?>" <?= ($pf_cabecera['exportacion'] ?? '01') === $key ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select></div>
            <div class="pf-field pf-full"><label for="pf-observaciones">Observaciones</label><textarea id="pf-observaciones" name="cabecera[observaciones]" rows="3" maxlength="4000" placeholder="Información que debe aparecer en el documento"><?= $pf_escape($pf_cabecera['observaciones'] ?? '') ?></textarea></div>
        </div>
        <details class="pf-disclosure" <?= !empty($pf_cabecera['global_periodicidad']) ? 'open' : '' ?>><summary>Información global · público en general</summary><div class="pf-disclosure-body"><p class="pf-help">Completa el periodo real cuando corresponda. Estos datos no se inventan ni se completan automáticamente.</p><div class="pf-grid pf-three">
            <div class="pf-field"><label for="pf-periodicidad">Periodicidad</label><select id="pf-periodicidad" name="cabecera[global_periodicidad]"><option value="">Sin información global</option><?php foreach (['01'=>'Diaria','02'=>'Semanal','03'=>'Quincenal','04'=>'Mensual','05'=>'Bimestral'] as $key=>$label): ?><option value="<?= $key ?>" <?= ($pf_cabecera['global_periodicidad'] ?? '') === $key ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select></div>
            <div class="pf-field"><label for="pf-meses">Mes o bimestre</label><select id="pf-meses" name="cabecera[global_meses]"><option value="">Selecciona el periodo</option><?php foreach (['01'=>'Enero','02'=>'Febrero','03'=>'Marzo','04'=>'Abril','05'=>'Mayo','06'=>'Junio','07'=>'Julio','08'=>'Agosto','09'=>'Septiembre','10'=>'Octubre','11'=>'Noviembre','12'=>'Diciembre','13'=>'Enero–Febrero','14'=>'Marzo–Abril','15'=>'Mayo–Junio','16'=>'Julio–Agosto','17'=>'Septiembre–Octubre','18'=>'Noviembre–Diciembre'] as $key=>$label): ?><option value="<?= $key ?>" <?= ($pf_cabecera['global_meses'] ?? '') === $key ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select></div>
            <div class="pf-field"><label for="pf-anio">Año de las operaciones</label><input id="pf-anio" name="cabecera[global_anio]" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" placeholder="AAAA" value="<?= $pf_escape($pf_cabecera['global_anio'] ?? '') ?>"></div>
        </div></div></details>
    </section>
    <section class="pf-card" aria-labelledby="pf-conceptos"><div class="pf-section-heading"><div><span class="pf-eyebrow">03 · PRODUCTOS Y SERVICIOS</span><h2 id="pf-conceptos">Conceptos de la prefactura</h2><p>Selecciona un producto. Puedes adaptar la descripción, cantidad y precio para este documento.</p></div><button class="pf-button pf-secondary" type="button" data-pf-add-line hidden>＋ Agregar concepto</button></div>
        <p class="pf-help" data-pf-empty<?= $pf_partidas ? ' hidden' : '' ?>>Aún no hay conceptos. Puedes guardar los datos generales ahora y completar los productos después.</p>
        <noscript><p class="pf-notice">Activa JavaScript para agregar conceptos, destinatarios y relaciones. Puedes guardar los datos generales sin conceptos.</p></noscript>
        <div id="pf-lines" data-pf-lines><?php foreach ($pf_partidas as $pf_index=>$pf_linea): ?><?php require __DIR__.'/_partida.php'; ?><?php endforeach; ?></div>
        <p class="pf-help">Los impuestos y el total definitivo se calculan en el servidor al guardar.</p>
    </section>
    <details class="pf-card pf-disclosure" <?= !empty($pf_registro['correos']) ? 'open' : '' ?>><summary><span><strong>Destinatarios y observaciones de envío</strong><small>Prepara los correos que usará la factura; aquí no se envía ningún mensaje.</small></span></summary><div class="pf-disclosure-body">
        <div data-pf-emails><?php foreach (array_values($pf_registro['correos'] ?? []) as $pf_email_index=>$pf_email): ?><div class="pf-repeat-row" data-pf-email><div class="pf-field"><label for="pf-email-<?= $pf_email_index ?>">Correo destinatario</label><input id="pf-email-<?= $pf_email_index ?>" type="email" name="correos[]" maxlength="254" value="<?= $pf_escape($pf_email) ?>"></div><button class="pf-button pf-danger" type="button" data-pf-remove-email hidden aria-label="Quitar correo">Quitar</button></div><?php endforeach; ?></div>
        <button class="pf-button pf-secondary" type="button" data-pf-add-email hidden>＋ Agregar correo</button>
    </div></details>
    <details class="pf-card pf-disclosure" <?= !empty($pf_registro['relaciones']) ? 'open' : '' ?>><summary><span><strong>Comprobantes relacionados</strong><small>Relaciones fiscales del futuro CFDI; son distintas al vínculo entre prefactura y factura.</small></span></summary><div class="pf-disclosure-body">
        <p class="pf-help">Selecciona el tipo de relación y la factura correspondiente. La compatibilidad se verifica al guardar.</p>
        <div data-pf-relations><?php foreach (array_values($pf_registro['relaciones'] ?? []) as $pf_relation_index=>$pf_relacion): ?><?php require __DIR__.'/_relacion.php'; ?><?php endforeach; ?></div>
        <button class="pf-button pf-secondary" type="button" data-pf-add-relation hidden>＋ Agregar relación fiscal</button>
    </div></details>
    </div>
    <aside class="pf-editor-aside"><section class="pf-card pf-save-card" aria-labelledby="pf-resumen"><span class="pf-eyebrow">TU DOCUMENTO</span><h2 id="pf-resumen"><?= $pf_edita ? $pf_escape($pf_registro['codigo'] ?? 'Prefactura') : 'Nueva prefactura' ?></h2><p>Guarda para revisar los datos y el desglose de impuestos.</p>
        <dl class="pf-summary"><div><dt>Conceptos</dt><dd data-pf-count><?= count($pf_partidas) ?></dd></div><div><dt>Importe antes de impuestos</dt><dd data-pf-estimate>—</dd></div></dl>
        <p class="pf-help">El importe mostrado durante la captura es orientativo. No incluye impuestos.</p>
        <?php if ($pf_permite($pf_accion)): ?><button class="pf-button pf-primary pf-wide" type="submit" data-pf-save>Guardar y revisar <span aria-hidden="true">→</span></button><?php endif; ?>
        <?php if ($pf_edita && $pf_permite('consulta')): ?><a class="pf-button pf-secondary pf-wide" href="<?= $pf_escape($pf_url('consulta', $pf_id, ['factura_q'=>$pf_config['factura_q'] ?? ''])) ?>">Ver versión guardada</a><?php endif; ?>
        <p class="pf-save-status" data-pf-save-status role="status" aria-live="polite"></p>
        <p class="pf-commercial">Guardar no crea ni timbra una factura.</p>
    </section></aside>
    </div>
    <input type="hidden" name="pf_form_completo" value="1">
</form>
<template id="pf-line-template"><?php $pf_index='__INDEX__'; $pf_linea=[]; require __DIR__.'/_partida.php'; ?></template>
<template id="pf-email-template"><div class="pf-repeat-row" data-pf-email><div class="pf-field"><label for="pf-email-__INDEX__">Correo destinatario</label><input id="pf-email-__INDEX__" type="email" name="correos[]" maxlength="254" placeholder="correo@ejemplo.com"></div><button class="pf-button pf-danger" type="button" data-pf-remove-email aria-label="Quitar correo">Quitar</button></div></template>
<template id="pf-relation-template"><?php $pf_relation_index='__INDEX__'; $pf_relacion=[]; require __DIR__.'/_relacion.php'; ?></template>
<script type="application/json" id="pf-catalogos"><?= json_encode($pf_catalogos, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
<script src="js/fc_prefactura/prefactura.js?v=1" defer></script>
