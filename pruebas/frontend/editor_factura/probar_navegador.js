'use strict';
const fs = require('fs');
const assert = require('assert').strict;
const {chromium} = require(process.env.PLAYWRIGHT_MODULE || '/home/em3/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
const input = JSON.parse(fs.readFileSync(0, 'utf8'));
const casos = [], fallos = [];
let externas = 0, fiscales = 0;
async function fixture(browser, opts = {}) {
    const context = await browser.newContext({viewport: {width: opts.width || 1280, height: 900}, javaScriptEnabled: opts.js !== false});
    const page = await context.newPage(); page.setDefaultTimeout(7000);
    const errors = [];
    page.on('pageerror', e => errors.push(e.message));
    await context.route('**/*', async route => {
        const u = new URL(route.request().url());
        if (u.origin !== 'http://editor.test') { externas++; return route.abort(); }
        if (u.pathname === '/') {
            let html = input.pages[opts.sinPermiso ? 'sin_permiso' : (opts.sinCaptura ? 'sin_captura' : 'normal')].replace(/<script\b[^>]*>[\s\S]*?<\/script>/gi, '');
            html = html.replace('</head>', `<style>${input.bootstrap_css}\n${input.selectpicker_css}\nbody{padding:20px;background:#f7f7fa;font-family:Arial,sans-serif}</style></head>`);
            return route.fulfill({contentType:'text/html', body:html});
        }
        const path = u.pathname.slice(1);
        if (path in input.resources) return route.fulfill({contentType:path.endsWith('.css')?'text/css':'text/javascript',body:input.resources[path]});
        if (u.pathname === '/index.php') fiscales++;
        return route.abort();
    });
    await page.goto('http://editor.test/');
    if (opts.js === false) return {page, context, errors};
    await page.addScriptTag({content:input.jquery});
    await page.addScriptTag({content:input.bootstrap_js});
    await page.addScriptTag({content:input.selectpicker});
    await page.evaluate(() => {
        $('.selectpicker').selectpicker();
        window.getParameterByName = name => name === 'session_id' ? 'QA' : '44';
        window.get_url = () => '/index.php?accion=alta_bd';
        window.__alerts = []; window.alert = message => window.__alerts.push(String(message));
        window.__ajaxMode = 'success'; window.__calls = [];
        $.ajax = options => {
            window.__calls.push({url:options.url, data:options.data, dataType:options.dataType});
            queueMicrotask(() => {
                if (window.__ajaxMode === 'network') options.error({}, 'error');
                else if (window.__ajaxMode === 'server') options.success({error:1,mensaje:'Error sintético'});
                else if (window.__ajaxMode === 'invalid') options.success({registro_id:501});
                else if (window.__ajaxMode === 'missingobj') options.success({error:0,registro_id:502,registro_puro:{id:502,descripcion:options.data.descripcion,cantidad:options.data.cantidad,valor_unitario:options.data.valor_unitario,descuento:'0',sub_total_base:'25',sub_total:'25',total_traslados:'4',total_retenciones:'0',total:'29'}});
                else {
                    const response={error:0,registro_id:502,mensaje:'Partida integrada',registro_obj:{com_producto_codigo:'QA-101',cat_sat_unidad_descripcion:'Servicio',cat_sat_obj_imp_descripcion:'Sí objeto'},registro_puro:{id:502,descripcion:options.data.descripcion,cantidad:options.data.cantidad,valor_unitario:options.data.valor_unitario,descuento:'0',sub_total_base:'25',sub_total:'25',total_traslados:'4',total_retenciones:'0',total:'29'}};
                    if(window.__ajaxMode==='badfalse')response.registro_puro.total=false;
                    if(window.__ajaxMode==='badarray')response.registro_puro.total=[];
                    if(window.__ajaxMode==='badobject')response.registro_puro.total={};
                    options.success(response);
                }
                if (options.complete) options.complete({},'complete');
                $(document).trigger('ajaxComplete');
            });
        };
    });
    await page.addScriptTag({content:input.resources['js/_facturacion.js']});
    await page.addScriptTag({content:input.resources['js/fc_factura/modifica.js']});
    await page.addScriptTag({content:input.resources['js/fc_factura/editor.js']});
    if (!opts.sinCaptura) await page.waitForFunction(() => !!document.querySelector('#fc-partida-dialog'));
    assert.deepEqual(errors, [], 'Inicio de scripts');
    return {page, context, errors};
}
async function test(browser, name, options, body) {
    let f;
    try { f = await fixture(browser, options); await body(f); assert.deepEqual(f.errors, [], name); casos.push(name); }
    catch (e) { fallos.push({caso:name,error:e.message}); }
    finally { if (f) await f.context.close(); }
}
async function abrir(f) { await f.page.locator('[data-fc-open-partida]:visible').first().click(); await f.page.waitForFunction(() => document.querySelector('#fc-partida-dialog').open); }
async function elegir(f) { await f.page.evaluate(() => $('#frm-partida #com_producto_id').val('101').trigger('change')); }
(async () => {
    const launch = {headless:true};
    if (process.env.CHROME_BIN) launch.executablePath = process.env.CHROME_BIN;
    else if (!fs.existsSync(chromium.executablePath()) && fs.existsSync('/opt/google/chrome/chrome')) launch.executablePath = '/opt/google/chrome/chrome';
    const browser = await chromium.launch(launch);
    try {
        await test(browser, 'datos_y_partidas_sin_javascript', {js:false}, async f => {
            assert.equal(await f.page.locator('#fc-document-details').getAttribute('open'), '');
            assert.ok(await f.page.locator('#frm-partida').isVisible());
            assert.ok(await f.page.locator('#fc-header-form').isVisible());
            assert.equal(await f.page.locator('form form').count(), 0);
        });
        await test(browser, 'pantalla_compacta_con_resumen', {}, async f => {
            assert.equal(await f.page.locator('#fc-document-details').evaluate(e => e.open), false);
            assert.match(await f.page.locator('#fc-summary-client').innerText(), /Cliente QA/);
            assert.match(await f.page.locator('#fc-summary-folio').innerText(), /A-000071/);
            assert.match(await f.page.locator('#fc-summary-total').innerText(), /116/);
            assert.equal((await f.page.locator('#fc-partida-count').innerText()).trim(), '1');
            assert.ok(await f.page.locator('#row-partida').isVisible());
        });
        await test(browser, 'solo_acciones_permitidas', {sinPermiso:true}, async f => {
            assert.equal(await f.page.locator('a[href*="accion=timbra_xml"]').count(), 0);
            assert.equal(await f.page.locator('a[href*="accion=asigna_relacion"]').count(), 1);
        });
        await test(browser, 'captura_deshabilitada_no_habilita_modal', {sinCaptura:true}, async f => {
            assert.equal(await f.page.locator('#fc-partida-dialog').count(),0);
            assert.equal(await f.page.locator('[data-fc-open-partida]:visible').count(),0);
            assert.equal(await f.page.locator('#frm-partida #com_producto_id').isDisabled(),true);
        });
        await test(browser, 'timbrar_existente_sin_duplicar', {}, async f => {
            assert.equal(await f.page.locator('a[href*="accion=timbra_xml"]').count(), 1);
            assert.equal(await f.page.locator('#fc-primary-action a[href*="accion=timbra_xml"]').count(), 1);
            assert.match(await f.page.locator('#fc-primary-action a').getAttribute('href'), /registro_id=71/);
        });
        await test(browser, 'modal_escape_y_foco_de_regreso', {}, async f => {
            const trigger = f.page.locator('[data-fc-open-partida]:visible').first();
            await abrir(f); assert.equal(await f.page.locator('#fc-partida-dialog #frm-partida').count(), 1);
            await f.page.keyboard.press('Escape');
            await f.page.waitForFunction(() => !document.querySelector('#fc-partida-dialog').open);
            assert.equal(await f.page.locator('#fc-partida-dialog').evaluate(e => e.open), false);
            assert.ok(await trigger.evaluate(e => e === document.activeElement));
        });
        await test(browser, 'teclado_permanece_en_modal', {}, async f => {
            await abrir(f);
            for (let n=0;n<24;n++) {
                await f.page.keyboard.press('Tab');
                const focus = await f.page.evaluate(() => ({inside:document.querySelector('#fc-partida-dialog').contains(document.activeElement), tag:document.activeElement.tagName, id:document.activeElement.id, html:document.activeElement.outerHTML.slice(0,220)}));
                assert.ok(focus.inside, JSON.stringify(focus));
            }
        });
        await test(browser, 'cerrar_modal_conserva_borrador', {}, async f => {
            await abrir(f); await elegir(f); await f.page.locator('#frm-partida #descripcion').fill('Descripción manual sin perder');
            await f.page.locator('[data-fc-close-partida]').first().click();
            await abrir(f); assert.equal(await f.page.locator('#frm-partida #descripcion').inputValue(), 'Descripción manual sin perder');
        });
        await test(browser, 'producto_autocompleta_dentro_modal', {}, async f => {
            await abrir(f); await elegir(f);
            assert.equal(await f.page.locator('#frm-partida #descripcion').inputValue(), 'Servicio sintético editable');
            assert.equal(await f.page.locator('#frm-partida #unidad').inputValue(), 'Servicio');
            assert.equal(await f.page.locator('#frm-partida #cat_sat_obj_imp_id').inputValue(), '2');
            assert.equal(await f.page.locator('#frm-partida #cat_sat_conf_imps_id').inputValue(), '4');
            assert.equal(await f.page.locator('#frm-partida #valor_unitario').inputValue(), '25.00');
        });
        await test(browser, 'datos_fiscales_desplegables_conservan_valores', {}, async f => {
            await abrir(f); await elegir(f);
            assert.equal(await f.page.locator('#fc-line-options #unidad').inputValue(),'Servicio');
            assert.equal(await f.page.locator('#fc-line-options #cat_sat_obj_imp_id').inputValue(),'2');
            assert.equal(await f.page.locator('#fc-line-options #cat_sat_conf_imps_id').inputValue(),'4');
            await f.page.waitForFunction(()=>document.querySelector('#fc-line-config-summary').textContent.includes('Servicio'));
            assert.match(await f.page.locator('#fc-line-options > summary').innerText(),/Servicio|IVA|objeto/i);
            await f.page.locator('#fc-line-options').evaluate(e=>e.open=false);
            await f.page.locator('#fc-line-options > summary').click();
            assert.equal(await f.page.locator('#fc-line-options').evaluate(e=>e.open),true);
        });
        await test(browser, 'selector_se_puede_usar_dentro_modal', {}, async f => {
            await abrir(f);
            const wrapper = f.page.locator('#frm-partida #com_producto_id').locator('..');
            await wrapper.locator('button.dropdown-toggle').click();
            const option = wrapper.locator('.dropdown-menu li a').filter({hasText:'QA Servicio'}).first();
            assert.ok(await option.isVisible()); await option.click();
            assert.equal(await f.page.locator('#frm-partida #descripcion').inputValue(), 'Servicio sintético editable');
            await f.page.waitForFunction(() => document.querySelector('#fc-line-config-summary').textContent.includes('Servicio'));
        });
        await test(browser, 'escape_cierra_selector_antes_del_modal', {}, async f => {
            await abrir(f);
            const wrapper=f.page.locator('#frm-partida #com_producto_id').locator('..');
            await wrapper.locator('button.dropdown-toggle').click();
            await f.page.keyboard.press('Escape');
            assert.equal(await f.page.locator('#fc-partida-dialog').evaluate(e=>e.open),true);
            assert.equal(await wrapper.evaluate(e=>e.classList.contains('open')),false);
            await f.page.keyboard.press('Escape');
            await f.page.waitForFunction(()=>!document.querySelector('#fc-partida-dialog').open);
        });
        await test(browser, 'producto_invalido_no_envia_peticion', {}, async f => {
            await abrir(f); await f.page.locator('#btn-alta-partida').click();
            assert.deepEqual(await f.page.evaluate(() => window.__calls),[]);
            assert.equal(await f.page.locator('#fc-partida-dialog').evaluate(e=>e.open),true);
            assert.deepEqual(await f.page.evaluate(() => window.__alerts),[]);
            assert.equal(await f.page.locator('#btn-alta-partida').isDisabled(),false);
        });
        await test(browser, 'error_servidor_conserva_captura', {}, async f => {
            await abrir(f); await elegir(f); await f.page.locator('#frm-partida #descripcion').fill('Conservar texto');
            await f.page.evaluate(() => window.__ajaxMode='server');
            const button=f.page.locator('#btn-alta-partida'), text=await button.innerText(); await button.click();
            await f.page.waitForFunction(() => !document.querySelector('#btn-alta-partida').disabled);
            assert.equal(await f.page.locator('#frm-partida #descripcion').inputValue(),'Conservar texto');
            assert.equal(await f.page.locator('#fc-partida-dialog').evaluate(e => e.open),true);
            assert.equal(await button.innerText(),text); assert.equal(await f.page.locator('#row-partida .data-partida').count(),1);
            assert.match(await f.page.locator('#fc-partida-status').innerText(),/conserv|No se pudo/i);
            assert.ok(await f.page.locator('#fc-partida-status').isVisible());
        });
        await test(browser, 'respuesta_incompleta_no_borra_captura', {}, async f => {
            await abrir(f); await elegir(f); await f.page.evaluate(() => window.__ajaxMode='invalid');
            await f.page.locator('#btn-alta-partida').click();
            await f.page.waitForFunction(() => !document.querySelector('#btn-alta-partida').disabled);
            assert.equal(await f.page.locator('#frm-partida #com_producto_id').inputValue(),'101');
            assert.equal(await f.page.locator('#fc-partida-dialog').evaluate(e => e.open),true);
            assert.equal(await f.page.locator('#row-partida .data-partida').count(),1);
        });
        await test(browser, 'respuestas_invalidas_preservan_todos_los_datos', {}, async f => {
            await abrir(f); await elegir(f);
            await f.page.locator('#frm-partida #descripcion').fill('Borrador completo');
            await f.page.locator('#frm-partida #cantidad').fill('3');
            const snapshot=()=>f.page.evaluate(()=>Array.from(document.querySelector('#frm-partida').elements).filter(e=>e.name).map(e=>[e.name,e.value,e.disabled]));
            const before=await snapshot();
            for (const mode of ['missingobj','badfalse','badarray','badobject']) {
                await f.page.evaluate(mode => window.__ajaxMode=mode,mode);
                await f.page.locator('#btn-alta-partida').click();
                await f.page.waitForFunction(() => !document.querySelector('#btn-alta-partida').disabled);
                assert.deepEqual(await snapshot(),before,mode);
                assert.equal(await f.page.locator('#fc-header-form [name=total]').inputValue(),'116.00',mode);
                assert.equal(await f.page.locator('#fc-partida-dialog').evaluate(e=>e.open),true,mode);
                assert.equal(await f.page.locator('#row-partida .data-partida').count(),1,mode);
            }
        });
        await test(browser, 'descripcion_literal_con_comillas_y_html', {}, async f => {
            await abrir(f); await elegir(f);
            const literal="O'Brien <img src=x onerror='window.__inyectado=1'> & \"agua\"";
            await f.page.locator('#frm-partida #descripcion').fill(literal);
            await f.page.locator('#btn-alta-partida').click();
            await f.page.waitForFunction(()=>!document.querySelector('#fc-partida-dialog').open);
            assert.equal(await f.page.locator('#row-partida .fc_partida_descripcion').first().inputValue(),literal);
            assert.equal(await f.page.locator('#row-partida img, #row-partida script').count(),0);
            assert.equal(await f.page.evaluate(()=>window.__inyectado),undefined);
        });
        await test(browser, 'error_red_conserva_captura', {}, async f => {
            await abrir(f); await elegir(f); await f.page.evaluate(() => window.__ajaxMode='network');
            await f.page.locator('#btn-alta-partida').click();
            await f.page.waitForFunction(() => !document.querySelector('#btn-alta-partida').disabled);
            assert.equal(await f.page.locator('#frm-partida #com_producto_id').inputValue(),'101');
            assert.equal(await f.page.locator('#frm-partida #descripcion').inputValue(),'Servicio sintético editable');
            assert.equal(await f.page.locator('#fc-partida-dialog').evaluate(e => e.open),true);
        });
        await test(browser, 'exito_agrega_y_cierra_sin_alerta', {}, async f => {
            await abrir(f); await elegir(f); const text=await f.page.locator('#btn-alta-partida').innerText();
            await f.page.locator('#btn-alta-partida').click();
            await f.page.waitForFunction(() => !document.querySelector('#fc-partida-dialog').open);
            assert.equal(await f.page.locator('#row-partida .data-partida').count(),2);
            assert.equal((await f.page.locator('#fc-partida-count').innerText()).trim(),'2');
            assert.equal(await f.page.locator('#btn-alta-partida').innerText(),text);
            assert.deepEqual(await f.page.evaluate(() => window.__alerts),[]);
            assert.match(await f.page.locator('#fc-summary-total').innerText(),/145/);
        });
        await test(browser, 'cambios_cabecera_avisan_y_frenan_salida', {}, async f => {
            await f.page.locator('#fc-document-details > summary').click();
            await f.page.locator('#fc-header-form #observaciones').fill('Cambio pendiente');
            assert.ok(await f.page.locator('#fc-header-dirty').isVisible());
            let prompts=0;f.page.on('dialog',async d=>{prompts++;await d.dismiss();});
            await f.page.locator('#fc-primary-action a').click();
            assert.equal(prompts,1); assert.equal(f.page.url(),'http://editor.test/');
        });
        await test(browser, 'campo_invalido_abre_datos', {}, async f => {
            await f.page.locator('#fc-document-details > summary').click();
            await f.page.locator('#fecha').fill('');
            await f.page.locator('#fc-document-details > summary').click();
            await f.page.evaluate(() => document.querySelector('#fc-header-form').requestSubmit());
            await f.page.waitForFunction(() => document.querySelector('#fc-document-details').open);
            assert.ok(await f.page.locator('#fecha').isVisible());
        });
        for (const width of [1280,390]) await test(browser, `distribucion_${width}`, {width}, async f => {
            assert.ok(await f.page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 2));
            if (process.env.QA_SCREENSHOTS) {
                fs.mkdirSync(process.env.QA_SCREENSHOTS,{recursive:true});
                await f.page.screenshot({path:`${process.env.QA_SCREENSHOTS}/editor-${width}.png`,fullPage:true});
            }
            await abrir(f);
            if (process.env.QA_SCREENSHOTS) await f.page.screenshot({path:`${process.env.QA_SCREENSHOTS}/modal-${width}.png`});
            const box=await f.page.locator('#fc-partida-dialog').boundingBox();
            assert.ok(box.x>=0 && box.x+box.width<=width+2 && box.y>=0);
            assert.ok(await f.page.evaluate(() => document.querySelectorAll('#fc-partida-dialog').length===1 && document.querySelectorAll('#fc-header-form').length===1 && document.querySelectorAll('#frm-partida').length===1));
        });
    } finally { await browser.close(); }
    console.log(JSON.stringify({estado:fallos.length?'FAIL_EDITOR_FACTURA_UI':'PASS_EDITOR_FACTURA_UI',casos_ejecutados:casos.length,casos,fallos,solicitudes_externas:externas,operaciones_fiscales:fiscales}));
    if(fallos.length || externas || fiscales)process.exitCode=1;
})().catch(e=>{console.error(e);process.exitCode=1;});
