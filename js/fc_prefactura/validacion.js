(() => {
'use strict';
const root=document.getElementById('fc-prefactura'); if(!root || root.dataset.pvReady)return; root.dataset.pvReady='1';
const editor=root.querySelector('[data-pv-editor]');
if(editor){
 const stages=editor.querySelector('[data-pv-stages]'), template=root.querySelector('#pv-stage-template'), preview=editor.querySelector('[data-pv-preview]');
 const update=()=>{
  const rows=[...stages.querySelectorAll('[data-pv-stage]')], codes=rows.map(r=>r.querySelector('[data-pv-code]').value.trim());
  let error='';const dependencies=new Map();
  rows.forEach((row,i)=>{
   row.querySelector('[data-pv-number]').textContent=String(i+1);
   row.querySelectorAll('[name]').forEach(el=>{el.name=el.name.replace(/\[etapas\]\[[^\]]+\]/,'[etapas]['+i+']');});
   const select=row.querySelector('[data-pv-deps]'), selected=[...select.selectedOptions].map(o=>o.value);
   select.replaceChildren(); codes.filter(Boolean).forEach(code=>{const option=new Option(code,code,false,selected.includes(code)); select.add(option);});
   selected.filter(code=>!codes.includes(code)).forEach(code=>select.add(new Option(code+' (no existe)',code,true,true)));
   dependencies.set(codes[i], [...select.selectedOptions].map(o=>o.value));
  });
  editor.querySelector('[data-pv-count]').value=String(rows.length);
  if(!rows.length)error='Agrega al menos una etapa.';
  else if(codes.some(c=>!c))error='Completa el código de cada etapa.';
  else if(new Set(codes).size!==codes.length)error='Los códigos de las etapas deben ser únicos.';
  const visiting=new Set(),done=new Set(),order=[];
  const visit=code=>{if(visiting.has(code))throw Error('Hay un ciclo en las dependencias.');if(done.has(code))return;if(!dependencies.has(code))throw Error('Hay una dependencia que no existe.');visiting.add(code);for(const dep of dependencies.get(code))visit(dep);visiting.delete(code);done.add(code);order.push(code);};
  if(!error)try{codes.forEach(visit);}catch(e){error=e.message;}
  preview.classList.toggle('pv-invalid',!!error); preview.textContent=error||'Orden posible de revisión: '+order.join(' → ')+'. Las etapas sin dependencias pueden revisarse en paralelo.';
  editor.dataset.pvInvalid=error;
 };
 editor.querySelector('[data-pv-add]').addEventListener('click',()=>{const fragment=template.content.cloneNode(true);stages.append(fragment);update();stages.lastElementChild.querySelector('input').focus();});
 stages.addEventListener('click',event=>{const remove=event.target.closest('[data-pv-remove]');if(remove){remove.closest('[data-pv-stage]').remove();update();}});
 stages.addEventListener('input',update);stages.addEventListener('change',update);update();
 editor.addEventListener('submit',event=>{update();if(editor.dataset.pvInvalid){event.preventDefault();preview.setAttribute('tabindex','-1');preview.focus();}});
}
root.querySelectorAll('[data-pv-decision]').forEach(form=>{
 const select=form.querySelector('[name=decision]'), comment=form.querySelector('[name=observaciones]');
 select.addEventListener('change',()=>{comment.required=select.value==='devolver';});
});
root.querySelectorAll('form[data-pv-submit]').forEach(form=>form.addEventListener('submit',event=>{
 if(event.defaultPrevented)return;
 if(form.dataset.pvSubmitting==='1'){event.preventDefault();return;}
 if(form.dataset.pvConfirm && !window.confirm(form.dataset.pvConfirm)){event.preventDefault();return;}
 form.dataset.pvSubmitting='1';form.setAttribute('aria-busy','true');form.querySelectorAll('button:not([type=button])').forEach(button=>{button.disabled=true;button.dataset.pvLabel=button.textContent;button.textContent='Guardando…';});
}));
window.addEventListener('pageshow',()=>root.querySelectorAll('form[data-pv-submit]').forEach(form=>{delete form.dataset.pvSubmitting;form.removeAttribute('aria-busy');form.querySelectorAll('[data-pv-label]').forEach(b=>{b.disabled=false;b.textContent=b.dataset.pvLabel;});}));
})();
