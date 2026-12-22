<?php
declare(strict_types=1);

use gamboamartin\facturacion\models\_aguaban_medicion_acceso;
use gamboamartin\facturacion\models\_prefactura;
use gamboamartin\facturacion\models\_prefactura_validacion_reglas;

$raiz = dirname(__DIR__, 2);
require $raiz.'/vendor/autoload.php';
require $raiz.'/tools/migrations/_aguaban_punto_medicion.php';

function catalogo_operacion(PDO $pdo, int $seccion, array $acciones, array $grupos): void
{
    $accion = $pdo->prepare("INSERT INTO adm_accion(adm_seccion_id,descripcion,status,seguridad) VALUES (?,?,'activo','activo')");
    $permiso = $pdo->prepare("INSERT INTO adm_accion_grupo VALUES (?,?,'activo')");
    foreach ($acciones as $nombre) {
        $accion->execute([$seccion, $nombre]);
        $id = (int)$pdo->lastInsertId();
        foreach ($grupos as $grupo) {
            $permiso->execute([$grupo, $id]);
        }
    }
}

function borrador_operacion(PDO $pdo, string $codigo, int $cliente, string $cantidad): void
{
    $captura = [
        'cabecera' => ['fc_csd_id' => 1, 'com_sucursal_id' => $cliente, 'dp_calle_pertenece_id' => 1],
        'partidas' => [['descripcion' => 'Concepto ficticio', 'cantidad' => $cantidad]],
        'totales' => ['total' => '100.00'],
        'snapshot' => ['receptor' => ['id' => $cliente]],
    ];
    $q = $pdo->prepare("INSERT INTO fc_prefactura (codigo,fc_csd_id,com_sucursal_id,cat_sat_moneda_id,fecha,total,
        captura,huella,usuario_alta_id,usuario_update_id) VALUES (?,1,?,1,'2026-12-17',100,?,?,1,1)");
    $q->execute([$codigo, $cliente, json_encode($captura, JSON_THROW_ON_ERROR), _prefactura::huella($captura)]);
}

function proceso_operacion(PDO $pdo): void
{
    $config = _prefactura_validacion_reglas::configurar([
        'nombre' => 'Operación de laboratorio', 'modo' => 'bloquear_creacion', 'empresa_id' => 1,
        'etapas' => [
            ['codigo' => 'OPS', 'nombre' => 'Operaciones', 'responsables' => [2], 'obligatoria' => true,
                'evidencia' => ['minimo' => 2, 'carga_prefactura' => 'solicitante']],
            ['codigo' => 'CONT', 'nombre' => 'Contabilidad', 'responsables' => [3], 'obligatoria' => true,
                'dependencias' => ['OPS']],
        ],
    ]);
    $q = $pdo->prepare("INSERT INTO fc_prefactura_validacion_proceso (codigo,version,activo,configuracion,usuario_alta_id)
        VALUES ('REVISION-QA',1,1,?,1)");
    $q->execute([json_encode($config, JSON_THROW_ON_ERROR)]);
}

$pdo = new PDO('mysql:unix_socket='.$argv[1].';dbname=aguaban_qa;charset=utf8mb4', 'root', '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
if ((int)$pdo->query('SELECT @@skip_networking')->fetchColumn() !== 1) {
    throw new RuntimeException('Se requiere el laboratorio local sin red.');
}
AguabanPuntoMedicionMigracion::ejecutar($pdo, 'aguaban_qa', true);
$pdo->exec(file_get_contents(__DIR__.'/fixture.sql'));
foreach (['fc_prefactura', 'fc_prefactura_validacion', 'fc_prefactura_validacion_evidencia',
    'fc_prefactura_folio_config', 'aguaban_operacion_medicion', 'aguaban_medicion_prefactura'] as $nombre) {
    $pdo->exec(file_get_contents($raiz.'/tools/migrations/sql/'.$nombre.'.sql'));
}
catalogo_operacion($pdo, 1, _aguaban_medicion_acceso::ACCIONES, [1]);
catalogo_operacion($pdo, 2, ['lista', 'consulta', 'alta_bd', 'modifica_bd', 'enviar_validacion'], [1]);
catalogo_operacion($pdo, 2, ['mis_validaciones', 'consulta_validacion', 'validar_prefactura'], [2, 3]);
catalogo_operacion($pdo, 1, ['consulta', 'lista'], [3]);
borrador_operacion($pdo, 'PF-QA-VALIDA', 1, '10.000000');
borrador_operacion($pdo, 'PF-QA-OTRO-RECEPTOR', 2, '10.000000');
borrador_operacion($pdo, 'PF-QA-OTRO-VOLUMEN', 1, '50.000000');
$pdo->exec("INSERT INTO fc_prefactura_folio_config(id,prefijo,siguiente,revision) VALUES(1,'QA-PF-',1,1)");
proceso_operacion($pdo);
$tokens = ['operador' => 'api-'.bin2hex(random_bytes(32)), 'revisor' => 'api-'.bin2hex(random_bytes(32)),
    'sin_ruta' => 'api-'.bin2hex(random_bytes(32))];
$q = $pdo->prepare("INSERT INTO adm_session(name,adm_usuario_id,status) VALUES (?,?,'activo')");
foreach (array_values($tokens) as $indice => $token) {
    $q->execute([$token, $indice + 1]);
}
echo json_encode($tokens, JSON_THROW_ON_ERROR);
