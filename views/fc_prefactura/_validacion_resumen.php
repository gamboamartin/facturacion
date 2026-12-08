<?php
$pv_resumen = $pf_config['validacion_resumen'] ?? [];
if (!($pv_resumen['habilitado'] ?? false)) { return; }
$pv_detalle = $pv_resumen['solicitud'] ?? null;
?>
<section class="pf-card pv-panel" aria-labelledby="pv-resumen"><div class="pv-heading"><div><span class="pf-eyebrow">REVISIÓN Y AUTORIZACIÓN</span><h2 id="pv-resumen">Validación del documento</h2></div>
<?php if ($pv_detalle && $pf_permite('consulta_validacion')): ?><a class="pf-button pf-secondary" href="<?= $pf_escape($pf_url('consulta_validacion',(int)$pv_detalle['solicitud']['id'])) ?>">Ver revisión e historial</a><?php endif; ?></div>
<p><?= ($pf_registro['estado'] ?? '') === 'facturada' ? 'Se revisará la factura vinculada en su estado actual. La prefactura histórica se conserva.' : 'La revisión utiliza la última versión guardada de la prefactura. Guarda tus cambios antes de enviarla.' ?></p>
<p><strong>Estado:</strong> <?= $pf_escape($pf_estados_validacion[$pv_detalle['solicitud']['estado'] ?? ''] ?? 'Sin solicitud de revisión') ?></p>
<?php foreach ($pv_detalle['etapas'] ?? [] as $pv_etapa): ?><span class="pv-badge"><?= $pf_escape($pv_etapa['nombre'] ?? $pv_etapa['codigo'] ?? '') ?> · <?= $pf_escape($pv_etapa['estado'] ?? 'Pendiente') ?></span><?php endforeach; ?>
<?php if ($pf_permite('enviar_validacion') && ($pf_registro['estado'] ?? '') !== 'anulada' && (($pf_registro['estado'] ?? '') === 'facturada' || !in_array($pv_detalle['solicitud']['estado'] ?? '', ['en_revision','aprobada','exceptuada'], true))): ?>
<form method="post" action="<?= $pf_escape($pf_url('enviar_validacion',$pf_id)) ?>" data-pv-submit data-pv-confirm="¿Enviar la última versión guardada a revisión?">
<input type="hidden" name="csrf" value="<?= $pf_csrf ?>"><input type="hidden" name="revision" value="<?= $pf_escape($pf_registro['revision']) ?>">
<button class="pf-button pf-primary">Enviar a revisión</button><small>Una modificación posterior invalida las aprobaciones anteriores. No se timbra desde esta acción.</small></form><?php endif; ?></section>
