<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use gamboamartin\errores\errores;
use gamboamartin\documento\models\doc_documento;
use gamboamartin\facturacion\models\{EscrituraFicticia,_doc,_etapa,_partida,_cuenta_predial,_relacion,_relacionada,_data_impuestos,_uuid_ext,_sellado};
use Pruebas\XmlReintento\Modelo;

final class XmlReintentoTest extends TestCase {
    private string $dir;private mixed $files;private bool $filesExistia;private Modelo $modelo;private _doc $doc;private _etapa $etapa;
    protected function setUp():void {
        require_once __DIR__.'/soporte.php';
        $this->filesExistia=array_key_exists('_FILES',$GLOBALS);$this->files=$_FILES??null;
        $this->dir=sys_get_temp_dir().'/xml-reintento-'.bin2hex(random_bytes(10));mkdir($this->dir,0700);
        \config\generales::$base=$this->dir.'/';doc_documento::$ruta=$this->dir.'/documento.xml';doc_documento::$modo='exito';
        doc_documento::$recibidos=[];doc_documento::$altas=doc_documento::$modificaciones=doc_documento::$lecturas=0;
        EscrituraFicticia::$modo='real';EscrituraFicticia::$llamadas=0;errores::$error=false;
        \gamboamartin\xml_cfdi_4\cfdis::$contenido='<Comprobante>XML FICTICIO</Comprobante>';
        \gamboamartin\xml_cfdi_4\timbra::$llamadas=0;
        $this->modelo=new Modelo();$this->doc=new _doc();$this->etapa=new _etapa();
    }
    protected function tearDown():void {
        if($this->filesExistia)$_FILES=$this->files;else unset($_FILES);
        $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->dir,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
        foreach($it as $f){if($f->isDir())rmdir($f->getPathname());else unlink($f->getPathname());}rmdir($this->dir);
    }
    private function argumentos():array {return['modelo_documento'=>$this->doc,'modelo_etapa'=>$this->etapa,'modelo_partida'=>new _partida(),
        'modelo_predial'=>new _cuenta_predial(),'modelo_relacion'=>new _relacion(),'modelo_relacionada'=>new _relacionada(),
        'modelo_retencion'=>new _data_impuestos(),'modelo_traslado'=>new _data_impuestos(),'modelo_uuid_ext'=>new _uuid_ext(),'registro_id'=>1];}
    private function generar():array|stdClass{return$this->modelo->genera_xml(...($this->argumentos()+['tipo'=>'xml']));}
    private function ajenos():array {
        file_put_contents($this->dir.'/ajeno.txt','CARGA AJENA');
        return['documento'=>['name'=>'ajeno.txt','tmp_name'=>$this->dir.'/ajeno.txt'],
            'DOCUMENTO'=>['name'=>['anidado'=>'otro.txt'],'tmp_name'=>['anidado'=>'no_importar']], 'otro'=>['error'=>UPLOAD_ERR_NO_FILE]];
    }
    public function testGuardarXmlCompletoUsaBloqueoYContenidoExacto():void {
        $xml='<Comprobante>Exacto</Comprobante>';
        self::assertTrue($this->modelo->guardar($this->dir.'/nuevo.xml',$xml));
        self::assertSame($xml,file_get_contents($this->dir.'/nuevo.xml'));self::assertSame(LOCK_EX,EscrituraFicticia::$flags);
    }
    public function testGuardarRechazaContenidoVacioONoTextoSinEscribir():void {
        foreach(['',false,null,[],17]as$v)self::assertFalse($this->modelo->guardar($this->dir.'/vacio.xml',$v));
        self::assertSame(0,EscrituraFicticia::$llamadas);self::assertFileDoesNotExist($this->dir.'/vacio.xml');
    }
    public function testGuardarRechazaFalseEscrituraCortaYExcepcion():void {
        foreach(['false','corta','throw']as$modo){EscrituraFicticia::$modo=$modo;self::assertFalse($this->modelo->guardar($this->dir.'/fallo.xml','XML FICTICIO'));}
        self::assertSame(3,EscrituraFicticia::$llamadas);
    }
    public function testFalloEscrituraDetieneGeneracionAntesDeConsultarDocumentos():void {
        $_FILES=$this->ajenos();$antes=$_FILES;EscrituraFicticia::$modo='false';$r=$this->generar();
        self::assertTrue(errores::$error);self::assertStringContainsString('No se pudo guardar el XML temporal',$r['mensaje']);
        self::assertSame(0,$this->doc->consultas);self::assertSame(0,doc_documento::$modificaciones);self::assertSame($antes,$_FILES);
    }
    public function testEscrituraParcialNoSustituyeDocumentoExistente():void {
        file_put_contents(doc_documento::$ruta,'XML ANTERIOR');EscrituraFicticia::$modo='corta';$this->generar();
        self::assertTrue(errores::$error);self::assertSame('XML ANTERIOR',file_get_contents(doc_documento::$ruta));self::assertSame(0,$this->doc->consultas);
    }
    public function testTimbraXmlNoAlcanzaPacSiFallaArchivoTemporal():void {
        EscrituraFicticia::$modo='false';$args=$this->argumentos();$args['modelo_sello']=new _sellado();$r=$this->modelo->timbra_xml(...$args);
        self::assertTrue(errores::$error);self::assertStringContainsString('Error al generar XML',$r['mensaje']);
        self::assertSame(0,\gamboamartin\xml_cfdi_4\timbra::$llamadas);self::assertSame(0,$this->doc->consultas);
    }
    public function testReintentoAislaCargasAnidadasYConservaArchivosOriginales():void {
        $_FILES=$this->ajenos();$antes=$_FILES;$r=$this->generar();
        self::assertFalse(errores::$error);self::assertSame($antes,$_FILES);self::assertSame($r->file_xml_st,doc_documento::$recibidos[0]['tmp_name']);
        self::assertSame(['name','tmp_name'],array_keys(doc_documento::$recibidos[0]));
        self::assertSame(\gamboamartin\xml_cfdi_4\cfdis::$contenido,file_get_contents(doc_documento::$ruta));
        self::assertSame('CARGA AJENA',file_get_contents($this->dir.'/ajeno.txt'));
    }
    public function testReintentoSinFilesPreservaAusenciaDelSuperglobal():void {
        unset($_FILES);$this->generar();self::assertFalse(errores::$error);self::assertArrayNotHasKey('_FILES',$GLOBALS);
    }
    public function testErrorDelModeloRestauraFilesYNoConsultaRegistroPosterior():void {
        $_FILES=$this->ajenos();$antes=$_FILES;doc_documento::$modo='error';$r=$this->generar();
        self::assertTrue(errores::$error);self::assertTrue($r['error']);self::assertSame($antes,$_FILES);self::assertSame(0,doc_documento::$lecturas);
    }
    public function testExcepcionDelModeloRestauraFilesAntesDePropagarse():void {
        $_FILES=$this->ajenos();$antes=$_FILES;doc_documento::$modo='throw';
        try{$this->generar();self::fail('Debía propagar la excepción del modelo');}catch(RuntimeException$e){self::assertSame('EXCEPCION_FICTICIA_DOCUMENTO',$e->getMessage());}
        self::assertSame($antes,$_FILES);self::assertSame(0,doc_documento::$lecturas);
    }
    public function testSinFilesRestauraAusenciaTambienAnteErrorYExcepcion():void {
        unset($_FILES);$archivo=['name'=>'ficticio.xml','tmp_name'=>$this->dir.'/ficticio.xml'];
        doc_documento::$modo='error';$this->modelo->actualizar($archivo);self::assertArrayNotHasKey('_FILES',$GLOBALS);
        doc_documento::$modo='throw';try{$this->modelo->actualizar($archivo);}catch(RuntimeException){}
        self::assertArrayNotHasKey('_FILES',$GLOBALS);
    }
    public function testFilesExistenteNullSeRestauraExactamente():void {
        $_FILES=null;file_put_contents($this->dir.'/ficticio.xml','XML FICTICIO');
        $archivo=['name'=>'ficticio.xml','tmp_name'=>$this->dir.'/ficticio.xml'];
        $this->modelo->actualizar($archivo);
        self::assertArrayHasKey('_FILES',$GLOBALS);self::assertNull($_FILES);
        doc_documento::$modo='error';$this->modelo->actualizar($archivo);
        self::assertArrayHasKey('_FILES',$GLOBALS);self::assertNull($_FILES);
        doc_documento::$modo='throw';try{$this->modelo->actualizar($archivo);}catch(RuntimeException){}
        self::assertArrayHasKey('_FILES',$GLOBALS);self::assertNull($_FILES);
    }
    public function testPrimeraAltaYReintentoLegitimoUsanElNuevoXmlSinDuplicarVinculo():void {
        $this->doc->existe_documento=false;$_FILES=$this->ajenos();$antes=$_FILES;$this->generar();
        \gamboamartin\xml_cfdi_4\cfdis::$contenido='<Comprobante>XML CORREGIDO</Comprobante>';$r=$this->generar();
        self::assertFalse(errores::$error);self::assertSame(1,doc_documento::$altas);self::assertSame(1,doc_documento::$modificaciones);
        self::assertSame(1,$this->doc->altas);self::assertSame($antes,$_FILES);self::assertSame($r->file_xml_st,doc_documento::$recibidos[1]['name']);
        self::assertSame(\gamboamartin\xml_cfdi_4\cfdis::$contenido,file_get_contents(doc_documento::$ruta));
    }
    public function testFiltroXmlPorCodigoEsElMismoEnExistenciaYRecuperacionTresModulos():void {
        foreach(['fc_factura','fc_nota_credito','fc_complemento_pago']as$tabla){$this->modelo=new Modelo($tabla);$this->doc=new _doc();$this->generar();
            self::assertFalse(errores::$error);self::assertSame($this->doc->filtros[0],$this->doc->filtros[1]);
            self::assertSame('xml',$this->doc->filtros[1]['doc_extension.codigo']);self::assertArrayNotHasKey('doc_extension.descripcion',$this->doc->filtros[1]);}
    }
    public function testDocumentoTimbradoNoSeRegeneraNiEnvia():void {
        $this->etapa->etapas=[['pr_etapa_descripcion'=>'TIMBRADO']];$r=$this->generar();
        self::assertTrue(errores::$error);self::assertTrue($r['error']);self::assertSame(0,EscrituraFicticia::$llamadas);
        self::assertSame(0,$this->doc->consultas);self::assertSame(0,\gamboamartin\xml_cfdi_4\timbra::$llamadas);
    }
}
