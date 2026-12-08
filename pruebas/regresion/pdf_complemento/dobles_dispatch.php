<?php
declare(strict_types=1);
namespace config {
    class generales {
        public static string $base = '';
        public static mixed $formato = 'aguaban';
        public static string $proyecto = '';
        public static bool $titulo = false;
        public static string $formatoFactura = '';
        public static string $formatoFacturaExplicito = '';
        public static string $formatoNotaExplicito = '';
        public string $formato_pdf_nota_credito;
        public string $formato_pdf_factura;
        public string $formato_pdf_factura_nota;
        public string $path_base;
        public mixed $formato_pdf_complemento_pago;
        public string $proyecto_custom_pdf;
        public bool $cambios_titulo_pdf;
        public function __construct() {$this->formato_pdf_factura=self::$formatoFacturaExplicito;$this->formato_pdf_nota_credito=self::$formatoNotaExplicito;$this->formato_pdf_factura_nota=self::$formatoFactura;$this->path_base=self::$base;$this->formato_pdf_complemento_pago=self::$formato;$this->proyecto_custom_pdf=self::$proyecto;$this->cambios_titulo_pdf=self::$titulo;}
    }
}
namespace gamboamartin\errores {
    class errores {
        public static bool $error = false;
        public function error(string $mensaje,mixed $data=[]): array {self::$error=true;return ['mensaje'=>$mensaje,'data'=>$data];}
    }
}
namespace gamboamartin\facturacion\models {
    class DiscoEntregaPdf {
        public static bool $fallarPublicacion=false;
        public static int $fallosRetiroTemporal=0;
    }
    function link(string $origen,string $destino):bool {
        return !DiscoEntregaPdf::$fallarPublicacion && \link($origen,$destino);
    }
    function unlink(string $ruta):bool {
        if (str_starts_with(basename($ruta),'.complemento-') && DiscoEntregaPdf::$fallosRetiroTemporal>0) {
            DiscoEntregaPdf::$fallosRetiroTemporal--;return false;
        }
        return \unlink($ruta);
    }
    class _doc {
        public static array $registros=[];
        public static bool $fallarRegistro=false;
        public function __construct(public \PDO $link){}
        public function existe(array $filtro):bool{return false;}
        public function get_factura_documento(...$args):string{return '';}
        public function alta_registro(array $registro):array|\stdClass{
            if(self::$fallarRegistro){return (new \gamboamartin\errores\errores())->error('Fallo simulado de registro');}
            self::$registros[]=$registro;return (object)['registro_obj'=>(object)($registro+['doc_documento_ruta_absoluta'=>\gamboamartin\documento\models\doc_documento::$ultimaRuta])];
        }
    }
    class _transacciones_fc {
        public int $consultas=0;
        public static array $facturasPrueba=[];
        public string $key_filtro_id='fc_complemento_pago.id';
        public string $key_id;
        public function __construct(public \PDO $link,public string $tabla='fc_complemento_pago'){$this->key_id=$tabla.'_id';}
        public function get_data_relaciones(...$args):array{return [];}
        public function get_factura(...$args):array{$this->consultas++;if(isset(self::$facturasPrueba[$this->tabla]))return self::$facturasPrueba[$this->tabla];\gamboamartin\errores\errores::$error=true;return [];}
        public function registro(int $registro_id,bool $retorno_obj):\stdClass{return (object)[$this->tabla.'_folio'=>'000042'];}
    }
    class _partida {public string $tabla='fc_partida';} class _cuenta_predial {} class _relacion {} class _relacionada {} class _data_impuestos {} class _sellado {public string $tabla='fc_cfdi_sellado';public function filtro_and(...$args):\stdClass{return(object)['n_registros'=>0];}} class _uuid_ext {}
    class _logo_pdf {public function para_empresa(...$args):array{return ['ruta'=>''];}public function para_rfc(...$args):?array{return null;}}
    class _datos_pdf_complemento {
        public static function folio(mixed$s,mixed$f):string{$s=trim((string)$s);$f=trim((string)$f);return$s!==''&&!str_starts_with($f,$s.'-')?$s.'-'.$f:$f;}
        public static array $porId=[];
        public function cargar(\PDO $link,int $id,string $raiz):array{return array_replace(['nombre_documento'=>'CP000042','total_comprobante'=>'0','receptor'=>['nombre'=>'RECEPTOR FICTICIO']],self::$porId[$id]??[]);}
    }
}
namespace gamboamartin\facturacion\models\_PDF\aguaban {
    class _complemento_pago {
        public static string $contenido="%PDF-1.4\nCONTENIDO FICTICIO PARA CONTRATO DE ENTREGA\n%%EOF";
        public static int $llamadas=0;
        public function render(array $datos):string{self::$llamadas++;return $datos['contenido_prueba']??self::$contenido;}
    }
    class _factura_and_nota_credito {
        public static int $llamadas=0;
        public function pdf(...$args):string{self::$llamadas++;return \config\generales::$base.'legado.pdf';}
    }
}
namespace gamboamartin\documento\models {
    class doc_documento {
        public static array $archivos=[];
        public static string $ultimaRuta='';
        public static bool $fallarCarga=false;
        public static bool $mismaRuta=false;
        public function __construct(\PDO $link){}
        public function alta_documento(array $registro,array $file):array|\stdClass {
            if(self::$fallarCarga){return (new \gamboamartin\errores\errores())->error('Fallo simulado de carga');}
            self::$archivos[]=['registro'=>$registro,'file'=>$file];
            self::$ultimaRuta=self::$mismaRuta?$file['tmp_name']:\config\generales::$base.'archivos/copia-'.count(self::$archivos).'.pdf';
            if(!self::$mismaRuta){if(!is_dir(dirname(self::$ultimaRuta)))mkdir(dirname(self::$ultimaRuta),0755,true);file_put_contents(self::$ultimaRuta,is_file($file['tmp_name'])?file_get_contents($file['tmp_name']):'%PDF-LEGADO');}
            return (object)['registro_id'=>88];
        }
    }
}

namespace gamboamartin\cat_sat\models { class cat_sat_regimen_fiscal {public function __construct(\PDO$p){}public function registro(...$args):array{return ['cat_sat_regimen_fiscal_codigo'=>'601','cat_sat_regimen_fiscal_descripcion'=>'Regimen QA'];}} }
namespace gamboamartin\facturacion\models\_PDF\finarq { class _documento {public static string $contenido="%PDF-1.4\nFINARQ FICTICIO ENTREGA\n%%EOF";public static array $datos=[];public static array $perfiles=[];public function __construct(?string $plantilla=null,?string $tempDir=null,string $perfil='finarq',?array $logoEmisor=null){self::$perfiles[]=$perfil;}public function render(array$datos):string{self::$datos[]=$datos;return self::$contenido;}} }
