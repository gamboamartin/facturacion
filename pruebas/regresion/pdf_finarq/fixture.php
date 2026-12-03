<?php
function facturaFinarqPrueba(string $tabla='fc_factura'): array
{
 $partida=$tabla==='fc_factura'?'fc_partida':'fc_partida_nc';
 $f=[$tabla.'_serie'=>'F',$tabla.'_folio'=>'000042',$tabla.'_fecha'=>'2026-12-02T10:11:12',
  $tabla.'_sub_total_base'=>'200.0000',$tabla.'_sub_total'=>'190.0000',$tabla.'_descuento'=>'999.00',$tabla.'_total_descuento'=>'10.0000',
  $tabla.'_total_traslados'=>'30.40',$tabla.'_total_retenciones'=>'2.00',$tabla.'_total'=>'218.40',
  $tabla.'_exportacion'=>'01',$tabla.'_condiciones_pago'=>'30 días',$tabla.'_observaciones'=>'Prueba ficticia & Unicode: Muñoz <Norte>',
  'org_empresa_razon_social'=>'EMISOR FICTICIO QA','org_empresa_rfc'=>'AAA010101AAA','org_empresa_cp_txt'=>'45010',
  'org_empresa_calle'=>'Calle ficticia','org_empresa_numero_exterior'=>'10','org_empresa_telefono_1'=>'0000000000',
  'com_cliente_razon_social'=>'RECEPTOR FICTICIO QA','com_cliente_rfc'=>'BBB010101BBB','com_sucursal_calle'=>'Av. QA',
  'com_sucursal_numero_exterior'=>'20','com_sucursal_numero_interior'=>'C2','com_sucursal_colonia'=>'Centro',
  'com_sucursal_municipio'=>'Zapopan','com_sucursal_estado'=>'Jalisco','cat_sat_uso_cfdi_codigo'=>'G03','cat_sat_uso_cfdi_descripcion'=>'Gastos en general',
  'cat_sat_forma_pago_codigo'=>'03','cat_sat_forma_pago_descripcion'=>'Transferencia','cat_sat_metodo_pago_codigo'=>'PPD',
  'cat_sat_metodo_pago_descripcion'=>'Parcialidades','cat_sat_moneda_codigo'=>'MXN','cat_sat_moneda_descripcion'=>'Peso mexicano',
  'com_tipo_cambio_monto'=>'1.0000','partidas'=>[[$partida.'_cantidad'=>'2.0000','cat_sat_unidad_codigo'=>'E48',
   'cat_sat_unidad_descripcion'=>'Servicio','com_producto_codigo_sat'=>'80101500',$partida.'_descripcion'=>'Servicio ficticio ñ & <literal>',
   'cat_sat_obj_imp_codigo'=>'02','cat_sat_obj_imp_descripcion'=>'Sí objeto de impuesto',$partida.'_valor_unitario'=>'100.0000',
   $partida.'_sub_total_base'=>'200.0000',$partida.'_sub_total'=>'190.0000',$partida.'_descuento'=>'10.0000']]];
 $d=(object)['folio_fiscal'=>'11111111-2222-4333-8444-555555555555','fecha_timbrado'=>'2026-12-02T10:15:00',
  'no_certificado'=>'00000000000000000001','no_certificado_sat'=>'00000000000000000002','rfc_proveedor'=>'CCC010101CCC',
  'sello_cfdi'=>'SELLO+FICTICIO/QA==','sello_sat'=>'SELLO SAT QA','complento'=>'||CADENA ORIGINAL FICTICIA||'];
 $e=['cat_sat_regimen_fiscal_codigo'=>'601','cat_sat_regimen_fiscal_descripcion'=>'General de Ley'];
 $r=['cat_sat_regimen_fiscal_codigo'=>'612','cat_sat_regimen_fiscal_descripcion'=>'Actividades empresariales'];
 return[$f,$d,[],$e,$r];
}
