(() => {
    'use strict';
    if (document.documentElement.dataset.evSubmitReady === '1') return;
    document.documentElement.dataset.evSubmitReady = '1';

    const mostrarError = (grupo, mensaje) => {
        const error = grupo.querySelector('[data-ev-submit-error]');
        error.textContent = mensaje;
        error.hidden = !mensaje;
        if (mensaje) {
            error.tabIndex = -1;
            error.focus();
        }
    };

    document.addEventListener('change', event => {
        const campo = event.target;
        if (campo.matches('[data-ev-submit-input]')) mostrarError(campo.closest('[data-ev-submit-files]'), '');
    });

    document.addEventListener('submit', event => {
        const formulario = event.target;
        const grupo = formulario.querySelector('[data-ev-submit-files]:not(:disabled)');
        let total = formulario.querySelector('[data-ev-submit-count]');
        if (!grupo) {
            if (total) total.remove();
            return;
        }
        const campos = Array.from(grupo.querySelectorAll('[data-ev-submit-input]'));
        const archivos = campos.flatMap(campo => Array.from(campo.files));
        let mensaje = '';
        if (grupo.querySelector('[data-ev-submit-blocked]')) {
            mensaje = 'No se puede enviar sin los adjuntos obligatorios. La carga no está disponible.';
        } else if (campos.some(campo => campo.files.length < Number(campo.dataset.evMin || 0))) {
            mensaje = 'Completa el mínimo de archivos requerido en cada etapa antes de enviar.';
        } else if (archivos.length > Number(grupo.dataset.evMaxFiles)) {
            mensaje = 'El envío admite un máximo de '+grupo.dataset.evMaxFiles+' archivos.';
        } else if (archivos.some(archivo => archivo.size < 1 || archivo.size > Number(grupo.dataset.evMaxFile))) {
            mensaje = 'Revisa el tamaño de cada archivo. El límite aparece al inicio de los adjuntos.';
        } else if (archivos.reduce((acumulado, archivo) => acumulado + archivo.size, 0) > Number(grupo.dataset.evMaxBatch)) {
            mensaje = 'Los archivos seleccionados superan el tamaño total permitido por envío.';
        }
        if (mensaje) {
            event.preventDefault();
            event.stopImmediatePropagation();
            mostrarError(grupo, mensaje);
            return;
        }
        if (!total) {
            total = document.createElement('input');
            total.type = 'hidden';
            total.name = 'evidencias_esperadas';
            total.dataset.evSubmitCount = '';
            formulario.append(total);
        }
        total.value = String(archivos.length);
    }, true);
})();
