<?php
declare(strict_types=1);
namespace config { class views {public string $ruta_templates;public function __construct(){$this->ruta_templates=getenv('QA_STUB').'/';}} }
namespace {
$variant=getenv('QA_VARIANT')?:'normal';
$controlador=new \stdClass();$controlador->precio_contexto=['producto'=>['id'=>71,'codigo'=>'QA-71','descripcion'=>"Producto <img src=x onerror=alert(1)> ficticio",'precio_base'=>'100.00'],'clientes'=>[['id'=>21,'razon_social'=>"Cliente O'QA <seguro>",'rfc'=>'XAXX010101000'],['id'=>22,'razon_social'=>'Otra persona','rfc'=>'XEXX010101000']],'historial'=>[]];
foreach(['vigente','programado','vencido','inactivo']as$i=>$estado)$controlador->precio_contexto['historial'][]=['id'=>$i+1,'ambito'=>$i%2?'cliente':'global','cliente_nombre'=>"Cliente <img src=x>",'precio'=>'125.50','vigente_desde'=>'2026-12-01','vigente_hasta'=>$i%2?'2026-12-31':null,'status'=>'activo','estado'=>$estado];
if($variant==='desactivar')foreach($controlador->precio_contexto['historial']as&$fila)if(in_array($fila['estado'],['vigente','programado'],true))$fila['url_desactivar']='index.php?seccion=com_producto&accion=desactivar_precio_bd&registro_id=71&precio_id='.$fila['id'].'&session_id=QA';
unset($fila);
$controlador->puede_desactivar_precio=$variant==='desactivar';
if($variant==='vacio')$controlador->precio_contexto['historial']=[];
$controlador->precio_formulario=['ambito'=>'global','com_cliente_id'=>'','precio'=>'','vigente_desde'=>'2026-12-02','vigente_hasta'=>''];
if($variant==='recuperado')$controlador->precio_formulario=['ambito'=>'cliente','com_cliente_id'=>'21','precio'=>'27.35','vigente_desde'=>'2027-01-02','vigente_hasta'=>'2027-01-03'];
$controlador->precio_error=$variant==='recuperado'?'Error ficticio <img src=x onerror=alert(1)>':'';
$controlador->puede_aplicar_precio=$variant!=='consulta';$controlador->precio_csrf_token='QA-CSRF-71';
$controlador->link_aplicar_precio_bd='index.php?seccion=com_producto&accion=aplicar_precio_bd&registro_id=71&session_id=QA&adm_menu_id=45';
$controlador->button_volver_producto='<a class="btn btn-info" href="index.php?seccion=com_producto&accion=modifica&registro_id=71&session_id=QA">Volver al producto</a>';
echo '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body>';
include getenv('QA_ROOT').'/views/com_producto/aplicar_precio.php';echo '</body></html>';
}
