(() => {
    'use strict';

    const modulo = document.querySelector('#aguaban-medicion');
    if (!modulo) {
        return;
    }

    function preparaRango() {
        const desde = modulo.querySelector('[data-am-desde]');
        const hasta = modulo.querySelector('[data-am-hasta]');
        if (!desde || !hasta) {
            return;
        }
        const valida = () => {
            hasta.min = desde.value;
            hasta.setCustomValidity(desde.value && hasta.value && desde.value > hasta.value
                ? 'La fecha final debe ser igual o posterior a la inicial.'
                : '');
        };
        desde.addEventListener('change', valida);
        hasta.addEventListener('change', valida);
        valida();
    }

    function preparaCaptura() {
        const dia = modulo.querySelector('[data-am-dia]');
        const hora = modulo.querySelector('[data-am-hora]');
        if (!dia || !hora) {
            return;
        }
        dia.addEventListener('change', () => {
            if (dia.value && hora.value) {
                hora.value = dia.value + hora.value.slice(10);
            }
        });
        hora.addEventListener('change', () => {
            hora.setCustomValidity(hora.value && dia.value && hora.value.slice(0, 10) !== dia.value
                ? 'La captura debe tener la misma fecha que la operación.'
                : '');
        });
        dia.addEventListener('change', () => hora.dispatchEvent(new Event('change')));
    }

    function preparaArchivos() {
        for (const formulario of modulo.querySelectorAll('[data-am-carga]')) {
            const archivo = formulario.querySelector('input[type="file"]');
            const estado = formulario.querySelector('[data-am-archivo-estado]');
            if (!archivo || !estado) {
                continue;
            }
            archivo.addEventListener('change', () => {
                const seleccionado = archivo.files.item(0);
                const excede = seleccionado && seleccionado.size > Number(archivo.dataset.amMax);
                archivo.setCustomValidity(excede ? 'El archivo supera el tamaño máximo indicado.' : '');
                estado.textContent = excede ? 'Elige un archivo más pequeño o reduce su tamaño.' : '';
            });
        }
    }

    function preparaCorrecciones() {
        for (const formulario of modulo.querySelectorAll('[data-am-revision]')) {
            const decision = formulario.querySelector('[data-am-decision]');
            const correccion = formulario.querySelector('[data-am-correccion]');
            const valor = correccion.querySelector('input');
            const actualiza = () => {
                const corrige = decision.value === 'corregir';
                correccion.hidden = !corrige;
                valor.required = corrige;
                valor.disabled = !corrige;
            };
            decision.addEventListener('change', actualiza);
            actualiza();
        }
    }

    function filtraOpciones(origen, destino) {
        const grupos = Array.from(destino.querySelectorAll('[data-am-grupo]'));
        const actualiza = () => {
            for (const opciones of grupos) {
                opciones.hidden = opciones.dataset.amGrupo !== origen.value;
                opciones.disabled = opciones.hidden;
            }
            if (destino.selectedOptions[0]?.parentElement.disabled) {
                destino.selectedIndex = 0;
            }
        };
        origen.addEventListener('change', actualiza);
        actualiza();
    }

    function preparaConceptos() {
        for (const grupo of modulo.querySelectorAll('[data-am-clasificar]')) {
            filtraOpciones(grupo.querySelector('[data-am-etapa]'), grupo.querySelector('[data-am-documento]'));
        }
        const asociar = modulo.querySelector('[data-am-asociar]');
        if (asociar) {
            filtraOpciones(asociar.querySelector('[data-am-borrador]'), asociar.querySelector('[data-am-partida]'));
        }
    }

    window.addEventListener('pageshow', () => {
        for (const boton of modulo.querySelectorAll('[data-am-enviando]')) {
            boton.removeAttribute('data-am-enviando');
            boton.disabled = false;
        }
    });
    modulo.addEventListener('submit', (evento) => {
        if (evento.target.method === 'post' && evento.submitter) {
            evento.submitter.setAttribute('data-am-enviando', '');
            evento.submitter.disabled = true;
        }
    });

    preparaRango();
    preparaCaptura();
    preparaArchivos();
    preparaCorrecciones();
    preparaConceptos();

    const error = modulo.querySelector('[data-am-error]');
    if (error) {
        error.focus();
    }
})();
