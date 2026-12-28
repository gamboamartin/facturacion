'use strict';

const assert = require('assert').strict;
const fs = require('fs');
const path = require('path');
const { chromium } = require(process.env.PLAYWRIGHT_MODULE
    || '/home/em3/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');

const datos = JSON.parse(fs.readFileSync(0, 'utf8'));
const origen = 'http://aguaban-enlace.test';
const casos = [];
const errores = [];
let externas = 0;

async function abrir(contexto, modo, width = 1280) {
    const pagina = await contexto.newPage();
    await pagina.setViewportSize({ width, height: 850 });
    pagina.setDefaultTimeout(4000);
    pagina.on('pageerror', error => errores.push(error.message));
    await pagina.goto(origen + '/index.php?fixture=' + modo);
    return pagina;
}

async function campos(formulario) {
    return formulario.evaluate(form => Object.fromEntries(new FormData(form)));
}

async function lista(contexto) {
    const pagina = await abrir(contexto, 'lista');
    assert.equal(await pagina.locator('.ae-periodo').count(), 7);
    const facturada = pagina.locator('.ae-periodo').filter({hasText: 'PF-002'});
    assert.ok(await facturada.getByText('Precio por m³ · IVA incluido').isVisible());
    assert.ok(await facturada.getByText('1981.7200', {exact: true}).isVisible());
    assert.ok(await pagina.getByText('Precio por m³ · Sin IVA').first().isVisible());
    assert.equal(await pagina.locator('norte').count(), 0);
    assert.equal(await pagina.getByText('500.0000', { exact: true }).count(), 2);
    const filtro = pagina.getByRole('search');
    await filtro.getByLabel('Servicio, punto o receptor').fill('TOMA-01');
    await filtro.getByLabel('Estado del vínculo').selectOption('por_vincular');
    assert.equal((await campos(filtro)).q, 'TOMA-01');
    assert.equal((await campos(filtro)).accion, 'lista');
    assert.equal(await pagina.getByRole('link', { name: 'PF-001' }).count(), 2);
    assert.equal(await pagina.getByRole('link', { name: 'A-17' }).count(), 0);
    assert.equal(await pagina.getByRole('button', { name: 'Previsualizar prefactura' }).count(), 2);
    const fechaAlterna = pagina.locator('.ae-periodo').filter({hasText: 'Elige una fecha de emisión'});
    assert.ok(await fechaAlterna.getByLabel('Fecha de emisión').isVisible());
    const vista = pagina.locator('.ae-periodo form').first();
    await vista.getByLabel('Fecha de emisión').fill('2026-12-04');
    assert.equal((await campos(vista)).registro_id, '7');
    assert.equal((await campos(vista)).fecha, '2026-12-04');
    assert.equal((await campos(vista)).accion, 'previsualizar');
    await pagina.close();
    casos.push('lista_filtra_y_muestra_estados_sin_exponer_facturas');
}

async function configurar(contexto) {
    const pagina = await abrir(contexto, 'configurar');
    const formulario = pagina.locator('#ae-formulario');
    await formulario.getByLabel('Punto de medición').selectOption('12');
    assert.equal(await formulario.getByLabel('Cliente y sucursal').inputValue(), '30');
    const anterior = formulario.locator('#ae-anterior');
    assert.equal(await anterior.inputValue(), '');
    await anterior.selectOption('19');
    assert.equal((await campos(formulario)).sustituye_regla_id, '19');
    await formulario.getByLabel('Punto de medición').selectOption('14');
    assert.equal(await anterior.locator('option[value="19"]').evaluate(opcion => opcion.disabled), true);
    assert.equal(await anterior.inputValue(), '');
    await formulario.getByLabel('Fecha para determinar la tarifa').selectOption('emision');
    assert.ok(await anterior.isDisabled());
    await formulario.getByLabel('Fecha para determinar la tarifa').selectOption('fin_periodo');
    assert.equal(await formulario.getByLabel('Cliente y sucursal').inputValue(), '31');
    await formulario.getByLabel('Moneda').selectOption('8');
    assert.ok(await pagina.getByText('12.500000 MXN').isVisible());
    assert.ok(await pagina.getByText('57.470000 MXN').isVisible());
    assert.ok(await pagina.getByText('Precio por m³ · IVA incluido').isVisible());
    assert.ok(await pagina.getByText('01/11/2026 · Sin fecha final').first().isVisible());
    await formulario.getByLabel('Producto de servicio (E48)').selectOption('10');
    const tarifa = formulario.getByLabel('Precio por m³');
    for (const valor of ['', '0', '0.000000', '-1', '12.3456789']) {
        await tarifa.fill(valor);
        assert.equal(await tarifa.evaluate(campo => campo.validity.valid), false);
    }
    await tarifa.fill('12.345678');
    assert.equal(await tarifa.evaluate(campo => campo.validity.valid), true);
    const captura = await campos(formulario);
    assert.equal(captura.iva_incluido, '0');
    await formulario.getByLabel('IVA en la tarifa').selectOption('1');
    await tarifa.fill('57.47');
    const conIva = await campos(formulario);
    assert.equal(conIva.iva_incluido, '1');
    assert.equal(conIva.precio_m3, '57.47');
    assert.equal(captura.precio_m3, '12.345678');
    assert.equal(captura['cabecera[com_tipo_cambio_id]'], '50');
    assert.equal(captura['cabecera[dp_calle_pertenece_id]'], '5');
    assert.equal(captura['cabecera[cat_sat_regimen_fiscal_id]'], '6');
    assert.equal(captura.fecha_tarifa, 'fin_periodo');
    assert.equal(captura.csrf, 'QA-CSRF');
    assert.equal(await formulario.getAttribute('method'), 'post');
    assert.equal(await pagina.getByRole('button', { name: 'Desactivar regla' }).count(), 2);
    await pagina.close();
    casos.push('regla_asocia_punto_emisor_moneda_y_sucursal');
}

async function propuesta(contexto) {
    const pagina = await abrir(contexto, 'previsualizar');
    assert.ok(await pagina.getByText('01/12/2026 al 02/12/2026').isVisible());
    for (const texto of ['40.000 m³', '12.500000', '500.0000', '1 servicio (E48)', '02/12/2026 · Fin del periodo', '80.00']) {
        assert.ok(await pagina.getByText(texto, { exact: true }).isVisible());
    }
    assert.ok(await pagina.getByText('580.00', { exact: true }).isVisible());
    await pagina.getByText('Evidencias del cierre (1)').click();
    assert.ok(await pagina.getByText('Archivo #22 · Lectura #5').isVisible());
    const form = pagina.locator('form');
    assert.equal(await form.getAttribute('method'), 'post');
    const destino = new URL(await form.getAttribute('action'), origen);
    assert.equal(destino.searchParams.get('accion'), 'generar');
    assert.equal(destino.searchParams.get('registro_id'), '7');
    assert.deepEqual(await campos(form), { csrf: 'QA-CSRF', fecha: '2026-12-03', huella: 'a'.repeat(64) });
    await pagina.close();
    const conIva = await abrir(contexto, 'con_iva');
    for (const texto of ['Precio por m³ · IVA incluido', '57.470000', 'Importe sin IVA', '1981.7200',
        'Subtotal', '1981.72', 'IVA', '317.08', 'Total', '2298.80']) {
        assert.ok(await conIva.getByText(texto, { exact: true }).isVisible());
    }
    await conIva.close();
    casos.push('vista_previa_confirma_huella_sin_enviar_al_servidor');
}

async function restricciones(contexto) {
    const restringida = await abrir(contexto, 'sin_permiso');
    assert.equal(await restringida.getByRole('link', { name: 'Configurar servicios' }).count(), 0);
    assert.equal(await restringida.locator('form').count(), 0);
    await restringida.close();
    const vacia = await abrir(contexto, 'sin_datos');
    assert.ok(await vacia.getByRole('button', { name: 'Guardar regla' }).isDisabled());
    await vacia.close();
    const error = await abrir(contexto, 'error');
    assert.ok(await error.getByRole('alert').isVisible());
    assert.ok(await error.getByRole('link', { name: 'Revisar de nuevo' }).isVisible());
    await error.close();
    const generada = await abrir(contexto, 'generada');
    assert.ok(await generada.getByRole('status').isVisible());
    await generada.close();
    casos.push('restricciones_y_errores_sin_acciones_indebidas');
}

async function movil(contexto, sinJs) {
    for (const modo of ['lista', 'configurar', 'previsualizar', 'con_iva']) {
        const pagina = await abrir(contexto, modo, 390);
        assert.ok(await pagina.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        assert.equal(await pagina.evaluate(() => innerWidth), 390);
        await pagina.screenshot({ path: path.join(datos.salida, modo + '-390.png'), fullPage: true });
        await pagina.close();
    }
    const manual = await abrir(sinJs, 'configurar', 390);
    const formulario = manual.locator('#ae-formulario');
    await formulario.getByLabel('Punto de medición').selectOption('12');
    await formulario.getByLabel('Cliente y sucursal').selectOption('30');
    await formulario.getByLabel('IVA en la tarifa').selectOption('1');
    assert.equal((await campos(formulario)).iva_incluido, '1');
    assert.equal((await campos(formulario))['cabecera[com_sucursal_id]'], '30');
    await manual.close();
    casos.push('navegacion_sin_js_y_adaptacion_movil');
}

function interceptar(ruta) {
    const url = new URL(ruta.request().url());
    const pagina = datos.paginas[url.searchParams.get('fixture')];
    if (url.origin === origen && url.pathname === '/index.php' && pagina) {
        return ruta.fulfill({ contentType: 'text/html', body: pagina });
    }
    if (url.origin === origen && datos.recursos[url.pathname]) {
        const tipo = url.pathname.endsWith('.css') ? 'text/css' : 'application/javascript';
        return ruta.fulfill({ contentType: tipo, body: datos.recursos[url.pathname] });
    }
    externas += Number(url.origin !== origen);
    return ruta.abort();
}

(async () => {
    const navegador = await chromium.launch({
        executablePath: process.env.CHROME_BIN || '/opt/google/chrome/chrome', headless: true,
        args: ['--no-sandbox', '--disable-dev-shm-usage'],
    });
    try {
        const contexto = await navegador.newContext();
        await contexto.route('**/*', interceptar);
        await lista(contexto);
        await configurar(contexto);
        await propuesta(contexto);
        await restricciones(contexto);
        const sinJs = await navegador.newContext({ javaScriptEnabled: false });
        await sinJs.route('**/*', interceptar);
        await movil(contexto, sinJs);
        assert.deepEqual(errores, []);
        assert.equal(externas, 0);
        process.stdout.write(JSON.stringify({ estado: 'PASS_AGUABAN_ENLACE_UI', casos, solicitudes_externas: externas }));
    } finally {
        await navegador.close();
    }
})().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
