<?php
/** @var \gamboamartin\facturacion\controllers\controlador_com_cliente $controlador */
if (!($controlador->cliente_correo_puede_guardar ?? false)) { return; }
?>
<section class="com-cliente-card com-cliente-section com-cliente-mail-capture" aria-labelledby="cliente-correos-alta-titulo" data-correos-alta>
    <div class="com-cliente-section-heading"><span class="com-cliente-step" aria-hidden="true"><i class="bi bi-envelope"></i></span><div><h2 id="cliente-correos-alta-titulo">Correos para facturación <span class="com-cliente-mail-optional">Opcional</span></h2><p>Destinatarios de facturas, notas de crédito y complementos de pago.</p></div><span class="com-cliente-count" data-correos-contador hidden>0 correos</span></div>
    <input type="hidden" name="cliente_correo_token" value="<?= htmlspecialchars($controlador->cliente_correo_token, ENT_QUOTES, 'UTF-8') ?>">
    <div class="com-cliente-mail-capture-rows" data-correos-filas>
        <div class="com-cliente-mail-capture-row" data-correo-fila>
            <div><label for="cliente-correo-alta-1">Correo electrónico <span data-correo-numero>1</span></label><input type="email" class="form-control" id="cliente-correo-alta-1" name="cliente_correos_alta[]" maxlength="195" autocomplete="email" placeholder="facturacion@ejemplo.com" aria-describedby="cliente-correos-alta-ayuda"></div>
            <button type="button" class="com-cliente-button com-cliente-button-secondary" data-correo-quitar aria-label="Quitar correo 1" hidden><i class="bi bi-x-lg" aria-hidden="true"></i> Quitar</button>
        </div>
    </div>
    <div class="com-cliente-mail-capture-footer">
        <button type="button" class="com-cliente-button com-cliente-button-secondary" data-correo-agregar hidden><i class="bi bi-plus-lg" aria-hidden="true"></i> Agregar otro correo</button>
        <p class="com-cliente-help" data-correos-resumen role="status" aria-live="polite">Puedes agregarlos después.</p>
    </div>
    <p class="com-cliente-help" id="cliente-correos-alta-ayuda">Hasta 10 correos, de máximo 195 caracteres y sin repetir; se guardarán activos, sin enviar mensajes.</p>
</section>
<script src="js/com_cliente/correos_alta.js?v=<?= (int)filemtime(dirname(__DIR__, 2) . '/js/com_cliente/correos_alta.js') ?>" defer></script>
