<?php
declare(strict_types=1);
use PHPUnit\Framework\TestCase;
use gamboamartin\facturacion\models\_prefactura_evidencia_http as Http;
final class EvidenciaHttpTest extends TestCase
{
    protected function setUp():void{require_once RAIZ_REPOSITORIO_PRUEBAS.'/orm/_prefactura_evidencia_http.php';}
    private function carga():array{return ['evidencias'=>['name'=>['soporte.pdf'],'type'=>['application/pdf'],'tmp_name'=>['/tmp/qa-ficticio'],'error'=>[UPLOAD_ERR_OK],'size'=>[100]]];}
    public function testMultipartCompletoConservaArchivosSinConfiarEnTipoDelNavegador():void
    {
        $r=Http::archivos($this->carga());self::assertCount(1,$r);self::assertSame('soporte.pdf',$r[0]['name']);self::assertSame(UPLOAD_ERR_OK,$r[0]['error']);
    }
    public function testMultipartTruncadoAnidadoOMayorAlLimiteSeRechaza():void
    {
        $casos=[[]];$c=$this->carga();unset($c['evidencias']['size'][0]);$casos[]=$c;$c=$this->carga();$c['evidencias']['name'][0]=['inyectado'];$casos[]=$c;$c=$this->carga();$c['evidencias']['name']=array_fill(0,21,'a.pdf');$casos[]=$c;
        foreach($casos as$datos){try{Http::archivos($datos);self::fail('Aceptó multipart inválido');}catch(InvalidArgumentException$e){self::assertSame(422,$e->getCode());}}
    }
    public function testErroresDeCargaNoSeConfundenConEvidenciasIntegradas():void
    {
        foreach([UPLOAD_ERR_PARTIAL,UPLOAD_ERR_INI_SIZE,UPLOAD_ERR_NO_FILE,UPLOAD_ERR_CANT_WRITE]as$error){$c=$this->carga();$c['evidencias']['error'][0]=$error;try{Http::archivos($c);self::fail('Aceptó carga incompleta');}catch(InvalidArgumentException$e){self::assertSame(422,$e->getCode());}}
    }
    public function testDirectorioDebeExistirYQuedarFueraDeLaRaizPublica():void
    {
        $root=sys_get_temp_dir().'/qa-evidencia-http-'.bin2hex(random_bytes(6));mkdir($root,0700);mkdir($root.'/app',0700);mkdir($root.'/app/publico',0700);mkdir($root.'/privado',0700);
        try{self::assertSame($root.'/privado',Http::directorio($root.'/app',$root.'/privado'));foreach([$root.'/app',$root.'/app/publico',$root.'/ausente','relativo',[]]as$p){try{Http::directorio($root.'/app',$p);self::fail('Aceptó ruta insegura');}catch(RuntimeException){self::assertTrue(true);}}}finally{rmdir($root.'/app/publico');rmdir($root.'/app');rmdir($root.'/privado');rmdir($root);}
    }
    public function testNombreDeDescargaImpideInyectarCabecerasYConservaUtf8():void
    {
        $v=Http::disposicion("evidencia ñ.pdf\r\nX-Test: si");self::assertStringNotContainsString("\r",$v);self::assertStringNotContainsString("\n",$v);self::assertStringStartsWith('attachment;',$v);self::assertStringContainsString('filename*=UTF-8\'\'evidencia%20%C3%B1.pdf',$v);
    }

    public function testLimitesEfectivosRespetanTopesPHPYDeEvidencia(): void
    {
        require_once RAIZ_REPOSITORIO_PRUEBAS.'/orm/_prefactura_evidencia_archivo.php';
        $mib = 1048576;
        self::assertSame(['archivo_bytes'=>2*$mib, 'lote_bytes'=>8*$mib-65536, 'archivos_por_envio'=>20],
            Http::limites_carga(2*$mib, 8*$mib, 20));
        self::assertSame(['archivo_bytes'=>2*$mib, 'lote_bytes'=>4*$mib, 'archivos_por_envio'=>2],
            Http::limites_carga(2*$mib, 8*$mib, 2));
        self::assertSame(['archivo_bytes'=>$mib-65536, 'lote_bytes'=>$mib-65536, 'archivos_por_envio'=>20],
            Http::limites_carga(8*$mib, $mib, 20));
        self::assertSame(['archivo_bytes'=>20*$mib, 'lote_bytes'=>50*$mib, 'archivos_por_envio'=>20],
            Http::limites_carga(0, 0, 80));
        self::assertSame(['archivo_bytes'=>0, 'lote_bytes'=>0, 'archivos_por_envio'=>0], Http::limites_carga(2*$mib, 8*$mib, 0));
        self::assertSame(['archivo_bytes'=>0, 'lote_bytes'=>0, 'archivos_por_envio'=>0], Http::limites_carga(2*$mib, 1024, 20));
    }
}
