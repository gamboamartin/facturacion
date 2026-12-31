'use strict';

/** Lee los valores guardados, independientes del estimador de la pantalla de edición. */
async function comprobar(page, caso, envio, paso) {
    const lineas = page.locator('.pf-review-line');
    await lineas.first().waitFor();
    const precios = await lineas.locator('.pf-amounts div:nth-child(2) dd').allTextContents();
    const nombres = await lineas.locator('h3').allTextContents();
    const subtotal = await page.locator('.pf-totals div:first-child dd').innerText();
    const observado = {
        conceptos: await lineas.count(), nombres,
        precios: precios.map(p => Number(p.replace(/[$,]/g, ''))),
        subtotal: Number(subtotal.replace(/[$,]/g, '')),
    };
    const esperado = { conceptos: 2, nombres: [caso.concepto, 'Envío'],
        precios: [caso.importe, envio], subtotal: caso.importe + envio };
    await paso('Conceptos guardados y subtotal', esperado, observado, '.pf-totals');
}

async function consulta({ page, caso, paso }) {
    await comprobar(page, caso, caso.envio, paso);
}

module.exports = consulta;
module.exports.comprobar = comprobar;
