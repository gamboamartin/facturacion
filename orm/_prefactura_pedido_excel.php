<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as Lector;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx as Escritor;
use Throwable;

/** Plantilla de pedidos y transformación de sus conceptos en partidas de prefactura. */
final class _prefactura_pedido_excel
{
    public const MAX_FILAS = 100;
    private const HOJA = 'Pedido';
    private const ENCABEZADOS = ['Código de producto', 'Descripción', 'Cantidad', 'Precio unitario'];

    public static function plantilla(): string
    {
        $libro = new Spreadsheet();
        $archivo = tmpfile();
        if ($archivo === false) {
            throw new \RuntimeException('No se pudo preparar la plantilla de pedidos.');
        }
        try {
            self::formato($libro->getActiveSheet()->setTitle(self::HOJA));
            $escritor = new Escritor($libro);
            $escritor->setPreCalculateFormulas(false);
            $escritor->save($archivo);
            rewind($archivo);
            $contenido = stream_get_contents($archivo);
            if ($contenido === false || $contenido === '') {
                throw new \RuntimeException('No se pudo recuperar la plantilla de pedidos.');
            }
            return $contenido;
        } finally {
            fclose($archivo);
            $libro->disconnectWorksheets();
        }
    }

    private static function formato(Worksheet $hoja): void
    {
        $hoja->fromArray(self::ENCABEZADOS, null, 'A1');
        $hoja->freezePane('A2');
        $hoja->getRowDimension(1)->setRowHeight(24);
        $estilo = $hoja->getStyle('A1:D1');
        $estilo->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $estilo->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('122A81');
        foreach (['A' => 26, 'B' => 50, 'C' => 18, 'D' => 22] as $columna => $ancho) {
            $hoja->getColumnDimension($columna)->setWidth($ancho);
        }
        $ultima = self::MAX_FILAS + 1;
        $hoja->getStyle('A2:A'.$ultima)->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
        $hoja->getStyle('C2:D'.$ultima)->getNumberFormat()->setFormatCode('0.####');
    }

    /** Recibe la ruta temporal comprobada por el controlador y el catálogo activo de Prefacturas. */
    public static function leer(string $ruta, array $productos): array
    {
        try {
            _prefactura_pedido_paquete::validar($ruta);
            $lector = new Lector();
            $lector->setReadDataOnly(true)->setReadEmptyCells(false);
            $libro = $lector->load($ruta);
            if ($libro->getSheetNames() !== [self::HOJA]) {
                throw new InvalidArgumentException('El libro debe contener únicamente la hoja Pedido.');
            }
            return self::partidas($libro->getActiveSheet(), self::catalogo($productos));
        } catch (InvalidArgumentException $error) {
            throw $error;
        } catch (Throwable) {
            throw new InvalidArgumentException('No se pudo leer el pedido. Descarga una plantilla nueva.');
        } finally {
            if (isset($libro)) {
                $libro->disconnectWorksheets();
            }
        }
    }

    private static function catalogo(array $productos): array
    {
        $catalogo = [];
        foreach ($productos as $producto) {
            if (($producto['status'] ?? 'activo') !== 'activo') {
                continue;
            }
            $codigo = (string)$producto['codigo'];
            $catalogo[$codigo] = array_key_exists($codigo, $catalogo) ? null : $producto;
        }
        return $catalogo;
    }

    private static function partidas(Worksheet $hoja, array $catalogo): array
    {
        if (self::fila($hoja, 1) !== self::ENCABEZADOS) {
            throw new InvalidArgumentException('Fila 1. Conserva los cuatro encabezados originales de la plantilla.');
        }
        $partidas = [];
        $ultima = $hoja->getHighestDataRow();
        if ($ultima > self::MAX_FILAS + 1) {
            throw new InvalidArgumentException('El pedido admite hasta 100 conceptos.');
        }
        for ($fila = 2; $fila <= $ultima; $fila++) {
            $datos = self::fila($hoja, $fila);
            if ($datos !== ['', '', '', '']) {
                $partidas[] = self::partida($datos, $catalogo, $fila);
            }
        }
        if (!$partidas) {
            throw new InvalidArgumentException('Agrega al menos un concepto a partir de la fila 2.');
        }
        return $partidas;
    }

    private static function fila(Worksheet $hoja, int $fila): array
    {
        $datos = [];
        foreach (['A', 'B', 'C', 'D'] as $columna) {
            $celda = $hoja->getCell($columna.$fila);
            $valor = $celda->getValue();
            if (in_array($celda->getDataType(), [DataType::TYPE_FORMULA, DataType::TYPE_ERROR,
                DataType::TYPE_BOOL], true) || (!is_scalar($valor) && $valor !== null)) {
                throw new InvalidArgumentException("Fila $fila. Usa valores de texto o números sin fórmulas.");
            }
            $datos[] = trim((string)$valor);
        }
        return $datos;
    }

    private static function partida(array $datos, array $catalogo, int $fila): array
    {
        [$codigo, $descripcion, $cantidad, $precio] = $datos;
        if ($codigo === '' || !isset($catalogo[$codigo])) {
            throw new InvalidArgumentException("Fila $fila. Indica un código de producto activo y único.");
        }
        $producto = $catalogo[$codigo];
        $descripcion = $descripcion === '' ? trim((string)$producto['descripcion']) : $descripcion;
        if ($descripcion === '' || mb_strlen($descripcion) > 4000
            || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', $descripcion)) {
            throw new InvalidArgumentException("Fila $fila. Revisa la descripción del concepto.");
        }
        self::importes($cantidad, $precio, $fila);
        return ['com_producto_id' => (int)$producto['id'], 'descripcion' => $descripcion,
            'cantidad' => $cantidad, 'valor_unitario' => $precio];
    }

    private static function importes(string $cantidad, string $precio, int $fila): void
    {
        $decimal = '/^[0-9]{1,9}(?:\.[0-9]{1,4})?$/D';
        if (!preg_match($decimal, $cantidad) || !preg_match($decimal, $precio)) {
            throw new InvalidArgumentException("Fila $fila. Usa cantidad y precio sin separadores y con hasta cuatro decimales.");
        }
        $unidades = intdiv(_prefactura::micro($cantidad), 100);
        if ($unidades === 0) {
            throw new InvalidArgumentException("Fila $fila. La cantidad debe ser mayor que cero.");
        }
        // Ambos factores tienen cuatro decimales. La división evita desbordar al validar el producto.
        if (intdiv(_prefactura::micro($precio), 100) > intdiv(99_999_999_999_999_999, $unidades)) {
            throw new InvalidArgumentException("Fila $fila. El importe supera el máximo de una partida.");
        }
    }
}
