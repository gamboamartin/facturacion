'use strict';

(() => {
    const formulario = document.getElementById('ae-formulario');
    if (!formulario) return;

    const campo = nombre => formulario.querySelector('#ae-' + nombre);

    function filtrar(origen, destino, atributo, seleccionarUnico = false) {
        const valor = origen.selectedOptions[0]?.getAttribute(atributo) ?? origen.value;
        const opciones = [...destino.options].filter(opcion => opcion.value !== '');
        opciones.forEach(opcion => {
            opcion.disabled = Boolean(valor) && opcion.getAttribute(atributo) !== valor;
            opcion.hidden = opcion.disabled;
        });
        if (destino.selectedOptions[0]?.disabled) destino.value = '';
        const visibles = opciones.filter(opcion => !opcion.disabled);
        if (valor && seleccionarUnico && visibles.length === 1) destino.value = visibles[0].value;
    }

    const punto = campo('puntos');
    const emisor = campo('fc_csd');
    const moneda = campo('cat_sat_moneda');
    const sucursal = campo('com_sucursal');

    const receptor = () => filtrar(punto, sucursal, 'data-cliente', true);
    const anterior = campo('anterior');
    if (anterior) {
        const criterio = formulario.elements.fecha_tarifa;
        const actualizar = () => {
            const opciones = [...anterior.options].slice(1);
            for (const opcion of opciones) {
                opcion.disabled = opcion.dataset.punto !== punto.value || opcion.dataset.criterio !== criterio.value;
                opcion.hidden = opcion.disabled;
            }
            if (anterior.selectedOptions[0]?.disabled) anterior.value = '';
            anterior.disabled = opciones.every(opcion => opcion.disabled);
            campo('sustitucion').hidden = anterior.disabled;
        };
        punto.addEventListener('change', actualizar);
        criterio.addEventListener('change', actualizar);
        actualizar();
    }
    const cambios = () => filtrar(moneda, campo('com_tipo_cambio'), 'data-cat_sat_moneda_id', true);
    function datosEmisor() {
        const opcion = emisor.selectedOptions[0];
        for (const nombre of ['dp_calle_pertenece', 'cat_sat_regimen_fiscal']) {
            const id = opcion?.getAttribute('data-' + nombre + '_id');
            if (id) campo(nombre).value = id;
        }
    }

    punto.addEventListener('change', receptor);
    moneda.addEventListener('change', cambios);
    emisor.addEventListener('change', datosEmisor);
    receptor();
    cambios();
    datosEmisor();

    for (const nombre of ['cat_sat_tipo_de_comprobante', 'fc_csd']) {
        const selector = campo(nombre);
        if (selector.options.length === 2 && !selector.value) {
            selector.selectedIndex = 1;
            if (nombre === 'fc_csd') datosEmisor();
        }
    }
})();
