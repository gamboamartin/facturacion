'use strict';
const fs=require('fs'),assert=require('assert').strict;
const {chromium}=require(process.env.PLAYWRIGHT_MODULE||'/home/em3/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
const input=JSON.parse(fs.readFileSync(0,'utf8')),token='a'.repeat(32),cases=[];
const data=()=>({serie:'DEMO',folio:'A-<img src=x onerror=alert(1)>',intento:token,estado:'revision_requerida',codigo:'INCIERTO',mensaje:'No se ha confirmado la no emisión.',motivo:'Requiere revisión externa documentada.',uuid:'',ocupada:false,puede_reinicializar:false,puede_autorizar_excepcion:true,evidencia:{confirmado_no_emitido:false},historial:[]});
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.CHROME_PATH||'/opt/google/chrome/chrome'});let external=0;
 async function fixture(opts={}){
  const page=await browser.newPage({viewport:{width:opts.width||1280,height:1000}});const calls=[],errors=[];page.on('pageerror',e=>errors.push(e.message));
  await page.route('**/*',async route=>{
   const u=new URL(route.request().url());if(u.origin!=='http://recuperacion.test'){external++;return route.abort();}
   if(route.request().method()==='GET'&&u.pathname==='/index.php'){
    const body=opts.permission===false?input.html_sin_permiso:input.html;
    return route.fulfill({contentType:'text/html',body:'<!doctype html><html lang="es"><head><meta charset="utf-8"><style>body{font:14px Arial;padding:20px;max-width:1000px;margin:auto}textarea{width:100%;box-sizing:border-box}button{min-height:40px;margin:10px 0}label{display:block;margin:10px 0}dt{font-weight:bold;margin-top:8px}dd{margin:4px 0;overflow-wrap:anywhere}section{padding:16px;border:1px solid #ddd;border-radius:10px;margin:16px 0}code{user-select:text}</style></head><body>'+body+'</body></html>'});
   }
   if(route.request().method()==='GET'&&u.pathname==='/js/fc_factura/recuperacion-timbrado.js')return route.fulfill({contentType:'text/javascript',body:fs.readFileSync(input.script,'utf8')});
   if(route.request().method()==='POST'&&u.pathname==='/index.php'){
    const body=Object.fromEntries(new URLSearchParams(route.request().postData()));calls.push(body);
    if(body.recuperacion_operacion==='consultar')return route.fulfill({contentType:'application/json',body:JSON.stringify({ok:true,datos:{...data(),...(opts.extra||{})}})});
    if(opts.delay)await new Promise(r=>setTimeout(r,opts.delay));
    if(opts.fail)return route.fulfill({status:422,contentType:'application/json',body:JSON.stringify({ok:false,mensaje:'SQL SECRET NO MOSTRAR'})});
    return route.fulfill({contentType:'application/json',body:JSON.stringify({ok:true,datos:{...data(),estado:'preparando',excepcion_autorizada:true,puede_autorizar_excepcion:false}})});
   }
   return route.abort();
  });
  await page.goto('http://recuperacion.test/index.php?seccion=fc_factura&accion=modifica');await page.locator('[data-fc-recuperacion]').evaluate(e=>e.open=true);
  await page.locator('[data-recuperacion-consultar]').click();await page.locator('[data-recuperacion-resultado]').waitFor({state:'visible'});
  return {page,calls,errors};
 }
 try{
  for(const width of [1280,390]){
   const f=await fixture({width});
   assert.equal(await f.page.locator('[data-recuperacion-excepcion]').isVisible(),true);
   assert.equal(await f.page.locator('[data-recuperacion-confirmacion]').isVisible(),false,'No confundir con rechazo confirmado');
   assert.match(await f.page.locator('[data-recuperacion-datos]').textContent(),new RegExp(token));assert.equal(await f.page.locator('[data-recuperacion-datos] img').count(),0);
   await f.page.locator('[data-recuperacion-motivo]').fill('Revisión externa documentada; acepto el riesgo de duplicidad.');
   const check=f.page.locator('[data-recuperacion-aceptar-riesgo]');await check.focus();await f.page.keyboard.press('Space');
   const button=f.page.locator('[data-recuperacion-autorizar]');assert.equal(await button.isEnabled(),true);await button.focus();await f.page.keyboard.press('Enter');
   await f.page.waitForFunction(()=>document.querySelector('[data-recuperacion-aviso]').textContent.includes('Autorización registrada'));
   assert.equal(f.calls.length,2);assert.equal(f.calls[1].recuperacion_operacion,'autorizar_excepcion');assert.equal(f.calls[1].confirmar,'1');assert.equal(f.calls[1].aceptar_riesgo,'1');assert.equal(f.calls[1].intento,token);
   assert.equal(await f.page.locator('[data-recuperacion-excepcion]').isVisible(),false);assert.match(await f.page.locator('[data-recuperacion-aviso]').textContent(),/No se envió al PAC/);assert.doesNotMatch(await f.page.locator('[data-recuperacion-aviso]').textContent(),/rechazo confirmado/i);assert.deepEqual(f.errors,[]);
   await f.page.close();cases.push('teclado_excepcion_segura_'+width);
  }
  for(const extra of [{puede_autorizar_excepcion:false},{puede_autorizar_excepcion:'true'},{evidencia:{confirmado_no_emitido:true}},{uuid:'FISCAL'},{ocupada:true},{intento:token+'\n'},{intento:'A'.repeat(32)},{intento:[token]}]){
   const f=await fixture({extra});assert.equal(await f.page.locator('[data-recuperacion-excepcion]').isVisible(),false);await f.page.close();
  }cases.push('elegibilidad_fiscal_y_evidencia_estrictas');
  {const f=await fixture({permission:false});assert.equal(await f.page.locator('[data-recuperacion-excepcion]').count(),0);await f.page.close();cases.push('sin_permiso_no_hay_formulario_excepcional');}
  {const f=await fixture();await f.page.locator('[data-recuperacion-aceptar-riesgo]').check();for(const reason of ['corto','a'.repeat(401),'a'.repeat(20)+'\n','a'.repeat(20)+'\u200b']){await f.page.locator('[data-recuperacion-motivo]').evaluate((e,value)=>{e.value=value;e.dispatchEvent(new Event('input',{bubbles:true}));},reason);assert.equal(await f.page.locator('[data-recuperacion-autorizar]').isDisabled(),true);}assert.equal(f.calls.length,1);await f.page.close();cases.push('motivo_limites_y_controles_unicode');}
  {const f=await fixture({delay:200});await f.page.locator('[data-recuperacion-motivo]').fill('Motivo de revisión externa documentada para la autorización.');await f.page.locator('[data-recuperacion-aceptar-riesgo]').check();await f.page.locator('[data-recuperacion-autorizar]').evaluate(b=>{b.click();b.click();});await f.page.waitForFunction(()=>document.querySelector('[data-recuperacion-aviso]').textContent.includes('Autorización registrada'));assert.equal(f.calls.length,2);await f.page.close();cases.push('doble_click_una_autorizacion');}
  {const f=await fixture({fail:true});await f.page.locator('[data-recuperacion-motivo]').fill('Motivo de revisión externa documentada para la autorización.');await f.page.locator('[data-recuperacion-aceptar-riesgo]').check();await f.page.locator('[data-recuperacion-autorizar]').click();await f.page.waitForFunction(()=>!document.querySelector('[data-recuperacion-consultar]').disabled);assert.equal(await f.page.locator('[data-recuperacion-resultado]').isVisible(),false);assert.equal(await f.page.locator('[data-recuperacion-aceptar-riesgo]').isChecked(),false);assert.doesNotMatch(await f.page.locator('[data-recuperacion-aviso]').textContent(),/SECRET/);assert.equal(f.calls.length,2);await f.page.close();cases.push('error_restablece_confirmacion_y_no_reutiliza_token');}
  assert.equal(external,0);console.log(JSON.stringify({estado:'PASS_UI_EXCEPCION_TIMBRADO',casos:cases.length,pruebas:cases,red_real:0,pac:0,bd:0,navegador_real:true}));
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
