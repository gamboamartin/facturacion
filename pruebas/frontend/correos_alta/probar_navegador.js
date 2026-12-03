'use strict';
const assert = require('assert').strict;
const fs = require('fs');
const {execFileSync} = require('child_process');
const {chromium} = require(process.env.PLAYWRIGHT_MODULE || '/home/em3/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
const path = require('path');
const root = path.resolve(__dirname, '../../..');
(async () => {
 const browser = await chromium.launch({headless:true,...(process.env.CHROME_PATH?{executablePath:process.env.CHROME_PATH}:{})});
 let requests = 0;
 try {
  for(const width of [1280,390,320]) {
   for(const scenario of ['normal','sin_js','sin_permiso']) {
    const context = await browser.newContext({viewport:{width,height:1000},javaScriptEnabled:scenario!=='sin_js'});
    const page = await context.newPage();
    const errors=[];page.on('pageerror',e=>errors.push(e.message));
    await page.route('**/*',route=>{
     const u=new URL(route.request().url());
     const resources={'/css/com_cliente/clientes.css':'css/com_cliente/clientes.css','/js/com_cliente/correos_alta.js':'js/com_cliente/correos_alta.js'};
     if(resources[u.pathname])return route.fulfill({contentType:u.pathname.endsWith('.css')?'text/css':'text/javascript',body:fs.readFileSync(root+'/'+resources[u.pathname],'utf8')});
     requests++;return route.abort();
    });
    const html=execFileSync('php',[__dirname+'/renderizar.php',root,scenario],{encoding:'utf8'});
    await page.setContent(html.replace('<head>','<head><base href="http://correos-alta.test/">'));
    assert.equal(await page.locator('form').count(),1);
    if(scenario==='sin_permiso') {assert.equal(await page.locator('[data-correos-alta]').count(),0);await context.close();continue;}
    assert.equal(await page.locator('input[name="cliente_correos_alta[]"]').count(),1);
    assert.equal(await page.locator('input[name="cliente_correo_token"]').inputValue(),'TOKEN-FICTICIO');
    const first=page.locator('input[type=email]').first();
    if(scenario==='sin_js') {
     assert.equal(await page.locator('[data-correo-agregar]').isVisible(),false);
     await first.fill('sinjs@example.test');
     assert.equal(await first.getAttribute('maxlength'),'195');
    }else{
     const add=page.locator('[data-correo-agregar]');await add.waitFor({state:'visible'});
     assert.equal(await first.getAttribute('maxlength'),'195');
     const address195='a'.repeat(64)+'@'+'b'.repeat(63)+'.'+'c'.repeat(61)+'.test';
     await first.fill(address195);assert.equal(await first.evaluate(e=>e.checkValidity()),true);
     await first.press('End');await first.press('x');assert.equal(await first.inputValue(),address195);
     await page.getByRole('button',{name:'Quitar correo 1',exact:true}).click();
     assert.equal(await first.inputValue(),'');assert.equal(await first.evaluate(e=>e.checkValidity()),true);
     await first.fill('cliente@example.test');
     await add.focus();await page.keyboard.press('Enter');
     const second=page.locator('input[type=email]').nth(1);
     assert.equal(await second.evaluate(e=>document.activeElement===e),true);
     await second.fill('CLIENTE@example.test');
     assert.equal(await second.evaluate(e=>e.checkValidity()),false,'Duplicados case insensitive');
     await second.fill('no-valido');assert.equal(await second.evaluate(e=>e.checkValidity()),false);
     await second.fill('otro@example.test');assert.equal(await second.evaluate(e=>e.checkValidity()),true);
     assert.match(await page.locator('[data-correos-contador]').textContent(),/^2 correos$/);
     await page.getByRole('button',{name:'Quitar correo 2',exact:true}).click();
     assert.equal(await page.locator('input[type=email]').count(),1);
     assert.equal(await first.evaluate(e=>document.activeElement===e),true);
     if(process.env.CAPTURAS_CORREOS_ALTA)await page.screenshot({path:path.join(process.env.CAPTURAS_CORREOS_ALTA,'alta-'+width+'.png'),fullPage:true});
     for(let i=1;i<10;i++)await add.click();
     assert.equal(await page.locator('input[type=email]').count(),10);assert.equal(await add.isDisabled(),true);
     assert.equal(await page.locator('[data-correo-fila] label').evaluateAll(es=>new Set(es.map(e=>e.htmlFor)).size),10);
     await page.getByRole('button',{name:'Quitar correo 10',exact:true}).click();assert.equal(await add.isEnabled(),true);
    }
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,'Ancho '+width);
    assert.deepEqual(errors,[]);
    await context.close();
   }
  }
  assert.equal(requests,0);
  console.log('PASS_CORREOS_ALTA_UI: 9 escenarios, teclado, móvil, sinJS, permisos, duplicados y límite10. Sin solicitudes externas.');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
