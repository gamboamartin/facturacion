/* Entrada nativa del módulo; los filtros comparten el mismo coordinador. */
$(document).ready(function () {
    if (typeof window.fcIniciarFiltrosDocumentos === 'function') window.fcIniciarFiltrosDocumentos();
});
