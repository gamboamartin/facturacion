'use strict';

const { createHash } = require('node:crypto');
const { normalizar, idValido, disponibilidad } = require('../solicitud');
const recorridos = require('../recorridos/catalogo');

const formatos = Object.freeze({
    pdf: { referencia: 'revision-prefactura.pdf', tipo: 'application/pdf' },
    mp4: { referencia: 'recorrido.mp4', tipo: 'video/mp4' },
});

function huella(datos) {
    return createHash('sha256').update(datos).digest('hex');
}

function catalogo(entrada) {
    const escenario = 'pedido-excel';
    const recorrido = recorridos[escenario];
    return {
        instalacion: entrada.instalacion, perfil: entrada.perfil, version: entrada.version,
        escenario, revision: recorrido.revision, plantilla: 'revision_prefactura',
        permisos: ['alta', 'plantilla_pedido', 'importar_pedido'],
        formatos: Object.keys(formatos), maxPartidas: 100, maxBytes: 2 * 1024 * 1024,
        parametros: { partidas: ['codigo', 'cantidad', 'precio', 'descripcion?'] },
        vigencia: (entrada.retencionHoras ?? 24) * 3600000,
        ...disponibilidad(entrada, escenario),
    };
}

function validarReferencia(datos, clave) {
    return datos && Object.keys(datos).length === 1 && idValido(datos[clave])
        && Buffer.byteLength(JSON.stringify(datos)) <= 4096;
}

function valido(ctx, entrada) {
    return ctx && idValido(ctx.cuenta) && idValido(ctx.turno)
        && ctx.instalacion === entrada.instalacion && entrada.perfil === 'documentacion';
}

function identificar(ctx, referencia) {
    return 'dem-' + huella(JSON.stringify([ctx.instalacion, ctx.cuenta, referencia])).slice(0, 32);
}

function validarOrigen(ctx, origen) {
    if (!origen || origen.cuenta !== ctx.cuenta || origen.turno !== ctx.turno
        || origen.confirmado !== true || !idValido(origen.versionConocimiento)
        || !idValido(origen.destinatario) || !Number.isSafeInteger(origen.vence)) {
        throw new Error('Solicitud sin autorización vigente.');
    }
}

function preparar(ctx, referencia, origen, entrada) {
    validarOrigen(ctx, origen);
    const id = identificar(ctx, referencia);
    const datos = origen.datos;
    if (Object.hasOwn(datos, 'id') || Object.hasOwn(datos, 'instalacion')
        || datos.escenario !== 'pedido-excel' || datos.plantilla !== 'revision_prefactura') {
        throw new Error('Plantilla no autorizada.');
    }
    const solicitud = normalizar({ ...datos, id, instalacion: ctx.instalacion });
    const pedidos = solicitud.salidas.filter(f => Object.hasOwn(formatos, f));
    if (!Array.isArray(datos.salidas) || !pedidos.length
        || solicitud.salidas.some(f => !pedidos.includes(f) && f !== 'json')) {
        throw new Error('Confirma el formato de entrega.');
    }
    const trabajo = {
        id, cuenta: ctx.cuenta, turno: ctx.turno, instalacion: ctx.instalacion,
        solicitud: referencia, versionConocimiento: origen.versionConocimiento,
        version: entrada.version, revision: recorridos[datos.escenario].revision,
        vence: origen.vence, destino: huella(origen.destinatario), formatos: pedidos,
        solicitudHash: huella(JSON.stringify(solicitud)), estado: 'pendiente', acuses: [],
    };
    return { solicitud, trabajo };
}

function archivoValido(archivo, formato) {
    const esperado = formato === 'json' ? { referencia: 'datos.json', tipo: 'application/json' } : formatos[formato];
    return archivo.referencia === esperado.referencia && archivo.tipo === esperado.tipo
        && Number.isSafeInteger(archivo.tamano) && archivo.tamano > 0 && archivo.tamano <= 100 * 1024 * 1024
        && /^[a-f0-9]{64}$/.test(archivo.sha256) && Number.isSafeInteger(archivo.vence);
}

function motivoFila(error) {
    const motivo = error?.motivo ?? error?.resultado;
    if (typeof motivo !== 'string' || motivo.length > 130) return undefined;
    const fila = /^Fila ([0-9]{1,3})\. ([\p{L} .0-9]+)$/u.exec(motivo);
    return fila && Number(fila[1]) >= 1 && Number(fila[1]) <= 101 ? motivo : undefined;
}

function verificarResultado(t, resultado) {
    if (resultado.id !== t.id || resultado.instalacion !== t.instalacion
        || resultado.version !== t.version || resultado.revision !== t.revision
        || resultado.escenario !== 'pedido-excel' || resultado.estado !== 'completado') {
        throw new Error('Resultado incompatible.');
    }
    if (resultado.archivos.some(a => Object.values(formatos).some(f => f.referencia === a.referencia)
        && !t.formatos.some(f => formatos[f].referencia === a.referencia))) {
        throw new Error('Formato ajeno a la solicitud.');
    }
    const interno = resultado.archivos.filter(a => a.referencia === 'datos.json');
    if (interno.length !== 1 || !archivoValido(interno[0], 'json')) {
        throw new Error('Falta la referencia de resultado.');
    }
    const { referencia, tipo, sha256, tamano, vence } = interno[0];
    t.interno = { referencia, tipo, sha256, tamano, vence };
    return t.formatos.map(formato => {
        const archivos = resultado.archivos.filter(a => a.referencia === formatos[formato].referencia);
        if (archivos.length !== 1 || !archivoValido(archivos[0], formato)) {
            throw new Error('Archivo incompleto.');
        }
        const { referencia, tipo, sha256, tamano, vence } = archivos[0];
        return { referencia, tipo, sha256, tamano, vence, formato };
    });
}

module.exports = { huella, catalogo, validarReferencia, valido, preparar, verificarResultado, motivoFila };
