<?php
declare(strict_types=1);

use Dompdf\Dompdf;
use Dompdf\Options;

if (PHP_SAPI !== 'cli' || $argc !== 1) {
    exit(1);
}

require dirname(__DIR__, 3).'/vendor/autoload.php';

/** Muestra del editor, sin folio ni comprobante guardado. */
function revision_pedido(array $valores): string
{
    $escapar = static fn(string $texto): string => htmlspecialchars($texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $filas = '';
    foreach ($valores['partidas'] as $fila) {
        $filas .= '<tr><td>'.$escapar($fila['codigo']).'</td><td>'.$escapar($fila['descripcion'])
            .'</td><td class="numero">'.$escapar($fila['cantidad']).'</td><td class="numero">$'
            .$escapar($fila['precio']).'</td><td class="numero">$'.$escapar($fila['importe']).'</td></tr>';
    }
    $subtotal = $escapar($valores['subtotal']);
    return <<<HTML
    <!DOCTYPE html><html lang="es"><head><meta charset="utf-8"><title>IVITEC | Revisión del pedido</title>
    <style>
    @page { margin: 44pt 36pt; }
    body { font: 10pt "DejaVu Sans"; color: #20304E; }
    header { color: #1B519A; font-weight: bold; }
    h1 { font-size: 21pt; margin-bottom: 6pt; }
    p { color: #42566C; }
    table { border-collapse: collapse; width: 100%; table-layout: fixed; font-size: 9pt; }
    thead { display: table-header-group; }
    th { background: #20304E; color: white; text-align: left; }
    th,td { padding: 7pt 4pt; overflow-wrap: break-word; }
    td { border-bottom: 1pt solid #D9E3ED; }
    .numero { text-align: right; }
    .total { font-size: 13pt; text-align: right; margin-top: 14pt; color: #07685F; font-weight: bold; }
    footer { position: fixed; bottom: -27pt; color: #42566C; font-size: 9pt; }
    </style></head><body>
    <footer>IVITEC &nbsp; | &nbsp; Demostración sin valor fiscal</footer>
    <header>FACTURACIÓN IVITEC</header>
    <h1>Revisión del pedido</h1>
    <p>Importes de la captura de prefactura antes de impuestos y descuentos. Moneda MXN.</p>
    <table><thead><tr><th style="width:23%">Código</th><th style="width:28%">Descripción</th>
    <th class="numero" style="width:13%">Cantidad</th><th class="numero" style="width:19%">Precio unitario</th>
    <th class="numero" style="width:17%">Importe</th></tr></thead><tbody>$filas</tbody></table>
    <div class="total">Subtotal estimado &nbsp; \$$subtotal MXN</div>
    </body></html>
    HTML;
}

try {
    $datos = json_decode(stream_get_contents(STDIN, 65536), true, 8, JSON_THROW_ON_ERROR);
    if ($datos['estimado'] !== true || $datos['moneda'] !== 'MXN' || !$datos['partidas']) {
        exit(1);
    }
    $opciones = new Options(['isRemoteEnabled'=>false, 'isPhpEnabled'=>false, 'isJavascriptEnabled'=>false]);
    $pdf = new Dompdf($opciones);
    $pdf->loadHtml(revision_pedido($datos), 'UTF-8');
    $pdf->setPaper('letter');
    $pdf->render();
    echo $pdf->output();
} catch (Throwable) {
    exit(1);
}
