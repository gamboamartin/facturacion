'use strict';
const fs=require('fs'),path=require('path'),assert=require('assert');
const {chromium}=require('/home/em3/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
(async()=>{
 const [root,out]=process.argv.slice(2),browser=await chromium.launch({executablePath:'/opt/google/chrome/chrome',headless:true,args:['--no-sandbox']});
 const cases=[],errors=[];let external=0;
 const configure=async page=>{
  page.on('pageerror',error=>errors.push(error.message));
  await page.route('**/*',route=>{
   const url=new URL(route.request().url());
   if(url.hostname!=='validaciones.test'){external++;return route.abort();}
   const modoPorAccion={procesos_validacion:'admin',consulta_validacion:'sin_revisor',enviar_validacion:'avisos_envio_factura'};
   const mode=url.searchParams.get('fixture')||modoPorAccion[url.searchParams.get('accion')];
   const file=url.pathname==='/index.php'?path.join(out,(mode||'missing')+'.html'):path.join(root,url.pathname);
   if(!fs.existsSync(file))return route.abort();
   return route.fulfill({body:fs.readFileSync(file),contentType:file.endsWith('.js')?'application/javascript':file.endsWith('.css')?'text/css':'text/html'});
  });
 };
 const page=await browser.newPage({viewport:{width:1440,height:1000}});await configure(page);
 const open=async(mode,hash='')=>{await page.goto('http://validaciones.test/index.php?fixture='+mode+hash);await page.waitForFunction(()=>document.querySelector('#fc-prefactura')?.dataset.pvReady==='1');assert.equal(await page.evaluate(()=>window.__pwned),undefined);};
 const pass=name=>cases.push(name), nav=id=>page.locator('[data-pv-workspace-link][href="#'+id+'"]');
 await open('admin');assert.equal(await page.locator('[data-pv-workspace-panel]:visible').count(),1);assert(await page.locator('#pv-config-editor').isVisible());assert.equal(await nav('pv-config-editor').getAttribute('aria-current'),'page');pass('area_unica_con_indicador_accesible');
 await nav('pv-config-catalogo').click();assert(await page.locator('#pv-config-catalogo').isVisible());await page.getByRole('link',{name:'Editar nueva versión',exact:true}).click();assert.equal(new URL(page.url()).searchParams.get('registro_id'),'1');assert(await page.locator('#pv-config-editor').isVisible());pass('editar_version_abre_disenador');
 const name=page.locator('[name="proceso[config][nombre]"]');await name.fill('Revisión preparada sin perder datos');const before=await page.locator('[data-pv-editor]').evaluate(form=>[...new FormData(form)]);
 for(const id of ['pv-config-politica','pv-config-revisores','pv-config-catalogo','pv-config-editor']){await nav(id).click();assert.equal(new URL(page.url()).hash,'#'+id);assert.equal(await page.locator('[data-pv-workspace-panel]:visible').count(),1);}
 assert.deepEqual(await page.locator('[data-pv-editor]').evaluate(form=>[...new FormData(form)]),before);pass('navegacion_hash_conserva_captura');
 await open('admin','#pv-config-politica');assert(await page.locator('#pv-config-politica').isVisible());assert.equal(await nav('pv-config-politica').getAttribute('aria-current'),'page');pass('enlace_directo_abre_area_solicitada');
 await open('admin','#pv-config-etapas');assert(await page.locator('#pv-config-editor').isVisible());assert(await page.locator('#pv-config-etapas').isVisible());pass('enlace_a_etapas_abre_sus_contenedores');
 const minimum=page.locator('[name="proceso[config][importe_min]"]');await minimum.evaluate(field=>{field.value='abc';field.closest('details').open=false;});
 await page.locator('[data-pv-editor]').evaluate(form=>form.requestSubmit());await page.waitForFunction(()=>document.activeElement?.name==='proceso[config][importe_min]');assert(await minimum.isVisible());assert.equal(await minimum.evaluate(field=>field.closest('details').open),true);await minimum.fill('');pass('error_en_condiciones_avanzadas_abre_detalle_y_enfoca');
 const stage=page.locator('[data-pv-stage]').nth(1),stageName=stage.locator('input[name$="[nombre]"]');await stageName.fill('');await stage.locator('[data-pv-toggle-stage]').click();assert.equal(await stageName.isVisible(),false);await nav('pv-config-catalogo').click();
 await page.locator('[data-pv-editor]').evaluate(form=>form.requestSubmit());await page.waitForFunction(()=>document.activeElement?.name==='proceso[config][etapas][1][nombre]');assert(await page.locator('#pv-config-editor').isVisible());assert(await stageName.isVisible());assert.equal(await stage.locator('[data-pv-toggle-stage]').getAttribute('aria-expanded'),'true');pass('error_oculto_abre_area_etapa_y_enfoca_campo');
 await page.evaluate(()=>{window.__submitted=[];document.addEventListener('submit',event=>{event.preventDefault();window.__submitted.push(new FormData(event.target).get('op'));},true);});
 await nav('pv-config-politica').click();await page.locator('#pv-config-politica').getByRole('button',{name:'Guardar política',exact:true}).click();assert.deepEqual(await page.evaluate(()=>window.__submitted),['guardar_politica']);assert.equal(await stageName.inputValue(),'');pass('politica_se_guarda_sin_enviar_editor_incompleto');
 await nav('pv-config-revisores').click();await page.locator('#pv-config-revisores [name=usuario_id]').selectOption('11');await page.locator('#pv-config-revisores').getByRole('button',{name:'Habilitar perfil para revisión',exact:true}).click();assert.deepEqual(await page.evaluate(()=>window.__submitted),['guardar_politica','habilitar_revisor']);pass('habilitar_revisor_es_formulario_independiente');
 const noJS=await browser.newContext({javaScriptEnabled:false,viewport:{width:1440,height:1000}}),fallback=await noJS.newPage();await configure(fallback);await fallback.goto('http://validaciones.test/index.php?fixture=admin');assert.equal(await fallback.locator('[data-pv-workspace-panel]:visible').count(),4);assert(await fallback.locator('#pv-config-editor [name="proceso[config][nombre]"]').isVisible());assert(await fallback.locator('#pv-config-politica [name=exigir_prefactura]').isVisible());assert(await fallback.locator('#pv-config-revisores [name=usuario_id]').isVisible());
 const fallbackEvidence=fallback.locator('[data-pv-evidence-config]').first();
 assert(!(await fallbackEvidence.locator('[data-pv-evidence-mode]').isVisible()));
 await fallbackEvidence.locator('[data-pv-evidence-min]').fill('2');
 assert.equal(await fallbackEvidence.locator('[data-pv-evidence-min]').inputValue(),'2');
 assert(!(await fallbackEvidence.locator('[data-pv-evidence-preview]').isVisible()));
 await noJS.close();pass('sin_javascript_todas_las_areas_accesibles');
 await open('versions');const active=page.locator('.pv-process-card').filter({has:page.locator('input[name=proceso_id][value="1"]')}),latest=page.locator('.pv-process-card').filter({has:page.locator('input[name=proceso_id][value="2"]')});assert.equal(await active.getByRole('button',{name:'Desactivar',exact:true}).count(),1);assert.equal(await active.getByRole('button',{name:'Activar',exact:true}).count(),0);assert.equal(await latest.getByRole('button',{name:'Activar',exact:true}).count(),1);assert.equal(await page.locator('.pv-process-card').filter({hasText:'OTRO'}).getByRole('button',{name:'Activar',exact:true}).count(),0);pass('version_activa_anterior_conserva_desactivar_y_solo_ultima_activar');
 await open('review');assert((await page.locator('#pv-next-title').innerText()).includes('Revisión comercial'));await page.getByRole('link',{name:'Ir a mi etapa',exact:true}).click();assert.equal(new URL(page.url()).hash,'#pv-stage-review-0');const blocked=page.locator('#pv-stage-review-1');assert((await blocked.innerText()).includes('Espera otra etapa'));assert((await blocked.innerText()).includes('Revisión comercial'));assert.equal(await blocked.locator('[data-pv-decision],[data-pv-upload]').count(),0);pass('siguiente_paso_y_dependencia_bloqueada_sin_acciones');
 await page.getByRole('link',{name:'Historial',exact:true}).click();assert.equal(await page.locator('#pv-review-history').evaluate(details=>details.open),true);await page.locator('#pv-review-document > summary').click();assert.equal(await page.locator('#pv-review-document').evaluate(details=>details.open),false);await page.getByRole('link',{name:'1 · Datos del documento',exact:true}).click();assert.equal(await page.locator('#pv-review-document').evaluate(details=>details.open),true);pass('enlaces_abren_documento_e_historial');
 await open('readonly');assert.equal(await page.locator('[data-pv-decision],[data-pv-upload],input[value=retirar_evidencia]').count(),0);assert.equal(await page.getByRole('link',{name:'Ir a mi etapa',exact:true}).count(),0);assert((await page.locator('#pv-next-title').innerText()).includes('Consulta el avance'));pass('consulta_sin_decisiones_ni_siguiente_paso_autorizado');
 // Approved UX change: show the captured document before any decision form.
 await open('review');assert(await page.locator('#pv-review-document').evaluate(documentPanel=>!!(documentPanel.compareDocumentPosition(document.querySelector('[data-pv-decision]'))&Node.DOCUMENT_POSITION_FOLLOWING)));assert(await page.locator('#pv-review-document').isVisible());pass('copia_visible_antes_de_decidir');
 await open('admin','#pv-config-editor');
 const check=key=>page.locator('[data-pv-check="'+key+'"]');
 const firstStage=page.locator('[data-pv-stage]').first(),evidenceMin=firstStage.locator('[data-pv-evidence-min]');
 assert.equal(await check('datos').getAttribute('data-pv-check-state'),'ok');
 await page.locator('[name="proceso[config][nombre]"]').fill('');assert.equal(await check('datos').getAttribute('data-pv-check-state'),'attention');
 await page.locator('[name="proceso[config][nombre]"]').fill('Proceso legible de laboratorio');assert.equal(await check('datos').getAttribute('data-pv-check-state'),'ok');
 await firstStage.locator('[data-pv-deps]').evaluate(select=>{select.options[0].selected=true;select.dispatchEvent(new Event('change',{bubbles:true}));});assert.equal(await check('dependencias').getAttribute('data-pv-check-state'),'attention');assert((await check('dependencias').innerText()).includes('ciclo'));
 await firstStage.locator('[data-pv-deps]').evaluate(select=>{for(const option of select.options)option.selected=false;select.dispatchEvent(new Event('change',{bubbles:true}));});assert.equal(await check('dependencias').getAttribute('data-pv-check-state'),'ok');
 await firstStage.locator('[data-pv-evidence-mode]').selectOption('obligatoria');
 await evidenceMin.fill('21');assert.equal(await check('evidencia').getAttribute('data-pv-check-state'),'attention');await evidenceMin.fill('1');assert.equal(await check('evidencia').getAttribute('data-pv-check-state'),'ok');
 assert.equal(await check('alcance').getAttribute('data-pv-check-state'),'attention');assert((await check('alcance').innerText()).includes('Revisión manual'));pass('checklist_detecta_incompletos_y_recupera_estado');
 assert.equal(await check('responsables').getAttribute('data-pv-check-state'),'attention');assert((await check('responsables').innerText()).includes('sin acceso'));
 await page.locator('[data-pv-stage]').nth(1).locator('select[data-pv-picker="responsables"]').evaluate(select=>{for(const option of select.options)option.selected=option.value==='11';select.dispatchEvent(new Event('change',{bubbles:true}));});assert.equal(await check('responsables').getAttribute('data-pv-check-state'),'ok');
 const activeFlag=page.locator('[name="proceso[activo]"]'),saveButton=page.locator('[data-pv-save]');
 assert.equal(await saveButton.innerText(),'Guardar inactivo');await activeFlag.check();assert.equal(await saveButton.innerText(),'Guardar y activar');await activeFlag.uncheck();assert.equal(await saveButton.innerText(),'Guardar inactivo');pass('checklist_responsables_sin_permiso_y_guardado_explicito');
 const evidenceMode=firstStage.locator('[data-pv-evidence-mode]');
 const previewRule=firstStage.locator('[data-pv-evidence-preview-rule]');
 const previewInstructions=firstStage.locator('[data-pv-evidence-preview-instructions]');
 const evidenceInstructions=firstStage.locator('[data-pv-evidence-instructions]');
 const instructions='Foto legible del soporte.\nAdjunta el folio <B> si corresponde.';
 const evidencePayload=()=>firstStage.evaluate(stage=>[...new FormData(stage.closest('form'))].filter(([name])=>name.startsWith('proceso[config][etapas][0][evidencia]')));
 await evidenceMode.selectOption('opcional');
 assert(!(await evidenceMin.isVisible()));
 assert((await previewRule.innerText()).includes('Puedes continuar sin adjuntos'));
 await evidenceInstructions.fill(instructions);
 assert.equal(await previewInstructions.textContent(),instructions);
 assert.equal(await previewInstructions.locator('b').count(),0);
 assert.deepEqual(await evidencePayload(),[
  ['proceso[config][etapas][0][evidencia][carga_prefactura]','revision'],
  ['proceso[config][etapas][0][evidencia][carga_factura]','revision'],
  ['proceso[config][etapas][0][evidencia][minimo]','0'],
  ['proceso[config][etapas][0][evidencia][instrucciones]',instructions]
 ]);
 await evidenceMode.selectOption('obligatoria');
 assert(await evidenceMin.isVisible());
 assert.equal(await evidenceMin.getAttribute('min'),'1');
 await evidenceMin.fill('0');
 assert(!(await evidenceMin.evaluate(field=>field.checkValidity())));
 await evidenceMin.fill('3');
 assert((await previewRule.innerText()).includes('un mínimo de 3 archivos'));
 assert.equal(new Map(await evidencePayload()).get('proceso[config][etapas][0][evidencia][minimo]'),'3');
 await firstStage.locator('select[name$="[carga_prefactura]"]').selectOption('solicitante');
 await firstStage.locator('select[name$="[carga_factura]"]').selectOption('ambos');
 const modosCarga=new Map(await evidencePayload());
 assert.equal(modosCarga.get('proceso[config][etapas][0][evidencia][carga_prefactura]'),'solicitante');
 assert.equal(modosCarga.get('proceso[config][etapas][0][evidencia][carga_factura]'),'ambos');
 for(const width of [1440,390]){
  await page.setViewportSize({width,height:900});
  const evidenceBlock=firstStage.locator('[data-pv-evidence-config]');
  const box=await evidenceBlock.boundingBox();
  assert(box.x+box.width<=width+1,'Configuración de evidencia fuera de pantalla');
  await evidenceBlock.screenshot({path:path.join(out,'configurar-evidencia-'+width+'.png')});
 }
 await page.setViewportSize({width:1440,height:1000});
 pass('evidencia_por_etapa_con_previsualizacion_y_envio');
 await open('versions','#pv-config-politica');
 const originOptions=page.locator('[name=politica_origen]'),originForm=page.locator('form').filter({has:originOptions.first()});
 // RF04 añade una política sin quitar las tres opciones existentes.
 assert.deepEqual(await originOptions.evaluateAll(options=>options.map(option=>option.value)),['conservar','coincidir','adenda','propuesta']);
 for(const width of [1440,390]){
  await page.setViewportSize({width,height:900});
  for(const rootFont of ['10px','16px']){
   await page.evaluate(font=>document.documentElement.style.fontSize=font,rootFont);
   for(const radio of await originOptions.all()){
    const box=await radio.boundingBox();assert(box.width>=14&&box.width<=24,'Radio con anchura de campo de texto: '+box.width);assert(box.height<=24);
    const text=await radio.locator('xpath=..').locator('strong').boundingBox();assert(text.x>=box.x+box.width&&text.x-box.x-box.width<=24,'Etiqueta separada del radio');assert(text.x+text.width<=width+1,'Etiqueta fuera de pantalla');
   }
   assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Desbordamiento en política con raíz '+rootFont);
   assert(await page.locator('.pv-setting-hint').last().evaluate(el=>parseFloat(getComputedStyle(el).fontSize)>=12),'Ayuda demasiado pequeña');
  }
  await page.screenshot({path:path.join(out,'politica-'+width+'.png'),fullPage:true});
 }
 for(const value of ['coincidir','adenda','propuesta','conservar']){await page.locator('[name=politica_origen][value='+value+']').check();assert.equal(await originForm.evaluate(form=>new FormData(form).get('politica_origen')),value);}
 assert.equal(await originForm.locator('[name=revisar_cambios]').isChecked(),false);assert.equal(await originForm.locator('[name=revision_configuracion]').inputValue(),'7');
 await page.locator('[name=politica_origen][value=conservar]').focus();await page.keyboard.press('ArrowDown');assert.equal(await page.locator('[name=politica_origen][value=coincidir]').isChecked(),true);
 pass('politica_origen_radios_compactos_sin_desbordamiento_y_configuracion_conservada');
 await page.evaluate(()=>document.documentElement.style.fontSize='');
 await page.setViewportSize({width:390,height:844});for(const id of ['pv-config-catalogo','pv-config-editor','pv-config-politica','pv-config-revisores']){await open('admin','#'+id);assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),id);}
 for(const mode of ['review','readonly','inbox']){await open(mode);assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),mode);}pass('configuracion_y_revision_operables_a_390_pixeles');
 await page.goto('http://validaciones.test/index.php?fixture=capture');
 await page.waitForFunction(()=>document.querySelector('[data-fcr-panel]')?.dataset.fcrReady==='1');
 await page.getByRole('button',{name:'Proponer ajuste',exact:true}).click();
 const proposalForm=page.locator('[data-fcr-proposal]');
 const adjustment=proposalForm.locator('[data-fcr-proposal-line]').first();
 await adjustment.getByRole('checkbox',{name:'Ajustar esta partida'}).check();
 await adjustment.locator('[name="partidas[57][cantidad]"]').fill('2');
 assert((await adjustment.locator('output').innerText()).includes('+100.00'));
 await proposalForm.locator('[name=motivo]').fill('Evidencia ficticia de la cantidad ajustada');
 await page.evaluate(()=>document.querySelector('[data-fcr-proposal]').addEventListener('submit',event=>{
  event.preventDefault();
  window.propuestaEnviada=Object.fromEntries(new FormData(event.target));
 }));
 assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'La captura de ajustes desborda la pantalla');
 await proposalForm.getByRole('button',{name:'Enviar propuesta a revisión'}).click();
 assert.deepEqual(await page.evaluate(()=>window.propuestaEnviada),{
  csrf:'a'.repeat(64),op:'proponer_ajuste',factura_id:'49',revision_prefactura:'7',huella_cobro:'b'.repeat(64),
  'partidas[57][cantidad]':'2','partidas[57][valor_unitario]':'100.000000','partidas[57][descuento]':'0.000000',
  motivo:'Evidencia ficticia de la cantidad ajustada'
 });
 await open('proposal');
 const proposalComparison=page.locator('#pv-review-proposal');
 const totalRow=proposalComparison.getByRole('table',{name:'Cambios propuestos por partida'}).getByRole('row').filter({hasText:'Total con impuestos'});
 assert.deepEqual(await totalRow.getByRole('cell').allTextContents(),['116.00','232.00','116.00']);
 assert((await proposalComparison.innerText()).includes('Evidencia ficticia de la cantidad ajustada'));
 assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'La revisión del ajuste desborda la pantalla');
 pass('propuesta_se_envia_separada_y_muestra_diferencias');
 await open('versions','#pv-config-politica');
 const reenvioOption=originForm.locator('[name=permitir_reenvio_original]');
 assert(!(await reenvioOption.isVisible()));
 await originForm.locator('[name=politica_origen][value=propuesta]').check();
 assert(await reenvioOption.isVisible());
 assert(!(await reenvioOption.isChecked()));
 await reenvioOption.check();
 assert.equal(await originForm.evaluate(form=>new FormData(form).get('permitir_reenvio_original')),'1');
 await originForm.locator('[name=politica_origen][value=coincidir]').check();
 assert(!(await reenvioOption.isVisible()));
 assert.equal(await originForm.evaluate(form=>new FormData(form).get('permitir_reenvio_original')),null);
 await open('versions_reenvio','#pv-config-politica');
 assert(await reenvioOption.isChecked());
 pass('reenvio_se_configura_en_politica_de_propuesta');

 await page.goto('http://validaciones.test/index.php?fixture=capture_returned');
 await page.waitForFunction(()=>document.querySelector('[data-fcr-panel]')?.dataset.fcrReady==='1');
 assert(await page.getByRole('button',{name:'Proponer ajuste',exact:true}).isVisible());
 await page.getByRole('button',{name:'Reenviar importes aprobados',exact:true}).click();
 const reenvioForm=page.locator('#fcr-reenviar-original form');
 const motivoReenvio=reenvioForm.getByRole('textbox',{name:'Motivo del reenvío'});
 assert(await motivoReenvio.evaluate(input=>document.activeElement===input));
 assert.equal(await motivoReenvio.getAttribute('minlength'),'20');
 assert.equal(await motivoReenvio.getAttribute('maxlength'),'500');
 assert.match(await reenvioForm.innerText(),/solicitud 25/);
 assert.match(await reenvioForm.innerText(),/timbrado seguirá bloqueado hasta la nueva aprobación/);
 assert.equal(await reenvioForm.locator('input:not([type=hidden])').count(),0);
 await motivoReenvio.fill('Conservar los importes tras comprobar el expediente');
 await reenvioForm.evaluate(form=>form.addEventListener('submit',event=>{
  event.preventDefault();
  window.reenvioEnviado=Object.fromEntries(new FormData(event.target));
 }));
 await reenvioForm.getByRole('button',{name:'Enviar a nueva revisión'}).click();
 assert.deepEqual(await page.evaluate(()=>window.reenvioEnviado),{
  csrf:'a'.repeat(64),op:'reenviar_original',factura_id:'49',revision_prefactura:'7',
  solicitud_devuelta_id:'25',huella_cobro:'b'.repeat(64),motivo:'Conservar los importes tras comprobar el expediente'
 });
 assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'El reenvío desborda la pantalla');
 await page.goto('http://validaciones.test/index.php?fixture=capture_returned_disabled');
 assert.equal(await page.getByRole('button',{name:'Reenviar importes aprobados',exact:true}).count(),0);
 assert(await page.getByRole('button',{name:'Proponer ajuste',exact:true}).isVisible());
 await open('reenvio_pending');
 assert.match(await proposalComparison.innerText(),/La solicitud 25 fue devuelta/);
 assert.match(await proposalComparison.innerText(),/Motivo del reenvío/);
 assert.equal(await proposalComparison.getByRole('table').count(),0);
 assert.match(await page.locator('.pv-mode-note').innerText(),/El timbrado requiere una nueva aprobación/);
 assert(await page.locator('select[name=decision] option[value=aprobar]').evaluate(option=>option.disabled));
 await page.getByRole('link',{name:'Historial',exact:true}).click();
 assert.match(await page.locator('#pv-review-history').innerText(),/Importes aprobados reenviados a revisión/);
 await open('reenvio_approved');
 assert.match(await page.locator('.pf-notice').first().innerText(),/La nueva aprobación confirmó los importes/);
 await page.getByRole('link',{name:'Historial',exact:true}).click();
 assert.match(await page.locator('#pv-review-history').innerText(),/Reenvío de importes aprobados autorizado/);
 pass('reenvio_solicita_revisar_importes_aprobados_sin_datos_editables');

 await page.goto('http://validaciones.test/index.php?fixture=factura_sin_revisor');
 assert.equal(await page.locator('[data-fcr-status]').innerText(),'Pendiente de asignación');
 assert.match(await page.locator('[data-fcr-panel]').innerText(),/timbrado sigue bloqueado/);
 assert.match(await page.getByRole('link',{name:/Reasignar revisores/}).getAttribute('href'),/registro_id=43/);
 await open('asignacion_admin','#pv-config-revisores');
 const cola=page.getByRole('region',{name:'Propuestas pendientes de asignación'});
 assert.match(await cola.innerText(),/FAC-TEST-043/);
 assert.match(await cola.innerText(),/Validación <fiscal>/);
 const expediente=new URL(await cola.getByRole('link',{name:'Abrir solicitud 43'}).getAttribute('href'),'http://validaciones.test');
 assert.equal(expediente.searchParams.get('accion'),'consulta_validacion');
 assert.equal(expediente.searchParams.get('registro_id'),'43');
 assert.equal(expediente.hash,'#pv-review-stages');
 assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
 pass('propuesta_sin_revisor_visible_en_factura_y_lista_administrativa');

 await open('sin_revisor');
 const reasignacion=page.getByRole('region',{name:'Reasignar revisores'});
 const reasignarForm=reasignacion.locator('form');
 assert.match(await page.locator('.pf-notice').first().innerText(),/Pendiente de asignación/);
 assert.match(await page.locator('.pv-mode-note').innerText(),/El timbrado requiere una nueva aprobación/);
 assert.equal(await page.locator('[data-pv-decision]').count(),0);
 await page.getByRole('link',{name:'Ir a la reasignación'}).click();
 assert.equal(new URL(page.url()).hash,'#pv-review-reasignar-0');
 assert.equal(await reasignarForm.getAttribute('method'),'post');
 assert.equal(new URL(await reasignarForm.getAttribute('action'),'http://validaciones.test').searchParams.get('accion'),'procesos_validacion');
 await reasignarForm.getByLabel('Revisor suplente 1',{exact:true}).selectOption('22');
 await reasignarForm.getByLabel('Revisor suplente 2',{exact:true}).selectOption('23');
 const motivoAsignacion='Disponibilidad confirmada de los revisores suplentes.';
 await reasignarForm.getByRole('textbox',{name:'Motivo de la reasignación',exact:true}).fill(motivoAsignacion);
 await reasignarForm.evaluate(form=>form.addEventListener('submit',event=>{
  event.preventDefault();
  window.reasignacionEnviada=[...new FormData(event.target)];
 }));
 await reasignarForm.getByRole('button',{name:'Guardar reasignación'}).click();
 assert.deepEqual(await page.evaluate(()=>window.reasignacionEnviada),[
  ['csrf','a'.repeat(64)],['op','reasignar_solicitud'],['solicitud_id','43'],['revision_solicitud','2'],
  ['etapa','REV'],['responsables[]','22'],['responsables[]','23'],['motivo',motivoAsignacion]
 ]);
 assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
 await page.getByRole('link',{name:'Historial',exact:true}).click();
 assert.match(await page.locator('#pv-review-history').innerText(),/Revisores reasignados/);
 assert.match(await page.locator('#pv-review-history').innerText(),/ID de revisores actuales · 22, 23/);
 await open('sin_revisor_consulta');
 assert.equal(await reasignarForm.count(),0);
 assert.equal(await page.getByText('Suplente A',{exact:true}).count(),0);
 assert.match(await page.locator('#pv-next-title').innerText(),/espera asignación/);
 await open('sin_candidatos');
 assert.equal(await reasignarForm.count(),0);
 assert.match(await reasignacion.getByRole('link',{name:'Habilitar acceso a revisores'}).getAttribute('href'),/#pv-config-revisores$/);
 pass('reasignacion_envia_cupos_y_motivo_solo_con_permiso');
 const eventosAviso=['asignacion','reasignacion','devolucion'];
 const checkboxAviso=evento=>page.locator('input[name="proceso[config][avisos]['+evento+']"]');
 for(const evento of eventosAviso){
  await open('admin','#pv-config-editor');
  for(const campo of eventosAviso)assert.equal(await checkboxAviso(campo).isChecked(),false);
  await checkboxAviso(evento).check();
  const editor=page.locator('[data-pv-editor]');
  await editor.evaluate(form=>form.addEventListener('submit',event=>{
   event.preventDefault();
   window.procesoEnviado=[...new FormData(event.currentTarget)];
  }));
  await editor.locator('[data-pv-save]').click();
  const enviado=await page.evaluate(()=>window.procesoEnviado);
  assert(enviado.some(([name,value])=>name==='op'&&value==='guardar_proceso'));
  assert.deepEqual(enviado.filter(([name])=>name.startsWith('proceso[config][avisos]')),[
   ['proceso[config][avisos]['+evento+']','1']
  ]);
  await open('avisos_'+evento,'#pv-config-editor');
  for(const campo of eventosAviso)assert.equal(await checkboxAviso(campo).isChecked(),campo===evento);
  assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
 }
 pass('avisos_por_evento_en_versiones_independientes');

 const avisos=page.locator('.rf04-notices');
 assert.equal(await avisos.count(),0);
 await open('avisos_prefactura');
 assert.equal(await avisos.count(),1);
 assert.equal(await avisos.getByRole('link').count(),0);
 await avisos.locator('summary').focus();
 await page.keyboard.press('Space');
 assert.equal(await avisos.getByRole('listitem').count(),3);
 assert(await avisos.getByText('FAC-LAB-<043>',{exact:false}).first().isVisible());
 await avisos.getByRole('link',{name:'Abrir solicitud 43',exact:true}).first().click();
 assert.equal(new URL(page.url()).searchParams.get('registro_id'),'43');
 await open('avisos_prefactura');
 await avisos.locator('summary').click();
 await avisos.getByRole('link',{name:'Abrir factura de la solicitud 44'}).click();
 assert.equal(new URL(page.url()).searchParams.get('factura_id'),'50');
 assert.equal(await avisos.count(),1);
 await avisos.locator('summary').click();
 assert.equal(await avisos.getByRole('listitem').count(),1);
 assert.match(await avisos.innerText(),/Propuesta devuelta para corrección/);
 await page.goto('http://validaciones.test/index.php?fixture=avisos_factura');
 await avisos.locator('summary').click();
 assert.equal(await avisos.getByRole('listitem').count(),1);
 assert.equal(await avisos.getByText('Propuesta reasignada',{exact:true}).count(),0);
 assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
 pass('avisos_abren_solicitud_o_factura_sin_duplicar');

 const panelUuid=page.locator('#fc-revision-documental');
 const enlaceCorreccion=panelUuid.getByRole('link',{name:'Abrir pantalla de cancelación',exact:true});
 for(const modo of ['factura_con_uuid','factura_con_uuid_sin_permiso','factura_con_uuid_cancelada']){
  await page.goto('http://validaciones.test/index.php?fixture='+modo);
  const cancelada = modo==='factura_con_uuid_cancelada';
  assert.equal(await panelUuid.locator('[data-fcr-status]').innerText(),cancelada?'Cancelada':'Corrección fiscal');
  assert.match(await panelUuid.locator('.fcr-guidance').innerText(),/corrección posterior al timbrado/);
  assert.equal(await panelUuid.getByRole('button',{name:/Proponer ajuste|Reenviar importes|Solicitar revisión/}).count(),0);
  assert.equal(await panelUuid.locator('form,[data-fcr-request],.fcr-amendment').count(),0);
  assert(await panelUuid.getByRole('link',{name:/Abrir revisión/}).isVisible());
  await panelUuid.getByRole('link',{name:/Ver evidencia/}).click();
  assert(await panelUuid.getByRole('link',{name:/Abrir expediente completo/}).isVisible());
  assert.equal(await enlaceCorreccion.count(),modo==='factura_con_uuid'?1:0);
  if(modo==='factura_con_uuid_sin_permiso')assert.match(await panelUuid.locator('.fcr-guidance').innerText(),/persona autorizada/);
  if(cancelada)assert.match(await panelUuid.locator('.fcr-guidance').innerText(),/comprobante sustituto/);
 }
 await page.setViewportSize({width:390,height:900});
 await page.goto('http://validaciones.test/index.php?fixture=factura_con_uuid');
 assert(await enlaceCorreccion.isVisible());
 assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
 const esPantallaDeCancelacion = url => url.hostname==='validaciones.test'
  && url.searchParams.get('seccion')==='fc_factura' && url.searchParams.get('accion')==='cancela';
 await page.route(esPantallaDeCancelacion,route=>route.fulfill({body:'Pantalla de cancelación simulada'}));
 const llegada=page.waitForRequest(request=>esPantallaDeCancelacion(new URL(request.url())));
 await enlaceCorreccion.click();
 const solicitudCorreccion=await llegada;
 assert.equal(solicitudCorreccion.method(),'GET');
 assert.equal(new URL(solicitudCorreccion.url()).searchParams.get('registro_id'),'49');
 pass('factura_con_uuid_orienta_a_correccion_segun_permiso');

 assert.deepEqual(errors,[]);assert.equal(external,0);const report={estado:'PASS_VALIDACIONES_UX',casos:cases,solicitudes_externas:external,errores_javascript:errors};fs.writeFileSync(path.join(out,'resultado.json'),JSON.stringify(report,null,2));console.log(JSON.stringify(report));await browser.close();
})().catch(error=>{console.error(error);process.exit(1);});
