<?php
declare(strict_types=1);
$root=$argv[1];$modo=$argv[2]??'factura';$_SERVER['HTTP_HOST']='evidencia.test';
$files=[
 ['id'=>1,'nombre'=>'Orden de compra.pdf','tamano'=>1500,'mime'=>'application/pdf','fecha_alta'=>'2026-12-09 10:00','etapa'=>'COMERCIAL','origen'=>'prefactura','solicitud_id'=>8,'url_descarga'=>'index.php?archivo=pdf&descargar=1','url_vista'=>'index.php?archivo=pdf&vista_previa=1'],
 ['id'=>2,'nombre'=>'Foto del servicio.png','tamano'=>4100,'mime'=>'image/png','fecha_alta'=>'2026-12-09 11:00','etapa'=>'COBRO','origen'=>'factura','solicitud_id'=>9,'url_descarga'=>'index.php?archivo=foto&descargar=1','url_vista'=>'index.php?archivo=foto&vista_previa=1'],
 ['id'=>3,'nombre'=>'Correo <img src=x onerror="window.__pwned=1">.eml','tamano'=>800,'mime'=>'message/rfc822','fecha_alta'=>'2026-12-09 11:30','etapa'=>'COBRO','origen'=>'factura','solicitud_id'=>9,'url_descarga'=>'index.php?archivo=correo&descargar=1','url_vista'=>''],
 ['id'=>4,'nombre'=>'Datos de autorización.xlsx','tamano'=>2800,'mime'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','origen'=>'factura','etapa'=>'COBRO','solicitud_id'=>9,'url_descarga'=>'index.php?archivo=excel&descargar=1','url_vista'=>''],
 ['id'=>5,'nombre'=>'Vista previa no disponible.pdf','tamano'=>80,'mime'=>'application/pdf','origen'=>'factura','etapa'=>'COBRO','solicitud_id'=>9,'url_descarga'=>'index.php?archivo=error&descargar=1','url_vista'=>'index.php?archivo=error&vista_previa=1'],
 ['id'=>6,'nombre'=>'Enlace externo bloqueado.pdf','tamano'=>100,'mime'=>'application/pdf','origen'=>'prefactura','url_descarga'=>'https://tercero.example.test/documento','url_vista'=>'https://tercero.example.test/documento']
];
$config=['habilitado'=>true,'estado'=>'cambiada','mensaje'=>'Cambió el importe. Solicita otra revisión antes de timbrar.','revision_prefactura'=>3,'revision_configuracion'=>1,'factura_id'=>11,'prefactura_id'=>5,'solicitud'=>['id'=>9,'estado'=>'invalidada'],'evidencias'=>$files,'enlaces'=>['revisar'=>'index.php?accion=consulta_validacion&registro_id=9','solicitar'=>'index.php?accion=revision_factura&registro_id=5','expediente'=>'index.php?accion=consulta_validacion&registro_id=9','configurar'=>'index.php?accion=procesos_validacion'],'csrf'=>'ficticio-csrf','puede_solicitar'=>true,'puede_configurar'=>true,'puede_adenda'=>true,'cambios'=>['Total de la factura','Forma de pago'],'politica_origen'=>'adenda'];
if($modo==='pending'){$config['estado']='en_revision';$config['puede_solicitar']=false;$config['puede_adenda']=false;}
if($modo==='approved'){$config['estado']='aprobada';$config['puede_solicitar']=false;$config['puede_adenda']=false;}
if($modo==='informative'){
 $config['estado']='sin_revision';$config['mensaje']='Puedes solicitar una revisión informativa.';
 $config['orientacion']=['mensaje'=>'Revisión informativa','detalle'=>'El estado de esta revisión no añade un bloqueo por sí solo. Los requisitos de emisión se comprueban al timbrar. <img src=x onerror="window.__pwned=1">'];
}
if($modo==='noaccess'){$config['puede_solicitar']=false;$config['puede_configurar']=false;$config['puede_adenda']=false;$config['puede_ver_evidencias']=false;$config['enlaces']=[];}
if($modo==='readonly'){$config['puede_solicitar']=false;$config['puede_configurar']=false;$config['puede_adenda']=false;}
if($modo==='reserved'){$config['puede_ver_evidencias']=false;}
if($modo==='empty'){$config['evidencias']=[];$config['estado']='sin_revision';}
if($modo==='disabled'){$config['habilitado']=false;}
if($modo==='outdated'){
 $controlador=new class{public array $prefactura_config;public function url_prefactura(string $a,?int $id=null,array $extra=[]):string{return 'index.php?'.http_build_query(['seccion'=>'fc_prefactura','accion'=>$a]+($id?['registro_id'=>$id]:[])+$extra);}public function url_factura_vinculada(int $id):string{return '';}};
 $stage=['codigo'=>'COBRO','nombre'=>'Revisión del cobro','regla'=>'uno','responsables'=>[2],'dependencias'=>[],'obligatoria'=>true,'estado'=>'pendiente','decisiones'=>[],'puede_resolver'=>true,'puede_aprobar'=>true,'evidencia'=>['minimo'=>0,'archivos'=>[],'actuales'=>0,'faltantes'=>0,'puede_adjuntar'=>false]];
 $controlador->prefactura_config=['csrf'=>'ficticio','permisos'=>['validar_prefactura'=>true],'factura_revision_estado'=>['requiere_revision'=>true,'cambio_cobro'=>true,'mensaje'=>'Cambió la forma de pago de la factura actual.'],'validacion_detalle'=>['solicitud'=>['id'=>9,'prefactura_id'=>5,'tipo_documento'=>'factura','estado'=>'en_revision','revision'=>1,'proceso'=>['config'=>['modo'=>'bloquear_timbrado','etapas'=>[$stage]]]],'documento'=>[],'etapas'=>[$stage],'historial'=>[],'permisos'=>['resolver'=>true]]];
 echo '<!doctype html><html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body>';require $root.'/views/fc_prefactura/consulta_validacion.php';echo '</body></html>';exit;
}
$controlador=new class($config){public function __construct(private array $config){} public function configuracion_revision_factura():array{return $this->config;}};
?><!doctype html><html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Revisión de factura — prueba</title><style>body{margin:0;padding:28px;background:#f8f7fb;font-family:Arial,sans-serif;color:#2a2140}main{max-width:1180px;margin:auto}h1{font-size:26px}@media(max-width:600px){body{padding:12px}}</style></head><body><main><h1>Factura A-000123</h1><form id="fc-header-form"><label>Observaciones <input name="observaciones" value="Captura ficticia"></label><label>Forma de pago <select name="cat_sat_forma_pago_id"><option value="1">Efectivo</option><option value="2">Transferencia</option></select></label></form><?php require $root.'/templates/fc_factura/revision_documental.php'; ?></main></body></html>
