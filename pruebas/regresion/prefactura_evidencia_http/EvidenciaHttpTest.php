<?php
declare(strict_types=1);
use PHPUnit\Framework\TestCase;
use gamboamartin\facturacion\models\_prefactura_evidencia_http as Http;
final class EvidenciaHttpTest extends TestCase
{
    protected function setUp(): void
    {
        require_once RAIZ_REPOSITORIO_PRUEBAS.'/orm/_prefactura_evidencia_archivo.php';
        require_once RAIZ_REPOSITORIO_PRUEBAS.'/orm/_prefactura_evidencia_http.php';
    }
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

    private function cargaClasificada(array $etapas): array
    {
        $archivos = array_fill_keys(['name', 'type', 'tmp_name', 'error', 'size'], []);
        foreach ($etapas as $etapa => $documentos) {
            foreach ($documentos as $codigo => $nombres) {
                foreach ($nombres as $nombre) {
                    $seleccionado = $nombre !== '';
                    $archivos['name'][$etapa][$codigo][] = $nombre;
                    $archivos['type'][$etapa][$codigo][] = $seleccionado ? 'application/pdf' : '';
                    $archivos['tmp_name'][$etapa][$codigo][] = $seleccionado ? '/tmp/qa-ficticio' : '';
                    $archivos['error'][$etapa][$codigo][] = $seleccionado ? UPLOAD_ERR_OK : UPLOAD_ERR_NO_FILE;
                    $archivos['size'][$etapa][$codigo][] = $seleccionado ? 100 : 0;
                }
            }
        }
        return ['evidencias' => $archivos];
    }

    public function testEnvioClasificadoConservaEtapaTipoYOmiteSelectoresVacios(): void
    {
        $carga = $this->cargaClasificada([
            'OPERACIONES' => ['RESPALDO' => ['respaldo.pdf'], 'ANEXO' => ['']],
            'CONTABILIDAD' => ['_general' => ['nota.pdf', 'reporte.pdf']],
        ]);
        $archivos = Http::archivos_envio($carga, 3);

        self::assertSame(['OPERACIONES', 'CONTABILIDAD', 'CONTABILIDAD'], array_column($archivos, 'etapa'));
        self::assertSame(['RESPALDO', null, null], array_column($archivos, 'documento_codigo'));
        self::assertSame(['respaldo.pdf', 'nota.pdf', 'reporte.pdf'], array_column(array_column($archivos, 'archivo'), 'name'));
        self::assertSame([100, 100, 100], array_column(array_column($archivos, 'archivo'), 'size'));
        self::assertSame([], Http::archivos_envio([], 0));
        self::assertSame([], Http::archivos_envio($this->cargaClasificada(['OPERACIONES' => ['ANEXO' => ['']]])));
    }

    public function testEnvioClasificadoRechazaTruncamientoYFormaInconsistente(): void
    {
        $carga = $this->cargaClasificada(['OPERACIONES' => ['RESPALDO' => ['respaldo.pdf']]]);
        $sinTamano = $carga;
        unset($sinTamano['evidencias']['size']['OPERACIONES']['RESPALDO'][0]);
        $campoAnidado = $carga;
        $campoAnidado['evidencias']['tmp_name']['OPERACIONES']['RESPALDO'][0] = ['inválido'];
        $campoSobrante = $carga;
        $campoSobrante['evidencias']['type']['INVENTADA']['RESPALDO'][] = 'application/pdf';
        $indiceDisperso = $carga;
        foreach (array_keys($indiceDisperso['evidencias']) as $campo) {
            $indiceDisperso['evidencias'][$campo]['OPERACIONES']['RESPALDO'] = [2 => $carga['evidencias'][$campo]['OPERACIONES']['RESPALDO'][0]];
        }

        foreach ([[$sinTamano, 1], [$campoAnidado, 1], [$campoSobrante, 1], [$indiceDisperso, 1], [$carga, 2], [[], 1]] as [$datos, $cantidad]) {
            try {
                Http::archivos_envio($datos, $cantidad);
                self::fail('Aceptó un envío cuya carga no está completa.');
            } catch (InvalidArgumentException $error) {
                self::assertSame(422, $error->getCode());
            }
        }
    }

    public function testEnvioClasificadoRechazaErroresDePhpYLimiteGlobalDeArchivos(): void
    {
        foreach ([UPLOAD_ERR_PARTIAL, UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE, UPLOAD_ERR_CANT_WRITE] as $codigo) {
            $carga = $this->cargaClasificada(['OPERACIONES' => ['RESPALDO' => ['respaldo.pdf']]]);
            $carga['evidencias']['error']['OPERACIONES']['RESPALDO'][0] = $codigo;
            try {
                Http::archivos_envio($carga);
                self::fail('Aceptó un archivo con error de carga.');
            } catch (InvalidArgumentException $error) {
                self::assertSame(422, $error->getCode());
            }
        }

        $muchosArchivos = $this->cargaClasificada([
            'OPERACIONES' => ['RESPALDO' => array_fill(0, 10, 'respaldo.pdf')],
            'CONTABILIDAD' => ['_general' => array_fill(0, 11, 'nota.pdf')],
        ]);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(422);
        Http::archivos_envio($muchosArchivos);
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
