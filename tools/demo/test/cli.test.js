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
    assert.equal(normalizar({ ...solicitud, escenario: 'pedido-excel' }).caso, 'pedido-demo');
    const fila = { codigo: 'DEMO-ENVIO', cantidad: '1', precio: '0.00' };
    const pedido = { ...solicitud, escenario: 'pedido-excel', plantilla: 'revision_prefactura',
        parametros: { partidas: [fila] }, salidas: ['pdf'] };
    const [, parametros] = argumentos(['ejecutar','--id','doc-001','--escenario','pedido-excel','--vista','movil',
        '--plantilla','revision_prefactura','--parametros', JSON.stringify(pedido.parametros),'--salidas','pdf']);
    assert.deepEqual(normalizar(parametros), normalizar(pedido));
    const ceros = normalizar({ ...pedido, parametros: { partidas: [{ ...fila, cantidad: '0002', precio: '00149.50' }] } });
    assert.equal(ceros.parametros.partidas[0].cantidad, '2');
    assert.equal(ceros.parametros.partidas[0].precio, '149.50');
    assert.throws(() => normalizar({ ...pedido, caso: 'pedido-demo' }));
    assert.throws(() => normalizar({ ...pedido, plantilla: 'otro' }));
    assert.throws(() => normalizar({ ...pedido, parametros: { partidas: Array(101).fill(fila) } }));
    for (const cambio of [{ cantidad: 1 }, { precio: '1.00001' }, { precio: '=1+2' }, { ruta: '/tmp' }]) {
        assert.throws(() => normalizar({ ...pedido, parametros: { partidas: [{ ...fila, ...cambio }] } }));
    }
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
    assert.equal(disponibilidad(entrada, 'pedido-excel').estado, 'denegado');
    assert.equal(disponibilidad(entrada, 'prefactura-envio', { 'prefactura-envio': true }).estado, 'disponible');
});

test('El navegador admite únicamente acciones de la demo y sus recursos', () => {
    const permiso = (url, method = 'GET') => permitida(base, { url: new URL(url, base).href, method });
    assert.ok(permiso('index.php?seccion=adm_session&accion=loguea', 'POST'));
    assert.ok(permiso('index.php?seccion=fc_prefactura&accion=modifica_bd', 'POST'));
    assert.ok(permiso('css/fc_prefactura/prefactura.css'));
    const pedido = (accion, method) => permitida(base,
        { url: new URL('index.php?seccion=fc_prefactura&accion=' + accion, base).href, method }, 'pedido-excel');
    assert.ok(pedido('alta', 'GET'));
    assert.ok(pedido('plantilla_pedido', 'GET'));
    assert.ok(pedido('importar_pedido', 'POST'));
    assert.equal(pedido('alta_bd', 'POST'), false);
    assert.equal(pedido('modifica_bd', 'POST'), false);
    assert.equal(permiso('index.php?seccion=fc_prefactura&accion=importar_pedido', 'POST'), false);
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
        const pedido = normalizar({ id: 'doc-003', escenario: 'pedido-excel', salidas: ['pdf'],
            parametros: { partidas: [{ codigo: 'DEMO-MATERIAL', cantidad: '1', precio: '0' }] } });
        const revision = trabajos.iniciar(pedido, 'qa', 2);
        revision.valores = { partidas: [{ codigo: 'DEMO-MATERIAL', descripcion: 'Material', cantidad: '1',
            precio: '0.00', importe: '0.00' }], subtotal: '0.00', moneda: 'MXN', estimado: true };
        const terminado = trabajos.terminar(revision, { estado: 'completado', motivo: 'Verificado' }, 1);
        assert.deepEqual(terminado.archivos.map(a => a.tipo), ['application/pdf', 'application/json']);
        assert.equal(terminado.vence, terminado.fin + 3600000);
        const pdf = path.join(trabajos.raiz, pedido.id, 'revision-prefactura.pdf');
        assert.equal(fs.readFileSync(pdf).subarray(0, 5).toString(), '%PDF-');
        terminado.vence = Date.now() - 1;
        trabajos.guardar(terminado);
        const segundo = trabajos.iniciar(normalizar({ ...solicitud, id: 'doc-002' }), 'qa', 1);
        trabajos.cancelar(primero.id);
        assert.throws(() => trabajos.verificar(primero));
        assert.equal(primero.estado, 'cancelado');
        const plantilla = path.join(trabajos.raiz, primero.id, 'plantilla-pedido.xlsx');
        fs.writeFileSync(plantilla, 'ficticia');
        const captura = path.join(trabajos.raiz, primero.id, '103.png');
        fs.writeFileSync(captura, 'ficticia');
        trabajos.terminar(primero, { estado: 'cancelado', motivo: 'Cancelado' });
        assert.equal(fs.existsSync(plantilla), false);
        assert.equal(fs.existsSync(captura), false);
        trabajos.verificar(segundo);
        segundo.inicio = Date.now() - 1200001;
        assert.throws(() => trabajos.verificar(segundo));
        assert.equal(segundo.estado, 'vencido');
        fs.closeSync(fd);
        trabajos.depurar();
        assert.equal(fs.existsSync(pdf), false);
        const vencido = trabajos.leer(pedido.id);
        assert.equal(vencido.parametros, undefined);
        assert.equal(vencido.solicitudHash, trabajos.huella(pedido));
        assert.throws(() => trabajos.leer('../doc'));
    } finally {
        process.env.HOME = previo;
        fs.rmSync(home, { recursive: true, force: true });
    }
});

function vista(modo, envio, pedido = null) {
    const raiz = path.resolve(__dirname, '../../..');
    const fuente = fs.readFileSync(path.join(raiz, 'pruebas/frontend/prefactura/renderizar.php'), 'utf8');
    const datos = "$d['partidas']=[['com_producto_id'=>1,'descripcion'=>'Arreglo','cantidad'=>'1','valor_unitario'=>'600'],"
        + "['com_producto_id'=>2,'descripcion'=>'Envío','cantidad'=>'1','valor_unitario'=>'" + envio + "']];";
    let php = fuente.replace('$registro=(new', datos + '$registro=(new');
    if (modo !== 'alta') {
        php = php.replace('$registro=(new', "$catalogos['com_producto'][0]['codigo']='DEMO-ARREGLO';"
            + "$catalogos['com_producto'][1]['codigo']='DEMO-ENVIO';$registro=(new");
    }
    if (modo === 'alta') {
        const productos = "$catalogos['com_producto'][0]['codigo']='DEMO-MATERIAL';"
            + "$catalogos['com_producto'][0]['descripcion']='Material';"
            + "$catalogos['com_producto'][1]['codigo']='DEMO-MANO-OBRA';"
            + "$catalogos['com_producto'][1]['descripcion']='Mano de obra';"
            + "$catalogos['com_producto'][]=array_replace($catalogos['com_producto'][0],"
            + "['id'=>3,'codigo'=>'DEMO-ENVIO','descripcion'=>'Envío']);"
            + "$catalogos['com_sucursal']=[$catalogos['com_sucursal'][0]];$controlador->prefactura_config['catalogos']=$catalogos;";
        php = php.replace("$controlador->prefactura_config['folios']=", productos + "$controlador->prefactura_config['folios']=");
    }
    if (pedido) {
        const importacion = "require $root.'/vendor/autoload.php';"
            + "$controlador->prefactura_config['pedido_importado']=true;"
            + "$controlador->prefactura_config['registro']['partidas']="
            + "\\gamboamartin\\facturacion\\models\\_prefactura_pedido_excel::leer($argv[3],$catalogos['com_producto']);";
        php = php.replace('$controlador->prefactura_config[\'folios\']=', importacion + '$controlador->prefactura_config[\'folios\']=');
        return execFileSync('php', ['--', raiz, modo, pedido], { input: php, encoding: 'utf8' });
    }
    return execFileSync('php', ['--', raiz, modo], { input: php, encoding: 'utf8' });
}

function pedidoExcel(raiz, carpeta) {
    const plantilla = execFileSync('php', ['-r', "require 'vendor/autoload.php';"
        + "echo \\gamboamartin\\facturacion\\models\\_prefactura_pedido_excel::plantilla();"], { cwd: raiz });
    return async (route, accion) => {
        if (accion === 'plantilla_pedido') {
            return route.fulfill({ headers: { 'content-disposition': 'attachment; filename=pedido.xlsx' },
                contentType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', body: plantilla });
        }
        if (accion === 'importar_pedido') {
            const body = route.request().postDataBuffer();
            const inicio = body.indexOf('PK\x03\x04');
            const fin = body.lastIndexOf('PK\x05\x06');
            assert.ok(inicio > 0 && fin > inicio);
            const archivo = path.join(carpeta, 'prueba.xlsx');
            fs.writeFileSync(archivo, body.subarray(inicio, fin + 22));
            return route.fulfill({ contentType: 'text/html', body: vista('alta', 0, archivo) });
        }
        return route.fulfill({ contentType: 'text/html', body: vista('alta', 0) });
    };
}

test('Vistas nativas con datos ficticios, video y capturas sin conexión', async () => {
    const { chromium } = require(process.env.PLAYWRIGHT_MODULE || 'playwright');
    const carpeta = fs.mkdtempSync(path.join(os.tmpdir(), 'demo-ui-'));
    const browser = await chromium.launch({ executablePath: process.env.CHROME_BIN || '/usr/bin/google-chrome',
        args: ['--disable-dev-shm-usage'] });
    try {
        const page = await browser.newPage({ viewport: { width: 390, height: 844 } });
        const raiz = path.resolve(__dirname, '../../..');
        const pedido = pedidoExcel(raiz, carpeta);
        await page.route('**/*', async route => {
            const url = new URL(route.request().url());
            if (url.origin !== base.origin) return route.abort();
            const recurso = url.pathname.slice(base.pathname.length);
            if (recurso === 'index.php') {
                const accion = url.searchParams.get('accion');
                if (['alta', 'importar_pedido', 'plantilla_pedido'].includes(accion)) return pedido(route, accion);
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
        // Como en la demo, el navegador permite interactuar antes de que llegue el JS diferido.
        await page.route('**/prefactura.js*', async route => {
            await new Promise(resolve => setTimeout(resolve, 450));
            await route.fallback();
        });
        await page.goto(new URL('index.php?accion=alta', base).href, { waitUntil: 'commit' });
        const casoPedido = { partidas: [
            { codigo: 'DEMO-MATERIAL', descripcion: 'Material', cantidad: 2, precio: 300 },
            { codigo: 'DEMO-MANO-OBRA', descripcion: 'Mano de obra', cantidad: 1, precio: 200 },
        ] };
        await catalogo['pedido-excel'].ejecutar({ page, caso: casoPedido, paso, carpeta, trabajo });
        assert.equal(trabajo.pasos.at(-1).observado.importe, 800);
        assert.equal(fs.existsSync(path.join(carpeta, 'plantilla-pedido.xlsx')), true);
    } finally {
        await browser.close();
        fs.rmSync(carpeta, { recursive: true, force: true });
    }
});
