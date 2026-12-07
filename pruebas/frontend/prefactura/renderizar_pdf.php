<?php
declare(strict_types=1);
require $argv[1].'/autoload.php';
$options=new \Dompdf\Options();
$options->setIsRemoteEnabled(false);
$options->setIsPhpEnabled(false);
$options->setIsJavascriptEnabled(false);
$options->setChroot($argv[2].'/views/fc_prefactura');
$pdf=new \Dompdf\Dompdf($options);
$pdf->loadHtml(file_get_contents($argv[3]),'UTF-8');
$pdf->setPaper('letter');
$pdf->render();
file_put_contents($argv[4],$pdf->output());
echo "PDF_COMERCIAL_RENDERIZADO\n";
