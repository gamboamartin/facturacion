(function () {
    'use strict';
    var consulta = new URL(window.location.href).searchParams;
    if (['fc_factura', 'fc_nota_credito', 'fc_complemento_pago'].indexOf(consulta.get('seccion')) === -1
        || consulta.get('accion') !== 'lista' || typeof window.asigna_columnDefs !== 'function') {
        return;
    }
    var asignar = window.asigna_columnDefs;
    window.asigna_columnDefs = function (definiciones) {
        var ordenadas = definiciones.map(function (definicion) {
            if (definicion.type !== 'menu' || !Array.isArray(definicion.rendered)) {
                return definicion;
            }
            var acciones = definicion.rendered.slice();
            var posicion = acciones.indexOf('descargar_por_separado');
            if (posicion <= 0) {
                return definicion;
            }
            acciones.unshift(acciones.splice(posicion, 1)[0]);
            return Object.assign({}, definicion, { rendered: acciones });
        });
        return asignar(ordenadas);
    };
}());
