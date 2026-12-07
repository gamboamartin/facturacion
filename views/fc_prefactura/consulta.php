<?php
$pf_titulo = 'Revisa tu prefactura';
$pf_subtitulo = 'Comprueba los conceptos y el total. Después puedes crear una factura o vincular una existente.';
require __DIR__.'/_inicio.php';
if ($pf_registro) { require __DIR__.'/_validacion_resumen.php'; }
if ($pf_registro) {
    require __DIR__.'/_detalle.php';
}
?>
</section>
