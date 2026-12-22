(() => {
    'use strict';

    function configuraBusqueda() {
        document.querySelectorAll('[data-ac-busqueda]').forEach((contenedor) => {
            const selector = contenedor.querySelector('select');
            if (!selector) {
                return;
            }
            const ayuda = contenedor.dataset.acAyuda;
            if (ayuda) {
                selector.setAttribute('aria-describedby', ayuda);
            }
            selector.setAttribute('data-live-search-placeholder', contenedor.dataset.acBusqueda);
            const jQuery = window.jQuery;
            if (jQuery && jQuery.fn.selectpicker && selector.classList.contains('selectpicker')) {
                jQuery(selector).selectpicker({
                    liveSearchPlaceholder: contenedor.dataset.acBusqueda,
                    noneResultsText: 'No hay coincidencias para {0}',
                });
            }
        });
    }

    function formatoVisor(digitos, decimales) {
        if (!/^\d+$/.test(digitos) || !/^\d+$/.test(decimales)) {
            return null;
        }
        const total = Number(digitos);
        const fraccion = Number(decimales);
        const enteros = total - fraccion;
        return enteros >= 1 && enteros <= 9 && fraccion <= 3 ? { enteros, fraccion } : null;
    }

    function renderizaVisor(lectura, formato) {
        if (!/^\d+(?:[.,]\d+)?$/.test(lectura)) {
            return null;
        }
        const [entero, decimal = ''] = lectura.split(/[.,]/);
        const enteroSignificativo = entero.replace(/^0+(?=\d)/, '');
        if (enteroSignificativo.length > formato.enteros || decimal.length > formato.fraccion) {
            return null;
        }
        const izquierda = enteroSignificativo.padStart(formato.enteros, '0');
        return formato.fraccion === 0 ? izquierda : izquierda + '.' + decimal.padEnd(formato.fraccion, '0');
    }

    function activaVisor() {
        const visor = document.querySelector('[data-ac-visor]');
        if (!visor) {
            return;
        }
        const formulario = visor.closest('form');
        const digitos = formulario.elements.namedItem('digitos');
        const decimales = formulario.elements.namedItem('decimales');
        const lectura = formulario.elements.namedItem('lectura_acumulada_actual');
        const valor = visor.querySelector('[data-ac-visor-valor]');
        const ayuda = visor.querySelector('[data-ac-visor-ayuda]');
        [digitos, decimales].forEach((campo) => {
            campo.setAttribute('inputmode', 'numeric');
            campo.setAttribute('aria-describedby', 'ac-ayuda-visor');
        });
        lectura.setAttribute('inputmode', 'decimal');

        const inicial = [digitos.value.trim(), decimales.value.trim()];
        function actualizaVisor() {
            const total = digitos.value.trim();
            const fraccion = decimales.value.trim();
            const formato = formatoVisor(total, fraccion);
            const modificado = total !== inicial[0] || fraccion !== inicial[1];
            const invalido = total !== '' && fraccion !== '' && !formato;
            decimales.setCustomValidity(modificado && invalido
                ? 'Configura entre 1 y 9 enteros y hasta 3 decimales, incluidos en el total de dígitos.' : '');
            if (!formato) {
                valor.textContent = '0012.34';
                ayuda.textContent = 'Ejemplo con 6 dígitos y 2 decimales. Define entre 1 y 9 enteros y hasta 3 decimales.';
                return;
            }
            const capturada = lectura.value.trim();
            const muestra = renderizaVisor(capturada || '0', formato);
            valor.textContent = muestra ?? '—';
            ayuda.textContent = muestra ? 'Así se verá la lectura en el visor.' : 'Comprueba que la lectura quepa en el formato del visor.';
        }

        [digitos, decimales, lectura].forEach((campo) => campo.addEventListener('input', actualizaVisor));
        actualizaVisor();
    }

    const preparaConfiguracion = () => {
        configuraBusqueda();
        activaVisor();
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', preparaConfiguracion, { once: true });
    } else {
        preparaConfiguracion();
    }
})();
