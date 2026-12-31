'use strict';

const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { dimensiones, datosCaso, disponibilidad } = require('./solicitud');
const catalogo = require('./recorridos/catalogo');
const { video, registrar } = require('./evidencia');

function credencial(instalacion) {
    const salida = execFileSync('/usr/bin/python3', [path.join(__dirname, 'credencial.py'), 'leer', instalacion],
        { stdio: ['ignore', 'pipe', 'ignore'], timeout: 10000, maxBuffer: 4096 });
    try {
        return JSON.parse(salida);
    } finally {
        salida.fill(0);
    }
}

function permitida(base, request, escenario) {
    const url = new URL(request.url);
    if (url.origin !== base.origin || !url.pathname.startsWith(base.pathname)) return false;
    const ruta = url.pathname.slice(base.pathname.length);
    if (ruta === '') return request.method === 'GET';
    if (ruta !== 'index.php') {
        return request.method === 'GET' && /^(?:js|css|img|vendor)\/[a-zA-Z0-9/_.@+-]+$/.test(ruta)
            && !/\.php$/i.test(ruta);
    }
    const accion = url.searchParams.get('accion');
    const seccion = url.searchParams.get('seccion');
    if (seccion === 'fc_prefactura' && escenario === 'pedido-excel') {
        return (request.method === 'GET' && ['alta', 'plantilla_pedido'].includes(accion))
            || (request.method === 'POST' && accion === 'importar_pedido');
    }
    if (seccion === 'fc_prefactura' && ['alta', 'plantilla_pedido', 'importar_pedido'].includes(accion)) return false;
    if (request.method === 'POST') {
        return (seccion === 'adm_session' && accion === 'loguea')
            || (seccion === 'fc_prefactura' && accion === 'modifica_bd');
    }
    return request.method === 'GET' && ((seccion === 'adm_session' && ['login', 'inicio', 'logout'].includes(accion))
        || (seccion === 'fc_prefactura' && ['consulta', 'modifica'].includes(accion)));
}

async function restringir(page, entrada, escenario) {
    const base = new URL(entrada.url);
    const cdp = await page.context().newCDPSession(page);
    cdp.on('Fetch.requestPaused', ({ request, requestId }) => {
        const permitido = permitida(base, request, escenario);
        const metodo = permitido ? 'Fetch.continueRequest' : 'Fetch.failRequest';
        const parametros = permitido ? { requestId } : { requestId, errorReason: 'BlockedByClient' };
        cdp.send(metodo, parametros).catch(() => {});
    });
    await cdp.send('Fetch.enable', { patterns: [{ urlPattern: '*' }] });
}

async function ingresar(page, entrada, solicitud) {
    solicitud.etapa = 'abrir formulario';
    const login = await page.goto(entrada.url, { waitUntil: 'domcontentloaded' });
    if (!login.ok()) throw new Error('Acceso no disponible');
    const form = page.locator('form:has([name=password])');
    const accion = await form.evaluate(f => f.action);
    if (!permitida(new URL(entrada.url), { method: 'POST', url: accion }) || !accion.includes('accion=loguea')) {
        throw new Error('Formulario inválido');
    }
    solicitud.etapa = 'consultar llavero';
    const datos = credencial(entrada.instalacion);
    await form.locator('[name=user]').fill(datos.user);
    await form.locator('[name=password]').fill(datos.password);
    await form.evaluate((f, campos) => {
        for (const [name, value] of Object.entries(campos)) {
            const input = document.createElement('input');
            Object.assign(input, { type: 'hidden', name, value });
            f.appendChild(input);
        }
    }, { demo_escenario: solicitud.escenario, demo_caso: solicitud.caso ?? 'pedido-demo' });
    solicitud.etapa = 'ingreso nativo';
    const [respuesta] = await Promise.all([
        page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
        form.locator('button[type=submit],input[type=submit]').first().click(),
    ]);
    return respuesta?.status() ?? 500;
}

async function cerrar(page, entrada, sesion) {
    const url = new URL('index.php', entrada.url);
    url.search = new URLSearchParams({ seccion: 'adm_session', accion: 'logout', session_id: sesion });
    const respuesta = await page.goto(url.href, { waitUntil: 'domcontentloaded', timeout: 7000 });
    if (!respuesta || respuesta.status() >= 400) throw new Error('Cierre pendiente');
}

async function recorrer(page, entrada, trabajo, carpeta, verificar) {
    trabajo.etapa = 'verificar permisos';
    const enlace = page.locator('#demo-recorrido');
    const permisos = JSON.parse(await enlace.getAttribute('data-escenarios'));
    const version = await enlace.getAttribute('data-version');
    if (!version || !/^[a-zA-Z0-9.-]{1,64}$/.test(version)) throw new Error('Versión desconocida');
    if (trabajo.escenario === 'listar') return { permisos, version };
    if (version !== entrada.version) return { estado: 'denegado', motivo: 'Revisión de la demo desactualizada.' };
    const resultado = disponibilidad(entrada, trabajo.escenario, permisos);
    if (resultado.estado !== 'disponible') return resultado;
    trabajo.version = version;
    const recorrido = catalogo[trabajo.escenario];
    const destino = new URL(await enlace.evaluate(el => el.href));
    if (destino.searchParams.get('accion') !== recorrido.accion || destino.searchParams.get('seccion') !== 'fc_prefactura') {
        throw new Error('Destino no autorizado');
    }
    verificar();
    trabajo.etapa = 'iniciar grabación';
    const detener = trabajo.salidas.includes('mp4') ? await video(page, carpeta) : null;
    try {
        trabajo.etapa = 'abrir prefactura';
        await enlace.click();
        trabajo.etapa = 'comprobar conceptos';
        await recorrido.ejecutar({ page, caso: datosCaso(entrada, trabajo.caso, trabajo.parametros), carpeta, trabajo,
            paso: registrar(page, carpeta, trabajo, verificar) });
        return { estado: 'completado', motivo: 'Valores verificados en la interfaz.' };
    } finally {
        if (detener) await detener();
    }
}

async function navegador(entrada, trabajo, carpeta, verificar) {
    trabajo.etapa = 'iniciar navegador';
    const { chromium } = require(entrada.playwright ?? 'playwright');
    const browser = await chromium.launch({ executablePath: entrada.chromium ?? '/usr/bin/google-chrome',
        headless: true, args: ['--disable-dev-shm-usage'] });
    try {
        const page = await browser.newPage({ viewport: dimensiones(entrada, trabajo.vista ?? 'escritorio'),
            serviceWorkers: 'block', acceptDownloads: trabajo.escenario === 'pedido-excel' });
        page.setDefaultTimeout(12000);
        await restringir(page, entrada, trabajo.escenario);
        verificar();
        const codigo = await ingresar(page, entrada, trabajo);
        const url = new URL(page.url());
        const sesion = url.searchParams.get('session_id');
        if (codigo === 409) return { estado: 'no disponible', motivo: 'La demo está ocupada.' };
        if (!sesion || url.searchParams.get('accion') !== 'inicio') {
            return { estado: 'denegado', motivo: 'Acceso rechazado o revocado.' };
        }
        let revocada = false;
        page.on('response', r => {
            if ([401, 403].includes(r.status()) && r.request().isNavigationRequest()) revocada = true;
        });
        try {
            if (codigo >= 400) return { estado: 'denegado', motivo: 'El servidor rechazó el recorrido.' };
            return await recorrer(page, entrada, trabajo, carpeta, verificar);
        } catch (e) {
            if (!revocada) throw e;
            return { estado: 'denegado', motivo: 'El servidor revocó la sesión durante el recorrido.' };
        } finally {
            await cerrar(page, entrada, sesion).catch(e => {
                if (!revocada) {
                    trabajo.etapa = 'cerrar sesión';
                    throw e;
                }
            });
        }
    } finally {
        await browser.close();
    }
}

module.exports = { navegador, permitida };
