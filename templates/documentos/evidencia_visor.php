<?php
/** Visor compartido: las URLs de cada archivo proceden exclusivamente del controlador autorizado. */
if (!empty($ev_visor_rendered)) { return; }
$ev_visor_rendered = true;
?>
<dialog class="ev-dialog" data-evidence-dialog aria-labelledby="ev-viewer-title" aria-describedby="ev-viewer-description">
    <header class="ev-dialog-header">
        <div><span class="ev-eyebrow">EXPEDIENTE DE REVISIÓN</span><h2 id="ev-viewer-title" data-evidence-title>Evidencia</h2><p id="ev-viewer-description" data-evidence-description></p></div>
        <button type="button" class="ev-icon-button" data-evidence-close aria-label="Cerrar vista previa">✕</button>
    </header>
    <div class="ev-dialog-toolbar"><p data-evidence-position role="status" aria-live="polite"></p><div>
        <button type="button" class="ev-button" data-evidence-previous aria-label="Ver evidencia anterior">← Anterior</button>
        <button type="button" class="ev-button" data-evidence-next aria-label="Ver evidencia siguiente">Siguiente →</button>
        <a class="ev-button ev-button-primary" data-evidence-download href="#">Descargar archivo</a>
    </div></div>
    <div class="ev-preview" data-evidence-preview aria-busy="false"><p class="ev-preview-message" data-evidence-message role="status">Selecciona una evidencia para abrirla.</p></div>
    <footer class="ev-dialog-footer"><p>Consulta privada. La evidencia pertenece a la versión indicada en la revisión.</p><a data-evidence-new-tab href="#" target="_blank" rel="noopener noreferrer">Abrir en otra pestaña ↗</a></footer>
</dialog>
