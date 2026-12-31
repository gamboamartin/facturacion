<?php
declare(strict_types=1);

namespace Ivitec\Demo;

use PDO;
use RuntimeException;

/** La documentación solo puede conectar con la base sintética de su instalación. */
final class Entorno
{
    public const DIRECTORIO = '/etc/demo-ivitec-docs';
    public const ESCENARIOS = ['prefactura-envio', 'prefactura-consulta', 'pedido-excel'];

    public static function cargar(): array
    {
        $permiso = require self::DIRECTORIO.'/permiso.php';
        self::validar($permiso);
        require_once dirname(__DIR__, 3).'/vendor/autoload.php';
        $config = new \config\database();
        if ($config->db_host !== 'localhost' || $config->db_name !== $permiso['base']) {
            throw new RuntimeException('La base de documentación no corresponde.');
        }
        $db = new PDO('mysql:host=localhost;dbname='.$config->db_name.';charset=utf8mb4',
            $config->db_user, $config->db_password, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        if ($db->query('SELECT DATABASE()')->fetchColumn() !== $permiso['base']) {
            throw new RuntimeException('Base de documentación inválida.');
        }
        return [$db, $permiso];
    }

    public static function validar(array $p): void
    {
        if (!preg_match('/^demo_[a-z0-9_]+_docs$/D', $p['base'] ?? '')
            || !preg_match('~^/demo-[a-z0-9-]+/documentacion/$~D', $p['ruta'] ?? '')
            || !preg_match('/^[a-z0-9.-]+$/D', $p['host'] ?? '')
            || str_contains(strtolower($p['host'].'/'.$p['ruta'].'/'.$p['base']), 'konsulta')) {
            throw new RuntimeException('Instalación no autorizada.');
        }
        if (!is_int($p['vigencia'] ?? null) || $p['vigencia'] < 1 || $p['vigencia'] > 1200
            || !is_array($p['escenarios'] ?? null) || array_diff($p['escenarios'], self::ESCENARIOS)
            || !is_string($p['version'] ?? null) || $p['version'] === ''
            || !is_string($p['usuario'] ?? null) || $p['usuario'] === ''
            || !is_string($p['grupo'] ?? null) || $p['grupo'] === '') {
            throw new RuntimeException('Configuración de documentación inválida.');
        }
    }

    public static function serializar(PDO $db): void
    {
        if ((int)$db->query("SELECT GET_LOCK('ivitec_demo_documentacion', 5)")->fetchColumn() !== 1) {
            throw new RuntimeException('El equipo está ocupado.', 409);
        }
    }
}
