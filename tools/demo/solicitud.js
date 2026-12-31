'use strict';

const fs = require('node:fs');
const path = require('node:path');
const os = require('node:os');
const catalogo = require('./recorridos/catalogo');

const config = path.join(os.homedir(), '.config/ivitec-demo');
const vistas = { movil: [390, 844], escritorio: [1440, 900] };
const campos = ['id', 'instalacion', 'escenario', 'caso', 'vista', 'salidas'];
const idValido = id => typeof id === 'string' && /^[a-z0-9][a-z0-9-]{0,47}$/.test(id);
const demo = id => idValido(id) && /^demo-[a-z0-9-]{1,32}$/.test(id);

function exigir(condicion) {
    if (!condicion) throw new Error('Solicitud inválida');
}

function leerJson(ruta, privado) {
    const fd = fs.openSync(ruta, fs.constants.O_RDONLY | fs.constants.O_NOFOLLOW | fs.constants.O_NONBLOCK);
    try {
        const stat = fs.fstatSync(fd);
        exigir(stat.isFile() && stat.size < 65536 && stat.uid === process.getuid());
        exigir(!privado || (stat.mode & 0o077) === 0);
        return JSON.parse(fs.readFileSync(fd, 'utf8'));
    } finally {
        fs.closeSync(fd);
    }
}

function argumentos(argv) {
    const [accion, ...args] = argv;
    exigir(['listar', 'ejecutar', 'estado', 'cancelar', 'depurar'].includes(accion));
    if (args[0] === '--solicitud') {
        exigir(accion === 'ejecutar' && args.length === 2 && args[1] === 'solicitud.json');
        return [accion, leerJson('solicitud.json', false)];
    }
    const permitidos = { listar: ['instalacion'], ejecutar: campos, estado: ['id'], cancelar: ['id'], depurar: [] };
    const datos = {};
    for (let i = 0; i < args.length; i += 2) {
        const clave = args[i].slice(2);
        exigir(args[i] === '--' + clave && permitidos[accion].includes(clave) && !Object.hasOwn(datos, clave));
        exigir(args[i + 1] !== undefined);
        datos[clave] = clave === 'salidas' ? args[i + 1].split(',') : args[i + 1];
    }
    return [accion, datos];
}

function normalizar(datos) {
    exigir(datos && typeof datos === 'object' && !Array.isArray(datos));
    exigir(Object.keys(datos).every(k => campos.includes(k)));
    const { id, escenario, instalacion = 'demo-ivitec', caso = escenario === 'pedido-excel' ? 'pedido-demo' : 'floreria', vista = 'escritorio',
        salidas = ['png', 'mp4', 'json'] } = datos;
    exigir(idValido(id) && demo(instalacion) && idValido(escenario) && idValido(caso));
    exigir(typeof vista === 'string' && Object.hasOwn(vistas, vista));
    exigir(Array.isArray(salidas) && salidas.length && salidas.every(s => ['png', 'mp4', 'json'].includes(s)));
    return { id, instalacion, escenario, caso, vista, salidas: [...new Set([...salidas, 'json'])].sort() };
}

function cargar(instalacion) {
    exigir(demo(instalacion));
    const carpeta = fs.lstatSync(config);
    exigir(carpeta.isDirectory() && carpeta.uid === process.getuid() && !(carpeta.mode & 0o077));
    const entrada = leerJson(path.join(config, 'instalaciones.json'), true)[instalacion];
    const url = new URL(entrada.url);
    exigir(url.href === entrada.url && url.protocol === 'https:' && !url.username && !url.password);
    exigir(url.pathname === '/' + instalacion + '/documentacion/' && !url.search && !url.hash && !url.port);
    exigir(!/konsulta|consulta|facturacion[23]/i.test(url.hostname));
    exigir(typeof entrada.version === 'string' && /^[a-zA-Z0-9.-]{1,64}$/.test(entrada.version));
    exigir(idValido(entrada.perfil) && Array.isArray(entrada.escenarios) && entrada.casos);
    return { ...entrada, instalacion };
}

function dimensiones(entrada, vista) {
    const tamano = entrada.vistas?.[vista] ?? vistas[vista];
    exigir(Array.isArray(tamano) && tamano.length === 2 &&
        tamano.every(n => Number.isInteger(n) && n >= 320 && n <= 2160 && n % 2 === 0));
    return { width: tamano[0], height: tamano[1] };
}

function datosCaso(entrada, caso) {
    const datos = entrada.casos[caso];
    if (caso === 'pedido-demo') {
        exigir(Array.isArray(datos?.partidas) && datos.partidas.length === 2);
        for (const fila of datos.partidas) {
            exigir(/^DEMO-[A-Z-]{1,30}$/.test(fila.codigo) && /^[\p{L} ]{1,50}$/u.test(fila.descripcion));
            exigir([fila.cantidad, fila.precio].every(x => Number.isInteger(x) && x >= 1 && x <= 999999));
        }
        return datos;
    }
    exigir(datos && typeof datos.concepto === 'string' && /^[\p{L} ]{1,50}$/u.test(datos.concepto));
    exigir([datos.importe, datos.envio, datos.nuevo].every(x => Number.isInteger(x) && x >= 1 && x <= 999999));
    return datos;
}

function disponibilidad(entrada, escenario, permisos) {
    const recorrido = catalogo[escenario];
    if (!recorrido?.ejecutar) return { estado: 'no disponible', motivo: recorrido?.motivo ?? 'Escenario sin registrar.' };
    if (!entrada.escenarios.includes(escenario) || permisos?.[escenario] === false) {
        return { estado: 'denegado', motivo: 'Escenario sin autorización de documentación.' };
    }
    if (permisos && permisos[escenario] !== true) {
        return { estado: 'no disponible', motivo: 'La instalación no ofrece este recorrido.' };
    }
    return { estado: 'disponible' };
}

module.exports = { argumentos, normalizar, cargar, dimensiones, datosCaso, disponibilidad, idValido };
