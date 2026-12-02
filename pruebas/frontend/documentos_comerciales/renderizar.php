<?php
declare(strict_types=1);
namespace config {
    class views { public string $ruta_templates; public function __construct(){$this->ruta_templates=getenv('QA_STUB_TEMPLATES').'/';} }
    class generales { public string $url_base='http://documentos.test/'; }
}
namespace {
    $root=getenv('QA_ROOT');$section=getenv('QA_SECTION');$action=getenv('QA_ACTION');
    if(!in_array($section,['fc_nota_credito','fc_complemento_pago'],true)||!in_array($action,['alta','modifica'],true))throw new \RuntimeException('Caso inválido');
    $disabled=getenv('QA_DISABLED')==='1';$variant=getenv('QA_VARIANT')?:'normal';
    function input(string$key,string$value,bool$readonly=false,bool$required=false,string$id='',bool$disabled=false):string{
        $id=$id?:$key;
        return '<div class="control-group"><label for="'.$id.'">'.htmlspecialchars($key).'</label><input id="'.$id.'" name="'.$key.'" class="form-control" type="'.(in_array($key,['fecha','fecha_pago'])?'date':'text').'" value="'.htmlspecialchars($value,ENT_QUOTES).'"'.($readonly?' readonly':'').($required?' required':'').($disabled?' disabled':'').'></div>';
    }
    function select(string$key,string$label,array$options,string$selected,bool$disabled=false,string$id=''):string{
        $id=$id?:$key;$html='<div class="control-group"><label for="'.$id.'">'.htmlspecialchars($label).'</label><select id="'.$id.'" name="'.$key.'" class="form-control selectpicker" data-live-search="true" required'.($disabled?' disabled':'').'><option value="-1">Selecciona una opción</option>';
        foreach($options as$row)$html.='<option value="'.$row[0].'"'.($row[2]??'').((string)$row[0]===$selected?' selected':'').'>'.htmlspecialchars($row[1]).'</option>';
        return $html.'</select></div>';
    }
    function hidden(string$name,string$value):string{return '<input type="hidden" name="'.$name.'" value="'.htmlspecialchars($value,ENT_QUOTES).'">';}
    $isNC=$section==='fc_nota_credito';$type=$isNC?'E':'P';$prefix=$isNC?'NC':'CP';
    $controlador=new \stdClass();$controlador->seccion=$section;$controlador->accion=$action;$controlador->registro_id=71;$controlador->seccion_titulo=$isNC?'Nota de crédito':'Complemento de pago';
    $controlador->inputs=new \stdClass();$i=$controlador->inputs;
    $i->fc_csd_id=select('fc_csd_id','Empresa emisora',[['31','Empresa QA Serie '.$prefix,' data-fc_csd_serie="'.$prefix.'"'],['32','Otra empresa QA',' data-fc_csd_serie="B"']],'31',$disabled);
    $i->com_sucursal_id=select('com_sucursal_id','Cliente',[['21','Cliente empresarial QA'],['22','PUBLICO EN GENERAL']],'21',$disabled);
    $i->cat_sat_tipo_de_comprobante_id=select('cat_sat_tipo_de_comprobante_id','Tipo de comprobante',[[($isNC?'2':'3'),$type.' '.($isNC?'Egreso':'Pago')]],$isNC?'2':'3',$disabled);
    $i->cat_sat_forma_pago_id=select('cat_sat_forma_pago_id','Forma de pago',[['3','03 Transferencia'],['99','99 Por definir']],'3',$disabled);
    $i->cat_sat_metodo_pago_id=select('cat_sat_metodo_pago_id','Método de pago',[['1','PUE Pago en una sola exhibición'],['2','PPD Parcialidades']],'1',$disabled);
    $i->cat_sat_moneda_id=select('cat_sat_moneda_id','Moneda',[['1','MXN Peso mexicano'],['2','USD Dólar']],'1',$disabled);
    $i->com_tipo_cambio_id=select('com_tipo_cambio_id','Tipo de cambio',[['81','MXN 1.00']],'81',$disabled);
    $i->cat_sat_uso_cfdi_id=select('cat_sat_uso_cfdi_id','Uso CFDI',[[($isNC?'102':'103'),($isNC?'G02 Devoluciones':'CP01 Pagos')]],$isNC?'102':'103',$disabled);
    foreach(['serie'=>$prefix,'folio'=>$prefix.'-000071','exportacion'=>'01','fecha'=>'2026-12-02','observaciones'=>'Dato sintético']as$key=>$value)$i->$key=input($key,$value,in_array($key,['serie','folio']),$key==='fecha','',$disabled);
    $i->registro_id='<input type="hidden" id="registro_id" name="registro_id" value="71">';
    $headerKeys=['fc_csd_id','com_sucursal_id','serie','folio','exportacion','fecha','cat_sat_tipo_de_comprobante_id','cat_sat_forma_pago_id','cat_sat_metodo_pago_id','cat_sat_moneda_id','com_tipo_cambio_id','cat_sat_uso_cfdi_id','observaciones'];
    $controlador->form_data_fc='';foreach($headerKeys as$key)$controlador->form_data_fc.=$i->$key;
    foreach(['subtotal'=>'100.00','descuento'=>'0','impuestos_trasladados'=>'16.00','impuestos_retenidos'=>'0','total'=>'116.00']as$key=>$value){$i->$key=input($key,$value,true);if($isNC)$controlador->form_data_fc.=$i->$key;}
    $controlador->row_upd=(object)['com_sucursal_id'=>21,'fc_csd_id'=>31,'serie'=>$prefix,'folio'=>$prefix.'-000071','total'=>116];$controlador->valores=[];
    $controlador->link_alta_bd='/index.php?seccion='.$section.'&accion=alta_bd&adm_menu_id=44&session_id=QA';$controlador->link_modifica_bd='/index.php?seccion='.$section.'&accion=modifica_bd&registro_id=71&adm_menu_id=44&session_id=QA';
    $controlador->include_inputs_alta=getenv('QA_CUSTOM_INCLUDE')?:$root.'/templates/inputs/'.$section.'/alta.php';
    $controlador->buttons_base='<a class="btn btn-success" title="Descargar PDF" href="index.php?seccion='.$section.'&accion=genera_pdf&registro_id=71&session_id=QA">Descargar PDF</a>';
    if(!$disabled)$controlador->buttons_base.='<a class="btn btn-danger" title="Timbrar" href="index.php?seccion='.$section.'&accion=timbra_xml&registro_id=71&session_id=QA">Timbrar</a>';
    $controlador->buttons_parents_alta=['<a href="index.php?seccion=fc_factura&accion=lista&adm_menu_id=44">Volver a facturas</a>'];
    $controlador->acciones_visibles_permitidas=[];$controlador->registros=['fc_emails'=>[['fc_email_nc_id'=>1,'com_email_cte_descripcion'=>'qa@example.test']]];
    $controlador->link_fc_partida_alta_bd='/index.php?seccion=fc_partida_nc&accion=alta_bd&key_entidad_factura_id=71&session_id=QA&adm_menu_id=44';
    $part=new \stdClass();$metadata=' data-com_producto_descripcion="Servicio QA editable" data-cat_sat_unidad_descripcion="Servicio" data-cat_sat_obj_imp_descripcion="Sí objeto" data-cat_sat_tipo_factor_descripcion="Tasa" data-cat_sat_factor_factor="0.16" data-com_producto_aplica_predial="inactivo" data-cat_sat_conf_imps_id="4"';
    $part->com_producto_id=select('com_producto_id','Producto',[['101','QA Servicio',$metadata],['102','QA Otro',str_replace(['Servicio QA editable','Servicio'],['Otro concepto','Pieza'],$metadata)]],'-1',$disabled);
    foreach(['unidad'=>'','cuenta_predial'=>'','impuesto'=>'','descripcion'=>'','cantidad'=>'1','valor_unitario'=>'25.00','subtotal'=>'25.00','descuento'=>'0','total'=>'25.00']as$key=>$value)$part->$key=input($key,$value,in_array($key,['unidad','impuesto','subtotal','total']),false,'',$disabled);
    $part->cat_sat_conf_imps_id=select('cat_sat_conf_imps_id','Impuestos',[['4','IVA 16%']],'4',$disabled);$i->partidas=$part;
    $controlador->partidas=(object)['registros'=>[['fc_partida_nc_id'=>501,'fc_partida_nc_descripcion'=>'Servicio existente','com_producto_codigo'=>'QA-001','cat_sat_unidad_descripcion'=>'Servicio','cat_sat_obj_imp_descripcion'=>'Sí objeto','fc_partida_nc_cantidad'=>'1','fc_partida_nc_valor_unitario'=>'100.00','fc_partida_nc_sub_total_base'=>'100.00','fc_partida_nc_descuento'=>'0','fc_partida_nc_sub_total'=>'100.00','fc_partida_nc_total_traslados'=>'16.00','fc_partida_nc_total_retenciones'=>'0','fc_partida_nc_total'=>'116.00']]];
    $controlador->total_pagos='150.75';$controlador->tiene_pago=!str_starts_with($variant,'sin_pago');
    $controlador->link_fc_pago_pago_alta_bd='/index.php?seccion=fc_pago_pago&accion=alta_bd&session_id=QA&adm_menu_id=44';$controlador->link_fc_docto_relacionado_alta_bd='/index.php?seccion=fc_docto_relacionado&accion=alta_bd&session_id=QA&adm_menu_id=44';
    $i->fecha_pago=input('fecha_pago','2026-12-02',false,true,'fecha_pago',$disabled);$i->monto=input('monto','150.75',false,true,'cp_monto_pago',$disabled);
    $i->cat_sat_forma_pago_id_full=select('cat_sat_forma_pago_id','Forma del pago',[['3','03 Transferencia']],'3',$disabled,'cat_sat_forma_pago_id_full');
    $i->fc_pago_id=hidden('fc_pago_id','501');$i->seccion_retorno=hidden('seccion_retorno','fc_complemento_pago');$i->id_retorno=hidden('id_retorno','71');
    $invoice=static fn(int$id):array=>['fc_factura_id'=>$id,'fc_factura_folio'=>'A-0000'.$id,'fc_factura_fecha'=>'2026-11-30','fc_factura_uuid'=>'00000000-0000-4000-8000-'.str_pad((string)$id,12,'0',STR_PAD_LEFT),'fc_factura_total'=>'200.00','total_factura_tc'=>'200.00','fc_factura_monto_pagado'=>'74.50','imp_pagado_tc'=>'74.50','fc_factura_saldo'=>'125.50','saldo_factura_tc'=>'125.50'];
    $controlador->fc_facturas=$variant==='vacio'?[]:[$invoice(91),$invoice(92)];
    $related=static fn(int$id):array=>['fc_factura_uuid'=>'00000000-0000-4000-8000-'.str_pad((string)$id,12,'0',STR_PAD_LEFT),'fc_factura_total'=>'200.00','fc_factura_monto_pagado'=>'74.50','fc_factura_saldo'=>'125.50','fc_docto_relacionado_imp_pagado'=>'25.00','elimina_bd'=>'<a href="index.php?seccion=fc_docto_relacionado&accion=elimina_bd&registro_id='.$id.'">Eliminar relación</a>'];
    $payments=[];foreach($variant==='multiple'?[601,602]:[601]as$id)$payments[]=['fc_pago_pago_id'=>$id,'fc_pago_pago_fecha_pago'=>'2026-12-02','cat_sat_forma_pago_codigo'=>'03','cat_sat_moneda_codigo'=>'MXN','com_tipo_cambio_monto'=>'1.00','fc_pago_pago_monto'=>'150.75','fc_doctos_relacionados'=>$variant==='vacio'?[]:[$related($id+100)]];
    $controlador->fc_pagos=str_starts_with($variant,'sin_pago')?[]:[['fc_pago_totales'=>['total_pagos'=>'150.75'],'fc_pago_pagos'=>$payments]];
    $data=(object)['js_view'=>'<script src="js/fc_nota_credito/modifica.js"></script>','js_view_aplica_include'=>false];
    echo '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body>';
    include $root.'/views/'.$section.'/'.$action.'.php';echo '</body></html>';
}
