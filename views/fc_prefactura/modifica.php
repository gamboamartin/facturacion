<?php
$pf_titulo = 'Editar prefactura';
$pf_subtitulo = 'Ajusta los datos y conceptos; los cambios se guardan al confirmar el formulario.';
require __DIR__.'/_inicio.php';
if ($pf_registro) { require __DIR__.'/_validacion_resumen.php'; }
$pf_modo = 'modifica';
if ($pf_registro && $pf_borrador) {
    require __DIR__.'/_formulario.php';
} elseif ($pf_registro) {
    require __DIR__.'/_detalle.php';
}
?>
</section>
