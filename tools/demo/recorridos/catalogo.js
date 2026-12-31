'use strict';

module.exports = Object.freeze({
    'prefactura-envio': {
        descripcion: 'Ajustar únicamente el envío y comprobar el subtotal guardado.',
        revision: 2, accion: 'modifica', ejecutar: require('./envio'),
    },
    'prefactura-consulta': {
        descripcion: 'Consultar los conceptos y el subtotal sin modificar la prefactura.',
        revision: 2, accion: 'consulta', ejecutar: require('./consulta'),
    },
    abonos: {
        descripcion: 'Abonar una factura y comprobar los saldos.',
        motivo: 'Facturación debe habilitar una operación segura de abonos sobre facturas ficticias.',
    },
    'pedido-excel': {
        descripcion: 'Importar de 1 a 100 conceptos y verificar el subtotal en la plantilla oficial.',
        revision: 2, accion: 'alta', ejecutar: require('./pedido'),
    },
    'ticket-unico': {
        descripcion: 'Comprobar la emisión única entre caja y portal.',
        motivo: 'Facturación debe habilitar el portal de tickets y un simulador de emisión aislado.',
    },
});
