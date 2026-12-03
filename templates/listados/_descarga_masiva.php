<?php
/** Shared bulk-download controls. The controller supplies only authorized formats. */
$fcMasivaConfig = $controlador->descarga_masiva_config ?? [];
if (!is_array($fcMasivaConfig) || $fcMasivaConfig === []) { return; }
$fcMasivaJson = json_encode($fcMasivaConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
?>
<link rel="stylesheet" href="css/documentos/descarga-masiva.css?v=<?= (int)filemtime(dirname(__DIR__, 2) . '/css/documentos/descarga-masiva.css') ?>">
<section class="fc-bulk" data-fc-bulk hidden aria-labelledby="fc-bulk-title">
    <script type="application/json" data-fc-bulk-config><?= $fcMasivaJson ?></script>
    <header class="fc-bulk-heading"><div><h2 id="fc-bulk-title">Descarga masiva</h2><p data-bulk-compact-summary>Selecciona comprobantes y prepara un ZIP.</p></div><span class="fc-bulk-count" data-bulk-count>0 seleccionados</span><button type="button" class="iv-btn iv-btn-primary" data-bulk-start disabled>Preparar ZIP</button></header>
    <details class="fc-bulk-options" data-bulk-options><summary>Opciones <span aria-hidden="true">⌄</span></summary>
    <div class="fc-bulk-controls" data-bulk-controls>
        <fieldset><legend>1. Qué quieres descargar</legend><label class="fc-bulk-choice"><input type="radio" name="fc_bulk_scope" value="manual" checked> Los que seleccione en la tabla</label><label class="fc-bulk-choice"><input type="radio" name="fc_bulk_scope" value="filtrados"> Todos los resultados de los filtros <span data-bulk-filter-count></span></label><p class="fc-bulk-help">Seleccionar página sólo marca las filas visibles; se conservan al paginar. Hasta 1,000 comprobantes y 512 MiB de archivos por lote.</p></fieldset>
        <fieldset><legend>2. Archivos que necesitas</legend><div class="fc-bulk-formats" data-bulk-formats></div><p class="fc-bulk-help">Los formatos disponibles dependen de tus permisos.</p></fieldset>
        <div class="fc-bulk-buttons"><button type="button" class="iv-btn iv-btn-secondary" data-bulk-page>Seleccionar página</button><button type="button" class="iv-btn iv-btn-secondary" data-bulk-clear disabled>Limpiar selección</button></div>
    </div>
    </details>
    <p class="fc-bulk-message" data-bulk-message role="status" aria-live="polite"></p>
    <section class="fc-bulk-job" data-bulk-job hidden aria-labelledby="fc-bulk-job-title">
        <div class="fc-bulk-job-heading"><div><h3 id="fc-bulk-job-title">Preparación de archivos</h3><p data-bulk-summary role="status" aria-live="polite"></p></div><a class="iv-btn iv-btn-primary" data-bulk-download hidden>Descargar ZIP</a></div>
        <progress data-bulk-progress value="0" max="100" aria-label="Preparación de archivos"></progress>
        <p class="fc-bulk-help" data-bulk-continuity>Mantén esta pantalla abierta mientras se preparan los archivos. Si la cierras, vuelve aquí y pulsa «Continuar preparación».</p>
        <div class="fc-bulk-buttons"><button type="button" class="iv-btn iv-btn-secondary" data-bulk-resume hidden>Continuar preparación</button><button type="button" class="iv-btn iv-btn-secondary" data-bulk-cancel hidden>Cancelar preparación</button></div>
        <details class="fc-bulk-results"><summary>Resultados por comprobante <span data-bulk-results-count></span></summary><div class="fc-bulk-results-scroll" role="region" aria-label="Resultados de la descarga" tabindex="0"><table><thead><tr><th scope="col">Folio</th><th scope="col">Situación fiscal</th><th scope="col">Resultado</th><th scope="col">Archivos preparados</th><th scope="col">Observaciones</th></tr></thead><tbody data-bulk-results></tbody></table></div></details>
    </section>
</section>
<script src="js/documentos/descarga-masiva.js?v=<?= (int)filemtime(dirname(__DIR__, 2) . '/js/documentos/descarga-masiva.js') ?>" defer></script>
