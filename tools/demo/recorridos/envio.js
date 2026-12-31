'use strict';

const { comprobar } = require('./consulta');

async function revisar(page, caso, envio, paso, etiqueta) {
    const filas = page.locator('[data-pf-line]');
    const precios = await filas.locator('[data-pf-price]').evaluateAll(inputs => inputs.map(i => Number(i.value)));
    const nombres = await filas.locator('[data-pf-description]').evaluateAll(inputs => inputs.map(i => i.value));
    const subtotal = await page.locator('[data-pf-estimate]').innerText();
    const observado = { conceptos: Number(await page.locator('[data-pf-count]').innerText()), nombres, precios,
        subtotal: Number(subtotal.replace(/[$,]/g, '')) };
    const esperado = { conceptos: 2, nombres: [caso.concepto, 'Envío'], precios: [caso.importe, envio],
        subtotal: caso.importe + envio };
    await paso(etiqueta, esperado, observado, '[data-pf-estimate]');
}

module.exports = async function envio({ page, caso, paso }) {
    await page.locator('#fc-prefactura[data-pf-ready="1"]').waitFor();
    await revisar(page, caso, caso.envio, paso, 'Conceptos e importe antes de impuestos');
    const precio = page.locator('[data-pf-price]').nth(1);
    await precio.scrollIntoViewIfNeeded();
    await precio.fill(String(caso.nuevo));
    await paso('Precio unitario del envío', caso.nuevo, Number(await precio.inputValue()), precio);
    await revisar(page, caso, caso.nuevo, paso, 'Importe antes de impuestos tras cambiar el envío');
    await page.locator('[data-pf-save]').click();
    await page.waitForURL(url => url.searchParams.get('accion') === 'consulta');
    await comprobar(page, caso, caso.nuevo, paso);
};
