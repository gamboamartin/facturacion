(function () {
    'use strict';
    const panel = document.querySelector('[data-fcr-panel]');
    if (!panel || panel.dataset.fcrReady === '1') return;
    panel.dataset.fcrReady = '1';
    const evidence = panel.querySelector('#fcr-evidencias');
    const openEvidence = panel.querySelector('[data-fcr-open-files]');
    if (openEvidence && evidence) openEvidence.addEventListener('click', () => { evidence.open = true; });
    const request = panel.querySelector('[data-fcr-request]');
    const openRequest = panel.querySelector('[data-fcr-request-open]');
    if (openRequest && request) openRequest.addEventListener('click', () => {
        request.open = true;
        const input = request.querySelector('textarea');
        if (input) { input.focus(); request.scrollIntoView({block:'nearest',behavior:matchMedia('(prefers-reduced-motion: reduce)').matches?'auto':'smooth'}); }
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
    panel.querySelectorAll('[data-fcr-submit]').forEach(form => {
        form.addEventListener('submit', event => {
            const input = form.querySelector('textarea[name="motivo"]');
            if (input) { input.setCustomValidity(input.value.trim().length < 20 ? 'Explica el motivo con al menos 20 caracteres.' : ''); }
            if (!form.checkValidity()) { event.preventDefault(); form.reportValidity(); return; }
            const status = form.querySelector('[data-fcr-submit-status]');
            if (status) status.textContent = 'Registrando la solicitud. Espera la confirmación…';
            form.querySelectorAll('button[type="submit"]').forEach(button => { button.disabled = true; });
        });
        const input = form.querySelector('textarea[name="motivo"]');
        if (input) input.addEventListener('input', () => input.setCustomValidity(''));
    });
}());
