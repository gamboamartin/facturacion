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
        <?php if (($fcRecuperacion['permite_excepcion'] ?? false) === true): ?>
        <section data-recuperacion-excepcion hidden aria-labelledby="fc-excepcion-titulo">
            <h3 id="fc-excepcion-titulo">Autorizar un nuevo intento excepcional</h3>
            <p><strong>Riesgo de duplicidad:</strong> esta autorización no confirma que el PAC no haya emitido un comprobante. El administrador asume el riesgo de un segundo timbrado. Revisa la factura, el folio y el intento antes de continuar.</p>
            <form data-recuperacion-excepcion-form>
                <label for="fc-excepcion-motivo">Motivo de la autorización</label>
                <textarea class="form-control" id="fc-excepcion-motivo" data-recuperacion-motivo minlength="20" maxlength="400" rows="3" required aria-describedby="fc-excepcion-ayuda"></textarea>
                <p id="fc-excepcion-ayuda">De 20 a 400 caracteres en una sola línea, sin caracteres de control. Se registrará el motivo, el usuario y el intento autorizado en el historial. Autorizar no envía la factura al PAC.</p>
                <label><input type="checkbox" data-recuperacion-aceptar-riesgo required> Revisé el folio y el intento, y acepto expresamente el riesgo de duplicidad para autorizar un nuevo intento manual.</label>
                <button class="btn btn-warning" type="submit" data-recuperacion-autorizar disabled>Autorizar nuevo intento manual</button>
            </form>
        </section>
        <?php endif; ?>
    </div>
</details>
<script src="js/fc_factura/recuperacion-timbrado.js?v=<?= (int)filemtime(dirname(__DIR__, 2) . '/js/fc_factura/recuperacion-timbrado.js') ?>" defer></script>
<?php } ?>
