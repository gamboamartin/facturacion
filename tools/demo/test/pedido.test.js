'use strict';

const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { execFileSync, spawnSync } = require('node:child_process');
const pedido = require('../recorridos/pedido');
const raiz = path.resolve(__dirname, '../../..');
const productos = [
    { id: 1, codigo: 'DEMO-MATERIAL', descripcion: 'Material' },
    { id: 2, codigo: 'DEMO-MANO-OBRA', descripcion: 'Mano de obra' },
    { id: 3, codigo: 'DEMO-ENVIO', descripcion: 'Envío' },
];
const partidas = [
    { codigo: 'DEMO-MATERIAL', cantidad: '2', precio: '149.50' },
    { codigo: 'DEMO-MANO-OBRA', cantidad: '1', precio: '85.25' },
    { codigo: 'DEMO-ENVIO', cantidad: '1', precio: '40.00' },
];

function php(script, args = []) {
    return execFileSync('php', ['--', ...args], { cwd: raiz, input: '<?php\n' + script, encoding: 'utf8' });
}

function preparar(t) {
    const carpeta = fs.mkdtempSync(path.join(os.tmpdir(), 'pedido-qa-'));
    t.after(() => fs.rmSync(carpeta, { recursive: true, force: true }));
    const plantilla = path.join(carpeta, 'plantilla.xlsx');
    php("require 'vendor/autoload.php'; file_put_contents($argv[1],"
        + " \\gamboamartin\\facturacion\\models\\_prefactura_pedido_excel::plantilla());", [plantilla]);
    return { carpeta, plantilla };
}

function generar(plantilla, filas, catalogo = productos) {
    return spawnSync('php', ['tools/demo/recorridos/pedido.php', plantilla], {
        cwd: raiz, input: JSON.stringify({ productos: catalogo, partidas: filas }),
    });
}

function leer(archivo) {
    return JSON.parse(php("require 'vendor/autoload.php'; echo json_encode("
        + "\\gamboamartin\\facturacion\\models\\_prefactura_pedido_excel::leer($argv[1],json_decode($argv[2],true)));",
        [archivo, JSON.stringify(productos)]));
}

test('El pedido variable conserva decimales y admite de una a cien filas', t => {
    const { carpeta, plantilla } = preparar(t);
    const archivo = path.join(carpeta, 'pedido.xlsx');
    const fila = { codigo: 'DEMO-MATERIAL', cantidad: '0.0001', precio: '123456789.1234' };
    for (const filas of [[fila], partidas, Array(100).fill(fila)]) {
        const resultado = generar(plantilla, filas);
        assert.equal(resultado.status, 0, resultado.stderr.toString());
        fs.writeFileSync(archivo, resultado.stdout);
        const leidas = leer(archivo);
        assert.equal(leidas.length, filas.length);
        for (const [i, dato] of leidas.entries()) {
            assert.equal(dato.cantidad, filas[i].cantidad);
            assert.equal(dato.valor_unitario, filas[i].precio);
            assert.equal(dato.descripcion, productos.find(p => p.codigo === filas[i].codigo).descripcion);
        }
    }
});

test('El pedido completo se rechaza por filas inválidas o archivos inseguros', t => {
    const { plantilla } = preparar(t);
    const fila = partidas[0];
    for (const cambio of [{ codigo: 'DEMO-OTRO' }, { cantidad: '0' }, { precio: '-1' },
        { cantidad: '1.00001' }, { precio: '=1+2' }, { cantidad: '2e2' }]) {
        const res = generar(plantilla, [fila, { ...fila, ...cambio }]);
        assert.equal(res.status, 1);
        assert.equal(res.stdout.length, 0);
        assert.match(res.stderr.toString(), /^Fila 3\./);
    }
    assert.equal(generar(plantilla, Array(101).fill(fila)).status, 1);
    assert.equal(generar(plantilla, [fila], [...productos, productos[0]]).status, 1);
    assert.equal(generar(plantilla, [fila], [{ ...productos[0], status: 'inactivo' }]).status, 1);
    php("require 'vendor/autoload.php'; $libro=\\PhpOffice\\PhpSpreadsheet\\IOFactory::load($argv[1]);"
        + " $libro->getActiveSheet()->setCellValue('C2','=1+2');"
        + " (new \\PhpOffice\\PhpSpreadsheet\\Writer\\Xlsx($libro))->save($argv[1]);", [plantilla]);
    assert.equal(generar(plantilla, [fila]).status, 1);
    fs.writeFileSync(plantilla, Buffer.alloc(2 * 1024 * 1024 + 1));
    assert.equal(generar(plantilla, [fila]).status, 1);
});

function vista(archivo = '') {
    const fuente = fs.readFileSync(path.join(raiz, 'pruebas/frontend/prefactura/renderizar.php'), 'utf8');
    const carga = "require $root.'/vendor/autoload.php'; $catalogos['com_producto']=json_decode($argv[4],true);"
        + "$catalogos['com_sucursal']=[$catalogos['com_sucursal'][0]];$controlador->prefactura_config['catalogos']=$catalogos;"
        + "if($argv[3]){$controlador->prefactura_config['pedido_importado']=true;"
        + "$controlador->prefactura_config['registro']['partidas']="
        + "\\gamboamartin\\facturacion\\models\\_prefactura_pedido_excel::leer($argv[3],$catalogos['com_producto']);}";
    const script = fuente.replace("$controlador->prefactura_config['folios']=", carga + "$controlador->prefactura_config['folios']=");
    return execFileSync('php', ['--', raiz, 'alta', archivo, JSON.stringify(productos)], { input: script, encoding: 'utf8' });
}

async function servir(page, carpeta, plantilla) {
    await page.route('**/*', async route => {
        const url = new URL(route.request().url());
        if (url.origin !== 'https://demo.invalid') return route.abort();
        if (url.pathname === '/js/fc_prefactura/prefactura.js') {
            return route.fulfill({ path: path.join(raiz, url.pathname) });
        }
        if (url.pathname !== '/index.php') return route.abort();
        const accion = url.searchParams.get('accion');
        if (accion === 'plantilla_pedido') return route.fulfill({ path: plantilla,
            headers: { 'content-disposition': 'attachment; filename=pedido.xlsx' } });
        if (accion === 'importar_pedido') {
            const body = route.request().postDataBuffer();
            const archivo = path.join(carpeta, 'prueba.xlsx');
            fs.writeFileSync(archivo, body.subarray(body.indexOf('PK\x03\x04'), body.lastIndexOf('PK\x05\x06') + 22));
            return route.fulfill({ contentType: 'text/html', body: vista(archivo) });
        }
        if (accion !== 'alta') return route.abort();
        return route.fulfill({ contentType: 'text/html', body: vista() });
    });
}

test('La revisión compara los tres productos y bloquea discrepancias en la interfaz', async t => {
    const { carpeta, plantilla } = preparar(t);
    const { chromium } = require(process.env.PLAYWRIGHT_MODULE || 'playwright');
    const browser = await chromium.launch({ executablePath: process.env.CHROME_BIN || '/usr/bin/google-chrome',
        args: ['--disable-dev-shm-usage'] });
    t.after(() => browser.close());
    const page = await browser.newPage({ acceptDownloads: true });
    await servir(page, carpeta, plantilla);
    for (const modo of ['correcto', 'codigo', 'subtotal']) {
        const trabajo = { plantilla: 'revision_prefactura' };
        const destino = fs.mkdtempSync(path.join(carpeta, 'caso-'));
        await page.goto('https://demo.invalid/index.php?accion=alta', { waitUntil: 'commit' });
        const paso = async etiqueta => {
            if (etiqueta !== 'Archivo seleccionado' || modo === 'correcto') return;
            await page.addInitScript(alteracion => {
                window.addEventListener('DOMContentLoaded', () => {
                    if (alteracion === 'codigo') document.querySelector('[data-pf-select="com_producto"]').value = '3';
                    else document.querySelector('[data-pf-estimate]').textContent = '$3.00';
                });
            }, modo);
        };
        const ejecutar = () => pedido({ page, trabajo, carpeta: destino, paso, caso: { partidas } });
        if (modo === 'correcto') {
            await ejecutar();
            assert.equal(trabajo.plantilla, 'revision_prefactura');
            assert.equal(trabajo.plantillaOriginal, 'plantilla-pedido.xlsx');
            assert.equal(trabajo.valores.subtotal, '424.25');
            assert.equal(trabajo.valores.estimado, true);
            assert.equal(trabajo.valores.total, null);
            assert.deepEqual(trabajo.valores.partidas.map(f => f.importe), ['299.00', '85.25', '40.00']);
        } else {
            await assert.rejects(ejecutar(), /difiere del pedido/);
            assert.equal(trabajo.valores, undefined);
        }
    }
});
