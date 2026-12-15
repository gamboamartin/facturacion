(function () {
    'use strict';
    const panel = document.querySelector('[data-fcr-panel]');
    if (!panel || panel.dataset.fcrReady === '1') return;
    panel.dataset.fcrReady = '1';
    const evidence = panel.querySelector('#fcr-evidencias');
    const openEvidence = panel.querySelector('[data-fcr-open-files]');
    if (openEvidence && evidence) openEvidence.addEventListener('click', () => { evidence.open = true; });
    panel.querySelectorAll('[data-fcr-request-open]').forEach(button => {
        const request = document.getElementById(button.dataset.fcrRequestOpen);
        if (!request || !panel.contains(request)) return;
        button.addEventListener('click', () => {
            request.open = true;
            const input = request.querySelector('[data-fcr-proposal-select], textarea');
            if (input) input.focus({preventScroll: true});
            request.scrollIntoView({
                block: 'nearest',
                behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth'
            });
        });
    });
    const unsaved = panel.querySelector('[data-fcr-unsaved]');
    const badge = panel.querySelector('[data-fcr-status]');
    const headers = new Set(['fc_csd_id','com_sucursal_id','dp_calle_pertenece_id','cat_sat_forma_pago_id','cat_sat_metodo_pago_id','cat_sat_moneda_id','com_tipo_cambio_id','cat_sat_uso_cfdi_id','cat_sat_tipo_de_comprobante_id','cat_sat_regimen_fiscal_id','fecha','exportacion','global_periodicidad','global_meses','global_anio','com_tipo_producto_id']);
    const lines = new Set(['com_producto_id','descripcion','cantidad','valor_unitario','descuento','cat_sat_obj_imp_id','fc_conf_traslado_id','fc_conf_retenido_id','cat_sat_unidad_id','cuenta_predial','predial']);
    const changed = event => {
        const input = event.target;
        if (!input || !input.closest) return;
        const significant = (input.closest('#fc-header-form') && headers.has(input.name)) || (input.closest('#row-partida, #frm-partida') && lines.has(input.name));
        if (!significant) return;
        if (unsaved) unsaved.hidden = false;
        if (badge) { badge.textContent = 'Revisión por comprobar'; badge.classList.remove('fcr-status-ok'); }
    };
    document.addEventListener('input', changed);
    document.addEventListener('change', changed);
    if (window.jQuery) window.jQuery(document).on('change.fcrRevision', '#fc-header-form :input, #row-partida :input, #frm-partida :input', changed);
    const formatoEstimado = new Intl.NumberFormat('es-MX', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
        signDisplay: 'exceptZero'
    });
    const hayAjustes = form => Array.from(form.querySelectorAll('[data-fcr-proposal-value]:enabled'))
        .some(input => Number(input.value) !== Number(input.defaultValue));

    panel.querySelectorAll('[data-fcr-proposal-line]').forEach(linea => {
        const selector = linea.querySelector('[data-fcr-proposal-select]');
        const campos = Array.from(linea.querySelectorAll('[data-fcr-proposal-value]'));
        const estimado = linea.querySelector('[data-fcr-proposal-estimate]');
        const salida = estimado.querySelector('output');
        const [cantidad, precio, descuento] = campos;
        const anterior = Number(cantidad.defaultValue) * Number(precio.defaultValue) - Number(descuento.defaultValue);

        const actualizar = () => {
            campos.forEach(input => { input.disabled = !selector.checked; });
            estimado.hidden = !selector.checked || campos.some(input => !input.validity.valid);
            if (estimado.hidden) return;
            const propuesto = Number(cantidad.value) * Number(precio.value) - Number(descuento.value);
            salida.value = formatoEstimado.format(propuesto - anterior);
        };

        selector.closest('label').hidden = false;
        selector.addEventListener('change', actualizar);
        linea.addEventListener('input', actualizar);
        actualizar();
    });

    panel.querySelectorAll('[data-fcr-submit]').forEach(form => {
        form.addEventListener('submit', event => {
            const input = form.querySelector('textarea[name="motivo"]');
            if (input) { input.setCustomValidity(input.value.trim().length < 20 ? 'Explica el motivo con al menos 20 caracteres.' : ''); }
            if (!form.checkValidity()) { event.preventDefault(); form.reportValidity(); return; }
            const status = form.querySelector('[data-fcr-submit-status]');
            if (form.matches('[data-fcr-proposal]') && !hayAjustes(form)) {
                event.preventDefault();
                status.textContent = 'Selecciona una partida y cambia al menos un valor.';
                return;
            }
            if (status) status.textContent = 'Registrando la solicitud. Espera la confirmación…';
            form.querySelectorAll('button[type="submit"]').forEach(button => { button.disabled = true; });
        });
        const input = form.querySelector('textarea[name="motivo"]');
        if (input) input.addEventListener('input', () => input.setCustomValidity(''));
    });
}());
