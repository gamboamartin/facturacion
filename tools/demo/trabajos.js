'use strict';

const fs = require('node:fs');
const path = require('node:path');
const os = require('node:os');
const { spawnSync, execFileSync } = require('node:child_process');
const { createHash } = require('node:crypto');
const { idValido } = require('./solicitud');

const raiz = path.join(os.homedir(), '.local/share/ivitec-demo');
const limite = 20 * 60 * 1000;
const retencion = 24 * 60 * 60 * 1000;
const tipos = { pdf: 'application/pdf', mp4: 'video/mp4', png: 'image/png', json: 'application/json',
    xlsx: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' };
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
        if (/^(?:\d{2,3}\.png|recorrido\.mp4|revision-prefactura\.pdf|datos\.json|plantilla-pedido\.xlsx|\.cancelar)$/.test(archivo)) fs.unlinkSync(path.join(carpeta, archivo));
    }
    trabajo.estado = estado;
    trabajo.resultado = 'Evidencia retirada.';
    trabajo.pasos = [];
    delete trabajo.archivos;
    delete trabajo.valores;
    delete trabajo.parametros;
    delete trabajo.plantillaOriginal;
    trabajo.evidencia = null;
    guardar(trabajo);
}

function depurar() {
    let cantidad = 0;
    for (const id of fs.readdirSync(raiz).filter(idValido)) {
        const trabajo = leer(id);
        if (activos.has(trabajo.estado) || (trabajo.evidencia && Date.now() >= (trabajo.vence ?? trabajo.fin + retencion))) {
            retirar(trabajo, 'vencido');
            cantidad++;
        }
    }
    return cantidad;
}

function huella(solicitud) {
    return createHash('sha256').update(JSON.stringify(solicitud)).digest('hex');
}

function iniciar(solicitud, version, revision) {
    const carpeta = path.join(raiz, solicitud.id);
    fs.mkdirSync(carpeta, { mode: 0o700 });
    const trabajo = { ...solicitud, solicitudHash: huella(solicitud), version, revision, estado: 'pendiente', resultado: null,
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

function generarPdf(carpeta, valores) {
    const revision = path.join(__dirname, 'recorridos/revision.php');
    const pdf = execFileSync('php', ['-d', 'display_errors=0', revision], {
        input: JSON.stringify(valores), timeout: 20000, maxBuffer: 8 * 1024 * 1024, stdio: ['pipe','pipe','ignore'],
    });
    if (!pdf.subarray(0, 5).equals(Buffer.from('%PDF-'))) throw new Error('PDF inválido');
    fs.writeFileSync(path.join(carpeta, 'revision-prefactura.pdf'), pdf, { flag: 'wx', mode: 0o600 });
}

function evidencia(trabajo) {
    const carpeta = path.join(raiz, trabajo.id);
    const nombres = trabajo.pasos.map(p => p.archivo).filter(Boolean);
    if (trabajo.salidas.includes('mp4')) nombres.push('recorrido.mp4');
    if (trabajo.plantillaOriginal) nombres.push('plantilla-pedido.xlsx');
    if (trabajo.salidas.includes('pdf')) {
        generarPdf(carpeta, trabajo.valores);
        nombres.push('revision-prefactura.pdf');
    }
    verificar(trabajo);
    // La copia interna se sella antes de añadir el manifiesto al estado mutable.
    fs.writeFileSync(path.join(carpeta, 'datos.json'), JSON.stringify({ ...trabajo, estado: 'completado' }, null, 2) + '\n',
        { flag: 'wx', mode: 0o600 });
    nombres.push('datos.json');
    trabajo.archivos = nombres.map(referencia => {
        const contenido = fs.readFileSync(path.join(carpeta, referencia));
        if (!contenido.length) throw new Error('Archivo vacío');
        return { referencia, tipo: tipos[path.extname(referencia).slice(1)], tamano: contenido.length,
            sha256: createHash('sha256').update(contenido).digest('hex'), vence: trabajo.vence };
    });
    verificar(trabajo);
}

function terminar(trabajo, resultado, horas = 24) {
    if (resultado.estado !== 'completado') trabajo.estado = resultado.estado;
    trabajo.resultado = resultado.motivo;
    trabajo.fin = Date.now();
    if (resultado.estado !== 'completado') {
        retirar(trabajo, trabajo.estado);
        trabajo.resultado = resultado.motivo;
    } else {
        delete trabajo.etapa;
        trabajo.vence = trabajo.fin + horas * 3600000;
        evidencia(trabajo);
        trabajo.estado = 'completado';
    }
    guardar(trabajo);
    return trabajo;
}

module.exports = { raiz, huella, preparar, bloquear, guardar, leer, cancelar, depurar, iniciar, verificar, terminar };
