<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use PDO;
use RuntimeException;

/** Rechazo comercial que puede mostrarse antes de cualquier envío fiscal. */
final class _bloqueo_revision_emision extends RuntimeException
{
    public static function exigir(bool $condicion, string $motivo): void
    {
        if (!$condicion) {
            throw new self($motivo, 409);
        }
    }

    /** @return array{folio:string,motivo:string} */
    public function diagnostico(PDO $link, int $facturaId): array
    {
        $q=$link->prepare('SELECT folio,serie FROM fc_factura WHERE id=?');
        if (!$q || !$q->execute([$facturaId])) {
            throw new RuntimeException('No se pudo identificar la factura bloqueada.');
        }
        $fila=$q->fetch(PDO::FETCH_ASSOC);
        $folio=self::folio($fila ?: []);
        return [
            'folio'=>$folio!==''?$folio:'Sin folio (registro '.$facturaId.')',
            'motivo'=>$this->getMessage(),
        ];
    }

    public static function folio(array $fila): string
    {
        $serie=trim((string)($fila['serie']??''));
        $folio=trim((string)($fila['folio']??''));
        return $serie!=='' && $folio!=='' && $folio!==$serie
            && !str_starts_with($folio,$serie.'-') && !str_starts_with($folio,$serie.' ')
            ? $serie.'-'.$folio : $folio;
    }
}
