<?php
$pf_titulo=!empty($controlador->prefactura_config['solicitud_factura']) ? 'Solicitar revisión de la factura' : 'Resultado de la revisión';
$pf_correccion = $controlador->prefactura_config['correccion_fiscal'] ?? null;
if ($pf_correccion !== null) {
    $pf_titulo = 'Corrección fiscal';
    $pf_subtitulo = 'Envía el motivo y el CFDI sustituto a revisión documental.';
}
require __DIR__.'/_inicio.php';
if ($pf_correccion !== null) {
    require __DIR__.'/correccion_fiscal.php';
    echo '</section>';
    return;
}
if (!empty($pf_config['solicitud_factura'])) {
    require __DIR__.'/../../templates/fc_factura/revision_documental.php';
    echo '</section>';
    return;
}
?>
<section class="pf-card pv-panel pv-empty"><h2>Consulta el estado actualizado</h2><p>Vuelve a la bandeja para continuar con tus asignaciones. Las decisiones y los adjuntos quedan registrados en el historial de cada revisión.</p><?php if ($pf_permite('mis_validaciones')): ?><a class="pf-button pf-primary" href="<?= $pf_escape($pf_url('mis_validaciones')) ?>">Ir a mis revisiones</a><?php endif; ?><?php if ($pf_permite('lista')): ?><a class="pf-button pf-secondary" href="<?= $pf_escape($pf_url('lista')) ?>">Ver prefacturas</a><?php endif; ?></section></section>
