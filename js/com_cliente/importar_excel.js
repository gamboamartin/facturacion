(() => {
    'use strict';

    const raiz = document.querySelector('.cliente-excel');
    if (!raiz) return;

    function prepararCarga(formulario) {
        const archivo = formulario.elements.archivo;
        const boton = formulario.querySelector('button[type="submit"]');
        const texto = boton.textContent;
        archivo.addEventListener('change', () => {
            const libro = archivo.files[0];
            let error = '';
            if (libro && !/\.xlsx$/i.test(libro.name)) error = 'Selecciona un archivo con extensión .xlsx.';
            if (libro && libro.size > Number(archivo.dataset.limite)) error = 'El archivo supera el tamaño permitido.';
            archivo.setCustomValidity(error);
            if (error) archivo.reportValidity();
        });
        formulario.addEventListener('submit', evento => {
            if (boton.disabled) {
                evento.preventDefault();
                return;
            }
            boton.disabled = true;
            boton.textContent = formulario.elements.paso.value === 'confirmar' ? 'Registrando clientes…' : 'Revisando archivo…';
        });
        window.addEventListener('pageshow', () => {
            boton.disabled = false;
            boton.textContent = texto;
        });
    }

    function prepararRevision(panel) {
        const filas = Array.from(panel.querySelectorAll('[data-fila]'));
        const estado = panel.querySelector('#excel-estado');
        const buscador = panel.querySelector('#excel-buscar');
        const paginas = panel.querySelector('.excel-paginas');
        const rango = panel.querySelector('#excel-rango');
        const tamano = 20;
        let pagina = 0;
        let visibles = [];

        function actualizar() {
            const inicio = pagina * tamano;
            const fin = Math.min(inicio + tamano, visibles.length);
            filas.forEach(fila => { fila.hidden = true; });
            visibles.slice(inicio, fin).forEach(fila => { fila.hidden = false; });
            const unidad = visibles.length === 1 ? 'fila' : 'filas';
            rango.textContent = visibles.length ? `${inicio + 1}–${fin} de ${visibles.length} ${unidad}` : 'Sin coincidencias';
            paginas.hidden = visibles.length <= tamano;
            paginas.querySelector('[data-pagina="-1"]').disabled = inicio === 0;
            paginas.querySelector('[data-pagina="1"]').disabled = fin === visibles.length;
        }

        function filtrar() {
            pagina = 0;
            const numero = buscador.value.trim();
            visibles = filas.filter(fila => {
                const coincide = !estado.value || fila.dataset.estado === estado.value ||
                    (estado.value === 'pendientes' && fila.dataset.estado !== 'lista');
                return coincide && (!numero || fila.dataset.fila === numero);
            });
            actualizar();
        }

        panel.querySelector('.excel-filtros').hidden = false;
        if (filas.some(fila => fila.dataset.estado !== 'lista')) estado.value = 'pendientes';
        estado.addEventListener('change', filtrar);
        buscador.addEventListener('input', filtrar);
        paginas.querySelectorAll('button').forEach(boton => boton.addEventListener('click', () => {
            pagina += Number(boton.dataset.pagina);
            actualizar();
            estado.focus();
        }));
        filtrar();
    }

    const carga = raiz.querySelector('.excel-carga');
    if (carga) prepararCarga(carga);
    const revision = raiz.querySelector('.excel-revision');
    if (revision) prepararRevision(revision);
})();
