<?php
$pf_titulo='Mis revisiones'; $pf_subtitulo='Revisa únicamente los documentos que te han asignado. Cada decisión queda en el historial.';
require __DIR__.'/_inicio.php';
$pv_bandeja=$pf_config['validacion_bandeja'] ?? [];
$pv_bandeja_estados=['en_revision'=>'En revisión','aprobada'=>'Aprobada','devuelta'=>'Devuelta para corrección','invalidada'=>'Requiere nueva revisión','exceptuada'=>'Autorizada por excepción'];
?>
<section class="pf-card pv-panel"><nav class="pf-actions" aria-label="Estado de revisiones"><a class="pf-button pf-secondary" href="<?= $pf_escape($pf_url('mis_validaciones',null,['estado'=>'en_revision'])) ?>">En revisión</a><a class="pf-button pf-secondary" href="<?= $pf_escape($pf_url('mis_validaciones',null,['estado'=>'todos'])) ?>">Todas mis revisiones</a></nav><h2>Documentos asignados <span class="pv-badge"><?= $pf_escape($pv_bandeja['total'] ?? 0) ?></span></h2>
<?php if (empty($pv_bandeja['registros'])): ?><p>No tienes revisiones asignadas en este momento.</p><?php endif; ?>
<div class="pv-grid"><?php foreach ($pv_bandeja['registros'] ?? [] as $pv_item): $pv_sol=$pv_item['solicitud']; ?>
<article class="pv-stage"><span class="pf-eyebrow"><?= $pf_escape($pv_sol['tipo_documento'] ?? 'Documento') ?></span><h3><?= $pf_escape($pv_item['documento']['codigo'] ?? 'Solicitud '.$pv_sol['id']) ?></h3><p>Estado: <strong><?= $pf_escape($pv_bandeja_estados[$pv_sol['estado']] ?? $pv_sol['estado']) ?></strong></p>
<p><?= $pf_escape($pv_sol['proceso']['config']['nombre'] ?? $pv_sol['proceso']['nombre'] ?? '') ?></p>
<?php foreach ($pv_item['etapas'] ?? [] as $pv_e): if ($pv_e['puede_resolver'] ?? false): ?><p><strong>Te corresponde:</strong> <?= $pf_escape($pv_e['nombre'] ?? $pv_e['codigo']) ?></p><?php if ((int)($pv_e['evidencia']['faltantes'] ?? 0)>0): ?><span class="pv-badge">Faltan <?= (int)$pv_e['evidencia']['faltantes'] ?> archivos de evidencia</span><?php elseif ((int)($pv_e['evidencia']['actuales'] ?? 0)>0): ?><span class="pv-badge">Evidencia disponible · <?= (int)$pv_e['evidencia']['actuales'] ?> archivos</span><?php endif; ?><?php endif; endforeach; ?>
<a class="pf-button pf-primary" href="<?= $pf_escape($pf_url('consulta_validacion',(int)$pv_sol['id'])) ?>">Abrir revisión</a></article><?php endforeach; ?></div></section></section>
