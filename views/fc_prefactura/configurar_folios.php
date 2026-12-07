<?php
$pf_titulo = 'Configurar folios';
$pf_subtitulo = 'Define un prefijo y el siguiente consecutivo para identificar nuevas prefacturas.';
require __DIR__.'/_inicio.php';
$pf_folios = is_array($pf_config['folios'] ?? null) ? $pf_config['folios'] : [];
$pf_folios_prefijo = $pf_texto($pf_folios['prefijo'] ?? '');
$pf_folios_inicial = $pf_texto($pf_folios['inicial'] ?? $pf_folios['siguiente'] ?? '');
$pf_folios_normalizado = strtoupper(trim($pf_folios_prefijo));
$pf_folios_valido = preg_match('/^[A-Z0-9][A-Z0-9_-]{0,11}$/D', $pf_folios_normalizado) === 1
    && preg_match('/^[1-9][0-9]{0,8}$/D', $pf_folios_inicial) === 1;
$pf_folios_preview = $pf_folios_valido ? $pf_folios_normalizado.str_pad($pf_folios_inicial, 6, '0', STR_PAD_LEFT) : 'Revisa los datos';
?>
<?php if (!$pf_permite('configurar_folios')): ?>
    <p class="pf-notice pf-error" role="alert">No tienes permiso para configurar los folios de prefactura.</p>
<?php else: ?>
    <div class="pf-notice"><strong>Solo cambia la numeración de nuevas prefacturas.</strong> Las prefacturas existentes conservan su folio y nunca se renumeran.</div>
    <div class="pf-grid">
        <form method="post" action="<?= $pf_escape($pf_url('configurar_folios')) ?>" class="pf-card" id="pf-folios-form">
            <input type="hidden" name="csrf" value="<?= $pf_csrf ?>">
            <input type="hidden" name="revision" value="<?= $pf_escape($pf_folios['revision'] ?? '') ?>">
            <div class="pf-section-heading"><div><span class="pf-eyebrow">IDENTIFICACIÓN COMERCIAL</span><h2>¿Cómo comenzarán los folios?</h2><p>Revisa el ejemplo antes de guardar la configuración.</p></div></div>
            <div class="pf-grid">
                <div class="pf-field pf-full"><label for="pf-folio-prefijo">Prefijo *</label><input type="text" id="pf-folio-prefijo" name="prefijo" required minlength="1" maxlength="12" pattern="[A-Za-z0-9][A-Za-z0-9_\-]{0,11}" value="<?= $pf_escape($pf_folios_prefijo) ?>" autocomplete="off" autocapitalize="characters" spellcheck="false" aria-describedby="pf-folio-prefijo-ayuda"><small id="pf-folio-prefijo-ayuda">De 1 a 12 caracteres: letras A-Z, números, guion (-) o guion bajo (_). Debe iniciar con una letra o un número. Se guarda en mayúsculas.</small></div>
                <div class="pf-field pf-full"><label for="pf-folio-inicial">Siguiente consecutivo *</label><input type="text" id="pf-folio-inicial" name="inicial" required inputmode="numeric" maxlength="9" pattern="[1-9][0-9]{0,8}" value="<?= $pf_escape($pf_folios_inicial) ?>" autocomplete="off" aria-describedby="pf-folio-inicial-ayuda"><small id="pf-folio-inicial-ayuda">Un número entero de 1 a 999999999. Se muestran al menos 6 dígitos; el número puede crecer hasta 9.</small></div>
            </div>
            <p class="pf-help">Incluye el separador que quieras usar en el prefijo. Por ejemplo, <strong>PF-</strong> más el consecutivo <strong>1</strong> produce <strong>PF-000001</strong>.</p>
            <p class="pf-help">Los números consumidos no se pueden reutilizar. El sistema valida la disponibilidad antes de aceptar un cambio.</p>
            <div class="pf-actions"><button type="submit" class="pf-button pf-primary" id="pf-folios-save">Guardar configuración</button><?php if ($pf_permite('lista')): ?><a class="pf-button pf-secondary" href="<?= $pf_escape($pf_url('lista')) ?>">Volver a prefacturas</a><?php endif; ?></div>
            <p class="pf-save-status" id="pf-folios-status" role="status" aria-live="polite"></p>
        </form>
        <aside class="pf-card pf-save-card" aria-labelledby="pf-folio-preview-titulo"><span class="pf-eyebrow">VISTA PREVIA</span><h2 id="pf-folio-preview-titulo">Ejemplo del siguiente folio</h2><div class="pf-overview-total pf-line-meta"><strong><output id="pf-folio-preview" for="pf-folio-prefijo pf-folio-inicial" aria-live="polite"><?= $pf_escape($pf_folios_preview) ?></output></strong></div><p>La vista previa ilustra el formato. No reserva un número ni crea una prefactura.</p><p>Los folios de prefactura son independientes de la serie y el folio de las facturas.</p></aside>
    </div>
<?php endif; ?>
</section>
<script src="js/fc_prefactura/folios.js?v=1" defer></script>
