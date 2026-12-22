'use strict';

const assert = require('assert').strict;
const fs = require('fs');
const path = require('path');
const { chromium } = require(process.env.PLAYWRIGHT_MODULE
    || '/home/em3/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');

const datos = JSON.parse(fs.readFileSync(0, 'utf8'));
const origen = 'http://aguaban-reportes.test';
const casos = [];
const errores = [];
let externas = 0;

async function abrir(contexto, modo, ancho = 1300) {
    const pagina = await contexto.newPage({ viewport: { width: ancho, height: 940 } });
    pagina.on('pageerror', (error) => errores.push(modo + ': ' + error.stack));
    await pagina.goto(origen + '/index.php?fixture=' + modo);
    return pagina;
}

async function parametros(enlace) {
    return new URL(await enlace.getAttribute('href'), origen);
}

async function diario(contexto) {
    const pagina = await abrir(contexto, 'diario');
    const tabla = pagina.getByRole('table', { name: 'Lecturas de Diario' });
    assert.ok(await tabla.getByRole('columnheader', { name: 'Aguabán mañana' }).isVisible());
    assert.ok(await tabla.getByRole('cell', { name: '000975', exact: true }).isVisible());
    assert.ok(await tabla.getByRole('cell', { name: '0', exact: true }).isVisible());
    assert.ok(await tabla.getByRole('row', { name: /Cisterna vecinal/ }).getByRole('cell', { name: '—' }).count() >= 1);
    assert.ok(await tabla.getByRole('cell', { name: 'Mercado <central>' }).isVisible());
    assert.equal(await tabla.locator('central').count(), 0);

    const formulario = pagina.getByRole('form', { name: 'Filtrar reportes de lecturas' });
    assert.equal(await formulario.locator('[name=seccion]').inputValue(), 'aguaban_medicion');
    assert.equal(await formulario.getByLabel('Punto, cliente, serie o ruta').inputValue(), 'Ruta 8');
    await formulario.getByLabel('Desde').fill('2026-12-01');
    assert.equal(await formulario.getByLabel('Hasta').inputValue(), '2026-12-01');
    await formulario.getByLabel('Reporte').selectOption('semanal');
    assert.ok(await pagina.getByText('Selecciona hasta siete días').isVisible());
    const semana = await parametros(pagina.getByRole('link', { name: 'Semana en curso' }));
    assert.equal(semana.searchParams.get('desde'), '2026-11-30');
    assert.equal(semana.searchParams.get('q'), 'Ruta 8');

    casos.push('diario_conserva_cero_blancos_series_y_filtros');
    await pagina.close();
}

async function semanal(contexto) {
    const pagina = await abrir(contexto, 'semanal');
    const tabla = pagina.getByRole('table', { name: 'Lecturas de Semanal' });
    const aviso = tabla.getByRole('cell').filter({ hasText: 'El contraste del cliente excede la tolerancia del punto.' });
    assert.ok(await aviso.getByText('Revisar', { exact: true }).isVisible());
    assert.equal(await aviso.evaluate((celda) => getComputedStyle(celda).backgroundColor), 'rgb(255, 243, 196)');
    const aclaracion = await parametros(aviso.getByRole('link', { name: 'Aclarar diferencia' }));
    assert.equal(aclaracion.searchParams.get('accion'), 'consulta');
    assert.equal(aclaracion.searchParams.get('modo'), 'diario');
    assert.equal(aclaracion.hash, '#am-consumo');
    const critico = tabla.getByRole('cell').filter({ hasText: 'El acumulado final es menor que el inicial.' });
    assert.ok(await critico.getByText('Grave', { exact: true }).isVisible());
    assert.equal(await critico.evaluate((celda) => getComputedStyle(celda).backgroundColor), 'rgb(253, 226, 226)');
    const revision = await parametros(critico.getByRole('link', { name: 'Revisar lecturas' }));
    assert.equal(revision.hash, '#am-evidencias');
    assert.equal(revision.searchParams.get('lectura_id'), '804');
    const captura = await parametros(tabla.getByRole('link', { name: 'Abrir captura' }));
    assert.equal(captura.searchParams.get('fecha_captura'), '2026-12-01');
    assert.equal(captura.searchParams.get('desde'), '2026-12-01');
    assert.equal(captura.searchParams.get('turno_captura'), 'tarde');
    assert.equal(captura.hash, '#am-captura');
    assert.ok(await pagina.getByText('Consumo parcial de esta página').isVisible());
    await pagina.getByText('Consumo y caudal diario de esta página').click();
    assert.ok(await pagina.getByRole('table', { name: 'Consumo y caudal diario' }).getByRole('cell', { name: '0.283' }).isVisible());
    await pagina.screenshot({ path: path.join(datos.salida, 'aguaban-reportes-escritorio.png'), fullPage: true });

    await pagina.setViewportSize({ width: 390, height: 844 });
    const zona = pagina.getByRole('region', { name: 'Tabla de lecturas' });
    const resumenAvisos = pagina.getByText('Avisos de esta página', { exact: false });
    await resumenAvisos.first().click();
    const listaAvisos = pagina.getByRole('list', { name: 'Avisos y acciones' });
    assert.ok(await listaAvisos.getByRole('link', { name: 'Abrir captura' }).isVisible());
    assert.equal((await parametros(listaAvisos.getByRole('link', { name: 'Revisar lecturas' }))).hash, '#am-evidencias');
    await zona.focus();
    await pagina.keyboard.press('ArrowRight');
    const overflow = await pagina.evaluate(() => ({
        width: innerWidth, scroll: document.documentElement.scrollWidth,
        elements: [...document.querySelectorAll('body *')].filter((elemento) => elemento.getBoundingClientRect().right > innerWidth).slice(0, 20)
            .map((elemento) => [elemento.tagName, elemento.className, elemento.getBoundingClientRect().right]),
    }));
    assert.ok(overflow.scroll <= overflow.width + 1, JSON.stringify(overflow));
    assert.ok(await zona.evaluate((zonaTabla) => zonaTabla.scrollWidth > zonaTabla.clientWidth));
    await pagina.screenshot({ path: path.join(datos.salida, 'aguaban-reportes-movil.png'), fullPage: true });
    casos.push('semanal_muestra_motivo_en_acciones_accesibles_y_desplaza_sin_desborde');
    await pagina.close();
}

async function mensual(contexto) {
    const pagina = await abrir(contexto, 'mensual');
    assert.ok(await pagina.getByRole('columnheader', { name: 'Acumulado anterior' }).isVisible());
    assert.ok(await pagina.getByRole('columnheader', { name: 'Precio por m³' }).isVisible());
    const descarga = await parametros(pagina.getByRole('link', { name: 'Descargar Excel (.xlsx)' }));
    assert.deepEqual(Object.fromEntries(descarga.searchParams), {
        seccion: 'aguaban_medicion', accion: 'reporte', session_id: 'sesion-ficticia', adm_menu_id: '7',
        formato: 'mensual', desde: '2026-11-01', hasta: '2026-11-30', q: 'Ruta 8', xlsx: '1',
    });
    const anterior = await parametros(pagina.getByRole('link', { name: 'Anterior' }));
    assert.equal(anterior.searchParams.get('offset'), '0');
    assert.equal(anterior.searchParams.get('q'), 'Ruta 8');
    casos.push('mensual_pagina_y_exporta_solo_los_filtros');
    await pagina.close();
}

async function permisosYEstados(contexto) {
    const restringido = await abrir(contexto, 'restringido');
    assert.equal(await restringido.getByRole('link', { name: /Aclarar diferencia|Revisar lecturas|Abrir captura/ }).count(), 0);
    assert.ok(await restringido.getByRole('link', { name: 'Ver punto' }).count() > 0);
    const vacio = await abrir(contexto, 'vacio');
    assert.ok(await vacio.getByText('No hay puntos para los filtros seleccionados.').isVisible());
    assert.equal(await vacio.getByRole('table').count(), 0);
    const error = await abrir(contexto, 'error');
    assert.ok(await error.getByRole('alert').isVisible());
    assert.equal(await error.getByRole('link', { name: /Descargar Excel/ }).count(), 0);
    casos.push('solo_permisos_vigentes_y_estados_vacio_o_error');
    await Promise.all([restringido.close(), vacio.close(), error.close()]);
}

(async () => {
    const navegador = await chromium.launch({
        executablePath: process.env.CHROME_BIN || '/opt/google/chrome/chrome', headless: true,
        args: ['--no-sandbox', '--disable-dev-shm-usage'],
    });
    try {
        const contexto = await navegador.newContext();
        await contexto.route('**/*', (ruta) => {
            const url = new URL(ruta.request().url());
            const pagina = datos.paginas[url.searchParams.get('fixture')];
            if (url.origin === origen && url.pathname === '/index.php' && pagina) {
                return ruta.fulfill({ contentType: 'text/html', body: pagina });
            }
            const recurso = datos.recursos[url.pathname];
            if (url.origin === origen && recurso) {
                return ruta.fulfill({ contentType: url.pathname.endsWith('.css') ? 'text/css' : 'application/javascript', body: recurso });
            }
            externas += Number(url.origin !== origen);
            return ruta.abort();
        });
        await diario(contexto);
        await semanal(contexto);
        await mensual(contexto);
        await permisosYEstados(contexto);
        assert.deepEqual(errores, []);
        assert.equal(externas, 0);
        process.stdout.write(JSON.stringify({ estado: 'PASS_AGUABAN_REPORTES_UI', casos, solicitudes_externas: externas }));
    } finally {
        await navegador.close();
    }
})().catch((error) => {
    process.stderr.write(String(error.stack || error));
    process.exitCode = 1;
});
