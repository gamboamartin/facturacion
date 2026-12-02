<?php
declare(strict_types=1);
namespace config {
    class views { public string $ruta_templates; public function __construct() { $this->ruta_templates = getenv('QA_STUB_TEMPLATES') . '/'; } }
    class generales { public string $url_base = 'http://editor.test/'; }
}
namespace {
    $root = getenv('QA_ROOT');
    if (!$root || !is_file($root . '/views/fc_factura/modifica.php')) { throw new \RuntimeException('QA_ROOT inválido'); }
    function input(string $key, string $value, bool $readonly = false, bool $required = false): string {
        $type = $key === 'fecha' ? 'date' : 'text';
        return '<div class="control-group"><label for="'.$key.'">'.htmlspecialchars($key).'</label><input class="form-control" id="'.$key.'" name="'.$key.'" type="'.$type.'" value="'.htmlspecialchars($value, ENT_QUOTES).'"'.($readonly?' readonly':'').($required?' required':'').'></div>';
    }
    function select(string $key, string $label, array $options = [], bool $required = true): string {
        $markup = '<div class="control-group"><label for="'.$key.'">'.htmlspecialchars($label).'</label><select id="'.$key.'" name="'.$key.'" class="form-control selectpicker" data-live-search="true"'.($required?' required':'').'>';
        foreach ($options ?: [['1', $label]] as $row) {
            $markup .= '<option value="'.$row[0].'"'.($row[2]??'').'>'.htmlspecialchars($row[1]).'</option>';
        }
        return $markup . '</select></div>';
    }
    $controlador = new \stdClass();
    $controlador->link_modifica_bd = '/index.php?seccion=fc_factura&accion=modifica_bd&registro_id=71';
    $controlador->registro_id = 71;
    $controlador->inputs = new \stdClass();
    $controlador->inputs->registro_id = '<input type="hidden" id="registro_id" name="registro_id" value="71">';
    foreach (['fc_csd_id'=>'Empresa QA','com_sucursal_id'=>'Cliente QA','cat_sat_tipo_de_comprobante_id'=>'I Ingreso','cat_sat_metodo_pago_id'=>'PUE Pago en una sola exhibición','cat_sat_forma_pago_id'=>'01 Efectivo','cat_sat_moneda_id'=>'MXN Peso mexicano','com_tipo_cambio_id'=>'MXN 1.00','cat_sat_uso_cfdi_id'=>'S01 Sin efectos fiscales'] as $key=>$label) {
        $controlador->inputs->$key = select($key,$label);
    }
    foreach (['serie'=>'A','folio'=>'A-000071','fecha'=>'2026-12-02','exportacion'=>'01','observaciones'=>'Nota sintética','subtotal'=>'100.00','descuento'=>'0.00','impuestos_trasladados'=>'16.00','impuestos_retenidos'=>'0.00','total'=>'116.00'] as $key=>$value) {
        $controlador->inputs->$key = input($key,$value,in_array($key,['serie','folio','subtotal','descuento','impuestos_trasladados','impuestos_retenidos','total']), $key==='fecha');
    }
    $partida = new \stdClass();
    $metadata=' data-com_producto_descripcion="Servicio sintético editable" data-cat_sat_unidad_descripcion="Servicio" data-cat_sat_obj_imp_id="2" data-cat_sat_conf_imps_id="4" data-com_producto_precio="25.00" data-com_producto_aplica_predial="inactivo"';
    $partida->com_producto_id = select('com_producto_id','Producto', [['','Selecciona un producto'],['101','QA Servicio',$metadata],['102','QA Pieza',str_replace(['Servicio sintético editable','Servicio','25.00'],['Segundo producto','Pieza','40.00'],$metadata)]]);
    foreach (['descripcion'=>'','unidad'=>'','cuenta_predial'=>'','cantidad'=>'1','valor_unitario'=>'0','descuento'=>'0','subtotal'=>'0','total'=>'0'] as $key=>$value) {
        // Los IDs de la partida son los originales del controlador, compartidos históricamente con algunos importes de cabecera.
        $partida->$key = input($key,$value,in_array($key,['unidad','subtotal','total']));
    }
    $partida->cat_sat_obj_imp_id=select('cat_sat_obj_imp_id','Objeto de impuesto',[['','Selecciona'],['2','02 Sí objeto']]);
    $partida->cat_sat_conf_imps_id=select('cat_sat_conf_imps_id','Configuración de impuestos',[['4','IVA 16%']],false);
    if (getenv('QA_SIN_CAPTURA') === '1') { $partida->com_producto_id = str_replace('<select ', '<select disabled ', $partida->com_producto_id); }
    $controlador->inputs->partidas=$partida;
    $controlador->partidas=(object)['registros'=>[[
        'fc_partida_id'=>501,'fc_partida_descripcion'=>'Servicio de prueba','com_producto_codigo'=>'QA-001','cat_sat_unidad_descripcion'=>'Servicio','cat_sat_obj_imp_descripcion'=>'Sí objeto',
        'fc_partida_cantidad'=>'1','fc_partida_valor_unitario'=>'100.00','fc_partida_sub_total_base'=>'100.00','fc_partida_descuento'=>'0','fc_partida_sub_total'=>'100.00','fc_partida_total_traslados'=>'16.00','fc_partida_total_retenciones'=>'0','fc_partida_total'=>'116.00'
    ]]];
    $controlador->registros=['fc_emails'=>[['fc_email_id'=>1,'com_email_cte_descripcion'=>'qa@example.test']]];
    $controlador->row_upd=(object)['com_sucursal_id'=>'1','cat_sat_tipo_de_comprobante_id'=>'1','global_periodicidad'=>'04','global_meses'=>'11','global_anio'=>'2026','fc_factura_folio'=>'A-000071','fc_factura_total'=>'116.00'];
    $controlador->informacion_global_contexto=['sucursales'=>['1'],'tipos_ingreso'=>['1']];
    $controlador->buttons_base='<a class="btn btn-warning" href="/index.php?accion=asigna_relacion">Asignar relación</a>';
    if (getenv('QA_SIN_TIMBRAR') !== '1') { $controlador->buttons_base.='<a class="btn btn-danger" href="/index.php?seccion=fc_factura&amp;accion=timbra_xml&amp;registro_id=71">Timbrar</a>'; }
    $controlador->buttons_base.='<a class="btn btn-success" href="/index.php?accion=descargar_pdf">Descargar PDF</a>';
    echo '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body>';
    include $root . '/views/fc_factura/modifica.php';
    echo '</body></html>';
}
