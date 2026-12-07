<?php
declare(strict_types=1);

/** Únicamente catálogos sintéticos en memoria. No son datos fiscales ni IDs productivos. */
function prefactura_catalogos_ficticios(): array
{
    $ids = \gamboamartin\facturacion\models\_prefactura::CABECERA_IDS;
    $cat = [];
    foreach ($ids as $campo) {
        $cat[substr($campo,0,-3)] = [['id'=>1,'codigo'=>'QA','descripcion'=>'Catálogo ficticio']];
    }
    $cat['fc_csd'][0] += ['empresa_id'=>1,'emisor_rfc'=>'AAA010101AAA','emisor'=>'EMISOR FICTICIO','regimen_codigo'=>'601','dp_calle_pertenece_id'=>1,'cat_sat_regimen_fiscal_id'=>1];
    $cat['com_sucursal'][0] += ['cliente_id'=>1,'receptor_rfc'=>'BBB010101BBB','receptor'=>'RECEPTOR FICTICIO'];
    $cat['cat_sat_tipo_de_comprobante'][0]['codigo'] = 'I';
    $cat['cat_sat_forma_pago'][0]['codigo'] = '03';
    $cat['cat_sat_forma_pago'][] = ['id'=>2,'codigo'=>'99','descripcion'=>'Por definir'];
    $cat['cat_sat_metodo_pago'][0]['codigo'] = 'PUE';
    $cat['cat_sat_metodo_pago'][] = ['id'=>2,'codigo'=>'PPD','descripcion'=>'Pago diferido'];
    $cat['cat_sat_moneda'][0]['codigo'] = 'MXN';
    $cat['com_tipo_cambio'][0] += ['cat_sat_moneda_id'=>1,'monto'=>'1.00'];
    $cat['com_producto'] = [['id'=>1,'codigo'=>'PRODUCTO-QA','descripcion'=>'Servicio ficticio',
        'precio'=>'100.00','unidad'=>'E48 Unidad de servicio','clave_sat'=>'01010101',
        'cat_sat_unidad_id'=>1,'cat_sat_producto_id'=>1,'cat_sat_obj_imp_id'=>1,'cat_sat_conf_imps_id'=>1,
        'aplica_predial'=>'inactivo']];
    $cat['cat_sat_obj_imp'] = [['id'=>1,'codigo'=>'02','descripcion'=>'Sí objeto'],['id'=>2,'codigo'=>'01','descripcion'=>'No objeto']];
    $cat['cat_sat_conf_imps'] = [['id'=>1,'codigo'=>'CONF-QA','descripcion'=>'IVA ficticio',
        'traslados'=>[['cat_sat_tipo_factor_id'=>1,'cat_sat_factor_id'=>1,'cat_sat_tipo_impuesto_id'=>1]], 'retenciones'=>[]]];
    $cat['cat_sat_tipo_factor'] = [['id'=>1,'codigo'=>'Tasa','descripcion'=>'Tasa'],['id'=>2,'codigo'=>'Exento','descripcion'=>'Exento'],['id'=>3,'codigo'=>'Cuota','descripcion'=>'Cuota']];
    $cat['cat_sat_factor'] = [['id'=>1,'codigo'=>'IVA-QA','descripcion'=>'16%','factor'=>'0.160000'],['id'=>2,'codigo'=>'EXENTO-QA','descripcion'=>'Exento','factor'=>'0.000000']];
    $cat['cat_sat_tipo_impuesto'] = [['id'=>1,'codigo'=>'002','descripcion'=>'IVA']];
    $cat['cat_sat_tipo_relacion'] = [['id'=>1,'codigo'=>'04','descripcion'=>'Sustitución ficticia']];
    $cat['fc_factura'] = [['id'=>7,'uuid_valido'=>true,'empresa_id'=>1,'cliente_id'=>1,'folio'=>'QA-000007','uuid'=>'00000000-0000-4000-8000-000000000007']];
    return $cat;
}

function prefactura_entrada_ficticia(): array
{
    $cabecera = array_fill_keys(\gamboamartin\facturacion\models\_prefactura::CABECERA_IDS, '1');
    $cabecera += ['fecha'=>'2026-12-07','exportacion'=>'01','observaciones'=>'Captura ficticia'];
    return ['cabecera'=>$cabecera,'partidas'=>[['com_producto_id'=>'1','cantidad'=>'1','valor_unitario'=>'100.00','descuento'=>'0']],
        'correos'=>[], 'relaciones'=>[]];
}
