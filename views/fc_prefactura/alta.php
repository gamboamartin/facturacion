<?php
$pf_titulo = 'Prepara una prefactura';
$pf_subtitulo = 'Captura los datos, agrega conceptos y guarda para revisar antes de facturar.';
require __DIR__.'/_inicio.php';
if ($pf_permite('alta') && $pf_permite('plantilla_pedido') && $pf_permite('importar_pedido')) {
    require __DIR__.'/_pedido.php';
}
$pf_modo = 'alta';
require __DIR__.'/_formulario.php';
?>
</section>
