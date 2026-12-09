/* Shared bulk-download UI. Permissions and file preparation belong to the server. */
(function () {
    'use strict';
    function init() {
        const root = document.querySelector('[data-fc-bulk]');
        const list = document.getElementById('fc-invoice-list');
        const table = document.getElementById('fc-invoice-table');
        if (!root || !list || !table || !window.jQuery || !jQuery.fn.dataTable) return;
        let config;
        try { config = JSON.parse(root.querySelector('[data-fc-bulk-config]').textContent); } catch (_) { return; }
        let endpoint;
        try { endpoint = new URL(config.url, location.href); } catch (_) { return; }
        if (endpoint.origin !== location.origin || endpoint.username || endpoint.password || !config.csrf) return;
        const formats = ['xml', 'pdf', 'ambos'].filter(value => Array.isArray(config.formatos) && config.formatos.includes(value));
        if (!formats.length) return;
        const section = list.dataset.fcDocumentSection;
        const limit = Math.min(1000, Number(config.limite) || 1000);
        const storageKey = 'fc-bulk:' + section;
        const selected = new Map();
        const ui = name => root.querySelector('[data-bulk-' + name + ']');
        let token = '';
        let running = false;
        let requesting = false;
        let job = null;
        let busyRetries = 0;
        let restoreAttempted = false;
        let filtersReady = false;
        let appliedFilters = {};
        const resultRows = new Map();
        const finalStates = ['listo', 'cancelado', 'expirado', 'error'];
        function api() { return jQuery.fn.dataTable.isDataTable(table) ? jQuery(table).DataTable() : null; }
        function scope() { return root.querySelector('[name=fc_bulk_scope]:checked').value; }
        function info() { const dt = api(); return dt ? dt.page.info() : null; }
        function matched() { const current = info(); return current && Number.isFinite(current.recordsDisplay) ? current.recordsDisplay : 0; }
        function message(text, error) {
            ui('message').textContent = text;
            ui('message').classList.toggle('is-error', Boolean(error));
            if (error) ui('options').open = true;
        }
        function saveToken(value) {
            if (token !== value) { resultRows.clear(); ui('results').replaceChildren(); }
            token = value;
            try { if (value) sessionStorage.setItem(storageKey, value); else sessionStorage.removeItem(storageKey); } catch (_) { /* Downloads also work without storage. */ }
        }
        function rows() {
            const dt = api();
            const result = [];
            if (!dt) return result;
            dt.rows({page:'current'}).every(function () {
                const data = this.data();
                const id = Number(data[section + '_id']);
                if (!Number.isSafeInteger(id) || id <= 0) return;
                result.push({id, folio:String(data[section + '_folio'] || id), node:this.node()});
            });
            return result;
        }
        function update() {
            const all = scope() === 'filtrados';
            const size = all ? matched() : selected.size;
            ui('count').textContent = size + (all ? (size === 1 ? ' resultado filtrado' : ' resultados filtrados') : (size === 1 ? ' seleccionado' : ' seleccionados'));
            ui('filter-count').textContent = '(' + matched() + ')';
            const formatInput = root.querySelector('[name=fc_bulk_format]:checked');
            const format = formatInput ? formatInput.value : '';
            ui('compact-summary').textContent = (format === 'ambos' ? 'XML y PDF' : format.toUpperCase()) + ' · ' + (all ? 'Resultados filtrados' : 'Selección manual');
            ui('start').disabled = requesting || running || !api() || !filtersReady || size === 0 || size > limit;
            ui('clear').disabled = requesting || running || selected.size === 0;
            const visibleRows = rows();
            ui('page').disabled = requesting || running || all || visibleRows.length === 0;
            ui('page').textContent = visibleRows.length && visibleRows.every(row=>selected.has(row.id)) ? 'Quitar selección de la página' : 'Seleccionar página';
            root.querySelectorAll('[name=fc_bulk_scope],[name=fc_bulk_format]').forEach(input => { input.disabled = requesting || running; });
            rows().forEach(row => {
                if (!row.node) return;
                const cell = Array.from(row.node.querySelectorAll('td')).find(item=>item.getClientRects().length);
                if (!cell) return;
                row.node.querySelectorAll('td.iv-list-selection').forEach(previous=>{
                    if (previous !== cell) previous.classList.remove('iv-list-selection');
                });
                cell.classList.add('iv-list-selection');
                const wrappers = Array.from(row.node.querySelectorAll('.fc-bulk-check'));
                let wrapper = wrappers.shift();
                wrappers.forEach(duplicate=>duplicate.remove());
                if (!wrapper) {
                    wrapper = document.createElement('label');
                    wrapper.className = 'fc-bulk-check';
                    const checkbox = document.createElement('input');
                    checkbox.type = 'checkbox';
                    checkbox.dataset.bulkId = row.id;
                    const label = document.createElement('span');
                    label.className = 'fc-bulk-sr-only';
                    label.textContent = 'Seleccionar ' + row.folio;
                    wrapper.append(checkbox, label);
                }
                if (wrapper.closest('td') !== cell) cell.prepend(wrapper);
                const checkbox = wrapper.querySelector('input');
                checkbox.checked = all || selected.has(row.id);
                checkbox.disabled = all || running || requesting;
            });
            // La capa común separa selección y detalle sin añadir columnas ni alterar índices.
            table.dispatchEvent(new CustomEvent('iv:list-selection', {bubbles:true}));
        }
        function snapshot() { return Object.assign({}, appliedFilters); }
        function captureFilters() {
            const dt = api();
            const params = dt && dt.ajax && dt.ajax.params ? dt.ajax.params() : {};
            const advanced = params && params.filtros_avanzados || {};
            const dates = advanced['rango-fechas'] || {};
            const filter = advanced.filtro || {};
            appliedFilters = {fecha_inicio:String(dates.campo1 || ''),fecha_fin:String(dates.campo2 || ''),
                folio:String(filter[section+'.folio'] || ''),total:String(filter[section+'.total'] || ''),
                rfc:String(filter['com_cliente.rfc'] || ''),busqueda:String(params && params.search && params.search.value || '')};
            filtersReady = true;
        }
        function invalidateAll() {
            if (scope() !== 'filtrados' || running || requesting) return;
            root.querySelector('[name=fc_bulk_scope][value=manual]').checked = true;
            selected.clear();
            message('Cambió la consulta. Revisa los resultados y vuelve a seleccionar los comprobantes.');
            update();
        }
        function url(op, withToken) {
            const target = new URL(endpoint.href);
            target.searchParams.set('op', op);
            if (withToken) target.searchParams.set('token', token);
            return target;
        }
        async function request(op, data, get) {
            const response = await fetch(url(op, get), get ? {credentials:'same-origin',redirect:'error',cache:'no-store'} : {
                method:'POST',credentials:'same-origin',redirect:'error',cache:'no-store',headers:{'Content-Type':'application/json','Accept':'application/json'},
                body:JSON.stringify(Object.assign({op,csrf:config.csrf,token}, data || {}))
            });
            const mime = (response.headers.get('content-type') || '').toLowerCase();
            if (!mime.includes('application/json')) throw new Error('No se pudo consultar la preparación. Revisa tu sesión e intenta de nuevo.');
            const result = await response.json();
            if (!response.ok || result.ok !== true) throw new Error(typeof result.error === 'string' ? result.error : 'No se pudo completar la solicitud.');
            if (!result.trabajo || typeof result.trabajo !== 'object') throw new Error('El servidor devolvió un resultado incompleto.');
            return result.trabajo;
        }
        const labels = {pendiente:'Pendiente',procesando:'Preparando',listo:'Preparado',completo:'Preparado',correcto:'Preparado',parcial:'Parcial',fallido:'No preparado',error:'No preparado',cancelado:'Cancelado',expirado:'Vencido'};
        function render(result) {
            if (result.ocupado || result.estado === 'ocupado') return;
            job = result;
            if (typeof result.token === 'string' && result.token) saveToken(result.token);
            ui('job').hidden = false;
            const total = Number(result.total) || 0;
            const processed = Number(result.procesados) || 0;
            const percent = Math.max(0,Math.min(100,Number(result.porcentaje) || 0));
            ui('progress').value = percent;
            ui('summary').textContent = processed + ' de ' + total + ' comprobantes revisados · ' + (Number(result.correctos)||0) + ' completos · ' + (Number(result.parciales)||0) + ' parciales · ' + (Number(result.fallidos)||0) + ' sin archivos.';
            ui('results-count').textContent = '(' + processed + ')';
            const results = Array.isArray(result.resultados) ? result.resultados : [];
            const fragment = document.createDocumentFragment();
            const errorLabels = {NO_DISPONIBLE:'Archivo no disponible',NO_AUTORIZADO:'Sin permiso para este archivo',XML_NO_VALIDO:'XML no válido',UUID_NO_COINCIDE:'El UUID del XML no corresponde al comprobante',PDF_NO_DISPONIBLE:'PDF no disponible',LIMITE_TAMANO:'El archivo excede el tamaño permitido',ARCHIVO_NO_VALIDO:'Archivo no válido',ERROR_DOCUMENTO:'No se pudo preparar el archivo'};
            const fiscalLabels = {timbrado:'Timbrado',sin_timbrar:'Sin timbrar',cancelado:'Cancelado'};
            results.forEach(item => {
                const key = String(item.id);
                const signature = JSON.stringify(item);
                const previous = resultRows.get(key);
                if (previous && previous.signature === signature) return;
                const row = previous ? previous.node : document.createElement('tr');
                row.replaceChildren();
                const errors = item.errores && typeof item.errores === 'object' ? Object.entries(item.errores).map(([type,code]) => type.toUpperCase() + ': ' + (errorLabels[code] || 'No se pudo preparar el archivo (' + String(code) + ')')).join(' · ') : '';
                [String(item.folio || item.id || ''), fiscalLabels[item.situacion_fiscal] || '—', labels[item.estado] || String(item.estado || ''), Array.isArray(item.archivos) ? item.archivos.map(type=>String(type).toUpperCase()).join(', ') || '—' : '—', errors || '—'].forEach(text => { const cell=document.createElement('td');cell.textContent=text;row.appendChild(cell); });
                resultRows.set(key,{signature,node:row});
                if (!previous) fragment.appendChild(row);
            });
            ui('results').appendChild(fragment);
            const done = finalStates.includes(result.estado);
            ui('download').hidden = !result.descarga_disponible;
            if (result.descarga_disponible) ui('download').href = url('descargar', true).href;
            else ui('download').removeAttribute('href');
            ui('resume').hidden = done || running;
            ui('cancel').hidden = done;
            ui('continuity').textContent = result.estado === 'listo' ? 'Preparación terminada. Descarga el ZIP y consulta las observaciones de cada comprobante.' : result.estado === 'cancelado' ? 'Preparación cancelada. Puedes iniciar una nueva selección.' : result.estado === 'expirado' ? 'Esta descarga venció. Prepara una nueva selección.' : 'Mantén esta pantalla abierta para continuar. Si la cierras, podrás reanudar la preparación al volver.';
            update();
        }
        async function process() {
            if (!token || requesting || running) return;
            running = true; busyRetries = 0; message('Preparando archivos. Puedes consultar la lista mientras esperas.'); update();
            ui('resume').hidden = true;
            try {
                while (running) {
                    const currentToken = token;
                    const result = await request('procesar');
                    if (!running || token !== currentToken) break;
                    if (result.ocupado || result.estado === 'ocupado') {
                        if (++busyRetries > 60) throw new Error('La preparación está ocupada en otra solicitud. Espera un momento y pulsa «Continuar preparación».');
                        await new Promise(resolve=>setTimeout(resolve,1000));
                        continue;
                    }
                    busyRetries = 0; render(result);
                    if (finalStates.includes(result.estado)) { running = false; break; }
                    await new Promise(resolve=>setTimeout(resolve,100));
                }
                message(job && job.estado === 'listo' ? 'Tu descarga está lista. Revisa los resultados antes de descargar.' : job && job.estado === 'cancelado' ? 'Preparación cancelada.' : 'Preparación detenida.');
            } catch (error) { running = false; message(error.message || 'Se interrumpió la preparación. Puedes continuar.', true); }
            finally { running = false; if (job) render(job); update(); }
        }
        async function start() {
            if (requesting || running || ui('start').disabled) return;
            const all = scope() === 'filtrados';
            if (all && !window.confirm('Se prepararán los ' + matched() + ' resultados de los filtros actuales. La selección quedará fijada al iniciar. ¿Continuar?')) return;
            requesting = true; message('Preparando la selección…'); update();
            try {
                const result = await request('iniciar',{seleccion:all?'filtrados':'manual',ids:all?[]:Array.from(selected.keys()),modo:root.querySelector('[name=fc_bulk_format]:checked').value,filtros:snapshot()});
                if (!result.token || typeof result.token !== 'string') throw new Error('No se recibió el identificador de la preparación.');
                saveToken(result.token); render(result); requesting = false; await process();
            } catch (error) { message(error.message || 'No se pudo iniciar la preparación.',true); }
            finally { requesting=false;update(); }
        }
        async function restore() {
            if (restoreAttempted) return;
            restoreAttempted=true;
            try { token=sessionStorage.getItem(storageKey)||''; } catch (_) { return; }
            if (!token) return;
            requesting=true;update();
            try { render(await request('estado',null,true)); message('Encontramos una preparación anterior. Revisa su estado o continúa donde quedó.'); }
            catch (error) { saveToken('');message('No se pudo recuperar la preparación anterior. Puedes iniciar una nueva descarga.',true); }
            finally { requesting=false;update(); }
        }
        formats.forEach((format,index)=>{
            const label=document.createElement('label');label.className='fc-bulk-choice';
            const input=document.createElement('input');input.type='radio';input.name='fc_bulk_format';input.value=format;input.checked=index===formats.length-1;
            label.append(input,document.createTextNode(format==='ambos'?'XML y PDF':format.toUpperCase()));ui('formats').appendChild(label);
        });
        root.hidden=false;
        table.addEventListener('click',event=>{if(event.target.closest('.fc-bulk-check'))event.stopPropagation();},true);
        table.addEventListener('change',event=>{
            const checkbox=event.target.closest('input[data-bulk-id]');if(!checkbox)return;
            const id=Number(checkbox.dataset.bulkId);
            if(checkbox.checked&&selected.size>=limit){checkbox.checked=false;message('Puedes seleccionar hasta '+limit+' comprobantes por descarga.',true);return;}
            if(checkbox.checked)selected.set(id,true);else selected.delete(id);
            message('');update();
        });
        ui('page').addEventListener('click',()=>{
            const pageRows = rows();
            const remove = pageRows.length && pageRows.every(row=>selected.has(row.id));
            for(const row of pageRows){
                if(remove) selected.delete(row.id);
                else if(selected.size < limit) selected.set(row.id,true);
                else {message('Puedes seleccionar hasta '+limit+' comprobantes por descarga.',true);break;}
            }
            update();
        });
        ui('clear').addEventListener('click',()=>{selected.clear();message('');update();});
        root.querySelectorAll('[name=fc_bulk_scope]').forEach(input=>input.addEventListener('change',()=>{message(scope()==='filtrados'&&matched()>limit?'Hay más de '+limit+' resultados. Aplica filtros para reducir la descarga.':'');update();}));
        root.querySelectorAll('[name=fc_bulk_format]').forEach(input=>input.addEventListener('change',update));
        ui('start').addEventListener('click',start);
        ui('resume').addEventListener('click',process);
        ui('cancel').addEventListener('click',async()=>{
            if(!token||requesting||!window.confirm('¿Cancelar la preparación de este ZIP?'))return;
            running=false;requesting=true;update();
            try{render(await request('cancelar'));message('Preparación cancelada.');}catch(error){message(error.message,true);}finally{requesting=false;update();}
        });
        list.querySelectorAll('.filtros-avanzados input').forEach(input=>input.addEventListener('input',invalidateAll));
        jQuery(table).on('preXhr.dt.fcBulk',()=>{filtersReady=false;invalidateAll();update();})
            .on('draw.dt.fcBulk init.dt.fcBulk',()=>{captureFilters();update();restore();})
            .on('responsive-resize.dt.fcBulk column-visibility.dt.fcBulk',update);
        if(api())captureFilters();
        update();if(api())restore();
    }
    if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init);else init();
}());
