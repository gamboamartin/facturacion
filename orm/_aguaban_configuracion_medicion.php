<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use PDO;
use RuntimeException;

/** Enlaces y permisos del recorrido de configuración, sin efectuar escrituras. */
final class _aguaban_configuracion_medicion
{
    private array $permisos = [];

    public function __construct(private readonly PDO $link)
    {
    }

    public function puede(string $seccion, string $accion): bool
    {
        $usuario = _aguaban_ruta_acceso::usuario_sesion();
        if ($usuario <= 0) {
            return false;
        }
        $acciones = $this->permisos[$seccion] ??= _aguaban_medicion_acceso::acciones_activas(
            $this->link, $usuario, $seccion
        );
        return in_array($accion, $acciones, true);
    }

    public function enlace(string $seccion, string $accion, int $id, array $params = []): string
    {
        if (!$this->puede($seccion, $accion)) {
            return '';
        }

        $ruta = ['seccion' => $seccion, 'accion' => $accion, 'registro_id' => $id];
        foreach (['session_id', 'adm_menu_id'] as $campo) {
            if (isset($_GET[$campo]) && is_scalar($_GET[$campo])) {
                $ruta[$campo] = (string)$_GET[$campo];
            }
        }
        return 'index.php?' . http_build_query($ruta + $params);
    }

    public function enlace_sustitucion(int $id): string
    {
        $url = $this->enlace(_aguaban_medicion_acceso::SECCION, 'consulta', $id);
        if ($url === '') {
            return '';
        }

        $acceso = new _aguaban_medicion_acceso($this->link, (int)($_SESSION['usuario_id'] ?? 0));
        try {
            $punto = $acceso->punto($id, 'registrar_sustitucion');
            if ($punto['tipo_punto'] === 'cisterna') {
                return '';
            }
            $acceso->exigir('consulta');
        } catch (RuntimeException $error) {
            if (!in_array($error->getCode(), [403, 404], true)) {
                throw $error;
            }
            return '';
        }
        return $url . '#am-consumo';
    }

    public static function preseleccion(array $consulta): array
    {
        $punto = $consulta['punto_configurar'] ?? null;
        $rol = $consulta['rol'] ?? null;
        if ((!is_string($punto) && !is_int($punto)) || !is_string($rol)
            || !isset(aguaban_medidor::PROPIETARIOS[$rol])) {
            return [];
        }
        $id = filter_var($punto, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $id === false ? [] : ['punto' => $id, 'rol' => $rol];
    }
}
