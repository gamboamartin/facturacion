/* Copiar el saldo del documento seleccionado únicamente a la fila del pago actual. */
$(document).on('change.cpMontoRelacionado', '.selecciona', function () {
    var checkbox = $(this);
    var monto = checkbox.closest('tr').find('input[name^="monto["]').first();
    if (checkbox.is(':disabled') || !monto.length || monto.is(':disabled,[readonly]')) return;
    var saldo = checkbox.attr('data-saldo');
    if (checkbox.prop('checked') && typeof saldo !== 'string') return;
    monto.val(checkbox.prop('checked') ? saldo : '0').trigger('input');
});
