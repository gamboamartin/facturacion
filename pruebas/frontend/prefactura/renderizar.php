<?php
declare(strict_types=1);
$root=$argv[1];$modo=$argv[2]??'alta';
if(!in_array($modo,['alta','modifica','consulta','facturada','anulada','sin_permisos','lista','precision','guardada_antigua','pdf','pdf_precision'],true))throw new RuntimeException('Modo ficticio no válido');
require $root.'/orm/_prefactura.php';require $root.'/orm/_prefactura_acceso.php';require $root.'/pruebas/regresion/prefactura/datos.php';
$catalogos=prefactura_catalogos_ficticios();
$catalogos['com_producto'][]=array_replace($catalogos['com_producto'][0],['id'=>2,'codigo'=>'OTRO-QA','descripcion'=>'Segundo producto editable','precio'=>'73.25','unidad'=>'H87 Pieza','clave_sat'=>'02020202','cat_sat_obj_imp_id'=>2]);
$catalogos['fc_factura'][0]+=['descripcion'=>'Factura ficticia compatible','fc_csd_id'=>1,'com_sucursal_id'=>1];
$catalogos['com_sucursal'][0]+=['dp_calle_pertenece_id'=>1,'cat_sat_regimen_fiscal_id'=>1,'domicilio_fiscal'=>'CALLE QA 123 COLONIA FICTICIA','codigo_postal'=>'01000','regimen_fiscal'=>'601 General de Ley Personas Morales'];
$catalogos['fc_factura'][]=['id'=>8,'codigo'=>'QA-ANTIGUA','folio'=>'QA-ANTIGUA','descripcion'=>'Factura antigua misma empresa otro CSD','empresa_id'=>1,'cliente_id'=>1,'fc_csd_id'=>99,'com_sucursal_id'=>1,'uuid_valido'=>true,'uuid'=>'00000000-0000-4000-8000-000000000008'];
$catalogos['com_sucursal'][0]['com_tipo_cliente_id']=3;
$catalogos['precios_cliente']=[['com_producto_id'=>2,'com_cliente_id'=>1,'cat_sat_conf_imps_id'=>1,'precio'=>'75.00']];
$catalogos['precios_tipo_cliente']=[['com_producto_id'=>2,'com_tipo_cliente_id'=>3,'precio'=>'65.00']];
$catalogos['precios_vigentes']=[['com_producto_id'=>2,'com_cliente_id'=>null,'precio'=>'60.00','vigente_desde'=>'2026-12-01','vigente_hasta'=>'2026-12-31'],['com_producto_id'=>2,'com_cliente_id'=>1,'precio'=>'80.00','vigente_desde'=>'2026-12-01','vigente_hasta'=>'2026-12-31']];$catalogos['fecha_precios']='2026-12-07';
$d=prefactura_entrada_ficticia();
$d['partidas'][0]['descripcion']='<img src=x onerror="window.__pwned=1"> Descripción ficticia';
if(in_array($modo,['precision','pdf_precision'],true)){$d['partidas'][0]['valor_unitario']='0.3333';$d['partidas'][0]['cantidad']='3';}
if($modo==='guardada_antigua'){$catalogos['fc_factura'][]=['id'=>9,'folio'=>'QA-REFERENCIA-ANTERIOR','uuid'=>'00000000-0000-4000-8000-000000000009','uuid_valido'=>true,'empresa_id'=>1,'cliente_id'=>1,'fc_csd_id'=>99,'com_sucursal_id'=>1];$d['relaciones']=[['cat_sat_tipo_relacion_id'=>'1','fc_factura_id'=>'9']];}
$registro=(new \gamboamartin\facturacion\models\_prefactura())->normalizar($d,$catalogos);
$registro+=['id'=>13,'codigo'=>'PF-FICTICIA','estado'=>'borrador','revision'=>2,'fc_factura_id'=>null,'fecha_alta'=>'2026-12-07 12:00:00'];
if($modo==='alta')$registro=['estado'=>'borrador','revision'=>0,'cabecera'=>['fecha'=>'2026-12-07','exportacion'=>'01'],'partidas'=>[],'correos'=>[],'relaciones'=>[],'totales'=>[]];
if($modo==='anulada')$registro['estado']='anulada';
if($modo==='facturada'){$registro['estado']='facturada';$registro['fc_factura_id']=19;$catalogos['com_producto'][0]['precio']='999.00';$catalogos['com_producto'][0]['descripcion']='CATALOGO CAMBIADO NO USAR';}
if($modo==='guardada_antigua')$catalogos['fc_factura']=array_values(array_filter($catalogos['fc_factura'],static fn(array$r):bool=>$r['id']!==9));
$permisos=array_fill_keys(\gamboamartin\facturacion\models\_prefactura_acceso::ACCIONES,$modo!=='sin_permisos');
final class ControladorPrefacturaRenderFixture{
 public array $prefactura_config;
 public function url_prefactura(string $accion,?int$id=null,array$extra=[]):string{return 'index.php?'.http_build_query(['seccion'=>'fc_prefactura','accion'=>$accion]+($id?['registro_id'=>$id]:[])+$extra);}
 public function url_factura_vinculada(int$id):string{return 'index.php?'.http_build_query(['seccion'=>'fc_factura','accion'=>'modifica','registro_id'=>$id]);}
}
$controlador=new ControladorPrefacturaRenderFixture();$controlador->prefactura_config=['csrf'=>str_repeat('a',64),'permisos'=>$permisos,'permisos_factura'=>['consulta'=>true,'modifica'=>true,'lista'=>true,'alta_bd'=>true],'registro'=>$registro,'catalogos'=>$catalogos,'resultado'=>['registros'=>[['id'=>13,'codigo'=>'PF-FICTICIA','estado'=>'borrador','emisor_nombre'=>'EMISOR FICTICIO','receptor_nombre'=>'RECEPTOR FICTICIO','receptor_rfc'=>'BBB010101BBB','fecha'=>'2026-12-07','total'=>'116.00']],'total'=>1,'pagina'=>1,'paginas'=>1,'limite'=>20],'filtros'=>[],'factura_q'=>'QA-ANTIGUA','error'=>'','exito'=>''];
if(in_array($modo,['pdf','pdf_precision'],true)){require $root.'/views/fc_prefactura/pdf.php';exit;}
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0;background:#f8f7fb;font-family:Arial,sans-serif}</style></head><body><?php if($modo==='guardada_antigua')$modo='modifica'; require $root.'/views/fc_prefactura/'.(in_array($modo,['facturada','anulada','sin_permisos','precision'],true)?'consulta':$modo).'.php';?></body></html>
