'use strict';

/** Lee los valores guardados, independientes del estimador de la pantalla de edición. */
async function comprobar(page, caso, envio, paso) {
    const lineas = page.locator('.pf-review-line');
    await lineas.first().waitFor();
    const campos = await lineas.evaluateAll(filas => filas.map(fila => ({
        codigo: fila.querySelector('.pf-line-meta span').textContent.replace('Producto:', '').trim(),
        cantidad: Number(fila.querySelector('.pf-amounts div dd').textContent),
        descuento: fila.querySelector('.pf-amounts div:nth-child(4) dd').textContent,
    })));
    const codigos = [caso.codigo ?? (caso.concepto === 'Arreglo' ? 'DEMO-ARREGLO' : 'DEMO-MATERIAL'), 'DEMO-ENVIO'];
    if (campos.some((fila, i) => fila.codigo !== codigos[i] || fila.cantidad !== 1 || fila.descuento !== '$0.00')) {
        throw Object.assign(new Error('Partida distinta'), { motivo: 'La partida guardada difiere del caso autorizado.' });
    }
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
