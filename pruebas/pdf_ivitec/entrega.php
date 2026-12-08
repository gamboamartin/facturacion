<?php
declare(strict_types=1);
namespace gamboamartin\facturacion\models\_PDF\ivitec {
    // La entrega usa su renderizador real y simula únicamente la maquetación.
    class _documento {
        public const CONTENIDO="%PDF-1.4\nIVITEC ENTREGA SINTETICA\n%%EOF";
        public function render(array $datos):string{return self::CONTENIDO;}
    }
}
namespace {
    $raiz=dirname(__DIR__,2);
    require $raiz.'/pruebas/regresion/pdf_complemento/dobles_dispatch.php';
    require $raiz.'/orm/_formato_pdf_complemento.php';
    require $raiz.'/orm/_formato_pdf_comprobante.php';
    require $raiz.'/orm/_datos_pdf_finarq.php';
    require $raiz.'/pruebas/regresion/pdf_finarq/fixture.php';
    require $raiz.'/orm/_pdf.php';
    require $raiz.'/controllers/_doctos.php';
    use config\generales;
    use gamboamartin\errores\errores;
    use gamboamartin\facturacion\models\_doc;
    use gamboamartin\facturacion\models\_transacciones_fc;
    use gamboamartin\facturacion\models\_PDF\ivitec\_documento;
    use gamboamartin\documento\models\doc_documento;
    $results=[];$base=sys_get_temp_dir().'/qa-ivitec-entrega-'.bin2hex(random_bytes(8)).'/';mkdir($base,0700);
    $pdo=new class extends PDO{public function __construct(){}};
    $require=static function(bool $condition,string $message):void{if(!$condition)throw new RuntimeException($message);};
    try {
        foreach (['fc_factura','fc_nota_credito','fc_complemento_pago'] as $tabla) {
            foreach (['descarga','copia','error_carga','error_registro','misma_ruta'] as $modo) {
                errores::$error=false;_doc::$registros=[];doc_documento::$archivos=[];
                _doc::$fallarRegistro=$modo==='error_registro';doc_documento::$fallarCarga=$modo==='error_carga';
                doc_documento::$mismaRuta=$modo==='misma_ruta';doc_documento::$ultimaRuta='';
                generales::$base=$base;generales::$formato='ivitec';generales::$proyecto='';
                generales::$formatoFactura='';generales::$formatoFacturaExplicito='ivitec';generales::$formatoNotaExplicito='ivitec';
                if ($tabla!=='fc_complemento_pago') {
                    [$f]=facturaFinarqPrueba($tabla);$f[$tabla.'_id']=1;$f['org_empresa_id']=1;$f['org_empresa_dp_cp_id']=0;
                    $f['org_empresa_cat_sat_regimen_fiscal_id']=1;$f['com_cliente_cat_sat_regimen_fiscal_id']=1;$f['com_sucursal_cp']='45010';
                    _transacciones_fc::$facturasPrueba[$tabla]=$f;
                }
                $n='gamboamartin\\facturacion\\models\\';$partida=new ($n.'_partida')();
                $partida->tabla=match($tabla){'fc_factura'=>'fc_partida','fc_nota_credito'=>'fc_partida_nc',default=>'fc_partida_cp'};
                $a=['descarga'=>$modo==='descarga','guarda'=>true,'modelo_documento'=>new _doc($pdo),
                    'modelo_entidad'=>new _transacciones_fc($pdo,$tabla),'modelo_partida'=>$partida,
                    'modelo_predial'=>new ($n.'_cuenta_predial')(),'modelo_relacion'=>new ($n.'_relacion')(),
                    'modelo_relacionada'=>new ($n.'_relacionada')(),'modelo_retencion'=>new ($n.'_data_impuestos')(),
                    'modelo_sello'=>new ($n.'_sellado')(),'modelo_traslado'=>new ($n.'_data_impuestos')(),
                    'modelo_uuid_ext'=>new ($n.'_uuid_ext')(),'row_entidad_id'=>1];
                ob_start();try{$r=(new \gamboamartin\facturacion\controllers\_doctos())->pdf(...$a);$bytes=ob_get_contents();}finally{ob_end_clean();}
                $files=glob($base.'archivos/*') ?: [];
                if($modo==='descarga') {
                    $require($bytes===_documento::CONTENIDO,'Descarga no contiene bytes IVITEC');
                    $require($files===[] && _doc::$registros===[],'Descarga generó archivo persistente');
                } elseif($modo==='error_carga') {
                    $require(errores::$error && $files===[],'Carga fallida dejó intermedio');
                } else {
                    $require(errores::$error===($modo==='error_registro'),'Estado de error inesperado');
                    $require(count($files)===1,'No conserva exactamente una copia');
                    $require(file_get_contents($files[0])===_documento::CONTENIDO,'Bytes de copia modificados');
                    $file=doc_documento::$archivos[0]['file'];
                    $require(is_file($file['tmp_name'])===($modo==='misma_ruta'),'Intermedio huérfano o copia retirada');
                    if($modo==='misma_ruta')$require($r->registro_obj->doc_documento_ruta_absoluta===$file['tmp_name'],'Ruta idéntica no preservada');
                }
                $results[]=['caso'=>'entrega_'.$tabla.'_'.$modo];
                foreach($files as $file)unlink($file);
            }
        }
        echo json_encode(['estado'=>'PASS_ENTREGA_IVITEC','casos'=>$results],JSON_UNESCAPED_UNICODE)."\n";
    } finally {
        foreach(glob($base.'archivos/*') ?: [] as $file)unlink($file);
        if(is_dir($base.'archivos'))rmdir($base.'archivos');rmdir($base);
    }
}
