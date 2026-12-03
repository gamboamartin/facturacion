(function () {
    'use strict';
    var root = document.getElementById('pp-prices');
    if (!root) return;
    root.addEventListener('submit', function (event) {
        if (event.target.matches('[data-pp-disable]') && !window.confirm('¿Desactivar esta vigencia? Se conservará el historial y se utilizará el siguiente precio aplicable.')) event.preventDefault();
    });
    var form = root.querySelector('#pp-price-form');
    if (!form) return;
    var client = root.querySelector('#pp-client');
    var globalClient = root.querySelector('#pp-global-client');
    var clientField = root.querySelector('#pp-client-field');
    var start = form.elements.vigente_desde;
    var end = form.elements.vigente_hasta;
    var status = root.querySelector('#pp-form-status');
    function updateScope() {
        var individual = form.elements.ambito.value === 'cliente';
        client.required = individual;
        client.disabled = !individual;
        globalClient.disabled = individual;
        clientField.hidden = !individual;
        if (window.jQuery && window.jQuery.fn.selectpicker) window.jQuery(client).selectpicker('refresh');
    }
    function validateDates() {
        end.setCustomValidity(end.value && start.value && end.value < start.value ? 'La fecha de fin debe ser igual o posterior a la fecha de inicio.' : '');
    }
    form.addEventListener('change', function (event) {
        if (event.target.name === 'ambito') updateScope();
        validateDates();
        status.hidden = true;
    });
    form.addEventListener('input', validateDates);
    form.addEventListener('invalid', function (event) {
        status.textContent = event.target.validationMessage;
        status.hidden = false;
        if (event.target === client) {
            var toggle = client.parentElement.querySelector('button.dropdown-toggle');
            if (toggle) {
                event.preventDefault();
                window.setTimeout(function () { toggle.focus(); }, 0);
            }
        }
    }, true);
    form.addEventListener('submit', function (event) {
        validateDates();
        if (!form.reportValidity()) event.preventDefault();
    });
    updateScope();
    validateDates();
}());
