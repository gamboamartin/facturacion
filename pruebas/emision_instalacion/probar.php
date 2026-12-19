<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/tools/migrations/emision_facturas_api.php';

function comprueba(bool $ok, string $mensaje): void
{
    if (!$ok) {
        throw new RuntimeException($mensaje);
    }
}

$base = 'emision_ficticia';
$socket = $argv[1] ?? '';
if (!preg_match('#\A/tmp/emision-instalacion-[A-Za-z0-9_\-]+/mysql\.sock\z#D', $socket) || !is_file('/srv/privado/laboratorio')) {
    throw new RuntimeException('Se requiere el laboratorio efímero de esta prueba.');
}
$db = new PDO("mysql:unix_socket=$socket;dbname=$base;charset=utf8mb4", 'root', '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]);

$plan = InstalacionEmisionFacturasApi::ejecutar($db, $base);
comprueba($plan['tabla_auditoria'] === 'pendiente' && count($plan['acciones']) === 3
    && count($plan['permisos']) === 3 && $plan['etapas'] === [], 'El plan debe limitarse a emisión.');
comprueba((int)$db->query('SELECT COUNT(*) FROM adm_accion')->fetchColumn() === 1, 'El plan alteró acciones.');

$primera = InstalacionEmisionFacturasApi::ejecutar($db, $base, true, '/srv/privado/primera.json');
comprueba($primera['tabla_auditoria'] === 'creada' && count($primera['acciones']) === 3
    && count($primera['permisos']) === 3 && $primera['etapas'] === [], 'Instalación incompleta.');
$permisos = $db->query('SELECT g.adm_grupo_id,a.descripcion,a.visible,a.seguridad FROM adm_accion_grupo g
    JOIN adm_accion a ON a.id=g.adm_accion_id WHERE g.adm_grupo_id=1 ORDER BY a.descripcion')->fetchAll(PDO::FETCH_NUM);
comprueba($permisos === [
    [1,'descuento_partida_api','inactivo','activo'],
    [1,'historial_emision_api','inactivo','activo'],
    [1,'precio_manual_api','inactivo','activo'],
], 'El alcance debe ser solo Administrador Sistema y las acciones deben ocultarse en la interfaz.');
comprueba((int)$db->query('SELECT COUNT(*) FROM adm_accion_grupo WHERE adm_grupo_id=2')->fetchColumn() === 1,
    'Se alteró un grupo fuera de alcance.');

$segunda = InstalacionEmisionFacturasApi::ejecutar($db, $base, true, '/srv/privado/segunda.json');
comprueba($segunda['tabla_auditoria'] === 'existente' && $segunda['acciones'] === []
    && $segunda['permisos'] === [], 'La segunda aplicación debe ser idempotente.');
comprueba(fileperms('/srv/privado/primera.json') % 512 === 0600 && fileperms('/srv/privado/segunda.json') % 512 === 0600,
    'Los diarios deben conservar permisos privados.');

$db->exec('ALTER TABLE fc_emision_operacion_api DROP INDEX emision_api_idempotencia');
try {
    InstalacionEmisionFacturasApi::ejecutar($db, $base);
    throw new LogicException('Se aceptó un esquema con idempotencia incompatible.');
} catch (RuntimeException $e) {
    comprueba(str_contains($e->getMessage(), 'índices incompatibles'), 'No diagnosticó el índice incompatible.');
}
echo "PASS_EMISION_INSTALACION plan, alcance ACL, repetición y deriva de esquema\n";
