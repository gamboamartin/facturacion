'use strict';

const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { randomUUID } = require('node:crypto');
const trabajos = require('../trabajos');

function preparar(raiz) {
    fs.mkdirSync(raiz, { recursive: true, mode: 0o700 });
    const stat = fs.lstatSync(raiz);
    if (!stat.isDirectory() || stat.uid !== process.getuid() || (stat.mode & 0o077)) {
        throw new Error('La cola requiere un directorio privado.');
    }
}

function cola(raiz) {
    preparar(raiz);
    const ruta = id => path.join(raiz, id + '.json');

    function leer(id) {
        const archivo = ruta(id);
        if (!fs.existsSync(archivo)) return null;
        return JSON.parse(fs.readFileSync(archivo, 'utf8'));
    }

    function guardar(trabajo, nuevo = false) {
        const temporal = path.join(raiz, randomUUID());
        const archivo = ruta(trabajo.id);
        fs.writeFileSync(temporal, JSON.stringify(trabajo), { flag: 'wx', mode: 0o600 });
        if (!nuevo) return fs.renameSync(temporal, archivo);
        try {
            // Una reserva concurrente nunca puede reemplazar un trabajo ya iniciado.
            fs.linkSync(temporal, archivo);
        } catch (error) {
            if (error.code !== 'EEXIST') throw error;
        } finally {
            fs.unlinkSync(temporal);
        }
    }

    // La marca de cancelación es independiente del bloqueo del trabajador.
    function cancelar(id) {
        fs.writeFileSync(path.join(raiz, id + '.cancelado'), '', { mode: 0o600 });
    }

    function bloqueado(id) {
        return fs.existsSync(path.join(raiz, id + '.cancelado'));
    }

    function exclusivo(id, operacion) {
        const bloqueo = path.join(raiz, id + '.lock');
        try {
            fs.mkdirSync(bloqueo, { mode: 0o700 });
        } catch (error) {
            if (error.code === 'EEXIST') return { estado: 'en curso' };
            throw error;
        }
        try {
            return operacion();
        } finally {
            fs.rmdirSync(bloqueo);
        }
    }

    function pendientes() {
        return fs.readdirSync(raiz).filter(n => /^dem-[0-9a-f]{32}\.json$/.test(n))
            .map(n => leer(n.slice(0, -5))).filter(t => t.estado === 'pendiente');
    }

    return { leer, guardar, cancelar, bloqueado, exclusivo, pendientes };
}

/** Solo el trabajador local invoca el ejecutor. Nunca se aceptan rutas o programas del solicitante. */
function ejecutar(raiz, solicitud) {
    const dir = fs.mkdtempSync(path.join(raiz, 'ejecucion-'));
    const archivo = path.join(dir, 'solicitud.json');
    try {
        fs.writeFileSync(archivo, JSON.stringify(solicitud), { mode: 0o600, flag: 'wx' });
        const args = [path.join(__dirname, '../ivitec-demo'), 'ejecutar', '--solicitud', 'solicitud.json'];
        const salida = execFileSync(process.execPath, args, {
            cwd: dir, encoding: 'utf8', maxBuffer: 1024 * 1024, stdio: ['ignore', 'pipe', 'ignore'],
        });
        return JSON.parse(salida);
    } catch (error) {
        // El ejecutor usa código no cero para estados de rechazo o cancelación.
        if (!error.stdout) throw new Error('Ejecución interrumpida.');
        return JSON.parse(error.stdout);
    } finally {
        if (fs.existsSync(archivo)) fs.unlinkSync(archivo);
        fs.rmdirSync(dir);
    }
}

function leerArchivo(id, { referencia, tamano }) {
    const ruta = path.join(trabajos.raiz, id, referencia);
    const fd = fs.openSync(ruta, fs.constants.O_RDONLY | fs.constants.O_NONBLOCK | fs.constants.O_NOFOLLOW);
    try {
        const stat = fs.fstatSync(fd);
        if (!stat.isFile() || stat.uid !== process.getuid() || (stat.mode & 0o077) || stat.size !== tamano) {
            throw new Error('Archivo no autorizado.');
        }
        return fs.readFileSync(fd);
    } finally {
        fs.closeSync(fd);
    }
}

module.exports = { cola, ejecutar, leerArchivo };
