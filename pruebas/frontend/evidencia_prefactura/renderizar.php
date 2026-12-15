<?php
declare(strict_types=1);
$root=$argv[1];$modo=$argv[2]??'admin';
if(!in_array($modo,['admin','missing','ready','readonly','summary','legacy','limits','unavailable','returned'],true))throw new RuntimeException('Fixture inválida');
final class EvidenciaFixtureController {
 public array $prefactura_config;
 public function url_prefactura(string $accion,?int $id=null,array $extra=[]):string{return 'index.php?'.http_build_query(['seccion'=>'fc_prefactura','accion'=>$accion]+($id?['registro_id'=>$id]:[])+$extra);}
 public function url_factura_vinculada(int $id):string{return '';}
}
$doc=['id'=>3,'codigo'=>'PF-000003','estado'=>'borrador','revision'=>2,'cabecera'=>['fecha'=>'2026-12-08','observaciones'=>'Ejemplo ficticio'],'snapshot'=>['emisor'=>['nombre'=>'Empresa ejemplo','rfc'=>'AAA010101AAA'],'receptor'=>['nombre'=>'Cliente ejemplo','rfc'=>'BBB010101BBB']],'partidas'=>[['descripcion'=>'Servicio de ejemplo','cantidad'=>'1','valor_unitario'=>'100.00','descuento'=>'0','total'=>'116.00','unidad'=>'Servicio','clave_sat'=>'01010101']],'totales'=>['subtotal'=>'100.00','descuento'=>'0.00','traslados'=>'16.00','retenciones'=>'0.00','total'=>'116.00']];
$files=[['id'=>51,'nombre'=>'Orden de compra.pdf','tamano'=>1536,'mime'=>'application/pdf','usuario_id'=>11,'fecha_alta'=>'2026-12-08 11:00:00','puede_retirar'=>$modo!=='readonly'],['id'=>52,'nombre'=>'Correo <img src=x onerror="window.__pwned=1">.eml','tamano'=>4096,'mime'=>'message/rfc822','usuario_id'=>11,'fecha_alta'=>'2026-12-08 11:01:00','puede_retirar'=>false]];
$evidencia=['minimo'=>2,'instrucciones'=>'Adjunta la orden y el correo de autorización <script>window.__pwned=1</script>','actuales'=>in_array($modo,['ready','readonly','summary','returned'],true)?2:0,'faltantes'=>in_array($modo,['ready','readonly','summary','returned'],true)?0:2,'archivos'=>in_array($modo,['ready','readonly','summary','returned'],true)?$files:[],'puede_adjuntar'=>!in_array($modo,['readonly','summary'],true)];
$etapas=[['codigo'=>'COMERCIAL','nombre'=>'Revisión comercial','dependencias'=>[],'responsables'=>[11],'regla'=>'uno','obligatoria'=>true,'estado'=>'pendiente','decisiones'=>[],'puede_resolver'=>$modo!=='readonly','puede_aprobar'=>$evidencia['faltantes']===0,'evidencia'=>$evidencia],['codigo'=>'DIRECCION','nombre'=>'Autorización final','dependencias'=>['COMERCIAL'],'responsables'=>[12],'regla'=>'todos','obligatoria'=>true,'estado'=>'bloqueada','decisiones'=>[],'puede_resolver'=>false]];
if($modo==='legacy'){unset($etapas[0]['evidencia'],$etapas[0]['puede_aprobar']);}
$proceso=['id'=>1,'codigo'=>'REVISION','version'=>1,'revision'=>1,'activo'=>false,'prioridad'=>10,'config'=>['nombre'=>'Revisión en dos etapas','empresa_id'=>null,'importe_min'=>null,'importe_max'=>null,'modo'=>'informativa','permitir_autovalidacion'=>false,'etapas'=>$etapas]];
$detalle=['solicitud'=>['id'=>8,'prefactura_id'=>3,'tipo_documento'=>'prefactura','estado'=>'en_revision','revision'=>2,'proceso'=>$proceso],'documento'=>$doc,'etapas'=>$etapas,'historial'=>[],'permisos'=>['resolver'=>$modo!=='readonly','exceptuar'=>false]];
$permisos=array_fill_keys(['lista','alta','configurar_folios','procesos_validacion','mis_validaciones','consulta_validacion','enviar_validacion','validar_prefactura','validacion_excepcion'],true);
if($modo==='readonly')$permisos['validar_prefactura']=false;
$controlador=new EvidenciaFixtureController();$controlador->prefactura_config=['csrf'=>str_repeat('a',64),'permisos'=>$permisos,'registro'=>$modo==='summary'?$doc:[],'validacion_admin'=>['procesos'=>[$proceso],'usuarios'=>[['id'=>11,'nombre'=>'Ana Comercial','grupo_id'=>3,'grupo'=>'Ventas','puede_revisar'=>true],['id'=>12,'nombre'=>'José Dirección','grupo_id'=>4,'grupo'=>'Dirección','puede_revisar'=>true],['id'=>13,'nombre'=>'María Finanzas','grupo_id'=>4,'grupo'=>'Finanzas','puede_revisar'=>true]],'empresas'=>[['id'=>1,'nombre'=>'Empresa de laboratorio']],'politica'=>['exigir_prefactura'=>false,'permitir_excepciones'=>false,'revision'=>1]],'validacion_detalle'=>$detalle,'validacion_resumen'=>['habilitado'=>true,'solicitud'=>$detalle]];
if (in_array($modo,['limits','unavailable','returned'],true)) {
    $controlador->prefactura_config['evidencia_carga']=[
        'almacen_disponible'=>$modo!=='unavailable','archivo_bytes'=>2*1048576,
        'lote_bytes'=>8*1048576-65536,'archivos_por_envio'=>4
    ];
}
if ($modo==='returned') {
    $controlador->prefactura_config['evidencia_retorno']='COMERCIAL';
    $controlador->prefactura_config['exito']='Adjunto guardado.';
}
if($modo==='admin')$_GET['registro_id']='1';
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0;background:#f8f7fb;font-family:Arial,sans-serif}</style></head><body><?php
if($modo==='summary'){$pf_titulo='Prefactura de laboratorio';require $root.'/views/fc_prefactura/_inicio.php';require $root.'/views/fc_prefactura/_validacion_resumen.php';echo '</section>';}
else require $root.'/views/fc_prefactura/'.($modo==='admin'?'procesos_validacion':'consulta_validacion').'.php';
?></body></html>
