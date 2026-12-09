/* Presentación del listado nativo: conserva consultas, filtros, orden y paginación. */
(function () {
    'use strict';
    function iniciarListado() {
        const root = document.getElementById('fc-invoice-list');
        const table = root ? root.querySelector('table.datatable') : null;
        if (!table) return;
        const seccion = root.dataset.fcDocumentSection || 'fc_factura';
        const singular = root.dataset.fcDocumentSingular || 'factura';
        const plural = root.dataset.fcDocumentPlural || 'facturas';
        const nuevo = root.dataset.fcDocumentNew || 'Nueva factura';
        const status = root.querySelector('#fc-list-table-status');
        const filterCount = root.querySelector('#fc-list-filter-count');
        const retry = root.querySelector('#fc-list-retry');
        const filters = root.querySelectorAll('.filtros-avanzados input');
        function filtrosCapturados() {
            const count = Array.from(filters).filter(function (input) { return input.value.trim() !== ''; }).length;
            if (filterCount) filterCount.textContent = count ? count + (count === 1 ? ' criterio capturado' : ' criterios capturados') : 'Sin criterios capturados';
        }
        function mensaje(texto, error) {
            if (!status) return;
            status.textContent = texto;
            status.classList.toggle('fc-list-table-error', Boolean(error));
            if (retry) retry.hidden = !error;
        }
        function api() {
            return window.jQuery && window.jQuery.fn.dataTable && window.jQuery.fn.dataTable.isDataTable(table)
                ? window.jQuery(table).DataTable() : null;
        }
        function actualizar() {
            filtrosCapturados();
            if (table.dataset.fcListError === '1') { mensaje('No se pudo actualizar la lista. Intenta aplicar los filtros nuevamente.', true); return; }
            const dt = api();
            if (!dt) return;
            const info = dt.page.info();
            const total = info ? info.recordsDisplay : null;
            if (typeof total === 'number' && Number.isFinite(total)) mensaje(total + ' ' + (total === 1 ? singular : plural), false);
            else mensaje('Consulta de facturas', false);
            root.querySelectorAll('.dataTables_filter input').forEach(function (input) {
                input.setAttribute('aria-label', 'Buscar en el listado de ' + plural);
                input.setAttribute('placeholder', 'Buscar en la lista…');
            });
            root.querySelectorAll('.dataTables_length select').forEach(function (select) { select.setAttribute('aria-label', 'Comprobantes por página'); });
            // Reutiliza la región común: una tabla necesita un solo desplazamiento y foco.
            if (table.parentElement.classList.contains('iv-list-region')) {
                table.parentElement.classList.add('fc-list-scroll-region');
            }
            // El contenedor original también recibe controles DataTables. Desplaza solo la tabla.
            if (!table.parentElement.classList.contains('fc-list-scroll-region')) {
                const scroll = document.createElement('div');
                scroll.className = 'fc-list-scroll-region';
                scroll.setAttribute('tabindex', '0');
                scroll.setAttribute('role', 'region');
                scroll.setAttribute('aria-label', 'Tabla de comprobantes. Desplaza horizontalmente para ver todas las columnas.');
                table.before(scroll);
                scroll.appendChild(table);
                // Responsive measured the previous container. Recalculate once,
                // after the new scroll region has its final layout, without drawing.
                window.requestAnimationFrame(function () {
                    if (!table.isConnected) return;
                    if (dt.columns && typeof dt.columns.adjust === 'function') dt.columns.adjust();
                    if (dt.responsive && typeof dt.responsive.recalc === 'function') dt.responsive.recalc();
                });
            }
        }
        root.querySelectorAll('.fc-list-header-actions a[href]').forEach(function (link) {
            try {
                const url = new URL(link.href, window.location.href);
                if (url.searchParams.get('seccion') !== seccion) return;
                if (url.searchParams.get('accion') === 'alta') { link.textContent = '＋ ' + nuevo; link.classList.add('fc-list-new-invoice'); }
                if (url.searchParams.get('accion') === 'lista') link.classList.add('fc-list-current-link');
            } catch (_) { /* Un enlace personalizado conserva su presentación original. */ }
        });
        filters.forEach(function (input) { input.addEventListener('input', filtrosCapturados); input.addEventListener('change', filtrosCapturados); });
        if (retry) retry.addEventListener('click', function () { document.dispatchEvent(new CustomEvent('fc:list-retry')); });
        const clear = root.querySelector('#limpiar');
        if (clear) clear.addEventListener('click', function () { window.setTimeout(filtrosCapturados, 0); });
        document.addEventListener('fc:list-error', function (event) {
            mensaje(event.detail && event.detail.message ? event.detail.message : 'No se pudo actualizar la lista. Inténtalo nuevamente.', true);
            filtrosCapturados();
        });
        root.addEventListener('click', function (event) {
            const link = event.target.closest('a[data-fc-action][aria-disabled="true"]');
            if (link) { event.preventDefault(); event.stopImmediatePropagation(); }
        }, true);
        if (window.jQuery) {
            window.jQuery(table).on('draw.dt.fcList init.dt.fcList', actualizar)
                .on('preXhr.dt.fcList', function () { mensaje('Consultando comprobantes…', false); })
                .on('xhr.dt.fcList', function () { window.setTimeout(actualizar, 0); });
        }
        actualizar();
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', iniciarListado);
    else iniciarListado();
})();
