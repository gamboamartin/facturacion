<?php
declare(strict_types=1);

namespace base\orm {
    #[\AllowDynamicProperties]
    class modelo {
        public string $tabla='';public string $key_id='';public string $key_filtro_id='';public int $registro_id=1;
        public \PDO $link;public \gamboamartin\errores\errores $error;
        public function registro(int $registro_id,array $hijo=[]):array {
            return ['partidas'=>[],'fc_csd_id'=>1,$this->tabla.'_total_descuento'=>0,
                $this->tabla.'_sub_total_base'=>1,$this->tabla.'_sub_total'=>1,$this->tabla.'_total'=>1];
        }
    }
}
namespace config {
    class generales {public static string $base='';public string $path_base;public function __construct(){$this->path_base=self::$base;}}
    class pac {public string $tipo='xml';public string $pac_prov='NO_TRANSPORTE';public bool $base_64_qr=false;}
}
namespace gamboamartin\errores {
    class errores {
        public static bool $error=false;
        public function error(string $mensaje,mixed $data=[],mixed ...$opciones):array {
            self::$error=true;return ['error'=>true,'mensaje'=>$mensaje,'data'=>$data];
        }
    }
}
namespace gamboamartin\xml_cfdi_4 {
    class cfdis {
        public static string $contenido='<Comprobante>XML FICTICIO</Comprobante>';
        public function ingreso(mixed ...$datos):string{return self::$contenido;}
        public function ingreso_json(mixed ...$datos):string{return self::$contenido;}
    }
    class timbra {
        public static int $llamadas=0;
        public function timbra(mixed ...$datos):never {self::$llamadas++;throw new \RuntimeException('PAC PROHIBIDO EN PRUEBAS');}
    }
}
namespace gamboamartin\documento\models {
    class doc_extension_permitido {
        public function __construct(\PDO $link){}
        public function existe(array $filtro):bool{return true;}
        public function filtro_and(array $filtro,int $limit):\stdClass{return(object)['registros'=>[['doc_tipo_documento_id'=>7]]];}
    }
    class doc_documento {
        public static string $ruta='';public static string $modo='exito';public static array $recibidos=[];
        public static int $altas=0;public static int $modificaciones=0;public static int $lecturas=0;
        public function __construct(\PDO $link){}
        public function alta_documento(array $registro,array $file):\stdClass {
            self::$altas++;self::$recibidos[]=$file;copy($file['tmp_name'],self::$ruta);
            return(object)['registro_id'=>17,'registro'=>['doc_documento_ruta_absoluta'=>self::$ruta]];
        }
        public function modifica_bd(array $registro,int $id):array|\stdClass {
            self::$modificaciones++;self::$recibidos[]=$_FILES;
            // La dependencia consume una carga anidada si existe. Nunca debe verla en esta actualización interna.
            $archivo=$_FILES['documento']??$_FILES;
            $_FILES=['mutacion_del_modelo'=>true];
            if(self::$modo==='throw')throw new \RuntimeException('EXCEPCION_FICTICIA_DOCUMENTO');
            if(self::$modo==='error')return(new \gamboamartin\errores\errores())->error('ERROR_FICTICIO_DOCUMENTO');
            copy($archivo['tmp_name'],self::$ruta);
            return(object)['registro_id'=>$id];
        }
        public function registro(int $registro_id):array {self::$lecturas++;return['doc_documento_ruta_absoluta'=>self::$ruta];}
    }
}
namespace gamboamartin\facturacion\models {
    class _doc {
        public bool $existe_documento=true;public array $filtros=[];public int $consultas=0;public int $altas=0;
        public function existe(array $filtro):bool{$this->filtros[]=$filtro;$this->consultas++;return$this->existe_documento;}
        public function filtro_and(array $filtro):\stdClass{$this->filtros[]=$filtro;$this->consultas++;return(object)['n_registros'=>1,'registros'=>[['doc_documento_id'=>17]]];}
        public function alta_registro(array $registro):\stdClass{$this->altas++;$this->existe_documento=true;return(object)['registro_id'=>19];}
    }
    class _etapa {public array $etapas=[];public function filtro_and(array $filtro):\stdClass{return(object)['registros'=>$this->etapas];}}
    class _partida {public string $tabla='partida_ficticia';} class _cuenta_predial {} class _relacionada {}
    class _relacion {public function get_relaciones(mixed ...$datos):array{return[];}}
    class _data_impuestos {} class _uuid_ext {}
    class _sellado {
        public function existe(array $filtro):bool{return false;}
        public function get_modelo_entidad():\stdClass{return(object)['key_id'=>'fc_factura_id'];}
    }
    class _informacion_global {public function resolver(mixed ...$datos):array{return[];}}
    class EscrituraFicticia {public static string $modo='real';public static int $llamadas=0;public static int $flags=0;}
    function file_put_contents(string $filename,mixed $data,int $flags=0,mixed $context=null):int|false {
        EscrituraFicticia::$llamadas++;EscrituraFicticia::$flags=$flags;
        if(EscrituraFicticia::$modo==='false')return false;
        if(EscrituraFicticia::$modo==='throw')throw new \RuntimeException('ESCRITURA_FICTICIA');
        if(EscrituraFicticia::$modo==='corta')return \file_put_contents($filename,substr($data,0,-1),$flags);
        return \file_put_contents($filename,$data,$flags);
    }
}
namespace Pruebas\XmlReintento {
    require_once RAIZ_REPOSITORIO_PRUEBAS.'/orm/_transacciones_fc.php';
    class Conexion extends \PDO {public function __construct(){}}
    class Modelo extends \gamboamartin\facturacion\models\_transacciones_fc {
        public function __construct(string $tabla='fc_factura') {
            $this->tabla=$tabla;$this->key_id=$tabla.'_id';$this->key_filtro_id=$tabla.'.id';$this->registro_id=1;
            $this->error=new \gamboamartin\errores\errores();$this->link=new Conexion();
        }
        protected function data_factura(array $row_entidad):array|\stdClass {
            return(object)['comprobante'=>[],'conceptos'=>[],'emisor'=>[],'impuestos'=>[],'receptor'=>[],'relacionados'=>[]];
        }
        public function guardar(string $ruta,mixed $contenido):bool{return$this->guardar_xml_temporal($ruta,$contenido);}
        public function actualizar(array $archivo):array|\stdClass {
            return$this->actualizar_documento_xml(new \gamboamartin\documento\models\doc_documento($this->link),[],17,$archivo);
        }
    }
}
