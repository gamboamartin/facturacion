'use strict';

const assert = require('assert').strict;
const fs = require('fs');
const path = require('path');
const { chromium } = require(process.env.PLAYWRIGHT_MODULE
    || '/home/em3/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');

const datos = JSON.parse(fs.readFileSync(0, 'utf8'));
const origen = 'http://aguaban-configuracion.test';
const casos = [];
const errores = [];
let externas = 0;

async function servir(contexto) {
    await contexto.route('**/*', (ruta) => {
        const url = new URL(ruta.request().url());
        const pagina = datos.paginas[url.searchParams.get('modo')];
        if (url.origin === origen && url.pathname === '/index.php' && pagina) {
            return ruta.fulfill({ contentType: 'text/html', body: pagina });
        }
        const recurso = datos.recursos[url.pathname];
        if (url.origin === origen && recurso) {
            return ruta.fulfill({
                contentType: url.pathname.endsWith('.css') ? 'text/css' : 'application/javascript',
                body: recurso,
            });
        }
        externas += Number(url.origin !== origen);
        return ruta.abort();
    });
}

async function abrir(contexto, modo, ancho = 1260) {
    const pagina = await contexto.newPage();
    await pagina.setViewportSize({ width: ancho, height: 900 });
    pagina.on('pageerror', (error) => errores.push(modo + ': ' + error.stack));
    await pagina.goto(`${origen}/index.php?modo=${modo}`);
    return pagina;
}

async function comprobarDesborde(pagina) {
    assert.ok(await pagina.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
}

async function datosFormulario(pagina, id, boton) {
    await pagina.locator(id).evaluate((formulario) => {
        formulario.addEventListener('submit', (evento) => {
            evento.preventDefault();
            window.envioFicticio = Object.fromEntries(new FormData(formulario));
        }, { once: true });
    });
    await pagina.getByRole('button', { name: boton, exact: true }).click();
    return pagina.evaluate(() => window.envioFicticio);
}

async function pruebaAlta(contexto) {
    const pagina = await abrir(contexto, 'punto_alta');
    const cliente = pagina.locator('[data-ac-ayuda="ac-ayuda-cliente"]');
    const botonCliente = cliente.locator('.dropdown-toggle');
    await botonCliente.focus();
    await pagina.keyboard.press('Enter');
    const buscador = pagina.getByPlaceholder('Buscar cliente');
    assert.ok(await buscador.isVisible());
    await buscador.fill('cliente-inexistente');
    assert.ok(await pagina.getByText(/No hay coincidencias para/).isVisible());
    await buscador.fill('XEXX010101000');
    await pagina.keyboard.press('ArrowDown');
    await pagina.keyboard.press('Enter');
    assert.equal(await cliente.locator('select').inputValue(), '18');
    await pagina.locator('#codigo').fill('T-071');
    await pagina.locator('#descripcion').fill('Punto de prueba');
    const datosEnvio = await datosFormulario(pagina, '#ac-formulario-punto', 'Guardar y continuar');
    assert.equal(datosEnvio.com_cliente_id, '18');
    assert.equal(datosEnvio.aguaban_ruta_id, '5');
    assert.equal(datosEnvio.tipo_punto, 'toma');
    assert.equal(new URL(await pagina.locator('form').getAttribute('action'), origen).searchParams.get('accion'), 'alta_bd');
    assert.ok(await pagina.getByText('Guarda el punto para habilitar la asignación de equipos.').isVisible());
    assert.equal(await pagina.getByRole('link', { name: /Agregar medidor/ }).count(), 0);
    casos.push('alta_punto_busca_cliente_por_rfc_y_conserva_contrato_nativo');
    await pagina.close();
}

async function pruebaPuntoGuardado(contexto) {
    const pagina = await abrir(contexto, 'punto_control', 390);
    await comprobarDesborde(pagina);
    assert.ok(await pagina.getByText('Cliente asignado', { exact: true }).isVisible());
    assert.ok(await pagina.getByText('Mide el consumo oficial del punto.').isVisible());
    assert.ok(await pagina.getByText('Serie AG-1041').isVisible());
    assert.ok(await pagina.getByText(/Es opcional/).isVisible());
    const contraste = await pagina.getByRole('link', { name: 'Agregar medidor de contraste' }).getAttribute('href');
    assert.equal(new URL(contraste, origen).searchParams.get('punto_configurar'), '71');
    assert.equal(new URL(contraste, origen).searchParams.get('rol'), 'cliente');
    assert.ok(await pagina.getByRole('link', { name: 'Buscar un medidor ya registrado' }).isVisible());
    assert.ok(await pagina.getByRole('link', { name: 'Registrar sustitución de medidor' }).isVisible());
    const atajo = pagina.getByRole('link', { name: 'Ir a los medidores del punto' });
    assert.ok(await atajo.isVisible());
    await atajo.press('Enter');
    await pagina.waitForURL((url) => url.hash === '#ac-medidores');
    assert.equal(await pagina.evaluate(() => document.activeElement.id), 'ac-medidores');
    await pagina.evaluate(() => window.scrollTo(0, 0));
    await pagina.screenshot({ path: path.join(datos.salida, 'punto-390.png'), fullPage: true });
    await pagina.setViewportSize({ width: 1260, height: 900 });
    await comprobarDesborde(pagina);
    await pagina.screenshot({ path: path.join(datos.salida, 'punto-1260.png'), fullPage: true });
    casos.push('punto_guardado_explica_control_contraste_e_inventario_responsivo');
    await pagina.close();
}

async function pruebaCisternaYPermisos(contexto) {
    const cisterna = await abrir(contexto, 'punto_cisterna');
    assert.ok(await cisterna.getByText('Puede registrar alturas sin medidor').isVisible());
    assert.ok(await cisterna.getByText('Cliente pendiente para prefacturar').isVisible());
    assert.equal(await cisterna.getByText('Medidor de control pendiente').count(), 0);
    const cisternaConEquipo = await abrir(contexto, 'punto_cisterna_control');
    assert.ok(await cisternaConEquipo.getByText('Medidor de control asignado').isVisible());
    assert.equal(await cisternaConEquipo.getByRole('link', { name: 'Registrar sustitución de medidor' }).count(), 0);
    const restringido = await abrir(contexto, 'punto_restringido');
    assert.ok(await restringido.getByText('Medidor de control asignado').isVisible());
    assert.equal(await restringido.getByText('Serie AG-1041').count(), 0);
    assert.equal(await restringido.getByRole('link', { name: /Editar medidor|Agregar medidor|sustitución|medidor ya registrado/ }).count(), 0);
    casos.push('cisterna_admite_alturas_y_los_enlaces_respetan_permisos');
    await Promise.all([cisterna.close(), cisternaConEquipo.close(), restringido.close()]);
}

async function pruebaMedidor(contexto) {
    const pagina = await abrir(contexto, 'medidor', 390);
    await comprobarDesborde(pagina);
    const volver = await pagina.getByRole('link', { name: 'Volver al punto de medición' }).getAttribute('href');
    assert.equal(new URL(volver, origen).searchParams.get('registro_id'), '71');
    assert.ok(await pagina.getByText('T-071 · Toma Avenida Sur', { exact: true }).first().isVisible());
    const visor = pagina.locator('[data-ac-visor-valor]');
    assert.equal(await visor.textContent(), '0012.34');
    await pagina.locator('#decimales').fill('6');
    assert.equal(await pagina.locator('#decimales').evaluate((campo) => campo.checkValidity()), false);
    await pagina.locator('#decimales').fill('0');
    assert.equal(await pagina.locator('#decimales').evaluate((campo) => campo.checkValidity()), true);
    await pagina.locator('#lectura_acumulada_actual').fill('0');
    assert.equal(await visor.textContent(), '000000');
    await pagina.locator('#digitos').fill('2');
    await pagina.locator('#lectura_acumulada_actual').fill('123');
    assert.equal(await visor.textContent(), '—');
    await pagina.locator('#digitos').fill('6');
    await pagina.locator('#decimales').fill('2');
    await pagina.locator('#lectura_acumulada_actual').fill('0012.34');
    assert.equal(await visor.textContent(), '0012.34');
    await pagina.getByText('Modelo y código QR opcionales', { exact: true }).click();
    await pagina.locator('#modelo').fill('Modelo ficticio');
    const datosEnvio = await datosFormulario(pagina, '#ac-formulario-medidor', 'Guardar medidor');
    assert.equal(datosEnvio.aguaban_punto_medicion_id, '71');
    assert.equal(datosEnvio.propietario, 'aguaban');
    assert.equal(datosEnvio.lectura_acumulada_actual, '0012.34');
    assert.equal(datosEnvio.modelo, 'Modelo ficticio');
    await pagina.screenshot({ path: path.join(datos.salida, 'medidor-390.png'), fullPage: true });
    casos.push('medidor_conserva_contexto_e_ilustra_ceros_y_decimales');
    await pagina.close();
}

async function pruebaSinJavascript(navegador) {
    const contexto = await navegador.newContext({ javaScriptEnabled: false });
    await servir(contexto);
    const pagina = await abrir(contexto, 'punto_alta', 390);
    await comprobarDesborde(pagina);
    const cliente = pagina.locator('select[name=com_cliente_id]');
    assert.ok(await cliente.isVisible());
    await cliente.selectOption('11');
    assert.equal(await cliente.inputValue(), '11');
    assert.ok(await pagina.getByRole('button', { name: 'Guardar y continuar' }).isVisible());
    casos.push('configuracion_conserva_formularios_nativos_sin_javascript');
    await contexto.close();
}

async function principal() {
    const navegador = await chromium.launch({
        executablePath: process.env.CHROME_BIN || '/opt/google/chrome/chrome', headless: true,
        args: ['--no-sandbox', '--disable-dev-shm-usage'],
    });
    try {
        const contexto = await navegador.newContext();
        await servir(contexto);
        await pruebaAlta(contexto);
        await pruebaPuntoGuardado(contexto);
        await pruebaCisternaYPermisos(contexto);
        await pruebaMedidor(contexto);
        await pruebaSinJavascript(navegador);
        assert.deepEqual(errores, []);
        console.log(JSON.stringify({ estado: 'PASS_AGUABAN_CONFIGURACION_UI', casos, solicitudes_externas: externas }));
    } finally {
        await navegador.close();
    }
}

principal().catch((error) => { console.error(error); process.exitCode = 1; });
