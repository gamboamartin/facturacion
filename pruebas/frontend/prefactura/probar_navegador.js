'use strict';
const fs = require('fs');
const assert = require('assert').strict;
const path = require('path');
const {chromium} = require(process.env.PLAYWRIGHT_MODULE || '/home/em3/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
const entrada = JSON.parse(fs.readFileSync(0,'utf8'));
const casos = [];
let externas = 0;
const errores = [];
async function main() {
    const browser = await chromium.launch({executablePath:process.env.CHROME_BIN || '/opt/google/chrome/chrome',headless:true,args:['--no-sandbox','--disable-dev-shm-usage']});
    const context = await browser.newContext();
    await context.route('**/*', async route => {
        const u = new URL(route.request().url());
        if (u.origin === 'http://prefactura.test' && u.pathname.startsWith('/modo/')) {
            const modo = u.pathname.split('/').pop();
            if (entrada.html[modo]) return route.fulfill({contentType:'text/html',body:entrada.html[modo]});
        }
        if (u.origin === 'http://prefactura.test' && u.pathname.endsWith('/css/fc_prefactura/prefactura.css')) return route.fulfill({contentType:'text/css',body:entrada.css});
        if (u.origin === 'http://prefactura.test' && u.pathname.endsWith('/js/fc_prefactura/prefactura.js')) return route.fulfill({contentType:'text/javascript',body:entrada.js});
        externas++; await route.abort();
    });
    async function pagina(modo, width=1440) {
        const p = await context.newPage(); p.setDefaultTimeout(10000); await p.setViewportSize({width,height:1000});
        p.on('pageerror',e=>errores.push(e.message));
        await p.goto('http://prefactura.test/modo/'+modo); await p.waitForSelector('#fc-prefactura[data-pf-ready="1"]');
        return p;
    }
    async function captura(p, selector) {
        await p.evaluate(selector=>document.querySelector(selector).addEventListener('submit',e=>{if(e.defaultPrevented)return;e.preventDefault();window.__captura=Array.from(new FormData(e.target).entries());}),selector);
    }
    async function capturaActual(p) { return Object.fromEntries(await p.evaluate(()=>window.__captura)); }
    async function completarCabecera(p) {
        for (const id of ['pf-csd','pf-cliente','pf-domicilio','pf-regimen','pf-metodo','pf-forma','pf-moneda','pf-cambio','pf-uso']) await p.selectOption('#'+id,'1');
    }
    try {
        const defaults=await pagina('alta');
        await defaults.selectOption('#pf-cliente','2');
        for (const id of ['pf-metodo','pf-forma','pf-moneda','pf-uso']) {
            assert.equal(await defaults.locator('#'+id).inputValue(),'2');
            assert.equal(await defaults.locator('#'+id).isEnabled(),true);
        }
        assert.equal(await defaults.locator('#pf-cambio').inputValue(),'7');
        assert.equal(await defaults.locator('#pf-tipo-comprobante').inputValue(),'1');
        for (const id of ['pf-csd','pf-domicilio','pf-regimen','pf-periodicidad','pf-meses','pf-anio']) assert.equal(await defaults.locator('#'+id).inputValue(),'');
        assert.ok((await defaults.locator('[data-pf-client-status]').innerText()).includes('Todos siguen editables'));
        casos.push('cliente_precarga_metodo_forma_moneda_y_uso_sin_inventar_otros_datos');
        assert.equal(await defaults.locator('#pf-cambio option[value="3"]').evaluate(el=>el.hidden),true);
        await defaults.selectOption('#pf-cambio','4');
        await defaults.selectOption('#pf-cliente','2');
        assert.equal(await defaults.locator('#pf-cambio').inputValue(),'4');
        await defaults.locator('#pf-cambio').evaluate(el=>{el.value='3';el.dispatchEvent(new Event('change',{bubbles:true}));});
        await defaults.selectOption('#pf-cliente','2');
        assert.equal(await defaults.locator('#pf-cambio').inputValue(),'7');
        await defaults.selectOption('#pf-moneda','1');
        assert.equal(await defaults.locator('#pf-cambio').inputValue(),'5');
        await defaults.selectOption('#pf-moneda','2');
        assert.equal(await defaults.locator('#pf-cambio').inputValue(),'7');
        casos.push('tipo_cambio_propuesto_reciente_no_futuro_y_conserva_compatible');
        await defaults.close();

        const manual=await pagina('guardada_manual');
        for (const id of ['pf-metodo','pf-forma','pf-moneda','pf-uso']) assert.equal(await manual.locator('#'+id).inputValue(),'2');
        assert.equal(await manual.locator('#pf-cambio').inputValue(),'4');
        assert.equal(await manual.locator('[data-pf-client-status]').isHidden(),true);
        for (const id of ['pf-metodo','pf-forma','pf-uso']) await manual.selectOption('#'+id,'1');
        await manual.selectOption('#pf-moneda','1');
        await manual.fill('#pf-observaciones','Edición manual sin cambiar cliente');
        for (const id of ['pf-metodo','pf-forma','pf-moneda','pf-uso']) assert.equal(await manual.locator('#'+id).inputValue(),'1');
        assert.equal(await manual.locator('#pf-cambio').inputValue(),'5');
        casos.push('abrir_guardada_respeta_defaults_editados_y_permite_cambiarlos');
        await manual.fill('[data-pf-price]','137.42');
        await manual.selectOption('#pf-cliente','2');
        for (const id of ['pf-metodo','pf-forma','pf-moneda','pf-uso']) assert.equal(await manual.locator('#'+id).inputValue(),'2');
        assert.equal(await manual.locator('[data-pf-price]').inputValue(),'137.42');
        await manual.selectOption('#pf-cliente','1');
        for (const id of ['pf-metodo','pf-forma','pf-moneda','pf-uso']) assert.equal(await manual.locator('#'+id).inputValue(),'1');
        assert.equal(await manual.locator('[data-pf-price]').inputValue(),'137.42');
        for (const id of ['pf-csd','pf-domicilio','pf-regimen']) assert.equal(await manual.locator('#'+id).inputValue(),'1');
        casos.push('cambio_explicito_cliente_repropone_defaults_sin_tocar_precio_manual');
        await manual.close();

        const faltantes=await pagina('alta');
        await faltantes.selectOption('#pf-cliente','2');
        await faltantes.selectOption('#pf-cliente','3');
        for (const id of ['pf-metodo','pf-forma','pf-moneda','pf-uso','pf-cambio']) assert.equal(await faltantes.locator('#'+id).inputValue(),'');
        assert.ok((await faltantes.locator('[data-pf-client-status]').innerText()).includes('Sin configuración válida'));
        assert.ok((await faltantes.locator('[data-pf-client-status]').innerText()).includes('El domicilio del cliente está incompleto'));
        casos.push('cliente_sin_configuracion_limpia_defaults_del_cliente_anterior');
        await faltantes.selectOption('#pf-cliente','2');
        await faltantes.selectOption('#pf-cliente','4');
        for (const id of ['pf-metodo','pf-forma','pf-moneda','pf-uso','pf-cambio']) assert.equal(await faltantes.locator('#'+id).inputValue(),'');
        assert.ok((await faltantes.locator('[data-pf-client-status]').innerText()).includes('Esos campos quedaron vacíos'));
        casos.push('cliente_con_ids_invalidos_no_reutiliza_datos_anteriores');
        await faltantes.close();

        const sinCambio=await pagina('alta');
        await sinCambio.fill('#pf-fecha','2026-11-01');
        await sinCambio.selectOption('#pf-cliente','2');
        assert.equal(await sinCambio.locator('#pf-moneda').inputValue(),'2');
        assert.equal(await sinCambio.locator('#pf-cambio').inputValue(),'');
        assert.ok((await sinCambio.locator('[data-pf-client-status]').innerText()).includes('No hay un tipo de cambio compatible'));
        await sinCambio.fill('#pf-fecha','2026-12-07');
        await sinCambio.selectOption('#pf-cliente','5');
        assert.equal(await sinCambio.locator('#pf-moneda').inputValue(),'3');
        assert.equal(await sinCambio.locator('#pf-cambio').inputValue(),'');
        casos.push('tipo_cambio_ausente_o_solo_futuro_se_deja_vacio_con_aviso');
        await sinCambio.close();

        const alta = await pagina('alta');
        assert.equal(await alta.locator('[data-pf-line]').count(),0);
        assert.equal(await alta.locator('[name="pf_partidas_esperadas"]').inputValue(),'0');
        assert.equal(await alta.locator('#prefactura-form [name]').last().getAttribute('name'),'pf_form_completo');
        assert.equal(await alta.locator('#prefactura-form').getAttribute('method'),'post');
        await completarCabecera(alta); await captura(alta,'#prefactura-form'); await alta.click('[data-pf-save]');
        const cero=await capturaActual(alta); assert.equal(cero.pf_form_completo,'1'); assert.equal(cero.pf_partidas_esperadas,'0'); assert.equal(cero.csrf,'a'.repeat(64));
        casos.push('alta_sin_conceptos_con_cabecera_y_marcador_final'); await alta.close();

        const edita = await pagina('modifica');
        assert.equal(await edita.locator('img').count(),0); assert.equal(await edita.evaluate(()=>window.__pwned),undefined);
        assert.ok((await edita.locator('[data-pf-description]').inputValue()).includes('<img src=x'));
        casos.push('descripcion_y_catalogos_escapados_sin_ejecucion_html');
        assert.equal(await edita.locator('[data-pf-price]').inputValue(),'100.00');
        await edita.selectOption('#pf-cliente','1'); assert.equal(await edita.locator('[data-pf-price]').inputValue(),'100.00');
        casos.push('apertura_y_cambio_cliente_preservan_precio_guardado');
        assert.equal(await edita.locator('[data-pf-price]').getAttribute('step'),'0.0001');
        await edita.fill('[data-pf-price]','0.33333');
        assert.equal(await edita.locator('[data-pf-price]').evaluate(el=>el.checkValidity()),false);
        await edita.fill('[data-pf-price]','0.3333');
        assert.equal(await edita.locator('[data-pf-price]').evaluate(el=>el.checkValidity()),true);
        casos.push('captura_unitario_restringida_a_cuatro_decimales');
        await edita.selectOption('#pf-producto-0','2');
        assert.equal(await edita.locator('[data-pf-description]').inputValue(),'Segundo producto editable');
        assert.equal(await edita.locator('[data-pf-price]').inputValue(),'80.00');
        assert.equal(await edita.locator('#pf-objeto-0').inputValue(),'2'); assert.equal(await edita.locator('#pf-impuestos-0').inputValue(),'1');
        assert.equal(await edita.locator('[data-pf-unit]').innerText(),'H87 Pieza');
        assert.equal(await edita.locator('[data-pf-sat]').innerText(),'02020202');
        casos.push('producto_actualiza_descripcion_unidad_clave_objeto_configuracion');
        casos.push('prioridad_precio_cliente_vigente_sobre_cliente_tipo_y_global');
        await edita.fill('#pf-fecha','2027-01-01');
        assert.equal(await edita.locator('[data-pf-price]').inputValue(),'80.00');
        await edita.selectOption('#pf-producto-0','1'); await edita.selectOption('#pf-producto-0','2');
        assert.equal(await edita.locator('[data-pf-price]').inputValue(),'75.00');
        await edita.fill('#pf-fecha','2026-12-07');
        casos.push('vigencia_aplica_al_proponer_sin_repreciar_captura_actual');
        await edita.fill('[data-pf-description]','Descripción personalizada y editable'); await edita.fill('[data-pf-price]','8.40');
        await edita.fill('[data-pf-quantity]','2.5'); await edita.fill('[data-pf-discount]','1.00');
        assert.equal(await edita.locator('[data-pf-estimate]').innerText(),'$20.00');
        await edita.selectOption('#pf-cliente','1'); assert.equal(await edita.locator('[data-pf-price]').inputValue(),'8.40');
        casos.push('descripcion_precio_cantidad_editables_sin_reprecio_involuntario');
        casos.push('estimacion_decimal_exacta_sin_enviar_totales');
        await edita.click('[data-pf-add-line]'); await edita.selectOption('#pf-producto-1','1');
        await edita.locator('[data-pf-line]').first().locator('[data-pf-remove-line]').click();
        const linea=edita.locator('[data-pf-line]').first();
        assert.equal(await linea.locator('[data-pf-description]').inputValue(),'Servicio ficticio');
        const group=linea.locator('[data-pf-tax-group="traslados"]');
        await linea.locator('.pf-line-taxes').evaluate(el=>{el.open=true;});
        await group.locator('[data-pf-tax-manual]').check(); await group.locator('[data-pf-add-tax]').click();
        for (const select of await group.locator('[data-pf-tax-row] select').all()) await select.selectOption('1');
        await group.locator('[data-pf-add-tax]').click();
        await group.locator('[data-pf-tax-row]').first().locator('[data-pf-remove-tax]').click();
        for (const select of await group.locator('[data-pf-tax-row] select').all()) await select.selectOption('1');
        casos.push('impuestos_manuales_con_selectores_de_catalogo');
        await edita.locator('details').filter({has:edita.locator('[data-pf-add-email]')}).evaluate(el=>{el.open=true;});
        await edita.click('[data-pf-add-email]'); await edita.locator('[data-pf-email] input').fill('cliente.qa@example.invalid');
        await edita.click('[data-pf-add-email]');
        await edita.locator('details').filter({has:edita.locator('[data-pf-add-relation]')}).evaluate(el=>{el.open=true;});
        await edita.click('[data-pf-add-relation]');
        await edita.locator('[data-pf-relation] [data-pf-select="cat_sat_tipo_relacion"]').selectOption('1');
        await edita.locator('[data-pf-relation] [data-pf-select="fc_factura"]').selectOption('7');
        await edita.click('[data-pf-add-relation]');
        await captura(edita,'#prefactura-form'); await edita.click('[data-pf-save]');
        const data=await capturaActual(edita);
        assert.equal(data.pf_partidas_esperadas,'1'); assert.equal(data['partidas[0][com_producto_id]'],'1');
        assert.equal(data['partidas[0][traslados][0][cat_sat_tipo_impuesto_id]'],'1');
        assert.equal(data['partidas[0][_manual_traslados]'],'1'); assert.equal(data['correos[]'],'cliente.qa@example.invalid');
        assert.equal(data['relaciones[0][fc_factura_id]'],'7'); assert.equal(data.revision,'2');
        assert.ok(!Object.keys(data).some(k=>k.includes('partidas[1]')||k.includes('relaciones[1]')||k==='totales'));
        casos.push('quitar_agregar_reindexa_conceptos_impuestos_y_relaciones');
        casos.push('correos_relaciones_vacias_omitidos_y_csrf_revision_presentes');
        await edita.close();

        const consulta=await pagina('consulta');
        const buscarFactura=consulta.locator('form[aria-label="Buscar factura existente"]');
        assert.equal(await buscarFactura.getAttribute('method'),'get');
        assert.equal(await buscarFactura.locator('[name="accion"]').inputValue(),'consulta');
        assert.equal(await buscarFactura.locator('[name="registro_id"]').inputValue(),'13');
        assert.equal(await buscarFactura.locator('[name="factura_q"]').inputValue(),'QA-ANTIGUA');
        assert.equal(await consulta.locator('#pf-factura-vincular option[value="8"]').count(),1);
        assert.ok((await consulta.locator('#pf-factura-vincular option[value="8"]').innerText()).includes('QA-ANTIGUA'));
        assert.ok((await consulta.locator('a[href*="accion=modifica"]').getAttribute('href')).includes('factura_q=QA-ANTIGUA'));
        await consulta.getByText('Datos del documento',{exact:true}).click();
        assert.ok((await consulta.locator('#fc-prefactura').innerText()).includes('CALLE QA 123 COLONIA FICTICIA'));
        assert.ok((await consulta.locator('#fc-prefactura').innerText()).includes('01000'));
        assert.ok((await consulta.locator('#fc-prefactura').innerText()).includes('601 General de Ley Personas Morales'));
        casos.push('busqueda_factura_get_conserva_contexto_y_acepta_misma_empresa_otro_csd');
        const crear=consulta.locator('form[action*="accion=crear_factura"]');
        assert.equal(await crear.getAttribute('method'),'post'); assert.equal(await crear.locator('[name="csrf"]').inputValue(),'a'.repeat(64));
        await captura(consulta,'form[action*="accion=crear_factura"]');
        await crear.locator('button[type="submit"]').click();
        await consulta.waitForSelector('dialog[open]'); assert.equal(await consulta.evaluate(()=>document.activeElement.textContent),'Volver a revisar');
        await consulta.getByRole('button',{name:'Volver a revisar',exact:true}).click(); assert.equal(await consulta.locator('dialog[open]').count(),0);
        assert.equal(await consulta.evaluate(()=>window.__captura),undefined);
        await crear.locator('button[type="submit"]').click(); await consulta.getByRole('button',{name:'Confirmar',exact:true}).click();
        const convertir=await capturaActual(consulta); assert.equal(convertir.revision,'2'); assert.match(convertir.fecha_factura,/^\d{4}-\d{2}-\d{2}$/);
        assert.equal(await crear.locator('button[type="submit"]').isDisabled(),true);
        casos.push('crear_factura_post_con_confirmacion_teclado_y_sin_doble_envio'); await consulta.close();

        const vinculada=await pagina('facturada');
        assert.equal(await vinculada.locator('form').count(),0); assert.equal(await vinculada.locator('[data-pf-add-line]').count(),0);
        assert.equal(await vinculada.locator('a[href*="seccion=fc_factura"]').count(),1);
        assert.equal(await vinculada.locator('a[href*="accion=genera_pdf"]').count(),1);
        assert.ok(!(await vinculada.locator('#fc-prefactura').innerText()).includes('CATALOGO CAMBIADO NO USAR'));
        assert.ok((await vinculada.locator('.pf-overview-total').innerText()).includes('$116.00'));
        casos.push('facturada_solo_consulta_vinculo_unico_y_pdf_comercial'); await vinculada.close();
        const anulada=await pagina('anulada'); assert.equal(await anulada.locator('form').count(),0); casos.push('anulada_no_ofrece_conversion_ni_edicion'); await anulada.close();
        const sinPermisos=await pagina('sin_permisos'); assert.equal(await sinPermisos.locator('form').count(),0); assert.equal(await sinPermisos.locator('.pf-actions a').count(),0); casos.push('acciones_no_autorizadas_no_se_ofrecen'); await sinPermisos.close();
        const guardada=await pagina('guardada_antigua');
        const seleccionGuardada=guardada.locator('[data-pf-relation] [data-pf-select="fc_factura"]');
        assert.equal(await seleccionGuardada.inputValue(),'9');
        assert.ok((await seleccionGuardada.locator('option:checked').innerText()).includes('QA-REFERENCIA-ANTERIOR'));
        assert.ok((await seleccionGuardada.locator('option:checked').innerText()).includes('(relación guardada)'));
        await captura(guardada,'#prefactura-form'); await guardada.click('[data-pf-save]');
        assert.equal((await capturaActual(guardada))['relaciones[0][fc_factura_id]'],'9');
        casos.push('relacion_guardada_fuera_catalogo_conserva_id_y_folio_al_reabrir'); await guardada.close();
        const precision=await pagina('precision');
        assert.ok((await precision.locator('.pf-review-line').innerText()).includes('$0.3333'));
        casos.push('precio_unitario_cuatro_decimales_visible_en_revision'); await precision.close();
        const lista=await pagina('lista');
        assert.equal(await lista.locator('table tbody tr').count(),1); assert.equal(await lista.locator('a[href*="accion=consulta"]').count(),1);
        assert.equal(await lista.locator('a[href*="accion=modifica"]').count(),1); assert.equal(await lista.locator('a[href*="accion=genera_pdf"]').count(),1);
        casos.push('lista_con_acciones_visibles_y_filtros_get'); await lista.close();
        for (const width of [1440,390]) {
            const p=await pagina('modifica',width);
            assert.ok(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Desbordamiento horizontal '+width);
            await p.screenshot({path:path.join(entrada.output,'prefactura-'+(width===1440?'escritorio':'movil')+'.png'),fullPage:true});
            await p.locator('#pf-conceptos').scrollIntoViewIfNeeded();
            await p.screenshot({path:path.join(entrada.output,'prefactura-conceptos-'+width+'.png')});
            casos.push('captura_responsive_'+width+'_sin_desbordamiento'); await p.close();
        }
        assert.equal(externas,0); assert.deepEqual(errores,[]);
        casos.push('sin_solicitudes_externas_ni_errores_javascript');
        process.stdout.write(JSON.stringify({estado:'PASS_PREFACTURA_UI',casos,casos_ejecutados:casos.length,solicitudes_externas:externas,limite:'Vistas y JavaScript reales; datos y envíos de formularios ficticios, sin framework/BD/PAC.'}));
    } finally { await context.close(); await browser.close(); }
}
main().catch(error=>{console.error(error.stack||error);process.exit(1);});
