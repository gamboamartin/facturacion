(() => {
    'use strict';

    const formulario = document.querySelector('[data-am-reporte]');
    if (!formulario) {
        return;
    }

    const formato = formulario.elements.formato;
    const desde = formulario.elements.desde;
    const hasta = formulario.elements.hasta;
    const ayuda = document.getElementById('am-reporte-periodo-ayuda');
    const instrucciones = {
        diario: 'Selecciona un día para comparar las lecturas de mañana y tarde.',
        semanal: 'Selecciona hasta siete días para comparar los acumulados de cierre.',
        mensual: 'El acumulado anterior corresponde al corte previo al inicio del periodo.',
    };

    function sincronizaPeriodo() {
        hasta.min = desde.value;
        if (formato.value === 'diario' && desde.value) {
            hasta.value = desde.value;
        }
        if (ayuda) {
            ayuda.textContent = instrucciones[formato.value] || '';
        }
    }

    formato.addEventListener('change', sincronizaPeriodo);
    desde.addEventListener('change', sincronizaPeriodo);
})();
