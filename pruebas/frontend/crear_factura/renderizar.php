<?php
declare(strict_types=1);
namespace config {
    class views { public string $ruta_templates; public function __construct() { $this->ruta_templates = getenv('QA_STUB_TEMPLATES') . '/'; } }
    class generales { public string $url_base = 'http://crear.test/'; public bool $aplica_relacion_layout_factura; public function __construct() { $this->aplica_relacion_layout_factura = getenv('QA_LAYOUT') === '1'; } }
}
namespace {
    $root=getenv('QA_ROOT');if(!$root||!is_file($root.'/views/fc_factura/alta.php'))throw new \RuntimeException('QA_ROOT inválido');
    if(getenv('QA_RENDER_SCRIPT')==='1'){
        $vendor=getenv('QA_VENDOR');
        require $vendor.'/gamboa.martin/errores/src/errores.php';
        require $vendor.'/gamboa.martin/cat_sat/orm/_validacion.php';
        include $root.'/js/fc_factura/alta.js.php';return;
    }
    function input(string $key,string $value,bool $readonly=false,bool $required=false):string {
        return '<div class="control-group"><label for="'.$key.'">'.htmlspecialchars($key).'</label><input class="form-control" id="'.$key.'" name="'.$key.'" type="'.($key==='fecha'?'date':'text').'" value="'.htmlspecialchars($value,ENT_QUOTES).'"'.($readonly?' readonly':'').($required?' required':'').'></div>';
    }
    function select(string $key,string $label,array $options,bool $required=true,string $selected=''):string {
        $html='<div class="control-group"><label for="'.$key.'">'.htmlspecialchars($label).'</label><select id="'.$key.'" name="'.$key.'" class="form-control selectpicker" data-live-search="true"'.($required?' required':'').'>';
        if($required)$html.='<option value="-1">Selecciona una opción</option>';
        foreach($options as$row)$html.='<option value="'.$row[0].'"'.($row[2]??'').($selected===(string)$row[0]?' selected':'').'>'.htmlspecialchars($row[1]).'</option>';
        return $html.'</select></div>';
    }
    $controlador=new \stdClass();$controlador->aplica_relacion_layout_factura = getenv('QA_LAYOUT') === '1';$controlador->seccion='fc_factura';$controlador->accion='alta';$controlador->link_alta_bd='/index.php?seccion=fc_factura&accion=alta_bd&adm_menu_id=44&session_id=QA';$controlador->include_inputs_alta=getenv('QA_CUSTOM_INCLUDE') ?: $root.'/templates/inputs/fc_factura/alta.php';$controlador->inputs=new \stdClass();
    $controlador->inputs->fc_csd_id=select('fc_csd_id','Empresa emisora',[['31','Empresa QA · Serie A',' data-fc_csd_serie="A"'],['32','Otra empresa QA · Serie B',' data-fc_csd_serie="B"']],true,'31');
    $customer=static fn(string $forma,string $metodo,string $moneda,string $uso):string=>' data-com_cliente_cat_sat_forma_pago_id="'.$forma.'" data-com_cliente_cat_sat_metodo_pago_id="'.$metodo.'" data-com_cliente_cat_sat_moneda_id="'.$moneda.'" data-com_cliente_cat_sat_uso_cfdi_id="'.$uso.'"';
    $controlador->inputs->com_sucursal_id=select('com_sucursal_id','Cliente',[['21','Cliente empresarial QA',$customer('3','1','1','101')],['22','PUBLICO EN GENERAL',$customer('99','2','1','102')],['23','Cliente USD QA',$customer('3','1','2','101')]],true,'21');
    $controlador->inputs->cat_sat_tipo_de_comprobante_id=select('cat_sat_tipo_de_comprobante_id','Tipo de comprobante',[['1','I Ingreso'],['2','E Egreso']],true,'1');
    $controlador->inputs->cat_sat_metodo_pago_id=select('cat_sat_metodo_pago_id','Método de pago',[['1','PUE Pago en una sola exhibición',' data-cat_sat_metodo_pago_codigo="PUE"'],['2','PPD Pago en parcialidades',' data-cat_sat_metodo_pago_codigo="PPD"']],true,'1');
    $controlador->inputs->cat_sat_forma_pago_id=select('cat_sat_forma_pago_id','Forma de pago',[['1','01 Efectivo',' data-cat_sat_forma_pago_codigo="01"'],['3','03 Transferencia',' data-cat_sat_forma_pago_codigo="03"'],['99','99 Por definir',' data-cat_sat_forma_pago_codigo="99"']],true,'3');
    $controlador->inputs->cat_sat_moneda_id=select('cat_sat_moneda_id','Moneda',[['1','MXN Peso mexicano',' data-cat_sat_moneda_codigo="MXN"'],['2','USD Dólar',' data-cat_sat_moneda_codigo="USD"']],true,'1');
    $controlador->inputs->com_tipo_cambio_id=select('com_tipo_cambio_id','Tipo de cambio',[['81','MXN 1.00']],true,'81');
    $controlador->inputs->cat_sat_uso_cfdi_id=select('cat_sat_uso_cfdi_id','Uso CFDI',[['101','G03 Gastos en general'],['102','S01 Sin efectos fiscales']],true,'101');
    $controlador->inputs->plantillas=select('plantilla','Plantilla opcional',[['-1','Sin plantilla'],['71','Plantilla de prueba']],false,'-1');
    $controlador->inputs->input_select_com_tipo_producto=select('com_tipo_producto_id','Tipo de producto',[['7','Producto de implementación']],true,'7');
    $controlador->inputs->input_select_agente_operador=input('agente_operador_id','51');$controlador->inputs->input_select_agente_asesor=input('agente_asesor_id','52');
    foreach(['serie'=>'A','folio'=>'A-000001','fecha'=>'2026-12-02','exportacion'=>'01','observaciones'=>'']as$key=>$value)$controlador->inputs->$key=input($key,$value,in_array($key,['serie','folio']),$key==='fecha');
    $controlador->row_upd=(object)['com_sucursal_id'=>'21','cat_sat_tipo_de_comprobante_id'=>'1'];$controlador->informacion_global_contexto=['sucursales'=>['22'],'tipos_ingreso'=>['1']];
    echo '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body>';
    include $root.'/views/fc_factura/alta.php';echo '</body></html>';
}
