/* Confirma el alcance del contrato heredado: sin selección, el servidor toma toda la ejecución. */
(function () {
    'use strict';
    function iniciar() {
        const parametros = new URL(window.location.href).searchParams;
        const seccion = parametros.get('seccion');
        if (!document.body || document.body.dataset.ivListados !== '1'
            || !['fc_ejecucion_aut_plantilla', 'fc_ejecucion_automatica'].includes(seccion)
            || parametros.get('accion') !== 'facturas') return;
        const operaciones = {timbra: 'timbrar', descarga: 'descargar', envia_cfdi: 'enviar por correo'};
        document.addEventListener('submit', function (evento) {
            const formulario = evento.target;
            if (!(formulario instanceof HTMLFormElement)) return;
            let destino;
            try { destino = new URL(formulario.action, window.location.href); } catch (_) { return; }
            const operacion = destino.searchParams.get('accion');
            if (destino.origin !== window.location.origin || destino.searchParams.get('seccion') !== seccion
                || !Object.prototype.hasOwnProperty.call(operaciones, operacion)) return;
            const casillas = Array.from(formulario.querySelectorAll('input[type="checkbox"][name="fc_facturas_id[]"]'));
            const seleccionadas = casillas.filter(casilla => casilla.checked && !casilla.matches(':disabled')).length;
            const alcance = seleccionadas > 0
                ? 'Se enviarán las ' + seleccionadas + ' factura(s) seleccionada(s).'
                : 'No has seleccionado facturas: esta operación se aplicará a TODAS las facturas asociadas a la ejecución. '
                    + 'En pantalla aparecen ' + casillas.length + '. El servidor volverá a determinar el conjunto completo al enviar.';
            const consecuencia = operacion === 'timbra'
                ? 'El timbrado puede emitir comprobantes fiscales; revisa el alcance antes de continuar.'
                : operacion === 'envia_cfdi'
                    ? 'Se enviarán los documentos a los correos configurados para cada factura.'
                    : 'Se prepararán los archivos de las facturas incluidas.';
            if (!window.confirm('¿Quieres ' + operaciones[operacion] + ' las facturas?\n\n' + alcance + '\n\n' + consecuencia)) {
                evento.preventDefault();
                evento.stopImmediatePropagation();
            }
        }, true);
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', iniciar);
    else iniciar();
}());
