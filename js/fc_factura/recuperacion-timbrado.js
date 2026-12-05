(function () {
    'use strict';
    function iniciar() {
        document.querySelectorAll('[data-fc-recuperacion]').forEach(function (root) {
            if (root.dataset.iniciado === '1') return;
            root.dataset.iniciado = '1';
            if (window.location.hash === '#fc-recuperacion') root.open = true;
            const el = function (name) { return root.querySelector('[data-recuperacion-' + name + ']'); };
            const aviso = function (text) { el('aviso').textContent = text; };
            let config, endpoint, intento = '', intentoExcepcion = '', ocupado = false;
            try {
                config = JSON.parse(el('config').textContent);
                endpoint = new URL(config.url, window.location.href);
                if (endpoint.origin !== window.location.origin || !/^https?:$/.test(endpoint.protocol)
                    || !/^[1-9][0-9]*$/.test(String(config.factura_id)) || !config.csrf) throw new Error();
                endpoint.searchParams.set('registro_id', String(config.factura_id));
                endpoint.searchParams.set('header', '0'); endpoint.searchParams.set('ws', '1');
            } catch (_) { aviso('No se pudo preparar la revisión. Actualiza la pantalla.'); return; }
            function invalidar() {
                intento = ''; el('confirmar').checked = false; el('reiniciar').disabled = true;
                el('confirmacion').hidden = true;
                intentoExcepcion = '';
                if (el('excepcion')) { el('excepcion').hidden = true; el('aceptar-riesgo').checked = false; el('autorizar').disabled = true; }
            }
            function dato(lista, titulo, valor) {
                const term = document.createElement('dt'), description = document.createElement('dd');
                term.textContent = titulo;
                if (titulo === 'Intento') { const code = document.createElement('code'); code.textContent = String(valor || 'Sin registro'); description.append(code); }
                else description.textContent = String(valor || 'Sin registro');
                lista.append(term, description);
            }
            function mostrar(data) {
                invalidar(); el('datos').replaceChildren(); el('historial').replaceChildren();
                el('resultado').hidden = false;
                dato(el('datos'), 'Serie', data.serie);
                dato(el('datos'), 'Folio', data.folio);
                dato(el('datos'), 'Intento', data.intento);
                dato(el('datos'), 'Estado', data.estado);
                dato(el('datos'), 'Código', data.codigo); dato(el('datos'), 'Resultado', data.mensaje);
                dato(el('datos'), 'UUID', data.uuid); dato(el('datos'), 'Verificación', data.motivo);
                (Array.isArray(data.historial) ? data.historial : []).forEach(function (item) {
                    const li = document.createElement('li');
                    li.textContent = [item.fecha_alta || item.fecha || '', item.evento || '', item.estado || '', item.codigo || '', item.mensaje || ''].filter(Boolean).join(' · ');
                    el('historial').append(li);
                });
                const evidencia = data.evidencia || {};
                if (data.puede_reinicializar === true && data.ocupada === false && data.estado === 'revision_requerida'
                        && evidencia.confirmado_no_emitido === true
                        && !data.uuid && typeof data.intento === 'string' && data.intento.length === 32
                        && /^[a-f0-9]{32}$/.test(data.intento) && !data.reinicializado) {
                    intento = data.intento; el('confirmacion').hidden = false;
                }
                if (el('excepcion') && config.permite_excepcion === true && data.puede_autorizar_excepcion === true
                    && data.ocupada === false && data.estado === 'revision_requerida' && !data.uuid
                    && evidencia.confirmado_no_emitido === false && typeof data.intento === 'string'
                    && data.intento.length === 32 && /^[a-f0-9]{32}$/.test(data.intento) && !data.reinicializado && !data.excepcion_autorizada) {
                    intentoExcepcion = data.intento;
                    el('excepcion').hidden = false;
                }
                if (data.excepcion_autorizada === true) {
                    aviso('Autorización registrada. No se envió al PAC. Revisa la factura y utiliza Timbrar cuando corresponda para realizar un nuevo intento manual.');
                    return;
                }
                aviso(data.reinicializado ? 'Solicitud reiniciada. Revisa la factura y utiliza Timbrar cuando corresponda; no se realizó ningún envío.' : 'Revisión actualizada. Si hay incertidumbre o evidencia fiscal, no repitas el timbrado.');
            }
            async function ejecutar(operacion) {
                if (ocupado || (operacion === 'reinicializar' && (!intento || !el('confirmar').checked))) return;
                if (operacion === 'autorizar_excepcion' && (!intentoExcepcion || !el('aceptar-riesgo').checked
                    || !el('excepcion-form').reportValidity() || el('motivo').value.trim().length < 20)) return;
                const anterior = operacion === 'autorizar_excepcion' ? intentoExcepcion : intento;
                const motivo = el('motivo') ? el('motivo').value.trim() : '';
                ocupado = true; invalidar(); el('consultar').disabled = true;
                aviso('Consultando el estado de la solicitud…');
                const body = new URLSearchParams({recuperacion_operacion: operacion, csrf: config.csrf});
                if (operacion === 'reinicializar' || operacion === 'autorizar_excepcion') { body.set('intento', anterior); body.set('confirmar', '1'); }
                if (operacion === 'autorizar_excepcion') { body.set('motivo', motivo); body.set('aceptar_riesgo', '1'); }
                try {
                    const response = await fetch(endpoint.href, {method: 'POST', credentials: 'same-origin', cache: 'no-store', body: body});
                    const result = await response.json();
                    if (!response.ok || result.ok !== true || !result.datos) throw new Error(result.mensaje || 'No se pudo confirmar el estado.');
                    mostrar(result.datos);
                } catch (_) {
                    invalidar(); el('resultado').hidden = true;
                    aviso('No se pudo confirmar el resultado. Consulta nuevamente antes de intentar timbrar.');
                } finally { ocupado = false; el('consultar').disabled = false; }
            }
            if (el('excepcion-form')) {
                function actualizarExcepcion() {
                    const motivo = el('motivo').value.trim();
                    const length = Array.from(motivo).length;
                    const control = /[\p{Cc}\p{Cf}\p{Zl}\p{Zp}]/u.test(el('motivo').value);
                    el('motivo').setCustomValidity(control ? 'Escribe el motivo en una sola línea, sin caracteres de control.' : '');
                    el('autorizar').disabled = ocupado || !intentoExcepcion || !el('aceptar-riesgo').checked || control || length < 20 || length > 400;
                }
                el('motivo').addEventListener('input', actualizarExcepcion);
                el('aceptar-riesgo').addEventListener('change', actualizarExcepcion);
                el('excepcion-form').addEventListener('submit', function (event) { event.preventDefault(); ejecutar('autorizar_excepcion'); });
            }
            el('confirmar').addEventListener('change', function () { el('reiniciar').disabled = ocupado || !intento || !this.checked; });
            el('consultar').addEventListener('click', function () { ejecutar('consultar'); });
            el('reiniciar').addEventListener('click', function () { ejecutar('reinicializar'); });
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', iniciar); else iniciar();
}());
