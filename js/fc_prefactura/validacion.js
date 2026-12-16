(() => {
'use strict';
const root=document.getElementById('fc-prefactura'); if(!root || root.dataset.pvReady)return; root.dataset.pvReady='1';
const correccion=root.querySelector('[data-pv-correccion]');
if(correccion){
 const motivo=correccion.querySelector('[name=motivo_cancelacion_id]');
 const campo=correccion.querySelector('[data-pv-correccion-uuid]');
 const uuid=campo.querySelector('input');
 const actualizar=()=>{
  const aplica=motivo.selectedOptions[0]?.dataset.satCodigo==='01';
  campo.hidden=!aplica;
  uuid.disabled=!aplica;
  uuid.required=aplica;
 };
 motivo.addEventListener('change',actualizar);
 actualizar();
}
const facturaPolicy=root.querySelector('[data-pv-factura-policy]');
if (facturaPolicy) {
 const mode=facturaPolicy.querySelector('[name="politica_origen"][value="propuesta"]');
 const option=facturaPolicy.querySelector('[data-pv-reenvio-option]');
 const reenvio=option.querySelector('input');
 const actualizarReenvio=()=>{
  option.hidden=!mode.checked;
  reenvio.disabled=!mode.checked;
 };
 facturaPolicy.addEventListener('change',event=>{
  if (event.target.name==='politica_origen') actualizarReenvio();
 });
 actualizarReenvio();
}
// Plain links remain usable without JavaScript. Enhancement presents one task at a time.
const workspace=root.querySelector('[data-pv-workspace]');
if(workspace){
 const panels=[...workspace.querySelectorAll('[data-pv-workspace-panel]')],links=[...workspace.querySelectorAll('[data-pv-workspace-link]')];
 const panelFor=hash=>{const id=hash.replace(/^#/,''),target=id?document.getElementById(id):null;return target?.closest('[data-pv-workspace-panel]');};
 const show=(panel,focus=false)=>{if(!panel)return;panels.forEach(item=>item.hidden=item!==panel);links.forEach(link=>{if(link.hash==='#'+panel.id)link.setAttribute('aria-current','page');else link.removeAttribute('aria-current');});if(focus){const title=panel.querySelector('h2');if(title){title.tabIndex=-1;title.focus({preventScroll:true});}panel.scrollIntoView({block:'start',behavior:'auto'});}};
 const fromHash=()=>show(panelFor(location.hash)||panels.find(panel=>panel.id===workspace.dataset.pvDefault)||panels[0]);
 workspace.addEventListener('click',event=>{const link=event.target.closest('[data-pv-workspace-link],[data-pv-open-workspace]');if(!link||!link.getAttribute('href').startsWith('#'))return;const panel=panelFor(link.hash);if(!panel)return;event.preventDefault();history.replaceState(null,'',link.hash);show(panel,true);});
 root.addEventListener('invalid',event=>{const panel=event.target.closest('[data-pv-workspace-panel]');if(panel)show(panel);},true);
 window.addEventListener('hashchange',fromHash);if(workspace.dataset.pvPosted==='1')show(panels.find(panel=>panel.id===workspace.dataset.pvDefault));else fromHash();
}
const revealDetails=targetOrHash=>{const target=typeof targetOrHash==='string'?document.getElementById(targetOrHash.replace(/^#/,'')):targetOrHash;if(!target||!root.contains(target))return;let ancestor=target;while(ancestor&&ancestor!==root){if(ancestor instanceof HTMLDetailsElement)ancestor.open=true;ancestor=ancestor.parentElement;}};
root.addEventListener('click',event=>{const link=event.target.closest('a[href^="#"]');if(link)revealDetails(link.hash);});
root.addEventListener('invalid',event=>revealDetails(event.target),true);
window.addEventListener('hashchange',()=>revealDetails(location.hash));revealDetails(location.hash);
let pickerNumber=0;
const pickers=new WeakMap();
const enhancePicker=select=>{
 let picker=pickers.get(select);
 if(!picker){
  const isUsers=select.dataset.pvPicker==='responsables', label=select.closest('label');
  const box=document.createElement('fieldset');box.className='pv-picker';box.dataset.pvPickerBox=select.dataset.pvPicker;
  const legend=document.createElement('legend');legend.textContent=isUsers?'Responsables':'Etapas que deben terminar antes';box.append(legend);
  const description=document.createElement('p');description.className='pv-muted';description.textContent=isUsers?'Marca una o varias personas. Puedes buscarlas por nombre o perfil.':'Marca las etapas previas. Sin selección, esta revisión puede comenzar en paralelo.';box.append(description);
  const searchLabel=document.createElement('label'), search=document.createElement('input');search.type='search';search.placeholder=isUsers?'Buscar persona o perfil…':'Buscar etapa…';search.id='pv-picker-'+(++pickerNumber);searchLabel.htmlFor=search.id;searchLabel.append(document.createTextNode(isUsers?'Buscar responsables':'Buscar dependencias'),search);box.append(searchLabel);
  const summary=document.createElement('p');summary.className='pv-picker-summary';summary.setAttribute('aria-live','polite');box.append(summary);
  const list=document.createElement('div');list.className='pv-picker-options';box.append(list);
  label.before(box);label.classList.add('pv-select-label');label.setAttribute('aria-hidden','true');select.classList.add('pv-select-source');select.setAttribute('aria-hidden','true');select.tabIndex=-1;
  const required=select.required;select.required=false;
  picker={box,search,summary,list,required,key:''};pickers.set(select,picker);
  search.addEventListener('input',()=>{for(const row of list.children)row.hidden=!row.textContent.toLocaleLowerCase().includes(search.value.trim().toLocaleLowerCase());});
  list.addEventListener('change',event=>{const checkbox=event.target;if(!(checkbox instanceof HTMLInputElement))return;const option=[...select.options].find(o=>o.value===checkbox.value);if(option){option.selected=checkbox.checked;select.dispatchEvent(new Event('change',{bubbles:true}));}});
 }
 const options=[...select.options], ownCode=select.closest('[data-pv-stage]')?.querySelector('[data-pv-code]')?.value.trim();
 const key=JSON.stringify(options.map(o=>[o.value,o.textContent,select.dataset.pvPicker==='dependencias'&&o.value===ownCode]));
 if(key!==picker.key){
  picker.key=key;picker.list.replaceChildren();
  options.forEach(option=>{const row=document.createElement('label');row.className='pv-choice';const input=document.createElement('input');input.type='checkbox';input.value=option.value;input.checked=option.selected;input.disabled=select.dataset.pvPicker==='dependencias'&&option.value===ownCode;const text=document.createElement('span');text.textContent=option.textContent+(input.disabled?' · esta etapa':'');row.append(input,text);picker.list.append(row);});
  if(!options.length){const empty=document.createElement('p');empty.className='pv-muted';empty.textContent='No hay opciones disponibles.';picker.list.append(empty);}
 }
 const selected=options.filter(o=>o.selected);
 for(const checkbox of picker.list.querySelectorAll('input'))checkbox.checked=selected.some(o=>o.value===checkbox.value);
 picker.summary.textContent=selected.length?selected.length+' seleccionado'+(selected.length===1?'':'s')+' · '+selected.map(o=>o.textContent).join(', '):(picker.required?'Selecciona al menos una persona.':'Sin dependencias · puede comenzar sin esperar.');
 picker.search.setCustomValidity(picker.required&&!selected.length?'Selecciona al menos un responsable.':'');
 for(const row of picker.list.children)row.hidden=!row.textContent.toLocaleLowerCase().includes(picker.search.value.trim().toLocaleLowerCase());
};
const editor=root.querySelector('[data-pv-editor]');
if(editor){
 const stages=editor.querySelector('[data-pv-stages]'), template=root.querySelector('#pv-stage-template'), preview=editor.querySelector('[data-pv-preview]');
 const documentTemplate=root.querySelector('#pv-document-template');
 const viewControls=editor.querySelector('[data-pv-stage-view-controls]'), toggleAll=editor.querySelector('[data-pv-toggle-all]');
 if(viewControls)viewControls.hidden=false;
 const collapseStage=(row,collapsed)=>{const fields=row.querySelector('[data-pv-stage-fields]'),toggle=row.querySelector('[data-pv-toggle-stage]');if(!fields||!toggle)return;row.dataset.pvCollapsed=collapsed?'1':'0';fields.hidden=collapsed;toggle.setAttribute('aria-expanded',collapsed?'false':'true');toggle.textContent=collapsed?'Editar etapa':'Resumir etapa';};
 // The checklist explains the draft; the server remains responsible for accepting it.
 const checklist=editor.querySelector('[data-pv-checklist]');
 const setCheck=(key,ok,message)=>{
  const item=checklist?.querySelector('[data-pv-check="'+key+'"]');if(!item)return;
  item.dataset.pvCheckState=ok?'ok':'attention';
  let text=item.querySelector('[data-pv-check-message]');
  if(!text){text=document.createElement('span');text.dataset.pvCheckMessage='';item.append(text);}
  text.textContent=message;
 };
 const validEvidenceMinimum=(input)=>{
  const count=Number(input.value);
  return /^(0|[1-9]\d*)$/.test(input.value)&&count>=Number(input.min)&&count<=Number(input.max);
 };
 const updateDocumentSettings=(group,rows)=>{
  const prefix=group.querySelector('[data-pv-evidence-min]').name.replace(/\[minimo\]$/,'');
  const codes=rows.map(row=>row.querySelector('[data-pv-document-field="codigo"]').value.toUpperCase());
  let required=0;
  let valid=true;
  rows.forEach((row,index)=>{
   const name=row.querySelector('[data-pv-document-field="nombre"]');
   const code=row.querySelector('[data-pv-document-field="codigo"]');
   const requirement=row.querySelector('[data-pv-document-field="obligatorio"]');
   for(const field of [name,code,requirement]){
    field.name=prefix+'[documentos]['+index+']['+field.dataset.pvDocumentField+']';
   }
   name.setCustomValidity(name.value.trim()?'':'Escribe el nombre del documento.');
   const duplicate=code.value!==''&&codes.indexOf(codes[index])!==codes.lastIndexOf(codes[index]);
   code.setCustomValidity(duplicate?'Los códigos de documento deben ser únicos en la etapa.':'');
   valid=valid&&name.validity.valid&&code.validity.valid;
   if(requirement.value==='1')required++;
   const remove=row.querySelector('[data-pv-document-remove]');
   remove.hidden=false;
   remove.setAttribute('aria-label','Quitar tipo de documento '+(name.value.trim()||index+1));
  });
  const add=group.querySelector('[data-pv-document-add]');
  add.hidden=false;
  add.disabled=rows.length>=20;
  add.textContent=add.disabled?'Máximo de 20 tipos alcanzado':'Agregar tipo de documento';
  return {valid,required};
 };
 const updateEvidence=(group)=>{
  const input=group.querySelector('[data-pv-evidence-min]');
  const count=Number(input.value);
  const rows=[...group.querySelectorAll('[data-pv-document-row]')];
  const byDocument=rows.length>0;
  const required=group.querySelector('[data-pv-evidence-mode]').value==='obligatoria';
  const minimumFields=group.querySelector('[data-pv-evidence-fields]');
  minimumFields.hidden=byDocument;
  minimumFields.dataset.pvEvidenceRequired=String(required);
  input.min=required?'1':'0';
  input.readOnly=byDocument||!required;
  group.querySelector('[data-pv-evidence-min-field]').hidden=!required;
  group.querySelector('[data-pv-evidence-min-help]').textContent='Indica un mínimo entero de 1 a 20 archivos.';
  group.querySelector('[data-pv-evidence-mode-field]').hidden=false;
  group.querySelector('[data-pv-evidence-preview]').hidden=false;
  const documents=updateDocumentSettings(group,rows);
  const valid=byDocument?documents.valid:validEvidenceMinimum(input);
  input.setCustomValidity(byDocument||valid?'':'Indica un mínimo entero de 1 a 20 archivos.');
  const amount=count+' archivo'+(count===1?'':'s');
  const instructions=group.querySelector('[data-pv-evidence-instructions]').value.trim();
  const summary=group.querySelector('[data-pv-evidence-summary]');
  const previewInstructions=group.querySelector('[data-pv-evidence-preview-instructions]');
  summary.hidden=false;
  previewInstructions.textContent=instructions;
  previewInstructions.hidden=!instructions;
  const previewRule=group.querySelector('[data-pv-evidence-preview-rule]');
  if(byDocument){
   const optional=rows.length-documents.required;
   const label=documents.required+' obligatorio'+(documents.required===1?'':'s')+' · '+optional+' opcional'+(optional===1?'':'es');
   summary.textContent=label;
   previewRule.textContent=documents.required
    ?'Adjunta al menos un archivo para cada documento obligatorio antes de aprobar.'
    :'Puedes aprobar sin adjuntos y aportar cualquiera de los documentos opcionales como respaldo.';
   return {valid,label,orderLabel:label,required:documents.required>0};
  }
  summary.textContent=required?(valid?'Mínimo '+amount:'Mínimo pendiente'):'Opcional';
  previewRule.textContent=required
   ?(valid?'Adjunta al menos '+amount+' para poder aprobar.':'Define cuántos archivos se necesitan para aprobar.')
   :'Puedes aprobar sin adjuntos. Si tienes respaldo, puedes adjuntarlo.';
  const label=required?(valid?'mínimo '+amount:'mínimo pendiente'):'evidencia opcional';
  return {valid,label,orderLabel:required&&valid?amount:label,required};
 };
 const update=()=>{
  const rows=[...stages.querySelectorAll('[data-pv-stage]')], codes=rows.map(r=>r.querySelector('[data-pv-code]').value.trim());
  let error='';const dependencies=new Map(), requirements=[];
  let evidenceValid=rows.length>0,evidenceRequired=0;
  rows.forEach((row,i)=>{
   row.querySelector('[data-pv-number]').textContent=String(i+1);
   row.querySelectorAll('[name]').forEach(el=>{el.name=el.name.replace(/\[etapas\]\[[^\]]+\]/,'[etapas]['+i+']');});
   const select=row.querySelector('[data-pv-deps]'), selected=[...select.selectedOptions].map(o=>o.value);
   select.replaceChildren(); codes.filter(Boolean).forEach(code=>{const option=new Option(code,code,false,selected.includes(code)); select.add(option);});
   selected.filter(code=>!codes.includes(code)).forEach(code=>select.add(new Option(code+' (no existe)',code,true,true)));
   dependencies.set(codes[i], [...select.selectedOptions].map(o=>o.value));
   row.querySelectorAll('[data-pv-picker]').forEach(enhancePicker);
   const toolbar=row.querySelector('[data-pv-stage-toolbar]'), fields=row.querySelector('[data-pv-stage-fields]'),toggle=row.querySelector('[data-pv-toggle-stage]');
   if(toolbar)toolbar.hidden=false;
   if(fields&&toggle){fields.id='pv-stage-fields-'+i;toggle.setAttribute('aria-controls',fields.id);collapseStage(row,row.dataset.pvCollapsed==='1');}

   const evidence=updateEvidence(row.querySelector('[data-pv-evidence-config]'));
   evidenceValid=evidenceValid&&evidence.valid;
   if(evidence.required)evidenceRequired++;
   requirements.push((codes[i]||'Etapa '+(i+1))+': '+evidence.orderLabel);
   const stageSummary=row.querySelector('[data-pv-stage-summary]');
   if(stageSummary){const name=row.querySelector('input[name$="[nombre]"]').value.trim()||codes[i]||'Etapa '+(i+1),responsables=row.querySelector('select[data-pv-picker="responsables"]').selectedOptions.length,deps=dependencies.get(codes[i])||[];stageSummary.textContent=name+' · '+responsables+' responsable'+(responsables===1?'':'s')+' · '+evidence.label+' · '+(deps.length?'espera '+deps.slice(0,2).join(', ')+(deps.length>2?' y '+(deps.length-2)+' más':''):'sin dependencias');}
  });
  if(toggleAll){const allCollapsed=rows.length>0&&rows.every(row=>row.dataset.pvCollapsed==='1');toggleAll.textContent=allCollapsed?'Expandir etapas':'Resumir etapas';toggleAll.setAttribute('aria-expanded',allCollapsed?'false':'true');toggleAll.disabled=!rows.length;}
  editor.querySelector('[data-pv-count]').value=String(rows.length);
  if(!rows.length)error='Agrega al menos una etapa.';
  else if(codes.some(c=>!c))error='Completa el código de cada etapa.';
  else if(new Set(codes.map(c=>c.toUpperCase())).size!==codes.length)error='Los códigos de las etapas deben ser únicos.';
  const visiting=new Set(),done=new Set(),order=[];
  const visit=code=>{if(visiting.has(code))throw Error('Hay un ciclo en las dependencias.');if(done.has(code))return;if(!dependencies.has(code))throw Error('Hay una dependencia que no existe.');visiting.add(code);for(const dep of dependencies.get(code))visit(dep);visiting.delete(code);done.add(code);order.push(code);};
  if(!error)try{codes.forEach(visit);}catch(e){error=e.message;}
  preview.classList.toggle('pv-invalid',!!error);preview.textContent=error||'Orden posible de revisión: '+order.join(' → ')+'. Las etapas sin dependencias pueden revisarse en paralelo. '+requirements.join(' · ')+'.';
  editor.dataset.pvInvalid=error;
  const overview=editor.querySelector('[data-pv-designer-status]'),mode=editor.querySelector('[data-pv-mode]'),description=editor.querySelector('[data-pv-mode-description]');
  if(overview)overview.textContent=rows.length+' etapa'+(rows.length===1?'':'s')+' · '+rows.filter(row=>row.querySelector('select[data-pv-picker="responsables"]').selectedOptions.length>0).length+' con responsables · '+evidenceRequired+' con evidencia obligatoria';
  const descriptions={informativa:'Informativa: este proceso registra la revisión. La política general puede exigir requisitos adicionales.',bloquear_timbrado:'Restrictiva: se puede preparar la factura; para timbrarla se necesita aprobación.',bloquear_creacion:'Restrictiva: la prefactura necesita aprobación antes de generar su factura.'};
  if(description&&mode)description.textContent=descriptions[mode.value]||'';
  if(checklist){
   const code=editor.querySelector('[name="proceso[codigo]"]'),name=editor.querySelector('[name="proceso[config][nombre]"]');
   const named=!!code?.value.trim()&&code.validity.valid&&!!name?.value.trim()&&rows.length>0&&rows.every(row=>{
    const field=row.querySelector('input[name$="[nombre]"]');return !!field?.value.trim();
   })&&codes.every(value=>/^[A-Za-z0-9_-]{1,32}$/.test(value))&&new Set(codes.map(value=>value.toUpperCase())).size===codes.length;
   setCheck('datos',named,named?'Nombre, código y etapas completos.':'Completa nombres y códigos únicos del proceso y sus etapas.');
   const reviewers=rows.map(row=>[...row.querySelector('select[data-pv-picker="responsables"]').selectedOptions]);
   const assigned=rows.length>0&&reviewers.every(options=>options.length>0);
   const enabled=assigned&&reviewers.every(options=>options.every(option=>option.dataset.pvReviewerEnabled==='1'));
   setCheck('responsables',enabled,enabled?'Los responsables seleccionados tienen acceso de revisión.':assigned?'Hay responsables sin acceso de revisión comprobado. Guarda inactivo y revisa sus perfiles.':'Selecciona responsables en cada etapa.');
   setCheck('dependencias',!error,error||'Las dependencias no presentan ciclos ni etapas inexistentes.');
   setCheck('evidencia',evidenceValid,evidenceValid?'Los requisitos de evidencia están listos.':'Revisa los mínimos y completa los nombres y códigos únicos de los tipos de documento.');
   setCheck('alcance',false,'Revisión manual: confirma modalidad, empresa, importes, prioridad y autovalidación antes de activar.');
  }
  const save=editor.querySelector('[data-pv-save]');
  if(save&&!editor.dataset.pvSubmitting)save.textContent=editor.querySelector('[name="proceso[activo]"]')?.checked?'Guardar y activar':'Guardar inactivo';
 };
 editor.querySelector('[data-pv-add]').addEventListener('click',()=>{const fragment=template.content.cloneNode(true);stages.append(fragment);update();stages.lastElementChild.querySelector('input').focus();});
 if(toggleAll)toggleAll.addEventListener('click',()=>{const rows=[...stages.querySelectorAll('[data-pv-stage]')],collapse=rows.some(row=>row.dataset.pvCollapsed!=='1');rows.forEach(row=>collapseStage(row,collapse));update();});
 let invalidFocusPending=false;
 editor.addEventListener('invalid',event=>{const row=event.target.closest('[data-pv-stage]');if(!row)return;collapseStage(row,false);update();if(!invalidFocusPending){invalidFocusPending=true;const field=event.target;requestAnimationFrame(()=>{field.focus();invalidFocusPending=false;});}},true);
 stages.addEventListener('click',event=>{
  const add=event.target.closest('[data-pv-document-add]');
  const remove=event.target.closest('[data-pv-document-remove]');
  if(!add&&!remove)return;
  const group=(add||remove).closest('[data-pv-evidence-config]');
  const list=group.querySelector('[data-pv-document-list]');
  if(add){
   list.append(documentTemplate.content.cloneNode(true));
   update();
   list.lastElementChild.querySelector('input').focus();
  }else{
   const row=remove.closest('[data-pv-document-row]');
   const next=row.nextElementSibling||row.previousElementSibling;
   row.remove();
   update();
   (next?.querySelector('input')||group.querySelector('[data-pv-document-add]')).focus();
  }
 });
 stages.addEventListener('click',event=>{const toggle=event.target.closest('[data-pv-toggle-stage]');if(toggle){const row=toggle.closest('[data-pv-stage]');collapseStage(row,row.dataset.pvCollapsed!=='1');update();return;}const remove=event.target.closest('[data-pv-remove]');if(remove){remove.closest('[data-pv-stage]').remove();update();}});
 stages.addEventListener('change',event=>{
  const mode=event.target.closest('[data-pv-evidence-mode]');
  if(mode){
   const input=mode.closest('[data-pv-evidence-config]').querySelector('[data-pv-evidence-min]');
   input.value=mode.value==='opcional'?'0':'1';
  }
  update();
 });
 editor.addEventListener('change',event=>{if(!stages.contains(event.target))update();});
 editor.addEventListener('input',event=>{if(!stages.contains(event.target))update();});
 stages.addEventListener('input',event=>{
  if(event.target.closest('[data-pv-picker-box]')||event.target.matches('[data-pv-evidence-mode]'))return;
  if(event.target.matches('[data-pv-evidence-instructions]')){
   updateEvidence(event.target.closest('[data-pv-evidence-config]'));
   return;
  }
  update();
 });update();
 editor.addEventListener('submit',event=>{update();if(editor.dataset.pvInvalid){event.preventDefault();preview.setAttribute('tabindex','-1');preview.focus();}});
}
const formatBytes = bytes => {
 const unit = bytes >= 1048576 ? 1048576 : bytes >= 1024 ? 1024 : 1;
 const label = unit === 1048576 ? 'MB' : unit === 1024 ? 'KB' : 'B';
 return Math.floor(bytes / unit * 10) / 10 + ' ' + label;
};
root.querySelectorAll('[data-pv-upload]').forEach(form => {
 const input = form.querySelector('[data-pv-files]');
 const zone = form.querySelector('[data-pv-dropzone]');
 const list = form.querySelector('[data-pv-selected-files]');
 const status = form.querySelector('[data-pv-upload-status]');
 const button = form.querySelector('[data-pv-upload-button]');
 const available = Number(form.dataset.pvFilesAvailable);
 const maxFileBytes = Number(form.dataset.pvFileBytes);
 const maxBatchBytes = Number(form.dataset.pvBatchBytes);
 const allowed = /\.(jpe?g|png|webp|pdf|docx?|xlsx?|eml|msg)$/i;
 let files = [];

 const sync = (rejected = []) => {
  const transfer = new DataTransfer();
  files.forEach(file => transfer.items.add(file));
  input.files = transfer.files;
  list.replaceChildren();
  files.forEach((file, index) => {
   const row = document.createElement('li');
   const info = document.createElement('span');
   const remove = document.createElement('button');
   info.className = 'pv-file-info';
   info.textContent = file.name + ' · ' + formatBytes(file.size);
   remove.type = 'button';
   remove.className = 'pf-button pf-secondary';
   remove.textContent = 'Quitar';
   remove.setAttribute('aria-label', 'Quitar ' + file.name + ' de la selección');
   remove.addEventListener('click', () => {
    files.splice(index, 1);
    sync();
    (list.querySelector('button') || input).focus();
   });
   row.append(info, remove);
   list.append(row);
  });
  const selected = files.length
   ? files.length + (files.length === 1 ? ' archivo listo' : ' archivos listos') + ' para adjuntar. Aún no se han guardado.'
   : 'Selecciona uno o varios archivos para adjuntar.';
  status.textContent = [...rejected.map(reason => reason + '.'), selected].join(' ');
  status.classList.toggle('pv-upload-error', rejected.length > 0);
  button.disabled = !files.length;
 };
 const add = incoming => {
  const rejected = [];
  let size = files.reduce((total, file) => total + file.size, 0);
  for (const file of incoming) {
   if (!allowed.test(file.name)) {
    rejected.push(file.name + ' · formato no permitido');
   } else if (file.size < 1 || file.size > maxFileBytes) {
    rejected.push(file.name + ' · tamaño permitido de 1 B a ' + formatBytes(maxFileBytes));
   } else if (files.some(current => current.name === file.name && current.size === file.size && current.lastModified === file.lastModified)) {
    continue;
   } else if (files.length >= available) {
    rejected.push('Envía hasta ' + available + (available === 1 ? ' archivo' : ' archivos') + ' a la vez');
    break;
   } else if (size + file.size > maxBatchBytes) {
    rejected.push(file.name + ' · supera los ' + formatBytes(maxBatchBytes) + ' permitidos por envío');
   } else {
    files.push(file);
    size += file.size;
   }
  }
  sync(rejected);
 };
 input.addEventListener('change', () => add([...input.files]));
 for (const name of ['dragenter','dragover']) {
  zone.addEventListener(name, event => {
   event.preventDefault();
   zone.classList.add('pv-dragging');
  });
 }
 zone.addEventListener('dragleave', event => {
  if (!zone.contains(event.relatedTarget)) zone.classList.remove('pv-dragging');
 });
 zone.addEventListener('drop', event => {
  event.preventDefault();
  zone.classList.remove('pv-dragging');
  add([...event.dataTransfer.files]);
 });
 form.addEventListener('submit', event => {
  if (!files.length) {
   event.preventDefault();
   input.focus();
  }
 });
 sync();
});
root.querySelectorAll('[data-pv-decision]').forEach(form=>{
 const select=form.querySelector('[name=decision]'), comment=form.querySelector('[name=observaciones]');
 const helper=form.querySelector('[data-pv-decision-help]'),button=form.querySelector('[data-pv-decision-button]');
 const updateDecision=()=>{comment.required=select.value==='devolver';if(helper)helper.textContent=select.value==='devolver'?'Explica qué debe corregirse. El motivo será visible en el historial.':select.value==='aprobar'?'Confirma que comprobaste el documento y la evidencia de esta etapa.':'Selecciona una decisión para continuar.';if(button)button.textContent=select.value==='devolver'?'Registrar devolución':select.value==='aprobar'?'Registrar aprobación':'Registrar decisión';};
 select.addEventListener('change',updateDecision);updateDecision();
});
root.querySelectorAll('form[data-pv-submit]').forEach(form=>form.addEventListener('submit',event=>{
 if(event.defaultPrevented)return;
 if(form.dataset.pvSubmitting==='1'){event.preventDefault();return;}
 if(form.dataset.pvConfirm && !window.confirm(form.dataset.pvConfirm)){event.preventDefault();return;}
 form.dataset.pvSubmitting='1';form.setAttribute('aria-busy','true');form.querySelectorAll('button:not([type=button])').forEach(button=>{button.disabled=true;button.dataset.pvLabel=button.textContent;button.textContent=form.hasAttribute('data-pv-upload')?'Adjuntando…':'Guardando…';});
}));
window.addEventListener('pageshow',()=>root.querySelectorAll('form[data-pv-submit]').forEach(form=>{delete form.dataset.pvSubmitting;form.removeAttribute('aria-busy');form.querySelectorAll('[data-pv-label]').forEach(b=>{b.disabled=form.hasAttribute('data-pv-upload')&&!form.querySelector('[data-pv-files]').files.length;b.textContent=b.dataset.pvLabel;});}));
})();
