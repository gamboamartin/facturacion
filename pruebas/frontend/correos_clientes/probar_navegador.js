'use strict';
const assert = require('assert').strict;
const fs = require('fs');
const {execFileSync} = require('child_process');
const {chromium} = require(process.env.PLAYWRIGHT_MODULE || '/home/em3/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
const path = require('path');
const root = path.resolve(__dirname, '../../..');
(async () => {
 const browser = await chromium.launch({headless:true, ...(process.env.CHROME_PATH ? {executablePath:process.env.CHROME_PATH} : {})});
 let requests = 0;
 try {
  for (const caso of ['normal','vacio','consulta','error','exito']) {
   for (const width of [1280,390,320]) {
    const page = await browser.newPage({viewport:{width,height:1000}});
    await page.route('**/*', route => {
     const url = new URL(route.request().url());
     if (url.pathname === '/css/com_cliente/clientes.css') return route.fulfill({contentType:'text/css',body:fs.readFileSync(root+'/css/com_cliente/clientes.css','utf8')});
     requests++; return route.abort();
    });
    const html = execFileSync('php',[__dirname+'/renderizar.php',root,caso],{encoding:'utf8'});
    await page.setContent(html.replace('<head>','<head><base href="http://correos.test/">'));
    await page.locator('.com-cliente-mail-notice').waitFor();
    assert.equal(await page.locator('script,img').count(),0,'Escaped fixture payload');
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth),true,caso+' overflow '+width);
    assert.equal(await page.locator('form').count(),caso==='consulta'?0:caso==='vacio'?1:4);
    assert.equal(await page.locator('form:not([method="post"])').count(),0);
    assert.equal(await page.locator('form input[name="cliente_correo_token"]').count(),await page.locator('form').count());
    if(caso==='normal') {
     assert.equal(await page.locator('.com-cliente-mail-badge.is-active').count(),2);
     assert.equal(await page.locator('.com-cliente-mail-badge.is-inactive').count(),1);
     assert.equal(await page.locator('input[type=email]').getAttribute('maxlength'),'195');
     const address195 = 'a'.repeat(64)+'@'+'b'.repeat(63)+'.'+'c'.repeat(61)+'.test';
     assert.equal(address195.length,195);
     await page.locator('input[type=email]').fill(address195);
     assert.equal(await page.locator('input[type=email]').evaluate(e=>e.checkValidity()),true);
     await page.locator('input[type=email]').press('End');
     await page.locator('input[type=email]').press('x');
     assert.equal(await page.locator('input[type=email]').inputValue(),address195,'No permite el carácter 196');
     await page.locator('input[type=email]').fill('incorrecto');
     assert.equal(await page.locator('input[type=email]').evaluate(e=>e.checkValidity()),false);
     await page.locator('input[type=email]').fill('nuevo@example.test');
     assert.equal(await page.locator('input[type=email]').evaluate(e=>e.checkValidity()),true);
    }
    if (process.env.CAPTURAS_CORREOS && caso === 'normal') await page.screenshot({path:path.join(process.env.CAPTURAS_CORREOS, 'correos-'+width+'.png'),fullPage:true});
    if(caso==='error') assert.equal(await page.locator('[role=alert]').count(),1);
    if(caso==='exito') assert.equal(await page.locator('[role=status]').count(),1);
    await page.close();
   }
  }
  assert.equal(requests,0,'No external or fiscal requests');
  console.log('PASS_CORREOS_CLIENTES_UI: 15 escenarios, 1280/390/320, POST+CSRF, ACL consulta, estados, XSS y email. Sin solicitudes externas.');
 } finally { await browser.close(); }
})().catch(e=>{console.error(e);process.exit(1);});
