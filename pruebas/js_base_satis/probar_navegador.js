const fs=require('fs'),path=require('path');
const {chromium}=require(process.env.PLAYWRIGHT_MODULE||'/home/em3/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
(async()=>{
 const vendor=path.resolve(process.argv[2]),js=JSON.parse(fs.readFileSync(0,'utf8'));
 const browser=await chromium.launch({executablePath:process.env.CHROME_PATH||'/opt/google/chrome/chrome',headless:true,args:['--no-sandbox']});
 try{
  const context=await browser.newContext({serviceWorkers:'block'});let requests=0;
  await context.route('**/*',route=>{requests++;return route.abort();});
  const page=await context.newPage(),errores=[];page.on('pageerror',e=>errores.push(e.message));
  await page.setContent('<select id="adm_menu_id"><option value="5">Menu</option></select><select id="adm_seccion_id"></select><select id="adm_accion_id"></select>');
  await page.addScriptTag({content:fs.readFileSync(path.join(vendor,'gamboa.martin/template_1/node_modules/jquery/dist/jquery.min.js'),'utf8')});
  await page.evaluate(()=>{
   window.refreshes=[];window.calls=[];window.alertas=[];window.adm_seccion_id='12';window.adm_accion_id='23';
   window.alert=m=>alertas.push(m);console.log=()=>{};
   $.fn.selectpicker=function(action){refreshes.push([this.attr('id'),action]);return this;};
   $.ajax=options=>{
    calls.push(options);return {done(callback){window.lastDone=callback;callback(window.respuesta);return this;},fail(callback){window.lastFail=callback;return this;}};
   };
  });
  const check=(ok,msg)=>{if(!ok)throw Error(msg);};
  await page.addScriptTag({content:js.seccion});
  let r=await page.evaluate(()=>{window.respuesta={registros:[{adm_seccion_id:11,adm_menu_descripcion:'Seguridad',adm_seccion_descripcion:'Uno'},{adm_seccion_id:12,adm_menu_descripcion:'Seguridad',adm_seccion_descripcion:'Dos'}]};get_adm_seccion(5);return {url:calls.at(-1).url,type:calls.at(-1).type,text:$('#adm_seccion_id option').map((i,o)=>o.textContent).get(),value:$('#adm_seccion_id').val(),refresh:refreshes.at(-1)};});
  check(r.url==='index.php?seccion=adm_seccion&accion=get_adm_seccion&session_id=72&ws=1&adm_menu_id=5','Ruta real sección');check(r.type==='GET'&&r.text.join('|')==='Selecciona una Seccion|Seguridad Uno|Seguridad Dos'&&r.value==='12','Opciones reales sección');check(r.refresh.join('|')==='adm_seccion_id|refresh','Refresca sección');console.log('PASS_NAVEGADOR: evento_seccion_url_y_opciones');
  await page.addScriptTag({content:js.accion});
  r=await page.evaluate(()=>{window.respuesta={registros:[{adm_accion_id:23,adm_menu_descripcion:'Seguridad',adm_seccion_descripcion:'Usuarios',adm_accion_descripcion:'Alta'}]};get_adm_accion(12);return {url:calls.at(-1).url,text:$('#adm_accion_id option:last').text(),value:$('#adm_accion_id').val()};});
  check(r.url.endsWith('&adm_seccion_id=12')&&r.text==='Seguridad Usuarios Alta'&&r.value==='23','Acción seleccionable');console.log('PASS_NAVEGADOR: evento_accion_url_y_opciones');
  await page.addScriptTag({content:js.change});
  r=await page.evaluate(()=>{window.respuesta={registros:[]};$('#adm_menu_id').val('5').trigger('change');return {url:calls.at(-1).url,total:$('#adm_seccion_id option').length};});
  check(r.url.endsWith('&adm_menu_id=5')&&r.total===1,'Change nativo y respuesta vacía');console.log('PASS_NAVEGADOR: change_dispara_evento_y_refresca');
  r=await page.evaluate(()=>{lastFail({},'fallo ficticio','sin red');return alertas;});check(r.at(-1)==='Error al ejecutar','Aviso fail real');console.log('PASS_NAVEGADOR: fail_genera_aviso_sintetico');
  await page.addScriptTag({content:fs.readFileSync(path.join(vendor,'gamboa.martin/js_base/src/base.js'),'utf8')});
  r=await page.evaluate(()=>{history.replaceState(null,'','about:blank?session_id=72&nombre=Ana+Maria');return {nombre:getParameterByName('nombre'),url:get_url('cliente','lista',{id:7})};});
  check(r.nombre==='Ana Maria'&&r.url==='index.php?seccion=cliente&accion=lista&ws=1&session_id=72&id=7','URL helper original');console.log('PASS_NAVEGADOR: base_js_parametro_y_url');
  r=await page.evaluate(()=>({a:new_option_sl('Texto',7),b:add_option('Otra',8,['codigo'],{codigo:'ABC'})}));check(r.a==='<option value ="7">Texto</option>'&&r.b==='<option value ="8" data-codigo=ABC >Otra</option>','Helpers options');console.log('PASS_NAVEGADOR: base_js_options_datos');
  r=await page.evaluate(()=>{const cols=[{title:'Nombre'}],nuevo=check_column(cols,true);return {original:cols.length,nuevo:nuevo.length,single:check(false),multi:check(true)};});check(r.original===1&&r.nuevo===2&&r.single.select.style==='single'&&r.multi.select.style==='multi','Selección tabla original');console.log('PASS_NAVEGADOR: base_js_check_column_sin_mutar');
  check(requests===0,'Sin peticiones reales');check(errores.length===0,'Sin errores inesperados de JavaScript: '+errores.join('; '));console.log('PASS_NAVEGADOR: sin_red_real');
 }finally{await browser.close();}
})().catch(e=>{console.error(e.stack);process.exit(1);});
