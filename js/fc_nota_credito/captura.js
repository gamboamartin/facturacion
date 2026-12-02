/* Captura de notas de crédito: organiza los formularios nativos sin sustituir sus operaciones. */
(function () {
    'use strict';
    function iniciar() {
        const root = document.querySelector('.nc-capture');
        if (!root) return;
        function refrescar(contenedor) {
            if (window.jQuery && window.jQuery.fn.selectpicker) window.jQuery(contenedor).find('select').each(function () {
                if (window.jQuery(this).data('selectpicker')) window.jQuery(this).selectpicker('refresh');
            });
        }
        function campos(contenedor) {
            contenedor.querySelectorAll('.nc-form-fields, .fc-alta-fields').forEach(function (grupo) {
                Array.from(grupo.children).forEach(function (field) {
                    const input = field.querySelector('input[name], select[name], textarea[name]');
                    if (!input) return;
                    field.classList.add('nc-field');
                    if (['fc_csd_id', 'com_sucursal_id', 'descripcion', 'observaciones', 'cat_sat_uso_cfdi_id', 'total'].includes(input.name)) field.classList.add('nc-field-full');
                    if (['serie', 'folio', 'exportacion', 'subtotal', 'descuento', 'impuestos_trasladados', 'impuestos_retenidos'].includes(input.name)) field.classList.add('nc-field-short');
                    if (input.name === 'total') field.classList.add('nc-field-total');
                });
            });
        }
        function protegerSelectores(form) {
            const mensajeSeleccion = 'Selecciona una opción para continuar.';
            const erroresPropios = new WeakSet();
            function actualizarSelectores() {
                form.querySelectorAll('select').forEach(function (select) {
                    if (select.disabled) return;
                    if (select.required && select.value === '-1') {
                        if (!select.validity.customError) {
                            select.setCustomValidity(mensajeSeleccion);
                            erroresPropios.add(select);
                        }
                    } else if (erroresPropios.has(select) && select.validationMessage === mensajeSeleccion) {
                        select.setCustomValidity('');
                        erroresPropios.delete(select);
                    }
                });
            }
            form.addEventListener('change', actualizarSelectores);
            form.addEventListener('input', actualizarSelectores);
            form.addEventListener('click', function (event) {
                const submit = event.target.closest('button[type="submit"], input[type="submit"]');
                if (submit && submit.form === form) actualizarSelectores();
            }, true);
            if (window.jQuery) {
                window.jQuery(form).on('change.ncSelectores changed.bs.select.ncSelectores refreshed.bs.select.ncSelectores', 'select', actualizarSelectores);
                window.jQuery(document).on('ajaxComplete.ncSelectores', actualizarSelectores);
            }
            actualizarSelectores();
            return actualizarSelectores;
        }
        root.addEventListener('invalid', function (event) {
            let parent = event.target.parentElement;
            while (parent && parent !== root) { if (parent.tagName === 'DETAILS') parent.open = true; parent = parent.parentElement; }
            refrescar(event.target.closest('details') || event.target.parentElement);
        }, true);
        campos(root);
        root.querySelectorAll('details').forEach(function (details) { details.addEventListener('toggle', function () { if (details.open) refrescar(details); }); });
        const crear = root.querySelector('form[data-nc-create]');
        if (crear) {
            if (!crear.querySelector('[data-nc-create-default]')) return;
            protegerSelectores(crear);
            [
                ['.nc-document-fields', 'nc-create-document', 'Datos del comprobante', 'Serie, folio, fecha y tipo de comprobante'],
                ['.nc-payment-fields', 'nc-create-payment', 'Pago y datos fiscales', 'Condiciones de pago, moneda y uso del CFDI']
            ].forEach(function (grupo) {
                const contenido = crear.querySelector(grupo[0]);
                if (!contenido) return;
                const details = document.createElement('details');
                details.id = grupo[1]; details.className = 'nc-disclosure';
                const summary = document.createElement('summary');
                const label = document.createElement('span');
                const title = document.createElement('strong'); title.textContent = grupo[2];
                const help = document.createElement('small'); help.textContent = grupo[3];
                label.append(title, help); summary.appendChild(label);
                contenido.before(details); details.append(summary, contenido);
                details.open = Boolean(contenido.querySelector('.has-error, .alert-danger, [aria-invalid="true"]'));
                details.addEventListener('toggle', function () { if (details.open) refrescar(details); });
            });
            const button = crear.querySelector('.fc-alta-actions button[type="submit"]');
            if (button) button.textContent = 'Crear nota y agregar conceptos';
            return;
        }
        const header = root.querySelector('#nc-header-form');
        if (!header) return;
        protegerSelectores(header);
        const details = root.querySelector('#nc-header-details');
        const rows = root.querySelector('#row-partida');
        const status = root.querySelector('#nc-editor-status');
        const dirty = root.querySelector('#nc-header-dirty');
        let submitting = false;
        function control(nombre) { return header.querySelector('[name="' + nombre + '"]'); }
        function valor(nombre) { const node = control(nombre); return node ? node.value : ''; }
        function etiqueta(nombre) {
            const node = control(nombre);
            return node && node.tagName === 'SELECT' && node.selectedIndex >= 0 ? node.options[node.selectedIndex].textContent.trim() : (node ? node.value : '');
        }
        function texto(id, value) { const node = root.querySelector('#' + id); if (node) node.textContent = value; }
        function firma() {
            return JSON.stringify(Array.from(header.elements).filter(function (node) { return node.name && !node.disabled && !node.readOnly && !['hidden', 'button', 'submit'].includes(node.type); }).map(function (node) { return [node.name, node.value]; }));
        }
        const saved = firma();
        function actualizar() {
            texto('nc-summary-client', etiqueta('com_sucursal_id') || 'Revisa el cliente de la nota');
            const serie = valor('serie'); const folio = valor('folio');
            texto('nc-summary-folio', serie && folio && !folio.startsWith(serie + '-') && folio !== serie ? serie + '-' + folio : (folio || serie || 'Sin folio'));
            const total = valor('total');
            // Solo presenta el total que ya devuelve el servidor; no recalcula impuestos.
            texto('nc-summary-total', total !== '' && Number.isFinite(Number(total)) ? Number(total).toLocaleString('es-MX', {minimumFractionDigits: 2, maximumFractionDigits: 2}) : '—');
            texto('nc-summary-payment', [etiqueta('cat_sat_metodo_pago_id'), etiqueta('cat_sat_forma_pago_id')].filter(Boolean).join(' · '));
            const lineProduct = root.querySelector('#nc-line-form #com_producto_id');
            if (lineProduct && /^[1-9][0-9]*$/.test(lineProduct.value)) {
                const unidad = root.querySelector('#nc-line-form #unidad');
                const impuesto = root.querySelector('#nc-line-form #impuesto');
                const conf = root.querySelector('#nc-line-form #cat_sat_conf_imps_id');
                texto('nc-line-config', [unidad ? unidad.value : '', impuesto ? impuesto.value : '', conf && conf.selectedIndex >= 0 ? conf.options[conf.selectedIndex].textContent.trim() : ''].filter(Boolean).join(' · ') || 'Revisa la configuración del producto');
            } else texto('nc-line-config', 'Revisa la configuración del producto');
            const count = rows ? rows.querySelectorAll('.data-partida').length : 0;
            texto('nc-line-count', String(count)); texto('nc-summary-count', count + (count === 1 ? ' concepto en la nota' : ' conceptos en la nota'));
            const empty = root.querySelector('#nc-lines-empty'); if (empty) empty.hidden = count !== 0;
            if (dirty) dirty.hidden = saved === firma();
            if (rows) rows.querySelectorAll('input').forEach(function (node) {
                const labels = {descripcion: 'Descripción del concepto', cantidad: 'Cantidad', valor_unitario: 'Valor unitario', descuento: 'Descuento'};
                if (!node.hasAttribute('aria-label') && !node.labels.length) node.setAttribute('aria-label', labels[node.name] || 'Importe del concepto');
            });
        }
        if (details) details.open = Boolean(details.querySelector('.has-error, .alert-danger, [aria-invalid="true"]'));
        root.querySelectorAll('[data-nc-edit-header]').forEach(function (button) {
            button.hidden = false;
            button.addEventListener('click', function () { details.open = true; details.querySelector('summary').focus(); details.scrollIntoView({block: 'start'}); });
        });
        const submit = header.querySelector('button[type="submit"]'); if (submit) submit.textContent = 'Guardar cambios';
        header.addEventListener('submit', function () { submitting = true; });
        header.addEventListener('input', actualizar); header.addEventListener('change', actualizar);
        root.addEventListener('click', function (event) {
            const link = event.target.closest('a[href]');
            if (link && saved !== firma() && !window.confirm('Tienes cambios sin guardar en los datos de la nota. ¿Quieres salir sin guardarlos?')) {
                event.preventDefault(); event.stopImmediatePropagation(); if (details) details.open = true;
            }
        }, true);
        window.addEventListener('beforeunload', function (event) { if (!submitting && saved !== firma()) { event.preventDefault(); event.returnValue = ''; } });
        const actions = root.querySelector('#nc-action-source');
        if (actions) {
            const timbrar = Array.from(actions.querySelectorAll('a[href]')).find(function (link) {
                try { const url = new URL(link.href, window.location.href); return url.searchParams.get('seccion') === 'fc_nota_credito' && url.searchParams.get('accion') === 'timbra_xml'; } catch (_) { return false; }
            });
            if (timbrar) { root.querySelector('#nc-primary-action').appendChild(timbrar); root.querySelector('.nc-finish').hidden = false; }
            root.querySelector('#nc-secondary-actions').open = false;
        }
        const panel = root.querySelector('#nc-line-panel');
        const button = panel ? panel.querySelector('#btn-alta-partida') : null;
        const product = panel ? panel.querySelector('#com_producto_id') : null;
        const options = panel ? panel.querySelector('#nc-line-options') : null;
        if (panel && button) {
            const lineForm = panel.querySelector('form');
            const validarSelectores = protegerSelectores(lineForm);
            button.addEventListener('click', function (event) {
                validarSelectores();
                if (!lineForm.reportValidity()) {
                    event.preventDefault();
                    event.stopImmediatePropagation();
                }
            }, true);
        }
        let dialog = null;
        let opener = null;
        if (panel && button && !button.disabled && product && !product.disabled && typeof HTMLDialogElement !== 'undefined' && typeof HTMLDialogElement.prototype.showModal === 'function') {
            dialog = document.createElement('dialog'); dialog.id = 'nc-line-dialog'; dialog.className = 'nc-line-dialog'; dialog.setAttribute('aria-labelledby', 'nc-line-title'); dialog.setAttribute('aria-describedby', 'nc-line-help');
            panel.closest('.partidas').appendChild(dialog); dialog.appendChild(panel);
            if (options) options.open = Boolean(options.querySelector('.has-error, [aria-invalid="true"]'));
            panel.querySelectorAll('[data-nc-close-line]').forEach(function (close) { close.hidden = false; close.addEventListener('click', function () { dialog.close(); }); });
            root.querySelectorAll('[data-nc-open-line]').forEach(function (open) {
                open.hidden = false; open.addEventListener('click', function () {
                    opener = open; const error = panel.querySelector('#nc-line-status'); if (error) { error.hidden = true; error.textContent = ''; }
                    dialog.showModal(); const toggle = panel.querySelector('.nc-field-com_producto_id .dropdown-toggle'); (toggle || product).focus();
                });
            });
            dialog.addEventListener('close', function () {
                const target = opener && opener.isConnected && opener.getClientRects().length ? opener : Array.from(root.querySelectorAll('[data-nc-open-line]')).find(function (node) { return node.getClientRects().length; });
                if (target) target.focus();
            });
            dialog.addEventListener('keydown', function (event) {
                if (event.key === 'Escape') {
                    event.preventDefault(); event.stopPropagation();
                    const opened = dialog.querySelector('.bootstrap-select.open, .bootstrap-select.show'); const toggle = opened ? opened.querySelector('.dropdown-toggle') : null;
                    if (toggle) { toggle.click(); toggle.focus(); } else dialog.close();
                } else if (event.key === 'Tab') {
                    const nodes = Array.from(dialog.querySelectorAll('a[href], button, input, select, textarea, summary, [tabindex]')).filter(function (node) { return !node.disabled && node.tabIndex >= 0 && node.getClientRects().length; });
                    const first = nodes[0]; const last = nodes[nodes.length - 1];
                    if (first && event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
                    else if (last && !event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
                }
            }, true);
            if (window.jQuery) window.jQuery(panel).find('select').each(function () { const picker = window.jQuery(this).data('selectpicker'); if (picker) picker.options.container = false; window.jQuery(this).data('container', false).removeAttr('data-container'); });
            panel.querySelector('form').addEventListener('submit', function (event) { event.preventDefault(); if (!button.disabled) button.click(); });
        }
        document.addEventListener('nc:partida-agregada', function () {
            actualizar(); if (dialog && dialog.open) dialog.close();
            if (status) { status.hidden = false; status.textContent = 'Concepto agregado. Revisa los importes de tu nota de crédito.'; }
        });
        document.addEventListener('nc:partida-error', function (event) {
            if (options) options.open = true;
            const error = panel ? panel.querySelector('#nc-line-status') : null;
            if (error) { error.hidden = false; error.textContent = event.detail && event.detail.mensaje ? event.detail.mensaje : 'Revisa los datos del concepto e inténtalo nuevamente.'; }
        });
        if (rows) new MutationObserver(actualizar).observe(rows, {childList: true, subtree: true, characterData: true});
        if (window.jQuery) {
            window.jQuery(root).on('change.ncCapture changed.bs.select.ncCapture', '#nc-header-form input, #nc-header-form select, #nc-line-form input, #nc-line-form select', function () { window.setTimeout(actualizar, 0); });
            window.jQuery(document).on('ajaxComplete.ncCapture', actualizar);
        }
        actualizar();
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', iniciar);
    else iniciar();
})();
