'use strict';

const path = require('node:path');
const trabajos = require('../trabajos');
const local = require('./local');
const { huella, catalogo, validarReferencia, valido, preparar, verificarResultado, motivoFila } = require('./contrato');

const rechazo = () => ({ estado: 'denegado', motivo: 'Solicitud o autorización inválida.' });
const pendiente = t => ({ trabajo: t.id, estado: t.estado });
const referencia = (t, prefijo) => prefijo + '-' + t.id.slice(4);

function estadoPublico(t) {
    if (t.estado !== 'completado') {
        return { estado: t.estado, ...(t.motivo ? { motivo: t.motivo } : {}) };
    }
    return {
        estado: t.estado, resultado: referencia(t, 'res'),
        archivos: t.archivos.map(a => referencia(t, a.formato)),
    };
}

/**
 * El equipo autorizado aporta contexto autenticado, resolución de referencias y permisos vigentes.
 * Los únicos datos del solicitante son las referencias y la selección explícita de formatos.
 */
function crearAdaptador({ entrada, resolverSolicitud, autorizar, canal, reloj = Date.now,
    raiz = path.join(trabajos.raiz, '.muestras'), ejecutar, leerArchivo = local.leerArchivo }) {
    if (!ejecutar) trabajos.preparar();
    const cola = local.cola(raiz);
    const ejecutarCLI = ejecutar ?? (datos => local.ejecutar(raiz, datos));

    function origen(ctx, solicitud) {
        const datos = resolverSolicitud(ctx, solicitud);
        const preparada = preparar(ctx, solicitud, datos, entrada);
        return { ...preparada, destinatario: datos.destinatario };
    }

    function vigente(ctx, t, accion, formato) {
        if (cola.bloqueado(t.id)) return 'cancelado';
        const ahora = reloj();
        if (ahora >= t.vence || ahora >= t.interno?.vence || t.archivos?.some(a => ahora >= a.vence)) return 'vencido';
        const permiso = { accion, formato, version: t.version, revision: t.revision,
            versionConocimiento: t.versionConocimiento, trabajo: t.id, escenario: 'pedido-excel' };
        const operacion = catalogo(entrada);
        if (t.version !== entrada.version || t.revision !== operacion.revision || operacion.estado !== 'disponible'
            || autorizar(ctx, permiso) !== true) return 'denegado';
        return null;
    }

    function obtener(ctx, datos) {
        if (!valido(ctx, entrada) || !validarReferencia(datos, 'trabajo')) return null;
        const t = cola.leer(datos.trabajo);
        return t && t.cuenta === ctx.cuenta && t.turno === ctx.turno && t.instalacion === ctx.instalacion ? t : null;
    }

    function coincide(a, b) {
        return ['id', 'turno', 'versionConocimiento', 'version', 'revision', 'vence', 'destino', 'solicitudHash']
            .every(campo => a[campo] === b[campo]);
    }

    function solicitar_muestra(ctx, datos) {
        if (!valido(ctx, entrada) || !validarReferencia(datos, 'solicitud')) return rechazo();
        try {
            const { trabajo } = origen(ctx, datos.solicitud);
            const estado = vigente(ctx, trabajo, 'solicitar');
            if (estado) return { estado };
            cola.guardar(trabajo, true);
            const previo = cola.leer(trabajo.id);
            if (!coincide(previo, trabajo)) return rechazo();
            return { ...pendiente(previo), estado: vigente(ctx, previo, 'solicitar') ?? previo.estado };
        } catch (error) {
            const motivo = motivoFila(error);
            return motivo ? { estado: 'denegado', motivo } : rechazo();
        }
    }

    function consultar_muestra(ctx, datos) {
        const t = obtener(ctx, datos);
        if (!t) return rechazo();
        const estado = vigente(ctx, t, 'consultar');
        return estado ? { estado } : estadoPublico(t);
    }

    function contenido(t, archivo) {
        const bytes = leerArchivo(t.id, archivo);
        if (!Buffer.isBuffer(bytes) || bytes.length !== archivo.tamano || huella(bytes) !== archivo.sha256) {
            throw new Error('Archivo alterado.');
        }
        return bytes;
    }

    // Solo para uso local autorizado. El socket transporta exclusivamente la referencia res-.
    function resolver_resultado(ctx, datos) {
        if (!validarReferencia(datos, 'resultado') || !/^res-[a-f0-9]{32}$/.test(datos.resultado)) return rechazo();
        const t = obtener(ctx, { trabajo: 'dem-' + datos.resultado.slice(4) });
        if (!t || t.estado !== 'completado' || vigente(ctx, t, 'resultado')) return rechazo();
        try {
            const resultado = JSON.parse(contenido(t, t.interno));
            if (resultado.id !== t.id || resultado.version !== t.version || resultado.revision !== t.revision) {
                return rechazo();
            }
            return resultado;
        } catch {
            return { estado: 'fallido', motivo: 'Resultado sin integridad verificable.' };
        }
    }

    function cancelar(ctx, datos) {
        const t = obtener(ctx, datos);
        if (!t || vigente(ctx, t, 'cancelar')) return rechazo();
        cola.cancelar(t.id);
        if (t.estado === 'en curso' && !ejecutar) trabajos.cancelar(t.id);
        return { estado: 'cancelado' };
    }

    function finalizar(t, estado, motivo) {
        t.estado = estado;
        t.motivo = motivo;
        if (estado !== 'completado') {
            delete t.archivos;
            delete t.interno;
        }
        cola.guardar(t);
        return estadoPublico(t);
    }

    function procesarTrabajo(id) {
        const t = cola.leer(id);
        if (t.estado !== 'pendiente') return estadoPublico(t);
        const ctx = { cuenta: t.cuenta, turno: t.turno, instalacion: t.instalacion };
        try {
            const estado = vigente(ctx, t, 'ejecutar');
            if (estado) return finalizar(t, estado);
            const { trabajo, solicitud } = origen(ctx, t.solicitud);
            if (!coincide(trabajo, t)) return finalizar(t, 'denegado');
            t.estado = 'en curso';
            cola.guardar(t);
            const resultado = ejecutarCLI(solicitud);
            if (['no disponible', 'denegado', 'cancelado', 'vencido', 'fallido'].includes(resultado.estado)) {
                return finalizar(t, resultado.estado, motivoFila(resultado) ?? 'El ejecutor interrumpió la muestra.');
            }
            t.archivos = verificarResultado(t, resultado);
            return finalizar(t, vigente(ctx, t, 'consultar') ?? 'completado');
        } catch {
            return finalizar(t, 'fallido', 'Muestra sin resultado verificable.');
        }
    }

    function procesar() {
        const t = cola.pendientes()[0];
        if (!t) return { estado: 'no disponible', motivo: 'Sin trabajos pendientes.' };
        return cola.exclusivo(t.id, () => procesarTrabajo(t.id));
    }

    function detener(t, estado, motivo) {
        const resultado = finalizar(t, estado, motivo);
        canal.avisar({ trabajo: t.id, estado, motivo });
        return resultado;
    }

    function enviar(ctx, t, archivo, destinatario) {
        const estado = vigente(ctx, t, 'entregar', archivo.formato);
        if (estado) return detener(t, estado, 'Entrega interrumpida.');
        const bytes = contenido(t, archivo);
        // Registrar el intento antes de entregar. Una caída deja el acuse incierto y bloquea reintentos.
        const acuse = { formato: archivo.formato, estado: 'incierto' };
        t.acuses.push(acuse);
        cola.guardar(t);
        const permiso = vigente(ctx, t, 'entregar', archivo.formato);
        if (permiso) return detener(t, permiso, 'Entrega interrumpida.');
        const confirmacion = canal.simular({ destinatario, formato: archivo.formato, bytes,
            archivo: referencia(t, archivo.formato), trabajo: t.id });
        if (confirmacion !== 'confirmado') return detener(t, 'fallido', 'Acuse incierto. Revisar con el titular.');
        acuse.estado = 'confirmado';
        cola.guardar(t);
        return null;
    }

    function entregarTrabajo(ctx, id) {
        const t = cola.leer(id);
        if (t.estado !== 'completado') return estadoPublico(t);
        if (t.acuses.some(a => a.estado !== 'confirmado')) return detener(t, 'fallido', 'Acuse incierto.');
        try {
            for (const archivo of t.archivos) {
                if (t.acuses.some(a => a.formato === archivo.formato)) continue;
                const { trabajo, destinatario } = origen(ctx, t.solicitud);
                if (!coincide(trabajo, t)) return detener(t, 'denegado', 'Autorización modificada.');
                const fallo = enviar(ctx, t, archivo, destinatario);
                if (fallo) return fallo;
            }
            return { estado: 'completado', acuses: t.acuses };
        } catch {
            return detener(t, 'fallido', 'Entrega sin confirmación. Revisar con el titular.');
        }
    }

    function entregar(ctx, datos) {
        if (!datos || Object.keys(datos).length !== 2 || !Array.isArray(datos.formatos)) return rechazo();
        const t = obtener(ctx, { trabajo: datos.trabajo });
        if (!t || datos.formatos.length !== t.formatos.length
            || !t.formatos.every(f => datos.formatos.includes(f))) return rechazo();
        const estado = vigente(ctx, t, 'entregar');
        if (estado) return { estado };
        return cola.exclusivo(t.id, () => entregarTrabajo(ctx, t.id));
    }

    return { catalogo: () => catalogo(entrada), solicitar_muestra, consultar_muestra, resolver_resultado, cancelar, procesar, entregar };
}

module.exports = { crearAdaptador };
