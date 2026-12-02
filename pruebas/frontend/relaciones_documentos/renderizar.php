<?php
declare(strict_types=1);
namespace config {
    class views { public string $ruta_templates; public function __construct(){$this->ruta_templates=getenv('QA_STUB_TEMPLATES').'/';} }
}
namespace {
    #[\AllowDynamicProperties]
    class ControladorFixture {
        public array $calls=[];
        public function tr_relacion(bool$aplica_monto,array$fc_factura,string$key_etapa,string$key_fecha,string$key_folio,string$key_saldo,string$key_total,string$key_uuid):string {
            foreach([$key_etapa,$key_fecha,$key_folio,$key_saldo,$key_total,$key_uuid,'com_cliente_rfc','cat_sat_tipo_de_comprobante_descripcion','seleccion']as$key)if(!array_key_exists($key,$fc_factura))throw new \RuntimeException('Alias de candidato ausente: '.$key);
            $this->calls[]=['uuid'=>$fc_factura[$key_uuid],'monto'=>$aplica_monto,'keys'=>[$key_etapa,$key_fecha,$key_folio,$key_saldo,$key_total,$key_uuid]];
            $monto=$aplica_monto?"<td class='td_monto'>".$fc_factura['input_monto'].'</td>':'';
            return '<tr><td>'.$fc_factura[$key_uuid].'</td><td>'.$fc_factura['com_cliente_rfc'].'</td><td>'.$fc_factura[$key_folio].'</td><td>'.$fc_factura[$key_fecha].'</td><td>'.$fc_factura[$key_total].'</td><td>'.$fc_factura[$key_saldo].'</td><td>'.$fc_factura[$key_etapa].'</td><td>'.$fc_factura['cat_sat_tipo_de_comprobante_descripcion'].'</td>'.$monto."<td class='td_chk'>".$fc_factura['seleccion'].'</td></tr>';
        }
    }
    function input(string$name,string$value,bool$readonly=false,bool$disabled=false):string{return '<div class="control-group"><label for="'.$name.'">'.htmlspecialchars($name).'</label><input class="form-control" id="'.$name.'" name="'.$name.'" value="'.htmlspecialchars($value,ENT_QUOTES).'"'.($readonly?' readonly':'').($disabled?' disabled':'').'></div>';}
    function hidden(string$name,string$value):string{return '<input type="hidden" name="'.$name.'" value="'.htmlspecialchars($value,ENT_QUOTES).'">';}
    function select(string$name,string$value,bool$disabled=false):string{return '<div class="control-group"><label for="'.$name.'">'.htmlspecialchars($name).'</label><select class="form-control selectpicker" id="'.$name.'" name="'.$name.'" data-live-search="true" required'.($disabled?' disabled':'').'><option value="-1">Selecciona una opción</option><option value="4"'.($value==='4'?' selected':'').'>04 Sustitución de CFDI previos</option><option value="1"'.($value==='1'?' selected':'').'>01 Nota de crédito de documentos relacionados</option></select></div>';}
    $root=getenv('QA_ROOT');$section=getenv('QA_SECTION');$action=getenv('QA_ACTION')?:'relaciones';$variant=getenv('QA_VARIANT')?:'normal';$disabled=$variant==='disabled';
    if(!in_array($section,['fc_factura','fc_nota_credito','fc_complemento_pago'],true)||!in_array($action,['relaciones','correo','adjunta'],true))throw new \RuntimeException('Caso inválido');
    $isNC=$section==='fc_nota_credito';$isCP=$section==='fc_complemento_pago';$controlador=new ControladorFixture();$controlador->seccion=$section;$controlador->accion=$action;$controlador->registro_id=71;$controlador->row_upd=(object)[$section.'_folio'=>'QA-000071'];
    $controlador->inputs=new \stdClass();$i=$controlador->inputs;
    $i->fc_csd_id=input('fc_csd_id','31',true,true);$i->com_sucursal_id=input('com_sucursal_id','21',true,true);
    foreach(['serie'=>'QA','folio'=>'QA-000071','impuestos_trasladados'=>'16.00','impuestos_retenidos'=>'0','subtotal'=>'100.00','descuento'=>'0','total'=>'116.00']as$key=>$value)$i->$key=input($key,$value,true,true);
    $i->cat_sat_tipo_relacion_id=select('cat_sat_tipo_relacion_id','4',$disabled);$i->aplica_saldo='<div class="control-group"><label for="aplica_saldo">Aplicar saldo</label><input id="aplica_saldo" type="checkbox"'.($disabled?' disabled':'').'>'.hidden('aplica_saldo','inactivo').'</div>';
    $controlador->inputs_relaciones='';foreach(['fc_csd_id','com_sucursal_id','serie','folio','impuestos_trasladados','impuestos_retenidos','subtotal','descuento','total','cat_sat_tipo_relacion_id']as$key)$controlador->inputs_relaciones.=$i->$key;
    $controlador->inputs_relaciones.=hidden('fixture_contexto_opaco','QA-71');
    $controlador->aplica_monto_relacion=$variant==='monto'||$isNC&&$variant!=='sin_monto';
    $relationSection=$isNC?'fc_relacion_nc':($isCP?'fc_relacion_cp':'fc_relacion');$relatedSection=$isNC?'fc_factura_relacionada_nc':($isCP?'fc_factura_relacionada_cp':'fc_factura_relacionada');
    $controlador->link_fc_relacion_alta_bd='/index.php?seccion='.$relationSection.'&accion=alta_bd&registro_id=71&session_id=QA&adm_menu_id=44';
    $controlador->link_fc_factura_relacionada_alta_bd='/index.php?seccion='.$relatedSection.'&accion=alta_bd&registro_id=71&session_id=QA&adm_menu_id=44';
    $return='<a class="btn btn-info" href="index.php?seccion='.$section.'&accion=modifica&registro_id=71&session_id=QA&adm_menu_id=44">Ir a CFDI</a>';$controlador->button_fc_factura_modifica=$return;
    $controlador->buttons_base='<a class="btn btn-success" href="index.php?seccion='.$section.'&accion=genera_pdf&registro_id=71&session_id=QA" target="_blank" rel="noopener">PDF autorizado</a>';
    $controlador->key_uuid=$section.'_uuid';$controlador->key_folio=$section.'_folio';$controlador->key_fecha=$section.'_fecha';$controlador->key_total=$section.'_total';$controlador->key_etapa=$section.'_etapa';
    $controlador->thead_relacion='<thead><tr><th>UUID</th><th>Cliente</th><th>Folio</th><th>Fecha</th><th>Total</th><th>Saldo</th><th>Etapa</th><th>Tipo</th>'.($controlador->aplica_monto_relacion?'<th>Monto</th>':'').'<th>Seleccionar</th></tr></thead>';
    $candidate=static function(string$prefix,int$id,int$relation)use($disabled):array{
        $uuidId=$id+($prefix==='fc_nota_credito'?100000:($prefix==='fc_uuid'?200000:($prefix==='fc_complemento_pago'?300000:0)));$uuid='00000000-0000-4000-8000-'.str_pad((string)$uuidId,12,'0',STR_PAD_LEFT);$row=['com_cliente_rfc'=>'XAXX010101000','cat_sat_tipo_de_comprobante_descripcion'=>$prefix==='fc_nota_credito'?'Egreso':'Ingreso'];
        foreach(['id'=>$id,'uuid'=>$uuid,'folio'=>strtoupper(str_replace('fc_','',$prefix)).'-QA-'.$id,'fecha'=>'2026-12-02','saldo'=>'125.50','total'=>'200.00','etapa'=>'TIMBRADO']as$key=>$value)$row[$prefix.'_'.$key]=$value;
        $row['seleccion']='<input type="checkbox" class="chk_relacion" data-saldo="125.50" data-total="200.00" name="fc_facturas_id['.$id.']['.$prefix.'_id]" value="'.$relation.'"'.($disabled?' disabled':'').'>';
        $row['input_monto']='<div class="control-group"><input class="inp_monto form-control" name="fc_facturas_id_monto['.$id.'][fc_relacion_id]['.$relation.']" value=""'.($disabled?' readonly':'').'></div>';
        foreach(['etapa','fecha','folio','saldo','total','uuid']as$key)$row['key_'.$key]=$prefix.'_'.$key;
        return $row;
    };
    $linked=static function(string$prefix,int$id):array{
        $row=['com_cliente_rfc'=>'XAXX010101000','cat_sat_tipo_de_comprobante_descripcion'=>$prefix==='fc_nota_credito'?'Egreso':'Ingreso','elimina_bd'=>'<a class="btn btn-danger" href="index.php?seccion=relacion_qa&accion=elimina_bd&registro_id='.$id.'&session_id=QA">Quitar vínculo</a>'];
        foreach(['uuid'=>'00000000-0000-4000-8000-'.str_pad((string)$id,12,'0',STR_PAD_LEFT),'folio'=>'VINCULADO-'.$id,'fecha'=>'2026-11-30','total'=>'300.00','etapa'=>'TIMBRADO']as$key=>$value)$row[$prefix.'_'.$key]=$value;
        return $row;
    };
    $controlador->relaciones=[];
    if($variant!=='sin_relaciones')foreach([501,502]as$relation){
        $row=['fc_relacion_id'=>$relation,'fc_relacion_nc_id'=>$relation,'fc_relacion_cp_id'=>$relation,'cat_sat_tipo_relacion_codigo'=>$relation===501?'04':'01','cat_sat_tipo_relacion_descripcion'=>$relation===501?'Sustitución de CFDI previos':'Nota de crédito de documentos relacionados','elimina_bd'=>'<a class="btn btn-danger" href="index.php?seccion='.$relationSection.'&accion=elimina_bd&registro_id='.$relation.'&session_id=QA">Quitar relación</a>'];
        $row['fc_facturas']=$isCP?[]:[$candidate('fc_factura',$variant==='colision'?7:91,$relation)];if($isNC)$row['fc_facturas'][]=$candidate('fc_nota_credito',$variant==='colision'?7:92,$relation);
        $row['fc_externas']=$isCP?[]:[$candidate('fc_uuid',93,$relation)];
        $row['fc_complementos_pago']=$isCP?[$candidate('fc_complemento_pago',94,$relation)]:[];
        $row['fc_facturas_relacionadas']=[$linked($isNC?'fc_nota_credito':($isCP?'fc_complemento_pago':'fc_factura'),$relation+200)];
        $row['fc_facturas_relacionadas_factura']=$isNC?[$linked('fc_factura',$relation+300)]:[];
        if($variant==='vacio')foreach(['fc_facturas','fc_externas','fc_complementos_pago','fc_facturas_relacionadas','fc_facturas_relacionadas_factura']as$key)$row[$key]=[];
        $controlador->relaciones[]=$row;
    }
    $entityId=$section.'_id';$entityFolio=$section.'_folio';$i->$entityId=input($entityId,'71',true,true);$i->$entityFolio=input($entityFolio,'QA-000071',true,true);
    $i->com_email_cte_descripcion='<div class="control-group"><label for="com_email_cte_descripcion">Correo del destinatario</label><input type="email" class="form-control" id="com_email_cte_descripcion" name="com_email_cte_descripcion" value="" required></div>';
    $i->adjunto='<div class="control-group"><label for="adjunto">Archivo</label><input type="file" id="adjunto" name="adjunto" accept=".pdf,.xml" required></div>';
    $i->hidden_row_id=hidden('row_id','71');$i->hidden_seccion_retorno=hidden('seccion_retorno',$section);$i->hidden_id_retorno=hidden('id_retorno','71');
    $controlador->link_fc_email_alta_bd='/index.php?seccion=fc_email_qa&accion=alta_bd&session_id=QA&adm_menu_id=44';$controlador->link_adjunta_bd='/index.php?seccion='.$section.'&accion=adjunta_bd&registro_id=71&session_id=QA&adm_menu_id=44';
    $controlador->key_email_id=$isNC?'fc_email_nc_id':($isCP?'fc_email_cp_id':'fc_email_id');$controlador->registros=['emails_facturas'=>[]];$controlador->documentos=[];
    if($variant!=='vacio')foreach([701,702]as$id){
        $controlador->registros['emails_facturas'][]=['fc_email_id'=>$id,'fc_email_nc_id'=>$id,'fc_email_cp_id'=>$id,'com_email_cte_descripcion'=>'destinatario-'.$id.'@example.test','elimina_bd'=>'<a href="index.php?seccion=email_qa&accion=elimina_bd&registro_id='.$id.'&session_id=QA">Quitar correo</a>','status'=>'<a href="index.php?seccion=email_qa&accion=status&registro_id='.$id.'&session_id=QA">Activo</a>'];
        $controlador->documentos[]=['id'=>$id,'doc_documento_name_out'=>'soporte-'.$id.'.pdf','del'=>'<a href="index.php?seccion=documento_qa&accion=elimina_bd&registro_id='.$id.'&session_id=QA">Quitar adjunto</a>','descarga'=>'<a href="index.php?seccion=documento_qa&accion=descarga&registro_id='.$id.'&session_id=QA" target="_blank" rel="noopener">Descargar</a>'];
    }
    if($variant==='literal'){foreach($controlador->registros['emails_facturas']as&$email)$email['com_email_cte_descripcion']='Correo <img src=x onerror=window.__inyectado=1> & literal';unset($email);foreach($controlador->documentos as&$documento)$documento['doc_documento_name_out']='Soporte <img src=x onerror=window.__inyectado=1>.pdf';unset($documento);}
    $view=getenv('QA_VIEW_FILE')?:$root.'/views/'.$section.'/'.$action.'.php';
    echo '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body>';
    include $view;
    echo '<script type="application/json" id="qa-candidate-calls">'.json_encode($controlador->calls,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT).'</script></body></html>';
}
