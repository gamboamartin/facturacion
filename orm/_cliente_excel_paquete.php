<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use InvalidArgumentException;
use XMLReader;
use ZipArchive;

/** Examina el contenedor y sus XML antes de abrir el libro con PhpSpreadsheet. */
final class _cliente_excel_paquete
{
    private const OBLIGATORIAS = ['[Content_Types].xml', '_rels/.rels', 'xl/workbook.xml',
        'xl/_rels/workbook.xml.rels', 'xl/worksheets/sheet1.xml'];
    private const OPCIONALES = ['docProps/core.xml', 'docProps/app.xml', 'docProps/custom.xml',
        'xl/theme/theme1.xml', 'xl/sharedStrings.xml', 'xl/styles.xml', 'xl/worksheets/sheet2.xml',
        'xl/worksheets/_rels/sheet1.xml.rels', 'xl/worksheets/_rels/sheet2.xml.rels'];
    private const MAX_EXPANDIDO = 32 * 1024 * 1024;
    private const MAX_ELEMENTOS = 800000;

    public static function validar(string $ruta, int $maxBytes): void
    {
        if (!is_file($ruta) || is_link($ruta) || !is_readable($ruta) || filesize($ruta) > $maxBytes) {
            throw new InvalidArgumentException('Selecciona un archivo XLSX dentro del límite de tamaño configurado.');
        }
        $zip = new ZipArchive();
        if (@$zip->open($ruta, ZipArchive::RDONLY | ZipArchive::CHECKCONS) !== true) {
            throw new InvalidArgumentException('El archivo no es un libro XLSX válido.');
        }
        try {
            self::revisar($zip);
        } finally {
            $zip->close();
        }
    }

    private static function revisar(ZipArchive $zip): void
    {
        $permitidas = [...self::OBLIGATORIAS, ...self::OPCIONALES];
        $partes = [];
        $total = 0;
        if ($zip->numFiles > count($permitidas)) {
            throw new InvalidArgumentException('Usa la plantilla original sin objetos, macros ni hojas adicionales.');
        }
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            if (!$stat || !in_array($stat['name'], $permitidas, true) || isset($partes[$stat['name']])
                || ($stat['encryption_method'] ?? 0) !== 0) {
                throw new InvalidArgumentException('Usa un XLSX sin macros, vínculos, objetos ni cifrado.');
            }
            $total += $stat['size'];
            if ($total > self::MAX_EXPANDIDO) {
                throw new InvalidArgumentException('El libro contiene demasiados datos. Divide la carga en varios archivos.');
            }
            $xml = @$zip->getFromIndex($i, $stat['size'] + 1);
            if (!is_string($xml) || strlen($xml) !== $stat['size']) {
                throw new InvalidArgumentException('El XLSX está dañado. Guarda una copia nueva.');
            }
            $partes[$stat['name']] = self::xml($xml, $stat['name']);
        }
        if (array_diff(self::OBLIGATORIAS, array_keys($partes))) {
            throw new InvalidArgumentException('El archivo no contiene la estructura de la plantilla de clientes.');
        }
        $esperadas = isset($partes['xl/worksheets/sheet2.xml']) ? ['Clientes', 'Guía'] : ['Clientes'];
        if ($partes['xl/workbook.xml'] !== $esperadas) {
            throw new InvalidArgumentException('La primera hoja debe ser Clientes. Conserva únicamente Clientes y Guía.');
        }
    }

    private static function xml(string $xml, string $parte): array
    {
        if (!mb_check_encoding($xml, 'UTF-8') || str_contains($xml, "\0") || str_contains($xml, '<!DOCTYPE')) {
            throw new InvalidArgumentException('El libro contiene definiciones XML no permitidas.');
        }
        $lector = new XMLReader();
        $anterior = libxml_use_internal_errors(true);
        $hojas = [];
        $celdas = [];
        try {
            libxml_clear_errors();
            if (!$lector->XML($xml, 'UTF-8', LIBXML_NONET)) {
                throw new InvalidArgumentException('No se pudo comprobar la estructura del archivo.');
            }
            $elementos = 0;
            while ($lector->read()) {
                if ($lector->nodeType !== XMLReader::ELEMENT) {
                    continue;
                }
                if (++$elementos > self::MAX_ELEMENTOS || $lector->depth > 32) {
                    throw new InvalidArgumentException('El libro supera el límite de contenido permitido.');
                }
                self::elemento($lector, $parte);
                if ($lector->localName === 'c' && str_starts_with($parte, 'xl/worksheets/')) {
                    self::celda($lector, $celdas);
                }
                if ($parte === 'xl/workbook.xml' && $lector->localName === 'sheet') {
                    $hojas[] = $lector->getAttribute('name');
                }
            }
            if (libxml_get_last_error() !== false) {
                throw new InvalidArgumentException('El libro contiene XML inválido.');
            }
            return $hojas;
        } finally {
            $lector->close();
            libxml_clear_errors();
            libxml_use_internal_errors($anterior);
        }
    }

    private static function elemento(XMLReader $lector, string $parte): void
    {
        $nombre = $lector->localName;
        if ($nombre === 'Relationship') {
            self::relacion($lector);
        }
        if (in_array($nombre, ['f', 'formula', 'formula2', 'externalReference', 'hyperlink', 'oleObject',
            'drawing', 'legacyDrawing', 'externalLink', 'connection', 'tablePart'], true)) {
            throw new InvalidArgumentException('El libro debe contener valores sin fórmulas ni vínculos.');
        }
        if ($parte === '[Content_Types].xml' && preg_match('/macroEnabled|vbaProject|activeX/i',
            $lector->getAttribute('ContentType') ?? '')) {
            throw new InvalidArgumentException('El XLSX contiene macros o componentes no permitidos.');
        }
        if ($nombre === 'formula1' || $nombre === 'definedName') {
            self::metadatos($lector, $parte);
        }
        if (str_starts_with($parte, 'xl/worksheets/')) {
            self::limites($lector, $parte === 'xl/worksheets/sheet1.xml');
        }
    }

    /** La plantilla de revisión incluye la lista de tipos de persona y un área de impresión fija. */
    private static function metadatos(XMLReader $lector, string $parte): void
    {
        $valor = $lector->readString();
        if ($parte === 'xl/worksheets/sheet1.xml' && $lector->localName === 'formula1'
            && $valor === '"Física,Moral"') {
            return;
        }
        if ($parte === 'xl/workbook.xml' && $lector->getAttribute('name') === '_xlnm.Print_Area'
            && preg_match('/^\'?(Clientes|Guía)\'?!\$[A-R]\$[1-9]\d{0,4}(?::\$[A-R]\$[1-9]\d{0,4})?$/Du', $valor)) {
            return;
        }
        throw new InvalidArgumentException('El libro contiene fórmulas o nombres definidos no permitidos.');
    }

    private static function relacion(XMLReader $lector): void
    {
        $destino = $lector->getAttribute('Target') ?? '';
        $modo = $lector->getAttribute('TargetMode') ?? 'Internal';
        if ($modo !== 'Internal' || !preg_match('~^/?[a-zA-Z0-9_/.-]+$~D', $destino)
            || str_contains($destino, '..') || str_contains($destino, '//')) {
            throw new InvalidArgumentException('El libro no admite enlaces externos.');
        }
    }

    private static function celda(XMLReader $lector, array &$celdas): void
    {
        $referencia = $lector->getAttribute('r') ?? '';
        if (!preg_match('/^[A-R][1-9]\d{0,5}$/D', $referencia)) {
            throw new InvalidArgumentException('Conserva las columnas A a R de la plantilla de clientes.');
        }
        if (isset($celdas[$referencia])) {
            throw new InvalidArgumentException('La celda '.$referencia.' se repite. Guarda una copia nueva del archivo.');
        }
        if (count($celdas) >= (_cliente_excel::MAX_FILAS + 1) * count(_cliente_excel::COLUMNAS)) {
            throw new InvalidArgumentException('El libro contiene demasiadas celdas. Descarga una plantilla nueva.');
        }
        $celdas[$referencia] = true;
    }

    /** Se acotan las coordenadas antes de que el lector expanda columnas o rangos. */
    private static function limites(XMLReader $lector, bool $clientes): void
    {
        if ($lector->localName === 'col' && (int)$lector->getAttribute('max') > 18) {
            throw new InvalidArgumentException('Conserva las 18 columnas de la plantilla.');
        }
        if ($lector->localName === 'ignoredError') {
            $rango = $lector->getAttribute('sqref') ?? '';
            if (!preg_match('/^[A-R][1-9]\d{0,4}(?::[A-R][1-9]\d{0,4})?$/D', $rango)) {
                throw new InvalidArgumentException('Revisa los rangos de la plantilla.');
            }
        }
        if ($clientes && $lector->localName === 'mergeCell') {
            throw new InvalidArgumentException('No combines celdas en la hoja Clientes.');
        }
    }
}
