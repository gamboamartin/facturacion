'use strict';
// Ejecuta el JavaScript real en un DOM sintético mínimo. Sin navegador, red, PHP de aplicación ni PAC.
const fs = require('fs'), vm = require('vm'), assert = require('assert').strict;
const input = JSON.parse(fs.readFileSync(0, 'utf8'));
const source = fs.readFileSync(input.script, 'utf8');
const TOKEN = 'a'.repeat(32), cases = [];
class Element {
    constructor(attrs = {}, text = '') {
        this.dataset = {}; this.attrs = attrs; this._text = text; this.children = []; this.events = {};
        this.value = '';this.validationMessage='';
        this.hidden = Object.hasOwn(attrs, 'hidden'); this.disabled = Object.hasOwn(attrs, 'disabled'); this.checked = false;
    }
    set textContent(value) { this._text = String(value); this.children = []; }
    get textContent() { return this._text + this.children.map(x => x.textContent).join(''); }
    set innerHTML(_) { throw Error('UNSAFE_HTML_SINK'); }
    append(...elements) { this.children.push(...elements); }
    replaceChildren(...elements) { this._text = ''; this.children = elements; }
    addEventListener(event, fn) { (this.events[event] ||= []).push(fn); }
    setCustomValidity(message) {this.validationMessage=message;}
    reportValidity(){return !this.validationMessage;}
    fire(event) { for (const fn of this.events[event] || []) fn.call(this, {target: this,preventDefault(){}}); }
}
function data(extra = {}) {
    return Object.assign({estado: 'revision_requerida', codigo: '304', mensaje: 'Rechazo ficticio', uuid: '', motivo: 'Revisar',
        intento: TOKEN, ocupada: false, puede_reinicializar: true, evidencia: {confirmado_no_emitido: true}, historial: []}, extra);
}
function fixture({config = {}, response, loading = false} = {}) {
    const map = {};
    for (const [name, attrs] of Object.entries(input.controls)) map[name] = new Element(attrs);
    map.config.textContent = JSON.stringify(Object.assign({url: 'index.php?seccion=fc_factura&accion=timbra_xml&session_id=qa',factura_id:42,csrf:'csrf-sintetico'},config));
    const root = new Element(); root.querySelector = selector => {
        const name = /^\[data-recuperacion-([a-z-]+)\]$/.exec(selector);
        assert(name, 'Selector inválido: ' + selector); return map[name[1]] || null;
    };
    const calls = [], documentEvents = {};
    const document = {
        readyState: loading ? 'loading' : 'complete',
        querySelectorAll: selector => selector === '[data-fc-recuperacion]' ? [root] : [],
        createElement: tag => new Element({tag}),
        addEventListener: (event, fn) => { documentEvents[event] = fn; }
    };
    const context = vm.createContext({document, window:{location:{href:'https://facturacion.test/index.php?seccion=fc_factura&accion=modifica',origin:'https://facturacion.test'}}, URL, URLSearchParams,
        fetch: async (url, options) => {
            calls.push({url,options,body:new URLSearchParams(options.body)});
            if (response) return response(calls.length, calls.at(-1));
            return {ok:true,json:async()=>({ok:true,datos:data()})};
        }});
    vm.runInContext(source,context,{timeout:1000});
    return {map,root,calls,context,documentEvents,again:()=>vm.runInContext(source,context,{timeout:1000})};
}
async function settle() { await new Promise(resolve=>setImmediate(resolve)); await new Promise(resolve=>setImmediate(resolve)); }
async function test(name, fn) { await fn(); cases.push(name); }
(async()=>{
    await test('inicio_sin_consulta_ni_emision_automatica', async()=>{
        const f=fixture();assert.equal(f.calls.length,0);assert.equal(f.map.confirmacion.hidden,true);assert.equal(f.map.reiniciar.disabled,true);
        f.map.reiniciar.fire('click');await settle();assert.equal(f.calls.length,0);
    });
    await test('config_invalida_u_origen_externo_no_consulta', async()=>{
        for (const config of [{url:'https://otro.test/emision'},{url:'javascript:alert(1)'},{factura_id:0},{factura_id:'42x'},{csrf:''}]) {
            const f=fixture({config});f.map.consultar.fire('click');await settle();assert.equal(f.calls.length,0);assert.match(f.map.aviso.textContent,/Actualiza/);
        }
    });
    await test('consulta_post_misma_interfaz_csrf_y_factura_del_contexto', async()=>{
        const f=fixture();f.map.consultar.fire('click');await settle();assert.equal(f.calls.length,1);
        const r=f.calls[0],url=new URL(r.url);assert.equal(url.origin,'https://facturacion.test');assert.equal(url.searchParams.get('accion'),'timbra_xml');assert.equal(url.searchParams.get('registro_id'),'42');
        assert.equal(r.options.method,'POST');assert.equal(r.options.credentials,'same-origin');assert.equal(r.options.cache,'no-store');
        assert.equal(r.body.get('csrf'),'csrf-sintetico');assert.equal(r.body.get('recuperacion_operacion'),'consultar');assert.equal(r.body.has('intento'),false);
    });
    await test('reinicio_solo_con_evidencia_y_confirmacion_explicita', async()=>{
        const f=fixture({response:n=>({ok:true,json:async()=>({ok:true,datos:n===1?data():data({estado:'preparando',reinicializado:true})})})});
        f.map.consultar.fire('click');await settle();assert.equal(f.map.confirmacion.hidden,false);assert.equal(f.map.reiniciar.disabled,true);
        f.map.reiniciar.fire('click');await settle();assert.equal(f.calls.length,1);
        f.map.confirmar.checked=true;f.map.confirmar.fire('change');assert.equal(f.map.reiniciar.disabled,false);f.map.reiniciar.fire('click');await settle();
        assert.equal(f.calls.length,2);assert.equal(f.calls[1].body.get('intento'),TOKEN);assert.equal(f.calls[1].body.get('confirmar'),'1');assert.equal(f.calls[1].body.get('recuperacion_operacion'),'reinicializar');
        assert.equal(f.map.confirmacion.hidden,true);assert.equal(f.map.reiniciar.disabled,true);assert.match(f.map.aviso.textContent,/no se realizó ningún envío/);
    });
    await test('uuid_evidencia_incierta_o_respuesta_contradictoria_no_habilita', async()=>{
        for (const extra of [{uuid:'uuid-ficticio'},{evidencia:{confirmado_no_emitido:false}},{evidencia:{}},{puede_reinicializar:false},{puede_reinicializar:'true'},{ocupada:true},{ocupada:undefined},{reinicializado:true},...['enviado','aceptado','completo','preparando','sin_intento'].map(estado=>({estado}))]) {
            const f=fixture({response:()=>({ok:true,json:async()=>({ok:true,datos:data(extra)})})});f.map.consultar.fire('click');await settle();
            assert.equal(f.map.confirmacion.hidden,true,JSON.stringify(extra));assert.equal(f.map.reiniciar.disabled,true);f.map.confirmar.checked=true;f.map.confirmar.fire('change');assert.equal(f.map.reiniciar.disabled,true);
        }
    });
    await test('token_de_intento_debe_ser_cadena_exacta', async()=>{
        for (const intento of ['',TOKEN+'\n','A'.repeat(32),[TOKEN],null]) {
            const f=fixture({response:()=>({ok:true,json:async()=>({ok:true,datos:data({intento})})})});f.map.consultar.fire('click');await settle();assert.equal(f.map.confirmacion.hidden,true,String(intento));
        }
    });
    await test('doble_clic_no_genera_peticiones_concurrentes', async()=>{
        let finish;const f=fixture({response:()=>new Promise(resolve=>{finish=resolve;})});f.map.consultar.fire('click');f.map.consultar.fire('click');f.map.reiniciar.fire('click');
        assert.equal(f.calls.length,1);assert.equal(f.map.consultar.disabled,true);assert.equal(f.map.reiniciar.disabled,true);
        finish({ok:true,json:async()=>({ok:true,datos:data()})});await settle();assert.equal(f.map.consultar.disabled,false);
    });
    await test('refrescar_invalida_confirmacion_y_token_previos', async()=>{
        let finish;const f=fixture({response:n=>n===1?{ok:true,json:async()=>({ok:true,datos:data()})}:new Promise(resolve=>{finish=resolve;})});
        f.map.consultar.fire('click');await settle();f.map.confirmar.checked=true;f.map.confirmar.fire('change');assert.equal(f.map.reiniciar.disabled,false);
        f.map.consultar.fire('click');assert.equal(f.map.confirmar.checked,false);assert.equal(f.map.confirmacion.hidden,true);assert.equal(f.map.reiniciar.disabled,true);
        finish({ok:true,json:async()=>({ok:true,datos:data({intento:'b'.repeat(32)})})});await settle();assert.equal(f.map.confirmar.checked,false);
    });
    await test('timeout_error_http_json_roto_y_error_legacy_fallan_cerrados', async()=>{
        const responses=[()=>{throw Error('SMTP SECRET');},()=>({ok:false,json:async()=>({ok:false,mensaje:'SECRET PAC SQL'})}),()=>({ok:true,json:async()=>{throw Error('SECRET XML');}}),()=>({ok:true,json:async()=>({ok:false,datos:data()})}),()=>({ok:true,json:async()=>({ok:true})})];
        for (const response of responses) {
            const f=fixture({response});f.map.consultar.fire('click');await settle();assert.equal(f.map.resultado.hidden,true);assert.equal(f.map.confirmacion.hidden,true);assert.equal(f.map.reiniciar.disabled,true);assert.equal(f.map.consultar.disabled,false);assert(!f.map.aviso.textContent.includes('SECRET'));
        }
    });
    await test('historial_y_mensajes_son_texto_sin_html_ejecutable', async()=>{
        const injection='<img src=x onerror=evil()>';const f=fixture({response:()=>({ok:true,json:async()=>({ok:true,datos:data({mensaje:injection,historial:[{fecha_alta:'2026-12-04',evento:'respuesta_pac',codigo:'304',mensaje:injection}]})})})});
        f.map.consultar.fire('click');await settle();assert(f.map.datos.textContent.includes(injection));assert.equal(f.map.historial.children.length,1);assert(f.map.historial.children[0].textContent.includes(injection));assert(f.map.historial.children[0].textContent.includes('2026-12-04'));
    });
    await test('reinicializacion_fallida_no_reutiliza_confirmacion_anterior', async()=>{
        const f=fixture({response:n=>n===1?{ok:true,json:async()=>({ok:true,datos:data()})}:{ok:false,json:async()=>({ok:false})}});
        f.map.consultar.fire('click');await settle();f.map.confirmar.checked=true;f.map.confirmar.fire('change');f.map.reiniciar.fire('click');await settle();assert.equal(f.calls.length,2);assert.equal(f.map.reiniciar.disabled,true);assert.equal(f.map.confirmar.checked,false);f.map.reiniciar.fire('click');await settle();assert.equal(f.calls.length,2);
    });
    await test('inicializacion_idempotente_y_dom_content_loaded', async()=>{
        const f=fixture();f.again();f.map.consultar.fire('click');await settle();assert.equal(f.calls.length,1);
        const g=fixture({loading:true});assert.equal(g.map.consultar.events.click,undefined);g.documentEvents.DOMContentLoaded();g.map.consultar.fire('click');await settle();assert.equal(g.calls.length,1);
    });
    console.log(JSON.stringify({estado:'PASS_UI_RECUPERACION_TIMBRADO',casos:cases.length,pruebas:cases,red_real:0,pac:0,bd:0,navegador_real:false}));
})().catch(error=>{console.error(error.stack);process.exitCode=1;});
