(function () {
window.fcIniciarFiltrosDocumentos = function () {
    var tabla = document.querySelector('#fc-invoice-list table.datatable');
    if (!tabla || tabla.dataset.fcFiltersReady === '1' || !$.fn.dataTable.isDataTable(tabla)) return;
    tabla.dataset.fcFiltersReady = '1';
    var tabla_documentos = $(tabla).DataTable();
    var filtro_aplicado = false;
    var consultando = false;
    var etiqueta_filtrar = $('#filtrar').text();
    var filtros = $('.filtros-avanzados input');
    function verificar_filtros() {
        var tiene_valor = filtros.toArray().some(function (input) { return input.value.trim() !== ''; });
        $('#limpiar').prop('disabled', consultando || (!tiene_valor && !filtro_aplicado));
        $('#filtrar').prop('disabled', consultando).text(consultando ? 'Consultando…' : etiqueta_filtrar);
    }
    function terminar() { consultando = false; verificar_filtros(); }
    function consultar() {
        if (consultando) return;
        consultando = true;
        verificar_filtros();
        tabla_documentos.ajax.reload(function () { filtro_aplicado = true; terminar(); });
    }
    filtros.on('input', verificar_filtros).on('keydown', function (event) {
        if (event.key === 'Enter') { event.preventDefault(); consultar(); }
    });
    $('#filtrar').on('click', consultar);
    $('#limpiar').on('click', function () {
        if (consultando) return;
        var necesita_recarga = filtro_aplicado || filtros.toArray().some(function (input) { return input.value.trim() !== ''; });
        filtros.val('');
        filtro_aplicado = false;
        verificar_filtros();
        if (necesita_recarga) {
            consultando = true;
            verificar_filtros();
            tabla_documentos.ajax.reload(function () { filtro_aplicado = false; terminar(); });
        }
    });
    document.addEventListener('fc:list-error', terminar);
    document.addEventListener('fc:list-retry', consultar);
    $('.datatable').on('xhr.dt', function (_event, _settings, json) {
        terminar();
    });
    verificar_filtros();
};
}());
