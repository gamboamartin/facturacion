'use strict';
const fs = require('fs');
const assert = require('assert').strict;
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || '/home/em3/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
const entrada = JSON.parse(fs.readFileSync(0, 'utf8'));
const casos = [];
const fallos = [];
let externas = 0;
const descripcionA = 'Servicio QA: medición <especial> & "agua"';
const descripcionB = 'Segundo servicio QA';

async function fixture(browser, accion, opciones = {}) {
    const context = await browser.newContext();
    const page = await context.newPage();
    page.setDefaultTimeout(10000);
    const errores = [];
    page.on('pageerror', e => errores.push(e.message));
    await context.route('**/*', async route => {
        const url = new URL(route.request().url());
        if (url.origin === 'http://partidas.test' && url.pathname === '/') {
            await route.fulfill({ contentType: 'text/html', body: '<!doctype html><html lang="es"><body></body></html>' });
        } else {
            externas++;
            await route.abort();
        }
    });
    await page.goto('http://partidas.test/');
    await page.evaluate(({ opciones, descripcionA, descripcionB }) => {
        const form = document.createElement('form');
        form.id = 'frm-partida';
        form.className = 'partidas';
        document.body.appendChild(form);
        for (const [id, value] of Object.entries({descripcion: opciones.descripcion || '', cantidad: '2',
            valor_unitario: '37.50', descuento: '1', subtotal: '75', total: '74', unidad: 'Unidad manual',
            impuesto: 'Impuesto manual', tipo_factor: 'Factor manual', factor: '0.08', cuenta_predial: '',
            fecha: '2026-12-01', registro_id: '71'})) {
            const input = document.createElement('input');
            input.id = id; input.name = id; input.value = value;
            if (id === 'registro_id') input.type = 'hidden';
            form.appendChild(input);
        }
        const select = document.createElement('select');
        select.id = 'com_producto_id'; select.name = select.id;
        select.className = 'selectpicker';
        for (const [value, text, descripcion] of [['-1','Seleccione producto',undefined],
            ['101','COD-A — etiqueta comercial que no es descripción',descripcionA],
            ['102','COD-B — otra etiqueta',descripcionB],
            ['103','COD-C — NO USAR COMO DESCRIPCIÓN',undefined]]) {
            const option = new Option(text, value);
            if (descripcion !== undefined) option.setAttribute('data-com_producto_descripcion', descripcion);
            for (const [key, val] of Object.entries({cat_sat_unidad_descripcion:'Servicio',
                cat_sat_obj_imp_descripcion:'Sí objeto', cat_sat_obj_imp_id:'2',
                cat_sat_tipo_factor_descripcion:'Tasa', cat_sat_factor_factor:'0.16',
                com_producto_aplica_predial:'inactivo', com_producto_precio:'15.00', cat_sat_conf_imps_id:'4'})) {
                option.setAttribute('data-' + key, val);
            }
            if (value === '102') {
                for (const [key, val] of Object.entries({cat_sat_unidad_descripcion:'Pieza',
                    cat_sat_obj_imp_id:'4', com_producto_precio:'25.00',
                    com_producto_aplica_predial:'activo', cat_sat_conf_imps_id:'2'})) {
                    option.setAttribute('data-' + key, val);
                }
            }
            select.appendChild(option);
        }
        select.value = opciones.producto || '101';
        if (opciones.disabled) select.disabled = true;
        if (opciones.sinMetadata) select.selectedOptions[0].removeAttribute('data-com_producto_descripcion');
        form.prepend(select);
        for (const id of ['cat_sat_conf_imps_id','cat_sat_obj_imp_id']) {
            const fiscal = document.createElement('select'); fiscal.id = id; fiscal.name = id;
            fiscal.add(new Option('Selecciona una opción', ''));
            for (const val of ['2','4','9']) fiscal.add(new Option(val, val));
            fiscal.value = '9'; form.appendChild(fiscal);
        }
        const button = document.createElement('button'); button.id = 'btn-alta-partida';
        button.type = 'button'; button.textContent = 'Alta'; form.appendChild(button);
        window.getParameterByName = () => 'QA';
        if (!opciones.sinIMask && !opciones.imaskReal) window.IMask = () => ({});
        if (opciones.encabezado) {
            const header = document.createElement('form'); header.id = 'cabecera-factura';
            for (const id of ['unidad','cat_sat_obj_imp_id','cat_sat_conf_imps_id','cantidad',
                'valor_unitario','descuento','subtotal','total']) {
                const input = document.createElement('input'); input.id = id; input.value = 'CABECERA';
                header.appendChild(input);
            }
            document.body.prepend(header);
        }
        window.ejecuciones_partida = () => {};
        window.get_url = () => '/index.php?seccion=fc_partida&accion=alta_bd';
        window.alert = mensaje => { window.__alertas.push(mensaje); };
        window.__alertas = [];
    }, { opciones, descripcionA, descripcionB });
    await page.addScriptTag({ content: entrada.jquery });
    await page.addScriptTag({ content: entrada.selectpicker });
    await page.evaluate(() => $('.selectpicker').selectpicker());
    if (opciones.imaskReal) await page.addScriptTag({ content: entrada.imask });
    await page.addScriptTag({ content: entrada.scripts[accion] });
    assert.deepEqual(errores, [], accion + ': error al ejecutar el script completo');
    return { page, context, errores };
}

const descripcion = f => f.page.inputValue('#descripcion');
async function cambiar(f, value) {
    await f.page.evaluate(value => $('#com_producto_id').val(value).trigger('change'), value);
}
async function caso(browser, accion, nombre, opciones, verificar) {
    const f = await fixture(browser, accion, opciones);
    try {
        await verificar(f);
        assert.deepEqual(f.errores, [], accion + '/' + nombre);
        casos.push(accion + '/' + nombre);
    } catch (error) {
        fallos.push({caso:accion + '/' + nombre, error:error.message});
    } finally { await f.context.close(); }
}

(async () => {
    const launch = { headless: true };
    if (process.env.CHROME_BIN) launch.executablePath = process.env.CHROME_BIN;
    else if (!fs.existsSync(chromium.executablePath()) && fs.existsSync('/opt/google/chrome/chrome')) launch.executablePath = '/opt/google/chrome/chrome';
    const browser = await chromium.launch(launch);
    try {
        for (const accion of ['modifica', 'nueva_partida']) {
            await caso(browser, accion, 'preseleccion_descripcion_exacta', {}, async f => {
                assert.equal(await descripcion(f), descripcionA);
                assert.equal(await f.page.locator('#descripcion').isEnabled(), true);
            });
            await caso(browser, accion, 'inicial_preserva_manual_y_montos', {descripcion:'Captura manual QA'}, async f => {
                assert.equal(await descripcion(f), 'Captura manual QA');
                assert.deepEqual(await f.page.evaluate(() => ['cantidad','valor_unitario','descuento','subtotal','total',
                    'cat_sat_conf_imps_id','cat_sat_obj_imp_id'].map(id => document.getElementById(id).value)),
                    ['2','37.50','1','75','74','9','9']);
            });
            await caso(browser, accion, 'refresco_mismo_producto_preserva_manual', {}, async f => {
                await f.page.fill('#descripcion', 'Texto editado por usuario');
                await f.page.evaluate(() => $('#com_producto_id').selectpicker('refresh').trigger('changed.bs.select'));
                await cambiar(f, '101');
                assert.equal(await descripcion(f), 'Texto editado por usuario');
            });
            await caso(browser, accion, 'cambio_producto_copia_metadata', {descripcion:'Anterior'}, async f => {
                // Calienta la caché jQuery y cambia después el atributo real del option.
                await f.page.evaluate(() => {
                    const option = $('#com_producto_id option[value="102"]');
                    option.data('com_producto_descripcion');
                    option.attr('data-com_producto_descripcion', 'Metadata actualizada QA');
                });
                await cambiar(f, '102'); assert.equal(await descripcion(f), 'Metadata actualizada QA');
            });
            await caso(browser, accion, 'cambio_sin_metadata_no_usa_etiqueta', {}, async f => {
                await cambiar(f, '103'); assert.equal(await descripcion(f), '');
            });
            await caso(browser, accion, 'inicial_sin_metadata_no_inventa', {sinMetadata:true}, async f => {
                assert.equal(await descripcion(f), '');
            });
            await caso(browser, accion, 'mismo_id_sin_metadata_preserva_manual', {sinMetadata:true,descripcion:'Manual sin catálogo'}, async f => {
                await cambiar(f, '101'); assert.equal(await descripcion(f), 'Manual sin catálogo');
            });
            await caso(browser, accion, 'placeholder_inicial_preserva_manual', {producto:'-1',descripcion:'Borrador manual'}, async f => {
                assert.equal(await descripcion(f), 'Borrador manual');
            });
            await caso(browser, accion, 'cambio_placeholder_limpia', {}, async f => {
                await cambiar(f, '-1'); assert.equal(await descripcion(f), '');
            });
            await caso(browser, accion, 'selector_deshabilitado_no_modifica', {disabled:true,descripcion:'Sólo consulta'}, async f => {
                await cambiar(f, '102'); assert.equal(await descripcion(f), 'Sólo consulta');
                assert.equal(await f.page.locator('#com_producto_id').isDisabled(), true);
                assert.equal(await f.page.inputValue('#valor_unitario'), '37.50');
            });
            await caso(browser, accion, 'texto_cero_es_manual', {descripcion:'0'}, async f => {
                assert.equal(await descripcion(f), '0');
            });
            await caso(browser, accion, 'envio_descripcion_editada', {}, async f => {
                await f.page.fill('#descripcion', 'Descripción editada para envío & QA');
                assert.equal(await f.page.locator('#descripcion').isEnabled(), true);
                if (accion === 'modifica') {
                    await f.page.evaluate(() => { $.ajax = peticion => { window.__peticion = {url:peticion.url,type:peticion.type,data:peticion.data}; }; });
                    await f.page.click('#btn-alta-partida');
                    const peticion = await f.page.evaluate(() => window.__peticion);
                    assert.ok(peticion, 'El script completo debe construir la solicitud de alta');
                    assert.equal(peticion.type, 'POST');
                    assert.equal(peticion.data.descripcion, 'Descripción editada para envío & QA');
                    assert.equal(peticion.data.com_producto_id, '101');
                } else {
                    const datos = await f.page.evaluate(() => [...new FormData(document.querySelector('form'))]);
                    assert.equal(datos.find(([key]) => key === 'descripcion')[1], 'Descripción editada para envío & QA');
                }
            });
        }
        for (const [nombre, opciones, producto, esperado] of [
            ['sin_mascara_carga_unidad_e_impuestos', {sinIMask:true}, '101', ['Servicio','2','4','15.00','29',true]],
            ['sin_mascara_cambia_todos_los_datos', {sinIMask:true}, '102', ['Pieza','4','2','25.00','49',false]],
            ['mascara_real_no_modifica_encabezado', {imaskReal:true,encabezado:true}, '102', ['Pieza','4','2','25.00','49',false]],
        ]) {
            await caso(browser, 'modifica', nombre, opciones, async f => {
                if (producto === '102') await f.page.evaluate(() => $('#com_producto_id').val('101').trigger('change'));
                await f.page.evaluate(producto => $('#com_producto_id').val(producto).trigger('change'), producto);
                const valores = await f.page.evaluate(() => {
                    const form = document.getElementById('frm-partida');
                    return ['unidad','cat_sat_obj_imp_id','cat_sat_conf_imps_id','valor_unitario','total']
                        .map(id => form.querySelector('#' + id).value)
                        .concat(form.querySelector('#cuenta_predial').disabled);
                });
                assert.deepEqual(valores, esperado);
                assert.equal(await f.page.inputValue('#frm-partida #descripcion'), producto === '101' ? descripcionA : descripcionB);
                if (opciones.encabezado) {
                    assert.deepEqual(await f.page.locator('#cabecera-factura input').evaluateAll(xs => xs.map(x => x.value)),
                        Array(8).fill('CABECERA'));
                }
            });
        }
        await caso(browser, 'modifica', 'sin_mascara_envia_datos_actualizados', {sinIMask:true}, async f => {
            await cambiar(f, '102');
            await f.page.fill('#cuenta_predial', '000012345');
            await f.page.evaluate(() => { $.ajax = peticion => { window.__peticion = peticion.data; }; });
            await f.page.click('#btn-alta-partida');
            const datos = await f.page.evaluate(() => window.__peticion);
            assert.ok(datos, 'La falta de máscara no bloquea el envío validado');
            assert.equal(datos.com_producto_id, '102');
            assert.equal(datos.cat_sat_obj_imp_id, '4');
            assert.equal(datos.cat_sat_conf_imps_id, '2');
            assert.equal(Number(datos.valor_unitario), 25);
            assert.equal(datos.descripcion, descripcionB);
        });
        await caso(browser, 'modifica', 'mascara_real_precio_catalogo_y_edicion', {imaskReal:true}, async f => {
            await cambiar(f, '101');
            await cambiar(f, '102');
            const precio = f.page.locator('#frm-partida #valor_unitario');
            await precio.focus(); await precio.press('End'); await precio.press('Backspace');
            assert.equal(Number(await precio.inputValue()), 25, 'La máscara no debe recuperar el precio anterior');
            await precio.press('ControlOrMeta+A'); await precio.pressSequentially('26.75');
            assert.equal(Number(await precio.inputValue()), 26.75);
            assert.equal(Number(await f.page.inputValue('#frm-partida #subtotal')), 53.5);
            assert.equal(Number(await f.page.inputValue('#frm-partida #total')), 52.5);
        });
        await caso(browser, 'modifica', 'placeholder_limpia_y_recarga_producto', {imaskReal:true}, async f => {
            await cambiar(f, '102');
            await f.page.fill('#cuenta_predial', '000012345');
            await cambiar(f, '-1');
            assert.deepEqual(await f.page.evaluate(() => ['unidad','valor_unitario','subtotal','total','cuenta_predial']
                .map(id => document.querySelector('#frm-partida #' + id).value)), ['', '', '0', '0', '']);
            assert.equal(await f.page.locator('#cuenta_predial').isDisabled(), true);
            assert.equal(await f.page.locator('#cat_sat_obj_imp_id').evaluate(x => x.value), '');
            assert.equal(await f.page.locator('#cat_sat_conf_imps_id').evaluate(x => x.value), '');
            await cambiar(f, '101');
            assert.equal(await f.page.inputValue('#unidad'), 'Servicio');
            assert.equal(await f.page.inputValue('#valor_unitario'), '15.00');
            assert.equal(await f.page.locator('#cat_sat_obj_imp_id').evaluate(x => x.value), '2');
        });
        await caso(browser, 'modifica', 'precio_cero_valido_y_metadata_invalida_sin_nan', {imaskReal:true}, async f => {
            await f.page.evaluate(() => $('#com_producto_id option[value="102"]').attr('data-com_producto_precio','0'));
            await cambiar(f, '102');
            assert.equal(await f.page.inputValue('#valor_unitario'), '0');
            assert.equal(await f.page.inputValue('#subtotal'), '0');
            await f.page.evaluate(() => $('#com_producto_id option[value="101"]').attr('data-com_producto_precio','no-es-precio'));
            await cambiar(f, '101');
            assert.equal(await f.page.inputValue('#valor_unitario'), '');
            assert.equal(await f.page.inputValue('#subtotal'), '0');
            assert.equal(await f.page.inputValue('#total'), '0');
        });
        assert.deepEqual(fallos, [], JSON.stringify(fallos));
        assert.equal(externas, 0);
        console.log(JSON.stringify({estado:'PASS_DESCRIPCION_PARTIDA_UI', casos_ejecutados:casos.length,
            casos, solicitudes_externas:externas}));
    } finally { await browser.close(); }
})().catch(error => { console.error(error.stack); process.exit(1); });
