<?php
declare(strict_types=1);

use gamboamartin\facturacion\models\_prefactura;
use gamboamartin\facturacion\models\fc_prefactura;

/** Los ejercicios solo se crean en la base de documentación y dentro de su reserva exclusiva. */
function demo_preparar(PDO $db, int $usuario, string $caso): int
{
    $base = $db->query('SELECT DATABASE()')->fetchColumn();
    if (!$db->inTransaction() || !preg_match('/^demo_[a-z0-9_]+_docs$/D', $base)
        || $db->query('SELECT COUNT(*) FROM fc_prefactura')->fetchColumn() != 0) {
        throw new RuntimeException('La base de documentación no está disponible para el ejercicio.');
    }
    $casos = require __DIR__.'/casos.php';
    if (!isset($casos[$caso])) {
        throw new InvalidArgumentException('Caso no autorizado.');
    }
    $catalogos = (new fc_prefactura($db, $usuario))->catalogos();
    $captura = (new _prefactura())->normalizar(demo_datos($catalogos, $casos[$caso]), $catalogos);
    $h = $captura['cabecera'];
    $t = $captura['totales'];
    $stmt = $db->prepare('INSERT INTO fc_prefactura(codigo,fc_csd_id,com_sucursal_id,cat_sat_moneda_id,fecha,
        subtotal,descuento,traslados,retenciones,total,captura,huella,usuario_alta_id,usuario_update_id)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
    $stmt->execute(['DEMO-'.bin2hex(random_bytes(6)), $h['fc_csd_id'], $h['com_sucursal_id'], $h['cat_sat_moneda_id'],
        $h['fecha'], $t['subtotal'], $t['descuento'], $t['traslados'], $t['retenciones'], $t['total'],
        json_encode($captura, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        _prefactura::huella($captura), $usuario, $usuario]);
    return (int)$db->lastInsertId();
}

function demo_datos(array $catalogos, array $caso): array
{
    $emisor = $catalogos['fc_csd'][0];
    $receptor = $catalogos['com_sucursal'][0];
    $moneda = $receptor['cat_sat_moneda_id'];
    $cambios = array_values(array_filter($catalogos['com_tipo_cambio'],
        static fn(array $fila): bool => $fila['cat_sat_moneda_id'] == $moneda));
    $productos = array_column($catalogos['com_producto'], 'id', 'codigo');
    $cabecera = [
        'fecha' => date('Y-m-d'), 'fc_csd_id' => $emisor['id'], 'com_sucursal_id' => $receptor['id'],
        'dp_calle_pertenece_id' => $emisor['dp_calle_pertenece_id'],
        'cat_sat_regimen_fiscal_id' => $emisor['cat_sat_regimen_fiscal_id'],
        'cat_sat_tipo_de_comprobante_id' => $catalogos['cat_sat_tipo_de_comprobante'][0]['id'],
        'cat_sat_uso_cfdi_id' => $receptor['cat_sat_uso_cfdi_id'],
        'cat_sat_metodo_pago_id' => $receptor['cat_sat_metodo_pago_id'],
        'cat_sat_forma_pago_id' => $receptor['cat_sat_forma_pago_id'],
        'cat_sat_moneda_id' => $moneda, 'com_tipo_cambio_id' => $cambios[0]['id'],
    ];
    return ['cabecera' => $cabecera, 'partidas' => [
        ['com_producto_id' => $productos[$caso['codigo']], 'cantidad' => '1', 'valor_unitario' => $caso['importe']],
        ['com_producto_id' => $productos['DEMO-ENVIO'], 'cantidad' => '1', 'valor_unitario' => $caso['envio']],
    ]];
}
