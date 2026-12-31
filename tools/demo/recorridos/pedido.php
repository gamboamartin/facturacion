<?php
declare(strict_types=1);

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx as Escritor;
use gamboamartin\facturacion\models\_prefactura_pedido_paquete;

if (PHP_SAPI !== 'cli' || $argc !== 3) {
    exit(1);
}

require dirname(__DIR__, 3).'/vendor/autoload.php';

/** Solo la plantilla oficial, descargada por el navegador aislado, llega a este proceso. */
function preparar_pedido(string $ruta, array $filas): void
{
    _prefactura_pedido_paquete::validar($ruta);
    $lector = new Xlsx();
    $lector->setReadDataOnly(false);
    $lector->setReadEmptyCells(false);
    $libro = $lector->load($ruta);
    try {
        $hoja = $libro->getSheetByName('Pedido');
        if ($libro->getSheetCount() !== 1 || !$hoja || $hoja->getHighestDataRow() !== 1
            || $hoja->rangeToArray('A1:D1', null, false, false)[0] !==
                ['Código de producto', 'Descripción', 'Cantidad', 'Precio unitario']) {
            throw new RuntimeException('La plantilla no corresponde al pedido.');
        }
        foreach ($filas as $indice => $fila) {
            $n = $indice + 2;
            $hoja->setCellValueExplicit('A'.$n, $fila['codigo'], DataType::TYPE_STRING);
            $hoja->setCellValueExplicit('B'.$n, $fila['descripcion'], DataType::TYPE_STRING);
            $hoja->setCellValue('C'.$n, $fila['cantidad']);
            $hoja->setCellValue('D'.$n, $fila['precio']);
        }
        $escritor = new Escritor($libro);
        $escritor->setPreCalculateFormulas(false);
        $escritor->save('php://stdout');
    } finally {
        $libro->disconnectWorksheets();
    }
}

try {
    preparar_pedido($argv[1], json_decode($argv[2], true, 8, JSON_THROW_ON_ERROR));
} catch (Throwable) {
    exit(1);
}
