<?php
$pf_titulo='Mis revisiones'; $pf_subtitulo='Consulta los documentos que te asignaron y el paso pendiente en cada etapa.';
require __DIR__.'/_inicio.php';
$pv_bandeja=$pf_config['validacion_bandeja'] ?? [];
$pv_bandeja_estados=['en_revision'=>'En revisión','aprobada'=>'Aprobada','devuelta'=>'Devuelta para corrección','invalidada'=>'Requiere nueva revisión','exceptuada'=>'Autorizada por excepción'];
?>
<section class="pf-card pv-panel">
    <div class="pv-heading pv-inbox-heading">
        <h2>Documentos asignados <span class="pv-badge"><?= $pf_escape($pv_bandeja['total'] ?? 0) ?></span></h2>
        <nav class="pf-actions" aria-label="Estado de revisiones">
            <a class="pf-button pf-secondary" href="<?= $pf_escape($pf_url('mis_validaciones',null,['estado'=>'en_revision'])) ?>">En revisión</a>
            <a class="pf-button pf-secondary" href="<?= $pf_escape($pf_url('mis_validaciones',null,['estado'=>'todos'])) ?>">Todas mis revisiones</a>
        </nav>
    </div>
    <?php if (empty($pv_bandeja['registros'])): ?>
        <div class="pv-empty"><h3>No hay documentos en esta vista</h3><p>Puedes consultar las solicitudes anteriores en «Todas mis revisiones».</p></div>
    <?php endif; ?>
    <div class="pv-grid">
        <?php foreach ($pv_bandeja['registros'] ?? [] as $pv_item):
            $pv_sol=$pv_item['solicitud'];
            $pv_tipo=match(true) {
                !empty($pv_item['correccion_fiscal']) => 'Corrección fiscal',
                ($pv_sol['tipo_documento'] ?? '')==='factura' => 'Factura',
                default => 'Prefactura'
            };
            $pv_folio=$pv_item['documento']['codigo'] ?? 'Solicitud '.$pv_sol['id'];
            $pv_url=$pf_url('consulta_validacion',(int)$pv_sol['id']);
            $pv_siguiente=null;
            foreach ($pv_item['etapas'] ?? [] as $pv_etapa) {
                if ($pv_etapa['puede_resolver'] ?? false) {
                    $pv_siguiente=$pv_etapa;
                    break;
                }
            }
            $pv_faltan=(int)($pv_siguiente['evidencia']['faltantes'] ?? 0);
            $pv_por_documento=!empty($pv_siguiente['evidencia']['documentos']);
            $pv_descripcion=match(true) {
                $pv_por_documento && $pv_faltan===1 => 'Falta 1 documento obligatorio para aprobar',
                $pv_por_documento && $pv_faltan>1 => 'Faltan '.$pv_faltan.' documentos obligatorios para aprobar',
                $pv_faltan===1 => 'Falta 1 archivo para aprobar',
                $pv_faltan>1 => 'Faltan '.$pv_faltan.' archivos para aprobar',
                isset($pv_siguiente['evidencia']['minimo']) => 'Puedes revisar el expediente y decidir',
                default => ''
            };
            $pv_accion=$pv_faltan>0 && ($pv_siguiente['evidencia']['puede_adjuntar'] ?? false) ? 'Completar evidencias' : 'Abrir revisión';
            if ($pv_accion==='Completar evidencias') {
                $pv_url.='#pv-evidencia-'.rawurlencode($pv_siguiente['codigo']);
            }
        ?>
        <article class="pv-stage pv-inbox-card">
            <div class="pv-heading">
                <span class="pf-eyebrow"><?= $pf_escape($pv_tipo) ?></span>
                <span class="pv-badge pv-state-<?= $pf_escape($pv_sol['estado']) ?>"><?= $pf_escape($pv_bandeja_estados[$pv_sol['estado']] ?? $pv_sol['estado']) ?></span>
            </div>
            <h3><?= $pf_escape($pv_folio) ?></h3>
            <p><?= $pf_escape($pv_sol['proceso']['config']['nombre'] ?? $pv_sol['proceso']['nombre'] ?? '') ?></p>
            <?php if ($pv_siguiente): ?>
                <div class="pv-inbox-step<?= $pv_faltan>0?' pv-inbox-step-needed':'' ?>">
                    <strong><?= $pf_escape($pv_siguiente['nombre'] ?? $pv_siguiente['codigo']) ?></strong>
                    <?php if ($pv_descripcion!==''): ?><span><?= $pf_escape($pv_descripcion) ?></span><?php endif; ?>
                </div>
            <?php endif; ?>
            <a class="pf-button pf-primary" aria-label="<?= $pf_escape($pv_accion.' · '.$pv_folio) ?>" href="<?= $pf_escape($pv_url) ?>">
                <?= $pv_accion ?> <span aria-hidden="true">→</span>
            </a>
        </article>
        <?php endforeach; ?>
    </div>
</section>
</section>
