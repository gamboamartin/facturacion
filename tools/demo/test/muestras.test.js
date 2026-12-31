'use strict';

const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { crearAdaptador } = require('../muestras');
const { huella } = require('../muestras/contrato');
const catalogo = require('../recorridos/catalogo');

function probar(test, formatos = ['pdf']) {
    const raiz = fs.mkdtempSync(path.join(os.tmpdir(), 'qa-muestra-'));
    test.after(() => fs.rmSync(raiz, { recursive: true, force: true }));
    const entrada = { instalacion: 'demo-ivitec', perfil: 'documentacion', version: 'qa',
        escenarios: ['pedido-excel'], retencionHoras: 1 };
    const ctx = { cuenta: 'a', turno: 'uno', instalacion: entrada.instalacion };
    const origen = { cuenta: 'a', turno: 'uno', confirmado: true, destinatario: 'canal-a',
        versionConocimiento: 'qa-1', vence: 2000,
        datos: { escenario: 'pedido-excel', plantilla: 'revision_prefactura',
            vista: 'movil', salidas: [...formatos, 'json'], parametros: {
                partidas: [{ codigo: 'DEMO-MATERIAL', cantidad: '2', precio: '149.50' }],
            } } };
    const control = { ahora: 1000, humano: false, permiso: true, acuse: 'confirmado', ejecuciones: 0,
        enviados: [], avisos: [], contenido: Buffer.from('prueba') };
    const adaptador = crearAdaptador({
        raiz, entrada, reloj: () => control.ahora,
        resolverSolicitud: (usuario, referencia) => referencia === 'sol-001'
            ? { ...origen, cuenta: usuario.cuenta, destinatario: 'canal-' + usuario.cuenta } : null,
        autorizar: (usuario, permiso) => control.permiso && !control.humano
            && permiso.versionConocimiento === 'qa-1' && permiso.revision === catalogo['pedido-excel'].revision,
        ejecutar: solicitud => {
            control.ejecuciones++;
            if (control.fallo) return { estado: 'fallido', resultado: control.fallo };
            const archivos = formatos.map(f => ({
                referencia: f === 'pdf' ? 'revision-prefactura.pdf' : 'recorrido.mp4',
                tipo: f === 'pdf' ? 'application/pdf' : 'video/mp4',
                tamano: 6, sha256: huella(Buffer.from('prueba')), vence: 1900,
            }));
            control.interno = Buffer.from(JSON.stringify({ id: solicitud.id, version: entrada.version,
                revision: catalogo['pedido-excel'].revision, valores: { subtotal: '299.00' } }));
            archivos.push({ referencia: 'datos.json', tipo: 'application/json', tamano: control.interno.length,
                sha256: huella(control.interno), vence: 1900 });
            return { ...solicitud, version: entrada.version, revision: catalogo['pedido-excel'].revision,
                archivos, estado: 'completado' };
        },
        leerArchivo: (_, archivo) => {
            if (control.revocarLectura) control.permiso = false;
            return archivo.referencia === 'datos.json' ? control.interno : control.contenido;
        },
        canal: {
            simular: ({ destinatario, formato }) => {
                control.enviados.push({ destinatario, formato });
                return typeof control.acuse === 'function' ? control.acuse(formato) : control.acuse;
            },
            avisar: aviso => control.avisos.push(aviso),
        },
    });
    const solicitar = (usuario = ctx) => adaptador.solicitar_muestra(usuario, { solicitud: 'sol-001' });
    const consultar = (id, usuario = ctx) => adaptador.consultar_muestra(usuario, { trabajo: id });
    const entregar = (id, seleccion = formatos, usuario = ctx) =>
        adaptador.entregar(usuario, { trabajo: id, formatos: seleccion });
    return { adaptador, ctx, entrada, origen, control, solicitar, consultar, entregar };
}

test('La cola vincula solicitud, cuenta y turno sin duplicar trabajos', t => {
    const { solicitar, consultar, entregar, adaptador, ctx, origen, control } = probar(t);
    const reserva = solicitar();
    assert.equal(reserva.estado, 'pendiente');
    assert.deepEqual(solicitar(), reserva);
    const otro = { ...ctx, cuenta: 'b' };
    assert.equal(consultar(reserva.trabajo, otro).estado, 'denegado');
    assert.equal(entregar(reserva.trabajo, ['pdf'], otro).estado, 'denegado');
    assert.equal(consultar(reserva.trabajo, { ...ctx, turno: 'dos' }).estado, 'denegado');
    assert.equal(consultar(reserva.trabajo, { ...ctx, instalacion: 'demo-distinta' }).estado, 'denegado');
    assert.equal(adaptador.procesar().estado, 'completado');
    assert.equal(solicitar().estado, 'completado');
    const resultado = consultar(reserva.trabajo);
    assert.match(resultado.resultado, /^res-/);
    assert.equal(resultado.archivos.length, 1);
    assert.match(resultado.archivos[0], /^pdf-/);
    const referencia = { resultado: resultado.resultado };
    assert.equal(adaptador.resolver_resultado(ctx, referencia).valores.subtotal, '299.00');
    assert.equal(adaptador.resolver_resultado(otro, referencia).estado, 'denegado');
    assert.equal(adaptador.resolver_resultado(ctx, { resultado: '../datos.json' }).estado, 'denegado');
    control.interno = Buffer.from('{}');
    assert.equal(adaptador.resolver_resultado(ctx, referencia).estado, 'fallido');
    assert.ok(Buffer.byteLength(JSON.stringify(resultado)) < 2048);
    const otraReserva = solicitar(otro);
    assert.notEqual(otraReserva.trabajo, reserva.trabajo);
    assert.equal(adaptador.procesar().estado, 'completado');
    assert.equal(entregar(otraReserva.trabajo, ['pdf'], otro).estado, 'completado');
    assert.deepEqual(control.enviados, [{ destinatario: 'canal-b', formato: 'pdf' }]);
    origen.datos.parametros.partidas[0].precio = '40';
    assert.equal(solicitar().estado, 'denegado');
    assert.equal(control.ejecuciones, 2);
    assert.equal(adaptador.procesar().estado, 'no disponible');
});

test('El canal simulado confirma solo los formatos autorizados', t => {
    for (const formatos of [['pdf'], ['mp4'], ['pdf', 'mp4']]) {
        const { adaptador, solicitar, entregar, control, origen, ctx } = probar(t, formatos);
        assert.deepEqual(adaptador.catalogo().formatos, ['pdf', 'mp4']);
        origen.confirmado = false;
        assert.equal(solicitar().estado, 'denegado');
        origen.confirmado = true;
        assert.equal(adaptador.solicitar_muestra(ctx, { solicitud: '../sol-001' }).estado, 'denegado');
        assert.equal(adaptador.solicitar_muestra(ctx, { solicitud: 'sol-001', comando: 'x' }).estado, 'denegado');
        const { trabajo } = solicitar();
        assert.equal(adaptador.procesar().estado, 'completado');
        assert.equal(entregar(trabajo, []).estado, 'denegado');
        assert.equal(entregar(trabajo, ['json']).estado, 'denegado');
        assert.equal(entregar(trabajo, ['pdf', 'mp4', 'json']).estado, 'denegado');
        assert.equal(entregar(trabajo, ['mp4', 'mp4']).estado, 'denegado');
        assert.equal(entregar(trabajo, ['pdf', 'mp4', 'pdf']).estado, 'denegado');
        assert.equal(control.enviados.length, 0);
        const entrega = entregar(trabajo);
        assert.equal(entrega.estado, 'completado');
        assert.equal(entrega.acuses.length, formatos.length);
        assert.deepEqual(entregar(trabajo), entrega);
        assert.deepEqual(control.enviados.map(a => a.formato).sort(), [...formatos].sort());
    }
});

test('La entrega se detiene ante acuses inciertos o parciales', t => {
    for (const falla of ['mp4', 'pdf']) {
        const { solicitar, adaptador, entregar, consultar, control } = probar(t, ['mp4', 'pdf']);
        const { trabajo } = solicitar();
        adaptador.procesar();
        control.acuse = formato => formato === falla ? null : 'confirmado';
        assert.equal(entregar(trabajo).estado, 'fallido');
        assert.equal(consultar(trabajo).estado, 'fallido');
        assert.equal(entregar(trabajo).estado, 'fallido');
        assert.equal(control.enviados.length, falla === 'mp4' ? 1 : 2);
        assert.equal(control.avisos.length, 1);
    }
});

test('Revocación, caducidad, cancelación y toma humana impiden la entrega', t => {
    for (const situacion of ['revocar', 'caducar', 'cancelar', 'humano']) {
        const { solicitar, adaptador, entregar, consultar, control, ctx } = probar(t);
        const { trabajo } = solicitar();
        adaptador.procesar();
        if (situacion === 'revocar') control.permiso = false;
        if (situacion === 'caducar') control.ahora = 1900;
        if (situacion === 'cancelar') adaptador.cancelar(ctx, { trabajo });
        if (situacion === 'humano') control.humano = true;
        assert.notEqual(consultar(trabajo).estado, 'completado');
        assert.notEqual(entregar(trabajo).estado, 'completado');
        assert.equal(control.enviados.length, 0);
    }
    const { solicitar, adaptador, control, ctx } = probar(t);
    adaptador.cancelar(ctx, { trabajo: solicitar().trabajo });
    assert.equal(adaptador.procesar().estado, 'cancelado');
    assert.equal(control.ejecuciones, 0);
});

test('La integridad y el alcance se verifican antes de cada archivo', t => {
    for (const cambio of ['contenido', 'destino', 'version', 'permiso', 'lectura', 'revision']) {
        const { solicitar, adaptador, entregar, control, entrada, origen } = probar(t, ['mp4', 'pdf']);
        const { trabajo } = solicitar();
        adaptador.procesar();
        if (cambio === 'contenido') control.contenido = Buffer.from('falso!');
        if (cambio === 'destino') origen.versionConocimiento = 'qa-2';
        if (cambio === 'version') entrada.version = 'qa-2';
        if (cambio === 'lectura') control.revocarLectura = true;
        if (cambio === 'revision') {
            const anterior = catalogo['pedido-excel'].revision;
            t.after(() => { catalogo['pedido-excel'].revision = anterior; });
            catalogo['pedido-excel'].revision++;
        }
        if (cambio === 'permiso') control.acuse = () => {
            control.permiso = false;
            return 'confirmado';
        };
        assert.notEqual(entregar(trabajo).estado, 'completado');
        assert.equal(control.enviados.length, cambio === 'permiso' ? 1 : 0);
    }
    for (const motivo of ['Fila 2. Revisa el código.', 'Fila 2. /ruta/interna']) {
        const { solicitar, adaptador, control } = probar(t);
        control.fallo = motivo;
        solicitar();
        const fallo = adaptador.procesar();
        assert.equal(fallo.estado, 'fallido');
        assert.equal(fallo.motivo, motivo.includes('/') ? 'El ejecutor interrumpió la muestra.' : motivo);
    }
});
