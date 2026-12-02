'use strict';
const fs=require('fs');const assert=require('assert').strict;
const {chromium}=require(process.env.PLAYWRIGHT_MODULE||'/home/em3/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
const entry=JSON.parse(fs.readFileSync(0,'utf8'));const cases=[],failures=[];let external=0,realOperations=0,syntheticPosts=0;
const sections=['fc_factura','fc_nota_credito','fc_complemento_pago'];
function contract(){
 const forms=Array.from(document.forms).map(form=>({action:form.getAttribute('action'),method:form.method,enctype:form.enctype,fields:Array.from(form.elements).filter(e=>e.name).map(e=>({name:e.name,value:e.value,type:e.type,disabled:/^(submit|button)$/.test(e.type)?null:e.disabled,readonly:e.readOnly||false,checked:/^(checkbox|radio)$/.test(e.type)?e.checked:null,accept:e.getAttribute('accept')})).sort((a,b)=>JSON.stringify(a).localeCompare(JSON.stringify(b)))}));
 const section=new URL(location.href).searchParams.get('seccion');const returns=[];const actions=[];
 document.querySelectorAll('a[href]').forEach(a=>{const raw=a.getAttribute('href');if(!raw||raw.startsWith('#'))return;const u=new URL(raw,location.href);if(u.searchParams.get('accion')==='modifica'&&u.searchParams.get('seccion')===section&&u.searchParams.get('registro_id')==='71'){returns.push({href:raw,target:a.getAttribute('target'),rel:a.getAttribute('rel')});}else actions.push(a.outerHTML);});
 const calls=JSON.parse(document.querySelector('#qa-candidate-calls').textContent).sort((a,b)=>JSON.stringify(a).localeCompare(JSON.stringify(b)));
 return{forms,returns:Array.from(new Set(returns.map(x=>JSON.stringify(x)))).sort(),actions:actions.sort(),calls};
}
async function fixture(browser,opts={}){
 const section=opts.section||'fc_factura',action=opts.action||'relaciones',variant=opts.variant||'normal',source=opts.source||'actual';
 const context=await browser.newContext({viewport:{width:opts.width||1280,height:900},javaScriptEnabled:opts.js!==false});const page=await context.newPage();page.setDefaultTimeout(7000);const errors=[],posts=[];page.on('pageerror',e=>errors.push(e.message));
 await context.route('**/*',async route=>{
  const req=route.request(),u=new URL(req.url());if(u.origin!=='http://relaciones.test'){external++;return route.abort();}
  if(u.pathname==='/index.php'&&req.method()==='GET'&&u.searchParams.get('accion')===action){
   let html=entry.pages[[section,action,variant,source].join(':')].replace(/<script\b([^>]*)>[\s\S]*?<\/script>/gi,(all,attrs)=>/type=["']application\/json["']/i.test(attrs)?all:'');
   html=html.replace('</head>',`<style>${entry.bootstrap_css}\n${entry.selectpicker_css}\n${entry.overrides_css}\n${entry.icons_css}\nbody{padding:20px;background:#f7f7fa;font-family:Arial,sans-serif}</style></head>`);return route.fulfill({contentType:'text/html',body:html});
  }
  if(u.pathname==='/index.php'&&req.method()==='POST'&&['alta_bd','adjunta_bd'].includes(u.searchParams.get('accion'))){syntheticPosts++;posts.push({url:req.url(),body:req.postData(),contentType:req.headers()['content-type']});return route.fulfill({contentType:'text/html',body:'Solicitud sintética interceptada; no se guardaron relaciones, correos ni archivos.'});}
  if(u.pathname==='/index.php'){realOperations++;return route.abort();}
  const font=u.pathname.split('/').pop();if(font in entry.fonts)return route.fulfill({contentType:font.endsWith('woff2')?'font/woff2':'font/woff',body:Buffer.from(entry.fonts[font],'base64')});
  const path=u.pathname.slice(1);if(path in entry.resources)return route.fulfill({contentType:path.endsWith('.css')?'text/css':'text/javascript',body:entry.resources[path]});return route.abort();
 });
 await page.goto('http://relaciones.test/index.php?seccion='+section+'&accion='+action+'&registro_id=71&session_id=QA&adm_menu_id=44');
 if(opts.js!==false){
  await page.addScriptTag({content:entry.jquery});await page.addScriptTag({content:entry.bootstrap_js});await page.addScriptTag({content:entry.selectpicker});await page.evaluate(()=>$('.selectpicker').selectpicker());
  if(action==='relaciones'&&section==='fc_nota_credito')await page.addScriptTag({content:entry.native_nc});
  if(action==='relaciones'&&source==='actual')await page.addScriptTag({content:entry.resources['js/documentos/relaciones.js']});
 }
 assert.deepEqual(errors,[],'InicioJS');return{page,context,errors,posts,section,action};
}
async function test(browser,name,opts,body){let f;try{f=await fixture(browser,opts);await body(f);assert.deepEqual(f.errors,[],name);cases.push(name);}catch(e){failures.push({caso:name,error:e.message});}finally{if(f)await f.context.close();}}
async function compareBaseline(browser,f,opts={}){const b=await fixture(browser,{section:f.section,action:f.action,...opts,source:'baseline',js:false});try{assert.deepEqual(await f.page.evaluate(contract),await b.page.evaluate(contract));}finally{await b.context.close();}}
const checkbox=(f,id=91,origin='fc_factura',rel=501)=>f.page.locator(`[name="fc_facturas_id[${id}][${origin}_id]"][value="${rel}"]`);
const amount=(f,id=91,rel=501)=>f.page.locator(`[name="fc_facturas_id_monto[${id}][fc_relacion_id][${rel}]"]`);
function posted(post){if(post.contentType.includes('application/x-www-form-urlencoded'))return new URLSearchParams(post.body);const out=new URLSearchParams();for(const m of post.body.matchAll(/name="([^"]+)"\r\n\r\n([\s\S]*?)\r\n--/g))out.append(m[1],m[2]);return out;}
(async()=>{
 const launch={headless:true};if(process.env.CHROME_BIN)launch.executablePath=process.env.CHROME_BIN;else if(!fs.existsSync(chromium.executablePath())&&fs.existsSync('/opt/google/chrome/chrome'))launch.executablePath='/opt/google/chrome/chrome';const browser=await chromium.launch(launch);
 try{
  for(const section of sections){
   const p=section.replace('fc_','');const id=section==='fc_complemento_pago'?94:91,origin=section==='fc_complemento_pago'?'fc_complemento_pago':'fc_factura';
   await test(browser,p+'_contratos_exactos_baseline_eb90730',{section},async f=>{await compareBaseline(browser,f);assert.equal(await f.page.locator('form form').count(),0);});
   await test(browser,p+'_disponibles_y_guardados_separados_con_columnas_correctas',{section},async f=>{
    assert.equal(await f.page.locator('[data-doc-rel-available]').count(),2);assert.equal(await f.page.locator('[data-doc-rel-linked]').count(),2);
    assert.equal(await f.page.locator('[data-doc-rel-linked] input').count(),0);
    assert.equal(await f.page.locator('[data-doc-rel-available] a').filter({hasText:'Quitar vínculo'}).count(),0);
    assert.equal(await f.page.locator('[data-doc-rel-linked] input[name^="fc_facturas_id["]').count(),0);
    const tables=await f.page.locator('.doc-rel-linked-table').evaluateAll(nodes=>nodes.map(t=>({headers:Array.from(t.tHead.rows[0].cells).map(c=>c.textContent.trim()),rows:Array.from(t.tBodies[0].rows).map(r=>r.cells.length)})));
    const expected=section==='fc_nota_credito'?8:section==='fc_complemento_pago'?6:7;
    assert.equal(tables.length,2);for(const table of tables){assert.equal(table.headers.length,expected);assert.ok(table.rows.length>0);assert.ok(table.rows.every(n=>n===expected));assert.ok(!table.headers.some(h=>/saldo|monto|selecci/i.test(h)));assert.equal(table.headers.at(-1),'Acciones');}
    assert.equal(await f.page.locator('[data-doc-rel-available] input[name^="fc_facturas_id["]').count(),await f.page.locator('input[name^="fc_facturas_id["]').count());
    const empty=await fixture(browser,{section,variant:'vacio'});try{assert.equal(await empty.page.locator('[data-doc-rel-available] .doc-rel-state-empty').count(),2);assert.equal(await empty.page.locator('[data-doc-rel-linked] .doc-rel-state-empty').count(),2);}finally{await empty.context.close();}
   });
   await test(browser,p+'_sin_js_campos_tipo_accesibles',{section,js:false},async f=>{assert.ok(await f.page.locator('#cat_sat_tipo_relacion_id').isVisible());assert.ok(await f.page.locator('form').first().isVisible());assert.equal(await f.page.locator('form').count(),2);});
   await test(browser,p+'_tipo_menos_uno_no_envia_y_picker_teclado',{section},async f=>{
    const wrapper=f.page.locator('#cat_sat_tipo_relacion_id').locator('..');await wrapper.locator('button.dropdown-toggle').click();const option=wrapper.locator('.dropdown-menu li a').filter({hasText:'01 Nota de crédito'}).first();assert.ok(await option.isVisible());await option.click();assert.equal(await f.page.locator('#cat_sat_tipo_relacion_id').inputValue(),'1');
    await f.page.selectOption('#cat_sat_tipo_relacion_id','-1',{force:true});await f.page.locator('#doc-rel-type-form button[type=submit]').click();assert.equal(f.posts.length,0);assert.equal(await f.page.locator('#cat_sat_tipo_relacion_id').evaluate(e=>e.validity.valid),false);
   });
   await test(browser,p+'_tipo_post_preserva_campos_y_endpoint',{section},async f=>{
    await Promise.all([f.page.waitForURL('**/index.php?**accion=alta_bd**'),f.page.locator('#doc-rel-type-form button[type=submit]').click()]);assert.equal(f.posts.length,1);const data=posted(f.posts[0]);assert.equal(data.get('cat_sat_tipo_relacion_id'),'4');assert.equal(data.get('btn_action_next'),'Asigna Tipo Relacion');if(section==='fc_factura')assert.equal(data.get('fixture_contexto_opaco'),'QA-71');
   });
   await test(browser,p+'_seleccion_post_conserva_nombre_y_relacion',{section},async f=>{
    await checkbox(f,id,origin).check();await f.page.waitForFunction(()=>!document.querySelector('#doc-rel-select-form button[type=submit]').disabled);await Promise.all([f.page.waitForURL('**/index.php?**accion=alta_bd**'),f.page.locator('#doc-rel-select-form button[type=submit]').click()]);assert.equal(f.posts.length,1);assert.equal(posted(f.posts[0]).get(`fc_facturas_id[${id}][${origin}_id]`),'501');assert.equal(posted(f.posts[0]).get('btn_action_next'),'Asigna Tipo Relacion');
   });
   await test(browser,p+'_sin_candidatos_y_sin_relaciones_no_envia',{section,variant:'vacio'},async f=>{
    await compareBaseline(browser,f,{variant:'vacio'});assert.equal(await f.page.locator('[name^="fc_facturas_id["]').count(),0);await f.page.evaluate(()=>document.querySelector('#doc-rel-select-form').requestSubmit());assert.equal(f.posts.length,0);assert.equal(await f.page.locator('#doc-rel-select-form button[type=submit]').isDisabled(),true);
    const no=await fixture(browser,{section,variant:'sin_relaciones'});try{await compareBaseline(browser,no,{variant:'sin_relaciones'});assert.equal(await no.page.locator('[data-doc-rel-group]').count(),0);assert.equal(await no.page.locator('#doc-rel-select-form button[type=submit]').isDisabled(),true);}finally{await no.context.close();}
   });
   await test(browser,p+'_disabled_y_readonly_no_se_habilitan',{section,variant:'disabled'},async f=>{await compareBaseline(browser,f,{variant:'disabled'});assert.equal(await f.page.locator('#cat_sat_tipo_relacion_id').isDisabled(),true);assert.equal(await checkbox(f,id,origin).isDisabled(),true);assert.equal(await f.page.locator('#doc-rel-select-form button[type=submit]').isDisabled(),true);});
   await test(browser,p+'_busqueda_no_oculta_seleccion_ni_vinculos',{section},async f=>{
    const selected=checkbox(f,id,origin);await selected.check();await f.page.locator('#doc-rel-search').fill('NO-EXISTE-QA');assert.ok(await selected.isVisible());assert.ok(await f.page.locator('a').filter({hasText:'Quitar vínculo'}).first().isVisible());assert.equal(await f.page.locator('input[name^="fc_facturas_id["]:checked').count(),1);await f.page.locator('#doc-rel-search').press('Enter');assert.equal(f.posts.length,0);
   });
   await test(browser,p+'_duplicidad_no_desmarca_y_bloquea_envio',{section},async f=>{
    const a=checkbox(f,id,origin,501),b=checkbox(f,id,origin,502);await a.check();await b.check();await f.page.waitForFunction(()=>document.querySelector('#doc-rel-select-form button[type=submit]').disabled);await f.page.evaluate(()=>document.querySelector('#doc-rel-select-form').requestSubmit());assert.equal(f.posts.length,0);assert.equal(await a.isChecked(),true);assert.equal(await b.isChecked(),true);assert.ok(await f.page.locator('#doc-rel-selection-status').isVisible());
   });
   await test(browser,p+'_distribucion_390_y_1280_sin_desborde',{section,width:390},async f=>{
    assert.ok(await f.page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+2));if(process.env.QA_SCREENSHOTS){fs.mkdirSync(process.env.QA_SCREENSHOTS,{recursive:true});await f.page.screenshot({path:`${process.env.QA_SCREENSHOTS}/${p}-390.png`,fullPage:true});}
    await f.page.setViewportSize({width:1280,height:900});assert.ok(await f.page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+2));if(process.env.QA_SCREENSHOTS)await f.page.screenshot({path:`${process.env.QA_SCREENSHOTS}/${p}-1280.png`,fullPage:true});
   });
  }
  await test(browser,'nc_origenes_y_alias_dinamicos_preservados',{section:'fc_nota_credito'},async f=>{const data=await f.page.evaluate(contract);const keys=new Set(data.calls.map(c=>c.keys[2]));assert.deepEqual(Array.from(keys).sort(),['fc_factura_folio','fc_nota_credito_folio','fc_uuid_folio']);assert.equal(await f.page.locator('input[name^="fc_facturas_id["]').count(),6);});
  await test(browser,'nc_saldo_y_monto_manual_igual_a_comportamiento_nativo',{section:'fc_nota_credito'},async f=>{
   const b=await fixture(browser,{section:'fc_nota_credito',source:'baseline'});try{for(const target of [f,b]){await target.page.locator('#aplica_saldo').check();await checkbox(target).check();assert.equal(await target.page.locator('[name=aplica_saldo]').inputValue(),'activo');await amount(target).fill('25.75');await amount(target).blur();}assert.equal(await amount(f).inputValue(),await amount(b).inputValue());assert.equal(await checkbox(f).isChecked(),await checkbox(b).isChecked());assert.equal(await amount(f,91,502).inputValue(),'');}finally{await b.context.close();}
  });
  await test(browser,'nc_sin_monto_no_inventa_importes',{section:'fc_nota_credito',variant:'sin_monto'},async f=>{await compareBaseline(browser,f,{variant:'sin_monto'});assert.equal(await f.page.locator('.inp_monto').count(),0);});
  await test(browser,'factura_monto_opcional_editable_sin_recalculo',{variant:'monto'},async f=>{await compareBaseline(browser,f,{variant:'monto'});await checkbox(f).check();await amount(f).fill('37.25');assert.equal(await amount(f).inputValue(),'37.25');assert.equal(await f.page.locator('#total').inputValue(),'116.00');});
  await test(browser,'cp_solo_complementos_sin_candidatos_factura', {section:'fc_complemento_pago'},async f=>{const names=await f.page.locator('input[name^="fc_facturas_id["]').evaluateAll(nodes=>nodes.map(e=>e.name));assert.ok(names.every(n=>n.includes('[fc_complemento_pago_id]')));assert.equal(await f.page.locator('.inp_monto').count(),0);assert.deepEqual((await f.page.evaluate(contract)).calls,[]);});
  await test(browser,'nc_colision_mismo_id_distinto_origen_requiere_operaciones_separadas',{section:'fc_nota_credito',variant:'colision'},async f=>{
   const a=checkbox(f,7,'fc_factura'),b=checkbox(f,7,'fc_nota_credito');await a.check();await b.check();await f.page.evaluate(()=>document.querySelector('#doc-rel-select-form').requestSubmit());assert.equal(f.posts.length,0);assert.equal(await a.isChecked(),true);assert.equal(await b.isChecked(),true);assert.equal(await f.page.locator('#doc-rel-select-form button[type=submit]').isDisabled(),true);assert.match(await f.page.locator('#doc-rel-selection-status').innerText(),/operaciones separadas/i);
  });
  for(const section of sections)for(const action of ['correo','adjunta']){
   await test(browser,section+'_'+action+'_contrato_nojs_vacios_y_texto_seguro',{section,action,js:false},async f=>{
    await compareBaseline(browser,f);const form=f.page.locator('form').first();assert.ok(await form.isVisible());assert.equal(await form.locator('[name=row_id]').inputValue(),'71');assert.equal(await form.locator('[name=seccion_retorno]').inputValue(),section);assert.equal(await form.locator('[name=id_retorno]').inputValue(),'71');
    assert.equal(await f.page.locator('.widget-mylistings tbody tr').count(),2);if(action==='correo'){assert.match(await f.page.locator('thead').innerText(),/Correo.*Estado/s);assert.equal(await f.page.locator('a').filter({hasText:'Activo'}).count(),2);}else{assert.equal(await form.getAttribute('enctype'),'multipart/form-data');assert.match(await f.page.locator('thead').innerText(),/Documento.*Descargar archivo/s);}
    const empty=await fixture(browser,{section,action,variant:'vacio',js:false});try{await compareBaseline(browser,empty,{variant:'vacio'});assert.equal(await empty.page.locator('.widget-mylistings tbody tr').count(),0);assert.ok(await empty.page.locator('.fc-task-empty').isVisible());}finally{await empty.context.close();}
    const literal=await fixture(browser,{section,action,variant:'literal',js:false});try{assert.equal(await literal.page.locator('img').count(),0);assert.match(await literal.page.locator('.widget-mylistings').innerText(),/<img src=x/);}finally{await literal.context.close();}
   });
  }
 }finally{await browser.close();}
 console.log(JSON.stringify({estado:failures.length?'FAIL_RELACIONES_DOCUMENTOS_UI':'PASS_RELACIONES_DOCUMENTOS_UI',casos_ejecutados:cases.length,casos:cases,fallos:failures,solicitudes_externas:external,operaciones_reales:realOperations,posts_sinteticos:syntheticPosts,baseline_commit:entry.baseline_commit}));if(failures.length||external||realOperations)process.exitCode=1;
})().catch(e=>{console.error(e);process.exitCode=1;});
