// Pure projection of persisted totals, not a client-side financial calculation.
function nc_totales_respuesta(json) {
    if (!json || !json.registro_obj || !json.registro_puro) return null;
    const campos = {
        subtotal: 'sub_total', descuento: 'total_descuento',
        impuestos_trasladados: 'total_traslados', impuestos_retenidos: 'total_retenciones', total: 'total'
    };
    const numero = function(value) {
        return (typeof value === 'number' || (typeof value === 'string' && value.trim() !== '')) &&
            Number.isFinite(Number(value));
    };
    if (!numero(json.registro_puro.total_retenciones)) return null;
    const totales = {};
    for (const campo of Object.keys(campos)) {
        const valor = json.registro_obj['fc_nota_credito_' + campos[campo]];
        if (!numero(valor)) return null;
        totales[campo] = Number(valor).toFixed(2);
    }
    return totales;
}

// Modification returns the refreshed joined row in registro_actualizado, not registro_obj.
function nc_modificacion_respuesta(json) {
    if (!json || (json.error && json.error !== '0') || !json.registro_puro || !json.registro_actualizado) return null;
    const id = String(json.registro_id);
    if (!/^[1-9][0-9]*$/.test(id) || String(json.registro_puro.id) !== id) return null;
    const cabecera = nc_totales_respuesta({registro_obj: json.registro_actualizado, registro_puro: json.registro_puro});
    if (!cabecera) return null;
    const partida = {};
    for (const campo of ['cantidad', 'valor_unitario', 'descuento', 'sub_total_base', 'sub_total', 'total_traslados', 'total_retenciones', 'total']) {
        const valor = json.registro_puro[campo];
        if (!((typeof valor === 'number' || (typeof valor === 'string' && valor.trim() !== '')) && Number.isFinite(Number(valor)))) return null;
        partida[campo] = String(valor);
    }
    return {id: id, cabecera: cabecera, partida: partida};
}
function nc_aplica_modificacion(contenedores, json) {
    if (json && json.error && json.error !== '0') {
        alert(typeof json.mensaje === 'string' ? json.mensaje : 'El servidor rechazó la modificación.');
        return false;
    }
    const datos = nc_modificacion_respuesta(json);
    const fallo = function () { alert('No fue posible actualizar los importes en pantalla. Recarga la nota antes de volver a modificarla.'); return false; };
    if (!datos) return fallo();
    const fila = contenedores.cte_formulario;
    const entrada = fila.children('.tr_data_partida');
    const resumen = entrada.next('tr').children('td');
    const importe = entrada.children('td').eq(2).children('input[disabled]');
    const cabecera = $('.form-main form.form-additional').first();
    const controles = {};
    const campos = ['cantidad', 'valor_unitario', 'descuento'];
    if (fila.length !== 1 || entrada.length !== 1 || resumen.length !== 4 || importe.length !== 1 ||
        String(contenedores.td_fc_partida_descripcion.data('fc_partida_factura_id')) !== datos.id) return fallo();
    for (const campo of campos) {
        controles[campo] = entrada.find('input.fc_partida_' + campo);
        if (controles[campo].length !== 1) return fallo();
    }
    const totales = {};
    for (const campo of Object.keys(datos.cabecera)) {
        totales[campo] = cabecera.find('[id="' + campo + '"]');
        if (totales[campo].length !== 1) return fallo();
    }
    // All response values and targets were checked before the first DOM mutation.
    campos.forEach(function (campo) { controles[campo].val(datos.partida[campo]); });
    importe.val(datos.partida.sub_total_base);
    const etiquetas = ['Sub Total: ', 'Traslados: ', 'Retenciones: ', 'Total: '];
    ['sub_total', 'total_traslados', 'total_retenciones', 'total'].forEach(function (campo, indice) {
        resumen.eq(indice).empty().append($('<b>').text(etiquetas[indice])).append(document.createTextNode(Number(datos.partida[campo]).toFixed(2)));
    });
    Object.keys(totales).forEach(function (campo) { totales[campo].val(datos.cabecera[campo]); });
    return true;
}

let session_id = getParameterByName('session_id');
let adm_menu_id = getParameterByName('adm_menu_id');


let sl_cat_sat_forma_pago = $("#cat_sat_forma_pago_id");
let sl_cat_sat_metodo_pago = $("#cat_sat_metodo_pago_id");
let sl_cat_sat_moneda = $("#cat_sat_moneda_id");
let sl_cat_sat_uso_cfdi = $("#cat_sat_uso_cfdi_id");
let sl_com_sucursal = $("#com_sucursal_id");
let txt_fecha = $("#fecha");
let sl_com_tipo_cambio = $("#com_tipo_cambio_id");


let sl_com_producto = $("#com_producto_id");
let sl_cat_sat_conf_imps_id = $("#cat_sat_conf_imps_id");
let txt_descripcion = $("#descripcion");
let txt_unidad = $("#unidad");
let txt_impuesto = $("#impuesto");
let txt_tipo_factor = $("#tipo_factor");
let txt_factor = $("#factor");
let txt_cantidad = $("#cantidad");
let txt_valor_unitario = $("#valor_unitario");
let txt_descuento = $(".partidas #descuento");
let txt_subtotal = $(".partidas #subtotal");
let txt_total = $(".partidas #total");
let txt_cuenta_predial = $("#cuenta_predial");
let hidden_registro_id = $("input[name='registro_id']");
let btn_alta_partida = $("#btn-alta-partida");
let entidad_partida = 'fc_partida_nc';
let entidad_factura = 'fc_nota_credito';




sl_com_sucursal.change(function () {
    change_moneda();
});

ejecuciones_partida(entidad_factura,entidad_partida);

btn_alta_partida.click(function () {
    const boton = $(this);
    if (boton.prop('disabled') || sl_com_producto.is(':disabled')) return false;
    const etiqueta = boton.text();
    function errorCaptura(mensaje) {
        if (document.getElementById('nc-editor-status')) {
            document.dispatchEvent(new CustomEvent('nc:partida-error', {detail: {mensaje: mensaje}}));
        } else alert(mensaje);
    }

    let cantidad = txt_cantidad.val();
    let valor_unitario = txt_valor_unitario.val();
    let com_producto_id = sl_com_producto.val();
    let descripcion = txt_descripcion.val();
    let descuento = txt_descuento.val();
    let cuenta_predial = txt_cuenta_predial.val();
    let cat_sat_conf_imps_id = sl_cat_sat_conf_imps_id.val();
    let registro_id = hidden_registro_id.val();

    if (!Number.isFinite(Number(cantidad)) || Number(cantidad) <= 0) {
        errorCaptura('La cantidad debe ser mayor a 0');
        txt_cantidad.focus();
        return false;
    }
    if (!Number.isFinite(Number(valor_unitario)) || Number(valor_unitario) <= 0) {
        errorCaptura('La valor unitario debe ser mayor a 0');
        txt_valor_unitario.focus();
        return false;
    }
    if(com_producto_id === ''){
        errorCaptura('La seleccione un producto');
        sl_com_producto.focus();
        return false;
    }
    if(cat_sat_conf_imps_id === ''){
        errorCaptura('La seleccione una Configuracion');
        sl_cat_sat_conf_imps_id.focus();
        return false;
    }
    if(descripcion === ''){
        errorCaptura('Integre una descripcion');
        txt_descripcion.focus();
        return false;
    }
    if(descuento === ''){
        descuento = 0;
    }

    let selected_producto = sl_com_producto.find('option:selected');
    let aplica_predial = selected_producto.data('com_producto_aplica_predial');


    if(aplica_predial === 'activo'){
        if(txt_cuenta_predial.val() === ''){
            errorCaptura('Agregue una cuenta predial');
            txt_cuenta_predial.focus();
            return false;
        }
    }



    boton.prop('disabled', true).text('Agregando…');
    let url = get_url(entidad_partida,"alta_bd", {});
    $.ajax({
        // la URL para la petición
        url : url,
        // la información a enviar
        // (también es posible utilizar una cadena de datos)
        data : {com_producto_id: com_producto_id, descripcion: descripcion,cantidad: cantidad,
            valor_unitario: valor_unitario, descuento: descuento,cat_sat_conf_imps_id:cat_sat_conf_imps_id,
            key_entidad_factura_id:registro_id,cuenta_predial: cuenta_predial } ,

        // especifica si será una petición POST o GET
        type : 'POST',
        dataType: 'json',

        // el tipo de información que se espera de respuesta


        // código a ejecutar si la petición es satisfactoria;
        // la respuesta es pasada como argumento a la función
        success : function(json) {
            // The ORM returns the refreshed NC header after regenerating totals.
            // Validate before clearing the entry form or changing displayed amounts.
            if (!json || (json.error && json.error !== '0')) {
                errorCaptura('No se pudo agregar el concepto. La captura se conservó; revisa los datos e intenta de nuevo.');
                return false;
            }
            const totales = nc_totales_respuesta(json);
            const fila = json.registro_puro;
            const producto = json.registro_obj;
            const decimal = valor => (typeof valor === 'number' && Number.isFinite(valor)) ||
                (typeof valor === 'string' && /^[+-]?(?:\d+(?:\.\d*)?|\.\d+)$/.test(valor.trim()) && Number.isFinite(Number(valor)));
            const importes = ['cantidad','valor_unitario','descuento','sub_total_base','sub_total','total_traslados','total_retenciones','total'];
            const datosProducto = ['com_producto_codigo','cat_sat_unidad_descripcion','cat_sat_obj_imp_descripcion'];
            if (!totales || !fila || !producto || !/^[1-9][0-9]*$/.test(String(json.registro_id)) ||
                String(fila.id) !== String(json.registro_id) || typeof fila.descripcion !== 'string' ||
                !importes.every(campo => decimal(fila[campo])) || !datosProducto.every(campo => typeof producto[campo] === 'string')) {
                errorCaptura('No se pudo confirmar el guardado del concepto. La captura se conservó; revisa la nota antes de volver a agregarlo.');
                return false;
            }
            Object.keys(totales).forEach(function(campo) {
                $(".form-main form.form-additional").first().find('[id="' + campo + '"]').val(totales[campo]);
            });

            sl_com_producto.val(-1);
            sl_com_producto.selectpicker('refresh');
            txt_descripcion.val('');
            txt_cantidad.val(0);
            txt_valor_unitario.val(0);
            txt_subtotal.val(0);
            txt_total.val(0);



            let fc_partida_id = json.registro_id;

            const escapar = valor => String(valor).replace(/[&<>"']/g,
                caracter => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[caracter]));
            const datosHtml = {registro_puro: {...fila, descripcion: escapar(fila.descripcion)},
                registro_obj: Object.fromEntries(datosProducto.map(campo => [campo, escapar(producto[campo])]))};
            let td_fc_partida_descripcion_html = td_fc_partida_descripcion(datosHtml);


            let td_fc_partida_cantidad =td_input('fc_partida_cantidad','cantidad',json.registro_puro.cantidad);
            let td_fc_partida_valor_unitario =td_input('fc_partida_valor_unitario','valor_unitario',json.registro_puro.valor_unitario);

            let td_fc_partida_importe = "<td><input type='text' class='form-control form-control-sm' disabled value='"+json.registro_puro.sub_total_base+"' /></td>";


            let td_fc_partida_descuento =td_input('fc_partida_descuento','descuento',json.registro_puro.descuento);


            let td_fc_partida_sub_total = "<td><b>Sub Total: </b>"+json.registro_puro.sub_total+"</td>";
            let td_fc_partida_traslados = "<td><b>Traslados: </b>"+json.registro_puro.total_traslados+"</td>";
            let td_fc_partida_retenciones = "<td><b>Retenciones: </b>"+json.registro_puro.total_retenciones+"</td>";
            let td_fc_partida_total = "<td><b>Total: </b>"+json.registro_puro.total+"</td>";

            let tr_tags =tr_tags_partida();
            let tr_inputs_montos = "<tr class='tr_data_partida'>"+td_fc_partida_cantidad+td_fc_partida_valor_unitario+td_fc_partida_importe+td_fc_partida_descuento+"</tr>";

            let tr_data_producto_html = tr_data_producto(datosHtml);
            let tr_montos = tr_inputs_montos+"<tr>"+td_fc_partida_sub_total+td_fc_partida_traslados+td_fc_partida_retenciones+td_fc_partida_total+"</tr>";
            let tr_buttons = "<tr class='tr_elimina_partida'>"+
                "<td colspan='5' class='td_elimina_partida'>"+
                "<button type='button' class='btn btn-danger col-md-12 elimina_partida' data-fc_partida_factura_id='"+json.registro_puro.id+"' value='elimina' name='btn_action_next'>Elimina</button>"+
                "</td> </tr>";

            let table_full = "" +
                "<form method='post' action='./index.php?seccion="+entidad_factura+"&accion=modifica_partida_bd&registro_id="+registro_id+"&adm_menu_id="+adm_menu_id+"&session_id="+session_id+"&registro_partida_id="+fc_partida_id+"'>"+
                "<table class='table table-striped data-partida' style='border: 2px solid'><tbody>"+
                td_fc_partida_descripcion_html+tr_data_producto_html+tr_tags+tr_montos+tr_buttons+
                "</tbody>" +
                "</table>"+
                "</form>";
            $("#row-partida").prepend(table_full);

            ejecuciones_partida(entidad_factura,entidad_partida);
            document.dispatchEvent(new CustomEvent('nc:partida-agregada'));
            if (!document.getElementById('nc-editor-status')) alert('Concepto agregado correctamente');

        },

        // código a ejecutar si la petición falla;
        // son pasados como argumentos a la función
        // el objeto de la petición en crudo y código de estatus de la petición
        error : function(xhr, status) {

            errorCaptura('No se pudo guardar el concepto. La captura se conservó; vuelve a intentarlo.');

        },

        // código a ejecutar sin importar si la petición falló o no
        complete : function(xhr, status) {
            boton.prop('disabled', false).text(etiqueta);
        }
    });

});

sl_com_producto.change(function () {
    let selected = $(this).find('option:selected');
    let descripcion = selected.data(`com_producto_descripcion`);
    let unidad = selected.data(`cat_sat_unidad_descripcion`);
    let impuesto = selected.data(`cat_sat_obj_imp_descripcion`);
    let tipo_factor = selected.data(`cat_sat_tipo_factor_descripcion`);
    let factor = selected.data(`cat_sat_factor_factor`);
    let aplica_predial = selected.data('com_producto_aplica_predial');
    let cat_sat_conf_imps_id = selected.data('cat_sat_conf_imps_id');

    txt_cuenta_predial.prop( "disabled", true );
    if(aplica_predial === 'activo'){
        txt_cuenta_predial.prop( "disabled", false );
    }
    sl_cat_sat_conf_imps_id.val(cat_sat_conf_imps_id);
    sl_cat_sat_conf_imps_id.selectpicker('refresh');

    txt_descripcion.val(descripcion);
    txt_unidad.val(unidad);
    txt_impuesto.val(impuesto);
    txt_tipo_factor.val(tipo_factor);
    txt_factor.val(factor);
});

txt_cantidad.on('input', function () {
    let valor = $(this).val();
    let valor_unitario = txt_valor_unitario.val();
    let subtotal = valor * valor_unitario;
    let descuento = txt_descuento.val();
    let total = subtotal - descuento;

    txt_subtotal.val(subtotal);
    txt_total.val(total);
});

txt_valor_unitario.on('input', function () {
    let valor = $(this).val();
    let cantidad = txt_cantidad.val();
    let subtotal = valor * cantidad;
    let descuento = txt_descuento.val();
    let total = subtotal - descuento;

    txt_subtotal.val(subtotal);
    txt_total.val(total);
});

txt_descuento.on('input', function () {
    let valor = $(this).val();
    let cantidad = txt_cantidad.val();
    let valor_unitario = txt_valor_unitario.val();
    let subtotal = cantidad * valor_unitario;

    if (valor > subtotal){
        alert("El descuento no puede superar al subtotal obtenido")
        valor = 0;
        $(this).val(0);
    }

    let total = subtotal - valor;

    txt_subtotal.val(subtotal);
    txt_total.val(total);
});

sl_cat_sat_moneda.change(function () {
    change_moneda();

});



