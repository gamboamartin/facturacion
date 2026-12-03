'use strict';
const assert=require('assert').strict;
const fs=require('fs');
const path=require('path');
const {execFileSync}=require('child_process');
const {chromium}=require(process.env.PLAYWRIGHT_MODULE||'/home/em3/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
const root=path.resolve(__dirname,'../../..');
function stub(section){return `
(()=>{
 const handlers={};let current=[1,2];let total=4;
 const params={filtros_avanzados:{'rango-fechas':{campo1:'2026-12-01',campo2:'2026-12-03'},filtro:{'${section}.folio':'A-','${section}.total':'20','com_cliente.rfc':'XAXX010101000'}},search:{value:'aplicado'}};
 const dt={page:{info:()=>({recordsDisplay:total})},ajax:{params:()=>params},rows:()=>({every(callback){current.forEach((id,index)=>callback.call({data:()=>({'${section}_id':id,'${section}_folio':'A-'+id}),node:()=>document.querySelectorAll('#fc-invoice-table tbody tr')[index]}));}})};
 window.jQuery=()=>({DataTable:()=>dt,on(events,cb){events.split(' ').forEach(e=>(handlers[e.split('.')[0]]??=[]).push(cb));return this;}});
 jQuery.fn={dataTable:{isDataTable:()=>true}};
 window.qa={responsive(){(handlers['responsive-resize']||[]).forEach(fn=>fn());},draw(ids,count){current=ids;total=count;document.querySelector('#fc-invoice-table tbody').innerHTML=ids.map(id=>'<tr><td>A-'+id+'</td><td>Cliente ficticio</td></tr>').join('');(handlers.draw||[]).forEach(fn=>fn());},pre(){(handlers.preXhr||[]).forEach(fn=>fn());}};
})();`}
(async()=>{
 const browser=await chromium.launch({headless:true,...(process.env.CHROME_PATH?{executablePath:process.env.CHROME_PATH}:{})});
 let checks=0,external=0;const heights=[];
 try{
  for(const section of ['fc_factura','fc_nota_credito','fc_complemento_pago'])for(const width of [1280,390,320]){
   const page=await browser.newPage({viewport:{width,height:1100}});const requests=[];let step=0;
   page.on('dialog',dialog=>dialog.accept());
   await page.route('**/*',async route=>{
    const url=new URL(route.request().url());
    if(url.pathname==='/')return route.fulfill({contentType:'text/html',body:html});
    if(url.pathname==='/css/documentos/descarga-masiva.css'||url.pathname==='/js/documentos/descarga-masiva.js')return route.fulfill({contentType:url.pathname.endsWith('.css')?'text/css':'text/javascript',body:fs.readFileSync(root+url.pathname,'utf8')});
    if(url.pathname==='/index.php'){
     const body=route.request().postDataJSON();requests.push({body,op:url.searchParams.get('op')});
     const base={token:'QA-TOKEN',estado:'pendiente',total:3,procesados:0,correctos:0,parciales:0,fallidos:0,porcentaje:0,resultados:[],descarga_disponible:false};
     let job={...base};
     if(body&&body.op==='procesar'){
      step++;job={...base,estado:step===1?'procesando':'listo',procesados:step===1?1:3,correctos:step===1?1:2,parciales:step===1?0:1,porcentaje:step===1?33:100,descarga_disponible:step>1,resultados:[{id:1,folio:'<img src=x onerror=alert(1)>',estado:'correcto',situacion_fiscal:'sin_timbrar',archivos:['xml','pdf'],errores:{}}]};
      if(step>1)job.resultados.push({id:2,folio:'A-2',estado:'parcial',archivos:['xml'],errores:{pdf:'PDF_NO_DISPONIBLE'}});
     }
     return route.fulfill({contentType:'application/json',body:JSON.stringify({ok:true,trabajo:job})});
    }
    external++;return route.abort();
   });
   let html=execFileSync('php',[__dirname+'/renderizar.php',root,section],{encoding:'utf8'});
   html=html.replace('<head>','<head><base href="http://bulk.test/">').replace('</head>','<script>'+stub(section)+'</script></head>');
   await page.goto('http://bulk.test/');await page.locator('[data-fc-bulk]').waitFor({state:'visible'});
   const options=page.locator('[data-bulk-options]');const toggle=options.locator(':scope > summary');
   assert.equal(await options.evaluate(e=>e.open),false,'Opciones plegadas por defecto');
   const collapsedHeight=(await page.locator('[data-fc-bulk]').boundingBox()).height;
   assert.ok(collapsedHeight<=(width>650?90:140),'Barra compacta '+collapsedHeight);
   heights.push({section,width,closed:collapsedHeight});
   if(process.env.CAPTURAS_DESCARGA_MASIVA&&section==='fc_factura')await page.locator('[data-fc-bulk]').screenshot({path:path.join(process.env.CAPTURAS_DESCARGA_MASIVA,'bulk-closed-'+width+'.png')});
   await toggle.focus();await page.keyboard.press('Enter');assert.equal(await options.evaluate(e=>e.open),true,'Teclado abre opciones');
   if(width>650)assert.ok((await page.locator('[data-bulk-controls]').boundingBox()).height<=230,'Opciones compactas');
   if(process.env.CAPTURAS_DESCARGA_MASIVA&&section==='fc_factura')await page.locator('[data-fc-bulk]').screenshot({path:path.join(process.env.CAPTURAS_DESCARGA_MASIVA,'bulk-options-'+width+'.png')});
   await page.locator('input[data-bulk-id="1"]').focus();await page.keyboard.press('Space');
   assert.equal(await page.locator('[data-bulk-count]').textContent(),'1 seleccionado');
   await toggle.click();assert.equal(await options.evaluate(e=>e.open),false);
   await page.locator('input[data-bulk-id="2"]').check();assert.equal(await options.evaluate(e=>e.open),false,'Seleccionar fila no despliega opciones');
   await page.locator('input[data-bulk-id="2"]').uncheck();
   assert.equal(await page.locator('input[data-bulk-id="1"]').isChecked(),true,'Cerrar conserva selección');
   await toggle.focus();await page.keyboard.press('Enter');
   await page.evaluate(()=>{document.querySelector('#fc-invoice-table tbody tr td').style.display='none';qa.responsive();});
   assert.equal(await page.locator('input[data-bulk-id="1"]').isVisible(),true,'Checkbox sigue visible al colapsar columna');
   assert.equal(await page.locator('input[data-bulk-id="1"]').isChecked(),true);
   await page.evaluate(()=>{document.querySelector('#fc-invoice-table tbody tr td').style.display='';qa.responsive();});
   assert.equal(await page.locator('#fc-invoice-table tbody tr').first().locator('td').first().locator('input[data-bulk-id="1"]').isChecked(),true,'Vuelve a primera columna sin perder selección');
   assert.equal(await page.locator('input[data-bulk-id="1"]').count(),1);
   await page.locator('[data-bulk-page]').click();assert.equal(await page.locator('[data-bulk-count]').textContent(),'2 seleccionados');
   await page.evaluate(()=>qa.draw([3],4));await page.locator('input[data-bulk-id="3"]').check();
   assert.equal(await page.locator('[data-bulk-count]').textContent(),'3 seleccionados');
   await toggle.click();await page.locator('[data-bulk-start]').click();await page.locator('[data-bulk-download]').waitFor({state:'visible'});
   assert.equal(await options.evaluate(e=>e.open),false);assert.equal(await page.locator('[data-bulk-progress]').isVisible(),true,'Progreso fuera del panel plegado');
   await toggle.click();
   assert.deepEqual(requests[0].body.ids,[1,2,3]);assert.equal(requests[0].body.csrf,'QA-CSRF');
   assert.equal(requests[0].body.filtros.folio,'A-');assert.equal(requests[0].body.filtros.busqueda,'aplicado');
   assert.equal(requests.filter(r=>r.op==='procesar').length,2);
   assert.equal(await page.locator('[data-bulk-results] tr').count(),2);
   assert.equal(await page.locator('[data-bulk-results] img').count(),0);
   assert.match(await page.locator('[data-bulk-results]').textContent(),/PDF no disponible/);
   assert.match(await page.locator('[data-bulk-results]').textContent(),/Sin timbrar/);
   assert.match(await page.locator('[data-bulk-download]').getAttribute('href'),/op=descargar/);
   assert.equal(await page.locator('[data-bulk-progress]').getAttribute('value'),'100');
   await page.locator('[name=fc_bulk_scope][value=filtrados]').check();await page.evaluate(()=>qa.draw([3],1));
   assert.equal(await page.locator('[data-bulk-count]').textContent(),'1 resultado filtrado');
   await page.evaluate(()=>qa.draw([3],1001));
   assert.equal(await page.locator('[data-bulk-start]').isDisabled(),true);
   await page.evaluate(()=>qa.pre());assert.equal(await page.locator('[name=fc_bulk_scope][value=manual]').isChecked(),true);
   assert.equal(await page.locator('[data-bulk-start]').isDisabled(),true);
   await page.evaluate(()=>qa.draw([1,2],4));
   await page.locator('[name=fc_bulk_scope][value=filtrados]').check();
   await page.locator('#folio').fill('PENDIENTE');assert.equal(await page.locator('[name=fc_bulk_scope][value=manual]').isChecked(),true);
   await page.locator('[name=fc_bulk_scope][value=filtrados]').check();
   await page.locator('[data-bulk-start]').click();
   await page.waitForFunction(()=>document.querySelector('[data-bulk-message]').textContent.includes('lista'));
   const filtered=requests.filter(r=>r.body&&r.body.op==='iniciar').at(-1).body;
   assert.equal(filtered.seleccion,'filtrados');assert.deepEqual(filtered.ids,[]);assert.equal(filtered.filtros.folio,'A-');
   assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,'overflow '+section+' '+width);
   if(process.env.CAPTURAS_DESCARGA_MASIVA&&section==='fc_factura')await page.screenshot({path:path.join(process.env.CAPTURAS_DESCARGA_MASIVA,'bulk-'+width+'.png'),fullPage:true});
   await page.close();checks++;
  }
  for(const scenario of ['sin_permiso','sin_js']){
   const context=await browser.newContext({javaScriptEnabled:scenario!=='sin_js'});const page=await context.newPage();
   const html=execFileSync('php',[__dirname+'/renderizar.php',root,'fc_factura',scenario],{encoding:'utf8'});
   await page.setContent(html);assert.equal(await page.locator('[data-fc-bulk]').isVisible(),false);await context.close();checks++;
  }
  for(const scenario of ['denegado','html','ocupado','cancelar','recuperar']) {
   const page=await browser.newPage({viewport:{width:1000,height:1000}});let steps=0,cancelled=false;
   page.on('dialog',d=>d.accept());
   let html=execFileSync('php',[__dirname+'/renderizar.php',root,'fc_factura'],{encoding:'utf8'});
   html=html.replace('<head>','<head><base href="http://bulk.test/">').replace('</head>','<script>'+stub('fc_factura')+(scenario==='recuperar'?"sessionStorage.setItem('fc-bulk:fc_factura','RESTORE-TOKEN');":'')+'</script></head>');
   await page.route('**/*',async route=>{
    const u=new URL(route.request().url());
    if(u.pathname==='/')return route.fulfill({contentType:'text/html',body:html});
    if(u.pathname==='/css/documentos/descarga-masiva.css'||u.pathname==='/js/documentos/descarga-masiva.js')return route.fulfill({contentType:u.pathname.endsWith('.css')?'text/css':'text/javascript',body:fs.readFileSync(root+u.pathname,'utf8')});
    if(u.pathname!=='/index.php'){external++;return route.abort();}
    const body=route.request().method()==='POST'?route.request().postDataJSON():{};
    const op=body.op||u.searchParams.get('op');
    if(scenario==='denegado')return route.fulfill({status:403,contentType:'application/json',body:JSON.stringify({ok:false,error:'No tienes permiso para descargar estos archivos.',codigo:'PERMISO'})});
    if(scenario==='html')return route.fulfill({contentType:'text/html',body:'<h1>Inicia sesión</h1>'});
    const job={token:scenario==='recuperar'?'RESTORE-TOKEN':'QA-TOKEN',estado:'pendiente',total:2,procesados:0,porcentaje:0,resultados:[],descarga_disponible:false};
    if(op==='cancelar'){cancelled=true;job.estado='cancelado';}
    if(op==='procesar'){
     steps++;
     if(scenario==='ocupado'&&steps===1){job.ocupado=true;}
     else if(scenario==='cancelar'){
      await new Promise(r=>setTimeout(r,300));job.estado=cancelled?'cancelado':'procesando';
     }else{job.estado='listo';job.procesados=2;job.porcentaje=100;job.descarga_disponible=true;}
    }
    return route.fulfill({contentType:'application/json',body:JSON.stringify({ok:true,trabajo:job})});
   });
   await page.goto('http://bulk.test/');
   if(scenario==='recuperar'){
    await page.locator('[data-bulk-resume]').waitFor({state:'visible'});await page.locator('[data-bulk-resume]').click();
   }else{await page.locator('[data-bulk-options] > summary').click();await page.locator('[data-bulk-page]').click();await page.locator('[data-bulk-options] > summary').click();await page.locator('[data-bulk-start]').click();}
   if(scenario==='denegado'||scenario==='html'){
    await page.locator('[data-bulk-message].is-error').waitFor();assert.equal(await page.locator('[data-bulk-options]').evaluate(e=>e.open),true,'Error abre opciones');assert.equal(await page.locator('[data-bulk-start]').isEnabled(),true);assert.equal(await page.locator('[data-bulk-download]').isVisible(),false);
   }else if(scenario==='cancelar'){
    await page.locator('[data-bulk-cancel]').click();await page.waitForFunction(()=>document.querySelector('[data-bulk-continuity]').textContent.includes('cancelada'));assert.equal(cancelled,true);assert.equal(await page.locator('[data-bulk-download]').isVisible(),false);
   }else{await page.locator('[data-bulk-download]').waitFor({state:'visible'});assert.equal(steps,scenario==='ocupado'?2:1);}
   await page.close();checks++;
  }
  assert.equal(external,0);console.log('PASS_DESCARGA_MASIVA_UI: '+checks+' escenarios, selección/paginación, filtros aplicados, progreso, ZIP, ACL, móvil y texto seguro. Sin solicitudes externas.');console.log('ALTURAS_COMPACTO '+JSON.stringify(heights));
 }finally{await browser.close();}
})().catch(error=>{console.error(error);process.exit(1);});
