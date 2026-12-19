'use strict';
const fs=require('fs');
const assert=require('assert').strict;
const {chromium}=require(process.env.PLAYWRIGHT_MODULE||'/home/em3/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
const input=JSON.parse(fs.readFileSync(0,'utf8'));
const cases=[], failures=[];
let external=0,financial=0,syntheticDownloads=0;
const esc=value=>String(value).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const actionTitles={modifica:'Modificar factura',descargar_por_separado:'Descargar por separado (XML y PDF)',descarga_archivos:'Descargar ZIP',genera_pdf:'Descargar PDF',descarga_xml:'Descargar XML',asigna_relacion:'Asignar relación',agrega_correo:'Agregar correos',envia_correo:'Enviar por correo',adjunta_docs:'Adjuntar documentos',cancela:'Cancelar factura',timbra_xml:'Timbrar factura',elimina_bd:'Eliminar factura',ver_detalles:'Ver detalles',observaciones:'Revisión <img src=x onerror="window.__inyectado=1"> & "especial"'};
const keys=Object.keys(actionTitles).concat(['unsafe','consulta']);
function row(id){
 const data={fc_factura_id:id,fc_factura_folio:'A-'+String(id).padStart(6,'0'),com_cliente_razon_social:'Cliente QA '+id,com_cliente_rfc:'QA'+String(id).padStart(10,'0'),fc_factura_fecha:'2026-12-02',fc_factura_total:'116.00',fc_factura_pagos:'0',fc_factura_saldo:'116.00',fc_factura_uuid:'SIN UUID',fc_factura_estatus:'ALTA'};
 for(const[key,title]of Object.entries(actionTitles)){
  if((id===2&&key!=='modifica')||id===3)continue;
  const url='index.php?seccion=fc_factura&accion='+key+'&registro_id='+id+'&session_id=QA&adm_menu_id=44';
  data[key]='<a class="btn btn-success'+(key==='cancela'?' disabled':'')+'" title="'+esc(title)+'" href="'+esc(url)+'"'+(key==='genera_pdf'?' target="_blank" rel="noopener noreferrer"':'')+(key==='cancela'?' aria-disabled="true"':'')+'>'+(key==='modifica'?'<img src="https://no-debe-consultarse.invalid/imagen.png" onerror="window.__inyectado=1">':'Acción permitida')+'</a>';
 }
 data.unsafe='<a class="btn btn-danger" title="No ejecutar" href="javascript:window.__inyectado=1">No ejecutar</a>';
 return data;
}
const rows=Array.from({length:24},(_,i)=>row(i+1));
const initialUrl='http://listado.test/index.php?seccion=fc_factura&accion=lista&session_id=QA&adm_menu_id=44';
async function fixture(browser,opts={}){
 const section=opts.section||'fc_factura';
 const sectionRows=rows.map(original=>{const copy={};for(const[key,value]of Object.entries(original))copy[key.replace(/^fc_factura_/,section+'_')]=typeof value==='string'?value.replaceAll('seccion=fc_factura','seccion='+section):value;return copy;});
 if(opts.consulta){
  if(opts.consulta==='solo')for(const key of keys)delete sectionRows[0][key];
  sectionRows[0].consulta='<a href="index.php?seccion='+section+'&amp;accion=consulta&amp;registro_id=1&amp;session_id=QA" aria-label="Consultar datos autorizados" data-origen="servidor">Consultar</a>';
 }
 if(opts.atributos)sectionRows[0].modifica=sectionRows[0].modifica.replace('<a ', '<a data-confirm="Confirmación del servidor" data-origen="servidor" aria-describedby="ayuda-original" referrerpolicy="same-origin" ');
 if(opts.abrirDeshabilitado)sectionRows[0].modifica=sectionRows[0].modifica.replace('<a ', '<a aria-disabled="true" tabindex="-1" ');
 if(opts.prefactura)sectionRows[0].prefactura_consulta='<a href="index.php?seccion=fc_prefactura&amp;accion=consulta&amp;registro_id=901&amp;session_id=QA&amp;adm_menu_id=44">Ver prefactura</a>';
 const context=await browser.newContext({viewport:{width:opts.width||1280,height:900},javaScriptEnabled:opts.js!==false});
 const page=await context.newPage();page.setDefaultTimeout(7000);const errors=[],requests=[],downloads=[];
 page.on('pageerror',e=>errors.push(e.message));
 await context.route('**/*',async route=>{
  const req=route.request(),u=new URL(req.url());
  if(u.origin!=='http://listado.test'){external++;return route.abort();}
  if(u.pathname==='/index.php'&&u.searchParams.get('accion')==='lista'){
   let html=input.pages[section==='fc_factura'?(opts.limited?'limited':'normal'):section].replace(/<script\b[^>]*>[\s\S]*?<\/script>/gi,'');
   html=html.replace('</head>',`<style>${input.bootstrap_css}\n${input.datatable_css}\n${input.overrides_css}\n${input.icons_css}\nbody{padding:20px;background:#f7f7fa;font-family:Arial,sans-serif}</style></head>`);
   return route.fulfill({contentType:'text/html',body:html});
  }
  if(u.pathname==='/index.php'&&u.searchParams.get('accion')==='get_data'){
   requests.push(Object.fromEntries(u.searchParams.entries()));
   if(opts.delay)await new Promise(resolve=>setTimeout(resolve,opts.delay));
   if(opts.accesoRevocado)return route.fulfill({status:403,contentType:'application/json',body:JSON.stringify({error:1,mensaje:'Permiso sintético revocado'})});
   if(opts.invalidMode==='application')return route.fulfill({contentType:'application/json',body:JSON.stringify({error:1,mensaje:'Fallo sintético de aplicación'})});
   if(opts.invalidMode==='nullRow'||opts.invalidMode==='arrayRow')return route.fulfill({contentType:'application/json',body:JSON.stringify({draw:Number(u.searchParams.get('draw')||1),data:opts.invalidMode==='nullRow'?[null]:[[]],recordsTotal:24,recordsFiltered:24})});
   if(opts.invalidMode==='malformedCounts')return route.fulfill({contentType:'application/json',body:JSON.stringify({draw:Number(u.searchParams.get('draw')||1),data:[],recordsTotal:'desconocido',recordsFiltered:'NaN'})});
   if(opts.failure||(opts.failOnce&&requests.length===1))return route.fulfill({status:500,contentType:'application/json',body:JSON.stringify({error:1,mensaje:'Error ficticio de consulta'})});
   const filter=u.searchParams.get('filtros_avanzados[filtro]['+section+'.folio]');
   const search=u.searchParams.get('search[value]')||'';
   let filtered=opts.empty?[]:sectionRows.filter(r=>(!filter||r[section+'_folio'].includes(filter))&&(!search||r[section+'_folio'].includes(search)||r.com_cliente_razon_social.includes(search)));
   const start=Number(u.searchParams.get('start')||0),length=Number(u.searchParams.get('length')||10);
   return route.fulfill({contentType:'application/json',body:JSON.stringify({draw:Number(u.searchParams.get('draw')||1),recordsTotal:24,recordsFiltered:filtered.length,data:filtered.slice(start,start+length)})});
  }
  if(u.pathname==='/index.php'){
   if(opts.allowDownload&&u.searchParams.get('accion')==='genera_pdf'){
    syntheticDownloads++;downloads.push(req.url());return route.fulfill({contentType:'text/html',body:'Descarga ficticia interceptada; ningún documento consultado.'});
   }
   financial++;return route.abort();
  }
  const font=u.pathname.split('/').pop();if(font in input.fonts)return route.fulfill({contentType:font.endsWith('woff2')?'font/woff2':'font/woff',body:Buffer.from(input.fonts[font],'base64')});
  const name=u.pathname.slice(1);
  if(name in input.resources)return route.fulfill({contentType:name.endsWith('.css')?'text/css':'text/javascript',body:input.resources[name]});
  return route.abort();
 });
 await page.goto(initialUrl.replace('seccion=fc_factura','seccion='+section));
 if(opts.js===false)return{page,context,errors,requests,downloads};
 await page.addScriptTag({content:input.jquery});await page.addScriptTag({content:input.datatable});await page.addScriptTag({content:input.base_js});
 await page.addScriptTag({content:input.datatable_native});
 await page.addScriptTag({content:input.resources['js/descargas/acciones_lista.js']});
 await page.addScriptTag({content:input.resources['js/fc_factura/acciones-lista.js']});
 await page.evaluate(({keys,section})=>{
  window.__alerts=[];window.alert=m=>window.__alerts.push(String(m));window.__failureCount=0;window.__failureMessages=[];window.__validXhr=0;$(document).on('xhr.dt.qaCounter',(_event,_settings,json)=>{if(json&&Array.isArray(json.data))window.__validXhr++;});document.addEventListener('fc:list-error',event=>{window.__failureCount++;window.__failureMessages.push(event.detail?.message||'');});
  const columns=[['fc_factura_id','Id'],['fc_factura_folio','Folio'],['com_cliente_razon_social','Cliente'],['com_cliente_rfc','RFC'],['fc_factura_fecha','Fecha'],['fc_factura_total','Total'],['fc_factura_pagos','Pagos'],['fc_factura_saldo','Saldo'],['fc_factura_uuid','UUID'],['fc_factura_estatus','Estatus']].map(([data,title])=>({data:data.replace(/^fc_factura_/,section+'_'),title}));
  columns.push({data:null,title:'Acciones',defaultContent:'',orderable:false,searchable:false});
  datatable('.datatable',columns,[{targets:10,type:'menu',rendered:keys}],{},{});
 },{keys,section});
 if(!opts.failure&&!opts.failOnce&&!opts.accesoRevocado)await page.waitForFunction(()=>$('.datatable').DataTable().rows().count()>0||$('.datatable').DataTable().ajax.json()?.recordsFiltered===0);
 await page.addScriptTag({content:input.resources['js/documentos/filtros-lista.js']});
 await page.addScriptTag({content:input.resources['js/'+section+'/lista.js']});
 if(opts.measureLayout)await page.evaluate(()=>{
  window.__layoutCounts={adjust:0,recalc:0};
  jQuery.fn.dataTable.Api.register('columns.adjust()',function(){window.__layoutCounts.adjust++;return this;});
  jQuery.fn.dataTable.Api.register('responsive.recalc()',function(){window.__layoutCounts.recalc++;return this;});
 });
 await page.addScriptTag({content:input.resources['js/fc_factura/listado.js']});
 assert.deepEqual(errors,[],'Inicio JS');
 return{page,context,errors,requests,downloads,options:opts};
}
async function test(browser,name,opts,body){let f;try{f=await fixture(browser,opts);await body(f);assert.deepEqual(f.errors,[],name);cases.push(name);}catch(e){failures.push({caso:name,error:e.message});}finally{if(f)await f.context.close();}}
async function menu(f,index=0){await f.page.locator('tbody [data-fc-list-actions]').nth(index).click();await f.page.waitForFunction(()=>document.querySelector('#fc-list-actions-dialog').open);}
(async()=>{
 const launch={headless:true};if(process.env.CHROME_BIN)launch.executablePath=process.env.CHROME_BIN;else if(!fs.existsSync(chromium.executablePath())&&fs.existsSync('/opt/google/chrome/chrome'))launch.executablePath='/opt/google/chrome/chrome';
 const browser=await chromium.launch(launch);
 try{
  await test(browser,'vista_real_campos_filtro_y_kpi',{},async f=>{
   assert.equal(await f.page.evaluate(()=>window.__validXhr),1);
   assert.equal(await f.page.locator('.iv-kpi').count(),4);assert.match(await f.page.locator('.iv-kpis').innerText(),/A-000017/);
   for(const id of ['fecha_inicio','fecha_fin','folio','cantidad-monto','rfc','filtrar','limpiar','descargar_excel'])assert.equal(await f.page.locator('#'+id).count(),1,id);
   assert.equal(await f.page.locator('#folio').getAttribute('data-filtro_campo'),'fc_factura.folio');
   const excel=f.page.locator('#descargar_excel').locator('xpath=ancestor::form');assert.equal(await excel.getAttribute('method'),'post');assert.equal(await excel.getAttribute('enctype'),'multipart/form-data');assert.match(await excel.getAttribute('action'),/accion=exportar_xls/);
  });
  await test(browser,'nuevo_contenedor_recalcula_responsive_una_vez_sin_red',{measureLayout:true},async f=>{
   await f.page.waitForFunction(()=>window.__layoutCounts.adjust===1&&window.__layoutCounts.recalc===1);
   assert.equal(f.requests.length,1,'Recalcular no consulta el servidor');
   await f.page.evaluate(()=>jQuery('.datatable').DataTable().draw(false));
   await f.page.waitForFunction(()=>window.__validXhr===2);
   assert.deepEqual(await f.page.evaluate(()=>window.__layoutCounts),{adjust:1,recalc:1},'Un draw no repite el ajuste');
  });
  await test(browser,'permisos_cabecera_no_inventados',{limited:true},async f=>{assert.equal(await f.page.locator('a[href*="accion=timbrado_masivo"]').count(),0);assert.equal(await f.page.locator('a[href*="accion=alta"]').count(),1);});
  await test(browser,'prefactura_accesos_y_vinculo_autorizado',{prefactura:true},async f=>{
   assert.equal(await f.page.locator('.fc-list-header-actions a[href*="seccion=fc_prefactura"]').count(),2);
   const a=f.page.locator('tbody tr').first().locator('a[data-fc-action="ver_prefactura"]');assert.equal(await a.textContent(),'Prefactura');assert.ok(await a.isVisible());
   const u=new URL(await a.getAttribute('href'),initialUrl);assert.equal(u.searchParams.get('seccion'),'fc_prefactura');assert.equal(u.searchParams.get('registro_id'),'901');assert.equal(u.searchParams.get('accion'),'consulta');
   assert.equal(await f.page.locator('tbody tr').nth(1).locator('a[data-fc-action="ver_prefactura"]').count(),0);
  });
  await test(browser,'prefactura_sin_permiso_no_inventa_accesos',{limited:true},async f=>{
   assert.equal(await f.page.locator('.fc-list-header-actions a[href*="seccion=fc_prefactura"]').count(),0);assert.equal(await f.page.locator('a[data-fc-action="ver_prefactura"]').count(),0);
  });
  await test(browser,'prefactura_no_se_agrega_a_notas',{prefactura:true,section:'fc_nota_credito'},async f=>{
   assert.equal(await f.page.locator('a[data-fc-action="ver_prefactura"]').count(),0);assert.equal(await f.page.locator('.fc-list-header-actions a[href*="seccion=fc_prefactura"]').count(),0);
  });
  await test(browser,'acciones_rapidas_con_parametros_originales',{},async f=>{
   const first=f.page.locator('tbody tr').first();const edit=first.locator('a[data-fc-action=modifica]'),download=first.locator('a[data-fc-action=descargar_por_separado]');
   assert.ok(await edit.isVisible());assert.ok(await download.isVisible());
   const u=new URL(await edit.getAttribute('href'),initialUrl);assert.equal(u.searchParams.get('registro_id'),'1');assert.equal(u.searchParams.get('session_id'),'QA');assert.equal(u.searchParams.get('adm_menu_id'),'44');
  });
  await test(browser,'ausencia_de_permiso_por_fila_no_crea_acciones',{},async f=>{
   const second=f.page.locator('tbody tr').nth(1);assert.equal(await second.locator('a[data-fc-action=descargar_por_separado]').count(),0);
   const allowed=await second.locator('a[data-fc-action]').evaluateAll(nodes=>nodes.map(e=>e.dataset.fcAction));assert.deepEqual(allowed,['modifica']);
  });
  await test(browser,'fila_sin_acciones_no_recibe_boton',{},async f=>{
   const third=f.page.locator('tbody tr').nth(2);assert.equal(await third.locator('a[data-fc-action],[data-fc-list-actions]').count(),0);assert.match(await third.innerText(),/Sin acciones/);
  });
  await test(browser,'dialogo_de_fila_limitada_solo_contiene_permiso_real',{},async f=>{
   await menu(f,1);assert.equal(await f.page.locator('#fc-list-actions-dialog a[data-fc-action]').count(),1);assert.equal(await f.page.locator('#fc-list-actions-dialog a[data-fc-action=modifica]').count(),1);
  });
  await test(browser,'dialogo_muestra_todas_sin_paginacion_de_tres',{},async f=>{
   await menu(f);assert.equal(await f.page.locator('#fc-list-actions-dialog a[data-fc-action]').count(),14);
   assert.equal(await f.page.locator('#fc-list-actions-dialog .prev-page,#fc-list-actions-dialog .next-page').count(),0);
   assert.ok(await f.page.locator('#fc-list-actions-dialog h3').count()>=2);
  });
  await test(browser,'titulos_maliciosos_son_texto_literal',{},async f=>{
   await menu(f);const literal=f.page.locator('#fc-list-actions-dialog a[data-fc-action=observaciones]');
   assert.equal(await literal.innerText(),actionTitles.observaciones);assert.equal(await f.page.locator('#fc-list-actions-dialog img,#fc-list-actions-dialog script').count(),0);assert.equal(await f.page.evaluate(()=>window.__inyectado),undefined);
  });
  await test(browser,'url_insegura_no_se_publica',{},async f=>{assert.equal(await f.page.locator('a[href^="javascript:"]').count(),0);await menu(f);assert.equal(await f.page.locator('#fc-list-actions-dialog a[href^="javascript:"]').count(),0);});
  await test(browser,'busqueda_acciones_y_vuelta_a_todas',{},async f=>{
   await menu(f);await f.page.locator('#fc-list-actions-search').fill('Eliminar');
   assert.equal(await f.page.locator('#fc-list-actions-dialog a[data-fc-action]:visible').count(),1);assert.match(await f.page.locator('#fc-list-actions-dialog a[data-fc-action]:visible').innerText(),/Eliminar/);
   await f.page.locator('#fc-list-actions-search').fill('');assert.equal(await f.page.locator('#fc-list-actions-dialog a[data-fc-action]:visible').count(),14);
  });
  await test(browser,'escape_devuelve_foco_al_boton',{},async f=>{
   const trigger=f.page.locator('tbody [data-fc-list-actions]').first();await menu(f);await f.page.keyboard.press('Escape');
   await f.page.waitForFunction(()=>!document.querySelector('#fc-list-actions-dialog').open);assert.equal(await trigger.evaluate(e=>e===document.activeElement),true);
  });
  await test(browser,'tabulacion_permanece_en_dialogo',{},async f=>{
   await menu(f);for(let i=0;i<24;i++){await f.page.keyboard.press('Tab');assert.equal(await f.page.evaluate(()=>document.querySelector('#fc-list-actions-dialog').contains(document.activeElement)),true);}
  });
  await test(browser,'eliminacion_exige_confirmacion_y_cancelar_no_navega',{},async f=>{
   await menu(f);let prompts=0;f.page.on('dialog',async d=>{prompts++;await d.dismiss();});await f.page.locator('#fc-list-actions-dialog a[data-fc-action=elimina_bd]').click();
   assert.equal(prompts,1);assert.equal(f.page.url(),initialUrl);assert.equal(await f.page.locator('#fc-list-actions-dialog').evaluate(e=>e.open),true);
  });
  await test(browser,'accion_deshabilitada_no_se_reactiva',{},async f=>{
   await menu(f);const disabled=f.page.locator('#fc-list-actions-dialog a[data-fc-action=cancela]');assert.equal(await disabled.getAttribute('aria-disabled'),'true');
   await disabled.dispatchEvent('click');assert.equal(f.page.url(),initialUrl);
  });
  await test(browser,'enlace_documental_conserva_target_y_destino',{allowDownload:true},async f=>{
   await menu(f);const link=f.page.locator('#fc-list-actions-dialog a[data-fc-action=genera_pdf]');assert.equal(await link.getAttribute('target'),'_blank');assert.match(await link.getAttribute('rel'),/noopener/);
   const popupPromise=f.page.waitForEvent('popup');await link.click();const popup=await popupPromise;await popup.waitForLoadState();assert.equal(f.downloads.length,1);assert.equal(new URL(f.downloads[0]).searchParams.get('registro_id'),'1');await popup.close();
  });
  await test(browser,'paginacion_redibuja_acciones_operables',{},async f=>{
   await f.page.evaluate(()=>$('.datatable').DataTable().page(1).draw('page'));await f.page.waitForFunction(()=>$('.datatable').DataTable().row(0).data()?.fc_factura_id===11);
   await menu(f);assert.match(await f.page.locator('#fc-list-actions-title').innerText(),/000011/);const href=await f.page.locator('#fc-list-actions-dialog a[data-fc-action=modifica]').getAttribute('href');assert.equal(new URL(href,initialUrl).searchParams.get('registro_id'),'11');
  });
  await test(browser,'redibujado_con_dialogo_abierto_devuelve_foco_seguro',{},async f=>{
   await menu(f);await f.page.evaluate(()=>$('.datatable').DataTable().page(1).draw('page'));await f.page.waitForFunction(()=>$('.datatable').DataTable().row(0).data()?.fc_factura_id===11);
   await f.page.keyboard.press('Escape');await f.page.waitForFunction(()=>!document.querySelector('#fc-list-actions-dialog').open);
   await f.page.waitForFunction(()=>document.activeElement?.matches('[data-fc-list-actions]'));
   assert.equal(await f.page.evaluate(()=>document.activeElement?.matches('[data-fc-list-actions]')),true);
  });
  await test(browser,'filtros_enter_limpieza_y_contrato_ajax',{},async f=>{
   await f.page.locator('#fecha_inicio').fill('2026-12-01');await f.page.locator('#fecha_fin').fill('2026-12-31');await f.page.locator('#folio').fill('A-000001');
   assert.match(await f.page.locator('#fc-list-filter-count').innerText(),/3 criterios/);await f.page.locator('#folio').press('Enter');
   await f.page.waitForFunction(()=>$('.datatable').DataTable().ajax.json()?.recordsFiltered===1);assert.ok(f.requests.some(r=>r['filtros_avanzados[filtro][fc_factura.folio]']==='A-000001'));
   assert.equal(await f.page.evaluate(()=>$('.datatable').DataTable().ajax.params().filtros_avanzados.filtro['fc_factura.folio']),'A-000001');
   assert.equal(await f.page.evaluate(()=>$('.datatable').DataTable().ajax.params().filtros_avanzados['rango-fechas'].campo1),'2026-12-01');
   await f.page.locator('#limpiar').click();await f.page.waitForFunction(()=>$('.datatable').DataTable().ajax.json()?.recordsFiltered===24);assert.equal(await f.page.locator('#folio').inputValue(),'');assert.match(await f.page.locator('#fc-list-filter-count').innerText(),/Sin criterios/);
  });
  await test(browser,'vacio_no_muestra_nan_y_etiquetas_en_espanol',{empty:true},async f=>{
   assert.equal(await f.page.locator('tbody .dataTables_empty').count(),1);assert.doesNotMatch(await f.page.locator('body').innerText(),/NaN|No matching records|Showing|Search:/);
   assert.match(await f.page.locator('.dataTables_empty').innerText(),/factura|registro|resultado|datos/i);
  });
  await test(browser,'error_de_consulta_conserva_pantalla_y_filtros',{failure:true},async f=>{
   await f.page.waitForFunction(()=>document.querySelector('#fc-list-table-status')?.textContent.trim());assert.equal(await f.page.locator('#folio,#filtrar').count(),2);assert.ok(await f.page.locator('#fc-invoice-list').isVisible());assert.match(await f.page.locator('#fc-list-table-status').innerText(),/error|intenta|cargar|consult/i);
  });
  await test(browser,'consulta_fallida_permite_reintentar_sin_perder_vista',{failOnce:true},async f=>{
   await f.page.waitForFunction(()=>document.querySelector('table.datatable').dataset.fcListError==='1');
   await f.page.locator('#filtrar').click();await f.page.waitForFunction(()=>$('.datatable').DataTable().ajax.json()?.recordsFiltered===24);
   assert.equal(await f.page.locator('tbody tr').count(),10);assert.match(await f.page.locator('#fc-list-table-status').innerText(),/24/);assert.deepEqual(await f.page.evaluate(()=>window.__alerts),[]);
  });
  await test(browser,'errores_json_y_contadores_invalidos_conservan_ultima_lista',{},async f=>{
   const original=await f.page.evaluate(()=>({count:$('.datatable').DataTable().rows().count(),total:$('.datatable').DataTable().page.info().recordsDisplay,id:$('.datatable').DataTable().row(0).data().fc_factura_id}));
   let failuresExpected=0;
   for(const mode of ['application','malformedCounts','nullRow','arrayRow']){
    f.options.invalidMode=mode;await f.page.locator('#filtrar').click();failuresExpected++;
    await f.page.waitForFunction(count=>window.__failureCount>=count,failuresExpected);
    const current=await f.page.evaluate(()=>({count:$('.datatable').DataTable().rows().count(),total:$('.datatable').DataTable().page.info().recordsDisplay,id:$('.datatable').DataTable().row(0).data().fc_factura_id}));
    assert.deepEqual(current,original,mode);assert.equal(await f.page.evaluate(()=>$('.datatable').DataTable().ajax.json().recordsFiltered),24,mode);assert.ok(await f.page.locator('#folio,#filtrar').count()===2);assert.match(await f.page.locator('#fc-list-table-status').innerText(),/error|intenta|consult|actualizar/i);assert.doesNotMatch(await f.page.locator('body').innerText(),/NaN/);
   }
   assert.deepEqual(await f.page.evaluate(()=>window.__alerts),[]);
  });
  await test(browser,'notas_y_complementos_comparten_acciones_modernas_y_adaptador',{},async _f=>{
   for(const section of ['fc_nota_credito','fc_complemento_pago']){
    const f=await fixture(browser,{section});
    try{
     assert.equal(await f.page.locator('#fc-invoice-list').getAttribute('data-fc-document-section'),section);
     assert.equal(await f.page.locator('.iv-kpi,#descargar_excel').count(),0);
     assert.equal(await f.page.locator('#folio').getAttribute('data-filtro_campo'),section+'.folio');
     const edit=f.page.locator('tbody a[data-fc-action=modifica]').first();assert.equal(new URL(await edit.getAttribute('href'),initialUrl).searchParams.get('seccion'),section);
     assert.equal(await f.page.locator('tbody .fc-list-row-actions').count(),9);assert.equal(await f.page.locator('tbody .dropdown-toggle').count(),0);
     await menu(f);assert.match(await f.page.locator('#fc-list-actions-title').innerText(),section==='fc_nota_credito'?/Nota de crédito/:/Complemento de pago/);
     assert.equal(await f.page.locator('#fc-list-actions-dialog a[data-fc-action]').count(),14);
     await f.page.evaluate(()=>{
      const dialogo=document.querySelector('#fc-list-actions-dialog');
      dialogo.dataset.qaCierre='0';
      dialogo.addEventListener('close',()=>{dialogo.dataset.qaCierre='1';},{once:true});
     });
     await f.page.keyboard.press('Escape');
     await f.page.waitForFunction(()=>document.querySelector('#fc-list-actions-dialog').dataset.qaCierre==='1'&&document.activeElement?.matches('[data-fc-list-actions]'));
     await f.page.locator('#folio').fill('A-000001');await f.page.locator('#folio').press('Enter');await f.page.waitForFunction(()=>$('.datatable').DataTable().ajax.json()?.recordsFiltered===1);
     assert.equal(await f.page.evaluate(section=>$('.datatable').DataTable().ajax.params().filtros_avanzados.filtro[section+'.folio'],section),'A-000001');
     await f.page.locator('#limpiar').click();await f.page.waitForFunction(()=>$('.datatable').DataTable().ajax.json()?.recordsFiltered===24);
     await f.page.evaluate(()=>$('.datatable').DataTable().page(1).draw('page'));await f.page.waitForFunction(section=>$('.datatable').DataTable().row(0).data()?.[section+'_id']===11,section);
     await menu(f);const href=await f.page.locator('#fc-list-actions-dialog a[data-fc-action=descargar_por_separado]').getAttribute('href');assert.equal(new URL(href,initialUrl).searchParams.get('registro_id'),'11');assert.equal(new URL(href,initialUrl).searchParams.get('seccion'),section);assert.deepEqual(f.errors,[]);
    }finally{await f.context.close();}
   }
  });
  await test(browser,'consulta_autorizada_sin_modifica_no_inventa_edicion',{consulta:'solo'},async f=>{
   const row=f.page.locator('tbody tr').first();
   assert.equal(await row.locator('a[data-fc-action=consulta]').count(),1);assert.equal(await row.locator('a[data-fc-action=modifica]').count(),0);
   const link=row.locator('a[data-fc-action=consulta]');assert.equal(await link.innerText(),'Consultar');assert.equal(new URL(await link.getAttribute('href'),initialUrl).searchParams.get('accion'),'consulta');
   await menu(f);assert.equal(await f.page.locator('#fc-list-actions-dialog a[data-fc-action]').count(),1);
  });
  await test(browser,'consulta_y_edicion_se_conservan_sin_duplicar_acceso_principal',{consulta:'ambas'},async f=>{
   const row=f.page.locator('tbody tr').first();assert.equal(await row.locator('a.fc-list-quick[data-fc-action=consulta]').count(),1);assert.equal(await row.locator('a.fc-list-quick[data-fc-action=modifica]').count(),0);
   await menu(f);assert.equal(await f.page.locator('#fc-list-actions-dialog a[data-fc-action=modifica]').count(),1);assert.equal(await f.page.locator('#fc-list-actions-dialog a[data-fc-action=consulta]').count(),1);
  });
  await test(browser,'atributos_autorizados_se_conservan_en_acceso_y_dialogo',{atributos:true},async f=>{
   for(const link of [f.page.locator('tbody tr').first().locator('a.fc-list-quick[data-fc-action=modifica]')]){
    assert.equal(await link.getAttribute('data-confirm'),'Confirmación del servidor');assert.equal(await link.getAttribute('data-origen'),'servidor');assert.equal(await link.getAttribute('aria-describedby'),'ayuda-original');
   }
   await menu(f);const modal=f.page.locator('#fc-list-actions-dialog a[data-fc-action=modifica]');assert.equal(await modal.getAttribute('data-confirm'),'Confirmación del servidor');assert.equal(await modal.getAttribute('aria-describedby'),'ayuda-original');assert.equal(await modal.getAttribute('referrerpolicy'),'same-origin');
  });
  await test(browser,'acceso_rapido_respeta_inhabilitacion_del_servidor',{abrirDeshabilitado:true},async f=>{
   const link=f.page.locator('tbody tr').first().locator('a.fc-list-quick[data-fc-action=modifica]');assert.equal(await link.getAttribute('aria-disabled'),'true');await link.dispatchEvent('click');assert.equal(f.page.url(),initialUrl);
  });
  await test(browser,'acciones_fiscales_separadas_de_consulta_y_eliminacion',{consulta:'ambas'},async f=>{
   await menu(f);const fiscales=f.page.locator('[data-fc-action-group=fiscales]');assert.equal(await fiscales.locator('a[data-fc-action=timbra_xml]').count(),1);assert.equal(await fiscales.locator('a[data-fc-action=cancela]').count(),1);assert.equal(await fiscales.locator('a[data-fc-action=consulta],a[data-fc-action=elimina_bd]').count(),0);assert.match(await fiscales.innerText(),/comprobante fiscal/);
   assert.equal(await f.page.locator('[data-fc-action-group=eliminar] a[data-fc-action=elimina_bd]').count(),1);
  });
  await test(browser,'permiso_revocado_ajax_muestra_recuperacion_sin_datos_falsos',{accesoRevocado:true},async f=>{
   await f.page.waitForFunction(()=>window.__failureCount===1);assert.match((await f.page.evaluate(()=>window.__failureMessages))[0],/sesión o tus permisos cambiaron/);assert.equal(await f.page.locator('tbody a[data-fc-action]').count(),0);
  });
  for(const modo of ['denegado','permitido']){
   const nombre='dispositivos_vista_real_'+modo;const contexto=await browser.newContext();
   try{
    const page=await contexto.newPage();await page.setContent(input.pages['device_'+modo]);
    assert.equal(await page.locator('a[href*="accion=alta"]').count(),modo==='permitido'?1:0);
    assert.equal(await page.locator('[data-qa-autorizada]').count(),modo==='permitido'?1:0);
    assert.equal(await page.locator('.datatable').count(),1);cases.push(nombre);
   }catch(error){failures.push({caso:nombre,error:error.message});}finally{await contexto.close();}
  }
  async function probarLegacy(nombre,opciones,comprobar){
   const context=await browser.newContext();const page=await context.newPage();let salidas=0;
   try{
    await context.route('**/*',route=>{const u=new URL(route.request().url());if(u.pathname==='/legacy')return route.fulfill({contentType:'text/html',body:'<!doctype html><body data-iv-listados="'+(opciones.habilitado===false?'0':'1')+'"><form method="post" action="index.php?seccion='+opciones.seccion+'&amp;accion='+opciones.operacion+'"><input type="checkbox" name="fc_facturas_id[]" value="101" '+(opciones.seleccion?'checked':'')+'><input type="checkbox" name="fc_facturas_id[]" value="102"><input type="checkbox" name="fc_facturas_id[]" value="103" checked disabled><button type="submit">Acción existente</button></form></body>'});salidas++;return route.abort();});
    await page.goto('http://listado.test/legacy?seccion='+opciones.seccion+'&accion=facturas');
    await page.evaluate(aceptar=>{window.__confirmaciones=[];window.__enviosSinteticos=0;window.confirm=texto=>{window.__confirmaciones.push(texto);return aceptar;};document.addEventListener('submit',evento=>{evento.preventDefault();window.__enviosSinteticos++;});},Boolean(opciones.aceptar));
    await page.addScriptTag({content:input.resources['js/documentos/acciones-masivas-legacy.js']});
    const antes=await page.locator('form').evaluate(form=>({action:form.action,datos:Array.from(new FormData(form).entries())}));
    await page.locator('button').click();await comprobar(page);
    assert.deepEqual(await page.locator('form').evaluate(form=>({action:form.action,datos:Array.from(new FormData(form).entries())})),antes,'No modifica contrato ni selección');assert.equal(salidas,0,'No envía al endpoint');cases.push(nombre);
   }catch(error){failures.push({caso:nombre,error:error.message});}finally{await context.close();}
  }
  await probarLegacy('legacy_cero_seleccion_confirma_todas_sin_enviar',{seccion:'fc_ejecucion_aut_plantilla',operacion:'timbra'},async page=>{
   const mensajes=await page.evaluate(()=>window.__confirmaciones);assert.equal(mensajes.length,1);assert.match(mensajes[0],/TODAS/);assert.match(mensajes[0],/En pantalla aparecen 3/);assert.match(mensajes[0],/comprobantes fiscales/);assert.equal(await page.evaluate(()=>window.__enviosSinteticos),0);
  });
  await probarLegacy('legacy_seleccion_explicita_conserva_ids_sin_incluir_disabled',{seccion:'fc_ejecucion_aut_plantilla',operacion:'envia_cfdi',seleccion:true,aceptar:true},async page=>{
   const mensajes=await page.evaluate(()=>window.__confirmaciones);assert.equal(mensajes.length,1);assert.match(mensajes[0],/las 1 factura/);assert.doesNotMatch(mensajes[0],/TODAS/);assert.match(mensajes[0],/correos configurados/);assert.equal(await page.evaluate(()=>window.__enviosSinteticos),1);
  });
  await probarLegacy('legacy_automaticos_confirmacion_descarga_con_alcance',{seccion:'fc_ejecucion_automatica',operacion:'descarga'},async page=>{
   const mensajes=await page.evaluate(()=>window.__confirmaciones);assert.equal(mensajes.length,1);assert.match(mensajes[0],/descargar/);assert.match(mensajes[0],/TODAS/);assert.equal(await page.evaluate(()=>window.__enviosSinteticos),0);
  });
  await probarLegacy('legacy_optout_no_interfiere_con_flujo_existente',{seccion:'fc_ejecucion_automatica',operacion:'timbra',habilitado:false},async page=>{
   assert.deepEqual(await page.evaluate(()=>window.__confirmaciones),[]);assert.equal(await page.evaluate(()=>window.__enviosSinteticos),1);
  });
  for(const width of [1280,390])await test(browser,'acciones_accesibles_con_tabla_scroll_'+width,{width},async f=>{
   assert.ok(await f.page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+2));
   await f.page.locator('.table-scroll').evaluate(e=>e.scrollLeft=e.scrollWidth);await menu(f);const box=await f.page.locator('#fc-list-actions-dialog').boundingBox();assert.ok(box.x>=0&&box.x+box.width<=width+2&&box.y>=0);
   if(process.env.QA_SCREENSHOTS){fs.mkdirSync(process.env.QA_SCREENSHOTS,{recursive:true});await f.page.screenshot({path:`${process.env.QA_SCREENSHOTS}/acciones-lista-${width}.png`});await f.page.keyboard.press('Escape');await f.page.screenshot({path:`${process.env.QA_SCREENSHOTS}/lista-${width}.png`,fullPage:true});}
  });
 }finally{await browser.close();}
 console.log(JSON.stringify({estado:failures.length?'FAIL_LISTADO_FACTURA_UI':'PASS_LISTADO_FACTURA_UI',casos_ejecutados:cases.length,casos:cases,fallos:failures,solicitudes_externas:external,operaciones_fiscales:financial,descargas_sinteticas:syntheticDownloads}));if(failures.length||external||financial)process.exitCode=1;
})().catch(e=>{console.error(e);process.exitCode=1;});
