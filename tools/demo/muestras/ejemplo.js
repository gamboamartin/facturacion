'use strict';

const { randomUUID } = require('node:crypto');
const { cargar } = require('../solicitud');
const { crearAdaptador } = require('./index');

// Ejercicio de QA del equipo autorizado. El canal solo verifica el PDF en memoria.
function ejemplo() {
    const entrada = cargar('demo-ivitec');
    const ctx = { cuenta: 'qa-local', turno: 'qa-1', instalacion: entrada.instalacion };
    const solicitud = 'sol-' + randomUUID();
    const origen = {
        cuenta: ctx.cuenta, turno: ctx.turno, confirmado: true, versionConocimiento: 'qa-1',
        destinatario: 'qa-local', vence: Date.now() + 1200000,
        datos: {
            escenario: 'pedido-excel', plantilla: 'revision_prefactura', vista: 'movil', salidas: ['pdf', 'json'],
            parametros: { partidas: [
                { codigo: 'DEMO-MATERIAL', cantidad: '2', precio: '149.50' },
                { codigo: 'DEMO-MANO-OBRA', cantidad: '1', precio: '85.25' },
                { codigo: 'DEMO-ENVIO', cantidad: '1', precio: '40.00' },
            ] },
        },
    };
    const adaptador = crearAdaptador({
        entrada, resolverSolicitud: (_, ref) => ref === solicitud ? origen : null,
        autorizar: (usuario, permiso) => usuario.cuenta === ctx.cuenta && usuario.turno === ctx.turno
            && permiso.versionConocimiento === origen.versionConocimiento && permiso.version === entrada.version,
        canal: {
            simular: ({ bytes, formato, destinatario }) => formato === 'pdf' && destinatario === ctx.cuenta
                && bytes.subarray(0, 5).toString() === '%PDF-' ? 'confirmado' : 'rechazado',
            avisar: () => {},
        },
    });
    const reserva = adaptador.solicitar_muestra(ctx, { solicitud });
    if (reserva.estado !== 'pendiente') return reserva;
    const { trabajo } = reserva;
    adaptador.procesar();
    const estado = adaptador.consultar_muestra(ctx, { trabajo });
    const entrega = estado.estado === 'completado' ? adaptador.entregar(ctx, { trabajo, formatos: ['pdf'] }) : null;
    return { trabajo, ...estado, entrega };
}

if (require.main === module) {
    try {
        const resultado = ejemplo();
        if (!resultado.entrega?.acuses?.length) process.exitCode = 1;
        console.log(JSON.stringify(resultado));
    } catch {
        process.exitCode = 1;
        console.log(JSON.stringify({ estado: 'fallido', motivo: 'Ejercicio local interrumpido.' }));
    }
}
