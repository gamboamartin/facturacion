/* Presentation only: existing forms own payment amounts, routes and submission. */
(function () {
    'use strict';
    function start() {
        var root = document.querySelector('#cp-payment-create, #cp-payment-editor');
        if (!root || root.dataset.cpReady) return;
        root.dataset.cpReady = 'true';
        var create = root.id === 'cp-payment-create';
        var header = root.querySelector(create ? '[data-cp-create-form]' : '#cp-header-form');
        if (!header || create && !header.querySelector('[data-cp-create-default]')) return;
        function field(name) { return header.querySelector('select[name="' + name + '"],input[name="' + name + '"],textarea[name="' + name + '"]'); }
        function value(name) { var control = field(name); return control ? String(control.value || '').trim() : ''; }
        function label(name) {
            var control = field(name);
            if (!control || !control.value || control.value === '-1') return '';
            return control.tagName === 'SELECT' ? (control.options[control.selectedIndex] || {}).textContent || '' : control.value;
        }
        function text(id, content) { var node = root.querySelector('#' + id); if (node) node.textContent = content; }
        function summary() {
            text('cp-summary-issuer', label('fc_csd_id') || 'Revisa el emisor');
            text('cp-summary-client', label('com_sucursal_id') || 'Revisa el cliente');
            text('cp-summary-date', value('fecha') || 'Revisa la fecha de emisión');
            var serie = value('serie'), folio = value('folio');
            text('cp-summary-folio', serie && folio && folio.indexOf(serie) !== 0 ? serie + '-' + folio : folio || serie || 'Complemento de pago');
        }
        var selectionMessage = 'Selecciona una opción para continuar.';
        function validateSelections() {
            root.querySelectorAll('form select').forEach(function (select) {
                if (select.disabled) return;
                if (select.required && select.value === '-1') {
                    if (!select.validity.customError) select.setCustomValidity(selectionMessage);
                } else if (select.validationMessage === selectionMessage) {
                    select.setCustomValidity('');
                }
            });
        }
        var summaryQueued = false;
        function updatePresentation() {
            // Validation must be synchronous: a submit can follow change immediately.
            validateSelections();
            if (summaryQueued) return;
            summaryQueued = true;
            window.setTimeout(function () { summaryQueued = false; summary(); }, 0);
        }
        function reveal(control) {
            for (var parent = control.parentElement; parent && parent !== root; parent = parent.parentElement) {
                if (parent.tagName === 'DETAILS') parent.open = true;
            }
        }
        function hasErrors(scope) {
            return !!scope.querySelector('.alert-danger,.has-error,.is-invalid,[aria-invalid="true"]') ||
                Array.prototype.some.call(scope.querySelectorAll('input,select,textarea'), function (control) {
                    return control.willValidate && !control.validity.valid;
                });
        }
        var invalidFocusQueued = false;
        root.addEventListener('invalid', function (event) {
            reveal(event.target);
            event.target.classList.add('cp-invalid');
            if (event.target.tagName === 'SELECT' && event.target.closest('.bootstrap-select')) {
                event.preventDefault();
                var toggle = event.target.closest('.bootstrap-select').querySelector('button.dropdown-toggle');
                if (toggle && !invalidFocusQueued) {
                    invalidFocusQueued = true;
                    window.setTimeout(function () { toggle.focus(); invalidFocusQueued = false; }, 0);
                }
            }
            var inPayment = event.target.closest('#cp-payment-capture');
            var status = root.querySelector(inPayment ? '#cp-payment-status' : create ? '#cp-create-status' : '#cp-editor-status');
            if (status) { status.textContent = 'Revisa el campo señalado antes de continuar.'; status.hidden = false; }
        }, true);
        root.addEventListener('input', function (event) { event.target.classList.remove('cp-invalid'); });
        root.addEventListener('change', updatePresentation);
        root.addEventListener('input', updatePresentation);
        if (window.jQuery) {
            window.jQuery(root).on('changed.bs.select.cpCapture change.cpCapture', 'select', updatePresentation);
            window.jQuery(document).on('ajaxComplete.cpCapture', updatePresentation);
        }
        validateSelections();
        summary();
        if (create) {
            var defaults = header.querySelector('[data-cp-create-default]');
            if (!defaults) return; // Custom includes retain their own layout and submit controls.
            defaults.querySelectorAll('[data-cp-secondary]').forEach(function (section) {
                var details = document.createElement('details');
                details.className = 'cp-disclosure cp-secondary-create';
                var heading = document.createElement('summary');
                heading.textContent = section.dataset.cpSecondary === 'document' ? 'Datos del comprobante · serie, folio y emisión' : 'Detalles fiscales y observaciones';
                section.before(details); details.append(heading, section);
                details.open = hasErrors(section);
            });
            var actions = defaults.querySelector('.fc-alta-actions');
            var review = root.querySelector('.cp-create-review');
            if (actions && review) {
                root.querySelector('#cp-create-submit').appendChild(actions);
                var help = defaults.querySelector('.cp-submit-help');
                if (help) root.querySelector('#cp-create-submit').appendChild(help);
                review.hidden = false;
                header.classList.add('cp-create-ready');
            }
            return;
        }
        var headerDetails = root.querySelector('#cp-header-details');
        headerDetails.open = hasErrors(header);
        root.querySelector('[data-cp-edit-header]').addEventListener('click', function (event) {
            event.preventDefault(); headerDetails.open = true; headerDetails.querySelector('summary').focus();
        });
        function signature() {
            return Array.prototype.filter.call(header.elements, function (control) {
                return control.name && !control.disabled && !control.readOnly && !/^(hidden|submit|button)$/i.test(control.type);
            }).map(function (control) { return control.name + ':' + control.value + ':' + !!control.checked; }).join('|');
        }
        var baseline = signature(), leaving = false;
        function dirty() { return signature() !== baseline; }
        function dirtyStatus() { root.querySelector('#cp-header-dirty').hidden = !dirty(); }
        header.addEventListener('input', dirtyStatus); header.addEventListener('change', dirtyStatus);
        if (window.jQuery) window.jQuery(header).on('changed.bs.select.cpDirty change.cpDirty', dirtyStatus);
        root.querySelectorAll('form').forEach(function (form) {
            form.addEventListener('submit', function (event) {
                if (event.defaultPrevented) return;
                if (form !== header && dirty() && !window.confirm('Hay cambios en los datos del complemento sin guardar. ¿Continuar sin guardarlos?')) {
                    event.preventDefault(); headerDetails.open = true; headerDetails.querySelector('summary').focus(); return;
                }
                leaving = true;
            });
        });
        window.addEventListener('beforeunload', function (event) { if (!leaving && dirty()) { event.preventDefault(); event.returnValue = ''; } });
        var capture = root.querySelector('#cp-payment-capture');
        if (!capture || typeof window.HTMLDialogElement === 'undefined') return;
        var canCapture = Array.prototype.some.call(capture.querySelectorAll('input[name],select[name],textarea[name]'), function (control) {
            if (control.type === 'hidden' || control.disabled || control.readOnly) return false;
            var picker = control.closest('.bootstrap-select');
            return control.getClientRects().length > 0 || !!(picker && picker.getClientRects().length);
        });
        var submit = capture.querySelector('button[type="submit"],input[type="submit"]');
        if (!canCapture || !submit || submit.disabled) return;
        var dialog = document.createElement('dialog');
        if (typeof dialog.showModal !== 'function') return;
        dialog.id = 'cp-payment-dialog'; dialog.className = 'cp-capture cp-capture-dialog';
        dialog.setAttribute('aria-labelledby', 'cp-payment-title'); dialog.setAttribute('aria-describedby', 'cp-payment-help');
        root.appendChild(dialog); dialog.appendChild(capture);
        var opener = null;
        function visible(node) { return !node.hidden && node.getClientRects().length > 0; }
        function focusable() {
            return Array.prototype.filter.call(dialog.querySelectorAll('button,input:not([type="hidden"]),select,textarea,a[href],[tabindex]'), function (node) {
                return !node.disabled && node.tabIndex >= 0 && visible(node);
            });
        }
        function focusFirst() {
            var targets = focusable();
            var first = targets.find(function (node) { return node.matches('input,select,textarea,.bootstrap-select button'); });
            if (first || targets[0]) (first || targets[0]).focus();
        }
        function prepareSelects() {
            if (!window.jQuery || !window.jQuery.fn.selectpicker) return;
            window.jQuery(capture).find('select').each(function () {
                var picker = window.jQuery(this).data('selectpicker');
                if (picker) {
                    picker.options.container = false;
                    window.jQuery(this).selectpicker('refresh');
                }
            });
        }
        root.querySelectorAll('[data-cp-open-payment]').forEach(function (button) {
            button.hidden = false;
            button.addEventListener('click', function () {
                opener = button; prepareSelects(); dialog.showModal(); focusFirst();
            });
        });
        capture.querySelectorAll('[data-cp-close-payment]').forEach(function (button) {
            button.hidden = false; button.addEventListener('click', function () { dialog.close(); });
        });
        dialog.addEventListener('close', function () {
            if (opener && visible(opener)) opener.focus();
            else { var fallback = root.querySelector('[data-cp-open-payment]'); if (fallback && visible(fallback)) fallback.focus(); }
        });
        dialog.addEventListener('cancel', function (event) {
            var openPicker = dialog.querySelector('.bootstrap-select.open,.bootstrap-select.show');
            if (openPicker && window.jQuery) {
                event.preventDefault(); window.jQuery(openPicker).removeClass('open show');
                var toggle = openPicker.querySelector('button'); if (toggle) { toggle.setAttribute('aria-expanded', 'false'); toggle.focus(); }
            }
        });
        dialog.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                event.preventDefault();
                event.stopPropagation();
                var openPicker = dialog.querySelector('.bootstrap-select.open,.bootstrap-select.show');
                if (openPicker) {
                    openPicker.classList.remove('open', 'show');
                    var toggle = openPicker.querySelector('button.dropdown-toggle');
                    if (toggle) { toggle.setAttribute('aria-expanded', 'false'); toggle.focus(); }
                } else dialog.close();
                return;
            }
            if (event.key !== 'Tab') return;
            var targets = focusable(); if (!targets.length) return;
            var first = targets[0], last = targets[targets.length - 1];
            if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
            else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
        }, true);
        capture.addEventListener('invalid', function () { if (!dialog.open) dialog.showModal(); }, true);
        if (hasErrors(capture)) { prepareSelects(); dialog.showModal(); focusFirst(); }
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
}());
