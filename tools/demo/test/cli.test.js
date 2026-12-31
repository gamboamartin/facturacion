'use strict';

const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { normalizar, argumentos, disponibilidad } = require('../solicitud');
const { permitida } = require('../navegador');
const { video, registrar } = require('../evidencia');
const catalogo = require('../recorridos/catalogo');

const base = new URL('https://demo.invalid/demo-ivitec/documentacion/');
const solicitud = { id: 'doc-001', escenario: 'prefactura-envio', vista: 'movil' };

test('Los argumentos y el JSON se normalizan igual, sin rutas ni instrucciones libres', () => {
    const [, args] = argumentos(['ejecutar', '--id', 'doc-001', '--escenario', 'prefactura-envio', '--vista', 'movil']);
    assert.deepEqual(normalizar(args), normalizar(solicitud));
    assert.throws(() => argumentos(['ejecutar', '--solicitud', '../solicitud.json']));
    assert.throws(() => argumentos(['estado', '--id', 'doc-001', '--id', 'doc-001']));
    for (const campos of [{ id: '../doc' }, { vista: 'otra' }, { url: 'https://otro.test' },
        { escenario: 'otro.js' }, { salidas: ['html'] }, { instalacion: 'produccion' }, { password: 'ficticia' }]) {
        assert.throws(() => normalizar({ ...solicitud, ...campos }));
    }
});

test('El catálogo distingue ausencia de función y permiso revocado', () => {
    const entrada = { escenarios: ['prefactura-envio'] };
    assert.equal(disponibilidad(entrada, 'prefactura-envio', { 'prefactura-envio': false }).estado, 'denegado');
    assert.equal(disponibilidad(entrada, 'prefactura-consulta').estado, 'denegado');
    assert.equal(disponibilidad(entrada, 'ticket-unico').estado, 'no disponible');
    assert.equal(disponibilidad(entrada, 'prefactura-envio', { 'prefactura-envio': true }).estado, 'disponible');
});

test('El navegador admite únicamente acciones de la demo y sus recursos', () => {
    const permiso = (url, method = 'GET') => permitida(base, { url: new URL(url, base).href, method });
    assert.ok(permiso('index.php?seccion=adm_session&accion=loguea', 'POST'));
    assert.ok(permiso('index.php?seccion=fc_prefactura&accion=modifica_bd', 'POST'));
    assert.ok(permiso('css/fc_prefactura/prefactura.css'));
    for (const url of ['../../index.php', '/demo-ivitec/index.php', 'https://otro.invalid/',
        'index.php?seccion=fc_factura&accion=timbra_xml', 'index.php?seccion=adm_usuario&accion=lista',
        'index.php?seccion=fc_prefactura&accion=crear_factura', 'api/sesion']) {
        assert.equal(permiso(url), false);
        assert.equal(permiso(url, 'POST'), false);
    }
});

test('Bloqueo, cancelación, caducidad y aislamiento local', () => {
    const home = fs.mkdtempSync(path.join(os.tmpdir(), 'demo-qa-'));
    const previo = process.env.HOME;
    process.env.HOME = home;
    try {
        const trabajos = require('../trabajos');
        trabajos.preparar();
        const fd = trabajos.bloquear();
        assert.ok(fd);
        assert.equal(trabajos.bloquear(), null);
        const primero = trabajos.iniciar(normalizar(solicitud), 'qa', 1);
        const segundo = trabajos.iniciar(normalizar({ ...solicitud, id: 'doc-002' }), 'qa', 1);
        trabajos.cancelar(primero.id);
        assert.throws(() => trabajos.verificar(primero));
        assert.equal(primero.estado, 'cancelado');
        trabajos.verificar(segundo);
        segundo.inicio = Date.now() - 1200001;
        assert.throws(() => trabajos.verificar(segundo));
        assert.equal(segundo.estado, 'vencido');
        fs.closeSync(fd);
        assert.throws(() => trabajos.leer('../doc'));
    } finally {
        process.env.HOME = previo;
        fs.rmSync(home, { recursive: true, force: true });
    }
});

function vista(modo, envio) {
    const raiz = path.resolve(__dirname, '../../..');
    const fuente = fs.readFileSync(path.join(raiz, 'pruebas/frontend/prefactura/renderizar.php'), 'utf8');
    const datos = "$d['partidas']=[['com_producto_id'=>1,'descripcion'=>'Arreglo','cantidad'=>'1','valor_unitario'=>'600'],"
        + "['com_producto_id'=>2,'descripcion'=>'Envío','cantidad'=>'1','valor_unitario'=>'" + envio + "']];";
    const php = fuente.replace('$registro=(new', datos + '$registro=(new');
    return execFileSync('php', ['--', raiz, modo], { input: php, encoding: 'utf8' });
}

test('Vistas nativas con datos ficticios, video y capturas sin conexión', async () => {
    const { chromium } = require(process.env.PLAYWRIGHT_MODULE || 'playwright');
    const carpeta = fs.mkdtempSync(path.join(os.tmpdir(), 'demo-ui-'));
    const browser = await chromium.launch({ executablePath: process.env.CHROME_BIN || '/usr/bin/google-chrome',
        args: ['--disable-dev-shm-usage'] });
    try {
        const page = await browser.newPage({ viewport: { width: 390, height: 844 } });
        const raiz = path.resolve(__dirname, '../../..');
        await page.route('**/*', async route => {
            const url = new URL(route.request().url());
            if (url.origin !== base.origin) return route.abort();
            const recurso = url.pathname.slice(base.pathname.length);
            if (recurso === 'index.php') {
                const accion = url.searchParams.get('accion');
                if (accion === 'modifica_bd') {
                    assert.match(route.request().postData(), /valor_unitario%5D=50/);
                    return route.fulfill({ status: 303, headers: { location: 'index.php?accion=consulta' } });
                }
                const html = accion === 'consulta' ? vista('consulta', 50) : vista('modifica', 80);
                return route.fulfill({ contentType: 'text/html', body: html });
            }
            if (['css/fc_prefactura/prefactura.css', 'js/fc_prefactura/prefactura.js'].includes(recurso)) {
                return route.fulfill({ path: path.join(raiz, recurso) });
            }
            return route.abort();
        });
        await page.goto(new URL('index.php?accion=modifica', base).href);
        const trabajo = { salidas: ['png', 'mp4'], pasos: [] };
        const detener = await video(page, carpeta);
        const paso = registrar(page, carpeta, trabajo, () => {});
        const caso = { concepto: 'Arreglo', importe: 600, envio: 80, nuevo: 50 };
        try {
            await catalogo['prefactura-envio'].ejecutar({ page, caso, paso });
        } finally {
            await detener();
        }
        assert.equal(trabajo.pasos.length, 4);
        assert.equal(trabajo.pasos.at(-1).observado.subtotal, 650);
        assert.equal(fs.readdirSync(carpeta).filter(n => n.endsWith('.png')).length, 4);
        assert.ok(fs.statSync(path.join(carpeta, 'recorrido.mp4')).size > 1000);
        await catalogo['prefactura-consulta'].ejecutar({ page, caso: { ...caso, envio: 50 }, paso });
        assert.equal(trabajo.pasos.length, 5);
    } finally {
        await browser.close();
        fs.rmSync(carpeta, { recursive: true, force: true });
    }
});
