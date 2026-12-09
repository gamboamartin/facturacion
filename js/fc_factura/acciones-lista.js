/* Una vista accesible de las acciones ya autorizadas y entregadas por cada fila. */
(function () {
    'use strict';
    function iniciarAcciones() {
        const root = document.getElementById('fc-invoice-list');
        if (!root) return;
        const nombreDocumento = root.dataset.fcDocumentTitle || 'Factura';
        const nativeDialog = typeof HTMLDialogElement !== 'undefined' && typeof HTMLDialogElement.prototype.showModal === 'function';
        const dialog = document.createElement(nativeDialog ? 'dialog' : 'section');
        dialog.id = 'fc-list-actions-dialog';
        dialog.className = 'fc-list-actions-dialog';
        dialog.setAttribute('aria-labelledby', 'fc-list-actions-title');
        if (!nativeDialog) { dialog.hidden = true; dialog.setAttribute('role', 'region'); }
        dialog.innerHTML = '<header class="fc-list-dialog-heading"><div><span class="fc-list-eyebrow">ACCIONES DEL COMPROBANTE</span><h2 id="fc-list-actions-title">Factura</h2><p>Elige lo que necesitas hacer con este comprobante.</p></div><button type="button" class="fc-list-dialog-close" data-fc-list-close aria-label="Cerrar acciones del comprobante">×</button></header>' +
            '<div class="fc-list-dialog-search"><label for="fc-list-actions-search">Buscar una acción</label><input id="fc-list-actions-search" type="search" placeholder="Ej. descargar, correo o timbrar…" autocomplete="off"><p id="fc-list-actions-count" role="status" aria-live="polite"></p></div>' +
            '<div id="fc-list-actions-content" class="fc-list-actions-content"></div><p id="fc-list-actions-empty" class="fc-list-actions-empty" hidden>No encontramos acciones con esa búsqueda.</p>';
        root.appendChild(dialog);
        const title = dialog.querySelector('#fc-list-actions-title');
        const search = dialog.querySelector('#fc-list-actions-search');
        const content = dialog.querySelector('#fc-list-actions-content');
        const count = dialog.querySelector('#fc-list-actions-count');
        const empty = dialog.querySelector('#fc-list-actions-empty');
        const groups = [
            ['gestion', 'Trabajar con el comprobante'], ['documentos', 'Archivos y descargas'],
            ['correos', 'Correos y envío'], ['otros', 'Otras opciones'],
            ['fiscales', 'Emisión y cancelación fiscal'], ['eliminar', 'Eliminar comprobante']
        ];
        let opener = null;
        let folio = '';
        function categoria(action) {
            if (/^elimina(?:_|$)/.test(action)) return 'eliminar';
            if (/^(?:timbra|cancela)(?:_|$)/.test(action)) return 'fiscales';
            if (/descarg|export|document|adjunta|pdf|xml|zip/.test(action) && !/timbra/.test(action)) return 'documentos';
            if (/correo|envia|email/.test(action)) return 'correos';
            if (/consulta|modifica|partida|relacion|complemento|prefactura|ver_detalles/.test(action)) return 'gestion';
            return 'otros';
        }
        function normalizar(texto) { return texto.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase(); }
        function filtrar() {
            const termino = normalizar(search.value.trim());
            let visibles = 0;
            const items = content.querySelectorAll('.fc-list-action-item');
            items.forEach(function (item) {
                item.hidden = termino !== '' && normalizar(item.textContent + ' ' + item.dataset.fcSearchAction).indexOf(termino) === -1;
                if (!item.hidden) visibles++;
            });
            content.querySelectorAll('.fc-list-action-group').forEach(function (section) {
                section.hidden = !Array.from(section.querySelectorAll('.fc-list-action-item')).some(function (item) { return !item.hidden; });
            });
            empty.hidden = visibles !== 0;
            count.textContent = termino ? visibles + ' de ' + items.length + ' acciones' : items.length + (items.length === 1 ? ' acción en este comprobante' : ' acciones en este comprobante');
        }
        function devolverFoco() {
            function visible(selector) {
                return Array.from(root.querySelectorAll(selector)).find(function (node) { return node.isConnected && node.getClientRects().length; });
            }
            const original = opener && opener.isConnected && opener.getClientRects().length ? opener
                : visible('[data-fc-list-actions]') || visible('.dataTables_filter input') || visible('.fc-list-header-actions a[href]') || visible('.fc-list-scroll-region');
            if (original) original.focus();
        }
        function cerrar() { if (nativeDialog) dialog.close(); else { dialog.hidden = true; devolverFoco(); } }
        root.addEventListener('click', function (event) {
            const button = event.target.closest('[data-fc-list-actions]');
            if (!button) {
                const enlace = event.target.closest('.fc-list-row-actions a[href]');
                if (enlace) {
                    event.stopPropagation();
                    if (enlace.hasAttribute('disabled') || enlace.getAttribute('aria-disabled') === 'true' || enlace.classList.contains('disabled')) {
                        event.preventDefault();
                    }
                }
                return;
            }
            event.stopPropagation();
            const row = button.closest('.fc-list-row-actions');
            const template = row ? row.querySelector('template.fc-list-actions-source') : null;
            if (!template) return;
            event.preventDefault();
            opener = button;
            folio = row.getAttribute('data-fc-folio') || '';
            title.textContent = nombreDocumento + (folio ? ' ' + folio : '');
            content.replaceChildren();
            const authorized = Array.from(template.content.querySelectorAll('a[href][data-fc-action]'));
            groups.forEach(function (group) {
                const actions = authorized.filter(function (link) { return categoria(link.dataset.fcAction || '') === group[0]; });
                if (!actions.length) return;
                const section = document.createElement('section');
                section.className = 'fc-list-action-group' + (['fiscales', 'eliminar'].includes(group[0]) ? ' fc-list-danger-group' : '');
                section.dataset.fcActionGroup = group[0];
                const heading = document.createElement('h3');
                heading.textContent = group[1];
                const list = document.createElement('div');
                list.className = 'fc-list-action-grid';
                actions.forEach(function (source) {
                    const link = source.cloneNode(true);
                    link.classList.add('fc-list-dialog-action');
                    if (link.getAttribute('aria-disabled') === 'true') link.setAttribute('tabindex', '-1');
                    const item = document.createElement('div');
                    item.className = 'fc-list-action-item';
                    item.dataset.fcSearchAction = source.dataset.fcAction || '';
                    item.appendChild(link);
                    list.appendChild(item);
                });
                section.appendChild(heading);
                if (group[0] === 'fiscales' || group[0] === 'eliminar') {
                    const aviso = document.createElement('p');
                    aviso.className = 'fc-list-action-warning';
                    aviso.textContent = group[0] === 'fiscales'
                        ? 'Estas acciones pueden iniciar la emisión o cancelación de un comprobante fiscal. Revisa el documento y sus requisitos antes de continuar.'
                        : 'Eliminar retira el registro cuando su estado y tus permisos lo permiten. Comprueba el folio antes de continuar.';
                    section.appendChild(aviso);
                }
                section.appendChild(list);
                content.appendChild(section);
            });
            search.value = '';
            filtrar();
            if (nativeDialog) dialog.showModal();
            else { dialog.hidden = false; dialog.scrollIntoView({block: 'start'}); }
            search.focus();
        }, true);
        dialog.querySelector('[data-fc-list-close]').addEventListener('click', cerrar);
        if (nativeDialog) dialog.addEventListener('close', devolverFoco);
        search.addEventListener('input', filtrar);
        dialog.addEventListener('click', function (event) {
            const link = event.target.closest('a[data-fc-action]');
            if (!link) return;
            if (link.getAttribute('aria-disabled') === 'true') { event.preventDefault(); return; }
            if (/^elimina(?:_|$)/.test(link.dataset.fcAction || '')) {
                const factura = folio ? 'el comprobante ' + folio : 'este comprobante';
                if (!window.confirm('¿Quieres eliminar ' + factura + '? Revisa que sea el comprobante correcto antes de continuar.')) event.preventDefault();
            }
        });
        dialog.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') { event.preventDefault(); event.stopPropagation(); cerrar(); }
            if (nativeDialog && event.key === 'Tab') {
                const nodes = Array.from(dialog.querySelectorAll('button, input, a[href], [tabindex]')).filter(function (node) { return !node.disabled && node.tabIndex >= 0 && node.getClientRects().length; });
                const first = nodes[0];
                const last = nodes[nodes.length - 1];
                if (first && event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
                else if (last && !event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
            }
        }, true);
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', iniciarAcciones);
    else iniciarAcciones();
})();
