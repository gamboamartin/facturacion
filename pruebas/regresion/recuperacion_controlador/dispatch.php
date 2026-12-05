<?php
declare(strict_types=1);
namespace gamboamartin\facturacion\controllers {
    class _base_system_fc {
        public \PDO $link;
        public int $registro_id=42;
        public function timbra_xml(bool $header,bool $ws=false):array|\stdClass {throw new \RuntimeException('TIMBRADO_PROHIBIDO');}
    }
}
namespace {
    require __DIR__.'/soporte.php';
    require $argv[1].'/controllers/controlador_fc_factura.php';
    $r=new ReflectionClass(\gamboamartin\facturacion\controllers\controlador_fc_factura::class);
    $ctl=$r->newInstanceWithoutConstructor();$ctl->link=new RecuperacionAclPDO();
    $_SESSION=['usuario_id'=>8,'fc_recuperacion_csrf'=>str_repeat('c',64)];$_GET=[];$_POST=['csrf'=>str_repeat('c',64)];$_SERVER['REQUEST_METHOD']='POST';
    switch ($argv[2]) {
        case 'get':$_GET['recuperacion_operacion']='reinicializar';$_SERVER['REQUEST_METHOD']='GET';break;
        case 'post_array':$_POST['recuperacion_operacion']=[];break;
        case 'post_null':$_POST['recuperacion_operacion']=null;break;
        default:$_POST['recuperacion_operacion']='timbrar';
    }
    $ctl->timbra_xml(false,false);throw new RuntimeException('TIMBRADO_PROHIBIDO');
}
