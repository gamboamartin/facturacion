'use strict';
const fs=require('fs');
const assert=require('assert').strict;
const {chromium}=require(process.env.PLAYWRIGHT_MODULE||'/home/em3/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
const entry=JSON.parse(fs.readFileSync(0,'utf8'));
const cases=[], failures=[];
let external=0, financial=0, syntheticPosts=0;
function snapshotScript(){return Array.from(document.querySelector('#form_fc_factura_alta').elements).filter(e=>e.name).map(e=>({name:e.name,value:e.value,disabled:e.disabled,readonly:e.readOnly||false})).sort((a,b)=>a.name.localeCompare(b.name));}
async function fixture(browser,opts={}){
 const context=await browser.newContext({viewport:{width:opts.width||1280,height:900},javaScriptEnabled:opts.js!==false});
 const page=await context.newPage();page.setDefaultTimeout(7000);const errors=[], posts=[];
 page.on('pageerror',e=>errors.push(e.message));
 await context.route('**/*',async route=>{
  const req=route.request(),u=new URL(req.url());
  if(u.origin!=='http://crear.test'){external++;return route.abort();}
  if(u.pathname==='/'){
   let html=entry.pages[opts.custom?'custom':opts.layout?'layout':'normal'].replace(/<script\b([^>]*)>[\s\S]*?<\/script>/gi,(all,attrs)=>/type=["']application\/json["']/i.test(attrs)?all:'');
   html=html.replace('</head>',`<style>${entry.bootstrap_css}\n${entry.selectpicker_css}\nbody{padding:20px;background:#f7f7fa;font-family:Arial,sans-serif}</style></head>`);
   return route.fulfill({contentType:'text/html',body:html});
  }
  if(u.pathname==='/index.php'){
   if(req.method()==='POST'&&u.searchParams.get('accion')==='alta_bd'){
    syntheticPosts++;posts.push({url:req.url(),body:req.postData(),contentType:req.headers()['content-type']});
    return route.fulfill({contentType:'text/html',body:'<!doctype html><html><body>Solicitud sintética capturada. Ninguna factura creada.</body></html>'});
   }
   financial++;return route.abort();
  }
  const path=u.pathname.slice(1);
  if(path in entry.resources)return route.fulfill({contentType:path.endsWith('.css')?'text/css':'text/javascript',body:entry.resources[path]});
  return route.abort();
 });
 await page.goto('http://crear.test/');
 if(opts.js===false)return{page,context,errors,posts};
 const before=await page.evaluate(snapshotScript);
 await page.addScriptTag({content:entry.jquery});await page.addScriptTag({content:entry.bootstrap_js});await page.addScriptTag({content:entry.selectpicker});
 await page.evaluate(()=>{
  $('.selectpicker').selectpicker();window.__alerts=[];window.alert=m=>window.__alerts.push(String(m));window.__ajax=[];
  window.get_url=(entity,action)=>'/ajax-ficticio?seccion='+entity+'&accion='+action;
  $.ajax=options=>{
   window.__ajax.push({url:options.url,data:options.data});const currency=String(options.data.filtros['cat_sat_moneda.id']);
   queueMicrotask(()=>{
    options.success({registros:[{cat_sat_moneda_codigo:currency==='2'?'USD':'MXN',com_tipo_cambio_monto:currency==='2'?'18.50':'1.00',com_tipo_cambio_id:currency==='2'?'82':'81'}]});
    if(options.complete)options.complete({},'success');$(document).trigger('ajaxComplete');
   });
  };
 });
 if(opts.initialPaymentInvalid)await page.evaluate(()=>{ $('#cat_sat_metodo_pago_id').val('2').selectpicker('refresh');$('#cat_sat_forma_pago_id').val('1').selectpicker('refresh'); });
 await page.addScriptTag({content:entry.base_js});
 await page.addScriptTag({content:entry.native_script.replace(/^\s*<script>/,'').replace(/<\/script>\s*$/,'')});
 await page.addScriptTag({content:entry.resources['js/fc_factura/informacion-global.js']});
 await page.addScriptTag({content:entry.resources['js/fc_factura/crear.js']});
 if(!opts.custom)await page.waitForFunction(()=>!!document.querySelector('#fc-create-comprobante'));
 assert.deepEqual(errors,[],'InicioJS');
 return{page,context,errors,posts,before};
}
async function test(browser,name,opts,body){let f;try{f=await fixture(browser,opts);await body(f);assert.deepEqual(f.errors,[],name);cases.push(name);}catch(e){failures.push({caso:name,error:e.message});}finally{if(f)await f.context.close();}}
async function select(f,id,value){await f.page.selectOption('#'+id,value,{force:true});}
async function open(f,id){if(!await f.page.locator('#'+id).evaluate(e=>e.open))await f.page.locator('#'+id+' > summary').click();}
(async()=>{
 const launch={headless:true};if(process.env.CHROME_BIN)launch.executablePath=process.env.CHROME_BIN;else if(!fs.existsSync(chromium.executablePath())&&fs.existsSync('/opt/google/chrome/chrome'))launch.executablePath='/opt/google/chrome/chrome';
 const browser=await chromium.launch(launch);
 try{
  await test(browser,'sin_javascript_campos_y_submit_disponibles',{js:false},async f=>{
   assert.ok(await f.page.locator('#form_fc_factura_alta').isVisible());
   for(const key of ['fc_csd_id','com_sucursal_id','fecha','cat_sat_metodo_pago_id','cat_sat_uso_cfdi_id'])assert.ok(await f.page.locator('#'+key).isVisible());
   assert.ok(await f.page.locator('#fc-create-submit-button').isVisible());assert.equal(await f.page.locator('form').count(),1);
  });
  await test(browser,'campos_nativos_identicos_y_unicos',{},async f=>{
   const after=await f.page.evaluate(snapshotScript);assert.deepEqual(after,f.before);
   const names=after.map(e=>e.name);assert.equal(names.length,19);assert.equal(new Set(names).size,names.length);
   const duplicate=await f.page.evaluate(()=>{const ids=Array.from(document.querySelectorAll('[id]')).map(e=>e.id);return ids.filter((v,i)=>ids.indexOf(v)!==i);});assert.deepEqual(duplicate,[]);
   assert.equal(await f.page.locator('#fc-create-submit-button').count(),1);assert.equal(await f.page.locator('#fc-create-submit #fc-create-submit-button').count(),1);
  });
  await test(browser,'resumen_y_pasos_sin_folio_o_total_inventado',{},async f=>{
   assert.match(await f.page.locator('#fc-create-summary-client').innerText(),/Cliente empresarial QA/);
   assert.match(await f.page.locator('#fc-create-summary-issuer').innerText(),/Empresa QA/);
   assert.match(await f.page.locator('#fc-create-summary-payment').innerText(),/PUE.*Transferencia/);
   assert.equal(await f.page.locator('#fc-create-comprobante').evaluate(e=>e.open),false);assert.equal(await f.page.locator('#fc-create-pago').evaluate(e=>e.open),false);
   assert.match(await f.page.locator('#fc-create-submit-button').innerText(),/Crear y agregar conceptos/);
   assert.equal(await f.page.locator('#fc-create-summary-total,#fc-create-summary-folio').count(),0);
  });
  await test(browser,'cliente_precarga_pago_moneda_uso_y_tipo_cambio',{},async f=>{
   await select(f,'com_sucursal_id','23');await f.page.waitForFunction(()=>document.querySelector('#com_tipo_cambio_id').value==='82');
   for(const[id,value]of Object.entries({cat_sat_metodo_pago_id:'1',cat_sat_forma_pago_id:'3',cat_sat_moneda_id:'2',cat_sat_uso_cfdi_id:'101'}))assert.equal(await f.page.locator('#'+id).inputValue(),value);
   assert.equal((await f.page.evaluate(()=>window.__ajax)).length,1);
   const exchangeDebug=await f.page.evaluate(()=>({html:document.querySelector('#com_tipo_cambio_id').outerHTML,index:document.querySelector('#com_tipo_cambio_id').selectedIndex,selected:$('#com_tipo_cambio_id').find('option:selected').length}));
   assert.equal(await f.page.locator('#com_tipo_cambio_id option:checked').textContent(),'USD 18.50',JSON.stringify(exchangeDebug));
  });
  await test(browser,'serie_autollenada_desde_csd',{},async f=>{
   await select(f,'fc_csd_id','32');assert.equal(await f.page.locator('#serie').inputValue(),'B');
   await f.page.waitForFunction(()=>document.querySelector('#fc-create-summary-issuer').textContent.includes('Otra empresa'));
  });
  await test(browser,'publico_general_muestra_periodo_obligatorio',{},async f=>{
   await select(f,'com_sucursal_id','22');assert.ok(await f.page.locator('#fc-global-information').isVisible());
   for(const id of ['global_periodicidad','global_meses','global_anio'])assert.equal(await f.page.locator('#'+id).getAttribute('required'),'');
   assert.equal(await f.page.locator('#cat_sat_metodo_pago_id').inputValue(),'2');assert.equal(await f.page.locator('#cat_sat_forma_pago_id').inputValue(),'99');
  });
  await test(browser,'cambiar_receptor_limpia_periodo_y_obligatoriedad',{},async f=>{
   await select(f,'com_sucursal_id','22');await select(f,'global_periodicidad','04');await select(f,'global_meses','11');await f.page.locator('#global_anio').fill(String(new Date().getFullYear()));
   await select(f,'com_sucursal_id','21');assert.equal(await f.page.locator('#fc-global-information').isVisible(),false);
   for(const id of ['global_periodicidad','global_meses','global_anio']){assert.equal(await f.page.locator('#'+id).inputValue(),'');assert.equal(await f.page.locator('#'+id).getAttribute('required'),null);}
  });
  await test(browser,'egreso_no_exige_informacion_global',{},async f=>{
   await select(f,'com_sucursal_id','22');await open(f,'fc-create-comprobante');await select(f,'cat_sat_tipo_de_comprobante_id','2');
   assert.equal(await f.page.locator('#fc-global-information').isVisible(),false);assert.equal(await f.page.locator('#global_anio').getAttribute('required'),null);
  });
  await test(browser,'fecha_invalida_abre_datos_y_permite_corregir',{},async f=>{
   await open(f,'fc-create-comprobante');await f.page.locator('#fecha').fill('');await f.page.locator('#fc-create-comprobante > summary').click();
   await f.page.locator('#fc-create-submit-button').click();
   await f.page.waitForFunction(()=>document.querySelector('#fc-create-comprobante').open);
   assert.ok(await f.page.locator('#fecha').isVisible());assert.equal(await f.page.locator('#fecha').evaluate(e=>e===document.activeElement),true);assert.equal(f.posts.length,0);
  });
  await test(browser,'solo_lectura_y_valores_iniciales_conservados',{},async f=>{
   for(const id of ['serie','folio']){assert.equal(await f.page.locator('#'+id).evaluate(e=>e.readOnly),true);assert.equal(await f.page.locator('#'+id).isDisabled(),false);}
   assert.equal(await f.page.locator('#serie').inputValue(),'A');assert.equal(await f.page.locator('#folio').inputValue(),'A-000001');assert.equal(await f.page.locator('#com_tipo_cambio_id').inputValue(),'81');
  });
  await test(browser,'layout_condicional_conserva_su_selector',{layout:true},async f=>{
   assert.equal(await f.page.locator('#aplica_relacion').inputValue(),'1');assert.equal(await f.page.locator('#com_tipo_producto_id').inputValue(),'7');
   assert.equal((await f.page.evaluate(snapshotScript)).length,20);assert.deepEqual(await f.page.evaluate(snapshotScript),f.before);
  });
  await test(browser,'sin_layout_no_inventa_selector',{},async f=>{assert.equal(await f.page.locator('#aplica_relacion,#com_tipo_producto_id').count(),0);});
  await test(browser,'plantilla_cancelada_conserva_flujo_nativo',{},async f=>{
   await open(f,'fc-create-template');let prompt=0;f.page.on('dialog',async d=>{prompt++;await d.dismiss();});
   await select(f,'plantilla','71');assert.equal(prompt,1);assert.equal(await f.page.locator('#plantilla').inputValue(),'-1');assert.equal(f.page.url(),'http://crear.test/');assert.equal(f.posts.length,0);
  });
  await test(browser,'inclusion_personalizada_conservada',{custom:true},async f=>{
   assert.equal(await f.page.locator('#custom_field').inputValue(),'Particularidad conservada');assert.ok(await f.page.locator('#custom-submit').isVisible());
   assert.equal(await f.page.locator('#fc-create-comprobante,#fc-create-pago,#fc-create-submit-button').count(),0);assert.equal(await f.page.locator('.fc-create-review').isVisible(),false);assert.deepEqual(await f.page.evaluate(snapshotScript),f.before);
  });
  await test(browser,'resumen_sigue_eventos_jquery',{},async f=>{
   await f.page.evaluate(()=>$('#fecha').val('2026-12-15').trigger('change'));
   await f.page.waitForFunction(()=>document.querySelector('#fc-create-summary-date').textContent.includes('2026-12-15'));
  });
  await test(browser,'pue_preseleccionado_acepta_forma_valida',{},async f=>{
   await open(f,'fc-create-pago');await select(f,'cat_sat_forma_pago_id','1');assert.equal(await f.page.locator('#cat_sat_forma_pago_id').inputValue(),'1');assert.equal(await f.page.locator('#myModal').isVisible(),false);
  });
  await test(browser,'ppd_cliente_forma99_sin_cache_anterior',{},async f=>{
   await select(f,'com_sucursal_id','22');await open(f,'fc-create-pago');await select(f,'cat_sat_forma_pago_id','99');
   assert.equal(await f.page.locator('#cat_sat_forma_pago_id').inputValue(),'99');assert.equal(await f.page.locator('#cat_sat_metodo_pago_id').inputValue(),'2');assert.equal(await f.page.locator('#myModal').isVisible(),false);
  });
  await test(browser,'ppd_forma01_invalida_limpia_solo_forma',{},async f=>{
   await select(f,'com_sucursal_id','22');await open(f,'fc-create-pago');await select(f,'cat_sat_forma_pago_id','1');
   const paymentDebug=await f.page.evaluate(()=>({method:$('#cat_sat_metodo_pago_id').val(),forma:$('#cat_sat_forma_pago_id').val(),selected:$('#cat_sat_forma_pago_id').find('option:selected').attr('data-cat_sat_forma_pago_codigo'),valid:forma_pago_seleccionada_valida(),html:document.querySelector('#cat_sat_forma_pago_id').outerHTML}));
   assert.equal(await f.page.locator('#cat_sat_forma_pago_id').inputValue(),'-1',JSON.stringify(paymentDebug));
   assert.equal(await f.page.locator('#cat_sat_metodo_pago_id').inputValue(),'2');await f.page.waitForFunction(()=>$('#myModal').hasClass('in'));assert.ok(await f.page.locator('#myModal').isVisible());
  });
  await test(browser,'pago_incompatible_inicial_vuelve_al_selector',{initialPaymentInvalid:true},async f=>{
   await f.page.waitForFunction(()=>$('#myModal').hasClass('in'));assert.ok(await f.page.locator('#myModal').isVisible());
   await f.page.locator('#myModal').getByRole('button',{name:'Revisar pago',exact:true}).click();
   await f.page.waitForFunction(()=>!$('#myModal').hasClass('in'));
   await f.page.waitForFunction(()=>{const forma=document.querySelector('#cat_sat_forma_pago_id');return forma.closest('.bootstrap-select').querySelector('.dropdown-toggle')===document.activeElement;});
   assert.equal(await f.page.locator('#fc-create-pago').evaluate(e=>e.open),true);assert.equal(f.posts.length,0);
  });
  await test(browser,'selector_obligatorio_placeholder_no_envia_y_abre_pago',{},async f=>{
   await open(f,'fc-create-pago');await select(f,'cat_sat_uso_cfdi_id','-1');await f.page.locator('#fc-create-pago > summary').click();
   await f.page.locator('#fc-create-submit-button').click();
   assert.equal(f.posts.length,0);assert.equal(await f.page.locator('#fc-create-pago').evaluate(e=>e.open),true);
   assert.equal(await f.page.locator('#cat_sat_uso_cfdi_id').evaluate(e=>e.validity.valid),false);
  });
  await test(browser,'solo_post_explicito_alta_multipart',{},async f=>{
   assert.equal(f.posts.length,0);await Promise.all([f.page.waitForURL('**/index.php?**'),f.page.locator('#fc-create-submit-button').click()]);
   assert.equal(f.posts.length,1);assert.match(f.posts[0].contentType,/multipart\/form-data/);assert.match(f.posts[0].url,/accion=alta_bd/);
   for(const key of ['fc_csd_id','com_sucursal_id','serie','fecha','cat_sat_metodo_pago_id','cat_sat_forma_pago_id','cat_sat_moneda_id','com_tipo_cambio_id','cat_sat_uso_cfdi_id'])assert.ok(f.posts[0].body.includes('name="'+key+'"'),key);
  });
  await test(browser,'teclado_abre_y_cierra_desplegable',{},async f=>{
   const summary=f.page.locator('#fc-create-comprobante > summary');await summary.focus();await f.page.keyboard.press('Enter');assert.equal(await f.page.locator('#fc-create-comprobante').evaluate(e=>e.open),true);
   await summary.focus();await f.page.keyboard.press('Enter');assert.equal(await f.page.locator('#fc-create-comprobante').evaluate(e=>e.open),false);
  });
  for(const width of [1280,390])await test(browser,'distribucion_'+width,{width},async f=>{
   assert.ok(await f.page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+2));assert.ok(await f.page.locator('#fc-create-submit-button').isVisible());
   if(process.env.QA_SCREENSHOTS){fs.mkdirSync(process.env.QA_SCREENSHOTS,{recursive:true});await f.page.screenshot({path:`${process.env.QA_SCREENSHOTS}/crear-${width}.png`,fullPage:true});}
   await open(f,'fc-create-pago');assert.ok(await f.page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+2));
  });
 }finally{await browser.close();}
 console.log(JSON.stringify({estado:failures.length?'FAIL_CREAR_FACTURA_UI':'PASS_CREAR_FACTURA_UI',casos_ejecutados:cases.length,casos:cases,fallos:failures,solicitudes_externas:external,operaciones_fiscales:financial,posts_sinteticos:syntheticPosts}));
 if(failures.length||external||financial)process.exitCode=1;
})().catch(e=>{console.error(e);process.exitCode=1;});
