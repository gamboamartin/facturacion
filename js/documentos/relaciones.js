/* Relaciones: presentación y revisión local; el servidor conserva vínculos e importes. */
(function () {
    'use strict';
    function iniciar() {
        const root = document.getElementById('doc-relations');
        if (!root) return;
        const typeForm = root.querySelector('#doc-rel-type-form');
        const selectForm = root.querySelector('#doc-rel-select-form');
        if (!typeForm || !selectForm) return;
        const fields = typeForm.querySelector('[data-doc-rel-fields]');
        const details = typeForm.querySelector('#doc-rel-details');
        const type = typeForm.querySelector('#cat_sat_tipo_relacion_id');
        function moverControl(control, destino) {
            if (!control || !destino) return false;
            const group = control.closest('.control-group, .form-group') || control;
            if (!fields.contains(group)) return false;
            destino.appendChild(group);
            return true;
        }
        const typeVisible = moverControl(type, typeForm.querySelector('[data-doc-rel-type]'));
        moverControl(typeForm.querySelector('#aplica_saldo'), typeForm.querySelector('[data-doc-rel-options]'));
        if (details && typeVisible) details.open = Boolean(details.querySelector('.has-error, .alert-danger, [aria-invalid="true"]'));
        if (fields) Array.from(fields.children).forEach(function (group) {
            const control = group.querySelector('input[name], select[name], textarea[name]');
            if (!control) return;
            group.classList.add('doc-rel-field');
            if (['fc_csd_id', 'com_sucursal_id'].includes(control.name)) group.classList.add('doc-rel-field-full');
        });
        root.querySelectorAll('[data-doc-return] a[href]').forEach(function (link) { link.textContent = '← Volver al comprobante'; });
        function refrescarPicker() {
            if (!window.jQuery || !window.jQuery.fn.selectpicker) return;
            window.jQuery(typeForm).find('select').each(function () {
                const picker = window.jQuery(this).data('selectpicker');
                if (picker) window.jQuery(this).selectpicker('refresh');
            });
        }
        if (type && window.jQuery) {
            const picker = window.jQuery(type).data('selectpicker');
            if (picker) picker.options.container = false;
            window.jQuery(type).data('container', false).removeAttr('data-container');
        }
        if (details) details.addEventListener('toggle', function () { if (details.open) refrescarPicker(); });
        const ownValidity = new WeakSet();
        const selectionMessage = 'Selecciona un tipo de relación para continuar.';
        const typeFeedback = document.createElement('p');
        typeFeedback.id = 'doc-rel-type-status';
        typeFeedback.className = 'doc-rel-feedback';
        typeFeedback.setAttribute('role', 'alert');
        typeFeedback.hidden = true;
        const typeFooter = typeForm.querySelector('.doc-rel-type-footer');
        if (typeFooter) typeFooter.before(typeFeedback);
        else typeForm.appendChild(typeFeedback);
        function validarTipo() {
            if (!type || type.disabled) return;
            if (type.required && type.value === '-1') {
                if (!type.validity.customError) { type.setCustomValidity(selectionMessage); ownValidity.add(type); }
            } else if (ownValidity.has(type) && type.validationMessage === selectionMessage) {
                type.setCustomValidity(''); ownValidity.delete(type);
            }
            if (type.validity.valid) typeFeedback.hidden = true;
        }
        if (type) { type.addEventListener('change', validarTipo); type.addEventListener('input', validarTipo); }
        typeForm.addEventListener('invalid', function (event) {
            let parent = event.target.parentElement;
            while (parent && parent !== typeForm) { if (parent.tagName === 'DETAILS') parent.open = true; parent = parent.parentElement; }
            refrescarPicker();
            if (event.target === type) {
                typeFeedback.textContent = type.validity.customError && !ownValidity.has(type) ? type.validationMessage : selectionMessage;
                typeFeedback.hidden = false;
                const picker = type.closest('.bootstrap-select');
                const toggle = picker ? picker.querySelector('.dropdown-toggle') : null;
                if (toggle && !type.getClientRects().length) {
                    event.preventDefault();
                    window.setTimeout(function () { toggle.focus(); }, 0);
                }
            }
        }, true);
        typeForm.addEventListener('click', function (event) { if (event.target.closest('button[type="submit"]')) validarTipo(); }, true);
        validarTipo();

        const checkboxes = Array.from(selectForm.querySelectorAll('input[type="checkbox"][name^="fc_facturas_id"]'));
        const rows = Array.from(new Set(checkboxes.map(function (checkbox) { return checkbox.closest('tr'); }).filter(Boolean)));
        const search = root.querySelector('#doc-rel-search');
        const count = root.querySelector('#doc-rel-selection-count');
        const result = root.querySelector('#doc-rel-filter-result');
        const feedback = root.querySelector('#doc-rel-selection-status');
        const submitButtons = Array.from(selectForm.querySelectorAll('button[type="submit"]'));
        const blocked = new WeakSet(submitButtons.filter(function (button) { return button.disabled; }));
        let attempted = false;
        if (search && rows.length) search.closest('.doc-rel-search').hidden = false;
        function normalizar(value) { return value.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase(); }
        function seleccion() { return checkboxes.filter(function (checkbox) { return checkbox.checked && !checkbox.disabled; }); }
        function repetidas(selected) {
            const documentos = new Set();
            return selected.some(function (checkbox) {
                const partes = /^fc_facturas_id\[([^\]]+)\]/.exec(checkbox.name);
                const identidad = partes ? partes[1] : checkbox.name;
                if (documentos.has(identidad)) return true;
                documentos.add(identidad);
                return false;
            });
        }
        function actualizar() {
            const selected = seleccion();
            const duplicate = repetidas(selected);
            if (count) count.textContent = selected.length + (selected.length === 1 ? ' comprobante seleccionado para guardar' : ' comprobantes seleccionados para guardar');
            const term = search ? normalizar(search.value.trim()) : '';
            let visible = 0;
            rows.forEach(function (row) {
                const checked = Array.from(row.querySelectorAll('input[type="checkbox"]')).some(function (checkbox) { return checkbox.checked; });
                row.hidden = term !== '' && !checked && !normalizar(row.textContent).includes(term);
                row.classList.toggle('doc-rel-row-selected', checked);
                if (!row.hidden) visible++;
            });
            if (result) result.textContent = term ? visible + ' de ' + rows.length + ' comprobantes disponibles visibles. Los seleccionados se mantienen a la vista.' : 'Marca los comprobantes que vas a vincular; los vínculos existentes permanecen en la tabla.';
            submitButtons.forEach(function (button) { button.disabled = blocked.has(button) || selected.length === 0 || duplicate; });
            if (feedback) {
                feedback.hidden = !duplicate && !(attempted && selected.length === 0);
                feedback.textContent = duplicate ? 'Relaciona estos comprobantes en operaciones separadas para guardar todos los vínculos correctamente.' : 'Selecciona al menos un comprobante para guardar la relación.';
            }
        }
        rows.forEach(function (row) {
            const folio = row.children[2] ? row.children[2].textContent.trim() : '';
            row.querySelectorAll('input[type="checkbox"]').forEach(function (checkbox) {
                if (!checkbox.hasAttribute('aria-label') && !checkbox.labels.length) checkbox.setAttribute('aria-label', 'Seleccionar comprobante' + (folio ? ' ' + folio : ' de esta fila'));
            });
            row.querySelectorAll('.inp_monto').forEach(function (input) {
                if (!input.hasAttribute('aria-label') && !input.labels.length) input.setAttribute('aria-label', 'Importe para el comprobante' + (folio ? ' ' + folio : ' de esta fila'));
            });
        });
        if (search) search.addEventListener('input', actualizar);
        selectForm.addEventListener('change', actualizar);
        selectForm.addEventListener('input', function () { window.setTimeout(actualizar, 0); });
        selectForm.addEventListener('submit', function (event) {
            attempted = true;
            const selected = seleccion();
            if (!selected.length || repetidas(selected)) {
                event.preventDefault(); event.stopImmediatePropagation(); actualizar();
                if (feedback) { feedback.setAttribute('tabindex', '-1'); feedback.focus(); }
            }
        }, true);
        root.addEventListener('click', function (event) {
            const link = event.target.closest('[data-doc-rel-groups] a[href]');
            if (!link) return;
            if (link.getAttribute('aria-disabled') === 'true' || link.classList.contains('disabled')) { event.preventDefault(); event.stopImmediatePropagation(); return; }
            let action;
            try { action = new URL(link.href, window.location.href).searchParams.get('accion') || ''; } catch (_) { return; }
            if (/^elimina(?:_|$)/.test(action) && !/\bconfirm\s*\(/.test(link.getAttribute('onclick') || '') && !window.confirm('¿Quieres quitar esta relación del comprobante?')) {
                event.preventDefault(); event.stopImmediatePropagation();
            }
        }, true);
        if (window.jQuery) {
            window.jQuery(typeForm).on('change.docRel changed.bs.select.docRel refreshed.bs.select.docRel', '#cat_sat_tipo_relacion_id', validarTipo);
            // El manejador nativo de NC marca el checkbox al cambiar un importe.
            window.jQuery(selectForm).on('change.docRel input.docRel click.docRel', 'input', function () { window.setTimeout(actualizar, 0); });
        }
        actualizar();
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', iniciar);
    else iniciar();
})();
