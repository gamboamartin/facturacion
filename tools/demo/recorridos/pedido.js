'use strict';

const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');

async function descargar(page, carpeta, trabajo) {
    const enlace = page.locator('[data-pf-plantilla]');
    const [descarga] = await Promise.all([page.waitForEvent('download'), enlace.click()]);
    const ruta = await descarga.path();
    if (!ruta || fs.statSync(ruta).size > 2 * 1024 * 1024) throw new Error('Plantilla fuera de límite');
    trabajo.plantilla = 'plantilla-pedido.xlsx';
    fs.copyFileSync(ruta, path.join(carpeta, trabajo.plantilla), fs.constants.COPYFILE_EXCL);
    return ruta;
}

function rellenar(ruta, partidas) {
    return execFileSync('php', ['-d', 'display_errors=0', path.join(__dirname, 'pedido.php'),
        ruta, JSON.stringify(partidas)], { timeout: 10000, maxBuffer: 2 * 1024 * 1024, stdio: ['ignore', 'pipe', 'ignore'] });
}

async function importar(page, archivo, paso) {
    const selector = page.locator('[data-pf-pedido]');
    await selector.setInputFiles({ name: 'pedido-demo.xlsx',
        mimeType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', buffer: archivo });
    await paso('Archivo seleccionado', 'pedido-demo.xlsx',
        await selector.evaluate(el => el.files[0].name), selector);
    await page.locator('[data-pf-importar]').click();
    await page.locator('dialog.pf-dialog .pf-primary').click();
    await page.locator('[data-pf-pedido-listo]').waitFor();
    await page.locator('#fc-prefactura[data-pf-ready="1"]').waitFor();
}

async function comprobar(page, partidas, paso) {
    const lineas = page.locator('[data-pf-line]');
    const esperado = partidas.map(({ descripcion, cantidad, precio }) => ({ descripcion, cantidad, precio }));
    const observado = await lineas.evaluateAll(filas => filas.map(fila => ({
        descripcion: fila.querySelector('[data-pf-description]').value,
        cantidad: Number(fila.querySelector('[data-pf-quantity]').value),
        precio: Number(fila.querySelector('[data-pf-price]').value),
    })));
    for (const [i, fila] of esperado.entries()) {
        await paso('Concepto ' + (i + 1), fila, observado[i], lineas.nth(i).locator('[data-pf-price]'));
    }
    const subtotal = await page.locator('[data-pf-estimate]').innerText();
    await paso('Subtotal antes de impuestos y descuentos', { conceptos: 2, importe: 800 },
        { conceptos: observado.length, importe: Number(subtotal.replace(/[$,]/g, '')) }, '[data-pf-estimate]');
}

module.exports = async function pedido({ page, caso, paso, carpeta, trabajo }) {
    // La navegación puede mostrar la plantilla antes de que el editor registre la confirmación.
    await page.locator('#fc-prefactura[data-pf-ready="1"] dialog.pf-dialog').waitFor({ state: 'attached' });
    const ruta = await descargar(page, carpeta, trabajo);
    const archivo = rellenar(ruta, caso.partidas);
    await paso('Plantilla oficial descargada', 'Pedido', 'Pedido', '[data-pf-plantilla]');
    await importar(page, archivo, paso);
    await comprobar(page, caso.partidas, paso);
};
