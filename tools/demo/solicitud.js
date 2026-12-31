'use strict';

const fs = require('node:fs');
const path = require('node:path');
const os = require('node:os');
const catalogo = require('./recorridos/catalogo');

const config = path.join(os.homedir(), '.config/ivitec-demo');
const vistas = { movil: [390, 844], escritorio: [1440, 900] };
const campos = ['id', 'instalacion', 'escenario', 'caso', 'vista', 'salidas', 'plantilla', 'parametros'];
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
        datos[clave] = args[i + 1];
        if (clave === 'salidas') datos[clave] = datos[clave].split(',');
        if (clave === 'parametros') datos[clave] = JSON.parse(datos[clave]);
    }
    return [accion, datos];
}

function validarPartida(fila, indice) {
    const error = campo => { throw Object.assign(new Error('Pedido inválido'),
        { motivo: 'Fila ' + (indice + 2) + '. Revisa ' + campo + '.' }); };
    if (!fila || typeof fila !== 'object' || Array.isArray(fila)
        || Object.keys(fila).some(k => !['codigo', 'descripcion', 'cantidad', 'precio'].includes(k))) error('las columnas');
    if (typeof fila.codigo !== 'string' || !/^DEMO-[A-Z0-9-]{1,30}$/.test(fila.codigo)) error('el código de producto');
    if (fila.descripcion !== undefined && (typeof fila.descripcion !== 'string'
        || !/^[\p{L}\p{N} .(),/-]{1,100}$/u.test(fila.descripcion.trim()))) error('la descripción');
    const decimal = valor => typeof valor === 'string' && /^[0-9]{1,9}(?:\.[0-9]{1,4})?$/.test(valor);
    if (!decimal(fila.cantidad) || !/[1-9]/.test(fila.cantidad)) error('la cantidad positiva');
    if (!decimal(fila.precio)) error('el precio unitario');
    const { codigo, descripcion } = fila;
    const limpiar = valor => valor.replace(/^0+(?=\d)/, '');
    const cantidad = limpiar(fila.cantidad);
    const precio = limpiar(fila.precio);
    return { codigo, cantidad, precio, ...(descripcion === undefined ? {} : { descripcion: descripcion.trim() }) };
}

function parametrizar(datos) {
    const { parametros, escenario } = datos;
    exigir(escenario === 'pedido-excel' && !Object.hasOwn(datos, 'caso'));
    exigir(parametros && Object.keys(parametros).length === 1 && Array.isArray(parametros.partidas));
    if (parametros.partidas.length < 1 || parametros.partidas.length > 100) {
        throw Object.assign(new Error('Pedido inválido'), { motivo: 'Incluye entre 1 y 100 conceptos.' });
    }
    return { partidas: parametros.partidas.map(validarPartida) };
}

function normalizar(datos) {
    exigir(datos && typeof datos === 'object' && !Array.isArray(datos));
    exigir(Object.keys(datos).every(k => campos.includes(k)));
    const { id, escenario, instalacion = 'demo-ivitec', vista = 'escritorio',
        salidas = ['png', 'mp4', 'json'] } = datos;
    const pedido = escenario === 'pedido-excel';
    const caso = datos.caso ?? (pedido ? 'pedido-demo' : 'floreria');
    exigir(idValido(id) && demo(instalacion) && idValido(escenario) && idValido(caso));
    exigir(!Object.hasOwn(datos, 'caso') || idValido(datos.caso));
    exigir(Object.hasOwn(vistas, vista) && typeof vista === 'string');
    const formatos = pedido ? ['png', 'mp4', 'json', 'pdf'] : ['png', 'mp4', 'json'];
    exigir(Array.isArray(salidas) && salidas.length && salidas.every(s => formatos.includes(s)));
    const solicitud = { id, instalacion, escenario, vista, salidas: [...new Set([...salidas, 'json'])].sort() };
    if (pedido) {
        exigir(!Object.hasOwn(datos, 'plantilla') || datos.plantilla === 'revision_prefactura');
        if (datos.plantilla || salidas.includes('pdf') || Object.hasOwn(datos, 'parametros')) {
            solicitud.plantilla = 'revision_prefactura';
        }
    } else exigir(!Object.hasOwn(datos, 'plantilla'));
    if (Object.hasOwn(datos, 'parametros')) solicitud.parametros = parametrizar(datos);
    else solicitud.caso = caso;
    return solicitud;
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
    const retencionHoras = entrada.retencionHoras ?? 24;
    exigir(Number.isInteger(retencionHoras) && retencionHoras >= 1 && retencionHoras <= 168);
    return { ...entrada, instalacion, retencionHoras };
}

function dimensiones(entrada, vista) {
    const tamano = entrada.vistas?.[vista] ?? vistas[vista];
    exigir(Array.isArray(tamano) && tamano.length === 2 &&
        tamano.every(n => Number.isInteger(n) && n >= 320 && n <= 2160 && n % 2 === 0));
    return { width: tamano[0], height: tamano[1] };
}

function datosCaso(entrada, caso, parametros) {
    if (parametros) return parametros;
    const datos = entrada.casos[caso];
    if (caso === 'pedido-demo') {
        exigir(Array.isArray(datos?.partidas) && datos.partidas.length >= 1 && datos.partidas.length <= 100);
        if (typeof datos.partidas[0].cantidad === 'string') return parametrizar({ escenario: 'pedido-excel', parametros: datos });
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
