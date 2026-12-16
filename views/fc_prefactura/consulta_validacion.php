<?php
$pf_titulo='Revisar documento'; $pf_subtitulo='Comprueba esta versión del documento antes de registrar tu decisión.';
require __DIR__.'/_inicio.php';
?>
<link rel="stylesheet" href="css/documentos/evidencia-visor.css?v=1">
<script defer src="js/documentos/evidencia-visor.js?v=1"></script>
<?php
$pv_detalle=$pf_config['validacion_detalle'] ?? [];
$pv_captura_obsoleta=($pf_config['factura_revision_estado']['requiere_revision'] ?? false) === true;
$pv_estado_labels=['en_revision'=>'En revisión','pendiente'=>'Pendiente','bloqueada'=>'Espera otra etapa','aprobada'=>'Aprobada','devuelta'=>'Devuelta para corrección','invalidada'=>'Requiere nueva revisión','exceptuada'=>'Autorizada por excepción'];
$pv_decisiones=['aprobar'=>'Aprobación registrada','devolver'=>'Devuelto para corrección'];
$pv_eventos=['enviada'=>'Documento enviado a revisión','decision'=>'Decisión registrada','evidencias_adjuntas'=>'Evidencia adjuntada','evidencia_retirada'=>'Adjunto retirado','exceptuada'=>'Excepción autorizada','invalidada_por_cambio'=>'Revisión invalidada por cambios','vinculo_requiere_revision'=>'La factura vinculada requiere revisión','vinculo_aprobado'=>'Factura vinculada con revisión vigente','sustituida'=>'Solicitud sustituida por una nueva revisión','factura_propuesta_enviada'=>'Propuesta de ajuste enviada','factura_propuesta_aplicada'=>'Propuesta de ajuste aplicada','factura_reenvio_original_enviado'=>'Importes aprobados reenviados a revisión','factura_reenvio_original_aprobado'=>'Reenvío de importes aprobados autorizado'];
$pv_eventos['propuesta_sin_revisor']='Propuesta recibida pendiente de asignación';
$pv_eventos['responsables_reasignados']='Revisores reasignados';
$pv_eventos['correccion_fiscal_enviada']='Corrección fiscal enviada a revisión';
$pv_bytes=static fn(mixed $n):string => (int)$n>=1048576 ? number_format((int)$n/1048576,1).' MB' : number_format((int)$n/1024,1).' KB';
if ($pv_detalle): $pv_sol=$pv_detalle['solicitud']; $pv_propuesta=$pv_detalle['propuesta'] ?? []; $pv_id=(int)$pv_sol['id'];
$pv_correccion=$pv_detalle['correccion_fiscal'] ?? [];
$pv_reenvio_original=!empty($pv_propuesta['reenvio_de']);
$pv_todas_etapas=$pv_detalle['etapas'] ?? [];
$pv_sin_revisor=($pv_detalle['sin_revisor'] ?? false) === true && $pv_sol['estado']==='en_revision';
$pv_etapa_por_asignar=array_key_first(array_filter($pv_todas_etapas,static fn(array $etapa):bool=>isset($etapa['reasignacion'])));
$pv_puede_reasignar=$pv_sin_revisor && !$pv_captura_obsoleta && $pf_permite('procesos_validacion') && $pv_etapa_por_asignar!==null;
$pv_carga=$pf_config['evidencia_carga'] ?? [];
$pv_almacen=($pv_carga['almacen_disponible'] ?? true) === true;
$pv_limite_archivo=(int)($pv_carga['archivo_bytes'] ?? 20971520);
$pv_limite_envio=(int)($pv_carga['lote_bytes'] ?? 52428800);
$pv_archivos_envio=(int)($pv_carga['archivos_por_envio'] ?? 20);
$pv_limite_visible=static function (int $bytes): string {
    $unidad=$bytes>=1048576 ? 1048576 : ($bytes>=1024 ? 1024 : 1);
    $sufijo=$unidad===1048576 ? 'MB' : ($unidad===1024 ? 'KB' : 'B');
    return (floor($bytes/$unidad*10)/10).' '.$sufijo;
};
$pv_aprobadas=count(array_filter($pv_todas_etapas,static fn(array $etapa):bool=>($etapa['estado'] ?? '')==='aprobada'));
$pv_mis_pendientes=[];
foreach ($pv_todas_etapas as $pv_indice=>$pv_etapa_accion) {
    if (($pv_detalle['permisos']['resolver'] ?? false) && ($pv_etapa_accion['puede_resolver'] ?? false) && $pf_permite('validar_prefactura')) {
        $pv_mis_pendientes[$pv_indice]=$pv_etapa_accion;
    }
}
$pv_etapa_siguiente=$pv_mis_pendientes ? reset($pv_mis_pendientes) : null;
$pv_etapa_siguiente_id=$pv_mis_pendientes ? array_key_first($pv_mis_pendientes) : null;
$pv_paso_faltantes=(int)($pv_etapa_siguiente['evidencia']['faltantes'] ?? 0);
$pv_paso_texto=match(true) {
    $pv_puede_reasignar && $pv_correccion => 'Reasigna revisores a las etapas pendientes. La cancelación requiere una aprobación vigente.',
    $pv_puede_reasignar => 'Reasigna revisores a las etapas pendientes. El timbrado seguirá bloqueado hasta la aprobación.',
    !$pv_etapa_siguiente && $pv_sin_revisor && $pv_correccion => 'La corrección espera la asignación de revisores. La cancelación requiere una aprobación vigente.',
    !$pv_etapa_siguiente && $pv_sin_revisor => 'La propuesta quedó guardada. El timbrado seguirá bloqueado hasta que se asignen los revisores y se complete la aprobación.',
    !$pv_etapa_siguiente => 'Consulta las evidencias y las decisiones registradas en cada etapa.',
    $pv_captura_obsoleta => 'Esta versión requiere una nueva revisión. Si debe corregirse, puedes devolverla con un motivo.',
    $pv_paso_faltantes>0 && !$pv_almacen => 'Falta evidencia y la carga no está disponible. Puedes devolver la revisión con un motivo.',
    $pv_paso_faltantes>0 && !empty($pv_etapa_siguiente['evidencia']['documentos']) =>
        'Consulta cuáles documentos obligatorios faltan y adjúntalos antes de aprobar tu etapa.',
    $pv_paso_faltantes>0 => $pv_paso_faltantes===1
        ? 'Falta 1 archivo para aprobar tu etapa. Revisa las indicaciones antes de adjuntarlo.'
        : 'Faltan '.$pv_paso_faltantes.' archivos para aprobar tu etapa. Revisa las indicaciones antes de adjuntarlos.',
    default => 'Comprueba la copia y las evidencias de tu etapa para aprobar o devolver.'
};
$pv_modo=$pv_sol['proceso']['config']['modo'] ?? $pv_sol['proceso']['modo'] ?? '';
$pv_modo_texto=['informativa'=>'Revisión informativa: este proceso registra decisiones. También se aplica la política general de emisión.','bloquear_timbrado'=>'La aprobación es necesaria antes de timbrar.','bloquear_creacion'=>'La aprobación es necesaria antes de crear la factura.'];
$pv_aviso_propuesta = match ($pv_sol['estado']) {
    'aprobada' => $pv_reenvio_original ? 'La nueva aprobación confirmó los importes que ya tenía la factura.' : 'La aprobación aplicó los importes de esta propuesta.',
    'devuelta' => $pv_reenvio_original ? 'El reenvío fue devuelto para corrección.' : 'La propuesta fue devuelta para corrección.',
    'invalidada' => 'Esta versión de la propuesta requiere una nueva revisión.',
    default => $pv_reenvio_original ? 'Los importes aprobados se conservan durante la revisión.' : 'Los importes propuestos se aplican al completar la aprobación.'
};
$pv_titulo_propuesta=$pv_reenvio_original ? 'Reenvío de importes aprobados' : 'Propuesta de ajuste por partida';
$pv_titulo_revision=match(true) {
    (bool)$pv_correccion => 'Revisión de corrección fiscal',
    (bool)$pv_propuesta => $pv_reenvio_original ? 'Reenvío de importes aprobados' : 'Revisión de propuesta de ajuste',
    ($pv_sol['tipo_documento'] ?? '')==='factura' => 'Revisión de la factura actual vinculada',
    default => 'Revisión de prefactura'
};
$pv_explicacion_revision=$pv_propuesta
    ? $pv_aviso_propuesta
    : 'La validación corresponde exclusivamente a esta copia. Cambios posteriores requieren una revisión nueva.';
if ($pv_correccion) {
    $pv_explicacion_revision='Revisa el motivo de cancelación, los UUID y la documentación. La cancelación se realiza después de la aprobación.';
}
?>
<?php if ($pv_captura_obsoleta): ?><div class="ev-review-outdated" role="alert" data-fcr-outdated><strong>Esta captura requiere una nueva revisión</strong><p>La factura cambió después de esta captura o requiere actualizar su respaldo. No apruebes esta versión: solicita una nueva revisión.</p><?php if (!empty($pf_config['factura_revision_estado']['mensaje'])): ?><p><?= $pf_escape($pf_config['factura_revision_estado']['mensaje']) ?></p><?php endif; ?></div><?php endif; ?>
<div class="pf-notice"><strong><?= $pf_escape($pv_titulo_revision) ?></strong><p>Solicitud <?= $pf_escape($pv_id) ?> · Estado <?= $pf_escape($pv_sin_revisor ? 'Pendiente de asignación' : ($pv_estado_labels[$pv_sol['estado']] ?? $pv_sol['estado'])) ?> · Revisión <?= $pf_escape($pv_sol['revision']) ?></p><p><?= $pf_escape($pv_explicacion_revision) ?></p></div>
<section class="pv-review-overview" aria-labelledby="pv-next-title">
    <div>
        <span class="pf-eyebrow">TU SIGUIENTE PASO</span>
        <h2 id="pv-next-title"><?= $pv_puede_reasignar ? 'Reasigna los revisores' : ($pv_etapa_siguiente ? 'Tu etapa: '.$pf_escape($pv_etapa_siguiente['nombre'] ?? $pv_etapa_siguiente['codigo']) : ($pv_sin_revisor ? ($pv_correccion?'La corrección espera asignación':'La propuesta espera asignación') : 'Consulta el avance de la revisión')) ?></h2>
        <p><?= $pf_escape($pv_paso_texto) ?></p>
        <?php if ($pv_puede_reasignar): ?><a class="pf-button pf-primary" href="#pv-review-reasignar-<?= (int)$pv_etapa_por_asignar ?>">Ir a la reasignación</a><?php endif; ?>
        <?php if ($pv_etapa_siguiente): ?><a class="pf-button <?= $pv_puede_reasignar?'pf-secondary':'pf-primary' ?>" href="#pv-stage-review-<?= (int)$pv_etapa_siguiente_id ?>">Ir a mi etapa</a><?php endif; ?>
    </div>
    <div class="pv-review-progress"><strong><?= $pv_aprobadas ?> <span>/ <?= count($pv_todas_etapas) ?></span></strong><span>etapas aprobadas</span><progress value="<?= $pv_aprobadas ?>" max="<?= max(1,count($pv_todas_etapas)) ?>" aria-label="Etapas aprobadas"><?= $pv_aprobadas ?> de <?= count($pv_todas_etapas) ?></progress><small><?= count($pv_mis_pendientes) ?> <?= count($pv_mis_pendientes)===1?'disponible':'disponibles' ?> para ti</small></div>
</section>
<?php if ($pv_correccion && in_array($pv_sol['estado'], ['en_revision','devuelta'], true)): ?><p class="pv-mode-note">La cancelación requiere una aprobación vigente.</p>
<?php elseif ($pv_propuesta && in_array($pv_sol['estado'], ['en_revision','devuelta'], true)): ?><p class="pv-mode-note">El timbrado requiere una nueva aprobación.</p>
<?php elseif (!$pv_correccion && !$pv_propuesta && isset($pv_modo_texto[$pv_modo])): ?><p class="pv-mode-note"><?= $pf_escape($pv_modo_texto[$pv_modo]) ?></p><?php endif; ?>
<nav class="pv-quick-nav" aria-label="Revisar esta solicitud"><?php if ($pv_correccion): ?><a href="#pv-review-correction">Corrección fiscal</a><?php elseif ($pv_propuesta): ?><a href="#pv-review-proposal"><?= $pv_reenvio_original ? 'Reenvío de importes aprobados' : 'Propuesta de ajuste' ?></a><?php endif; ?><a href="#pv-review-document">1 · Datos del documento</a><a href="#pv-review-stages">2 · Evidencias y decisión</a><a href="#pv-review-history">Historial</a></nav>

<?php
$pv_documento_resumen=$pv_detalle['documento'] ?? [];
$pv_snapshot_resumen=$pv_documento_resumen['snapshot'] ?? [];
$pv_moneda_id=$pv_documento_resumen['cabecera']['cat_sat_moneda_id'] ?? '';
$pv_moneda_resumen=$pv_snapshot_resumen['moneda']['codigo'] ?? $pv_snapshot_resumen['cat_sat_moneda']['codigo'] ?? $pv_documento_resumen['catalogos_fiscales']['cat_sat_moneda:'.$pv_moneda_id]['codigo'] ?? 'Sin dato de moneda';
?>
<?php if ($pv_correccion): ?>
<section class="pf-card pv-panel pv-document-summary" id="pv-review-correction" aria-labelledby="pv-correction-title">
    <h2 id="pv-correction-title">Datos de la corrección fiscal</h2>
    <dl class="pv-grid pv-correction-data">
        <div><dt>Motivo de cancelación</dt><dd><?= $pf_escape(trim(($pv_correccion['motivo_codigo'] ?? '').' '.($pv_correccion['motivo_descripcion'] ?? ''))) ?></dd></div>
        <div><dt>UUID de la factura original</dt><dd><?= $pf_escape($pv_correccion['uuid_original'] ?? '') ?></dd></div>
        <?php if (!empty($pv_correccion['uuid_sustitucion'])): ?>
            <div><dt>UUID de sustitución</dt><dd><?= $pf_escape($pv_correccion['uuid_sustitucion']) ?></dd></div>
        <?php endif; ?>
    </dl>
    <?php if (!empty($pv_correccion['justificacion'])): ?>
        <div class="pv-correction-justification"><h3>Justificación de la solicitud</h3>
            <p><?= $pf_escape($pv_correccion['justificacion']) ?></p>
        </div>
    <?php endif; ?>
</section>
<?php elseif ($pv_propuesta): ?>
<section class="pf-card pv-panel pv-document-disclosure" id="pv-review-proposal" aria-labelledby="pv-proposal-title">
    <h2 id="pv-proposal-title"><?= $pf_escape($pv_titulo_propuesta) ?></h2>
    <p>Moneda de la factura <?= $pf_escape($pv_moneda_resumen) ?></p>
    <?php $fcp_propuesta=$pv_propuesta; $fcp_escape=$pf_escape; require __DIR__.'/../../templates/fc_factura/propuesta_comparacion.php'; ?>
</section>
<?php endif; ?>
<section class="pf-card pv-panel pv-document-summary" aria-label="Resumen de la copia en revisión">
    <span class="pf-eyebrow">COPIA CAPTURADA · SOLICITUD <?= $pv_id ?></span>
    <dl class="pv-summary-grid">
        <div><dt>Documento</dt><dd><?= $pf_escape($pv_documento_resumen['codigo'] ?? 'Sin folio') ?></dd></div>
        <div><dt>Cliente</dt><dd><?= $pf_escape($pv_snapshot_resumen['receptor']['nombre'] ?? 'Sin dato de cliente') ?></dd></div>
        <div><dt>Total</dt><dd><?= isset($pv_documento_resumen['totales']['total']) ? $pf_escape($pf_importe($pv_documento_resumen['totales']['total'])) : 'Sin dato de importe' ?> <small><?= $pf_escape($pv_moneda_resumen) ?></small></dd></div>
    </dl>
    <p><?= $pv_propuesta && !$pv_reenvio_original ? 'Esta copia muestra cómo quedaría la factura con el ajuste propuesto.' : 'Comprueba esta copia antes de decidir. La aprobación corresponde a los datos capturados para esta solicitud.' ?></p>
</section>
<details open class="pv-document-disclosure" id="pv-review-document"><summary>Datos del documento <small>Comprueba cliente, conceptos e importes</small></summary><?php require __DIR__.'/_validacion_documento.php'; ?></details>
<?php if (is_array($pf_config['factura_expediente'] ?? null)): ?>
<section class="pf-card pv-panel" id="pv-factura-expediente" aria-labelledby="pv-factura-expediente-title"><div class="pv-heading"><div><span class="pf-eyebrow">RESPALDO DEL DOCUMENTO</span><h2 id="pv-factura-expediente-title">Expediente de la factura</h2><p>Abre las fotos y los PDF aquí mismo. Los documentos de Word, Excel y correos se descargan para consultarlos en tu equipo.</p></div></div><p class="pv-mode-note">La evidencia de la prefactura se conserva como antecedente. No sustituye los archivos mínimos que se exigen en una nueva etapa.</p>
<?php $ev_archivos=is_array($pf_config['factura_expediente']['evidencias'] ?? null)?$pf_config['factura_expediente']['evidencias']:[]; $ev_origen_filter=true; require __DIR__.'/../../templates/documentos/evidencia_archivos.php'; ?>
</section>
<?php endif; ?>
<section class="pf-card pv-panel" id="pv-review-stages"><div class="pv-heading"><div><span class="pf-eyebrow">REVISAR · ADJUNTAR · DECIDIR</span><h2>Etapas y decisiones</h2><p>Abre los adjuntos, reúne la evidencia necesaria y registra tu decisión.</p></div></div><div class="pv-review-stages">
<?php foreach ($pv_detalle['etapas'] ?? [] as $pv_idx=>$pv_etapa):
$pv_evidencia=is_array($pv_etapa['evidencia'] ?? null)?$pv_etapa['evidencia']:[];
$pv_archivos=is_array($pv_evidencia['archivos'] ?? null)?$pv_evidencia['archivos']:[];
$pv_documentos=$pv_evidencia['documentos'] ?? [];
$pv_documentos_nombre=array_column($pv_documentos,'nombre','codigo');
$pv_requeridos=count(array_filter($pv_documentos,static fn(array $documento):bool=>!empty($documento['obligatorio'])));
$pv_minimo=max(0,(int)($pv_evidencia['minimo'] ?? 0));
$pv_actuales=max(0,(int)($pv_evidencia['actuales'] ?? count($pv_archivos)));
$pv_faltantes=max(0,(int)($pv_evidencia['faltantes'] ?? ($pv_documentos
    ? count(array_filter($pv_documentos,static fn(array $documento):bool=>!empty($documento['faltante'])))
    : $pv_minimo-$pv_actuales)));
$pv_puede_aprobar=($pv_etapa['puede_aprobar'] ?? ($pv_faltantes===0)) && $pv_faltantes===0 && !$pv_captura_obsoleta;
$pv_evidencia_id='pv-evidencia-'.$pv_etapa['codigo'];
$pv_cupo_envio=max(0,min(20-$pv_actuales,$pv_archivos_envio));
$pv_puede_gestionar=($pv_etapa['puede_resolver'] ?? false) && empty($pv_etapa['decisiones']) && $pf_permite('validar_prefactura');
$pv_puede_adjuntar=($pv_evidencia['puede_adjuntar'] ?? false) && $pv_puede_gestionar;
$pv_etapa_cerrada=in_array($pv_etapa['estado'] ?? '', ['aprobada','devuelta'],true);
$pv_reasignacion=$pv_etapa['reasignacion'] ?? null;
?>
<article id="pv-stage-review-<?= (int)$pv_idx ?>" class="pv-stage pv-review-stage <?= ($pv_etapa['puede_resolver'] ?? false)?'pv-review-stage-assigned':'' ?>"><div class="pv-heading"><span class="pv-badge pv-state-<?= $pf_escape($pv_etapa['estado'] ?? 'pendiente') ?>"><?= $pf_escape($pv_estado_labels[$pv_etapa['estado'] ?? 'pendiente'] ?? $pv_etapa['estado'] ?? 'Pendiente') ?></span><span class="pv-muted">Etapa <?= (int)$pv_idx+1 ?></span></div><h3><?= $pf_escape($pv_etapa['nombre'] ?? $pv_etapa['codigo']) ?></h3><p><?= ($pv_etapa['regla'] ?? '') === 'todos' ? 'Deben aprobar todos los responsables.' : 'Basta la aprobación de un responsable.' ?> <?= ($pv_etapa['obligatoria'] ?? false) ? 'Etapa obligatoria.' : 'Etapa informativa.' ?></p>
<?php if ($pv_etapa['dependencias'] ?? []): $pv_nombres_dependencias=[]; foreach ($pv_etapa['dependencias'] as $pv_dep) { $pv_nombre_dep=$pv_dep; foreach ($pv_todas_etapas as $pv_previa) { if (($pv_previa['codigo'] ?? '')===$pv_dep) { $pv_nombre_dep=$pv_previa['nombre'] ?? $pv_dep; break; } } $pv_nombres_dependencias[]=$pv_nombre_dep; } ?><p class="pv-dependency-note"><strong>Etapas previas:</strong> <?= $pf_escape(implode(', ',$pv_nombres_dependencias)) ?></p><?php endif; ?>
<?php if (($pv_etapa['sin_revisor'] ?? false) === true && $pv_sol['estado']==='en_revision'): ?>
    <p class="pv-evidence-status">Esta etapa necesita revisores habilitados para completar la aprobación.</p>
<?php endif; ?>
<?php if ($pv_puede_reasignar && is_array($pv_reasignacion)): ?>
    <?php $pv_cupos=(int)$pv_reasignacion['cantidad_requerida']; $pv_candidatos=$pv_reasignacion['candidatos']; ?>
    <section class="pv-stage" id="pv-review-reasignar-<?= (int)$pv_idx ?>" aria-labelledby="pv-reasignar-titulo-<?= (int)$pv_idx ?>" tabindex="-1">
        <h4 id="pv-reasignar-titulo-<?= (int)$pv_idx ?>">Reasignar revisores</h4>
        <?php if (count($pv_candidatos)<$pv_cupos): ?>
            <p>Habilita a más personas para cubrir las plazas pendientes de esta etapa.</p>
            <a class="pf-button pf-secondary" href="<?= $pf_escape($pf_url('procesos_validacion')) ?>#pv-config-revisores">Habilitar acceso a revisores</a>
        <?php else: ?>
        <p><?= $pv_cupos===1 ? 'Selecciona a una persona para cubrir la plaza pendiente.' : 'Selecciona a '.$pv_cupos.' personas distintas para cubrir las plazas pendientes.' ?> Se conservan las decisiones y evidencias registradas.</p>
        <form method="post" action="<?= $pf_escape($pf_url('procesos_validacion')) ?>" data-pv-submit>
            <input type="hidden" name="csrf" value="<?= $pf_csrf ?>">
            <input type="hidden" name="op" value="reasignar_solicitud">
            <input type="hidden" name="solicitud_id" value="<?= $pv_id ?>">
            <input type="hidden" name="revision_solicitud" value="<?= $pf_escape($pv_sol['revision']) ?>">
            <input type="hidden" name="etapa" value="<?= $pf_escape($pv_etapa['codigo']) ?>">
            <div class="pv-grid">
                <?php for ($pv_cupo=1; $pv_cupo<=$pv_cupos; ++$pv_cupo): ?>
                <?php $pv_cupo_id='pv-revisor-'.(int)$pv_idx.'-'.$pv_cupo; ?>
                <div>
                    <label for="<?= $pv_cupo_id ?>"><?= $pv_cupos===1 ? 'Revisor suplente' : 'Revisor suplente '.$pv_cupo ?></label>
                    <select id="<?= $pv_cupo_id ?>" name="responsables[]" required>
                        <option value="">Selecciona una persona</option>
                        <?php foreach ($pv_candidatos as $pv_candidato): ?>
                        <option value="<?= $pf_escape($pv_candidato['id']) ?>"><?= $pf_escape($pv_candidato['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endfor; ?>
            </div>
            <label for="pv-reasignar-motivo-<?= (int)$pv_idx ?>">Motivo de la reasignación</label>
            <textarea id="pv-reasignar-motivo-<?= (int)$pv_idx ?>" name="motivo" minlength="20" maxlength="500" rows="3" required aria-describedby="pv-reasignar-ayuda-<?= (int)$pv_idx ?>"></textarea>
            <small id="pv-reasignar-ayuda-<?= (int)$pv_idx ?>">De 20 a 500 caracteres</small>
            <button class="pf-button pf-primary">Guardar reasignación</button>
        </form>
        <?php endif; ?>
    </section>
<?php endif; ?>
<section id="<?= $pf_escape($pv_evidencia_id) ?>" class="pv-evidence-panel ev-group <?= $pv_faltantes>0 && !$pv_etapa_cerrada?'pv-evidence-needed':'' ?>" data-evidence-group tabindex="-1" aria-labelledby="<?= $pf_escape($pv_evidencia_id) ?>-titulo">
    <div class="pv-evidence-head">
        <div>
            <h4 id="<?= $pf_escape($pv_evidencia_id) ?>-titulo">Evidencias de la etapa</h4>
            <?php if ($pv_documentos): ?>
                <p><?= $pv_requeridos ? 'Adjunta y revisa cada documento obligatorio antes de aprobar.' : 'Puedes aportar cualquiera de estos documentos como respaldo.' ?></p>
            <?php else: ?>
                <p><?= $pv_minimo>0 ? 'Obligatoria para aprobar' : 'Opcional: puedes aportar archivos de respaldo.' ?></p>
            <?php endif; ?>
        </div>
        <div class="pv-evidence-meter">
            <span class="pv-evidence-count" data-pv-evidence-count>
                <strong><?= $pv_actuales ?></strong><?= !$pv_documentos && $pv_minimo>0?' de '.$pv_minimo.' requeridos':($pv_actuales===1?' archivo guardado':' archivos guardados') ?>
            </span>
            <?php if (!$pv_documentos && $pv_minimo>0): ?>
                <progress value="<?= min($pv_actuales,$pv_minimo) ?>" max="<?= $pv_minimo ?>" aria-label="Archivos guardados de los requeridos"></progress>
            <?php endif; ?>
        </div>
    </div>
    <?php if (($pf_config['evidencia_retorno'] ?? '') === $pv_etapa['codigo']): ?>
        <?php if (!empty($pf_config['error'])): ?>
            <p class="pf-notice pf-error" role="alert"><?= $pf_escape($pf_config['error']) ?></p>
        <?php elseif (!empty($pf_config['exito'])): ?>
            <p class="pf-notice pf-success" role="status"><?= $pf_escape($pf_config['exito']) ?></p>
        <?php endif; ?>
    <?php endif; ?>
    <?php if (($pv_evidencia['instrucciones'] ?? '')!==''): ?>
        <div class="pv-evidence-guide"><strong>Qué debes comprobar o adjuntar</strong>
            <p class="pv-evidence-instructions"><?= $pf_escape($pv_evidencia['instrucciones']) ?></p>
        </div>
    <?php endif; ?>
    <?php if ($pv_documentos): ?>
        <ul class="pv-document-checklist" aria-label="Documentos solicitados">
            <?php foreach ($pv_documentos as $pv_documento):
                $pv_doc_requerido=!empty($pv_documento['obligatorio']);
                $pv_doc_faltante=!empty($pv_documento['faltante']);
                $pv_doc_archivos=(int)($pv_documento['actuales'] ?? 0);
                $pv_doc_estado=match(true) {
                    $pv_doc_archivos===1 => '1 archivo adjunto',
                    $pv_doc_archivos>1 => $pv_doc_archivos.' archivos adjuntos',
                    $pv_doc_faltante => 'Pendiente de adjuntar',
                    default => 'Sin adjuntos'
                };
                ?>
                <li>
                    <div><strong><?= $pf_escape($pv_documento['nombre']) ?></strong>
                        <small><?= $pv_doc_requerido?'Obligatorio':'Opcional' ?></small>
                    </div>
                    <span class="pv-state <?= $pv_doc_archivos?'pv-state-approved':($pv_doc_faltante?'pv-state-bloqueada':'') ?>">
                        <?= $pf_escape($pv_doc_estado) ?>
                    </span>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
<?php if ($pv_archivos): ?><div class="ev-toolbar"><label>Buscar en esta etapa<input type="search" data-evidence-search placeholder="Nombre de un archivo…" autocomplete="off"></label><p data-evidence-results role="status" aria-live="polite"><?= count($pv_archivos) ?> archivos</p></div><?php endif; ?>
<?php if ($pv_faltantes>0 && !$pv_etapa_cerrada): ?>
    <p class="pv-evidence-status" role="status">
        Falta<?= $pv_faltantes===1?'':'n' ?> <?= $pv_faltantes ?>
        <?= $pv_documentos ? ($pv_faltantes===1?'documento obligatorio':'documentos obligatorios') : ($pv_faltantes===1?'archivo':'archivos') ?>
        para aprobar.
    </p>
<?php endif; ?>
<?php if (!$pv_archivos): ?><p class="pv-evidence-empty">Todavía no hay archivos adjuntos en esta etapa.</p><?php else: ?><ul class="pv-evidence-files ev-files">
<?php foreach ($pv_archivos as $pv_archivo):
$pv_file_name=is_string($pv_archivo['nombre'] ?? null)?$pv_archivo['nombre']:'Archivo adjunto';
$pv_file_mime=is_string($pv_archivo['mime'] ?? null)?$pv_archivo['mime']:'';
$pv_file_preview=in_array($pv_file_mime,['application/pdf','image/jpeg','image/png','image/webp'],true);
$pv_file_download=$pf_url('consulta_validacion',$pv_id,['evidencia_id'=>(int)$pv_archivo['id']]);
$pv_file_view=$pf_url('consulta_validacion',$pv_id,['evidencia_id'=>(int)$pv_archivo['id'],'vista_previa'=>1]);
$pv_file_origin=($pv_sol['tipo_documento'] ?? '')==='factura'?'factura':'prefactura';
$pv_file_documento=$pv_documentos_nombre[$pv_archivo['documento_codigo'] ?? ''] ?? null;
$pv_file_meta=$pv_bytes($pv_archivo['tamano'] ?? 0).' · '.($pv_etapa['nombre'] ?? $pv_etapa['codigo'])
    .' · '.($pv_archivo['fecha_alta'] ?? '').($pv_file_documento!==null?' · '.$pv_file_documento:'');
?><li class="ev-file" data-evidence-card data-evidence-source="<?= $pf_escape($pv_file_origin) ?>" data-evidence-search-text="<?= $pf_escape($pv_file_name) ?>"><div class="pv-file-icon ev-file-icon" aria-hidden="true"><?= $pf_escape(strtoupper(pathinfo($pv_file_name,PATHINFO_EXTENSION)) ?: 'DOC') ?></div><div class="pv-file-info ev-file-main"><a href="<?= $pf_escape($pv_file_download) ?>" class="pv-file-download ev-file-title"><?= $pf_escape($pv_file_name) ?></a><small class="ev-file-meta"><?= $pf_escape($pv_file_meta) ?></small><span class="ev-origin"><?= $pv_file_origin==='factura'?'Factura':'Prefactura' ?> · Revisión <?= $pv_id ?></span><div class="ev-file-actions"><?php if ($pv_file_preview): ?><a href="<?= $pf_escape($pv_file_view) ?>" target="_blank" rel="noopener noreferrer" class="ev-button ev-button-primary" data-evidence-open data-evidence-preview-url="<?= $pf_escape($pv_file_view) ?>" data-evidence-download-url="<?= $pf_escape($pv_file_download) ?>" data-evidence-name="<?= $pf_escape($pv_file_name) ?>" data-evidence-mime="<?= $pf_escape($pv_file_mime) ?>" data-evidence-meta="<?= $pf_escape($pv_file_meta) ?>">Ver evidencia</a><?php endif; ?><a class="ev-button" href="<?= $pf_escape($pv_file_download) ?>">Descargar</a></div><?php if (!$pv_file_preview): ?><p class="ev-file-hint">Descarga este formato para verlo en tu equipo.</p><?php endif; ?></div>
<?php if (($pv_archivo['puede_retirar'] ?? false) && $pf_permite('validar_prefactura')): ?><form method="post" action="<?= $pf_escape($pf_url('validar_prefactura')) ?>" data-pv-submit data-pv-confirm="¿Retirar este adjunto de la evidencia activa? La operación quedará en el historial."><input type="hidden" name="csrf" value="<?= $pf_csrf ?>"><input type="hidden" name="op" value="retirar_evidencia"><input type="hidden" name="solicitud_id" value="<?= $pv_id ?>"><input type="hidden" name="revision_solicitud" value="<?= $pf_escape($pv_sol['revision']) ?>"><input type="hidden" name="evidencia_id" value="<?= (int)$pv_archivo['id'] ?>"><input type="hidden" name="etapa" value="<?= $pf_escape($pv_etapa['codigo']) ?>"><button class="pf-button pf-secondary" aria-label="Retirar <?= $pf_escape($pv_archivo['nombre'] ?? 'adjunto') ?>">Retirar</button></form><?php endif; ?></li><?php endforeach; ?></ul><p class="ev-no-results" data-evidence-no-results hidden>No hay archivos con ese nombre en esta etapa.</p><?php endif; ?>
<?php if ($pv_puede_adjuntar && $pv_almacen && $pv_cupo_envio>0 && $pv_limite_archivo>0 && $pv_limite_envio>0): ?>
<form method="post" enctype="multipart/form-data" action="<?= $pf_escape($pf_url('validar_prefactura')) ?>" data-pv-submit data-pv-upload
    data-pv-files-available="<?= $pv_cupo_envio ?>" data-pv-file-bytes="<?= $pv_limite_archivo ?>" data-pv-batch-bytes="<?= $pv_limite_envio ?>">
<input type="hidden" name="csrf" value="<?= $pf_csrf ?>"><input type="hidden" name="op" value="adjuntar_evidencias"><input type="hidden" name="solicitud_id" value="<?= $pv_id ?>"><input type="hidden" name="revision_solicitud" value="<?= $pf_escape($pv_sol['revision']) ?>"><input type="hidden" name="etapa" value="<?= $pf_escape($pv_etapa['codigo']) ?>">
<?php if ($pv_documentos): ?>
    <label>Tipo de documento
        <select name="documento_codigo" required aria-describedby="<?= $pf_escape($pv_evidencia_id) ?>-tipo-ayuda">
            <?php if (count($pv_documentos)>1): ?><option value="">Selecciona el tipo de documento</option><?php endif; ?>
            <?php foreach ($pv_documentos as $pv_documento): ?>
                <option value="<?= $pf_escape($pv_documento['codigo']) ?>"><?= $pf_escape($pv_documento['nombre']) ?> · <?= !empty($pv_documento['obligatorio'])?'Obligatorio':'Opcional' ?></option>
            <?php endforeach; ?>
        </select>
        <small id="<?= $pf_escape($pv_evidencia_id) ?>-tipo-ayuda">Todos los archivos de este envío se guardan con el tipo que selecciones.</small>
    </label>
<?php endif; ?>
<div class="pv-dropzone" data-pv-dropzone>
    <label>Selecciona o arrastra archivos
        <input type="file" name="evidencias[]" multiple required accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx,.eml,.msg"
            aria-describedby="<?= $pf_escape($pv_evidencia_id) ?>-limites" data-pv-files>
    </label>
    <small id="<?= $pf_escape($pv_evidencia_id) ?>-limites">
        Fotos, PDF, Word, Excel y correos. Hasta <?= $pf_escape($pv_limite_visible($pv_limite_archivo)) ?> por archivo y
        <?= $pf_escape($pv_limite_visible($pv_limite_envio)) ?> por envío (<?= $pv_cupo_envio ?> <?= $pv_cupo_envio===1?'archivo':'archivos' ?>).
    </small>
</div>
<ul class="pv-evidence-files pv-files-selected" data-pv-selected-files></ul>
<div class="pv-upload-footer">
    <p class="pv-upload-status" data-pv-upload-status role="status">Selecciona uno o varios archivos para adjuntar.</p>
    <button class="pf-button pf-primary" data-pv-upload-button>Adjuntar archivos</button>
</div>
</form>
<?php elseif ($pv_puede_gestionar && $pv_actuales>=20): ?>
    <p class="pv-evidence-status">La etapa ya tiene el máximo de 20 archivos. Retira un archivo si necesitas reemplazarlo.</p>
<?php elseif ($pv_puede_gestionar && (!$pv_almacen || $pv_archivos_envio<1 || $pv_limite_archivo<1 || $pv_limite_envio<1)): ?>
    <p class="pv-evidence-status">La carga de archivos no está disponible. Contacta a la persona administradora.</p>
<?php elseif ($pv_archivos && ($pv_etapa['decisiones'] ?? [])): ?>
    <small>Los archivos de una etapa con decisión registrada quedan protegidos.</small>
<?php endif; ?></section>
<?php foreach ($pv_etapa['decisiones'] ?? [] as $pv_dec): ?><blockquote><?= $pf_escape($pv_decisiones[$pv_dec['decision'] ?? ''] ?? $pv_dec['decision'] ?? '') ?> · <?= $pf_escape($pv_dec['usuario_nombre'] ?? $pv_dec['usuario_id'] ?? '') ?><p><?= $pf_escape($pv_dec['observacion'] ?? $pv_dec['observaciones'] ?? '') ?></p></blockquote><?php endforeach; ?>
<?php if (($pv_detalle['permisos']['resolver'] ?? false) && ($pv_etapa['puede_resolver'] ?? false) && $pf_permite('validar_prefactura')): ?>
<form class="pv-decision-panel" method="post" action="<?= $pf_escape($pf_url('validar_prefactura')) ?>" data-pv-submit data-pv-decision data-pv-confirm="¿Registrar esta decisión para la versión que acabas de revisar?">
<input type="hidden" name="csrf" value="<?= $pf_csrf ?>"><input type="hidden" name="solicitud_id" value="<?= $pf_escape($pv_id) ?>"><input type="hidden" name="revision_solicitud" value="<?= $pf_escape($pv_sol['revision']) ?>"><input type="hidden" name="etapa" value="<?= $pf_escape($pv_etapa['codigo']) ?>">
<div class="pv-heading"><div><span class="pf-eyebrow">REGISTRA TU REVISIÓN</span><h4>¿El documento puede continuar?</h4><p>La decisión se guardará para esta etapa y esta versión del documento.</p></div></div><label>Tu decisión<select name="decision" required><option value="">Selecciona una decisión</option><option value="aprobar" <?= !$pv_puede_aprobar?'disabled':'' ?>>Aprobar esta etapa<?= !$pv_puede_aprobar?($pv_captura_obsoleta?' · requiere nueva revisión':' · falta evidencia'):'' ?></option><option value="devolver">Devolver para corrección</option></select></label><label>Observaciones<textarea name="observaciones" maxlength="500" rows="3" placeholder="Explica qué debe corregirse si devuelves el documento."></textarea></label><small>Para devolver, es obligatorio indicar el motivo.</small><p class="pv-decision-help" data-pv-decision-help aria-live="polite">Selecciona una decisión para continuar.</p><button class="pf-button pf-primary" data-pv-decision-button>Registrar decisión</button></form><?php endif; ?></article><?php endforeach; ?></div></section>
<?php if (($pv_detalle['permisos']['exceptuar'] ?? false) && $pf_permite('validacion_excepcion')): ?><details class="pf-card pv-panel"><summary>Autorizar una excepción justificada</summary><p>Esta acción queda auditada y solo está disponible si la política la permite. No representa una aprobación de los revisores.</p><form method="post" action="<?= $pf_escape($pf_url('validacion_excepcion')) ?>" data-pv-submit data-pv-confirm="¿Registrar esta excepción y su justificación en el historial?">
<input type="hidden" name="csrf" value="<?= $pf_csrf ?>"><input type="hidden" name="solicitud_id" value="<?= $pf_escape($pv_id) ?>"><input type="hidden" name="revision_solicitud" value="<?= $pf_escape($pv_sol['revision']) ?>"><label>Motivo (20 a 500 caracteres)<textarea name="motivo" minlength="20" maxlength="500" required rows="3"></textarea></label><button class="pf-button pf-secondary">Registrar excepción</button></form></details><?php endif; ?>

<details class="pf-card pv-panel pv-history-disclosure" id="pv-review-history">
    <summary>Historial de la solicitud <small>Decisiones, adjuntos y cambios registrados</small></summary>
    <ol class="pv-history">
        <?php foreach ($pv_detalle['historial'] ?? [] as $pv_evento): $pv_tipo_evento=$pv_evento['tipo'] ?? ''; ?>
        <li><strong><?= $pf_escape($pv_eventos[$pv_tipo_evento] ?? str_replace('_',' ',$pv_tipo_evento)) ?></strong> · <?= $pf_escape($pv_evento['fecha'] ?? '') ?>
            <p>Usuario <?= $pf_escape($pv_evento['usuario_nombre'] ?? $pv_evento['usuario_id'] ?? '') ?></p>
            <?php foreach ($pv_evento['datos'] ?? [] as $pv_key=>$pv_val): ?>
                <?php if ($pv_tipo_evento==='responsables_reasignados' && is_array($pv_val) && in_array($pv_key,['anteriores','actuales'],true)): ?>
                    <p><?= $pv_key==='anteriores' ? 'ID de revisores anteriores' : 'ID de revisores actuales' ?> · <?= $pf_escape(implode(', ',$pv_val)) ?></p>
                <?php elseif ($pv_tipo_evento==='propuesta_sin_revisor' && $pv_key==='etapas' && is_array($pv_val)): ?>
                    <p>Etapas pendientes de asignación · <?= $pf_escape(implode(', ',$pv_val)) ?></p>
                <?php elseif (is_scalar($pv_val)): ?>
                    <p><?= $pf_escape(str_replace('_',' ',$pv_key)) ?>: <?= $pf_escape($pv_val) ?></p>
                <?php endif; ?>
            <?php endforeach; ?>
        </li>
        <?php endforeach; ?>
    </ol>
</details>
<?php endif; ?></section>

<?php require __DIR__.'/../../templates/documentos/evidencia_visor.php'; ?>
