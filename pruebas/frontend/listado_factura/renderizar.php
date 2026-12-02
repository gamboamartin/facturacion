<?php
declare(strict_types=1);
namespace config {
    class views {
        public string $ruta_templates;
        public function __construct(){$this->ruta_templates=getenv('QA_STUB_TEMPLATES').'/';}
        public function template_path(string $path):string{return getenv('QA_ROOT').'/templates/'.$path;}
    }
}
namespace gamboamartin\facturacion\models {
    class fc_factura {
        public function __construct(mixed $link){}
        public function obtener_indicadores_listado():array{return ['facturas'=>17,'importe'=>1234.50,'clientes'=>9,'ultima'=>'A-000017'];}
    }
}
namespace {
    $root=getenv('QA_ROOT');if(!$root||!is_file($root.'/views/fc_factura/lista.php'))throw new \RuntimeException('QA_ROOT inválido');
    $controlador=new \stdClass();$controlador->seccion_titulo='Facturas QA';$controlador->link=new \stdClass();
    $controlador->link_exportar_xls='/index.php?seccion=fc_factura&accion=exportar_xls&session_id=QA&adm_menu_id=44';
    $controlador->acciones_visibles_permitidas=[(object)['boton'=>'<a class="btn btn-success" href="index.php?seccion=fc_factura&amp;accion=alta&amp;session_id=QA&amp;adm_menu_id=44">Nueva factura</a>']];
    if(getenv('QA_LIMITED')!=='1')$controlador->acciones_visibles_permitidas[]=(object)['boton'=>'<a class="btn btn-warning" href="index.php?seccion=fc_factura&amp;accion=timbrado_masivo&amp;session_id=QA&amp;adm_menu_id=44">Timbrado masivo</a>'];
    echo '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body>';
    include $root.'/views/fc_factura/lista.php';echo '</body></html>';
}
