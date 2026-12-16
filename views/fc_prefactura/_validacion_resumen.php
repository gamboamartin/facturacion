<?php
$pv_resumen = $pf_config['validacion_resumen'] ?? [];
if (!($pv_resumen['habilitado'] ?? false)) { return; }
$pv_detalle = $pv_resumen['solicitud'] ?? null;
$pv_etapas_carga = $pf_config['etapas_carga'] ?? [];
$pv_consulta_expediente = $pv_detalle && $pf_permite('consulta_validacion')
    && ($pf_permite('procesos_validacion') || !empty($pv_detalle['permisos']['consultar']));
?>
<section class="pf-card pv-panel" aria-labelledby="pv-resumen"><div class="pv-heading"><div><span class="pf-eyebrow">REVISIÓN Y AUTORIZACIÓN</span><h2 id="pv-resumen">Validación del documento</h2></div>
<?php if ($pv_consulta_expediente): ?><a class="pf-button pf-secondary" href="<?= $pf_escape($pf_url('consulta_validacion',(int)$pv_detalle['solicitud']['id'])) ?>">Ver revisión e historial</a><?php endif; ?></div>
<p><?= ($pf_registro['estado'] ?? '') === 'facturada' ? 'Se revisará la factura vinculada en su estado actual. La prefactura histórica se conserva.' : 'La revisión utiliza la última versión guardada de la prefactura. Guarda tus cambios antes de enviarla.' ?></p>
<?php if (!empty($pv_resumen['orientacion']['mensaje'])): ?><div class="pf-notice" role="status"><strong><?= $pf_escape($pv_resumen['orientacion']['mensaje']) ?></strong><p><?= $pf_escape($pv_resumen['orientacion']['detalle'] ?? '') ?></p></div><?php endif; ?>
<p><strong>Estado:</strong> <?= $pf_escape($pf_estados_validacion[$pv_detalle['solicitud']['estado'] ?? ''] ?? 'Sin solicitud de revisión') ?></p>
<?php foreach ($pv_detalle['etapas'] ?? [] as $pv_etapa): ?><span class="pv-badge"><?= $pf_escape($pv_etapa['nombre'] ?? $pv_etapa['codigo'] ?? '') ?> · <?= $pf_escape($pf_estados_validacion[$pv_etapa['estado'] ?? ''] ?? (($pv_etapa['estado'] ?? '')==='bloqueada'?'Espera otra etapa':'Pendiente')) ?></span><?php endforeach; ?>
<?php if ($pv_detalle && $pf_permite('consulta_validacion')):
    $pv_adjuntos=[];
    foreach ($pv_detalle['etapas'] ?? [] as $pv_e) {
        $pv_tipos_adjuntos=array_column($pv_e['evidencia']['documentos'] ?? [],'nombre','codigo');
        foreach ($pv_e['evidencia']['archivos'] ?? [] as $pv_a) {
            $pv_etiqueta=$pv_e['nombre'] ?? $pv_e['codigo'];
            $pv_tipo_adjunto=$pv_tipos_adjuntos[$pv_a['documento_codigo'] ?? ''] ?? null;
            if ($pv_tipo_adjunto!==null) { $pv_etiqueta.=' · '.$pv_tipo_adjunto; }
            $pv_adjuntos[]=['etapa'=>$pv_etiqueta,'archivo'=>$pv_a];
        }
    }
?>
<div class="pv-evidence-compact" id="pv-adjuntos"><div class="pv-heading"><h3>Adjuntos de la revisión <span class="pv-badge"><?= count($pv_adjuntos) ?></span></h3>
<?php if ($pv_consulta_expediente): ?><a class="pf-button pf-secondary" href="<?= $pf_escape($pf_url('consulta_validacion',(int)$pv_detalle['solicitud']['id'])) ?>#pv-review-stages">Ver evidencias y decisiones</a><?php endif; ?></div>
<?php if (!$pv_adjuntos): ?><p>Esta solicitud todavía no tiene archivos adjuntos.</p><?php else: ?><ul><?php foreach ($pv_adjuntos as $pv_adjunto): ?>
<li><?php $pv_nombre_archivo = $pf_escape($pv_adjunto['archivo']['nombre'] ?? 'Archivo adjunto'); ?>
    <?php if ($pv_consulta_expediente): ?><a href="<?= $pf_escape($pf_url('consulta_validacion',(int)$pv_detalle['solicitud']['id'],['evidencia_id'=>(int)$pv_adjunto['archivo']['id']])) ?>"><?= $pv_nombre_archivo ?></a><?php else: ?><span><?= $pv_nombre_archivo ?></span><?php endif; ?>
    <small><?= $pf_escape($pv_adjunto['etapa']) ?></small>
</li><?php endforeach; ?></ul><?php endif; ?></div>
<?php endif; ?>
<?php $pv_solicitud_factura = ($pf_registro['estado'] ?? '') === 'facturada'
    && !empty($pf_config['revision_factura_habilitada']) && (int)($pf_registro['fc_factura_id'] ?? 0) > 0; ?>
<?php if ($pf_permite('enviar_validacion') && $pv_solicitud_factura): ?>
<a class="pf-button pf-primary" href="<?= $pf_escape($pf_url('enviar_validacion',$pf_id,['factura_id'=>(int)$pf_registro['fc_factura_id']])) ?>">Revisar factura vinculada y solicitar revisión</a>
<p>Comprueba los cambios guardados y explica el motivo desde el formulario de la factura. La prefactura original se conserva.</p>
<?php elseif ($pf_permite('enviar_validacion') && ($pf_registro['estado'] ?? '') !== 'anulada' && (($pf_registro['estado'] ?? '') === 'facturada' || !in_array($pv_detalle['solicitud']['estado'] ?? '', ['en_revision','aprobada','exceptuada'], true))): ?>
<?php if ($pv_etapas_carga): ?>
<link rel="stylesheet" href="css/documentos/evidencia-envio.css?v=1">
<script defer src="js/documentos/evidencia-envio.js?v=1"></script>
<?php endif; ?>
<form method="post" action="<?= $pf_escape($pf_url('enviar_validacion',$pf_id)) ?>" <?= $pv_etapas_carga ? 'enctype="multipart/form-data"' : '' ?> data-pv-submit data-pv-confirm="¿Enviar la última versión guardada a revisión?">
<input type="hidden" name="csrf" value="<?= $pf_csrf ?>"><input type="hidden" name="revision" value="<?= $pf_escape($pf_registro['revision']) ?>">
<?php
$ev_etapas = $pv_etapas_carga;
$ev_tipo = 'prefactura';
$ev_carga = $pf_config['evidencia_carga'] ?? [];
require __DIR__.'/../../templates/documentos/evidencia_envio.php';
?>
<button class="pf-button pf-primary">Enviar a revisión</button><small>Una modificación posterior invalida las aprobaciones anteriores. No se timbra desde esta acción.</small></form><?php endif; ?></section>
