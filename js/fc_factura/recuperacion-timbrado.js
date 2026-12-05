(function () {
    'use strict';
    function iniciar() {
        document.querySelectorAll('[data-fc-recuperacion]').forEach(function (root) {
            if (root.dataset.iniciado === '1') return;
            root.dataset.iniciado = '1';
            if (window.location.hash === '#fc-recuperacion') root.open = true;
            const el = function (name) { return root.querySelector('[data-recuperacion-' + name + ']'); };
            const aviso = function (text) { el('aviso').textContent = text; };
            let config, endpoint, intento = '', ocupado = false;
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
            }
            function dato(lista, titulo, valor) {
                const term = document.createElement('dt'), description = document.createElement('dd');
                term.textContent = titulo; description.textContent = String(valor || 'Sin registro');
                lista.append(term, description);
            }
            function mostrar(data) {
                invalidar(); el('datos').replaceChildren(); el('historial').replaceChildren();
                el('resultado').hidden = false;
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
                aviso(data.reinicializado ? 'Solicitud reiniciada. Revisa la factura y utiliza Timbrar cuando corresponda; no se realizó ningún envío.' : 'Revisión actualizada. Si hay incertidumbre o evidencia fiscal, no repitas el timbrado.');
            }
            async function ejecutar(operacion) {
                if (ocupado || (operacion === 'reinicializar' && (!intento || !el('confirmar').checked))) return;
                const anterior = intento; ocupado = true; invalidar(); el('consultar').disabled = true;
                aviso('Consultando el estado de la solicitud…');
                const body = new URLSearchParams({recuperacion_operacion: operacion, csrf: config.csrf});
                if (operacion === 'reinicializar') { body.set('intento', anterior); body.set('confirmar', '1'); }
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
            el('confirmar').addEventListener('change', function () { el('reiniciar').disabled = ocupado || !intento || !this.checked; });
            el('consultar').addEventListener('click', function () { ejecutar('consultar'); });
            el('reiniciar').addEventListener('click', function () { ejecutar('reinicializar'); });
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', iniciar); else iniciar();
}());
