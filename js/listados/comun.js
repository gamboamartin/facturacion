/* Presentación de listados: conserva motores, consultas y acciones autorizadas. */
(function () {
    'use strict';
    const scope = document.querySelector('[data-iv-listados="1"]');
    if (!scope || scope.dataset.ivListadosReady === '1') return;
    scope.dataset.ivListadosReady = '1';
    const $ = window.jQuery;
    const explicitTables = 'table.datatable,table.agents-table,table.pf-table,table.footable,table.footable-sort,table[data-iv-list-table],.rutas-tabla table,.pv-table table';
    const candidates = explicitTables + ',table.table';
    const fiscalSections = ['fc_factura', 'fc_nota_credito', 'fc_complemento_pago'];
    const section = new URL(location.href).searchParams.get('seccion');
    const action = scope.dataset.ivListadosAccion || new URL(location.href).searchParams.get('accion') || '';
    const listAction = ['lista', 'facturas', 'mis_validaciones', 'procesos_validacion', 'ejecuta_reporte'].includes(action) || /^reporte_/.test(action);
    const numericTitles = /^(total|subtotal|saldo|pagos|importe|monto|cantidad|precio|valor unitario|descuento|retenciones|traslados)$/;
    const numericFields = /_(total|sub_total|saldo|pagos|importe|monto|cantidad|precio|valor_unitario|descuento|retenciones|traslados)$/;
    const columnStyles = [
        {className: 'iv-list-number', title: numericTitles, field: numericFields},
        {className: 'iv-list-folio', title: /^(fol|folio)$/, field: /_folio$/},
        {className: 'iv-list-date', title: /^fecha(?: de (alta|pago|emision|actualizacion))?$/, field: /_(fecha|fecha_alta|fecha_pago|fecha_emision|fecha_update)$/},
        {className: 'iv-list-identifier', title: /^(rfc|uuid|folio fiscal)$/, field: /_(rfc|uuid|folio_fiscal)$/},
        {className: 'iv-list-status', title: /^(estado|estatus)$/, field: /_(estado|estatus|etapa)$/},
        {className: 'iv-list-id', title: /^id$/, field: /_id$/},
        {className: 'iv-list-client', title: /^(cliente|razon social)$/, field: /^com_cliente_razon_social$/}
    ];
    const states = new WeakMap();
    const boundTables = new WeakSet();
    let menuNumber = 0;

    function allowed(table) {
        return scope.contains(table) && !table.closest('[data-iv-listados="0"]')
            && !!table.querySelector('thead') && (table.matches(explicitTables) || listAction);
    }

    function api(table) {
        return $ && $.fn.dataTable && $.fn.dataTable.isDataTable(table) ? $(table).DataTable() : null;
    }

    function title(table) {
        const caption = table.querySelector('caption');
        return table.getAttribute('aria-label') || (caption && caption.textContent.trim()) || 'Listado de registros';
    }

    function status(table) {
        if (states.has(table)) return states.get(table);
        const box = document.createElement('div');
        box.className = 'iv-list-state';
        box.setAttribute('role', 'status');
        box.setAttribute('aria-live', 'polite');
        box.hidden = true;
        const message = document.createElement('span');
        message.dataset.ivListMessage = '';
        const retry = document.createElement('button');
        retry.type = 'button';
        retry.className = 'iv-list-retry';
        retry.dataset.ivListRetry = '';
        retry.textContent = 'Reintentar consulta';
        retry.hidden = true;
        retry.addEventListener('click', function () {
            const dt = api(table);
            if (dt && dt.ajax) dt.ajax.reload(null, false);
        });
        box.append(message, retry);
        const wrapper = table.closest('.dataTables_wrapper') || table;
        wrapper.before(box);
        const value = {box, message, retry};
        states.set(table, value);
        return value;
    }

    function setStatus(table, message, failed) {
        if (table.closest('#fc-invoice-list')) return; // El módulo fiscal conserva su estado y reintento propios.
        const state = status(table);
        state.box.hidden = false;
        state.box.dataset.ivListError = failed ? '1' : '0';
        state.message.textContent = message;
        state.retry.hidden = !failed;
        table.setAttribute('aria-busy', failed ? 'false' : 'true');
    }

    function clearStatus(table) {
        if (table.dataset.ivListLoading === '1') return;
        table.setAttribute('aria-busy', 'false');
        if (table.dataset.ivListError === '1') return;
        const state = states.get(table);
        if (state) state.box.hidden = true;
    }

    function markColumns(table, dt) {
        // DataTables conserva aquí los encabezados de las columnas ocultas.
        const headers = Array.from(dt ? dt.columns().header() : table.querySelectorAll('thead tr:last-child th'));
        const settings = dt && dt.settings()[0];
        headers.forEach(function (header, index) {
            const definition = settings && settings.aoColumns[index];
            const field = definition && typeof definition.mData === 'string' ? definition.mData : '';
            const label = header.textContent.trim().toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/\s+/g, ' ');
            const classes = columnStyles.filter(style => style.title.test(label) || style.field.test(field)).map(style => style.className);
            if (!classes.length) return;
            header.classList.add(...classes);
            if (dt && typeof dt.column === 'function') {
                Array.from(dt.column(index).nodes()).forEach(cell => cell.classList.add(...classes));
            } else {
                table.querySelectorAll('tbody tr').forEach(row => {
                    const cell = row.cells[index];
                    if (cell && cell.colSpan === 1) cell.classList.add(...classes);
                });
            }
        });
    }

    function enhanceControls(table) {
        const wrapper = table.closest('.dataTables_wrapper');
        if (!wrapper) return;
        wrapper.querySelectorAll('.dataTables_filter input').forEach(function (input) {
            input.classList.add('iv-list-control');
            if (!input.getAttribute('aria-label')) input.setAttribute('aria-label', 'Buscar en ' + title(table));
            if (!input.getAttribute('placeholder')) input.setAttribute('placeholder', 'Buscar en la lista…');
        });
        wrapper.querySelectorAll('.dataTables_length select').forEach(function (select) {
            select.classList.add('iv-list-control');
            if (!select.getAttribute('aria-label')) select.setAttribute('aria-label', 'Registros por página');
        });
        const pages = wrapper.querySelector('.dataTables_paginate');
        if (pages && !pages.getAttribute('aria-label')) pages.setAttribute('aria-label', 'Páginas de ' + title(table));
    }

    function menuButton(menu) {
        const previous = menu.previousElementSibling;
        return previous && previous.matches('.dropdown-toggle,[data-toggle="dropdown"],[data-bs-toggle="dropdown"],[data-coreui-toggle="dropdown"]') ? previous : null;
    }

    function syncMenu(menu) {
        const button = menuButton(menu);
        if (button) button.setAttribute('aria-expanded', menu.classList.contains('show') ? 'true' : 'false');
    }

    function enhanceActions(table) {
        table.querySelectorAll('.dropdown-menu').forEach(function (menu) {
            const button = menuButton(menu);
            if (!button) return;
            if (!button.getAttribute('aria-label')) button.setAttribute('aria-label', button.getAttribute('title') || 'Acciones del registro');
            if (!button.getAttribute('aria-haspopup')) button.setAttribute('aria-haspopup', 'true');
            if (!menu.id) menu.id = 'iv-list-menu-' + (++menuNumber);
            if (!button.getAttribute('aria-controls')) button.setAttribute('aria-controls', menu.id);
            syncMenu(menu);
        });
    }

    function wrapTable(table, dt) {
        // DataTables debe crear primero sus barras: la región desplaza sólo la tabla.
        if (table.classList.contains('datatable') && !dt) return;
        let region = table.parentElement;
        if (!region.classList.contains('iv-list-region') && !region.matches('.fc-list-scroll-region,.pf-table-wrap,.rutas-tabla,.dataTables_scrollBody')) {
            region = document.createElement('div');
            table.before(region);
            region.append(table);
        }
        const fresh = !region.classList.contains('iv-list-region');
        region.classList.add('iv-list-region');
        if (!region.hasAttribute('tabindex')) region.tabIndex = 0;
        if (!region.hasAttribute('role')) region.setAttribute('role', 'region');
        if (!region.hasAttribute('aria-label')) region.setAttribute('aria-label', title(table) + '. Desplaza horizontalmente para consultar las columnas.');
        if (fresh && dt) window.requestAnimationFrame(function () {
            if (!table.isConnected) return;
            if (dt.columns && typeof dt.columns.adjust === 'function') dt.columns.adjust();
            if (dt.responsive && typeof dt.responsive.recalc === 'function') dt.responsive.recalc();
        });
    }

    function syncResponsiveControls(table, dt) {
        if (!dt) return;
        const collapsed = table.classList.contains('collapsed');
        table.querySelectorAll('tbody > tr > td').forEach(function (cell) {
            const check = cell.querySelector('input[type="checkbox"]');
            cell.classList.toggle('iv-list-selection', !!check);
            let button = cell.querySelector('[data-iv-list-responsive]');
            let controls = cell.querySelector(':scope > .iv-list-row-control');
            const isControl = cell.classList.contains('dtr-control') || cell.dataset.ivResponsiveSuspended === '1';
            const needed = !!check && isControl && collapsed;
            if (!needed) {
                if (button) button.remove();
                if (controls) {
                    while (controls.firstChild) controls.before(controls.firstChild);
                    controls.remove();
                }
                delete cell.dataset.ivSeparatedControl;
                return;
            }
            cell.dataset.ivSeparatedControl = '1';
            if (!controls) {
                controls = document.createElement('span');
                controls.className = 'iv-list-row-control';
                cell.prepend(controls);
            }
            if (!button) {
                button = document.createElement('button');
                button.type = 'button';
                button.className = 'iv-list-responsive-control';
                button.dataset.ivListResponsive = '';
                button.addEventListener('click', function (event) {
                    event.preventDefault();
                    event.stopPropagation();
                    // Responsive conserva su manejador nativo; la marca evita seleccionar la fila.
                    cell.dataset.ivResponsiveToggle = '1';
                    try { cell.dispatchEvent(new MouseEvent('click', {bubbles: true, cancelable: true, view: window})); }
                    finally { delete cell.dataset.ivResponsiveToggle; }
                    syncResponsiveControls(table, dt);
                });
            }
            if (button.parentElement !== controls) controls.prepend(button);
            const selection = check.closest('label') || check;
            if (selection.parentElement !== controls) controls.append(selection);
            const row = cell.parentElement;
            const expanded = dt.row(row).child.isShown();
            button.textContent = expanded ? '−' : '+';
            button.setAttribute('aria-expanded', expanded ? 'true' : 'false');
            button.setAttribute('aria-label', expanded ? 'Ocultar detalles de la fila' : 'Mostrar detalles de la fila');
        });
    }

    function enhance(table) {
        if (!allowed(table)) return;
        const page = table.closest('.agentes-page,.com-cliente,#fc-prefactura,.rutas-page,.sa-page') || table.parentElement;
        page.classList.add('iv-list-page');
        table.classList.add('iv-list-table');
        if (!table.getAttribute('aria-label') && !table.querySelector('caption')) table.setAttribute('aria-label', title(table));
        const dt = api(table);
        if (dt && !boundTables.has(table)) {
            boundTables.add(table);
            // Responsive emite este aviso con triggerHandler, sin propagación al documento.
            $(table).on('responsive-display.dt.ivList', function () { syncResponsiveControls(table, dt); });
        }
        wrapTable(table, dt);
        markColumns(table, dt);
        enhanceControls(table);
        enhanceActions(table);
        syncResponsiveControls(table, dt);
        clearStatus(table);
    }

    function protectAjax(settings) {
        const table = settings.nTable;
        if (!allowed(table) || fiscalSections.includes(section) && table.closest('#fc-invoice-list') || settings.ivListAjaxProtected) return;
        const original = typeof settings.ajax === 'string' ? {url: settings.ajax} : settings.ajax;
        // Los motores que proporcionan su propia función o dataSrc conservan su contrato.
        if (!original || typeof original !== 'object' || (original.dataSrc !== undefined && original.dataSrc !== 'data')) return;
        settings.ivListAjaxProtected = true;
        settings.ajax = function (data, callback) {
            let payload = $.extend(true, {}, data);
            if (typeof original.data === 'function') payload = original.data(payload, settings) || payload;
            else if (original.data) $.extend(true, payload, original.data);
            settings.oAjaxData = payload;
            function failed(xhr) {
                if (Number(data.draw) < Number(settings.iDraw)) return;
                delete table.dataset.ivListLoading;
                table.dataset.ivListError = '1';
                $(table).closest('.dataTables_wrapper').find('.dataTables_processing').hide();
                const message = xhr && [401, 403].includes(xhr.status)
                    ? 'Revisa tu sesión y tus permisos para consultar esta lista. Conservamos la pantalla y los filtros.'
                    : 'No se pudo consultar la lista. Conservamos la pantalla y los filtros para que vuelvas a intentarlo.';
                setStatus(table, message, true);
                $(table).trigger('xhr.dt', [settings, null, null]);
            }
            function validCount(value) {
                return (typeof value === 'number' || typeof value === 'string' && /^\d+$/.test(value))
                    && Number.isSafeInteger(Number(value)) && Number(value) >= 0;
            }
            return $.ajax($.extend({cache: false, type: settings.sServerMethod || 'GET', timeout: 60000}, original, {
                data: payload,
                dataType: 'json',
                success: function (json) {
                    if (!json || json.error || !Array.isArray(json.data)
                        || !json.data.every(row => row && typeof row === 'object')
                        || settings.oFeatures.bServerSide && (!validCount(json.recordsTotal) || !validCount(json.recordsFiltered))) {
                        failed();
                        return;
                    }
                    delete table.dataset.ivListError;
                    delete table.dataset.ivListLoading;
                    settings.json = json;
                    callback(json);
                },
                error: failed
            }));
        };
    }

    function translateNativeDefaults() {
        const defaults = $.fn.dataTable.defaults;
        // La configuración pública y los archivos de idioma tienen precedencia propia.
        if (defaults.language && Object.keys(defaults.language).length) return;
        const language = defaults.oLanguage;
        if (!language || language.sUrl) return;
        const translations = [
            [['sEmptyTable'], 'No data available in table', 'No hay registros para mostrar.'],
            [['sInfo'], 'Showing _START_ to _END_ of _TOTAL_ entries', '_START_–_END_ de _TOTAL_ registros'],
            [['sInfoEmpty'], 'Showing 0 to 0 of 0 entries', 'Sin registros para mostrar'],
            [['sInfoFiltered'], '(filtered from _MAX_ total entries)', '(filtrados de _MAX_ registros)'],
            [['sLengthMenu'], 'Show _MENU_ entries', 'Mostrar _MENU_ registros'],
            [['sLoadingRecords'], 'Loading...', 'Consultando registros…'],
            [['sProcessing'], 'Processing...', 'Consultando registros…'],
            [['sSearch'], 'Search:', 'Buscar:'],
            [['sZeroRecords'], 'No matching records found', 'No hay registros que coincidan con la búsqueda.'],
            [['oPaginate', 'sFirst'], 'First', 'Primera'],
            [['oPaginate', 'sLast'], 'Last', 'Última'],
            [['oPaginate', 'sNext'], 'Next', 'Siguiente'],
            [['oPaginate', 'sPrevious'], 'Previous', 'Anterior'],
            [['oAria', 'sSortAscending'], ': activate to sort column ascending', ': activar para ordenar de menor a mayor'],
            [['oAria', 'sSortDescending'], ': activate to sort column descending', ': activar para ordenar de mayor a menor']
        ];
        translations.forEach(function ([path, nativeText, spanishText]) {
            const key = path[path.length - 1];
            const parent = path.length === 1 ? language : language[path[0]];
            if (parent && parent[key] === nativeText) parent[key] = spanishText;
        });
        // language/oLanguage de cada instancia y los módulos posteriores conservan su precedencia nativa.
    }

    if ($ && $.fn.dataTable) {
        translateNativeDefaults();
        $(document).on('preInit.dt.ivList', function (_event, settings) { protectAjax(settings); });
        $(document).on('preXhr.dt.ivList', function (_event, settings) {
            if (allowed(settings.nTable) && !settings.nTable.closest('#fc-invoice-list')) {
                settings.nTable.dataset.ivListLoading = '1';
                setStatus(settings.nTable, 'Consultando registros…', false);
            }
        });
        $(document).on('xhr.dt.ivList', function (_event, settings, json) {
            if (json) delete settings.nTable.dataset.ivListLoading;
        });
        $(document).on('init.dt.ivList draw.dt.ivList responsive-resize.dt.ivList responsive-display.dt.ivList column-visibility.dt.ivList', function (_event, settings) {
            const table = settings && settings.nTable;
            if (table && table.matches(candidates)) {
                enhance(table);
                if (_event.type === 'responsive-resize') window.requestAnimationFrame(function () {
                    if (table.isConnected && allowed(table)) syncResponsiveControls(table, api(table));
                });
            }
        });
        $(document).on('user-select.dt.ivList', function (event, dt, _type, cell, originalEvent) {
            const table = dt.table().node();
            if (!allowed(table)) return;
            const target = originalEvent && originalEvent.target;
            const node = cell && cell.node ? cell.node() : null;
            // Un checkbox nativo puede pertenecer al motor de selección de esa tabla.
            const interactive = target && target.closest('a,button,select,textarea,input:not([type="checkbox"]),.fc-bulk-check');
            const responsiveOnly = node && node.dataset.ivResponsiveToggle === '1';
            if (interactive || responsiveOnly) event.preventDefault();
        });
    }

    scope.addEventListener('click', function (event) {
        const link = event.target.closest('a[href]');
        if (link && link.closest('table.iv-list-table') && (link.classList.contains('disabled')
            || link.getAttribute('aria-disabled') === 'true' || link.hasAttribute('disabled'))) {
            event.preventDefault();
            event.stopImmediatePropagation();
            return;
        }
        const interactive = event.target.closest('a,button,input,select,textarea,label');
        if (!interactive || interactive.closest('[data-iv-list-responsive]')) return;
        const cell = interactive.closest('td[data-iv-separated-control].dtr-control');
        if (!cell) return;
        // Responsive escucha la clase del TD. Se excluye sólo durante este clic:
        // el checkbox y su motor de selección mantienen sus manejadores originales.
        cell.dataset.ivResponsiveSuspended = '1';
        cell.classList.remove('dtr-control');
        // Un microtask puede ejecutarse entre listeners nativos antes de llegar a Responsive.
        window.setTimeout(function () {
            if (cell.isConnected && cell.hasAttribute('data-iv-separated-control')) cell.classList.add('dtr-control');
            delete cell.dataset.ivResponsiveSuspended;
        }, 0);
    }, true);

    scope.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape') return;
        const menus = Array.from(scope.querySelectorAll('table.iv-list-table .dropdown-menu.show'));
        if (!menus.length) return;
        const current = event.target.closest('.dropdown');
        const active = menus.find(menu => current && current.contains(menu)) || menus[0];
        const button = menuButton(active);
        menus.forEach(function (menu) {
            menu.classList.remove('show');
            const dropdown = menu.closest('.dropdown');
            if (dropdown) dropdown.classList.remove('show', 'open');
            syncMenu(menu);
        });
        event.preventDefault();
        if (button) button.focus();
    });

    scope.addEventListener('iv:list-selection', event => {
        const table = event.target.closest('table');
        if (table) enhance(table);
    });

    function discover() { scope.querySelectorAll(candidates).forEach(enhance); }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', discover);
    else discover();
    new MutationObserver(function (changes) {
        for (const change of changes) {
            if (change.type === 'attributes') {
                const menu = change.target;
                if (menu.matches('.dropdown-menu') && menu.closest('table.iv-list-table')) syncMenu(menu);
                continue;
            }
            for (const node of change.addedNodes) {
                if (node.nodeType !== Node.ELEMENT_NODE) continue;
                if (node.matches(candidates)) enhance(node);
                node.querySelectorAll(candidates).forEach(enhance);
            }
        }
    }).observe(scope, {childList: true, subtree: true, attributes: true, attributeFilter: ['class']});
}());
