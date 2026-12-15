<?php
namespace gamboamartin\facturacion\models;
require_once RAIZ_REPOSITORIO_PRUEBAS.'/orm/_bloqueo_revision_emision.php';

final class _prefactura_validacion
{
    public static bool $instalado = true;
    public static bool $restrictiva = true;
    public static bool $rechazar = false;
    public static int $comprobaciones = 0;
    public static bool $rechazar_al_confirmar = false;
    public function __construct(\PDO $link, int $usuarioId = 0) {}
    public static function disponible(\PDO $link): bool { return self::$instalado; }
    public function exigir_emision(int $id): bool {
        self::$comprobaciones++;
        _bloqueo_revision_emision::exigir(!self::$rechazar,'Documento pendiente de aprobación');
        _bloqueo_revision_emision::exigir(!self::$rechazar_al_confirmar || self::$comprobaciones!==2,
            'El cobro cambió durante la preparación.');
        return self::$restrictiva;
    }
}
