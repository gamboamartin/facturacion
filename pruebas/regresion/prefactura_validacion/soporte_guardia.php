<?php
namespace gamboamartin\facturacion\models;
final class _prefactura_validacion
{
    public static bool $instalado = true;
    public static bool $restrictiva = true;
    public static bool $rechazar = false;
    public static int $comprobaciones = 0;
    public function __construct(\PDO $link, int $usuarioId = 0) {}
    public static function disponible(\PDO $link): bool { return self::$instalado; }
    public function exigir_emision(int $id): bool {
        self::$comprobaciones++;
        if (self::$rechazar) throw new \RuntimeException('Documento pendiente de aprobación');
        return self::$restrictiva;
    }
}
