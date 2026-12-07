<?php
declare(strict_types=1);
$root=$argv[1];$modo=$argv[2]??'alta';
if(!in_array($modo,['alta','modifica','consulta','facturada','anulada','sin_permisos','lista','precision','guardada_antigua','guardada_manual','folios','folios_maliciosos','folios_sin_permiso','lista_sin_folios','pdf','pdf_precision'],true))throw new RuntimeException('Modo ficticio no válido');
require $root.'/orm/_prefactura.php';require $root.'/orm/_prefactura_acceso.php';require $root.'/pruebas/regresion/prefactura/datos.php';
$catalogos=prefactura_catalogos_ficticios();
$catalogos['com_producto'][]=array_replace($catalogos['com_producto'][0],['id'=>2,'codigo'=>'OTRO-QA','descripcion'=>'Segundo producto editable','precio'=>'73.25','unidad'=>'H87 Pieza','clave_sat'=>'02020202','cat_sat_obj_imp_id'=>2]);
$catalogos['fc_factura'][0]+=['descripcion'=>'Factura ficticia compatible','fc_csd_id'=>1,'com_sucursal_id'=>1];
$catalogos['com_sucursal'][0]+=['dp_calle_pertenece_id'=>1,'cat_sat_regimen_fiscal_id'=>1,'domicilio_fiscal'=>'CALLE QA 123 COLONIA FICTICIA','codigo_postal'=>'01000','regimen_fiscal'=>'601 General de Ley Personas Morales'];
$catalogos['fc_factura'][]=['id'=>8,'codigo'=>'QA-ANTIGUA','folio'=>'QA-ANTIGUA','descripcion'=>'Factura antigua misma empresa otro CSD','empresa_id'=>1,'cliente_id'=>1,'fc_csd_id'=>99,'com_sucursal_id'=>1,'uuid_valido'=>true,'uuid'=>'00000000-0000-4000-8000-000000000008'];
$catalogos['com_sucursal'][0]['com_tipo_cliente_id']=3;
$catalogos['com_sucursal'][0]+=array_fill_keys(['cat_sat_metodo_pago_id','cat_sat_forma_pago_id','cat_sat_moneda_id','cat_sat_uso_cfdi_id'],1);
$catalogos['com_sucursal'][0]['domicilio_completo']=1;
$catalogos['cat_sat_moneda'][]=['id'=>2,'codigo'=>'USD','descripcion'=>'Dólar de ejemplo'];
$catalogos['cat_sat_moneda'][]=['id'=>3,'codigo'=>'EUR','descripcion'=>'Euro de ejemplo'];
$catalogos['cat_sat_uso_cfdi'][]=['id'=>2,'codigo'=>'S01','descripcion'=>'Sin efectos fiscales de ejemplo'];
$catalogos['com_tipo_cambio'][0]['fecha']='2026-11-20';
$catalogos['com_tipo_cambio'][]=['id'=>2,'codigo'=>'USD-RECIENTE','descripcion'=>'USD reciente','cat_sat_moneda_id'=>2,'fecha'=>'2026-12-06','monto'=>'19.00'];
$catalogos['com_tipo_cambio'][]=['id'=>3,'codigo'=>'USD-FUTURO','descripcion'=>'USD futuro no proponer','cat_sat_moneda_id'=>2,'fecha'=>'2026-12-10','monto'=>'20.00'];
$catalogos['com_tipo_cambio'][]=['id'=>4,'codigo'=>'USD-ANTERIOR','descripcion'=>'USD anterior elegido manualmente','cat_sat_moneda_id'=>2,'fecha'=>'2026-12-01','monto'=>'18.50'];
$catalogos['com_tipo_cambio'][]=['id'=>5,'codigo'=>'MXN-RECIENTE','descripcion'=>'MXN reciente','cat_sat_moneda_id'=>1,'fecha'=>'2026-12-05','monto'=>'1.00'];
$catalogos['com_tipo_cambio'][]=['id'=>6,'codigo'=>'EUR-FUTURO','descripcion'=>'EUR futuro no proponer','cat_sat_moneda_id'=>3,'fecha'=>'2026-12-20','monto'=>'21.00'];
$catalogos['com_tipo_cambio'][]=['id'=>7,'codigo'=>'USD-RECIENTE-2','descripcion'=>'USD reciente segundo registro','cat_sat_moneda_id'=>2,'fecha'=>'2026-12-06','monto'=>'19.01'];
$catalogos['com_sucursal'][]=array_replace($catalogos['com_sucursal'][0],['id'=>2,'cliente_id'=>2,'codigo'=>'CLIENTE-USD','descripcion'=>'Cliente con pago y moneda USD','cat_sat_metodo_pago_id'=>2,'cat_sat_forma_pago_id'=>2,'cat_sat_moneda_id'=>2,'cat_sat_uso_cfdi_id'=>2]);
$catalogos['com_sucursal'][]=array_replace($catalogos['com_sucursal'][0],['id'=>3,'cliente_id'=>3,'codigo'=>'CLIENTE-SIN-CONFIG','descripcion'=>'Cliente sin configuración','cat_sat_metodo_pago_id'=>null,'cat_sat_forma_pago_id'=>null,'cat_sat_moneda_id'=>null,'cat_sat_uso_cfdi_id'=>null]);
$catalogos['com_sucursal'][]=array_replace($catalogos['com_sucursal'][0],['id'=>4,'cliente_id'=>4,'codigo'=>'CLIENTE-CONFIG-INVALIDA','descripcion'=>'Cliente con referencias no disponibles','cat_sat_metodo_pago_id'=>999,'cat_sat_forma_pago_id'=>999,'cat_sat_moneda_id'=>999,'cat_sat_uso_cfdi_id'=>999]);
$catalogos['com_sucursal'][]=array_replace($catalogos['com_sucursal'][0],['id'=>5,'cliente_id'=>5,'codigo'=>'CLIENTE-EUR','descripcion'=>'Cliente EUR sin tipo previo','cat_sat_moneda_id'=>3]);
$catalogos['precios_cliente']=[['com_producto_id'=>2,'com_cliente_id'=>1,'cat_sat_conf_imps_id'=>1,'precio'=>'75.00']];
$catalogos['precios_tipo_cliente']=[['com_producto_id'=>2,'com_tipo_cliente_id'=>3,'precio'=>'65.00']];
$catalogos['precios_vigentes']=[['com_producto_id'=>2,'com_cliente_id'=>null,'precio'=>'60.00','vigente_desde'=>'2026-12-01','vigente_hasta'=>'2026-12-31'],['com_producto_id'=>2,'com_cliente_id'=>1,'precio'=>'80.00','vigente_desde'=>'2026-12-01','vigente_hasta'=>'2026-12-31']];$catalogos['fecha_precios']='2026-12-07';
foreach($catalogos['com_sucursal']as&$clienteDemo)if((int)$clienteDemo['id']===3)$clienteDemo['domicilio_completo']=0;unset($clienteDemo);
$d=prefactura_entrada_ficticia();
$d['partidas'][0]['descripcion']='<img src=x onerror="window.__pwned=1"> Descripción ficticia';
if(in_array($modo,['precision','pdf_precision'],true)){$d['partidas'][0]['valor_unitario']='0.3333';$d['partidas'][0]['cantidad']='3';}
if($modo==='guardada_antigua'){$catalogos['fc_factura'][]=['id'=>9,'folio'=>'QA-REFERENCIA-ANTERIOR','uuid'=>'00000000-0000-4000-8000-000000000009','uuid_valido'=>true,'empresa_id'=>1,'cliente_id'=>1,'fc_csd_id'=>99,'com_sucursal_id'=>1];$d['relaciones']=[['cat_sat_tipo_relacion_id'=>'1','fc_factura_id'=>'9']];}
if($modo==='guardada_manual'){$d['cabecera']['cat_sat_metodo_pago_id']='2';$d['cabecera']['cat_sat_forma_pago_id']='2';$d['cabecera']['cat_sat_moneda_id']='2';$d['cabecera']['com_tipo_cambio_id']='4';$d['cabecera']['cat_sat_uso_cfdi_id']='2';}
$registro=(new \gamboamartin\facturacion\models\_prefactura())->normalizar($d,$catalogos);
$registro+=['id'=>13,'codigo'=>'PF-FICTICIA','estado'=>'borrador','revision'=>2,'fc_factura_id'=>null,'fecha_alta'=>'2026-12-07 12:00:00'];
if($modo==='alta')$registro=['estado'=>'borrador','revision'=>0,'cabecera'=>['fecha'=>'2026-12-07','exportacion'=>'01'],'partidas'=>[],'correos'=>[],'relaciones'=>[],'totales'=>[]];
if($modo==='anulada')$registro['estado']='anulada';
if($modo==='facturada'){$registro['estado']='facturada';$registro['fc_factura_id']=19;$catalogos['com_producto'][0]['precio']='999.00';$catalogos['com_producto'][0]['descripcion']='CATALOGO CAMBIADO NO USAR';}
if($modo==='guardada_antigua')$catalogos['fc_factura']=array_values(array_filter($catalogos['fc_factura'],static fn(array$r):bool=>$r['id']!==9));
$permisos=array_fill_keys([...\gamboamartin\facturacion\models\_prefactura_acceso::ACCIONES,'configurar_folios'],$modo!=='sin_permisos');
if(in_array($modo,['folios_sin_permiso','lista_sin_folios'],true))$permisos['configurar_folios']=false;
final class ControladorPrefacturaRenderFixture{
 public array $prefactura_config;
 public function url_prefactura(string $accion,?int$id=null,array$extra=[]):string{return 'index.php?'.http_build_query(['seccion'=>'fc_prefactura','accion'=>$accion]+($id?['registro_id'=>$id]:[])+$extra);}
 public function url_factura_vinculada(int$id):string{return 'index.php?'.http_build_query(['seccion'=>'fc_factura','accion'=>'modifica','registro_id'=>$id]);}
}
$controlador=new ControladorPrefacturaRenderFixture();$controlador->prefactura_config=['csrf'=>str_repeat('a',64),'permisos'=>$permisos,'permisos_factura'=>['consulta'=>true,'modifica'=>true,'lista'=>true,'alta_bd'=>true],'registro'=>$registro,'catalogos'=>$catalogos,'resultado'=>['registros'=>[['id'=>13,'codigo'=>'PF-FICTICIA','estado'=>'borrador','emisor_nombre'=>'EMISOR FICTICIO','receptor_nombre'=>'RECEPTOR FICTICIO','receptor_rfc'=>'BBB010101BBB','fecha'=>'2026-12-07','total'=>'116.00']],'total'=>1,'pagina'=>1,'paginas'=>1,'limite'=>20],'filtros'=>[],'factura_q'=>'QA-ANTIGUA','error'=>'','exito'=>''];
$controlador->prefactura_config['folios']=['prefijo'=>'PF-','siguiente'=>1,'revision'=>7];
if($modo==='folios_maliciosos'){
 $controlador->prefactura_config['folios']=['prefijo'=>'"><img src=x onerror="window.__pwned=1">','siguiente'=>'<script>window.__pwned=1</script>','revision'=>7];
 $controlador->prefactura_config['error']='Prefijo inválido <svg onload="window.__pwned=1">';
}
if(in_array($modo,['pdf','pdf_precision'],true)){require $root.'/views/fc_prefactura/pdf.php';exit;}
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0;background:#f8f7fb;font-family:Arial,sans-serif}</style></head><body><?php if(in_array($modo,['guardada_antigua','guardada_manual'],true))$modo='modifica'; if(str_starts_with($modo,'folios'))$modo='configurar_folios'; if($modo==='lista_sin_folios')$modo='lista'; require $root.'/views/fc_prefactura/'.(in_array($modo,['facturada','anulada','sin_permisos','precision'],true)?'consulta':$modo).'.php';?></body></html>
