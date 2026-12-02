/* Organización visual del editor; los formularios y las acciones conservan sus contratos. */
(function () {
    'use strict';
    function iniciarEditor() {
        const editor = document.getElementById('vista_fc_factura_modifica');
        if (!editor || !editor.classList.contains('fc-editor')) return;
        const headerForm = editor.querySelector('#fc-header-form');
        const datos = editor.querySelector('#fc-document-details');
        const rows = editor.querySelector('#row-partida');
        const status = editor.querySelector('#fc-editor-status');
        const notice = editor.querySelector('#fc-header-dirty');
        let enviandoCabecera = false;
        function anunciar(texto) { if (status) { status.textContent = texto; status.hidden = false; } }
        function campo(nombre) { return headerForm ? headerForm.querySelector('[name="' + nombre + '"]') : null; }
        function valor(nombre) { const input = campo(nombre); return input ? input.value : ''; }
        function etiqueta(nombre) {
            const input = campo(nombre);
            return input && input.tagName === 'SELECT' && input.selectedIndex >= 0
                ? input.options[input.selectedIndex].textContent.trim() : (input ? input.value : '');
        }
        function escribir(id, texto) { const node = editor.querySelector('#' + id); if (node) node.textContent = texto; }
        function firmaCabecera() {
            return headerForm ? JSON.stringify(Array.from(headerForm.elements)
                .filter(function (input) { return input.name && !input.disabled && !input.readOnly && !['hidden', 'submit', 'button'].includes(input.type); })
                .map(function (input) { return [input.name, input.value]; })) : '';
        }
        const cabeceraGuardada = firmaCabecera();
        function hayCambios() { return firmaCabecera() !== cabeceraGuardada; }
        function actualizarResumen() {
            escribir('fc-summary-client', etiqueta('com_sucursal_id') || 'Revisa el cliente en los datos de la factura');
            const serie = valor('serie');
            const folio = valor('folio');
            escribir('fc-summary-folio', serie && folio && !folio.startsWith(serie + '-') && folio !== serie ? serie + '-' + folio : (folio || serie || 'Sin folio'));
            escribir('fc-summary-payment', [etiqueta('cat_sat_metodo_pago_id'), etiqueta('cat_sat_forma_pago_id')].filter(Boolean).join(' · '));
            const total = valor('total');
            const moneda = campo('cat_sat_moneda_id');
            const selected = moneda && moneda.selectedIndex >= 0 ? moneda.options[moneda.selectedIndex] : null;
            const codigoMoneda = selected ? selected.getAttribute('data-cat_sat_moneda_codigo') : '';
            let totalVisible = total || '—';
            if (total !== '' && Number.isFinite(Number(total))) {
                totalVisible = Number(total).toLocaleString('es-MX', {minimumFractionDigits: 2, maximumFractionDigits: 2});
                if (codigoMoneda && /^[A-Z]{3}$/.test(codigoMoneda)) totalVisible += ' ' + codigoMoneda;
            }
            escribir('fc-summary-total', totalVisible);
            const lineForm = editor.querySelector('#frm-partida');
            const selectedProduct = lineForm ? lineForm.querySelector('#com_producto_id') : null;
            if (lineForm && selectedProduct && /^[1-9][0-9]*$/.test(selectedProduct.value)) {
                const unidad = lineForm.querySelector('#unidad');
                const impuesto = lineForm.querySelector('#cat_sat_obj_imp_id');
                const configuracion = lineForm.querySelector('#cat_sat_conf_imps_id');
                const labels = [unidad ? unidad.value : '', impuesto && impuesto.selectedIndex >= 0 ? impuesto.options[impuesto.selectedIndex].textContent.trim() : '', configuracion && configuracion.selectedIndex >= 0 ? configuracion.options[configuracion.selectedIndex].textContent.trim() : ''];
                escribir('fc-line-config-summary', labels.filter(Boolean).join(' · ') || 'Revisa la configuración del producto');
            } else escribir('fc-line-config-summary', 'Revisa la configuración del producto');
            const cantidad = rows ? rows.querySelectorAll('.data-partida').length : 0;
            escribir('fc-partida-count', String(cantidad));
            escribir('fc-summary-count', cantidad + (cantidad === 1 ? ' concepto en la factura' : ' conceptos en la factura'));
            const empty = editor.querySelector('#fc-lines-empty');
            if (empty) empty.hidden = cantidad > 0;
            if (notice) notice.hidden = !hayCambios();
            if (rows) rows.querySelectorAll('input').forEach(function (input) {
                if (input.hasAttribute('aria-label') || input.labels.length) return;
                const nombres = {descripcion: 'Descripción del concepto', cantidad: 'Cantidad', valor_unitario: 'Valor unitario', descuento: 'Descuento'};
                input.setAttribute('aria-label', nombres[input.name] || 'Importe del concepto');
            });
        }
        if (datos) {
            datos.open = Boolean(datos.querySelector('.has-error, .alert-danger, [aria-invalid="true"]') || (headerForm && Array.from(headerForm.elements).some(function (input) { return input.willValidate && !input.validity.valid; })));
        }
        const acciones = editor.querySelector('#fc-secondary-actions');
        const primary = editor.querySelector('#fc-primary-action');
        if (acciones && primary) {
            const timbrar = Array.from(acciones.querySelectorAll('a[href]')).find(function (link) {
                try {
                    const url = new URL(link.href, window.location.href);
                    return url.searchParams.get('accion') === 'timbra_xml' && url.searchParams.get('seccion') === 'fc_factura';
                } catch (_) { return false; }
            });
            if (timbrar) {
                primary.appendChild(timbrar);
                timbrar.classList.add('fc-editor-issue');
                const finish = editor.querySelector('.fc-editor-finish');
                if (finish) finish.hidden = false;
            } else {
                const finish = editor.querySelector('.fc-editor-finish');
                if (finish) finish.hidden = true;
            }
            acciones.open = false;
        }
        editor.querySelectorAll('[data-fc-edit-header]').forEach(function (link) {
            link.addEventListener('click', function (event) {
                event.preventDefault();
                if (datos) { datos.open = true; datos.querySelector('summary').focus(); datos.scrollIntoView({block: 'start'}); }
            });
        });
        if (headerForm) {
            headerForm.addEventListener('input', actualizarResumen);
            headerForm.addEventListener('change', actualizarResumen);
            headerForm.addEventListener('submit', function () { enviandoCabecera = true; });
            headerForm.addEventListener('invalid', function () { if (datos) datos.open = true; }, true);
        }
        // Evita abandonar cambios de cabecera; los conceptos siguen su guardado individual nativo.
        editor.addEventListener('click', function (event) {
            const link = event.target.closest('a[href]');
            if (!link || link.hasAttribute('data-fc-edit-header') || !hayCambios()) return;
            if (!window.confirm('Tienes cambios sin guardar en los datos de la factura. ¿Quieres salir sin guardarlos?')) {
                event.preventDefault();
                event.stopImmediatePropagation();
                if (datos) datos.open = true;
            }
        }, true);
        window.addEventListener('beforeunload', function (event) {
            if (!enviandoCabecera && hayCambios()) { event.preventDefault(); event.returnValue = ''; }
        });

        const panel = editor.querySelector('#fc-partida-panel');
        const addButton = panel ? panel.querySelector('#btn-alta-partida') : null;
        const product = panel ? panel.querySelector('#com_producto_id') : null;
        const fiscalDetails = panel ? panel.querySelector('#fc-line-options') : null;
        if (panel) {
            panel.addEventListener('change', actualizarResumen);
            panel.addEventListener('invalid', function (event) { const section = event.target.closest('details'); if (section) section.open = true; }, true);
        }
        const canCapture = panel && addButton && !addButton.disabled && product && !product.disabled;
        let dialog = null;
        let volverA = null;
        if (canCapture && typeof HTMLDialogElement !== 'undefined' && typeof HTMLDialogElement.prototype.showModal === 'function') {
            dialog = document.createElement('dialog');
            dialog.id = 'fc-partida-dialog';
            dialog.className = 'fc-editor-dialog';
            dialog.setAttribute('aria-labelledby', 'fc-partida-title');
            dialog.setAttribute('aria-describedby', 'fc-partida-help');
            // El diálogo permanece dentro del editor para conservar estilos y selectores delegados.
            editor.appendChild(dialog);
            dialog.appendChild(panel);
            if (fiscalDetails && !fiscalDetails.querySelector('.has-error, [aria-invalid="true"]')) fiscalDetails.open = false;
            panel.querySelectorAll('[data-fc-close-partida]').forEach(function (button) {
                button.hidden = false;
                button.addEventListener('click', function () { dialog.close(); });
            });
            editor.querySelectorAll('[data-fc-open-partida]').forEach(function (button) {
                button.hidden = false;
                button.addEventListener('click', function () {
                    volverA = button;
                    const error = panel.querySelector('#fc-partida-status');
                    if (error) { error.textContent = ''; error.hidden = true; }
                    dialog.showModal();
                    const toggle = panel.querySelector('.fc-field-com_producto_id .dropdown-toggle');
                    (toggle || product).focus();
                });
            });
            dialog.addEventListener('close', function () {
                const target = volverA && volverA.isConnected && volverA.getClientRects().length
                    ? volverA : Array.from(editor.querySelectorAll('[data-fc-open-partida]')).find(function (button) { return button.getClientRects().length; });
                if (target) target.focus();
            });
            // El selector heredado intercepta Escape; conserva la salida y el ciclo de foco del modal.
            dialog.addEventListener('keydown', function (event) {
                if (event.key === 'Escape') {
                    event.preventDefault();
                    event.stopPropagation();
                    const opened = dialog.querySelector('.bootstrap-select.open, .bootstrap-select.show');
                    const toggle = opened ? opened.querySelector('.dropdown-toggle') : null;
                    if (toggle) { toggle.click(); toggle.focus(); }
                    else dialog.close();
                } else if (event.key === 'Tab') {
                    const focusables = Array.from(dialog.querySelectorAll('a[href], button, input, select, textarea, [tabindex]'))
                        .filter(function (node) { return !node.disabled && node.tabIndex >= 0 && node.getClientRects().length; });
                    const first = focusables[0];
                    const last = focusables[focusables.length - 1];
                    if (first && event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
                    else if (last && !event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
                }
            }, true);
            // Bootstrap-select debe desplegar dentro del top-layer, nunca en document.body.
            if (window.jQuery) {
                window.jQuery(panel).find('select').each(function () {
                    const picker = window.jQuery(this).data('selectpicker');
                    if (picker && picker.options) picker.options.container = false;
                    window.jQuery(this).data('container', false).removeAttr('data-container');
                });
            }
            panel.querySelector('#frm-partida').addEventListener('submit', function (event) {
                event.preventDefault();
                if (!addButton.disabled) addButton.click();
            });
        }
        document.addEventListener('fc:partida-agregada', function () {
            actualizarResumen();
            if (dialog && dialog.open) dialog.close();
            anunciar('Concepto agregado. Revisa las partidas y el total de tu factura.');
        });
        document.addEventListener('fc:partida-error', function (event) {
            const mensaje = event.detail && event.detail.mensaje ? event.detail.mensaje : 'No se pudo agregar el concepto. Revisa los datos e inténtalo de nuevo.';
            const error = panel ? panel.querySelector('#fc-partida-status') : null;
            if (fiscalDetails) fiscalDetails.open = true;
            if (error) { error.textContent = mensaje; error.hidden = false; }
            if (!dialog || !dialog.open) anunciar(mensaje);
        });
        if (rows) new MutationObserver(actualizarResumen).observe(rows, {childList: true, subtree: true, characterData: true});
        // El flujo heredado actualiza importes con jQuery.val(), sin emitir input/change.
        if (window.jQuery) {
            window.jQuery(document).on('ajaxComplete.fcEditor', actualizarResumen);
            // Selectpicker y el autollenado heredado también emiten cambios sintéticos de jQuery.
            window.jQuery(editor).on('change.fcEditor changed.bs.select.fcEditor', '#fc-header-form input, #fc-header-form select, #fc-header-form textarea, #frm-partida input, #frm-partida select', function () {
                window.setTimeout(actualizarResumen, 0);
            });
        }
        actualizarResumen();
        editor.classList.add('fc-editor-enhanced');
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', iniciarEditor);
    else iniciarEditor();
})();
