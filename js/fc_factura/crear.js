/* Alta progresiva: organiza los controles existentes sin alterar sus datos ni rutas. */
(function () {
    'use strict';
    function iniciarAlta() {
        const vista = document.getElementById('vista_fc_factura_alta');
        const form = vista ? vista.querySelector('[data-fc-create-form]') : null;
        if (!form || !form.querySelector('[data-fc-create-default]')) return;
        const estado = vista.querySelector('#fc-create-status');
        function control(nombre) { return form.elements.namedItem(nombre); }
        function etiqueta(nombre, vacio) {
            const input = control(nombre);
            if (!input || input.disabled && input.value === '') return vacio;
            if (input.tagName === 'SELECT') {
                const opcion = input.selectedIndex >= 0 ? input.options[input.selectedIndex] : null;
                return opcion && input.value !== '' && input.value !== '-1' ? opcion.textContent.trim() : vacio;
            }
            return input.value || vacio;
        }
        function escribir(id, texto) { const node = vista.querySelector('#' + id); if (node) node.textContent = texto; }
        function actualizar() {
            const mensajeSeleccion = 'Selecciona una opción para continuar.';
            form.querySelectorAll('select[required]').forEach(function (select) {
                if (!select.disabled && select.value === '-1') {
                    if (!select.validity.customError) select.setCustomValidity(mensajeSeleccion);
                } else if (select.validationMessage === mensajeSeleccion) {
                    select.setCustomValidity('');
                }
            });
            escribir('fc-create-summary-issuer', etiqueta('fc_csd_id', 'Selecciona la empresa que factura'));
            escribir('fc-create-summary-client', etiqueta('com_sucursal_id', 'Selecciona a quién vas a facturar'));
            escribir('fc-create-summary-date', etiqueta('fecha', 'Revisa la fecha del comprobante'));
            const pagos = [etiqueta('cat_sat_metodo_pago_id', ''), etiqueta('cat_sat_forma_pago_id', '')].filter(Boolean);
            escribir('fc-create-summary-payment', pagos.join(' · ') || 'Revisa la forma y el método de pago');
            escribir('fc-create-comprobante-summary', [etiqueta('fecha', ''), etiqueta('cat_sat_tipo_de_comprobante_id', '')].filter(Boolean).join(' · ') || 'Fecha, serie y tipo de comprobante');
            escribir('fc-create-pago-summary', pagos.join(' · ') || 'Forma de pago, moneda y uso del CFDI');
            form.querySelectorAll('.fc-create-invalid').forEach(function (field) {
                if (!field.querySelector(':invalid')) field.classList.remove('fc-create-invalid');
            });
        }
        function refrescarSelects(contenedor) {
            if (!window.jQuery || !window.jQuery.fn.selectpicker) return;
            window.jQuery(contenedor).find('select').each(function () {
                if (window.jQuery(this).data('selectpicker')) window.jQuery(this).selectpicker('refresh');
            });
        }
        function desplegable(contenido, id, titulo, ayuda) {
            if (!contenido) return null;
            const detalles = document.createElement('details');
            detalles.id = id;
            detalles.className = 'fc-create-disclosure';
            const resumen = document.createElement('summary');
            const nombre = document.createElement('strong');
            nombre.textContent = titulo;
            const descripcion = document.createElement('span');
            descripcion.id = id + '-summary';
            descripcion.textContent = ayuda;
            resumen.append(nombre, descripcion);
            contenido.before(detalles);
            detalles.append(resumen, contenido);
            detalles.open = Boolean(contenido.querySelector('.has-error, .alert-danger, [aria-invalid="true"]'));
            detalles.addEventListener('toggle', function () { if (detalles.open) refrescarSelects(detalles); });
            return detalles;
        }
        // La inclusión personalizada permanece intacta; estas secciones son las del formulario estándar.
        desplegable(form.querySelector('.fc-capture-comprobante'), 'fc-create-comprobante', 'Datos del comprobante', 'Fecha, serie y tipo de comprobante');
        desplegable(form.querySelector('.fc-capture-pago'), 'fc-create-pago', 'Pago y datos fiscales', 'Forma de pago, moneda y uso del CFDI');
        const participantes = form.querySelector('.fc-capture-participantes');
        const plantilla = participantes ? participantes.querySelector('.fc-field-plantillas') : null;
        if (plantilla) {
            const grid = plantilla.parentElement;
            grid.appendChild(plantilla);
            desplegable(plantilla, 'fc-create-template', 'Usar una plantilla', 'Opcional: partir de una factura guardada como plantilla');
        }
        const layout = form.querySelector('#fc-create-layout-product');
        if (layout && participantes) participantes.after(layout);
        const review = form.querySelector('.fc-create-review');
        const submitHost = form.querySelector('#fc-create-submit');
        const actions = form.querySelector('[data-fc-create-default] .fc-alta-actions');
        if (review && submitHost && actions) {
            submitHost.appendChild(actions);
            review.hidden = false;
            vista.classList.add('fc-create-ready');
        }
        form.addEventListener('input', actualizar);
        form.addEventListener('change', actualizar);
        form.addEventListener('invalid', function (event) {
            let parent = event.target.parentElement;
            while (parent && parent !== form) { if (parent.tagName === 'DETAILS') parent.open = true; parent = parent.parentElement; }
            const field = event.target.closest('.fc-capture-field');
            if (field) field.classList.add('fc-create-invalid');
            if (estado) { estado.hidden = false; estado.textContent = 'Revisa los campos indicados para continuar con la factura.'; }
            refrescarSelects(event.target.closest('details') || form);
        }, true);
        if (window.jQuery) {
            window.jQuery(form).on('change.fcCreate changed.bs.select.fcCreate', 'input, select, textarea', function () { actualizar(); window.setTimeout(actualizar, 0); });
            window.jQuery(document).on('ajaxComplete.fcCreate', actualizar);
            window.jQuery(form.querySelector('#myModal')).on('show.bs.modal.fcCreate', function () {
                const pago = form.querySelector('#fc-create-pago');
                if (pago) { pago.open = true; refrescarSelects(pago); }
            }).on('hidden.bs.modal.fcCreate', function () {
                const pago = form.querySelector('#fc-create-pago');
                if (pago) { pago.open = true; refrescarSelects(pago); }
                window.setTimeout(function () {
                    const forma = control('cat_sat_forma_pago_id');
                    if (!forma || forma.disabled) return;
                    const picker = forma.closest('.bootstrap-select');
                    const toggle = picker ? picker.querySelector('.dropdown-toggle') : null;
                    (toggle || forma).focus();
                }, 0);
            });
        }
        actualizar();
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', iniciarAlta);
    else iniciarAlta();
})();
