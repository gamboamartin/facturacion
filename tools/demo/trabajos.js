'use strict';

const fs = require('node:fs');
const path = require('node:path');
const os = require('node:os');
const { spawnSync } = require('node:child_process');
const { idValido } = require('./solicitud');

const raiz = path.join(os.homedir(), '.local/share/ivitec-demo');
const limite = 20 * 60 * 1000;
const retencion = 24 * 60 * 60 * 1000;
const activos = new Set(['pendiente', 'en curso']);

function preparar() {
    fs.mkdirSync(raiz, { mode: 0o700, recursive: true });
    const stat = fs.lstatSync(raiz);
    if (!stat.isDirectory() || stat.uid !== process.getuid() || stat.mode & 0o077) throw new Error();
}

function bloquear() {
    const fd = fs.openSync(path.join(raiz, '.ejecucion'), 'a', 0o600);
    const proceso = spawnSync('/usr/bin/flock', ['-n', '3'], { stdio: ['ignore', 'ignore', 'ignore', fd] });
    if (proceso.status === 0) return fd;
    fs.closeSync(fd);
    return null;
}

function guardar(trabajo) {
    const carpeta = path.join(raiz, trabajo.id);
    const provisional = path.join(carpeta, '.resultado-' + process.pid);
    fs.writeFileSync(provisional, JSON.stringify(trabajo, null, 2) + '\n', { mode: 0o600 });
    fs.renameSync(provisional, path.join(carpeta, 'resultado.json'));
}

function leer(id) {
    if (!idValido(id)) throw new Error();
    const carpeta = path.join(raiz, id);
    if (!fs.existsSync(carpeta)) return null;
    if (!fs.lstatSync(carpeta).isDirectory()) throw new Error();
    return JSON.parse(fs.readFileSync(path.join(carpeta, 'resultado.json'), 'utf8'));
}

function cancelar(id) {
    const trabajo = leer(id);
    if (!trabajo || !activos.has(trabajo.estado)) return trabajo;
    fs.writeFileSync(path.join(raiz, id, '.cancelar'), '', { mode: 0o600 });
    return { ...trabajo, resultado: 'Cancelación solicitada.' };
}

function retirar(trabajo, estado) {
    const carpeta = path.join(raiz, trabajo.id);
    for (const archivo of fs.readdirSync(carpeta)) {
        if (/^(?:\d{2}\.png|recorrido\.mp4|plantilla-pedido\.xlsx|\.cancelar)$/.test(archivo)) fs.unlinkSync(path.join(carpeta, archivo));
    }
    trabajo.estado = estado;
    trabajo.resultado = 'Evidencia retirada.';
    trabajo.pasos = [];
    delete trabajo.plantilla;
    trabajo.evidencia = null;
    guardar(trabajo);
}

function depurar() {
    let cantidad = 0;
    for (const id of fs.readdirSync(raiz).filter(idValido)) {
        const trabajo = leer(id);
        if (activos.has(trabajo.estado) || (trabajo.evidencia && Date.now() >= trabajo.fin + retencion)) {
            retirar(trabajo, 'vencido');
            cantidad++;
        }
    }
    return cantidad;
}

function iniciar(solicitud, version, revision) {
    const carpeta = path.join(raiz, solicitud.id);
    fs.mkdirSync(carpeta, { mode: 0o700 });
    const trabajo = { ...solicitud, version, revision, estado: 'pendiente', resultado: null,
        evidencia: solicitud.id + '/', pasos: [], inicio: Date.now() };
    guardar(trabajo);
    return trabajo;
}

function verificar(trabajo) {
    if (fs.existsSync(path.join(raiz, trabajo.id, '.cancelar'))) {
        trabajo.estado = 'cancelado';
        throw new Error();
    }
    if (Date.now() >= trabajo.inicio + limite) {
        trabajo.estado = 'vencido';
        throw new Error();
    }
}

function terminar(trabajo, resultado) {
    trabajo.estado = resultado.estado;
    trabajo.resultado = resultado.motivo;
    trabajo.fin = Date.now();
    if (trabajo.estado !== 'completado') {
        retirar(trabajo, trabajo.estado);
        trabajo.resultado = resultado.motivo;
    } else {
        delete trabajo.etapa;
    }
    guardar(trabajo);
    return trabajo;
}

module.exports = { raiz, preparar, bloquear, guardar, leer, cancelar, depurar, iniciar, verificar, terminar };
