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
use RuntimeException;
use Throwable;

/** Formato de intercambio de clientes. Se preservan los valores sin el saneamiento de otros importadores. */
final class _cliente_excel
{
    public const VERSION = 'clientes-v1';
    public const COLUMNAS = [
        'rfc' => 'RFC',
        'razon_social' => 'Razón social',
        'tipo_persona' => 'Tipo de persona',
        'telefono' => 'Teléfono',
        'cp' => 'Código postal',
        'municipio' => 'Municipio',
        'colonia' => 'Colonia',
        'calle' => 'Calle',
        'numero_exterior' => 'Núm. exterior',
        'numero_interior' => 'Núm. interior',
        'correo' => 'Correo',
        'tipo_cliente' => 'Tipo de cliente',
        'regimen_fiscal' => 'Régimen fiscal',
        'moneda' => 'Moneda',
        'forma_pago' => 'Forma de pago',
        'metodo_pago' => 'Método de pago',
        'uso_cfdi' => 'Uso de CFDI',
        'tipo_comprobante' => 'Tipo de comprobante',
    ];
    public const MAX_FILAS = 10000;
    public const OBLIGATORIOS = ['rfc', 'razon_social', 'tipo_persona', 'telefono', 'cp', 'municipio',
        'colonia', 'calle', 'numero_exterior'];
    private const OPCIONALES = ['numero_interior', 'correo'];
    private const HOJA = 'Clientes';
    private const GUIA = 'Guía';

    public static function plantilla(int $maxFilas): string
    {
        self::limite($maxFilas);
        $archivo = tmpfile();
        if ($archivo === false) {
            throw new RuntimeException('No se pudo crear la plantilla de clientes.');
        }
        $libro = new Spreadsheet();
        try {
            self::formato($libro->getActiveSheet()->setTitle(self::HOJA), $maxFilas);
            self::guia($libro->createSheet()->setTitle(self::GUIA), $maxFilas);
            $libro->setActiveSheetIndex(0);
            $escritor = new Escritor($libro);
            $escritor->setPreCalculateFormulas(false);
            $escritor->save($archivo);
            rewind($archivo);
            $contenido = stream_get_contents($archivo);
            if (!$contenido) {
                throw new RuntimeException('No se pudo obtener la plantilla de clientes.');
            }
            return $contenido;
        } finally {
            fclose($archivo);
            $libro->disconnectWorksheets();
        }
    }

    private static function limite(int $maxFilas): void
    {
        if ($maxFilas < 1 || $maxFilas > self::MAX_FILAS) {
            throw new InvalidArgumentException('Revisa el límite configurado de filas de clientes.');
        }
    }

    private static function encabezado(Worksheet $hoja, string $rango): void
    {
        $estilo = $hoja->getStyle($rango);
        $estilo->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $estilo->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('173A70');
        $estilo->getAlignment()->setVertical('center');
        $hoja->getRowDimension(1)->setRowHeight(28);
    }

    private static function formato(Worksheet $hoja, int $maxFilas): void
    {
        $hoja->fromArray(array_values(self::COLUMNAS), null, 'A1');
        self::encabezado($hoja, 'A1:R1');
        $hoja->freezePane('C2');
        $hoja->getStyle('A2:R'.($maxFilas + 1))->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
        foreach (array_values(self::COLUMNAS) as $indice => $titulo) {
            $columna = chr(65 + $indice);
            $ancho = max(20, mb_strlen($titulo) + 6);
            $hoja->getColumnDimension($columna)->setWidth(in_array($columna, ['B','H','K'], true) ? 38 : $ancho);
        }
    }

    private static function guia(Worksheet $hoja, int $maxFilas): void
    {
        $hoja->fromArray(['Columna', 'Captura', 'Indicaciones'], null, 'A1');
        self::encabezado($hoja, 'A1:C1');
        $hoja->freezePane('A2');
        foreach (['A'=>28, 'B'=>22, 'C'=>82] as $columna => $ancho) {
            $hoja->getColumnDimension($columna)->setWidth($ancho);
        }
        $ejemplos = ['tipo_persona'=>'Física o Moral', 'cp'=>'Cinco dígitos, por ejemplo 01234',
            'telefono'=>'Diez dígitos con lada', 'municipio'=>'Nombre del municipio o alcaldía del código postal',
            'tipo_cliente'=>'Nombre del tipo de cliente', 'regimen_fiscal'=>'Clave SAT, por ejemplo 601',
            'moneda'=>'Clave de moneda, por ejemplo MXN', 'forma_pago'=>'Dos dígitos, por ejemplo 03',
            'metodo_pago'=>'Clave SAT, por ejemplo PUE', 'uso_cfdi'=>'Clave SAT, por ejemplo G03',
            'tipo_comprobante'=>'Clave SAT, por ejemplo I', 'correo'=>'Una dirección de correo por cliente'];
        $fila = 2;
        foreach (self::COLUMNAS as $campo => $titulo) {
            $tipo = match (true) {
                in_array($campo, self::OBLIGATORIOS, true) => 'Obligatoria',
                in_array($campo, self::OPCIONALES, true) => 'Opcional',
                default => 'Según catálogo',
            };
            $hoja->fromArray([$titulo, $tipo, $ejemplos[$campo] ?? 'Copia el dato tal como aparece en tu catálogo.'],
                null, 'A'.$fila++);
        }
        $hoja->setCellValue('A21', self::VERSION);
        $hoja->setCellValue('C21', "Pega solo valores en Clientes desde A2. Máximo $maxFilas clientes.");
        $hoja->setCellValue('C22', 'Conserva los encabezados y los ceros iniciales. Evita fórmulas y vínculos.');
        $hoja->setCellValue('C23', 'Verifica los valores predeterminados en la vista previa antes de confirmar.');
    }

    /** Se lee únicamente la primera hoja. Las claves del resultado conservan la fila física de Excel. */
    public static function leer(string $ruta, int $maxFilas, int $maxBytes): array
    {
        self::limite($maxFilas);
        _cliente_excel_paquete::validar($ruta, $maxBytes);
        try {
            $lector = new Lector();
            $lector->setReadDataOnly(true)->setReadEmptyCells(false);
            $lector->setLoadSheetsOnly(self::HOJA);
            $libro = $lector->load($ruta);
            return self::filas($libro->getSheet(0), $maxFilas);
        } catch (InvalidArgumentException $error) {
            throw $error;
        } catch (Throwable) {
            throw new InvalidArgumentException('No se pudo leer el libro. Descarga una plantilla nueva de Clientes.');
        } finally {
            if (isset($libro)) {
                $libro->disconnectWorksheets();
            }
        }
    }

    private static function filas(Worksheet $hoja, int $maxFilas): array
    {
        $encabezados = $hoja->rangeToArray('A1:R1', null, false, false)[0];
        if ($encabezados !== array_values(self::COLUMNAS)) {
            throw new InvalidArgumentException('Fila 1. Conserva los 18 encabezados originales en el orden de la plantilla.');
        }
        $filas = [];
        $vacia = array_fill_keys(array_keys(self::COLUMNAS), '');
        $campos = array_keys(self::COLUMNAS);
        foreach ($hoja->getCellCollection()->getCoordinates() as $coordenada) {
            $fila = (int)substr($coordenada, 1);
            if ($fila === 1) {
                continue;
            }
            $campo = $campos[ord($coordenada[0]) - 65];
            $texto = self::texto($hoja, $coordenada, $campo);
            if ($texto === '') {
                continue;
            }
            $filas[$fila] ??= $vacia;
            $filas[$fila][$campo] = $texto;
            if (count($filas) > $maxFilas) {
                throw new InvalidArgumentException("El archivo supera el máximo de $maxFilas clientes.");
            }
        }
        ksort($filas, SORT_NUMERIC);
        return $filas;
    }

    private static function texto(Worksheet $hoja, string $coordenada, string $campo): string
    {
        $celda = $hoja->getCell($coordenada);
        $valor = $celda->getValue();
        if (in_array($celda->getDataType(), [DataType::TYPE_FORMULA, DataType::TYPE_ERROR, DataType::TYPE_BOOL], true)
            || !is_scalar($valor) || !mb_check_encoding((string)$valor, 'UTF-8')) {
            throw new InvalidArgumentException('Revisa la celda '.$coordenada.'. Utiliza valores de texto sin fórmulas.');
        }
        $texto = trim((string)$valor);
        if ($celda->getDataType() === DataType::TYPE_NUMERIC && ctype_digit($texto)) {
            $ancho = match ($campo) { 'cp' => 5, 'forma_pago' => 2, default => 0 };
            return str_pad($texto, $ancho, '0', STR_PAD_LEFT);
        }
        return $texto;
    }
}
