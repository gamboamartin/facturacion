let session_id = getParameterByName('session_id');
let adm_menu_id = getParameterByName('adm_menu_id');


let sl_cat_sat_forma_pago = $("#cat_sat_forma_pago_id");
let sl_cat_sat_metodo_pago = $("#cat_sat_metodo_pago_id");
let sl_cat_sat_moneda = $("#cat_sat_moneda_id");
let sl_cat_sat_uso_cfdi = $("#cat_sat_uso_cfdi_id");
let sl_com_sucursal = $("#com_sucursal_id");


let sl_com_producto = $("#frm-partida #com_producto_id");
let sl_com_tipo_cambio = $("#com_tipo_cambio_id");
let sl_cat_sat_conf_imps_id = $("#frm-partida #cat_sat_conf_imps_id");
let sl_cat_sat_obj_imp_id = $("#frm-partida #cat_sat_obj_imp_id");
let txt_descripcion = $("#frm-partida [name='descripcion']").first();
let txt_unidad = $("#frm-partida #unidad");
let txt_impuesto = $("#frm-partida #impuesto");
let txt_tipo_factor = $("#frm-partida #tipo_factor");
let txt_factor = $("#frm-partida #factor");
let txt_cantidad = $("#frm-partida #cantidad");
let txt_valor_unitario = $("#frm-partida #valor_unitario");
let txt_descuento = $("#frm-partida #descuento");
let txt_subtotal = $("#frm-partida #subtotal");
let txt_total = $("#frm-partida #total");
let txt_cuenta_predial = $("#frm-partida #cuenta_predial");
let txt_fecha = $("#fecha");
let btn_alta_partida = $("#btn-alta-partida");
let entidad_partida = 'fc_partida';
let hidden_registro_id = $("input[name='registro_id']");
let entidad_factura = 'fc_factura';

// Los metadatos del option son la fuente de la descripción, no su etiqueta visible.
(function () {
    let producto_anterior;
    function sincronizar_descripcion() {
        if (sl_com_producto.is(':disabled') || txt_descripcion.is(':disabled,[readonly]')) {
            return;
        }
        const producto_actual = String(sl_com_producto.val() || '');
        if (producto_actual === producto_anterior) {
            return;
        }
        const inicial = producto_anterior === undefined;
        producto_anterior = producto_actual;
        if (inicial && String(txt_descripcion.val() || '').trim() !== '') {
            return;
        }
        const descripcion = sl_com_producto.find('option:selected').attr('data-com_producto_descripcion');
        txt_descripcion.val(/^[1-9][0-9]*$/.test(producto_actual) && typeof descripcion === 'string' ? descripcion : '');
    }
    sl_com_producto.on('change.descripcionPartida changed.bs.select.descripcionPartida refreshed.bs.select.descripcionPartida', sincronizar_descripcion);
    sl_com_producto.closest('form').on('reset.descripcionPartida', function () {
        producto_anterior = undefined;
        setTimeout(sincronizar_descripcion, 0);
    });
    sincronizar_descripcion();
})();


var valor_unitario = txt_valor_unitario.get(0);
var maskOptions_valor_unitario = {
    mask: Number,
    scale: 2,
    signed: false,
    thousandsSeparator: '',
    padFractionalZeros: false,
    normalizeZeros: true,
    radix: '.'
};
// La máscara mejora la captura; su ausencia no debe impedir cargar el producto.
if (typeof IMask === 'function' && valor_unitario) {
    IMask(valor_unitario, maskOptions_valor_unitario);
}

var maskOptions_descuento = {
    mask: Number,
    scale: 2,
    signed: false,
    thousandsSeparator: '',
    padFractionalZeros: false,
    normalizeZeros: true,
    radix: '.'
};
if (typeof IMask === 'function') {
    txt_descuento.each(function () {
        IMask(this, maskOptions_descuento);
    });
}

sl_com_sucursal.change(function () {
    let selected = $(this).find('option:selected');
    let cat_sat_forma_pago = selected.data(`com_cliente_cat_sat_forma_pago_id`);
    let cat_sat_metodo_pago = selected.data(`com_cliente_cat_sat_metodo_pago_id`);
    let cat_sat_moneda = selected.data(`com_cliente_cat_sat_moneda_id`);
    let cat_sat_uso_cfdi = selected.data(`com_cliente_cat_sat_uso_cfdi_id`);

    sl_cat_sat_forma_pago.val(cat_sat_forma_pago);
    sl_cat_sat_forma_pago.selectpicker('refresh');
    sl_cat_sat_metodo_pago.val(cat_sat_metodo_pago);
    sl_cat_sat_metodo_pago.selectpicker('refresh');
    sl_cat_sat_moneda.val(cat_sat_moneda);
    sl_cat_sat_moneda.selectpicker('refresh');
    sl_cat_sat_uso_cfdi.val(cat_sat_uso_cfdi);
    sl_cat_sat_uso_cfdi.selectpicker('refresh');
    change_moneda();
});

ejecuciones_partida(entidad_factura,entidad_partida);

btn_alta_partida.click(function () {
    const $boton = $(this);
    const etiqueta_boton = $boton.text();
    function notificar_error_partida(mensaje) {
        if (document.getElementById('fc-editor-status')) {
            document.dispatchEvent(new CustomEvent('fc:partida-error', {detail: {mensaje: mensaje}}));
        } else {
            alert(mensaje);
        }
    }

    if ($boton.prop('disabled')) {
        return false;
    }

    $boton.prop('disabled', true);
    $boton.text('Procesando...');

    let cantidad = txt_cantidad.val();
    let valor_unitario = txt_valor_unitario.val();
    let com_producto_id = sl_com_producto.val();
    let descripcion = txt_descripcion.val();
    let descuento = txt_descuento.val();
    let cuenta_predial = txt_cuenta_predial.val();
    let cat_sat_obj_imp_id = sl_cat_sat_obj_imp_id.val();
    let cat_sat_conf_imps_id = sl_cat_sat_conf_imps_id.val();
    let registro_id = hidden_registro_id.val();

    if (!Number.isFinite(Number(cantidad)) || Number(cantidad) <= 0) {
        notificar_error_partida('La cantidad debe ser mayor a 0');
        txt_cantidad.focus();
        $boton.prop('disabled', false);
        $boton.text(etiqueta_boton);
        return false;
    }
    if(valor_unitario <= 0.0){
        notificar_error_partida('El valor unitario debe ser mayor a 0');
        txt_valor_unitario.focus();
        $boton.prop('disabled', false);
        $boton.text(etiqueta_boton);
        return false;
    }
    if (!/^\d+(\.\d{1,2})?$/.test(valor_unitario)) {
        notificar_error_partida('El valor unitario no tiene el formato correcto');
        txt_valor_unitario.focus();
        $boton.prop('disabled', false);
        $boton.text(etiqueta_boton);
        return false;
    }
    if (!/^[1-9][0-9]*$/.test(String(com_producto_id))) {
        notificar_error_partida('Selecciona un producto');
        sl_com_producto.focus();
        $boton.prop('disabled', false);
        $boton.text(etiqueta_boton);
        return false;
    }
    if (!/^[1-9][0-9]*$/.test(String(cat_sat_obj_imp_id))) {
        notificar_error_partida('Selecciona la configuración de impuestos');
        sl_cat_sat_obj_imp_id.focus();
        $boton.prop('disabled', false);
        $boton.text(etiqueta_boton);
        return false;
    }
    if (!/^[1-9][0-9]*$/.test(String(cat_sat_conf_imps_id))) {
        notificar_error_partida('Selecciona la configuración de impuestos');
        sl_cat_sat_conf_imps_id.focus();
        $boton.prop('disabled', false);
        $boton.text(etiqueta_boton);
        return false;
    }
    if(descripcion === ''){
        notificar_error_partida('Escribe la descripción del concepto');
        txt_descripcion.focus();
        $boton.prop('disabled', false);
        $boton.text(etiqueta_boton);
        return false;
    }
    if(descuento === ''){
        descuento = 0;
    }

    if (!/^\d+(\.\d{1,2})?$/.test(descuento)) {
        notificar_error_partida('El descuento no tiene el formato correcto');
        txt_valor_unitario.focus();
        $boton.prop('disabled', false);
        $boton.text(etiqueta_boton);
        return false;
    }

    let selected_producto = sl_com_producto.find('option:selected');
    let aplica_predial = selected_producto.data('com_producto_aplica_predial');


    if(aplica_predial === 'activo'){
        if(txt_cuenta_predial.val() === ''){
            notificar_error_partida('Agregue una cuenta predial');
            txt_cuenta_predial.focus();
            $boton.prop('disabled', false);
            $boton.text(etiqueta_boton);
            return false;
        }
    }


    let url = get_url(entidad_partida,"alta_bd", {});
    $.ajax({
        // la URL para la petición
        url : url,
        // la información a enviar
        // (también es posible utilizar una cadena de datos)
        data : {com_producto_id: com_producto_id, descripcion: descripcion,cantidad: cantidad,
            valor_unitario: valor_unitario, descuento: descuento,cat_sat_conf_imps_id:cat_sat_conf_imps_id,
            key_entidad_factura_id:registro_id,cuenta_predial: cuenta_predial,cat_sat_obj_imp_id: cat_sat_obj_imp_id } ,

        // especifica si será una petición POST o GET
        type : 'POST',

        dataType: 'json',


        // código a ejecutar si la petición es satisfactoria;
        // la respuesta es pasada como argumento a la función
        success : function(json) {
            const fila = json && typeof json.registro_puro === 'object' && json.registro_puro;
            const producto = json && json.registro_obj;
            const campos_producto = ['com_producto_codigo', 'cat_sat_unidad_descripcion', 'cat_sat_obj_imp_descripcion'];
            const decimal_valido = valor => (typeof valor === 'number' && Number.isFinite(valor)) ||
                (typeof valor === 'string' && /^[+-]?(?:\d+(?:\.\d*)?|\.\d+)$/.test(valor.trim()) && Number.isFinite(Number(valor)));
            const importes = ['cantidad', 'valor_unitario', 'sub_total_base', 'total_traslados', 'total_retenciones', 'sub_total', 'descuento', 'total'];
            if (!fila || json.error === true || Number(json.error) === 1 ||
                !/^[1-9][0-9]*$/.test(String(json.registro_id)) ||
                String(fila.id) !== String(json.registro_id) || typeof fila.descripcion !== 'string' ||
                !producto || !campos_producto.every(campo => typeof producto[campo] === 'string') ||
                !importes.every(campo => decimal_valido(fila[campo]))) {
                notificar_error_partida('No se pudo agregar la partida. Revisa los datos e intenta de nuevo. La captura se conservó.');
                return;
            }

            sl_com_producto.val(-1);
            sl_com_producto.selectpicker('refresh');
            sl_com_producto.trigger('change.descripcionPartida');
            txt_descripcion.val('');
            txt_cantidad.val(1);
            txt_valor_unitario.val(0);
            txt_subtotal.val(0);
            txt_total.val(0);

            let impuestos_traslados_previos = parseFloat($("#impuestos_trasladados").val());
            let impuestos_trasladados_partida =  parseFloat(json.registro_puro.total_traslados);

            let impuestos_retenciones_previos = parseFloat($("#impuestos_retenidos").val());
            let impuestos_retenciones_partida =  parseFloat(json.registro_puro.total_retenciones);

            let subtotal_previos = parseFloat($("#subtotal").val());
            let subtotal_partida =  parseFloat(json.registro_puro.sub_total);

            let descuento_previos = parseFloat($("#descuento").val());
            let descuento_partida =  parseFloat(json.registro_puro.descuento);

            let total_previos = parseFloat($("#total").val());
            let total_partida =  parseFloat(json.registro_puro.total);

            let impuestos_trasladados = parseFloat(impuestos_traslados_previos + impuestos_trasladados_partida).toFixed(2);
            let impuestos_retenciones = parseFloat(impuestos_retenciones_previos + impuestos_retenciones_partida).toFixed(2);
            let _subtotal = parseFloat(subtotal_previos + subtotal_partida).toFixed(2);
            let _descuento = parseFloat(descuento_previos + descuento_partida).toFixed(2);
            let _total = parseFloat(total_previos + total_partida).toFixed(2);

            $("#impuestos_trasladados").val(impuestos_trasladados);
            $("#impuestos_retenidos").val(impuestos_retenciones);
            $("#subtotal").val(_subtotal);
            $("#descuento").val(_descuento);
            $("#total").val(_total);


            let fc_partida_id = json.registro_id;


            // Los helpers heredados construyen HTML: escapar solo la copia de presentación.
            const escapar_html_partida = valor => String(valor).replace(/[&<>"']/g,
                caracter => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[caracter]));
            const datos_html = {registro_puro: {...fila, descripcion: escapar_html_partida(fila.descripcion)},
                registro_obj: Object.fromEntries(campos_producto.map(campo => [campo, escapar_html_partida(producto[campo])]))};
            let td_fc_partida_descripcion_html = td_fc_partida_descripcion(datos_html);


            let td_fc_partida_cantidad =td_input('fc_partida_cantidad','cantidad',json.registro_puro.cantidad);
            let td_fc_partida_valor_unitario =td_input('fc_partida_valor_unitario','valor_unitario',json.registro_puro.valor_unitario);

            let td_fc_partida_importe = "<td class='td_fc_partida_sub_total_base'><input type='text' class='form-control form-control-sm' disabled value='"+json.registro_puro.sub_total_base+"' /></td>";


            let td_fc_partida_descuento =td_input('fc_partida_descuento','descuento',json.registro_puro.descuento);


            let td_fc_partida_sub_total = "<td class='td_fc_partida_sub_total'><b>Sub Total: </b>"+json.registro_puro.sub_total+"</td>";
            let td_fc_partida_traslados = "<td class='td_fc_partida_traslados'><b>Traslados: </b>"+json.registro_puro.total_traslados+"</td>";
            let td_fc_partida_retenciones = "<td class='td_fc_partida_retenciones'><b>Retenciones: </b>"+json.registro_puro.total_retenciones+"</td>";
            let td_fc_partida_total = "<td class='td_fc_partida_total'><b>Total: </b>"+json.registro_puro.total+"</td>";

            let tr_tags =tr_tags_partida();
            let tr_inputs_montos = "<tr class='tr_data_partida'>"+td_fc_partida_cantidad+td_fc_partida_valor_unitario+td_fc_partida_importe+td_fc_partida_descuento+"</tr>";

            let tr_data_producto_html = tr_data_producto(datos_html);
            let tr_montos = tr_inputs_montos+"<tr class='tr_data_partida_rs'>"+td_fc_partida_sub_total+td_fc_partida_traslados+td_fc_partida_retenciones+td_fc_partida_total+"</tr>";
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
            $boton.prop('disabled', false);
            $boton.text(etiqueta_boton);
            document.dispatchEvent(new CustomEvent('fc:partida-agregada'));
            if (!document.getElementById('fc-editor-status')) {
                alert('Partida agregada correctamente');
            }

        },

        // código a ejecutar si la petición falla;
        // son pasados como argumentos a la función
        // el objeto de la petición en crudo y código de estatus de la petición
        error : function(xhr, status) {

            notificar_error_partida('No se pudo guardar la partida. La captura se conservó; vuelve a intentarlo.');
            $boton.prop('disabled', false);
            $boton.text(etiqueta_boton);

        },

        // código a ejecutar sin importar si la petición falló o no
        complete : function(xhr, status) {
            $boton.prop('disabled', false);
            $boton.text(etiqueta_boton);
        }
    });

});



sl_cat_sat_moneda.change(function () {
    change_moneda();

});

sl_com_producto.change(function () {
    if ($(this).is(':disabled')) {
        return;
    }
    const selected = $(this).find('option:selected');
    const producto_valido = /^[1-9][0-9]*$/.test(String($(this).val() || ''));
    const dato = function (campo) {
        return producto_valido ? selected.attr('data-' + campo) : undefined;
    };
    const precio_catalogo = dato('com_producto_precio');
    const precio = Number(precio_catalogo);
    const precio_valido = typeof precio_catalogo === 'string' && precio_catalogo.trim() !== '' &&
        Number.isFinite(precio) && precio >= 0;
    const aplica_predial = dato('com_producto_aplica_predial') === 'activo';

    txt_cuenta_predial.prop('disabled', !aplica_predial);
    if (!aplica_predial) {
        txt_cuenta_predial.val('');
    }
    sl_cat_sat_conf_imps_id.val(dato('cat_sat_conf_imps_id') || '');
    sl_cat_sat_conf_imps_id.selectpicker('refresh');
    sl_cat_sat_obj_imp_id.val(dato('cat_sat_obj_imp_id') || '');
    sl_cat_sat_obj_imp_id.selectpicker('refresh');

    txt_unidad.val(dato('cat_sat_unidad_descripcion') || '');
    txt_impuesto.val(dato('cat_sat_obj_imp_descripcion') || '');
    txt_tipo_factor.val(dato('cat_sat_tipo_factor_descripcion') || '');
    txt_factor.val(dato('cat_sat_factor_factor') || '');
    txt_valor_unitario.val(precio_valido ? precio_catalogo : '');

    const subtotal = precio_valido ? precio * Number(txt_cantidad.val()) : 0;
    const descuento = Number(txt_descuento.val());
    txt_subtotal.val(subtotal);
    txt_total.val(precio_valido ? subtotal - descuento : 0);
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




