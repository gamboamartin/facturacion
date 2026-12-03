/* Optional invoice recipients; keep the customer form and CIF flow intact. */
(function () {
    'use strict';
    var root = document.querySelector('[data-correos-alta]');
    if (!root) { return; }
    var rows = root.querySelector('[data-correos-filas]');
    var add = root.querySelector('[data-correo-agregar]');
    var count = root.querySelector('[data-correos-contador]');
    var summary = root.querySelector('[data-correos-resumen]');
    var nextId = 1;
    function update() {
        var seen = new Set();
        var filled = 0;
        rows.querySelectorAll('[data-correo-fila]').forEach(function (row, index) {
            var input = row.querySelector('input');
            var value = input.value.trim().toLowerCase();
            input.setCustomValidity('');
            if (value !== '') {
                filled++;
                if (seen.has(value)) { input.setCustomValidity('Este correo ya está en la lista. Quita el duplicado o captura otro.'); }
                seen.add(value);
            }
            row.querySelector('[data-correo-numero]').textContent = index + 1;
            var remove = row.querySelector('[data-correo-quitar]');
            remove.hidden = false;
            remove.setAttribute('aria-label', 'Quitar correo ' + (index + 1));
        });
        add.disabled = rows.children.length >= 10;
        count.textContent = filled + (filled === 1 ? ' correo' : ' correos');
        summary.textContent = filled === 0 ? 'Puedes agregarlos después.' :
            filled + (filled === 1 ? ' destinatario listo para guardar' : ' destinatarios listos para guardar') + '.';
    }
    add.hidden = false;
    count.hidden = false;
    root.addEventListener('input', update);
    root.addEventListener('change', function (event) {
        if (event.target.matches('input[type=email]')) { event.target.value = event.target.value.trim(); update(); }
    });
    add.addEventListener('click', function () {
        if (rows.children.length >= 10) { return; }
        var row = rows.firstElementChild.cloneNode(true);
        var input = row.querySelector('input');
        nextId++;
        input.id = 'cliente-correo-alta-' + nextId;
        input.value = '';
        input.setCustomValidity('');
        row.querySelector('label').htmlFor = input.id;
        rows.appendChild(row);
        update();
        input.focus();
    });
    rows.addEventListener('click', function (event) {
        var button = event.target.closest('[data-correo-quitar]');
        if (!button) { return; }
        var row = button.closest('[data-correo-fila]');
        var focus = row.previousElementSibling || row.nextElementSibling;
        if (rows.children.length === 1) {
            row.querySelector('input').value = '';
            focus = row;
        } else { row.remove(); }
        update();
        focus.querySelector('input').focus();
    });
    update();
}());
