<?php
$fcRecuperacion = method_exists($controlador, 'configuracion_recuperacion_timbrado')
    ? $controlador->configuracion_recuperacion_timbrado() : [];
if ($fcRecuperacion !== []) { ?>
<details id="fc-recuperacion" class="widget widget-box box-container" data-fc-recuperacion>
    <summary><strong>Revisar una solicitud de timbrado</strong></summary>
    <p>Consulta el resultado registrado y su historial antes de volver a intentar. Esta revisión no timbra ni cambia los datos de la factura.</p>
    <script type="application/json" data-recuperacion-config><?= json_encode($fcRecuperacion, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
    <button class="btn btn-info" type="button" data-recuperacion-consultar>Consultar solicitud</button>
    <p role="status" aria-live="polite" data-recuperacion-aviso></p>
    <div data-recuperacion-resultado hidden>
        <dl data-recuperacion-datos></dl>
        <details><summary>Historial de la solicitud</summary><ul data-recuperacion-historial></ul></details>
        <div data-recuperacion-confirmacion hidden>
            <p>Se confirmó un rechazo sin emisión para este intento. Reiniciar conserva el historial y habilita un nuevo intento manual; no envía la factura al PAC.</p>
            <label><input type="checkbox" data-recuperacion-confirmar> Revisé el estado y deseo habilitar un nuevo intento manual.</label>
            <button class="btn btn-warning" type="button" data-recuperacion-reiniciar disabled>Reiniciar solicitud</button>
        </div>
    </div>
</details>
<script src="js/fc_factura/recuperacion-timbrado.js?v=1" defer></script>
<?php } ?>
