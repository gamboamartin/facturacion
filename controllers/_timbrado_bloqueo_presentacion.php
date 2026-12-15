<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\controllers;

/** Presenta los bloqueos de revisión antes de la emisión. */
final class _timbrado_bloqueo_presentacion
{
    /** @param array{folio:string,motivo:string} $bloqueo */
    public static function responder(array $bloqueo, bool $header, bool $ws, string $sessionId): array
    {
        $folio = $bloqueo['folio'];
        $motivo = $bloqueo['motivo'];
        $mensaje = 'Timbrado bloqueado. Factura '.$folio.'. '.$motivo;
        $escapar = static fn(string $texto): string => htmlspecialchars($texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $resultado = [
            'error' => 1,
            'mensaje' => $escapar($mensaje),
            'mensaje_limpio' => $mensaje,
            'data' => $bloqueo,
            'bloqueo_revision' => $bloqueo,
        ];

        if (!$header && !$ws) {
            return $resultado;
        }
        if (ob_get_level() > 0) {
            ob_clean();
        }
        header('Cache-Control: no-store');
        if ($ws) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($resultado, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
            exit;
        }

        $regreso = './index.php?'.http_build_query([
            'seccion' => 'fc_factura',
            'accion' => 'lista',
            'session_id' => $sessionId,
        ], '', '&', PHP_QUERY_RFC3986);
        http_response_code(409);
        header('Content-Type: text/html; charset=utf-8');
        require __DIR__.'/../templates/fc_factura/bloqueo_timbrado.php';
        exit;
    }
}
