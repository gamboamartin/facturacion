<?php
declare(strict_types=1);
$root=$argv[1];$modo=$argv[2]??'admin';
if(!in_array($modo,['admin','review','inbox','readonly','summary'],true))throw new RuntimeException('Fixture inválida');
final class ValidacionFixtureController {
 public array $prefactura_config;
 public function url_prefactura(string $accion,?int $id=null,array $extra=[]):string{return 'index.php?'.http_build_query(['seccion'=>'fc_prefactura','accion'=>$accion]+($id?['registro_id'=>$id]:[])+$extra);}
 public function url_factura_vinculada(int $id):string{return '';}
}
$xss=getenv('PV_MANUAL')==='1'?'':'<img src=x onerror="window.__pwned=1">';
$doc=['id'=>3,'codigo'=>'PF-000003','estado'=>'borrador','revision'=>2,'cabecera'=>['fecha'=>'2026-12-07','observaciones'=>'Operación de laboratorio '.$xss],'snapshot'=>['emisor'=>['nombre'=>'Empresa de laboratorio','rfc'=>'AAA010101AAA'],'receptor'=>['nombre'=>'Cliente ficticio '.$xss,'rfc'=>'BBB010101BBB'],'com_sucursal'=>['domicilio_fiscal'=>'Calle Ejemplo 123','codigo_postal'=>'01000','regimen_fiscal'=>'601 General de Ley']],'identidad_validada'=>['RFC'=>'BBB010101BBB','CP'=>'01000'],'partidas'=>[['descripcion'=>'Servicio de ejemplo '.$xss,'cantidad'=>'3.000000','valor_unitario'=>'0.333300','descuento'=>'0.00','total'=>'1.16','unidad'=>'Servicio','clave_sat'=>'01010101']],'totales'=>['subtotal'=>'1.00','descuento'=>'0.00','traslados'=>'0.16','retenciones'=>'0.00','total'=>'1.16']];
$etapas=[['codigo'=>'COMERCIAL','nombre'=>'Revisión comercial','dependencias'=>[],'responsables'=>[11],'regla'=>'uno','obligatoria'=>true,'estado'=>'pendiente','decisiones'=>[],'puede_resolver'=>true],['codigo'=>'DIRECCION','nombre'=>'Autorización de dirección','dependencias'=>['COMERCIAL'],'responsables'=>[12],'regla'=>'todos','obligatoria'=>true,'estado'=>'bloqueada','decisiones'=>[],'puede_resolver'=>false]];
$proceso=['id'=>1,'codigo'=>'REVISION','version'=>1,'revision'=>1,'activo'=>false,'prioridad'=>10,'config'=>['nombre'=>'Revisión en dos etapas','empresa_id'=>null,'importe_min'=>null,'importe_max'=>null,'modo'=>'informativa','permitir_autovalidacion'=>false,'etapas'=>$etapas]];
$detalle=['solicitud'=>['id'=>8,'prefactura_id'=>3,'tipo_documento'=>'prefactura','estado'=>'pendiente','revision'=>2,'proceso'=>$proceso],'documento'=>$doc,'etapas'=>$etapas,'historial'=>[['tipo'=>'solicitud_creada','usuario_id'=>10,'fecha'=>'2026-12-07 12:00:00','datos'=>['observaciones'=>'Revisar caso '.$xss]]],'permisos'=>['resolver'=>$modo!=='readonly','exceptuar'=>false]];
$permisos=array_fill_keys(['lista','alta','configurar_folios','procesos_validacion','mis_validaciones','consulta_validacion','enviar_validacion','validar_prefactura','validacion_excepcion'],true);
if(in_array($modo,['review','readonly','inbox'],true))foreach(['lista','alta','configurar_folios','procesos_validacion','enviar_validacion','validacion_excepcion']as$a)$permisos[$a]=false;
$controlador=new ValidacionFixtureController();$controlador->prefactura_config=['csrf'=>str_repeat('a',64),'permisos'=>$permisos,'registro'=>$modo==='summary'?$doc:[],'validacion_admin'=>['procesos'=>[$proceso],'usuarios'=>[['id'=>11,'nombre'=>'Revisor comercial ficticio','grupo_id'=>3,'grupo'=>'Perfil comercial','puede_revisar'=>true],['id'=>12,'nombre'=>'Dirección ficticia','grupo_id'=>4,'grupo'=>'Perfil dirección','puede_revisar'=>false]],'empresas'=>[['id'=>1,'nombre'=>'Empresa de laboratorio']],'politica'=>['exigir_prefactura'=>false,'permitir_excepciones'=>false,'revision'=>1]],'validacion_detalle'=>$detalle,'validacion_bandeja'=>['registros'=>[$detalle],'total'=>1],'validacion_resumen'=>['habilitado'=>true,'solicitud'=>$detalle]];
if($modo==='admin')$_GET['registro_id']='1';
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0;background:#f8f7fb;font-family:Arial,sans-serif}</style></head><body><?php
if($modo==='summary'){$pf_titulo='Prefactura de laboratorio';require $root.'/views/fc_prefactura/_inicio.php';require $root.'/views/fc_prefactura/_validacion_resumen.php';echo '</section>';}
else require $root.'/views/fc_prefactura/'.(['admin'=>'procesos_validacion','review'=>'consulta_validacion','readonly'=>'consulta_validacion','inbox'=>'mis_validaciones'][$modo]).'.php';
?></body></html>
