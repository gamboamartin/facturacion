/* Presentación de acciones autorizadas; las rutas y los permisos provienen del servidor. */
(function () {
    'use strict';
    var consulta = new URL(window.location.href).searchParams;
    var seccion = consulta.get('seccion');
    if (['fc_factura', 'fc_nota_credito', 'fc_complemento_pago'].indexOf(seccion) === -1
        || consulta.get('accion') !== 'lista' || typeof window.asigna_columnDefs !== 'function') return;
    var nombres = {fc_factura: ['factura', 'facturas'], fc_nota_credito: ['nota de crédito', 'notas de crédito'], fc_complemento_pago: ['complemento de pago', 'complementos de pago']};
    var singular = nombres[seccion][0];
    var plural = nombres[seccion][1];
    var etiquetas = {
        ver_prefactura: 'Ver prefactura', consulta: 'Consultar ' + singular, modifica: 'Abrir ' + singular, descargar_por_separado: 'Descargar XML y PDF',
        elimina: 'Eliminar ' + singular, elimina_bd: 'Eliminar ' + singular,
        timbra_xml: 'Timbrar ' + singular, cancela: 'Cancelar ' + singular, cancela_bd: 'Cancelar ' + singular,
        descarga_xml: 'Descargar XML', descarga_pdf: 'Descargar PDF',
        descargar_zip: 'Descargar ZIP', descargar_zip_xml: 'Descargar ZIP',
        envia_por_correo: 'Enviar por correo', agrega_correo: 'Agregar correos'
    };
    function accionesPermitidas(row, campos) {
        var acciones = [];
        var vistos = new Set();
        campos.forEach(function (campo) {
            if (!row || typeof row[campo] !== 'string') return;
            var inerte = document.createElement('template');
            inerte.innerHTML = row[campo];
            var original = inerte.content.querySelector('a');
            if (!original || !original.getAttribute('href')) return;
            var href = original.getAttribute('href');
            var url;
            try { url = new URL(href, window.location.href); } catch (_) { return; }
            if (!['http:', 'https:'].includes(url.protocol) || href.trim().startsWith('#')) return;
            var clave = campo === 'prefactura_consulta' ? 'ver_prefactura' : (url.searchParams.get('accion') || String(campo));
            var identidad = clave + ' ' + url.href;
            if (vistos.has(identidad)) return;
            vistos.add(identidad);
            // Mantener atributos de acceso y comportamiento declarados por el servidor.
            // El contenido se presenta como texto; no se ejecutan HTML ni handlers embebidos.
            var enlace = original.cloneNode(false);
            Array.from(enlace.attributes).forEach(function (atributo) {
                if (/^on/i.test(atributo.name)) enlace.removeAttribute(atributo.name);
            });
            enlace.setAttribute('href', href);
            enlace.dataset.fcAction = clave;
            enlace.textContent = etiquetas[clave] || original.getAttribute('title') || original.textContent.trim() || clave.replace(/_/g, ' ');
            enlace.title = enlace.textContent;
            var target = original.getAttribute('target');
            if (target) enlace.setAttribute('target', target);
            var rel = original.getAttribute('rel') || '';
            if (target === '_blank') rel = (rel + ' noopener noreferrer').trim();
            if (rel) enlace.setAttribute('rel', rel);
            if (original.hasAttribute('disabled') || original.getAttribute('aria-disabled') === 'true' || original.classList.contains('disabled')) {
                enlace.setAttribute('aria-disabled', 'true');
                enlace.tabIndex = -1;
            }
            acciones.push(enlace);
        });
        return acciones;
    }
    function renderAcciones(row, campos) {
        var acciones = accionesPermitidas(row, seccion === 'fc_factura' ? campos.concat(['prefactura_consulta']) : campos);
        if (!acciones.length) return '<span class="fc-list-no-actions">Sin acciones disponibles</span>';
        var contenedor = document.createElement('div');
        contenedor.className = 'fc-list-row-actions';
        contenedor.dataset.fcFolio = String(row[seccion + '_folio'] || row.folio || '');
        var abrir = acciones.find(function (enlace) { return enlace.dataset.fcAction === 'consulta'; })
            || acciones.find(function (enlace) { return enlace.dataset.fcAction === 'modifica'; });
        var accesos = [abrir].concat(['descargar_por_separado', 'ver_prefactura'].map(function (clave) {
            return acciones.find(function (enlace) { return enlace.dataset.fcAction === clave; });
        }));
        accesos.filter(Boolean).forEach(function (original) {
            var clave = original.dataset.fcAction;
            var rapido = original.cloneNode(true);
            rapido.classList.add('fc-list-quick', 'fc-list-quick-' + clave);
            rapido.textContent = {consulta: 'Consultar', modifica: 'Abrir', descargar_por_separado: 'XML + PDF', ver_prefactura: 'Prefactura'}[clave];
            contenedor.appendChild(rapido);
        });
        var mas = document.createElement('button');
        mas.type = 'button';
        mas.className = 'fc-list-more';
        mas.setAttribute('data-fc-list-actions', '');
        mas.setAttribute('aria-haspopup', 'dialog');
        mas.textContent = 'Más acciones';
        mas.setAttribute('aria-label', 'Más acciones de ' + contenedor.dataset.fcFolio);
        contenedor.appendChild(mas);
        var fuente = document.createElement('template');
        fuente.className = 'fc-list-actions-source';
        acciones.forEach(function (enlace) { fuente.content.appendChild(enlace); });
        contenedor.appendChild(fuente);
        return contenedor.outerHTML;
    }
    if (window.jQuery && window.jQuery.fn.dataTable) {
        window.jQuery.extend(true, window.jQuery.fn.dataTable.defaults, {language: {
            processing: 'Consultando ' + plural + '…', search: 'Buscar:', searchPlaceholder: 'Folio, cliente o RFC',
            lengthMenu: 'Mostrar _MENU_ ' + plural, info: '_START_–_END_ de _TOTAL_ ' + plural,
            infoEmpty: 'Sin ' + plural + ' para mostrar', infoFiltered: '(filtradas de _MAX_)',
            zeroRecords: 'No hay ' + plural + ' que coincidan con la búsqueda.', emptyTable: 'Todavía no hay ' + plural + ' para mostrar.',
            paginate: {first: 'Primera', last: 'Última', next: 'Siguiente', previous: 'Anterior'},
            select: {rows: {'_': '%d comprobantes seleccionados', '0': '', '1': '1 comprobante seleccionado'}}
        }});
        window.jQuery(document).on('preInit.dt.fcListaSegura', function (_evento, settings) {
            var tabla = settings.nTable;
            if (!tabla || !tabla.classList.contains('datatable') || !settings.ajax || typeof settings.ajax !== 'object') return;
            var originalAjax = settings.ajax;
            function falloConsulta(estadoHttp) {
                tabla.dataset.fcListError = '1';
                window.jQuery(tabla).closest('.dataTables_wrapper').find('.dataTables_processing').hide();
                document.dispatchEvent(new CustomEvent('fc:list-error', {detail: {message: estadoHttp === 401 || estadoHttp === 403
                    ? 'La sesión o tus permisos cambiaron. Actualiza la página para comprobar tu acceso.'
                    : 'No se pudo consultar la lista. Los resultados anteriores se conservan; vuelve a intentarlo para actualizarlos.'}}));
                window.jQuery(tabla).trigger('xhr.dt', [settings, null, null]);
            }
            // La API ajax de DataTables acepta una función: devolver solo respuestas válidas
            // evita perder las filas anteriores o mostrar contadores NaN ante un error.
            settings.ajax = function (data, callback) {
                function falloActual(respuesta) {
                    if (Number(data.draw) < Number(settings.iDraw)) return;
                    falloConsulta(respuesta && respuesta.status);
                }
                var payload = window.jQuery.extend(true, {}, data);
                if (typeof originalAjax.data === 'function') {
                    payload = originalAjax.data(payload, settings) || payload;
                } else if (originalAjax.data) {
                    window.jQuery.extend(true, payload, originalAjax.data);
                }
                settings.oAjaxData = payload;
                return window.jQuery.ajax(window.jQuery.extend({cache: false, timeout: 60000, type: settings.sServerMethod || 'GET'}, originalAjax, {
                    data: payload,
                    dataType: 'json',
                    success: function (json) {
                        var contadorValido = function (valor) {
                            return (typeof valor === 'number' || typeof valor === 'string' && /^\d+$/.test(valor)) &&
                                Number.isSafeInteger(Number(valor)) && Number(valor) >= 0;
                        };
                        if (!json || json.error || !Array.isArray(json.data) ||
                            !json.data.every(function (row) { return row && typeof row === 'object' && !Array.isArray(row); }) ||
                            !contadorValido(json.recordsTotal) || !contadorValido(json.recordsFiltered)) {
                            falloActual();
                            return;
                        }
                        delete tabla.dataset.fcListError;
                        settings.json = json;
                        callback(json);
                    },
                    error: falloActual
                }));
            };
        });
    }
    var asignar = window.asigna_columnDefs;
    window.asigna_columnDefs = function (definiciones) {
        var menus = {};
        var ordenadas = definiciones.map(function (definicion, indice) {
            if (definicion.type !== 'menu' || !Array.isArray(definicion.rendered)) return definicion;
            var acciones = definicion.rendered.slice();
            var posicion = acciones.indexOf('descargar_por_separado');
            if (posicion > 0) acciones.unshift(acciones.splice(posicion, 1)[0]);
            menus[indice] = acciones.slice();
            return Object.assign({}, definicion, {rendered: acciones});
        });
        var resultado = asignar(ordenadas);
        Object.keys(menus).forEach(function (indice) {
            resultado[indice].render = function (data, tipo, row, meta) {
                return tipo === 'display' ? renderAcciones(row, menus[indice]) : '';
            };
            resultado[indice].className = (resultado[indice].className || '') + ' fc-list-actions-cell';
            resultado[indice].orderable = false;
            resultado[indice].searchable = false;
        });
        return resultado;
    };
}());
