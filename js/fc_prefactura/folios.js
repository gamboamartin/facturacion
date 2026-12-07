(function () {
    'use strict';
    function iniciar() {
        const root = document.getElementById('fc-prefactura');
        if (!root || root.dataset.pfFoliosReady === '1') return;
        root.dataset.pfFoliosReady = '1';
        const form = root.querySelector('#pf-folios-form');
        if (!form) return;
        const prefijo = form.querySelector('#pf-folio-prefijo');
        const inicial = form.querySelector('#pf-folio-inicial');
        const preview = root.querySelector('#pf-folio-preview');
        const boton = form.querySelector('#pf-folios-save');
        const estado = form.querySelector('#pf-folios-status');
        let enviando = false;
        const normalizar = valor => valor.trim().replace(/[a-z]/g, letra => letra.toUpperCase());
        function actualizar(normalizarCampo) {
            if (normalizarCampo) {
                const posicion = prefijo.selectionStart;
                prefijo.value = normalizar(prefijo.value);
                if (posicion !== null) prefijo.setSelectionRange(Math.min(posicion, prefijo.value.length), Math.min(posicion, prefijo.value.length));
            }
            const texto = normalizar(prefijo.value);
            const numero = inicial.value.trim();
            const valido = /^[A-Z0-9][A-Z0-9_-]{0,11}$/.test(texto) && /^[1-9][0-9]{0,8}$/.test(numero);
            preview.textContent = valido ? texto + numero.padStart(6, '0') : 'Revisa los datos';
            return valido;
        }
        prefijo.addEventListener('input', () => actualizar(true));
        prefijo.addEventListener('blur', () => actualizar(true));
        inicial.addEventListener('input', () => actualizar(false));
        form.addEventListener('submit', event => {
            if (enviando) { event.preventDefault(); return; }
            if (!actualizar(true) || !form.reportValidity()) {
                event.preventDefault();
                estado.textContent = 'Revisa el prefijo y el consecutivo antes de guardar.';
                return;
            }
            enviando = true;
            boton.disabled = true;
            boton.textContent = 'Guardando configuración…';
            estado.textContent = 'Guardando. La numeración existente no se modificará.';
        });
        actualizar(false);
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', iniciar, {once:true});
    else iniciar();
}());
