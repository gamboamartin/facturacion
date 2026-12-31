<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use InvalidArgumentException;
use XMLReader;
use ZipArchive;

/** Inspecciona el contenedor antes de que PhpSpreadsheet interprete su contenido. */
final class _prefactura_pedido_paquete
{
    private const MAX_BYTES = 2 * 1024 * 1024;
    private const MAX_DESCOMPRIMIDO = 4 * 1024 * 1024;
    private const MAX_ELEMENTOS = 20000;
    private const PARTES = [
        '[Content_Types].xml', '_rels/.rels', 'docProps/app.xml', 'docProps/core.xml',
        'docProps/custom.xml', 'xl/_rels/workbook.xml.rels', 'xl/workbook.xml', 'xl/styles.xml',
        'xl/sharedStrings.xml', 'xl/theme/theme1.xml', 'xl/worksheets/sheet1.xml',
        'xl/worksheets/_rels/sheet1.xml.rels',
    ];

    public static function validar(string $ruta): void
    {
        if (!is_file($ruta) || is_link($ruta) || !is_readable($ruta) || filesize($ruta) > self::MAX_BYTES) {
            throw new InvalidArgumentException('Selecciona un archivo XLSX de hasta 2 MiB.');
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
        if ($zip->numFiles > count(self::PARTES)) {
            throw new InvalidArgumentException('Usa la plantilla de pedidos sin hojas ni objetos adicionales.');
        }
        $partes = [];
        $total = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            if (!$stat || !in_array($stat['name'], self::PARTES, true) || isset($partes[$stat['name']])
                || ($stat['encryption_method'] ?? 0) !== 0) {
                throw new InvalidArgumentException('Usa un XLSX sin macros, vínculos, objetos ni cifrado.');
            }
            $total += $stat['size'];
            if ($total > self::MAX_DESCOMPRIMIDO) {
                throw new InvalidArgumentException('El contenido expandido del pedido excede el tamaño permitido.');
            }
            $partes[$stat['name']] = true;
            $xml = @$zip->getFromIndex($i, $stat['size'] + 1);
            if (!is_string($xml) || strlen($xml) !== $stat['size']) {
                throw new InvalidArgumentException('No se pudo leer el contenido del libro.');
            }
            self::xml($xml, $stat['name']);
        }
        if (!isset($partes['[Content_Types].xml'], $partes['_rels/.rels'], $partes['xl/workbook.xml'],
            $partes['xl/_rels/workbook.xml.rels'], $partes['xl/worksheets/sheet1.xml'])) {
            throw new InvalidArgumentException('El archivo no contiene la estructura de la plantilla de pedidos.');
        }
    }

    private static function xml(string $xml, string $parte): void
    {
        if (!mb_check_encoding($xml, 'UTF-8') || str_contains($xml, "\0") || str_contains($xml, '<!DOCTYPE')) {
            throw new InvalidArgumentException('El libro contiene una definición XML no permitida.');
        }
        $lector = new XMLReader();
        $anterior = libxml_use_internal_errors(true);
        try {
            libxml_clear_errors();
            if (!$lector->XML($xml, 'UTF-8', LIBXML_NONET)) {
                throw new InvalidArgumentException('No se pudo leer la estructura del libro.');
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
            }
            if (libxml_get_last_error() !== false) {
                throw new InvalidArgumentException('El libro contiene XML inválido.');
            }
        } finally {
            $lector->close();
            libxml_clear_errors();
            libxml_use_internal_errors($anterior);
        }
    }

    private static function elemento(XMLReader $lector, string $parte): void
    {
        if ($lector->localName === 'Relationship') {
            self::relacion($lector);
        }
        if (in_array($lector->localName, ['f', 'formula', 'formula1', 'formula2', 'definedName',
            'externalReference', 'hyperlink', 'oleObject', 'drawing'], true)) {
            throw new InvalidArgumentException('El pedido debe contener valores, sin fórmulas ni vínculos.');
        }
        if ($parte === '[Content_Types].xml' && preg_match('/macroEnabled|vbaProject|activeX/i',
            $lector->getAttribute('ContentType') ?? '')) {
            throw new InvalidArgumentException('El libro contiene macros o componentes no permitidos.');
        }
        if ($parte === 'xl/worksheets/sheet1.xml') {
            self::limites_hoja($lector);
        }
    }

    private static function relacion(XMLReader $lector): void
    {
        $destino = $lector->getAttribute('Target') ?? '';
        $modo = $lector->getAttribute('TargetMode') ?? 'Internal';
        if ($modo !== 'Internal' || !preg_match('~^/?[a-zA-Z0-9_/.-]+$~D', $destino)
            || str_contains($destino, '..') || str_contains($destino, '//')) {
            throw new InvalidArgumentException('El pedido no admite enlaces externos.');
        }
    }

    /** El lector expande rangos de columnas y avisos de Excel aun en modo de solo datos. */
    private static function limites_hoja(XMLReader $lector): void
    {
        if ($lector->localName === 'c') {
            self::celda($lector->getAttribute('r') ?? '');
        }
        if ($lector->localName === 'col' && !preg_match('/^[1-4]$/D', $lector->getAttribute('max') ?? '')) {
            throw new InvalidArgumentException('Conserva las cuatro columnas de la plantilla.');
        }
        if ($lector->localName === 'ignoredError') {
            $rangos = explode(' ', $lector->getAttribute('sqref') ?? '');
            if (count($rangos) > 1) {
                throw new InvalidArgumentException('La plantilla contiene demasiados rangos de error.');
            }
            foreach (explode(':', $rangos[0]) as $referencia) {
                self::celda($referencia);
            }
        }
    }

    private static function celda(string $referencia): void
    {
        if (!preg_match('/^[A-D]([1-9][0-9]{0,2})$/D', $referencia, $coordenadas)
            || (int)$coordenadas[1] > _prefactura_pedido_excel::MAX_FILAS + 1) {
            throw new InvalidArgumentException('Usa las cuatro columnas de la plantilla y hasta 100 conceptos.');
        }
    }
}
