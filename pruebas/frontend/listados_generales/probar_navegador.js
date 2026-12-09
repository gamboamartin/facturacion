'use strict';
const fs=require('fs'),path=require('path'),assert=require('assert').strict;
const {chromium}=require(process.env.PLAYWRIGHT_MODULE||'/home/em3/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
const input=JSON.parse(fs.readFileSync(0,'utf8')),out=process.argv[2];
const cases=[],errors=[];let external=0,operations=0;
const pass=name=>cases.push(name);
const escape=value=>String(value).replaceAll('&','&amp;').replaceAll('<','&lt;').replaceAll('"','&quot;');
function actions(profile,id){
 const permitted={consulta:['consulta'],operador:['consulta','modifica'],admin:['consulta','modifica','elimina'],ninguno:[]}[profile||'consulta'];
 return permitted.map(action=>'<a class="btn btn-secondary" href="index.php?seccion=com_cliente&amp;accion='+action+'&amp;registro_id='+id+'&amp;session_id=QA" data-original="conservar-'+action+'"'+(action==='elimina'?' aria-disabled="true"':'')+'>'+action+'</a>').join('');
}
function records(section,profile){return Array.from({length:12},(_,i)=>({
 [section+'_id']:i+1,[section+'_folio']:'QA-'+(i+1),com_cliente_razon_social:'Cliente ficticio '+(i+1),
 [section+'_total']:'1234.50',descripcion:'Descripción extensa de laboratorio para comprobar columnas y desplazamiento',
 com_cliente_rfc:'AAA010101AAA',estado:'ALTA',acciones:actions(profile,i+1)
}));}
function typographyRecords(section, restricted) {
 const client='CLIENTE FICTICIO DE SERVICIOS PROFESIONALES Y MANTENIMIENTO GENERAL';
 return records(section,'consulta').map((record,index)=>{
  const actions=[
   '<a class="fc-list-quick" data-original="abrir" href="index.php?seccion='+section+'&amp;accion=consulta&amp;registro_id='+(index+1)+'&amp;session_id=QA">Abrir</a>',
   '<a class="fc-list-quick" data-original="archivos" href="index.php?seccion='+section+'&amp;accion=descargar_por_separado&amp;registro_id='+(index+1)+'&amp;session_id=QA">XML + PDF</a>',
   '<a class="fc-list-quick" data-original="prefactura" href="index.php?seccion=fc_prefactura&amp;accion=consulta&amp;registro_id=901&amp;session_id=QA">Prefactura</a>',
   '<button type="button" class="fc-list-more" data-original="mas">Más acciones</button>'
  ];
  return {...record,[section+'_folio']:'A-'+String(523+index).padStart(6,'0'),
   com_cliente_razon_social:client,com_cliente_rfc:'XAXX010101000',
   [section+'_fecha']:'2026-12-09 09:16:41',[section+'_uuid']:'00000000-0000-4000-8000-000000000523',
   [section+'_pagos']:'0.00',[section+'_saldo']:'1234.50',
   acciones:'<div class="fc-list-row-actions">'+(restricted?actions.slice(0,1):actions).join('')+'</div>'};
 });
}
function html(mode,enabled='1'){
 if(mode==='prefactura')return input.prefactura.replace('<body>','<body data-iv-listados="'+enabled+'">').replace(/<script\b[^>]*>[\s\S]*?<\/script>/gi,'');
 const table=mode==='manual'?'<div class="rutas-tabla"><table><caption>Rutas de laboratorio</caption><thead><tr><th>Ruta</th><th>Total</th><th>Acciones</th></tr></thead><tbody><tr><td>Ruta ficticia</td><td>12.50</td><td><a href="index.php?seccion=aguaban_ruta&amp;accion=consulta&amp;registro_id=1">Consultar</a></td></tr></tbody></table></div>':
 mode==='footable'?'<table id="footable" class="footable footable-sort table" data-paging="true" data-paging-size="2" data-sorting="true"><thead><tr><th data-name="codigo">Código</th><th data-name="total" data-type="number">Total</th><th data-name="detalle" data-breakpoints="all">Detalle</th></tr></thead><tbody><tr><td>FOO-C</td><td>30.50</td><td>Detalle C</td></tr><tr><td>FOO-A</td><td>10.50</td><td>Detalle A</td></tr><tr><td>FOO-B</td><td>20.50</td><td>Detalle B</td></tr></tbody></table>':
 mode==='form'?'<form><input name="captura" value="Conservar"><table class="table" id="layout"><thead><tr><th>Campo</th></tr></thead><tbody><tr><td><input name="cantidad" value="2"></td></tr></tbody></table><table class="table" id="explicit" data-iv-list-table><thead><tr><th>Dato</th></tr></thead><tbody><tr><td>Lista explícita</td></tr></tbody></table></form>':
 '<div class="agents-table-card"><div class="table-scroll"><table id="tabla" class="datatable agents-table table table-striped" aria-label="Registros de laboratorio"></table></div></div>';
 return '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body data-iv-listados="'+enabled+'"><main class="agentes-page"><h1>Listado de laboratorio</h1><input id="criterio" value="Guardado pendiente" aria-label="Filtro conservado">'+table+'<nav class="pagination"><a id="siguiente" href="index.php?seccion=aguaban_ruta&amp;accion=lista&amp;pagina=2&amp;q=QA" rel="next">Siguiente</a></nav></main></body></html>';
}
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.CHROME_PATH||'/opt/google/chrome/chrome',args:['--no-sandbox']});
 async function fixture(options={}){
  const section=options.section||'com_cliente',mode=options.mode||'dt',width=options.width||1280;
  const context=await browser.newContext({viewport:{width,height:950}}),page=await context.newPage();page.setDefaultTimeout(6000);
  page.on('pageerror',e=>errors.push(e.message));
  const state={nextError:null,requests:[],rows:options.fiscalTypography?typographyRecords(section,options.restrictedTypography):records(section,options.profile),generation:0};
  if(options.dropdown)state.rows[0].acciones='<div class="dropdown"><button type="button" class="dropdown-toggle">⋮</button><div class="dropdown-menu"><a class="dropdown-item" href="index.php?seccion=com_cliente&amp;accion=consulta&amp;registro_id=1&amp;session_id=QA">Consultar</a><a class="dropdown-item disabled" aria-disabled="true" href="index.php?seccion=com_cliente&amp;accion=elimina&amp;registro_id=1&amp;session_id=QA">Eliminar</a></div></div>';
  await page.route('**/*',async route=>{
   const url=new URL(route.request().url());
   if(url.origin!=='http://listados.test'){external++;return route.abort();}
   if(url.pathname==='/index.php'&&url.searchParams.get('accion')===(options.action||'lista'))return route.fulfill({contentType:'text/html',body:html(mode,options.enabled||'1')});
   if(url.pathname==='/datos'){
    const params=Object.fromEntries(url.searchParams),failure=state.nextError;state.nextError=null;state.requests.push(params);
    if(failure==='timeout')await new Promise(resolve=>setTimeout(resolve,130));
    try{
     if(failure==='500'||failure==='401')return await route.fulfill({status:Number(failure),contentType:'text/html',body:'<script>window.__errorEjecutado=1</script><h1>Respuesta privada que no debe mostrarse</h1>'});
     if(failure==='malformed')return await route.fulfill({contentType:'application/json',body:'{"data":null,"error":"<img src=x onerror=alert(1)>"}'});
     const draw=Number(params.draw||1),start=Number(params.start||0),length=Number(params.length||10),search=params['search[value]']||'';
     const list=options.empty?[]:state.rows.filter(row=>!search||row.com_cliente_razon_social.includes(search));
     const sourceRows=options.rowArrays?list.map(row=>[row[section+'_id'],row[section+'_folio'],row.com_cliente_razon_social,row[section+'_total'],row.descripcion,row.com_cliente_rfc,row.estado,row.acciones]):list;
     const response=options.dataSrc==='array'?sourceRows:options.dataSrc==='custom'?{items:sourceRows}:{draw,recordsTotal:state.rows.length,recordsFiltered:list.length,data:list.slice(start,start+length)};
     return await route.fulfill({contentType:'application/json',body:JSON.stringify(response)});
    }catch(e){if(failure!=='timeout')throw e;return;}
   }
   if(url.pathname.startsWith('/css/')||url.pathname.startsWith('/js/')){
    const key=url.pathname.slice(1);if(key in input.resources)return route.fulfill({contentType:key.endsWith('.css')?'text/css':'application/javascript',body:input.resources[key]});
    return route.abort();
   }
   operations++;return route.abort();
  });
  await page.goto('http://listados.test/index.php?seccion='+section+'&accion='+(options.action||'lista'));
  await page.addStyleTag({content:input.bootstrap+'\n'+input.theme+'\n'+input.datatable_css+'\n'+input.plugins['responsive-2.3.0.min.css']+'\n'+input.plugins['select-1.6.0.min.css']+'\n'+input.overrides+'\nbody{padding:12px;background:#f7f5fa;font-family:Arial,sans-serif}'});
  await page.addStyleTag({content:input.resources['css/listados/comun.css']});
  if(options.fiscalTypography)await page.addStyleTag({content:input.resources['css/fc_factura/listado.css']});
  await page.addScriptTag({content:input.jquery});await page.addScriptTag({content:input.datatable});
  await page.addScriptTag({content:input.plugins['responsive-2.3.0.min.js']});await page.addScriptTag({content:input.plugins['select-1.6.0.min.js']});await page.addScriptTag({content:input.plugins['checkboxes-1.2.10.min.js']});
  await page.addScriptTag({content:input.base});await page.addScriptTag({content:input.native});
  if(options.globalLanguage)await page.evaluate(()=>$.extend(true,$.fn.dataTable.defaults,{language:{search:'Búsqueda global configurada:'}}));
  await page.addScriptTag({content:input.resources['js/listados/comun.js']});
  if(options.fiscalIntegration){await page.evaluate(section=>{const main=document.querySelector('main');main.id='fc-invoice-list';main.dataset.fcDocumentSection=section;main.insertAdjacentHTML('afterbegin','<span id="fc-list-table-status" role="status"></span>');document.querySelector('table').id='fc-invoice-table';},section);await page.addScriptTag({content:input.resources['js/descargas/acciones_lista.js']});}
  if(options.fiscalTypography)await page.evaluate(()=>document.querySelector('main').classList.add('fc-invoice-list'));
  if(mode==='footable'&&options.realFoo){await page.addStyleTag({content:input.footable_css});await page.addScriptTag({content:input.footable});await page.addScriptTag({content:input.footable_init});await page.evaluate(()=>{$('#footable').footable({filtering:{enabled:false},paging:{enabled:true,size:2},sorting:{enabled:true}});});await page.waitForFunction(()=>FooTable.get('#footable')?.initialized===true);}
  if(mode==='dt'){
   await page.evaluate(options=>{
    const s=options.section||'com_cliente';
    const columns=[{data:s+'_id',title:'Id'},{data:s+'_folio',title:'Folio'},{data:'com_cliente_razon_social',title:'Cliente'},{data:s+'_total',title:'Total'},{data:'descripcion',title:'Descripción'},{data:'com_cliente_rfc',title:'RFC'},{data:'estado',title:'Estado'},{data:'acciones',title:'Acciones',orderable:false}];
    if(options.fiscalTypography){
     columns.splice(0,columns.length,
      {data:s+'_id',title:'Id'}, {data:s+'_folio',title:'Folio'},
      {data:'com_cliente_razon_social',title:'Cliente'}, {data:'com_cliente_rfc',title:'RFC'},
      {data:s+'_fecha',title:'Fecha'}, {data:s+'_total',title:'Total'},
      {data:s+'_pagos',title:'Pagos'}, {data:s+'_saldo',title:'Saldo'},
      {data:s+'_uuid',title:'UUID'}, {data:'estado',title:'Estado'},
      {data:'acciones',title:'Acciones',className:'fc-list-actions-cell',orderable:false,responsivePriority:1});
    }
    const ajax={url:'/datos',timeout:options.timeout||5000,data:d=>{d.filtro_aplicado='QA';return d;},error:()=>{document.body.innerHTML='ERROR LEGACY QUE NO DEBE EJECUTARSE';}};
    if(options.dataSrc==='array')ajax.dataSrc='';
    if(options.rowArrays)columns.forEach((column,index)=>column.data=index);
    if(options.dataSrc==='custom')ajax.dataSrc=json=>json.items;
    window.__initCount=0;$(document).on('init.dt.qa',()=>window.__initCount++);
    if(options.ajaxFunction){const rows=options.inlineRows;window.__customAjaxCalls=0;window.__customAjax=(data,callback)=>{window.__customAjaxCalls++;callback({data:rows});};}
    window.dt=$('.datatable').DataTable({serverSide:!options.dataSrc&&!options.ajaxFunction,responsive:true,select:{style:options.nativeCheckbox?'multi':'single'},ajax:options.ajaxFunction?window.__customAjax:ajax,columns,...(options.instanceLanguage?{language:{search:'Filtro de instancia:'}}:{}),...(options.legacyLanguage?{oLanguage:{sSearch:'Filtro heredado:'}}:{}),columnDefs:options.nativeCheckbox?[{targets:0,checkboxes:{selectRow:true},orderable:false}]:[],pageLength:5,lengthMenu:[[5,10,25,50,100],[5,10,25,50,100]],order:[[0,'asc']]});
   },{...options,inlineRows:state.rows});
   await page.waitForFunction(()=>window.dt&&window.dt.rows().count()>0||window.dt?.ajax.json()?.recordsFiltered===0);
   await page.waitForFunction(()=>document.querySelector('table').classList.contains('iv-list-table')||document.body.dataset.ivListados==='0');
   if(options.fiscalIntegration)await page.addScriptTag({content:input.resources['js/fc_factura/listado.js']});
  }
  return {page,context,state,close:()=>context.close()};
 }
 let f=await fixture();
 assert.equal(await f.page.evaluate(()=>$.fn.dataTable.Responsive.version),'2.3.0');assert.equal(await f.page.evaluate(()=>$.fn.dataTable.select.version),'1.6.0');pass('plugins_responsive_y_select_reales_versiones_fijadas');await f.close();
 for(const profile of ['consulta','operador','admin','ninguno']){
  f=await fixture({profile});const permitted={consulta:1,operador:2,admin:3,ninguno:0}[profile];
  assert.equal(await f.page.locator('#tabla tbody tr').first().locator('a').count(),permitted);
  for(const link of await f.page.locator('#tabla tbody tr').first().locator('a').all()){assert((await link.getAttribute('data-original')).startsWith('conservar-'));assert((await link.getAttribute('href')).includes('session_id=QA'));}
  if(profile==='admin')assert.equal(await f.page.locator('[data-original=conservar-elimina]').first().getAttribute('aria-disabled'),'true');
  assert.equal(await f.page.locator('[data-fc-list-actions]').count(),0);await f.close();
 }
 pass('perfiles_conservan_solo_enlaces_autorizados_y_atributos_originales');
 f=await fixture();const value=await f.page.locator('#criterio').inputValue();await f.page.evaluate(()=>dt.search('Cliente ficticio').draw());await f.page.waitForFunction(()=>dt.ajax.params().draw>1);assert.equal(await f.page.locator('#criterio').inputValue(),value);assert.equal(f.state.requests.at(-1).filtro_aplicado,'QA');assert.equal(f.state.requests.at(-1)['search[value]'],'Cliente ficticio');pass('consulta_conserva_filtros_y_payload_sin_crear_rutas');
 await f.page.waitForFunction(()=>dt.rows().count()===5);assert.equal(await f.page.locator('#tabla tbody tr').first().locator('td').nth(3).innerText(),'1234.50');assert((await f.page.locator('#tabla tbody tr').first().locator('td').nth(3).getAttribute('class')).includes('iv-list-number'));assert.equal(await f.page.locator('#tabla tbody tr').first().locator('td').nth(3).evaluate(el=>getComputedStyle(el).textAlign),'right');pass('importes_alineados_sin_alterar_valor_orden_ni_columnas');
 await f.page.evaluate(()=>{dt.row(0).select();dt.draw(false);});await f.page.waitForFunction(()=>dt.rows().count()===5);assert.equal(await f.page.evaluate(()=>window.__initCount),1);assert.equal(await f.page.locator('.iv-list-region').count(),1);assert.equal(await f.page.locator('#tabla_wrapper .dataTables_filter').count(),1);pass('redibujado_idempotente_sin_reinicializar_motor_ni_barras');await f.close();
 for(const width of [1280,390])for(const rootFont of ['10px','16px']){
  f=await fixture({width});await f.page.evaluate(font=>document.documentElement.style.fontSize=font,rootFont);await f.page.evaluate(()=>dt.row(0).select());
  const cell=f.page.locator('#tabla tbody tr.selected td').first();assert.equal(await cell.evaluate(el=>getComputedStyle(el).fontSize),'14px');assert.equal(await cell.evaluate(el=>getComputedStyle(el).boxShadow),'none');assert.notEqual(await cell.evaluate(el=>getComputedStyle(el).backgroundColor),'rgb(13, 110, 253)');
  assert(await f.page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
  const selectMetrics=await f.page.locator('#tabla_length select').evaluate(select=>{const style=getComputedStyle(select),canvas=document.createElement('canvas'),ctx=canvas.getContext('2d');ctx.font=style.font;return {value:select.value,text:select.selectedOptions[0]?.textContent.trim(),available:select.getBoundingClientRect().width-parseFloat(style.paddingLeft)-parseFloat(style.paddingRight)-parseFloat(style.borderLeftWidth)-parseFloat(style.borderRightWidth),required:Math.max(...[...select.options].map(option=>ctx.measureText(option.textContent).width))+14};});
  assert.equal(selectMetrics.value,'5');assert.equal(selectMetrics.text,'5');assert(selectMetrics.available>=selectMetrics.required,'Cantidad por página recortada '+JSON.stringify(selectMetrics));

  if(rootFont==='10px')await f.page.screenshot({path:path.join(out,'listado-'+width+'.png'),fullPage:true});await f.close();
 }
 pass('seleccion_legible_y_tipografia_estable_con_tema_real_en_escritorio_y_movil');
 f=await fixture({enabled:'0'});assert.equal(await f.page.locator('.iv-list-table,.iv-list-region,.iv-list-control').count(),0);assert.equal(await f.page.evaluate(()=>window.__initCount),1);pass('configuracion_desactivada_conserva_presentacion_y_motor');await f.close();
 for(const mode of ['manual','prefactura','footable']){
  f=await fixture({mode,section:mode==='prefactura'?'fc_prefactura':mode==='manual'?'aguaban_ruta':'adm_reporte'});
  await f.page.waitForFunction(()=>document.querySelector('table.iv-list-table'));
  assert.equal(await f.page.evaluate(()=>$.fn.dataTable.tables().length),0);assert.equal(f.state.requests.length,0);
  if(mode==='manual')assert.equal(await f.page.locator('#siguiente').getAttribute('href'),'index.php?seccion=aguaban_ruta&accion=lista&pagina=2&q=QA');
  if(mode==='prefactura')assert((await f.page.locator('.pf-table tbody').innerText()).includes('116.00'));
  if(mode==='footable')assert.equal(await f.page.locator('table').getAttribute('data-paging-size'),'2');await f.close();
 }
 pass('familias_php_prefactura_rutas_reportes_y_footable_conservan_motor_y_paginacion');
 f=await fixture({mode:'form',action:'modifica'});assert.equal(await f.page.locator('#layout').getAttribute('class'),'table');assert((await f.page.locator('#explicit').getAttribute('class')).includes('iv-list-table'));assert.equal(await f.page.locator('[name=cantidad]').inputValue(),'2');assert.equal(await f.page.locator('#layout').evaluate(el=>el.parentElement.tagName),'FORM');pass('tablas_de_maquetacion_de_formularios_no_se_transforman');await f.close();
 for(const type of ['500','401','malformed','timeout']){
  f=await fixture({timeout:type==='timeout'?50:5000});const before=await f.page.locator('#tabla tbody').innerText();f.state.nextError=type;await f.page.evaluate(()=>dt.ajax.reload());
  await f.page.locator('[data-iv-list-retry]:visible').waitFor();assert.equal(await f.page.locator('#tabla tbody').innerText(),before);assert.equal(await f.page.locator('h1').innerText(),'Listado de laboratorio');assert.equal(await f.page.evaluate(()=>window.__errorEjecutado),undefined);assert.equal(await f.page.locator('#criterio').inputValue(),'Guardado pendiente');
  await f.page.locator('[data-iv-list-retry]').click();await f.page.waitForFunction(()=>document.querySelector('[data-iv-list-retry]')?.hidden===true||document.querySelector('.iv-list-state')?.hidden===true);assert.equal(f.state.requests.at(-1).filtro_aplicado,'QA');await f.close();
  pass('fallo_'+type+'_conserva_pantalla_filas_y_filtros_con_reintento');
 }
 for(const dataSrc of ['array','custom']){f=await fixture({dataSrc});assert.equal(await f.page.evaluate(()=>dt.rows().count()),12);assert.equal(await f.page.evaluate(()=>dt.settings()[0].ivListAjaxProtected),undefined);await f.close();}
 pass('ajax_datasrc_personalizado_conserva_su_contrato');
 f=await fixture({dataSrc:'array',rowArrays:true});assert.equal(await f.page.evaluate(()=>Array.isArray(dt.row(0).data())),true);assert.equal(await f.page.evaluate(()=>dt.row(0).data()[3]),'1234.50');pass('filas_array_genericas_conservan_datos_y_motor');await f.close();
 f=await fixture({ajaxFunction:true});assert.equal(await f.page.evaluate(()=>dt.settings()[0].ajax===window.__customAjax),true);assert.equal(await f.page.evaluate(()=>window.__customAjaxCalls),1);assert.equal(f.state.requests.length,0);pass('ajax_funcion_propia_no_es_reemplazada');await f.close();

 f=await fixture({empty:true});assert.equal(await f.page.locator('#tabla tbody tr td').count(),1);assert.equal(await f.page.locator('[data-iv-list-retry]:visible').count(),0);assert.equal(await f.page.evaluate(()=>dt.page.info().recordsDisplay),0);pass('resultado_vacio_no_se_confunde_con_error');await f.close();
 f=await fixture();await f.page.evaluate(()=>{const box=document.createElement('div');box.innerHTML='<table class="pf-table"><thead><tr><th>Total</th></tr></thead><tbody><tr><td>7.25</td></tr></tbody></table>';document.querySelector('main').append(box);});await f.page.waitForFunction(()=>document.querySelector('table.pf-table.iv-list-table'));assert.equal(await f.page.locator('table.pf-table td').innerText(),'7.25');assert.equal(await f.page.evaluate(()=>window.__initCount),1);pass('tablas_insertadas_dinamicamente_se_mejoran_una_sola_vez');await f.close();
 for(const withBulk of [false,true]){
  f=await fixture({section:'fc_factura',width:390,profile:'operador'});
  if(withBulk){await f.page.evaluate(fragment=>{const root=document.querySelector('main');root.id='fc-invoice-list';root.dataset.fcDocumentSection='fc_factura';document.querySelector('table').id='fc-invoice-table';root.insertAdjacentHTML('afterbegin',fragment.replace(/<script\b(?![^>]*type="application\/json")[^>]*>[\s\S]*?<\/script>/gi,''));},input.bulk);await f.page.addStyleTag({content:input.resources['css/documentos/descarga-masiva.css']});await f.page.addScriptTag({content:input.resources['js/documentos/descarga-masiva.js']});
   await f.page.locator('[data-bulk-id="1"]').waitFor();await f.page.waitForFunction(()=>document.querySelector('table.collapsed [data-iv-list-responsive]'));
   const row=f.page.locator('#fc-invoice-table tbody tr').first(),checkbox=row.locator('[data-bulk-id="1"]'),button=row.locator('[data-iv-list-responsive]');
   const cb=await checkbox.boundingBox(),btn=await button.boundingBox();await f.page.screenshot({path:path.join(out,'debug-seleccion.png'),fullPage:true});assert(cb.x>=btn.x+btn.width||btn.x>=cb.x+cb.width||cb.y>=btn.y+btn.height||btn.y>=cb.y+cb.height,'Controles superpuestos '+JSON.stringify({cb,btn}));
   await checkbox.check();assert.equal(await f.page.evaluate(()=>dt.row(0).child.isShown()),false);assert.equal(await f.page.locator('[data-bulk-count]').textContent(),'1 seleccionado');
   await button.click();assert.equal(await f.page.evaluate(()=>dt.row(0).child.isShown()),true);assert.equal(await checkbox.isChecked(),true);assert.equal(await f.page.evaluate(()=>dt.rows({selected:true}).count()),0);
   await button.click();assert.equal(await f.page.evaluate(()=>dt.row(0).child.isShown()),false);
   await f.page.evaluate(()=>dt.draw(false));await f.page.waitForFunction(()=>document.querySelectorAll('[data-bulk-id="1"]').length===1);assert.equal(await f.page.locator('[data-bulk-id="1"]').isChecked(),true);assert.equal(await f.page.locator('[data-iv-list-responsive]').count(),5);
   await f.page.screenshot({path:path.join(out,'seleccion-detalle-movil.png'),fullPage:true});
  }else{assert.equal(await f.page.locator('input[type=checkbox]').count(),0);assert.equal(await f.page.locator('[data-iv-list-responsive]').count(),0);}
  await f.close();
 }
 pass('seleccion_masiva_y_detalle_responsive_reales_no_se_superponen_ni_se_activan_juntos');
 pass('sin_permiso_de_descarga_no_aparece_seleccion_masiva');
 f=await fixture({width:390,nativeCheckbox:true});await f.page.waitForFunction(()=>document.querySelector('table.collapsed [data-iv-list-responsive]'));
 const nativeCheck=f.page.locator('#tabla tbody tr').first().locator('input.dt-checkboxes');
 await nativeCheck.check();assert.equal(await f.page.evaluate(()=>dt.rows({selected:true}).count()),1);assert.equal(await f.page.evaluate(()=>dt.row(0).child.isShown()),false);
 await f.page.locator('#tabla tbody tr').first().locator('[data-iv-list-responsive]').click();assert.equal(await f.page.evaluate(()=>dt.row(0).child.isShown()),true);assert.equal(await f.page.evaluate(()=>dt.rows({selected:true}).count()),1);
 await nativeCheck.uncheck();assert.equal(await f.page.evaluate(()=>dt.rows({selected:true}).count()),0);assert.equal(await f.page.evaluate(()=>dt.row(0).child.isShown()),true);pass('checkbox_nativo_gyrocode_y_select_conservan_seleccion_sin_expandir');await f.close();
 f=await fixture({profile:'operador'});await f.page.evaluate(()=>document.addEventListener('click',event=>{if(event.target.closest('a'))event.preventDefault();}));await f.page.locator('#tabla tbody tr').first().locator('a').first().click();assert.equal(await f.page.evaluate(()=>dt.rows({selected:true}).count()),0);assert.equal(await f.page.evaluate(()=>dt.row(0).child.isShown()),false);pass('abrir_accion_autorizada_no_selecciona_fila_ni_expande_detalle');await f.close();


 f=await fixture({mode:'footable',realFoo:true,width:390});
 const fooBefore=await f.page.evaluate(()=>{const table=FooTable.get('#footable');window.__fooOriginal=table;return {count:table.rows.all.length,pageSize:table.use(FooTable.Paging).size};});assert.equal(fooBefore.count,3);assert.equal(fooBefore.pageSize,2);
 await f.page.evaluate(()=>FooTable.get('#footable').nextPage());await f.page.waitForFunction(()=>FooTable.get('#footable').use(FooTable.Paging).current===2);
 assert.equal(await f.page.locator('#footable tbody tr:not(.footable-detail-row)').count(),1);
 await f.page.evaluate(()=>FooTable.get('#footable').sort('total','ASC').then(()=>FooTable.get('#footable').gotoPage(1)));await f.page.waitForFunction(()=>document.querySelector('#footable tbody tr td')?.textContent.includes('FOO-A'));
 assert.equal(await f.page.evaluate(()=>FooTable.get('#footable')===window.__fooOriginal),true);assert.equal(await f.page.evaluate(()=>$.fn.dataTable.tables().length),0);
 await f.page.locator('#footable tbody tr').first().locator('.footable-toggle').click();await f.page.waitForFunction(()=>!!document.querySelector('#footable tbody tr.footable-detail-row'));assert((await f.page.locator('#footable').innerText()).includes('Detalle A'));pass('footable_real_conserva_instancia_orden_paginacion_y_detalle');await f.close();
 f=await fixture({dropdown:true});await f.page.evaluate(()=>document.dispatchEvent(new Event('DOMContentLoaded')));const menuButton=f.page.locator('#tabla tbody tr').first().locator('.dropdown-toggle'),menu=f.page.locator('#tabla tbody tr').first().locator('.dropdown-menu');
 assert.equal(await menuButton.getAttribute('aria-label'),'Acciones del registro');assert.equal(await menuButton.getAttribute('aria-haspopup'),'true');assert.equal(await menuButton.getAttribute('aria-controls'),await menu.getAttribute('id'));assert.equal(await menuButton.getAttribute('aria-expanded'),'false');await menuButton.click();await f.page.waitForFunction(()=>document.querySelector('#tabla tbody .dropdown-toggle')?.getAttribute('aria-expanded')==='true');pass('menu_nativo_recibe_nombre_controles_y_estado_expandido_accesibles');
 await menu.locator('[aria-disabled=true]').evaluate(anchor=>anchor.click());assert.equal(operations,0);assert.equal(await f.page.evaluate(()=>dt.rows({selected:true}).count()),0);pass('accion_inhabilitada_por_servidor_no_navega_ni_selecciona');
 await menu.locator('a').first().focus();await f.page.keyboard.press('Escape');await f.page.waitForFunction(()=>document.querySelector('#tabla tbody .dropdown-toggle')?.getAttribute('aria-expanded')==='false');assert.equal(await menuButton.evaluate(button=>button===document.activeElement),true);pass('escape_cierra_menu_y_devuelve_foco_al_boton_original');await f.close();

 for(const options of [{},{instanceLanguage:true},{legacyLanguage:true},{globalLanguage:true}]){
  f=await fixture(options);const label=await f.page.locator('#tabla_filter label').innerText();
  assert(label.includes(options.instanceLanguage?'Filtro de instancia':options.legacyLanguage?'Filtro heredado':options.globalLanguage?'Búsqueda global configurada':'Buscar'));
  if(!Object.keys(options).length){assert((await f.page.locator('#tabla_length').innerText()).includes('Mostrar'));assert((await f.page.locator('#tabla_next').innerText()).includes('Siguiente'));}
  assert.equal(await f.page.locator('#tabla tbody tr').first().locator('td').nth(3).innerText(),'1234.50');await f.close();
 }
 pass('idioma_predeterminado_claro_respeta_configuracion_global_y_por_instancia');

 // La capa común y el módulo fiscal se cargan juntos, en el orden de producción.
 // Una región adicional produce navegación de teclado y desplazamiento duplicados.
 for(const section of ['fc_factura','fc_nota_credito','fc_complemento_pago']){
  for(const width of [1280,390]){
   f=await fixture({section,width,fiscalIntegration:true});
   async function comprobarRegionFiscal(){
    await f.page.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
    const snapshot=await f.page.evaluate(()=>{
     const table=document.querySelector('#fc-invoice-table'),root=document.querySelector('#fc-invoice-list');
     return {regions:root.querySelectorAll('.iv-list-region,.fc-list-scroll-region').length,
      nested:root.querySelectorAll('.iv-list-region .iv-list-region,.fc-list-scroll-region .iv-list-region,.iv-list-region .fc-list-scroll-region').length,
      focusable:root.querySelectorAll('[role="region"][tabindex="0"]').length,
      tableID:table.id,instances:$.fn.dataTable.tables().length,columns:dt.settings()[0].aoColumns.length,
      record:dt.row(0).data(),parentClass:table.parentElement.className};
    });
    assert.equal(snapshot.regions,1,section+' debe compartir una sola región: '+JSON.stringify(snapshot));
    assert.equal(snapshot.nested,0);assert.equal(snapshot.focusable,1);
    assert.equal(snapshot.tableID,'fc-invoice-table');assert.equal(snapshot.instances,1);assert.equal(snapshot.columns,8);
    assert.equal(snapshot.record[section+'_id'],1);assert.equal(snapshot.record[section+'_total'],'1234.50');
   }
   await comprobarRegionFiscal();
   const requestCount=f.state.requests.length,previousDraw=await f.page.evaluate(()=>dt.ajax.params().draw);
   await f.page.evaluate(()=>dt.draw(false));await f.page.waitForFunction(draw=>dt.ajax.params().draw>draw,previousDraw);
   await f.page.waitForFunction(()=>dt.rows().count()===5);assert(f.state.requests.length>requestCount);
   await comprobarRegionFiscal();
   await f.page.setViewportSize({width:width===390?1280:390,height:950});
   await f.page.evaluate(()=>{dt.columns.adjust();dt.responsive.recalc();});
   await comprobarRegionFiscal();
   await f.close();
  }
 }
 pass('capas_fiscales_y_comun_comparten_una_region_sin_duplicar_tabla_columnas_ni_datos');

 // Datos fiscales sintéticos de tamaño realista: los identificadores no deben
 // partirse como texto libre ni modificarse para conseguir una tabla compacta.
 for(const width of [1440,390]){
  f=await fixture({section:'fc_factura',width,fiscalIntegration:true,fiscalTypography:true});
  await f.page.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
  const snapshot=await f.page.evaluate(()=>{
   const table=dt.table().node(),columns=dt.settings()[0].aoColumns;
   const fields=['fc_factura_id','fc_factura_folio','com_cliente_rfc','fc_factura_fecha','fc_factura_uuid','estado'];
   const atoms=fields.map(field=>{
    const index=columns.findIndex(column=>column.mData===field),node=dt.cell(0,index).node(),style=getComputedStyle(node);
    const range=document.createRange();range.selectNodeContents(node);
    return {field,text:node.textContent,whiteSpace:style.whiteSpace,fontFamily:style.fontFamily,
     fontSize:parseFloat(style.fontSize),textOverflow:style.textOverflow,
     lines:node.getBoundingClientRect().width?range.getClientRects().length:0};
   });
   const actionCell=dt.cell(0,columns.findIndex(column=>column.mData==='acciones')).node();
   return {fontFamily:getComputedStyle(table).fontFamily,fontSize:getComputedStyle(table).fontSize,
    atoms,record:dt.row(0).data(),height:dt.row(0).node().getBoundingClientRect().height,
    actions:[...actionCell.querySelectorAll('a,button')].map(node=>({name:node.dataset.original,href:node.getAttribute('href'),text:node.textContent})),
    regions:document.querySelectorAll('#fc-invoice-list .iv-list-region,#fc-invoice-list .fc-list-scroll-region').length,
    nested:document.querySelectorAll('.iv-list-region .iv-list-region').length,
    pageOverflow:document.documentElement.scrollWidth>innerWidth+1};
  });
  const expected={fc_factura_id:'1',fc_factura_folio:'A-000523',com_cliente_rfc:'XAXX010101000',
   fc_factura_fecha:'2026-12-09 09:16:41',fc_factura_uuid:'00000000-0000-4000-8000-000000000523',estado:'ALTA'};
  assert(snapshot.fontFamily.includes('system-ui'),'Fuente fiscal inconsistente: '+snapshot.fontFamily);assert.equal(snapshot.fontSize,'14px');
  for(const atom of snapshot.atoms){
   assert.equal(atom.text,expected[atom.field]);assert.equal(atom.whiteSpace,'nowrap',atom.field+' puede fragmentarse');
   assert(atom.fontFamily.includes('system-ui'));assert(atom.fontSize>=13&&atom.fontSize<=14);
   assert.notEqual(atom.textOverflow,'ellipsis');assert(atom.lines<=1,atom.field+' se dividió en varias líneas');
  }
  assert.equal(snapshot.record.com_cliente_razon_social,'CLIENTE FICTICIO DE SERVICIOS PROFESIONALES Y MANTENIMIENTO GENERAL');
  assert.deepEqual(snapshot.actions.map(action=>action.name),['abrir','archivos','prefactura','mas']);
  assert(snapshot.actions.slice(0,3).every(action=>action.href.includes('session_id=QA')));
  assert(snapshot.height<=(width===1440?85:132),'Fila fiscal excesivamente alta: '+snapshot.height+'px en '+width);
  assert.equal(snapshot.regions,1);assert.equal(snapshot.nested,0);assert.equal(snapshot.pageOverflow,false);
  const visibleActions=f.page.locator('#fc-invoice-table tbody tr').first().locator('[data-original]:visible');
  if(width===1440)assert.equal(await visibleActions.count(),4,'Las cuatro acciones autorizadas deben verse en escritorio');
  else if(!(await visibleActions.count())){
   await f.page.locator('#fc-invoice-table tbody tr').first().locator('td.dtr-control').click();
   assert.equal(await f.page.locator('#fc-invoice-table tbody tr.child [data-original]:visible').count(),4,'El detalle debe conservar las acciones autorizadas cuando Responsive las oculta');
  }
  await f.page.screenshot({path:path.join(out,'tipografia-fiscal-'+width+'.png'),fullPage:true});
  await f.close();
 }
 pass('tipografia_fiscal_conserva_identificadores_completos_y_altura_legible_en_escritorio_y_movil');
 f=await fixture({section:'fc_factura',width:1440,fiscalIntegration:true,fiscalTypography:true,enabled:'0',restrictedTypography:true});
 assert.equal(await f.page.locator('.iv-list-table,.iv-list-number,.iv-list-identifier,.iv-list-folio').count(),0);
 assert.equal(await f.page.locator('#fc-invoice-table tbody tr').first().locator('a,button').count(),1);
 assert.equal(await f.page.locator('#fc-invoice-table tbody tr').first().locator('[data-original=abrir]').getAttribute('href'),'index.php?seccion=fc_factura&accion=consulta&registro_id=1&session_id=QA');
 assert.equal(await f.page.evaluate(()=>dt.row(0).data().fc_factura_folio),'A-000523');
 assert(!(await f.page.locator('#fc-invoice-table').evaluate(table=>getComputedStyle(table).fontFamily)).includes('system-ui'));
 pass('tipografia_desactivada_y_permiso_reducido_conservan_estilo_y_acciones_originales');await f.close();
 assert.deepEqual(errors,[]);assert.equal(external,0);assert.equal(operations,0);
 const report={estado:'PASS_LISTADOS_GENERALES_UI',casos:cases,solicitudes_externas:external,operaciones_fiscales:operations,errores_javascript:errors};console.log(JSON.stringify(report));await browser.close();
})().catch(error=>{console.error(error);process.exit(1);});
