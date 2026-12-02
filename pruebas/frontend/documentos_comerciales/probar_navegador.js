'use strict';
const fs=require('fs');const assert=require('assert').strict;
const {chromium}=require(process.env.PLAYWRIGHT_MODULE||'/home/em3/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
const entry=JSON.parse(fs.readFileSync(0,'utf8'));const cases=[],failures=[];let external=0,financial=0,syntheticPosts=0;
const NC='fc_nota_credito',CP='fc_complemento_pago';
function snapshot(){return Array.from(document.querySelectorAll('input[name],select[name],textarea[name],button[name]')).map(e=>({name:e.name,value:e.value,disabled:e.disabled,readonly:e.readOnly||false,checked:e.type==='checkbox'?e.checked:null,form:e.form?new URL(e.form.action).pathname+new URL(e.form.action).search:'EXTERIOR'})).sort((a,b)=>(a.form+a.name+a.value).localeCompare(b.form+b.name+b.value));}
async function fixture(browser,opts={}){
 const section=opts.section||NC,action=opts.action||'modifica',variant=opts.variant||'normal';const key=section+':'+action+':'+variant;
 const context=await browser.newContext({viewport:{width:opts.width||1280,height:900},javaScriptEnabled:opts.js!==false});const page=await context.newPage();page.setDefaultTimeout(7000);const errors=[],posts=[];
 page.on('pageerror',e=>errors.push(e.message));
 await context.route('**/*',async route=>{
  const req=route.request(),u=new URL(req.url());if(u.origin!=='http://documentos.test'){external++;return route.abort();}
  if(u.pathname==='/index.php'&&u.searchParams.get('accion')===action&&req.method()==='GET'){
   let html=entry.pages[key].replace(/<script\b[^>]*>[\s\S]*?<\/script>/gi,'');
   html=html.replace('</head>',`<style>${entry.bootstrap_css}\n${entry.selectpicker_css}\n${entry.overrides_css}\n${entry.icons_css}\nbody{padding:20px;background:#f7f7fa;font-family:Arial,sans-serif}</style></head>`);
   return route.fulfill({contentType:'text/html',body:html});
  }
  if(u.pathname==='/index.php'&&req.method()==='POST'){
   if(!['alta_bd','modifica_bd'].includes(u.searchParams.get('accion'))){financial++;return route.abort();}
   syntheticPosts++;posts.push({url:req.url(),body:req.postData(),contentType:req.headers()['content-type']});return route.fulfill({contentType:'text/html',body:'Solicitud ficticia interceptada. Ninguna operación ejecutada.'});
  }
  if(u.pathname==='/index.php'){financial++;return route.abort();}
  const font=u.pathname.split('/').pop();if(font in entry.fonts)return route.fulfill({contentType:font.endsWith('woff2')?'font/woff2':'font/woff',body:Buffer.from(entry.fonts[font],'base64')});
  const path=u.pathname.slice(1);if(path in entry.resources)return route.fulfill({contentType:path.endsWith('.css')?'text/css':'text/javascript',body:entry.resources[path]});return route.abort();
 });
 await page.goto('http://documentos.test/index.php?seccion='+section+'&accion='+action+'&registro_id=71&session_id=QA&adm_menu_id=44');
 const before=opts.js===false?null:await page.evaluate(snapshot);
 if(opts.js===false)return{page,context,errors,posts,section,action};
 await page.addScriptTag({content:entry.jquery});await page.addScriptTag({content:entry.bootstrap_js});await page.addScriptTag({content:entry.selectpicker});await page.addScriptTag({content:entry.base_js});
 await page.evaluate(()=>{
  $('.selectpicker').selectpicker();window.__alerts=[];window.alert=m=>window.__alerts.push(String(m));window.__ajax=[];window.__ajaxMode='success';
  window.get_url=(entity,action)=>'/ajax-ficticio?seccion='+entity+'&accion='+action;
  $.ajax=options=>{
   window.__ajax.push({url:options.url,data:options.data});const q=new URL(options.url,location.href).searchParams;
   queueMicrotask(()=>{
    if(window.__ajaxMode==='network'){if(options.error)options.error({},'error');}
    else if(window.__ajaxMode==='server'){if(options.success)options.success({error:1,mensaje:'Error sintético de prueba'});}
    else if(q.get('seccion')==='com_tipo_cambio'){options.success({registros:[{cat_sat_moneda_codigo:'USD',com_tipo_cambio_monto:'18.50',com_tipo_cambio_id:82}]});}
    else{
     const modification=q.get('accion')==='modifica_partida_bd';const id=modification?501:502;
     const header={fc_nota_credito_sub_total:modification?'100.00':'125.00',fc_nota_credito_total_descuento:'0',fc_nota_credito_total_traslados:modification?'16.00':'20.00',fc_nota_credito_total_retenciones:'0',fc_nota_credito_total:modification?'116.00':'145.00',com_producto_codigo:'QA-101',cat_sat_unidad_descripcion:'Servicio',cat_sat_obj_imp_descripcion:'Sí objeto'};
     const puro={id,descripcion:options.data.descripcion||'Concepto servidor',cantidad:'1',valor_unitario:modification?'100.00':'25.00',sub_total_base:modification?'100.00':'25.00',sub_total:modification?'100.00':'25.00',descuento:'0',total_traslados:modification?'16.00':'4.00',total_retenciones:'0',total:modification?'116.00':'29.00'};
     options.success({error:0,mensaje:'Operación sintética correcta',registro_id:id,registro_puro:puro,registro_obj:header,registro_actualizado:header});
    }
    if(options.complete)options.complete({},'complete');$(document).trigger('ajaxComplete');
   });
  };
 });
 if(section===NC){
  if(action==='modifica')await page.addScriptTag({content:entry.resources['js/_facturacion.js']});
  await page.addScriptTag({content:entry.resources['js/fc_nota_credito/'+action+'.js']});
 }else if(action==='modifica')await page.addScriptTag({content:entry.resources['js/fc_complemento_pago/modifica.js']});
 await page.addScriptTag({content:entry.resources['js/'+section+'/captura.js']});
 assert.deepEqual(errors,[],'InicioJS '+key);return{page,context,errors,posts,section,action,before};
}
async function test(browser,name,opts,body){let f;try{f=await fixture(browser,opts);await body(f);assert.deepEqual(f.errors,[],name);cases.push(name);}catch(e){failures.push({caso:name,error:e.message});}finally{if(f)await f.context.close();}}
async function openAncestors(page,selector){await page.locator(selector).evaluate(e=>{let p=e.parentElement;while(p){if(p.tagName==='DETAILS')p.open=true;p=p.parentElement;}});}
async function line(f){await f.page.locator('[data-nc-open-line]:visible').first().click();await f.page.waitForFunction(()=>document.querySelector('#nc-line-dialog').open);}
async function chooseProduct(f){await f.page.selectOption('#nc-line-form #com_producto_id','101',{force:true});}
async function payment(f){await f.page.locator('[data-cp-open-payment]:visible').first().click();await f.page.waitForFunction(()=>document.querySelector('#cp-payment-dialog').open);}
function fields(post){if(post.contentType.includes('application/x-www-form-urlencoded'))return new URLSearchParams(post.body);const data=new URLSearchParams();for(const match of post.body.matchAll(/name="([^"]+)"\r\n\r\n([\s\S]*?)\r\n--/g))data.append(match[1],match[2]);return data;}
(async()=>{
 const launch={headless:true};if(process.env.CHROME_BIN)launch.executablePath=process.env.CHROME_BIN;else if(!fs.existsSync(chromium.executablePath())&&fs.existsSync('/opt/google/chrome/chrome'))launch.executablePath='/opt/google/chrome/chrome';const browser=await chromium.launch(launch);
 try{
  for(const section of [NC,CP])for(const action of ['alta','modifica']){
   const p=(section===NC?'nc':'cp')+'_'+action;
   await test(browser,p+'_conserva_controles_nativos_rutas_y_datos',{section,action},async f=>{
    assert.deepEqual(await f.page.evaluate(snapshot),f.before);assert.equal(await f.page.locator('form form').count(),0);
    const form=f.page.locator(action==='alta'?'#form_'+section+'_alta':section===NC?'#nc-header-form':'#cp-header-form');
    const url=new URL(await form.getAttribute('action'),'http://documentos.test/');assert.equal(url.searchParams.get('seccion'),section);assert.equal(url.searchParams.get('accion'),action==='alta'?'alta_bd':'modifica_bd');assert.equal(url.searchParams.get('session_id'),'QA');
    const names=await form.locator('input[name],select[name],textarea[name]').evaluateAll(nodes=>nodes.map(e=>e.name));assert.equal(names.length,action==='modifica'&&section===NC?18:13);assert.equal(new Set(names).size,names.length);
    assert.equal(await f.page.locator('#fc-global-information').count(),0);
   });
   await test(browser,p+'_sin_javascript_conserva_campos_accesibles',{section,action,js:false},async f=>{
    const form=f.page.locator(action==='alta'?'#form_'+section+'_alta':section===NC?'#nc-header-form':'#cp-header-form');assert.ok(await form.isVisible());
    for(const id of ['fc_csd_id','com_sucursal_id','fecha'])assert.ok(await form.locator('#'+id).isVisible());
   });
   for(const width of [1280,390])await test(browser,p+'_distribucion_'+width,{section,action,width},async f=>{
    assert.ok(await f.page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+2));
    if(process.env.QA_SCREENSHOTS){fs.mkdirSync(process.env.QA_SCREENSHOTS,{recursive:true});await f.page.screenshot({path:`${process.env.QA_SCREENSHOTS}/${p}-${width}.png`,fullPage:true});}
   });
  }
  for(const section of [NC,CP]){
   const p=section===NC?'nc':'cp';
   await test(browser,p+'_alta_inclusion_personalizada_intacta',{section,action:'alta',variant:'custom'},async f=>{assert.equal(await f.page.locator('#custom_field').inputValue(),'Formato particular QA');assert.ok(await f.page.locator('#custom-submit').isVisible());assert.deepEqual(await f.page.evaluate(snapshot),f.before);});
   await test(browser,p+'_alta_fecha_invalida_abre_desplegable',{section,action:'alta'},async f=>{
    const date=f.page.locator('#fecha');await openAncestors(f.page,'#fecha');await date.fill('');await date.evaluate(e=>{const d=e.closest('details');if(d)d.open=false;});
    await f.page.locator('#form_'+section+'_alta button[type=submit]').first().click();assert.equal(f.posts.length,0);assert.ok(await date.isVisible());assert.equal(await date.evaluate(e=>e===document.activeElement),true);
   });
   await test(browser,p+'_alta_post_sintetico_explicitamente_solicitado',{section,action:'alta'},async f=>{
    await Promise.all([f.page.waitForURL('**/index.php?**accion=alta_bd**'),f.page.locator('#form_'+section+'_alta button[type=submit]').first().click()]);assert.equal(f.posts.length,1);
    const sent=fields(f.posts[0]);for(const name of ['fc_csd_id','com_sucursal_id','serie','folio','fecha','cat_sat_tipo_de_comprobante_id','cat_sat_uso_cfdi_id'])assert.ok(sent.has(name),name);
    assert.equal(sent.get('cat_sat_tipo_de_comprobante_id'),section===NC?'2':'3');assert.match(f.posts[0].contentType,/multipart\/form-data/);
   });
   await test(browser,p+'_alta_selector_obligatorio_no_envia_placeholder',{section,action:'alta'},async f=>{
    await openAncestors(f.page,'#cat_sat_uso_cfdi_id');await f.page.selectOption('#cat_sat_uso_cfdi_id','-1',{force:true});
    await f.page.locator('#cat_sat_uso_cfdi_id').evaluate(e=>{const d=e.closest('details');if(d)d.open=false;});
    await f.page.locator('#form_'+section+'_alta button[type=submit]').first().click();assert.equal(f.posts.length,0);assert.ok(await f.page.locator('#cat_sat_uso_cfdi_id').evaluate(e=>e.closest('details')?.open));
   });
   await test(browser,p+'_cabecera_solo_lectura_y_captura_deshabilitada',{section,action:'modifica',variant:'disabled'},async f=>{
    assert.equal(await f.page.locator('#'+(section===NC?'nc-header-form':'cp-header-form')+' #fc_csd_id').isDisabled(),true);assert.deepEqual(await f.page.evaluate(snapshot),f.before);
    assert.equal(await f.page.locator('a[href*="accion=timbra_xml"]').count(),0);if(section===NC)assert.equal(await f.page.locator('[data-nc-open-line]:visible').count(),0);
   });
   await test(browser,p+'_guardar_cabecera_conserva_ruta_y_contenido',{section,action:'modifica'},async f=>{
    const id=section===NC?'nc-header-form':'cp-header-form';await openAncestors(f.page,'#'+id+' #observaciones');await f.page.locator('#'+id+' #observaciones').fill('Cambio sintético de observación');
    await Promise.all([f.page.waitForURL('**/index.php?**accion=modifica_bd**'),f.page.locator('#'+id+' button[type=submit]').first().click()]);assert.equal(f.posts.length,1);assert.equal(new URL(f.posts[0].url).searchParams.get('registro_id'),'71');assert.equal(fields(f.posts[0]).get('observaciones'),'Cambio sintético de observación');
   });
  }
  await test(browser,'nc_alta_serie_y_tipo_cambio_nativos',{section:NC,action:'alta'},async f=>{
   await f.page.selectOption('#fc_csd_id','32',{force:true});assert.equal(await f.page.locator('#serie').inputValue(),'B');await openAncestors(f.page,'#cat_sat_moneda_id');await f.page.selectOption('#cat_sat_moneda_id','2',{force:true});await f.page.waitForFunction(()=>document.querySelector('#com_tipo_cambio_id').value==='82');assert.equal(await f.page.locator('#cat_sat_uso_cfdi_id').inputValue(),'102');
  });
  await test(browser,'nc_producto_autollenado_y_descripcion_editable',{},async f=>{
   await line(f);await chooseProduct(f);assert.equal(await f.page.locator('#nc-line-form #descripcion').inputValue(),'Servicio QA editable');assert.equal(await f.page.locator('#nc-line-form #unidad').inputValue(),'Servicio');assert.equal(await f.page.locator('#nc-line-form #cat_sat_conf_imps_id').inputValue(),'4');await f.page.locator('#nc-line-form #descripcion').fill('Descripción manual');assert.equal(await f.page.locator('#nc-line-form #descripcion').inputValue(),'Descripción manual');assert.equal(await f.page.locator('.partidas #nc-line-dialog').count(),1);
  });
  await test(browser,'nc_modal_teclado_y_borrador_conservado',{},async f=>{
   const trigger=f.page.locator('[data-nc-open-line]:visible').first();await line(f);await chooseProduct(f);await f.page.locator('#nc-line-form #descripcion').fill('Conservar borrador');
   for(let i=0;i<24;i++){await f.page.keyboard.press('Tab');assert.equal(await f.page.evaluate(()=>document.querySelector('#nc-line-dialog').contains(document.activeElement)),true);}
   await f.page.keyboard.press('Escape');await f.page.waitForFunction(()=>!document.querySelector('#nc-line-dialog').open);assert.equal(await trigger.evaluate(e=>e===document.activeElement),true);await line(f);assert.equal(await f.page.locator('#nc-line-form #descripcion').inputValue(),'Conservar borrador');
  });
  for(const mode of ['server','network'])await test(browser,'nc_error_'+mode+'_conserva_captura',{},async f=>{
   await line(f);await chooseProduct(f);await f.page.locator('#nc-line-form #descripcion').fill('Captura a conservar');await f.page.evaluate(mode=>window.__ajaxMode=mode,mode);await f.page.locator('#btn-alta-partida').click();await f.page.waitForFunction(()=>window.__ajax.length===1);assert.equal(await f.page.locator('#nc-line-form #descripcion').inputValue(),'Captura a conservar');assert.equal(await f.page.locator('#nc-line-dialog').evaluate(e=>e.open),true);assert.equal(await f.page.locator('#row-partida .data-partida').count(),1);
  });
  await test(browser,'nc_alta_partida_actualiza_totales_de_servidor_y_cierra',{},async f=>{
   await line(f);await chooseProduct(f);await f.page.locator('#btn-alta-partida').click();await f.page.waitForFunction(()=>document.querySelectorAll('#row-partida .data-partida').length===2);await f.page.waitForFunction(()=>!document.querySelector('#nc-line-dialog').open);assert.match(await f.page.locator('#nc-summary-total').innerText(),/145/);assert.equal(await f.page.locator('#nc-header-form [name=impuestos_trasladados]').inputValue(),'20.00');
  });
  await test(browser,'nc_descripcion_existente_editable_con_ajax_nativo',{},async f=>{
   const desc=f.page.locator('#row-partida .fc_partida_descripcion').first();await desc.fill('Descripción existente editada');await desc.blur();await f.page.waitForFunction(()=>window.__ajax.length===1);assert.equal(await desc.inputValue(),'Descripción existente editada');assert.equal(await f.page.evaluate(()=>window.__ajax[0].data.descripcion),'Descripción existente editada');assert.equal(await f.page.locator('#nc-header-form [name=total]').inputValue(),'116.00');assert.deepEqual(await f.page.evaluate(()=>window.__alerts),[]);
  });
  await test(browser,'nc_timbrar_unico_solo_si_ya_esta_permitido',{},async f=>{assert.equal(await f.page.locator('a[href*="accion=timbra_xml"]').count(),1);assert.equal(await f.page.locator('#nc-primary-action a[href*="accion=timbra_xml"]').count(),1);assert.equal(await f.page.locator('a[href*="seccion=fc_factura"]').count(),1);});
  await test(browser,'cp_pago_existente_no_ofrece_captura_duplicada',{section:CP},async f=>{assert.equal(await f.page.locator('#cp-payment-form,[data-cp-open-payment]').count(),0);assert.equal(await f.page.locator('.cp-payment-card').count(),1);assert.equal(await f.page.locator('#total_pagos').inputValue(),'150.75');});
  await test(browser,'cp_sin_pago_conserva_parametros_ocultos_y_modal',{section:CP,variant:'sin_pago'},async f=>{
   const form=f.page.locator('#cp-payment-form');for(const[name,value]of Object.entries({fc_pago_id:'501',seccion_retorno:'fc_complemento_pago',id_retorno:'71'}))assert.equal(await form.locator('[name='+name+']').inputValue(),value);await payment(f);await f.page.locator('#cp-payment-form [name=monto]').fill('90.25');
   const style=await form.locator('.bootstrap-select > button.dropdown-toggle').first().evaluate(e=>({background:getComputedStyle(e).backgroundColor,color:getComputedStyle(e).color,radius:getComputedStyle(e).borderRadius}));assert.equal(style.background,'rgb(255, 255, 255)');assert.equal(style.color,'rgb(48, 34, 70)');assert.equal(style.radius,'10px');
   for(let n=0;n<24;n++){await f.page.keyboard.press('Tab');assert.equal(await f.page.evaluate(()=>document.querySelector('#cp-payment-dialog').contains(document.activeElement)),true);}
   const picker=f.page.locator('#cp-payment-form [name=cat_sat_forma_pago_id]').locator('..');await picker.locator('button.dropdown-toggle').focus();
   await f.page.keyboard.press('Escape');await f.page.waitForFunction(()=>!document.querySelector('#cp-payment-dialog').open);await f.page.waitForFunction(()=>document.activeElement?.matches('[data-cp-open-payment]'));await payment(f);assert.equal(await f.page.locator('#cp-payment-form [name=monto]').inputValue(),'90.25');
   await picker.locator('button.dropdown-toggle').click();await f.page.keyboard.press('Escape');assert.equal(await f.page.locator('#cp-payment-dialog').evaluate(e=>e.open),true);assert.equal(await picker.evaluate(e=>e.classList.contains('open')),false);
   await picker.locator('button.dropdown-toggle').click();const option=picker.locator('.dropdown-menu li a').filter({hasText:'03 Transferencia'}).first();assert.ok(await option.isVisible());await option.click();assert.equal(await f.page.locator('#cp-payment-form [name=cat_sat_forma_pago_id]').inputValue(),'3');
  });
  await test(browser,'cp_sin_pago_captura_deshabilitada_no_se_habilita',{section:CP,variant:'sin_pago_disabled'},async f=>{assert.equal(await f.page.locator('[data-cp-open-payment]:visible').count(),0);assert.equal(await f.page.locator('#cp-payment-form [name=monto]').isDisabled(),true);});
  await test(browser,'cp_registrar_pago_post_sintetico_con_retorno',{section:CP,variant:'sin_pago'},async f=>{
   await payment(f);await f.page.locator('#cp-payment-form [name=monto]').fill('90.25');await Promise.all([f.page.waitForURL('**/index.php?seccion=fc_pago_pago**'),f.page.locator('#cp-payment-form button[type=submit]').click()]);assert.equal(f.posts.length,1);const sent=fields(f.posts[0]);assert.equal(sent.get('monto'),'90.25');assert.equal(sent.get('fc_pago_id'),'501');assert.equal(sent.get('seccion_retorno'),CP);assert.equal(sent.get('id_retorno'),'71');
  });
  await test(browser,'cp_multiples_pagos_y_documentos_no_se_pierden',{section:CP,variant:'multiple'},async f=>{
   assert.equal(await f.page.locator('.cp-payment-card').count(),2);assert.equal(await f.page.locator('.cp-invoice-row').count(),4);assert.equal(await f.page.locator('.cp-related-details tbody tr').count(),2);
   const names=await f.page.locator('#cp-related-form input[name^="monto["]').evaluateAll(nodes=>nodes.map(e=>e.name));assert.deepEqual(names.sort(),['monto[][91][601]','monto[][91][602]','monto[][92][601]','monto[][92][602]'].sort());assert.equal(new Set(await f.page.locator('.cp-invoice-amount').evaluateAll(nodes=>nodes.map(e=>e.id))).size,4);
  });
  await test(browser,'cp_seleccion_solo_modifica_fila_del_pago_correspondiente',{section:CP,variant:'multiple'},async f=>{
   await f.page.locator('.cp-candidate-details').evaluateAll(nodes=>nodes.forEach(e=>e.open=true));const amount=f.page.locator('[name="monto[][91][602]"]');const row=amount.locator('xpath=ancestor::tr');await row.locator('.selecciona').check();assert.equal(await amount.inputValue(),'125.50');assert.equal(await f.page.locator('[name="monto[][91][601]"]').inputValue(),'0');await amount.fill('30.25');await f.page.locator('[name="monto[][92][601]"]').locator('xpath=ancestor::tr').locator('.selecciona').check();assert.equal(await amount.inputValue(),'30.25');assert.equal(await f.page.locator('#total_pagos').inputValue(),'150.75');
  });
  await test(browser,'cp_desmarcar_no_borra_montos_de_otro_pago',{section:CP,variant:'multiple'},async f=>{
   await f.page.locator('.cp-candidate-details').evaluateAll(nodes=>nodes.forEach(e=>e.open=true));const a=f.page.locator('[name="monto[][91][601]"]'),b=f.page.locator('[name="monto[][91][602]"]');await a.fill('15.25');const box=b.locator('xpath=ancestor::tr').locator('.selecciona');await box.check();await box.uncheck();assert.equal(await b.inputValue(),'0');assert.equal(await a.inputValue(),'15.25');
  });
  await test(browser,'cp_guardar_relaciones_preserva_monto_parcial_sin_recalcular',{section:CP,variant:'multiple'},async f=>{
   await f.page.locator('.cp-candidate-details').evaluateAll(nodes=>nodes.forEach(e=>e.open=true));await f.page.locator('[name="monto[][91][602]"]').fill('25.75');assert.equal(await f.page.locator('#total_pagos').inputValue(),'150.75');await Promise.all([f.page.waitForURL('**/index.php?seccion=fc_docto_relacionado**'),f.page.locator('#cp-related-form button[type=submit]').click()]);assert.equal(f.posts.length,1);const sent=fields(f.posts[0]);assert.equal(sent.get('monto[][91][602]'),'25.75');assert.equal(sent.get('monto[][91][601]'),'0');
  });
  await test(browser,'cp_listas_vacias_conservan_pago_sin_inventar_documentos',{section:CP,variant:'vacio'},async f=>{assert.equal(await f.page.locator('.cp-payment-card').count(),1);assert.equal(await f.page.locator('.cp-invoice-row').count(),0);assert.equal(await f.page.locator('input[name^="monto["]').count(),0);assert.match(await f.page.locator('.cp-candidate-details').innerText(),/No hay facturas/);assert.equal(f.posts.length,0);});
 }finally{await browser.close();}
 console.log(JSON.stringify({estado:failures.length?'FAIL_DOCUMENTOS_COMERCIALES_UI':'PASS_DOCUMENTOS_COMERCIALES_UI',casos_ejecutados:cases.length,casos:cases,fallos:failures,solicitudes_externas:external,operaciones_fiscales:financial,posts_sinteticos:syntheticPosts}));if(failures.length||external||financial)process.exitCode=1;
})().catch(e=>{console.error(e);process.exitCode=1;});
