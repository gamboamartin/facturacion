<?php
declare(strict_types=1);

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx as Escritor;
use gamboamartin\facturacion\models\_prefactura_pedido_excel as Pedido;
use gamboamartin\facturacion\models\_prefactura_pedido_paquete;

if (PHP_SAPI !== 'cli' || $argc !== 2) {
    exit(1);
}

require dirname(__DIR__, 3).'/vendor/autoload.php';

/** Los decimales se escriben como texto para conservar hasta cuatro cifras sin redondeo binario. */
function llenar_hoja(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $hoja, array $filas): void
{
    if (!array_is_list($filas) || !$filas || count($filas) > Pedido::MAX_FILAS) {
        throw new InvalidArgumentException('El pedido requiere de 1 a 100 conceptos.');
    }
    foreach ($filas as $indice => $fila) {
        $n = $indice + 2;
        if (!is_array($fila) || array_diff(array_keys($fila), ['codigo', 'descripcion', 'cantidad', 'precio'])
            || !is_string($fila['codigo'] ?? null) || !is_string($fila['descripcion'] ?? '')
            || !is_string($fila['cantidad'] ?? null) || !is_string($fila['precio'] ?? null)) {
            throw new InvalidArgumentException("Fila $n. Revisa los campos del concepto.");
        }
        $hoja->setCellValueExplicit('A'.$n, $fila['codigo'], DataType::TYPE_STRING);
        $hoja->setCellValueExplicit('B'.$n, $fila['descripcion'] ?? '', DataType::TYPE_STRING);
        $hoja->setCellValueExplicit('C'.$n, $fila['cantidad'], DataType::TYPE_STRING);
        $hoja->setCellValueExplicit('D'.$n, $fila['precio'], DataType::TYPE_STRING);
    }
}

/** Solo la plantilla oficial descargada por el navegador aislado llega a este proceso. */
function preparar_pedido(string $ruta, array $filas, array $productos): void
{
    _prefactura_pedido_paquete::validar($ruta);
    $lector = new Xlsx();
    $lector->setReadDataOnly(false);
    $lector->setReadEmptyCells(false);
    $libro = $lector->load($ruta);
    $archivo = tmpfile();
    try {
        if ($archivo === false) {
            throw new RuntimeException('No se pudo preparar el pedido.');
        }
        $hoja = $libro->getSheetByName('Pedido');
        if ($libro->getSheetCount() !== 1 || !$hoja || $hoja->getHighestDataRow() !== 1
            || $hoja->rangeToArray('A1:D1', null, false, false)[0] !==
                ['Código de producto', 'Descripción', 'Cantidad', 'Precio unitario']) {
            throw new InvalidArgumentException('Descarga la plantilla oficial de pedidos.');
        }
        llenar_hoja($hoja, $filas);
        $escritor = new Escritor($libro);
        $escritor->setPreCalculateFormulas(false);
        $escritor->save($archivo);
        // Se comprueba el archivo completo antes de enviarlo al formulario de Facturación.
        Pedido::leer(stream_get_meta_data($archivo)['uri'], $productos);
        rewind($archivo);
        fpassthru($archivo);
    } finally {
        if (is_resource($archivo)) {
            fclose($archivo);
        }
        $libro->disconnectWorksheets();
    }
}

try {
    $contenido = stream_get_contents(STDIN, 65537);
    if ($contenido === false || strlen($contenido) > 65536) {
        exit(1);
    }
    $entrada = json_decode($contenido, true, 8, JSON_THROW_ON_ERROR);
    preparar_pedido($argv[1], $entrada['partidas'], $entrada['productos']);
} catch (InvalidArgumentException $error) {
    fwrite(STDERR, $error->getMessage());
    exit(1);
} catch (Throwable) {
    exit(1);
}
