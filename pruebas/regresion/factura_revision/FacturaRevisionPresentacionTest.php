<?php
declare(strict_types=1);
use PHPUnit\Framework\TestCase;
use gamboamartin\facturacion\controllers\_revision_factura_presentacion as Presentacion;
use gamboamartin\facturacion\models\_prefactura_evidencia_http as Http;

final class FacturaRevisionPresentacionTest extends TestCase
{
    protected function setUp():void
    {
        require_once RAIZ_REPOSITORIO_PRUEBAS.'/orm/_prefactura_acceso.php';
        require_once RAIZ_REPOSITORIO_PRUEBAS.'/controllers/_revision_factura.php';
        require_once RAIZ_REPOSITORIO_PRUEBAS.'/orm/_prefactura_evidencia_http.php';
    }
    public function testRutaConservaFacturaSolicitudYAdjuntoSinPermitirCambiarSeccion():void
    {
        parse_str(parse_url(Presentacion::url('consulta_validacion',7,'a&accion=eliminar',[
            'factura_id'=>3,'evidencia_id'=>9,'vista_previa'=>1,'seccion'=>'otra','accion'=>'eliminar','ruta'=>'/privado']),PHP_URL_QUERY),$q);
        self::assertSame(['seccion'=>'fc_prefactura','accion'=>'consulta_validacion','session_id'=>'a&accion=eliminar',
            'registro_id'=>'7','factura_id'=>'3','evidencia_id'=>'9','vista_previa'=>'1'],$q);
    }
    public function testAccionNoPermitidaNoGeneraEnlace():void
    {
        $this->expectException(InvalidArgumentException::class);Presentacion::url('borrar_adjuntos',1,'sesion');
    }
    public function testSolicitudCeroNoGeneraEnlace():void
    {
        $this->expectException(InvalidArgumentException::class);Presentacion::url('consulta_validacion',0,'sesion');
    }
    public function testGaleriaNoGeneraVistaActivaParaOfficeOCorreos():void
    {
        foreach(['application/msword','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'message/rfc822','application/vnd.ms-outlook','image/svg+xml','text/html']as$mime){
            $r=Presentacion::archivos([['id'=>4,'solicitud_id'=>8,'mime'=>$mime]],5,'s');
            self::assertSame('',$r[0]['url_vista']);self::assertStringContainsString('evidencia_id=4',$r[0]['url_descarga']);
        }
    }
    public function testGaleriaConservaOrigenHistoricoYReemplazaUrlsNoConfiables():void
    {
        $r=Presentacion::archivos([['id'=>4,'solicitud_id'=>8,'mime'=>'application/pdf','origen'=>'prefactura',
            'url_descarga'=>'https://externo.invalid/secreto','url_vista'=>'javascript:alert(1)']],5,'s');
        self::assertSame('prefactura',$r[0]['origen']);self::assertStringStartsWith('index.php?',$r[0]['url_descarga']);
        self::assertStringStartsWith('index.php?',$r[0]['url_vista']);self::assertStringContainsString('factura_id=5',$r[0]['url_vista']);
    }
    public function testIdsIncompletosNoCreanAccesosAAdjuntos():void
    {
        self::assertSame([],Presentacion::archivos([['id'=>1],['id'=>0,'solicitud_id'=>2]],5,'s'));
        self::assertSame([],Presentacion::archivos([['id'=>1,'solicitud_id'=>2]],0,'s'));
    }
    public function testRespuestaInlineSoloParaMimePasivoYConSolicitudExplicita():void
    {
        foreach(['application/pdf','image/jpeg','image/png','image/webp']as$mime){
            $r=Http::respuesta(['mime'=>$mime,'nombre'=>'evidencia ñ.pdf'],true);
            self::assertTrue($r['vista_previa']);self::assertSame($mime,$r['content_type']);
            self::assertStringStartsWith('inline;',$r['content_disposition']);
            self::assertStringStartsWith('attachment;',Http::respuesta(['mime'=>$mime,'nombre'=>'foto'],false)['content_disposition']);
        }
    }
    public function testRespuestaNoEjecutaDocumentosActivosNiPermiteInyectarCabeceras():void
    {
        foreach(['text/html','image/svg+xml','message/rfc822','application/msword','application/pdf; charset=utf-8']as$mime){
            $r=Http::respuesta(['mime'=>$mime,'nombre'=>"adjunto\r\nX-Injected: si"],true);
            self::assertFalse($r['vista_previa']);self::assertSame('application/octet-stream',$r['content_type']);
            self::assertStringStartsWith('attachment;',$r['content_disposition']);
            self::assertStringNotContainsString("\r",$r['content_disposition']);self::assertStringNotContainsString("\n",$r['content_disposition']);
        }
    }
}
