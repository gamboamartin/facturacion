(function () {
    'use strict';
    function iniciar() {
        const root = document.getElementById('fc-prefactura');
        if (!root || root.dataset.pfReady === '1') return;
        root.dataset.pfReady = '1';
        const form = root.querySelector('[data-pf-form]');
        const live = document.createElement('p');
        live.className = 'pf-save-status pf-help';
        live.setAttribute('role', 'status');
        live.setAttribute('aria-live', 'polite');
        root.appendChild(live);
        const anunciar = texto => { live.textContent = texto; };
        let catalogos = {};
        const catalogoNode = document.getElementById('pf-catalogos');
        if (catalogoNode) {
            try { catalogos = JSON.parse(catalogoNode.textContent); }
            catch (_) { anunciar('No se pudieron preparar los datos automáticos. Actualiza la pantalla antes de continuar.'); }
        }
        const lista = clave => Array.isArray(catalogos[clave]) ? catalogos[clave] : [];
        const item = (clave, id) => lista(clave).find(r => String(r.id) === String(id));
        const normalizar = valor => String(valor).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
        const buscarSelect = select => {
            if (select.dataset.pfSearchReady === '1' || select.options.length < 9) return;
            select.dataset.pfSearchReady = '1';
            const label = root.querySelector('label[for="' + CSS.escape(select.id) + '"]');
            const search = document.createElement('input');
            search.type = 'search';
            search.className = 'pf-select-search';
            search.placeholder = 'Escribe para encontrar una opción…';
            search.setAttribute('aria-label', 'Buscar en ' + (label ? label.textContent.trim() : 'opciones'));
            search.setAttribute('aria-controls', select.id);
            const status = document.createElement('small');
            status.className = 'pf-select-results';
            status.setAttribute('aria-live', 'polite');
            select.before(search);
            select.after(status);
            search.addEventListener('input', () => {
                const query = normalizar(search.value.trim());
                let matches = 0;
                Array.from(select.options).forEach(option => {
                    const coincide = !query || normalizar(option.textContent).includes(query);
                    const compatible = option.dataset.pfCompatible !== '0';
                    option.hidden = Boolean(option.value) && (!coincide || !compatible) && !option.selected;
                    if (option.value && coincide && compatible) matches++;
                });
                status.textContent = query ? matches + ' opciones coinciden; selecciona en la lista.' : '';
            });
        };
        root.querySelectorAll('select').forEach(buscarSelect);
        function precioPropuesto(producto, cliente, fecha) {
            let precio = producto.precio;
            const vigentes = lista('precios_vigentes').filter(r => String(r.com_producto_id) === String(producto.id)
                && fecha >= r.vigente_desde && (!r.vigente_hasta || fecha <= r.vigente_hasta));
            const globales = vigentes.filter(r => r.com_cliente_id === null);
            const individuales = vigentes.filter(r => r.com_cliente_id !== null && String(r.com_cliente_id) === String(cliente.cliente_id));
            const tipos = lista('precios_tipo_cliente').filter(r => String(r.com_producto_id) === String(producto.id)
                && String(r.com_tipo_cliente_id) === String(cliente.com_tipo_cliente_id));
            const clientes = lista('precios_cliente').filter(r => String(r.com_producto_id) === String(producto.id)
                && String(r.com_cliente_id) === String(cliente.cliente_id));
            if ([globales, individuales, tipos, clientes].some(filas => filas.length > 1)) {
                throw new Error('Hay más de un precio aplicable al producto. Revisa su configuración antes de guardar.');
            }
            if (globales.length) precio = globales[0].precio;
            if (tipos.length) precio = tipos[0].precio;
            if (clientes.length) precio = clientes[0].precio;
            if (individuales.length) precio = individuales[0].precio;
            precio = String(precio == null ? '' : precio);
            if (/^\d{1,9}\.\d{5,6}$/.test(precio)) {
                const partes = precio.split('.');
                const escala = BigInt(partes[0])*1000000n + BigInt(partes[1].padEnd(6,'0'));
                const cuatro = (escala+50n)/100n;
                precio = String(cuatro/10000n)+'.'+String(cuatro%10000n).padStart(4,'0');
            }
            return {precio: precio, configuracion: clientes[0] && clientes[0].cat_sat_conf_imps_id};
        }
        if (form) {
            const lines = form.querySelector('[data-pf-lines]');
            let lineIndex = lines.querySelectorAll('[data-pf-line]').length;
            let emailIndex = form.querySelectorAll('[data-pf-email]').length;
            let relationIndex = form.querySelectorAll('[data-pf-relation]').length;
            const estado = form.querySelector('[data-pf-save-status]');
            const csd = form.querySelector('#pf-csd');
            const cliente = form.querySelector('#pf-cliente');
            const fecha = form.querySelector('#pf-fecha');
            const moneda = form.querySelector('#pf-moneda');
            const cambio = form.querySelector('#pf-cambio');
            const avisoCliente = document.createElement('p');
            avisoCliente.className = 'pf-help';
            avisoCliente.dataset.pfClientStatus = '';
            avisoCliente.setAttribute('role', 'status');
            avisoCliente.setAttribute('aria-live', 'polite');
            avisoCliente.setAttribute('aria-atomic', 'true');
            avisoCliente.hidden = true;
            cliente.closest('.pf-field').appendChild(avisoCliente);
            let dirty = false;
            let enviando = false;
            const marcar = () => {
                dirty = true;
                if (estado) estado.textContent = 'Cambios pendientes de guardar.';
            };
            const mostrarControles = scope => scope.querySelectorAll('[data-pf-remove-line],[data-pf-remove-email],[data-pf-remove-relation],[data-pf-remove-tax],[data-pf-add-tax]').forEach(b => { b.hidden = false; });
            mostrarControles(form);
            form.querySelectorAll('[data-pf-add-line],[data-pf-add-email],[data-pf-add-relation]').forEach(b => { b.hidden = false; });
            function micro(valor) {
                if (!/^\d{1,9}(?:\.\d{1,6})?$/.test(valor)) return null;
                const p = valor.split('.');
                return BigInt(p[0]) * 1000000n + BigInt((p[1] || '').padEnd(6, '0'));
            }
            function estimar() {
                const filas = Array.from(lines.querySelectorAll('[data-pf-line]'));
                let total = 0n;
                let valido = true;
                filas.forEach((line, n) => {
                    line.querySelector('[data-pf-line-number]').textContent = String(n + 1);
                    const cantidad = micro(line.querySelector('[data-pf-quantity]').value);
                    const precio = micro(line.querySelector('[data-pf-price]').value);
                    const descuento = micro(line.querySelector('[data-pf-discount]').value || '0');
                    if (cantidad === null || precio === null || descuento === null) { valido = false; return; }
                    const bruto = ((cantidad * precio / 1000000n + 5000n) / 10000n) * 10000n;
                    const dto = ((descuento + 5000n) / 10000n) * 10000n;
                    if (dto > bruto) { valido = false; return; }
                    total += bruto - dto;
                });
                form.querySelector('[data-pf-count]').textContent = String(filas.length);
                form.querySelector('[data-pf-empty]').hidden = filas.length !== 0;
                form.querySelector('[data-pf-expected-count]').value = String(filas.length);
                const importe = form.querySelector('[data-pf-estimate]');
                const centavos = total / 10000n;
                importe.textContent = valido ? '$' + (centavos / 100n).toLocaleString('es-MX') + '.' + String(centavos % 100n).padStart(2, '0') : '—';
                form.querySelector('[data-pf-add-line]').disabled = filas.length >= 500;
            }
            function cambiarImpuestos(group) {
                const activo = group.querySelector('[data-pf-tax-manual]').checked;
                group.querySelectorAll('[data-pf-tax-row] select').forEach(s => { s.disabled = !activo; });
                group.querySelector('[data-pf-add-tax]').disabled = !activo || group.querySelectorAll('[data-pf-tax-row]').length >= 20;
                group.querySelector('[data-pf-tax-help]').textContent = activo
                    ? 'Sustitución activa. Sin filas significa que no se aplican impuestos de este tipo.'
                    : 'Se aplicará la configuración de impuestos seleccionada.';
            }
            function proponerProducto(line, actualizarDescripcion) {
                const selector = line.querySelector('[data-pf-select="com_producto"]');
                const producto = item('com_producto', selector.value);
                const precio = line.querySelector('[data-pf-price]');
                if (!producto) {
                    if (actualizarDescripcion) {
                        line.querySelector('[data-pf-description]').value = '';
                        precio.value = '0';
                        ['cat_sat_obj_imp', 'cat_sat_conf_imps'].forEach(k => { line.querySelector('[data-pf-select="' + k + '"]').value = ''; });
                    }
                    line.querySelector('[data-pf-unit]').textContent = 'Se obtiene del producto';
                    line.querySelector('[data-pf-sat]').textContent = 'Se obtiene del producto';
                    return;
                }
                line.querySelector('[data-pf-unit]').textContent = producto.unidad || 'Sin unidad';
                line.querySelector('[data-pf-sat]').textContent = producto.clave_sat || 'Sin clave';
                if (actualizarDescripcion) {
                    line.querySelector('[data-pf-description]').value = producto.descripcion || '';
                    line.querySelector('[data-pf-select="cat_sat_obj_imp"]').value = String(producto.cat_sat_obj_imp_id || '');
                    line.querySelector('[data-pf-select="cat_sat_conf_imps"]').value = String(producto.cat_sat_conf_imps_id || '');
                    precio.dataset.pfManual = '0';
                    line.querySelectorAll('[data-pf-tax-group]').forEach(group => {
                        group.querySelector('[data-pf-tax-manual]').checked = false;
                        cambiarImpuestos(group);
                    });
                }
                if (actualizarDescripcion || precio.dataset.pfManual !== '1') {
                    try {
                        const propuesta = precioPropuesto(producto, item('com_sucursal', cliente.value) || {}, (fecha.value || catalogos.fecha_precios || '').slice(0,10));
                        precio.value = propuesta.precio;
                        precio.setCustomValidity('');
                        if (propuesta.configuracion) line.querySelector('[data-pf-select="cat_sat_conf_imps"]').value = String(propuesta.configuracion);
                    } catch (error) {
                        precio.value = '';
                        precio.setCustomValidity(error.message);
                        anunciar(error.message);
                    }
                }
            }
            function filtrarFacturas() {
                form.querySelectorAll('[data-pf-select="fc_factura"]').forEach(select => {
                    Array.from(select.options).forEach(option => {
                        if (!option.value) return;
                        const factura = item('fc_factura', option.value) || (option.dataset.pfGuardada === '1'
                            ? {empresa_id:option.dataset.pfEmpresa,com_sucursal_id:option.dataset.pfSucursal} : null);
                        const emisor = item('fc_csd', csd.value);
                        const compatible = factura && emisor && String(factura.empresa_id) === String(emisor.empresa_id)
                            && String(factura.com_sucursal_id) === String(cliente.value);
                        option.dataset.pfCompatible = compatible ? '1' : '0';
                        option.hidden = !compatible && !option.selected;
                    });
                });
            }
            function fechaCatalogo(valor) {
                if (typeof valor !== 'string') return '';
                const dia = valor.slice(0, 10);
                if (!/^\d{4}-\d{2}-\d{2}$/.test(dia)) return '';
                const instante = new Date(dia + 'T00:00:00Z');
                return !Number.isNaN(instante.getTime()) && instante.toISOString().slice(0, 10) === dia ? dia : '';
            }
            function filtrarCambio(proponer) {
                if (!cambio || !moneda) return '';
                const seleccionado = item('com_tipo_cambio', cambio.value);
                const limite = fechaCatalogo(fecha.value);
                const candidatos = lista('com_tipo_cambio').filter(r => String(r.cat_sat_moneda_id) === moneda.value
                    && fechaCatalogo(r.fecha) && limite && fechaCatalogo(r.fecha) <= limite);
                const ids = new Set(candidatos.map(r => String(r.id)));
                const conserva = seleccionado && ids.has(String(seleccionado.id));
                Array.from(cambio.options).forEach(option => {
                    if (!option.value) return;
                    option.dataset.pfCompatible = ids.has(option.value) ? '1' : '0';
                    option.hidden = !ids.has(option.value) && !option.selected;
                });
                // Abrir una captura no cambia el valor guardado ni selecciona uno nuevo.
                if (!proponer) return '';
                if (conserva) return 'Se conservó el tipo de cambio compatible que estaba seleccionado.';
                cambio.value = '';
                Array.from(cambio.options).forEach(option => { if (option.value) option.hidden = !ids.has(option.value); });
                if (!moneda.value) return 'Selecciona la moneda y un tipo de cambio compatible.';
                candidatos.sort((a, b) => fechaCatalogo(b.fecha).localeCompare(fechaCatalogo(a.fecha))
                    || (BigInt(a.id) < BigInt(b.id) ? 1 : (BigInt(a.id) > BigInt(b.id) ? -1 : 0)));
                const reciente = candidatos.find(r => Array.from(cambio.options).some(o => o.value === String(r.id) && !o.disabled));
                if (reciente) {
                    cambio.value = String(reciente.id);
                    return 'Se propuso el tipo de cambio más reciente no posterior a la fecha de la prefactura. Puedes cambiarlo.';
                }
                return limite ? 'No hay un tipo de cambio compatible con esa moneda y fecha. El campo quedó vacío; revisa su configuración.'
                    : 'Completa la fecha de la prefactura para proponer un tipo de cambio. El campo quedó vacío.';
            }
            function proponerDatosCliente() {
                const seleccionado = item('com_sucursal', cliente.value) || {};
                const faltantes = [];
                const campos = [
                    ['#pf-metodo', 'cat_sat_metodo_pago_id', 'cat_sat_metodo_pago', 'método de pago'],
                    ['#pf-forma', 'cat_sat_forma_pago_id', 'cat_sat_forma_pago', 'forma de pago'],
                    ['#pf-moneda', 'cat_sat_moneda_id', 'cat_sat_moneda', 'moneda'],
                    ['#pf-uso', 'cat_sat_uso_cfdi_id', 'cat_sat_uso_cfdi', 'uso del CFDI'],
                ];
                campos.forEach(([selector, campo, tabla, etiqueta]) => {
                    const select = form.querySelector(selector);
                    const valor = seleccionado[campo];
                    const idValido = (typeof valor === 'string' || (typeof valor === 'number' && Number.isSafeInteger(valor)))
                        && /^[1-9][0-9]*$/.test(String(valor));
                    const opcion = idValido && item(tabla, valor)
                        && Array.from(select.options).find(o => o.value === String(valor) && !o.disabled);
                    select.value = opcion ? opcion.value : '';
                    if (!opcion) faltantes.push(etiqueta);
                });
                const aviso = faltantes.length ? 'Sin configuración válida del cliente para: ' + faltantes.join(', ')
                    + '. Esos campos quedaron vacíos; complétalos antes de guardar.'
                    : 'Se propusieron método y forma de pago, moneda y uso del CFDI del cliente. Todos siguen editables.';
                const domicilio = String(seleccionado.domicilio_completo) === '0'
                    ? ' El domicilio del cliente está incompleto. Revísalo en Clientes antes de guardar la prefactura.' : '';
                return aviso + domicilio + ' ' + filtrarCambio(true);
            }
            function prepararLinea(line, nueva) {
                mostrarControles(line);
                line.querySelectorAll('select').forEach(buscarSelect);
                line.querySelector('[data-pf-price]').dataset.pfManual = nueva ? '0' : '1';
                line.querySelectorAll('[data-pf-tax-group]').forEach(cambiarImpuestos);
                if (!nueva) {
                    const producto = item('com_producto', line.querySelector('[data-pf-select="com_producto"]').value);
                    if (producto && !line.querySelector('[data-pf-unit]').textContent.trim()) {
                        line.querySelector('[data-pf-unit]').textContent = producto.unidad || '';
                    }
                }
            }
            lines.querySelectorAll('[data-pf-line]').forEach(line => prepararLinea(line, !line.querySelector('[data-pf-select="com_producto"]').value));
            function insertar(templateId, container, index) {
                const template = document.getElementById(templateId);
                const holder = document.createElement('template');
                holder.innerHTML = template.innerHTML.replace(/__INDEX__/g, String(index));
                const first = holder.content.firstElementChild;
                container.appendChild(holder.content);
                mostrarControles(first);
                first.querySelectorAll('select').forEach(buscarSelect);
                return first;
            }
            form.querySelector('[data-pf-add-line]').addEventListener('click', () => {
                if (lines.querySelectorAll('[data-pf-line]').length >= 500) return;
                const line = insertar('pf-line-template', lines, lineIndex++);
                prepararLinea(line, true);
                estimar(); marcar();
                line.querySelector('select').focus();
            });
            form.querySelector('[data-pf-add-email]').addEventListener('click', () => {
                const container = form.querySelector('[data-pf-emails]');
                if (container.querySelectorAll('[data-pf-email]').length >= 30) { anunciar('Puedes preparar hasta 30 destinatarios.'); return; }
                const row = insertar('pf-email-template', container, emailIndex++);
                row.querySelector('input').focus(); marcar();
            });
            form.querySelector('[data-pf-add-relation]').addEventListener('click', () => {
                const container = form.querySelector('[data-pf-relations]');
                if (container.querySelectorAll('[data-pf-relation]').length >= 100) { anunciar('Puedes preparar hasta 100 relaciones.'); return; }
                const row = insertar('pf-relation-template', container, relationIndex++);
                filtrarFacturas(); row.querySelector('select').focus(); marcar();
            });
            function agregarImpuesto(group) {
                const clase = group.dataset.pfTaxGroup;
                const rows = group.querySelector('[data-pf-tax-rows]');
                if (!group.querySelector('[data-pf-tax-manual]').checked || rows.children.length >= 20) return;
                const line = group.closest('[data-pf-line]');
                const prefix = line.querySelector('[data-pf-price]').name.replace(/\[valor_unitario\]$/, '');
                const index = group.dataset.pfTaxNext || String(rows.children.length);
                group.dataset.pfTaxNext = String(Number(index) + 1);
                const row = document.createElement('div'); row.className = 'pf-tax-row'; row.dataset.pfTaxRow = '';
                [['cat_sat_tipo_impuesto','Impuesto'],['cat_sat_tipo_factor','Tipo de factor'],['cat_sat_factor','Tasa o cuota']].forEach(([tabla, etiqueta]) => {
                    const field = document.createElement('div'); field.className = 'pf-field';
                    const label = document.createElement('label'); label.textContent = etiqueta;
                    const select = document.createElement('select');
                    select.name = prefix + '[' + clase + '][' + index + '][' + tabla + '_id]';
                    select.id = 'pf-tax-dynamic-' + lineIndex + '-' + clase + '-' + index + '-' + tabla + '-' + Math.random().toString(36).slice(2,8);
                    select.required = true; label.htmlFor = select.id;
                    select.appendChild(new Option('Selecciona una opción', ''));
                    lista(tabla).forEach(r => select.appendChild(new Option(String(r.codigo || '') + ' ' + String(r.descripcion || ''), String(r.id))));
                    field.append(label, select); row.appendChild(field);
                });
                const remove = document.createElement('button'); remove.type = 'button'; remove.className = 'pf-button pf-danger'; remove.dataset.pfRemoveTax = ''; remove.textContent = 'Quitar impuesto';
                row.appendChild(remove); rows.appendChild(row); row.querySelectorAll('select').forEach(buscarSelect); cambiarImpuestos(group); row.querySelector('select').focus(); marcar();
            }
            form.addEventListener('click', event => {
                const button = event.target.closest('button');
                if (!button || !form.contains(button)) return;
                const opciones = [['pfRemoveLine','[data-pf-line]'],['pfRemoveEmail','[data-pf-email]'],['pfRemoveRelation','[data-pf-relation]'],['pfRemoveTax','[data-pf-tax-row]']];
                for (const [key, selector] of opciones) {
                    if (key in button.dataset) {
                        const row = button.closest(selector);
                        const group = row.closest('[data-pf-tax-group]');
                        row.remove(); if (group) cambiarImpuestos(group); estimar(); marcar(); anunciar('Se quitó el elemento de la captura. Guarda para confirmar los cambios.'); return;
                    }
                }
                if ('pfAddTax' in button.dataset) agregarImpuesto(button.closest('[data-pf-tax-group]'));
            });
            form.addEventListener('input', event => {
                if (event.target.classList.contains('pf-select-search')) return;
                if (event.target.matches('[data-pf-price]')) { event.target.dataset.pfManual = '1'; event.target.setCustomValidity(''); }
                marcar(); estimar();
            });
            form.addEventListener('change', event => {
                const target = event.target;
                if (target.matches('[data-pf-select="com_producto"]')) { proponerProducto(target.closest('[data-pf-line]'), true); estimar(); anunciar('Se propusieron la descripción, la unidad, el precio y los datos de impuestos del producto. Puedes editarlos.'); }
                if (target.matches('[data-pf-tax-manual]')) cambiarImpuestos(target.closest('[data-pf-tax-group]'));
                if (target === csd) {
                    const r = item('fc_csd', csd.value);
                    [['#pf-domicilio','dp_calle_pertenece_id'],['#pf-regimen','cat_sat_regimen_fiscal_id']].forEach(([selector,key]) => {
                        if (r && r[key]) form.querySelector(selector).value = String(r[key]);
                    });
                    filtrarFacturas();
                }
                if (target === cliente) {
                    const aviso = proponerDatosCliente();
                    lines.querySelectorAll('[data-pf-line]').forEach(line => proponerProducto(line, false));
                    filtrarFacturas(); estimar();
                    avisoCliente.textContent = aviso + ' Los precios editados se conservaron.';
                    avisoCliente.hidden = false;
                }
                if (target === moneda) {
                    const aviso = filtrarCambio(true);
                    if (aviso) anunciar(aviso);
                }
                marcar();
            });
            function renumerar() {
                const filas = Array.from(lines.querySelectorAll('[data-pf-line]'));
                filas.forEach((line,n) => {
                    line.querySelectorAll('[name]').forEach(input => { input.name = input.name.replace(/^partidas\[[^\]]+\]/, 'partidas[' + n + ']'); });
                    line.querySelectorAll('[data-pf-tax-group]').forEach(group => {
                        group.querySelectorAll('[data-pf-tax-row]').forEach((row,i) => row.querySelectorAll('[name]').forEach(input => {
                            input.name = input.name.replace(/\[(traslados|retenciones)\]\[[^\]]+\]/, '[$1][' + i + ']');
                        }));
                    });
                });
                form.querySelectorAll('[data-pf-relation]').forEach((row,n) => row.querySelectorAll('[name]').forEach(input => { input.name = input.name.replace(/^relaciones\[[^\]]+\]/, 'relaciones[' + n + ']'); }));
                form.querySelector('[data-pf-expected-count]').value = String(filas.length);
            }
            form.addEventListener('submit', event => {
                if (enviando) { event.preventDefault(); return; }
                if (!form.reportValidity()) { event.preventDefault(); return; }
                renumerar();
                form.querySelectorAll('[data-pf-email]').forEach(row => { if (!row.querySelector('input[type="email"]').value.trim()) row.remove(); });
                form.querySelectorAll('[data-pf-relation]').forEach(row => { if (Array.from(row.querySelectorAll('select')).every(s => !s.value)) row.remove(); });
                renumerar();
                enviando = true; dirty = false;
                const save = form.querySelector('[data-pf-save]');
                if (save) { save.disabled = true; save.textContent = 'Guardando prefactura…'; }
                if (estado) estado.textContent = 'Guardando y calculando los importes.';
            });
            window.addEventListener('beforeunload', event => { if (dirty && !enviando) { event.preventDefault(); event.returnValue = ''; } });
            const tipo = form.querySelector('#pf-tipo-comprobante');
            if (tipo && !tipo.value) {
                const ingreso = lista('cat_sat_tipo_de_comprobante').find(r => r.codigo === 'I');
                if (ingreso) tipo.value = String(ingreso.id);
            }
            filtrarCambio(false); filtrarFacturas(); estimar();
        }
        // Confirmación accesible: las escrituras siguen siendo formularios POST convencionales.
        let pendiente = null;
        let aprobado = false;
        const dialog = document.createElement('dialog');
        dialog.className = 'pf-dialog';
        const title = document.createElement('h2'); title.id = 'pf-confirm-title'; title.textContent = 'Confirma el siguiente paso';
        const text = document.createElement('p'); text.id = 'pf-confirm-text';
        const actions = document.createElement('div'); actions.className = 'pf-actions';
        const cancel = document.createElement('button'); cancel.type = 'button'; cancel.className = 'pf-button pf-secondary'; cancel.textContent = 'Volver a revisar';
        const accept = document.createElement('button'); accept.type = 'button'; accept.className = 'pf-button pf-primary'; accept.textContent = 'Confirmar';
        actions.append(cancel, accept); dialog.append(title, text, actions);
        dialog.setAttribute('aria-labelledby', title.id); dialog.setAttribute('aria-describedby', text.id); root.appendChild(dialog);
        cancel.addEventListener('click', () => { dialog.close(); pendiente = null; });
        accept.addEventListener('click', () => { const target = pendiente; pendiente = null; dialog.close(); if (target) { aprobado = true; target.requestSubmit(); } });
        root.querySelectorAll('form[data-pf-confirm]').forEach(target => target.addEventListener('submit', event => {
            if (target.dataset.pfSubmitting === '1') { event.preventDefault(); return; }
            if (aprobado) {
                aprobado = false; target.dataset.pfSubmitting = '1'; target.querySelectorAll('button[type="submit"]').forEach(b => { b.disabled = true; b.textContent = 'Procesando…'; }); return;
            }
            event.preventDefault();
            if (typeof dialog.showModal !== 'function') {
                if (window.confirm(target.dataset.pfConfirm)) { aprobado = true; target.requestSubmit(); }
                return;
            }
            pendiente = target; text.textContent = target.dataset.pfConfirm; dialog.showModal(); cancel.focus();
        }));
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', iniciar, {once:true});
    else iniciar();
}());
