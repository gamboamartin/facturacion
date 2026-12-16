<?php
/** Panel opcional: no altera formularios ni acciones de emisión de la factura. */
$fcr_datos = method_exists($controlador, 'configuracion_revision_factura') ? $controlador->configuracion_revision_factura() : ($controlador->revision_factura_config ?? []);
$fcr = is_array($fcr_datos) ? $fcr_datos : [];
if (empty($fcr['habilitado'])) { return; }
$fcr_escape = static fn(mixed $v): string => htmlspecialchars(is_scalar($v) ? (string)$v : '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$fcr_enlaces = is_array($fcr['enlaces'] ?? null) ? $fcr['enlaces'] : [];
$fcr_estados = ['requiere_revision'=>'Requiere nueva revisión','no_disponible'=>'No se pudo comprobar','sin_revision'=>'Sin revisión','pendiente'=>'Revisión pendiente','en_revision'=>'En revisión','aprobada'=>'Aprobada','vigente'=>'Revisión vigente','devuelta'=>'Requiere corrección','invalidada'=>'Requiere nueva revisión','cambiada'=>'Requiere nueva revisión','exceptuada'=>'Autorización por excepción','sin_proceso'=>'Sin proceso aplicable','no_aplica'=>'No requiere revisión'];
$fcr_estado = is_string($fcr['estado'] ?? null) ? $fcr['estado'] : 'sin_revision';
$fcr_pos_timbrado = ($fcr['pos_timbrado'] ?? false) === true;
$fcr_cancelada = $fcr_pos_timbrado && ($fcr['cancelada'] ?? false) === true;
$fcr_correccion = $fcr_pos_timbrado && !$fcr_cancelada ? ($fcr_enlaces['correccion'] ?? '') : '';
$fcr_sin_revisor = !$fcr_pos_timbrado && ($fcr['sin_revisor'] ?? false) === true;
$fcr_archivos = is_array($fcr['evidencias'] ?? null) ? $fcr['evidencias'] : [];
$fcr_ver_evidencias = ($fcr['puede_ver_evidencias'] ?? true) === true;
// La prioridad visual sigue los permisos existentes; no determina si se puede emitir.
$fcr_puede_solicitar = !$fcr_pos_timbrado && !empty($fcr['puede_solicitar']) && !empty($fcr_enlaces['solicitar']);
$fcr_partidas_propuesta = $fcr['partidas_propuesta'] ?? [];
$fcr_puede_proponer = !$fcr_pos_timbrado && !empty($fcr['puede_proponer']) && !empty($fcr_enlaces['solicitar']) && $fcr_partidas_propuesta;
$fcr_solicitud_devuelta = (int)($fcr['solicitud_devuelta_id'] ?? 0);
$fcr_puede_reenviar = !$fcr_pos_timbrado && !empty($fcr['puede_reenviar_original']) && $fcr_solicitud_devuelta > 0 && !empty($fcr_enlaces['solicitar']);
$fcr_previsualizar_adjuntos = $fcr_puede_proponer && !empty($fcr['previsualizar_adjuntos']);
$ev_tipo = 'factura';
$ev_etapas = $fcr_pos_timbrado ? [] : ($fcr['etapas_carga'] ?? []);
$ev_carga = $fcr['evidencia_carga'] ?? [];
$fcr_propuesta = $fcr['propuesta'] ?? [];
$fcr_necesita_revision = in_array($fcr_estado, ['requiere_revision','sin_revision','devuelta','invalidada','cambiada'], true);
$fcr_accion_principal = match (true) {
    $fcr_correccion !== '' => 'correccion',
    $fcr_puede_reenviar => 'reenviar',
    $fcr_puede_solicitar && $fcr_necesita_revision => 'solicitar',
    !empty($fcr_enlaces['revisar']) && !in_array($fcr_estado, ['vigente','aprobada','no_aplica'], true) => 'revisar',
    default => 'evidencias'
};
$fcr_etiqueta_estado = match (true) {
    $fcr_cancelada => 'Cancelada',
    $fcr_pos_timbrado => 'Corrección fiscal',
    $fcr_sin_revisor => 'Pendiente de asignación',
    default => $fcr_estados[$fcr_estado] ?? $fcr_estado
};
$fcr_estado_visual = match (true) {
    $fcr_pos_timbrado => 'neutral',
    $fcr_sin_revisor => 'attention',
    in_array($fcr_estado, ['vigente','aprobada'], true) => 'ok',
    in_array($fcr_estado, ['devuelta','invalidada','cambiada','requiere_revision','no_disponible'], true) => 'attention',
    in_array($fcr_estado, ['pendiente','en_revision'], true) => 'pending',
    default => 'neutral'
};
$fcr_orientacion = is_array($fcr['orientacion'] ?? null) ? $fcr['orientacion'] : [];
$fcr_politicas = ['conservar'=>'Los cambios se revisan en la factura. La prefactura original se conserva.','coincidir'=>'La factura debe coincidir con la prefactura antes de enviarse a revisión.','adenda'=>'Los cambios del origen requieren una rectificación documentada y una nueva revisión.','propuesta'=>'Captura los ajustes por partida en una propuesta. La factura conserva sus importes hasta la aprobación final.'];
?>
<link rel="stylesheet" href="css/documentos/evidencia-visor.css?v=1">
<?php if ($ev_etapas || $fcr_previsualizar_adjuntos): ?>
<link rel="stylesheet" href="css/documentos/evidencia-envio.css?v=1">
<script defer src="js/documentos/evidencia-envio.js?v=1"></script>
<?php endif; ?>
<link rel="stylesheet" href="css/fc_factura/revision-documental.css?v=4">
<section id="fc-revision-documental" class="fcr-panel" aria-labelledby="fcr-title" data-fcr-panel>
    <header class="fcr-heading"><span class="fcr-symbol" aria-hidden="true">↗</span><div><span class="fcr-eyebrow">REVISIÓN Y RESPALDO</span><h2 id="fcr-title">Evidencias y aprobación</h2><p><?= $fcr_escape($fcr['mensaje'] ?? 'Consulta el respaldo de esta factura y el estado de su revisión.') ?></p></div><span data-fcr-status class="fcr-status fcr-status-<?= $fcr_estado_visual ?>"><?= $fcr_escape($fcr_etiqueta_estado) ?></span></header>
    <?php if (!empty($fcr_orientacion['mensaje'])): ?><div class="fcr-guidance"><strong><?= $fcr_escape($fcr_orientacion['mensaje']) ?></strong><?php if (!empty($fcr_orientacion['detalle'])): ?><p><?= $fcr_escape($fcr_orientacion['detalle']) ?></p><?php endif; ?></div><?php endif; ?>
    <?php if (!empty($fcr['avisos'])) {
        $avisos_propuesta = $fcr['avisos'];
        require __DIR__.'/../documentos/avisos_propuesta.php';
    } ?>
    <div class="fcr-actions">
        <?php if ($fcr_correccion !== ''): ?><a class="fcr-button fcr-primary" href="<?= $fcr_escape($fcr_correccion) ?>">Abrir pantalla de cancelación</a><?php endif; ?>
        <?php if ($fcr_ver_evidencias): ?><a class="fcr-button <?= $fcr_accion_principal==='evidencias' ? 'fcr-primary' : '' ?>" href="#fcr-evidencias" data-fcr-open-files>Ver evidencia <span class="fcr-count"><?= count($fcr_archivos) ?></span></a><?php endif; ?>
        <?php if (!empty($fcr_enlaces['revisar'])): ?><a class="fcr-button <?= $fcr_accion_principal==='revisar' ? 'fcr-primary' : '' ?>" href="<?= $fcr_escape($fcr_enlaces['revisar']) ?>"><?= $fcr_sin_revisor && !empty($fcr['puede_configurar']) ? 'Reasignar revisores ↗' : 'Abrir revisión ↗' ?></a><?php endif; ?>
        <?php if ($fcr_puede_reenviar): ?><button type="button" class="fcr-button fcr-primary" data-fcr-request-open="fcr-reenviar-original">Reenviar importes aprobados</button><?php endif; ?>
        <?php if ($fcr_puede_proponer): ?><button type="button" class="fcr-button <?= $fcr_puede_reenviar ? '' : 'fcr-primary' ?>" data-fcr-request-open="fcr-proponer-ajuste">Proponer ajuste</button><?php endif; ?>
        <?php if ($fcr_puede_solicitar): ?><button type="button" class="fcr-button <?= !$fcr_puede_proponer && $fcr_accion_principal==='solicitar' ? 'fcr-primary' : '' ?>" data-fcr-request-open="fcr-solicitar-revision">Solicitar revisión</button><?php endif; ?>
        <?php if (!$fcr_pos_timbrado && !empty($fcr['puede_configurar']) && !empty($fcr_enlaces['configurar'])): ?><a class="fcr-link" href="<?= $fcr_escape($fcr_enlaces['configurar']) ?>">Configurar proceso</a><?php endif; ?>
    </div>
    <p class="fcr-policy"><?php if (!$fcr_pos_timbrado): ?><?= $fcr_escape($fcr_politicas[$fcr['politica_origen'] ?? 'conservar'] ?? $fcr_politicas['conservar']) ?> <?php endif; ?>Las decisiones y sus adjuntos se conservan por revisión.</p>
    <?php if (is_array($fcr['adenda'] ?? null) && !empty($fcr['adenda'])): ?><details class="fcr-changes"><summary>Rectificación documentada registrada</summary><p><?= $fcr_escape($fcr['adenda']['motivo'] ?? '') ?></p><?php if (!empty($fcr['adenda']['fecha'])): ?><small><?= $fcr_escape($fcr['adenda']['fecha']) ?></small><?php endif; ?><p>Este registro conserva el antecedente; no sustituye la aprobación de la factura actual.</p></details><?php endif; ?>
    <?php if (!$fcr_pos_timbrado): ?><p class="fcr-unsaved" data-fcr-unsaved role="status" hidden>Hay cambios que pueden afectar el cobro. Guarda los datos y recarga la revisión antes de timbrar; solo se revisa la información guardada.</p><?php endif; ?>
    <?php if (!empty($fcr['cambios']) && is_array($fcr['cambios'])): ?><details class="fcr-changes" <?= $fcr_necesita_revision ? 'open' : '' ?>><summary>Qué cambió desde la versión revisada <span><?= count($fcr['cambios']) ?></span></summary><ul><?php foreach ($fcr['cambios'] as $fcr_cambio): ?><li><strong><?= $fcr_escape(is_array($fcr_cambio) ? ($fcr_cambio['etiqueta'] ?? $fcr_cambio['titulo'] ?? $fcr_cambio['campo'] ?? 'Datos de cobro modificados') : $fcr_cambio) ?></strong><?php if (is_array($fcr_cambio) && is_scalar($fcr_cambio['anterior'] ?? null) && is_scalar($fcr_cambio['actual'] ?? null)): ?><span class="fcr-change-values">Antes: <?= $fcr_escape($fcr_cambio['anterior']) ?> <span aria-hidden="true">→</span> Ahora: <?= $fcr_escape($fcr_cambio['actual']) ?></span><?php endif; ?></li><?php endforeach; ?></ul><p>Comprueba estos cambios y el estado de la revisión antes de continuar. La política de emisión determina los requisitos aplicables.</p></details><?php endif; ?>
    <?php if ($fcr_propuesta): ?>
    <details class="fcr-changes" open>
        <summary><?= !empty($fcr_propuesta['reenvio_de']) ? 'Reenvío de importes aprobados' : 'Propuesta de ajuste registrada' ?></summary>
        <?php $fcp_propuesta=$fcr_propuesta; $fcp_escape=$fcr_escape; require __DIR__.'/propuesta_comparacion.php'; ?>
    </details>
    <?php endif; ?>
    <?php if ($fcr_puede_reenviar): ?>
    <details id="fcr-reenviar-original" class="fcr-request" data-fcr-request>
        <summary>Enviar los mismos importes a una nueva revisión</summary>
        <form method="post" action="<?= $fcr_escape($fcr_enlaces['solicitar']) ?>" <?= $ev_etapas ? 'enctype="multipart/form-data"' : '' ?> data-fcr-submit>
            <input type="hidden" name="csrf" value="<?= $fcr_escape($fcr['csrf'] ?? '') ?>">
            <input type="hidden" name="op" value="reenviar_original">
            <input type="hidden" name="factura_id" value="<?= (int)($fcr['factura_id'] ?? 0) ?>">
            <input type="hidden" name="revision_prefactura" value="<?= (int)($fcr['revision_prefactura'] ?? 0) ?>">
            <input type="hidden" name="solicitud_devuelta_id" value="<?= $fcr_solicitud_devuelta ?>">
            <input type="hidden" name="huella_cobro" value="<?= $fcr_escape($fcr['huella_cobro'] ?? '') ?>">
            <p>Se conservarán las cantidades, precios y descuentos aprobados antes de la devolución de la solicitud <?= $fcr_solicitud_devuelta ?>. El timbrado seguirá bloqueado hasta la nueva aprobación.</p>
            <label>Motivo del reenvío
                <textarea name="motivo" minlength="20" maxlength="500" required rows="3" placeholder="Explica por qué se conservan los importes aprobados."></textarea>
            </label>
            <?php require __DIR__.'/../documentos/evidencia_envio.php'; ?>
            <button type="submit" class="fcr-button fcr-primary">Enviar a nueva revisión</button>
            <p role="status" data-fcr-submit-status></p>
        </form>
    </details>
    <?php endif; ?>
    <?php if ($fcr_puede_proponer): require __DIR__.'/propuesta_ajuste_form.php'; endif; ?>
    <?php if ($fcr_puede_solicitar): ?>
    <details id="fcr-solicitar-revision" class="fcr-request" data-fcr-request><summary>Enviar la factura actual a revisión</summary><form method="post" action="<?= $fcr_escape($fcr_enlaces['solicitar']) ?>" <?= $ev_etapas ? 'enctype="multipart/form-data"' : '' ?> data-fcr-submit>
        <input type="hidden" name="csrf" value="<?= $fcr_escape($fcr['csrf'] ?? '') ?>"><input type="hidden" name="op" value="enviar"><input type="hidden" name="factura_id" value="<?= (int)($fcr['factura_id'] ?? 0) ?>"><input type="hidden" name="revision_prefactura" value="<?= (int)($fcr['revision_prefactura'] ?? 0) ?>">
        <label>¿Qué debe revisar el responsable?<textarea name="motivo" minlength="20" maxlength="500" required rows="3" placeholder="Explica el cambio y el respaldo que debe comprobar…"></textarea></label><p>Al enviarla se conserva una copia de los datos guardados. No modifica la prefactura ni timbra la factura.</p>
        <?php require __DIR__.'/../documentos/evidencia_envio.php'; ?>
        <button type="submit" class="fcr-button fcr-primary">Enviar a revisión</button><p role="status" data-fcr-submit-status></p>
    </form></details><?php endif; ?>
    <?php if (!$fcr_pos_timbrado && !empty($fcr['puede_adenda']) && !empty($fcr_enlaces['solicitar'])): ?>
    <details class="fcr-request fcr-amendment"><summary>Registrar una rectificación documentada</summary><p>La prefactura original se conserva. Esta rectificación registra el cambio en el origen y su justificación; después será necesario solicitar y aprobar una nueva revisión de la factura.</p><form method="post" action="<?= $fcr_escape($fcr_enlaces['solicitar']) ?>" data-fcr-submit>
        <input type="hidden" name="csrf" value="<?= $fcr_escape($fcr['csrf'] ?? '') ?>"><input type="hidden" name="op" value="adenda"><input type="hidden" name="factura_id" value="<?= (int)($fcr['factura_id'] ?? 0) ?>"><input type="hidden" name="revision_prefactura" value="<?= (int)($fcr['revision_prefactura'] ?? 0) ?>">
        <label>Justificación de la rectificación<textarea name="motivo" minlength="20" maxlength="500" required rows="3" placeholder="Explica por qué debe rectificarse el origen…"></textarea></label><button type="submit" class="fcr-button">Registrar rectificación documentada</button><p role="status" data-fcr-submit-status></p>
    </form></details><?php endif; ?>
    <?php if ($fcr_ver_evidencias): ?>
    <details id="fcr-evidencias" class="fcr-files"><summary><span>Expediente de la factura <small>Archivos de origen y de cada revisión</small></span><span class="fcr-count"><?= count($fcr_archivos) ?></span></summary><div class="fcr-files-body"><p class="fcr-muted">La evidencia de la prefactura sirve de antecedente. Los mínimos de archivos de cada nueva etapa se comprueban por separado.</p>
        <?php $ev_archivos=$fcr_archivos; $ev_origen_filter=true; require __DIR__.'/../documentos/evidencia_archivos.php'; ?>
        <?php if (!empty($fcr_enlaces['expediente'])): ?><a class="fcr-link" href="<?= $fcr_escape($fcr_enlaces['expediente']) ?>">Abrir expediente completo ↗</a><?php endif; ?>
    </div></details>
    <?php else: ?><p class="fcr-policy">El expediente está reservado a los responsables de revisión.</p><?php endif; ?>
</section>
<?php if ($fcr_ver_evidencias) { require __DIR__.'/../documentos/evidencia_visor.php'; } ?>
<script defer src="js/documentos/evidencia-visor.js?v=1"></script>
<script defer src="js/fc_factura/revision-documental.js?v=3"></script>
