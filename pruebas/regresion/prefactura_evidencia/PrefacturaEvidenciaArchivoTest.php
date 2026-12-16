<?php
declare(strict_types=1);
use PHPUnit\Framework\TestCase;
use gamboamartin\facturacion\models\_prefactura_evidencia_archivo as Archivo;
use gamboamartin\facturacion\models\_prefactura_evidencia as Evidencia;
use gamboamartin\facturacion\models\_prefactura_validacion_reglas as Reglas;
final class PrefacturaEvidenciaArchivoTest extends TestCase
{
    private string $dir;
    protected function setUp():void
    {
        foreach(['_prefactura','_prefactura_validacion_reglas','_prefactura_evidencia_archivo','_prefactura_evidencia']as$f)require_once RAIZ_REPOSITORIO_PRUEBAS.'/orm/'.$f.'.php';
        $this->dir=sys_get_temp_dir().'/qa-evidencia-'.bin2hex(random_bytes(8));mkdir($this->dir,0700);
    }
    protected function tearDown():void
    {
        foreach(glob($this->dir.'/*')as$f)if(is_file($f)||is_link($f))unlink($f);rmdir($this->dir);
    }
    private function almacen(bool $sintetico=true):Archivo{return $sintetico?new Archivo($this->dir,static fn($p)=>true,static fn($a,$b)=>rename($a,$b)):new Archivo($this->dir);}
    private function upload(string $nombre,string $contenido):array
    {
        $p=$this->dir.'/'.bin2hex(random_bytes(8));file_put_contents($p,$contenido);return ['name'=>$nombre,'tmp_name'=>$p,'size'=>strlen($contenido),'error'=>UPLOAD_ERR_OK];
    }
    private function rechaza(callable $f):void{try{$f();self::fail('Aceptó una evidencia no válida.');}catch(InvalidArgumentException|RuntimeException){self::assertTrue(true);}}
    private function office(string $ext,array $extra=[]):array
    {
        $file=$this->upload('Documento.'.$ext,'');$z=new ZipArchive();self::assertTrue($z->open($file['tmp_name'],ZipArchive::CREATE|ZipArchive::OVERWRITE));
        $z->addFromString('[Content_Types].xml','<?xml version="1.0"?><Types/>');$z->addFromString('_rels/.rels','<?xml version="1.0"?><Relationships/>');$z->addFromString($ext==='docx'?'word/document.xml':'xl/workbook.xml','<?xml version="1.0"?><document/>');foreach($extra as$n=>$c)$z->addFromString($n,$c);$z->close();$file['size']=filesize($file['tmp_name']);return $file;
    }
    public function testNombresInvalidosNoSeConviertenEnRutas():void
    {
        foreach(['../reporte.pdf','/tmp/reporte.pdf','carpeta\\reporte.pdf',"reporte\0.pdf",'','..',str_repeat('x',201).'.pdf',"reporte\n.pdf"]as$n)$this->rechaza(fn()=>Archivo::nombre($n));
        self::assertSame('Correo del cliente.eml',Archivo::nombre('Correo del cliente.eml'));
    }
    public function testUploadRealSeExigeSinAdaptadorExplicito():void{$f=$this->upload('reporte.pdf',"%PDF-1.4\n%%EOF");$this->rechaza(fn()=>$this->almacen(false)->validar($f));}
    public function testPdfImagenYCorreoValidosGeneranMetadatosReales():void
    {
        $casos=[['reporte.pdf',"%PDF-1.4\n%%EOF",'application/pdf'],['correo.eml',"From: a@example.test\r\nTo: b@example.test\r\nSubject: Evidencia\r\n\r\nMensaje de ejemplo",'message/rfc822'],['foto.png',base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aD1sAAAAASUVORK5CYII='),'image/png']];
        foreach($casos as[$n,$c,$mime]){$f=$this->upload($n,$c);$r=$this->almacen()->validar($f);self::assertSame($mime,$r['mime']);self::assertSame(strlen($c),$r['tamano']);self::assertSame(hash('sha256',$c),$r['sha256']);}
    }
    public function testExtensionYContenidoDebenCorresponder():void
    {
        foreach([['fraude.pdf','<html>HTML</html>'],['foto.png',"%PDF-1.4\n%%EOF"],['script.php','<?php echo 1;'],['mensaje.eml','Un archivo de texto sin cabeceras'],['binario.doc',"\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1sin WordDocument"]]as[$n,$c])$this->rechaza(fn()=>$this->almacen()->validar($this->upload($n,$c)));
    }
    public function testArchivosVaciosParcialesOTamanoDeclaradoFalsoSeRechazan():void
    {
        $this->rechaza(fn()=>$this->almacen()->validar($this->upload('vacio.pdf','')));
        $f=$this->upload('reporte.pdf',"%PDF-1.4\n%%EOF");$f['error']=UPLOAD_ERR_PARTIAL;$this->rechaza(fn()=>$this->almacen()->validar($f));$f['error']=UPLOAD_ERR_OK;$f['size']++;$this->rechaza(fn()=>$this->almacen()->validar($f));
    }
    public function testLimiteRealDeArchivoSeCompruebaAntesDeLeerContenido():void
    {
        $f=$this->upload('grande.pdf','');$h=fopen($f['tmp_name'],'wb');ftruncate($h,Archivo::MAX_BYTES+1);fclose($h);$f['size']=Archivo::MAX_BYTES+1;$this->rechaza(fn()=>$this->almacen()->validar($f));self::assertSame(52428800,Archivo::MAX_BYTES_LOTE);
    }
    public function testOfficeWordYExcelSinMacrosSeAceptan():void
    {
        foreach(['docx','xlsx']as$ext){$f=$this->office($ext);$r=$this->almacen()->validar($f);self::assertSame($ext,$r['extension']);self::assertStringContainsString('openxmlformats',$r['mime']);}
    }
    public function testOfficeConMacrosEmbebidosOTraversalSeRechaza():void
    {
        foreach(['word/vbaProject.bin','word/embeddings/objeto.bin','../fuera.xml','word/activeX/objeto.xml','word/script.js']as$n){$f=$this->office('docx',[$n=>'Contenido sintético']);$this->rechaza(fn()=>$this->almacen()->validar($f));}
        $f=$this->office('docx');$f['name']='renombrado.xlsx';$this->rechaza(fn()=>$this->almacen()->validar($f));
    }
    public function testAlmacenGuardaOpacoYCompensaSoloArchivoCreado():void
    {
        $f=$this->upload('original.pdf',"%PDF-1.4\n%%EOF");$a=$this->almacen();$r=$a->validar($f);$clave=$a->guardar($r);self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/D',$clave);$p=$a->ruta($clave);self::assertSame($this->dir.'/'.$clave,$p);self::assertSame(0600,fileperms($p)&0777);self::assertSame($r['sha256'],hash_file('sha256',$p));$a->compensar($clave);self::assertFileDoesNotExist($p);
    }
    public function testAlmacenRechazaRutasYClavesOSymlinks():void
    {
        $this->rechaza(fn()=>new Archivo($this->dir.'/inexistente'));$a=$this->almacen();$this->rechaza(fn()=>$a->ruta('../clave'));$this->rechaza(fn()=>$a->ruta(str_repeat('a',64)));
        $file=$this->upload('ok.pdf','contenido');$link=$this->dir.'/'.str_repeat('b',64);symlink($file['tmp_name'],$link);$this->rechaza(fn()=>$a->ruta(str_repeat('b',64)));
    }
    public function testConfiguracionHistoricaEsOpcionalYMinimosSeValidan():void
    {
        self::assertSame(['minimo'=>0,'instrucciones'=>''],Reglas::evidencia([]));self::assertSame(['minimo'=>2,'instrucciones'=>'Comprobante firmado'],Reglas::evidencia(['minimo'=>'2','instrucciones'=>' Comprobante firmado ']));
        foreach([['minimo'=>-1],['minimo'=>21],['minimo'=>'1.5'],['minimo'=>true],['instrucciones'=>str_repeat('x',501)],['desconocido'=>1]]as$c)$this->rechaza(fn()=>Reglas::evidencia($c));
    }
    public function testInstruccionesMultilineaSeConservanSinAceptarControles():void
    {
        self::assertSame("Primera línea\nSegunda línea\nTercera\tcolumna",Reglas::evidencia(['instrucciones'=>"Primera línea\r\nSegunda línea\rTercera\tcolumna"])['instrucciones']);
        foreach(["Texto\0oculto","Texto\x1Boculto","Texto\u{202E}oculto",['texto']]as$t)$this->rechaza(fn()=>Reglas::evidencia(['instrucciones'=>$t]));
    }
    public function testDtoCuentaMinimosSinExponerClavesRutasOHashes():void
    {
        $fila=['id'=>7,'nombre_original'=>'Documento.pdf','tamano'=>100,'mime'=>'application/pdf','usuario_id'=>9,'fecha_alta'=>'2026-12-08 10:00:00','clave'=>str_repeat('a',64),'sha256'=>str_repeat('b',64),'ruta'=>'/privado/secreto'];
        $r=Evidencia::resumen(['minimo'=>2],[$fila],true,true);self::assertSame(1,$r['actuales']);self::assertSame(1,$r['faltantes']);self::assertTrue($r['puede_adjuntar']);self::assertTrue($r['archivos'][0]['puede_retirar']);foreach(['clave','sha256','ruta']as$k)self::assertArrayNotHasKey($k,$r['archivos'][0]);
        $r=Evidencia::resumen(['minimo'=>1],[$fila],false,true);self::assertSame(0,$r['faltantes']);self::assertFalse($r['puede_adjuntar']);self::assertFalse($r['archivos'][0]['puede_retirar']);
        $r=Evidencia::resumen(['minimo'=>1],[],true,false);self::assertSame(1,$r['faltantes']);self::assertFalse($r['puede_adjuntar']);
    }

    public function testNormalizaCatalogoDocumentalYRechazaConfiguracionInvalida(): void
    {
        $acuse = ['codigo' => 'acuse-cliente', 'nombre' => ' Confirmación del cliente ', 'obligatorio' => '1'];
        self::assertSame(
            [['codigo' => 'ACUSE-CLIENTE', 'nombre' => 'Confirmación del cliente', 'obligatorio' => true]],
            Reglas::evidencia(['documentos' => [$acuse]])['documentos']
        );
        self::assertSame(Reglas::evidencia(['minimo' => 2]), Reglas::evidencia(['minimo' => 2, 'documentos' => []]));
        $duplicado = array_replace($acuse, ['codigo' => 'ACUSE-CLIENTE']);
        $incorrectos = [null, ['ACUSE' => $acuse], [$acuse, $duplicado], array_fill(0, 21, $acuse),
            [array_replace($acuse, ['obligatorio' => 'sí'])], [array_replace($acuse, ['nombre' => ' '])]];
        foreach ($incorrectos as $documentos) {
            $this->rechaza(fn() => Reglas::evidencia(['documentos' => $documentos]));
        }
    }

    public function testAdjuntosOpcionalesOGenericosNoCubrenOtrosDocumentos(): void
    {
        $config = ['minimo' => 7, 'documentos' => [
            ['codigo' => 'ACUSE', 'nombre' => 'Confirmación del cliente', 'obligatorio' => true],
            ['codigo' => 'DETALLE', 'nombre' => 'Detalle del ajuste', 'obligatorio' => true],
            ['codigo' => 'FOTO', 'nombre' => 'Imagen de operación', 'obligatorio' => false],
        ]];
        $archivo = ['nombre_original' => 'documento.pdf', 'tamano' => 100, 'mime' => 'application/pdf',
            'usuario_id' => 9, 'fecha_alta' => '2026-12-15 10:00:00'];
        $resumen = Evidencia::resumen($config, [
            $archivo + ['id' => 1, 'documento_codigo' => 'FOTO'],
            $archivo + ['id' => 2, 'documento_codigo' => 'FOTO'],
            $archivo + ['id' => 3],
        ], true, true);
        self::assertSame(2, $resumen['faltantes']);
        self::assertSame([true, true, false], array_column($resumen['documentos'], 'faltante'));
        self::assertSame([0, 0, 2], array_column($resumen['documentos'], 'actuales'));
        self::assertSame(['FOTO', 'FOTO', null], array_column($resumen['archivos'], 'documento_codigo'));

        $resumen = Evidencia::resumen($config, [
            $archivo + ['id' => 4, 'documento_codigo' => 'ACUSE'],
            $archivo + ['id' => 5, 'documento_codigo' => 'DETALLE'],
        ], true, true);
        self::assertSame(0, $resumen['faltantes']);
        self::assertSame([1, 1, 0], array_column($resumen['documentos'], 'actuales'));
    }

    public function testCatalogoTotalmenteOpcionalPermiteAprobarSinAdjuntos(): void
    {
        $config = ['minimo' => 3, 'documentos' => [
            ['codigo' => 'APOYO', 'nombre' => 'Documento de apoyo', 'obligatorio' => false],
        ]];
        $resumen = Evidencia::resumen($config, [], true, true);
        self::assertSame(0, $resumen['faltantes']);
        self::assertFalse($resumen['documentos'][0]['faltante']);
        self::assertTrue($resumen['puede_adjuntar']);
    }
}
