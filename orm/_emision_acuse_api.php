<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use DOMDocument;
use DOMXPath;

final class _emision_acuse_api
{
    /** Admite el XML persistido o su envoltura Base64, conservando los bytes originales del acuse. */
    public static function xml_asociado(mixed $acuse, string $uuid): ?string
    {
        if (!is_string($acuse) || $acuse === '' || strlen($acuse) > 2097152) {
            return null;
        }
        $xml = str_starts_with(ltrim($acuse, "\xEF\xBB\xBF \r\n\t"), '<')
            ? $acuse : base64_decode($acuse, true);
        if (!is_string($xml) || $xml === '' || stripos($xml, '<!DOCTYPE') !== false) {
            return null;
        }
        $documento = new DOMDocument();
        if (!$documento->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)
            || $documento->doctype !== null
            || strcasecmp($documento->documentElement->localName, 'Acuse') !== 0) {
            return null;
        }

        $xpath = new DOMXPath($documento);
        $nodos = $xpath->query('//*[translate(local-name(),"UUID","uuid")="uuid"]'
            . ' | //@*[translate(local-name(),"UUID","uuid")="uuid"]');
        if ($nodos === false || $nodos->length === 0) {
            return null;
        }
        foreach ($nodos as $nodo) {
            if (strcasecmp(trim((string)$nodo->nodeValue), $uuid) !== 0) {
                return null;
            }
        }
        return $xml;
    }
}
