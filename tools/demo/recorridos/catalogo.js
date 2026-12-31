'use strict';

module.exports = Object.freeze({
    'prefactura-envio': {
        descripcion: 'Ajustar únicamente el envío y comprobar el subtotal guardado.',
        revision: 1, accion: 'modifica', ejecutar: require('./envio'),
    },
    'prefactura-consulta': {
        descripcion: 'Consultar los conceptos y el subtotal sin modificar la prefactura.',
        revision: 1, accion: 'consulta', ejecutar: require('./consulta'),
    },
    abonos: {
        descripcion: 'Abonar una factura y comprobar los saldos.',
        motivo: 'Facturación debe habilitar una operación segura de abonos sobre facturas ficticias.',
    },
    'pedido-excel': {
        descripcion: 'Importar dos renglones mediante la plantilla oficial.',
        motivo: 'Facturación debe aportar el importador de pedidos y su plantilla oficial.',
    },
    'ticket-unico': {
        descripcion: 'Comprobar la emisión única entre caja y portal.',
        motivo: 'Facturación debe habilitar el portal de tickets y un simulador de emisión aislado.',
    },
});
