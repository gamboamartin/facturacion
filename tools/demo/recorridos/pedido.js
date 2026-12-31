'use strict';

const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');

function rechazo(motivo) {
    return Object.assign(new Error(motivo), { motivo });
}

async function descargar(page, carpeta, trabajo) {
    const enlace = page.locator('[data-pf-plantilla]');
    const [descarga] = await Promise.all([page.waitForEvent('download'), enlace.click()]);
    const ruta = await descarga.path();
    if (!ruta || fs.statSync(ruta).size > 2 * 1024 * 1024) throw rechazo('Revisa la plantilla XLSX de hasta 2 MB.');
    trabajo.plantillaOriginal = 'plantilla-pedido.xlsx';
    if (!trabajo.plantilla && !trabajo.parametros) trabajo.plantilla = trabajo.plantillaOriginal;
    fs.copyFileSync(ruta, path.join(carpeta, trabajo.plantillaOriginal), fs.constants.COPYFILE_EXCL);
    return ruta;
}

async function catalogo(page) {
    return page.locator('#pf-catalogos').evaluate(el => JSON.parse(el.textContent).com_producto
        .filter(p => /^DEMO-[A-Z0-9-]{1,30}$/.test(p.codigo) && (p.status ?? 'activo') === 'activo')
        .map(({ id, codigo, descripcion }) => ({ id, codigo, descripcion })));
}

function rellenar(ruta, partidas, productos) {
    const filas = partidas.map(fila => ({
        ...fila, cantidad: String(fila.cantidad), precio: String(fila.precio),
    }));
    const input = JSON.stringify({ partidas: filas, productos });
    if (Buffer.byteLength(input) > 65536) throw rechazo('Reduce la extensión del pedido.');
    try {
        return execFileSync('php', ['-d', 'display_errors=0', path.join(__dirname, 'pedido.php'), ruta],
            { input, timeout: 10000, maxBuffer: 2 * 1024 * 1024, stdio: ['pipe', 'pipe', 'pipe'] });
    } catch (error) {
        const mensaje = error.stderr?.toString() ?? '';
        // El lector oficial solo devuelve mensajes fijos y el número de fila.
        throw rechazo(/^Fila \d{1,3}\. [\p{L} .0-9]+$/u.test(mensaje) ? mensaje : 'Revisa la plantilla y los conceptos del pedido.');
    }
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

function decimal(valor, moneda = false) {
    const [entero, fraccion = ''] = String(valor).split('.');
    const cifras = fraccion.replace(/0+$/, '').padEnd(moneda ? 2 : 0, '0');
    return BigInt(entero).toString() + (cifras ? '.' + cifras : '');
}

function unidades(valor) {
    const [entero, decimal = ''] = valor.split('.');
    return BigInt(entero + decimal.padEnd(4, '0'));
}

function importe(centavos) {
    return String(centavos / 100n) + '.' + String(centavos % 100n).padStart(2, '0');
}

// El editor redondea cada concepto a centavos antes de sumarlo.
function resumen(partidas, productos) {
    let subtotal = 0n;
    const lineas = partidas.map(fila => {
        const producto = productos.find(p => p.codigo === fila.codigo);
        const cantidad = decimal(fila.cantidad);
        const precio = decimal(fila.precio, true);
        const centavos = (unidades(cantidad) * unidades(precio) + 500000n) / 1000000n;
        subtotal += centavos;
        return { codigo: fila.codigo, descripcion: fila.descripcion?.trim() || producto.descripcion.trim(),
            cantidad, precio, importe: importe(centavos) };
    });
    return { partidas: lineas, subtotal: importe(subtotal) };
}

async function observar(lineas) {
    return lineas.evaluateAll(filas => {
        const productos = JSON.parse(document.getElementById('pf-catalogos').textContent).com_producto;
        return filas.map(fila => {
            const id = fila.querySelector('[data-pf-select="com_producto"]').value;
            const producto = productos.find(p => String(p.id) === id);
            return { codigo: producto?.codigo, descripcion: fila.querySelector('[data-pf-description]').value,
                cantidad: fila.querySelector('[data-pf-quantity]').value, precio: fila.querySelector('[data-pf-price]').value,
                descuento: fila.querySelector('[data-pf-discount]').value };
        });
    });
}

function verificar(fila, esperada, indice) {
    if (!fila || fila.codigo !== esperada.codigo || fila.descripcion !== esperada.descripcion ||
        fila.cantidad !== esperada.cantidad || fila.precio !== esperada.precio || !/^0(?:\.0+)?$/.test(fila.descuento)) {
        throw rechazo('Revisa el concepto ' + (indice + 1) + '. La interfaz difiere del pedido.');
    }
}

function detalle(fila, legado) {
    const { codigo, descripcion, cantidad, precio } = fila;
    return legado ? { descripcion, cantidad: Number(cantidad), precio: Number(precio) }
        : { codigo, descripcion, cantidad, precio };
}

async function comprobar(page, partidas, productos, paso, trabajo, moneda) {
    const lineas = page.locator('[data-pf-line]');
    const esperado = resumen(partidas, productos);
    const observado = await observar(lineas);
    const legado = typeof partidas[0].cantidad === 'number';
    if (observado.length !== partidas.length) throw rechazo('La cantidad de conceptos difiere del pedido.');
    for (const [i, fila] of esperado.partidas.entries()) {
        verificar(observado[i], fila, i);
        await paso('Concepto ' + (i + 1), detalle(fila, legado), detalle(observado[i], legado),
            lineas.nth(i).locator('[data-pf-price]'));
    }
    const subtotal = (await page.locator('[data-pf-estimate]').innerText()).replace(/[$,]/g, '');
    if (subtotal !== esperado.subtotal) throw rechazo('El subtotal de la interfaz difiere del pedido.');
    const datos = { conceptos: observado.length, importe: legado ? Number(subtotal) : subtotal };
    await paso('Subtotal antes de impuestos y descuentos', datos, datos, '[data-pf-estimate]');
    trabajo.valores = { partidas: esperado.partidas, moneda, subtotal, estimado: true,
        descuento: null, traslados: null, retenciones: null, total: null };
}

module.exports = async function pedido({ page, caso, paso, carpeta, trabajo }) {
    // La navegación puede mostrar la plantilla antes de que el editor registre la confirmación.
    await page.locator('#fc-prefactura[data-pf-ready="1"] dialog.pf-dialog').waitFor({ state: 'attached' });
    const moneda = await page.locator('#pf-catalogos').evaluate(el => {
        const datos = JSON.parse(el.textContent);
        const monedas = datos.com_sucursal.map(s => datos.cat_sat_moneda
            .find(m => String(m.id) === String(s.cat_sat_moneda_id))?.codigo);
        return monedas.length && monedas.every(codigo => codigo === 'MXN') ? 'MXN' : null;
    });
    if (!moneda) throw rechazo('No se pudo confirmar la moneda MXN de la demo.');
    const productos = await catalogo(page);
    const ruta = await descargar(page, carpeta, trabajo);
    const archivo = rellenar(ruta, caso.partidas, productos);
    await paso('Plantilla oficial descargada', 'Pedido', 'Pedido', '[data-pf-plantilla]');
    await importar(page, archivo, paso);
    await comprobar(page, caso.partidas, productos, paso, trabajo, moneda);
};
