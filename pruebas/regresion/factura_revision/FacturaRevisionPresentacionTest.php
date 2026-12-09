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

    private function resumenRevision(array $cambios = []): array
    {
        $base = [
            'factura_id' => 11,
            'prefactura' => ['id' => 5, 'revision' => 3],
            'estado' => 'en_revision',
            'solicitud' => ['solicitud' => ['id' => 9, 'estado' => 'en_revision']],
            'politica' => ['politica_origen' => 'conservar', 'revision' => 1],
            'control_revision' => [
                'exigir_prefactura' => false,
                'permitir_excepciones' => false,
                'modo_proceso' => 'informativa',
                'proteccion_cambios' => false,
            ],
            'origen_compatible' => true,
            'adenda_vigente' => false,
            'adenda_revisada' => false,
            'cambio_cobro' => false,
            'verificacion_origen_pendiente' => false,
            'puede_enviar' => true,
            'puede_adenda' => false,
            'puede_configurar' => false,
            'puede_ver_expediente' => true,
        ];
        return array_replace_recursive($base, $cambios);
    }

    public function testOrientacionSinDatosNoPrometePermisoDeEmision(): void
    {
        $resultado = Presentacion::orientacion([]);
        self::assertStringContainsString('Consulta la política aplicable', $resultado['mensaje']);
        self::assertStringContainsString('permisos', $resultado['detalle']);
        self::assertStringNotContainsString('Listo para timbrar', implode(' ', $resultado));
    }

    public function testRevisionInformativaNoImponeBloqueoPorEstadoOCambio(): void
    {
        foreach (['sin_revision', 'en_revision', 'aprobada', 'devuelta', 'invalidada', 'exceptuada'] as $estado) {
            foreach ([false, true] as $cambio) {
                $resumen = $this->resumenRevision([
                    'solicitud' => ['solicitud' => ['estado' => $estado]],
                    'cambio_cobro' => $cambio,
                ]);
                $resultado = Presentacion::orientacion($resumen);
                self::assertStringContainsString('informativa', $resultado['mensaje']);
                self::assertStringContainsString('por sí solo no exige aprobación', $resultado['mensaje']);
                self::assertStringContainsString('demás requisitos fiscales', $resultado['detalle']);
            }
        }
    }

    public function testPoliticaGlobalExigeRevisionAunqueProcesoSeaInformativo(): void
    {
        $resumen = $this->resumenRevision(['control_revision' => ['exigir_prefactura' => true]]);
        $resultado = Presentacion::orientacion($resumen);
        self::assertStringContainsString('Espera las decisiones', $resultado['mensaje']);
        self::assertStringContainsString('exige una revisión aprobada', $resultado['mensaje']);
        self::assertStringNotContainsString('por sí solo no exige', $resultado['mensaje']);
    }

    public function testModalidadesRestrictivasExigenAprobacionSinPoliticaGlobal(): void
    {
        foreach (['bloquear_creacion', 'bloquear_timbrado'] as $modo) {
            $resumen = $this->resumenRevision(['control_revision' => ['modo_proceso' => $modo]]);
            self::assertStringContainsString('Espera las decisiones', Presentacion::orientacion($resumen)['mensaje']);
        }
    }

    public function testProteccionConfiguradaExigeNuevaRevisionTrasCambio(): void
    {
        $resumen = $this->resumenRevision([
            'control_revision' => ['proteccion_cambios' => true],
            'solicitud' => ['solicitud' => ['estado' => 'aprobada']],
            'cambio_cobro' => true,
        ]);
        self::assertStringContainsString('solicita una nueva revisión', Presentacion::orientacion($resumen)['mensaje']);
        $resumen['control_revision']['proteccion_cambios'] = false;
        self::assertStringContainsString('por sí solo no exige aprobación', Presentacion::orientacion($resumen)['mensaje']);
    }

    public function testAprobacionVigenteNoPrometeTimbradoNiIgnoraOrigenHistorico(): void
    {
        $resumen = $this->resumenRevision([
            'control_revision' => ['modo_proceso' => 'bloquear_timbrado'],
            'solicitud' => ['solicitud' => ['estado' => 'aprobada']],
        ]);
        $resultado = Presentacion::orientacion($resumen);
        self::assertStringContainsString('aprobación registrada para la versión consultada', $resultado['mensaje']);
        self::assertStringContainsString('demás requisitos fiscales', $resultado['detalle']);
        $resumen['verificacion_origen_pendiente'] = true;
        self::assertStringContainsString('solicita una nueva revisión', Presentacion::orientacion($resumen)['mensaje']);
    }

    public function testCoincidenciaConfiguradaPideCorregirOrigenAntesDeRevisar(): void
    {
        $resumen = $this->resumenRevision([
            'politica' => ['politica_origen' => 'coincidir'],
            'origen_compatible' => false,
            'puede_adenda' => true,
            'adenda_vigente' => true,
        ]);
        self::assertStringContainsString('Corrige los datos de cobro', Presentacion::orientacion($resumen)['mensaje']);
        $resumen['origen_compatible'] = true;
        self::assertStringContainsString('por sí solo no exige aprobación', Presentacion::orientacion($resumen)['mensaje']);
    }

    public function testRectificacionExigeRespaldoSegunPermisosYNuevaRevision(): void
    {
        $resumen = $this->resumenRevision([
            'politica' => ['politica_origen' => 'adenda'],
            'origen_compatible' => false,
        ]);
        self::assertStringContainsString('Solicita a un administrador', Presentacion::orientacion($resumen)['mensaje']);
        $resumen['puede_adenda'] = true;
        self::assertStringContainsString('Registra la rectificación', Presentacion::orientacion($resumen)['mensaje']);
        $resumen['adenda_vigente'] = true;
        self::assertStringContainsString('solicita una nueva revisión', Presentacion::orientacion($resumen)['mensaje']);
        $resumen['adenda_revisada'] = true;
        self::assertStringContainsString('Espera las decisiones', Presentacion::orientacion($resumen)['mensaje']);
    }

    public function testExcepcionSoloSeExplicaComoAutorizacionSiPoliticaLaPermite(): void
    {
        $resumen = $this->resumenRevision([
            'control_revision' => ['exigir_prefactura' => true],
            'solicitud' => ['solicitud' => ['estado' => 'exceptuada']],
        ]);
        self::assertStringContainsString('solicita una nueva revisión', Presentacion::orientacion($resumen)['mensaje']);
        $resumen['control_revision']['permitir_excepciones'] = true;
        self::assertStringContainsString('autorización por excepción registrada', Presentacion::orientacion($resumen)['mensaje']);
        self::assertStringNotContainsString('aprobación registrada', Presentacion::orientacion($resumen)['mensaje']);
    }

    public function testOrientacionSinPermisoNoOfreceCompletarAccionAjena(): void
    {
        $resumen = $this->resumenRevision([
            'control_revision' => ['exigir_prefactura' => true],
            'solicitud' => ['solicitud' => ['estado' => 'devuelta']],
            'puede_enviar' => false,
        ]);
        self::assertStringContainsString('Pide a una persona con permiso', Presentacion::orientacion($resumen)['mensaje']);
        $resumen['puede_enviar'] = true;
        self::assertStringContainsString('Consulta el motivo de devolución', Presentacion::orientacion($resumen)['mensaje']);
    }

    public function testPoliticaSinProcesoAplicableDistingueAccesoAdministrador(): void
    {
        $resumen = $this->resumenRevision([
            'control_revision' => ['exigir_prefactura' => true, 'modo_proceso' => null],
            'solicitud' => ['solicitud' => ['estado' => 'sin_revision']],
        ]);
        self::assertStringContainsString('Pide a un administrador', Presentacion::orientacion($resumen)['mensaje']);
        $resumen['puede_configurar'] = true;
        self::assertStringStartsWith('Configura y activa', Presentacion::orientacion($resumen)['mensaje']);
    }

    public function testPanelConservaRutaUnificadaYDatosDeFacturaSinConcederPermisos(): void
    {
        $permisos = ['procesos_validacion' => false, 'consulta_validacion' => false];
        $resumen = $this->resumenRevision([
            'puede_enviar' => false,
            'puede_ver_expediente' => false,
            'cambio_cobro' => true,
        ]);
        $panel = Presentacion::panel($resumen, $permisos, 'sesion & prueba', 'csrf-ficticio');
        self::assertFalse($panel['puede_solicitar']);
        self::assertFalse($panel['puede_configurar']);
        self::assertFalse($panel['puede_ver_evidencias']);
        self::assertSame('', $panel['enlaces']['revisar']);
        self::assertSame('', $panel['enlaces']['expediente']);
        self::assertSame('', $panel['enlaces']['configurar']);
        self::assertSame(11, $panel['factura_id']);
        self::assertSame(3, $panel['revision_prefactura']);
        parse_str(parse_url($panel['enlaces']['solicitar'], PHP_URL_QUERY), $consulta);
        self::assertSame('fc_prefactura', $consulta['seccion']);
        self::assertSame('enviar_validacion', $consulta['accion']);
        self::assertSame('5', $consulta['registro_id']);
        self::assertSame('sesion & prueba', $consulta['session_id']);
    }


    public function testPrefacturaDistingueRevisionInformativaDeRestriccionesConfiguradas(): void
    {
        $resumen = ['politica' => ['exigir_prefactura' => false],
            'control_revision' => ['modo_proceso' => 'informativa']];
        $registro = ['estado' => 'borrador'];
        $permisos = ['enviar_validacion' => true];
        self::assertStringContainsString('por sí solo no exige aprobación',
            Presentacion::orientacion_prefactura($resumen, $registro, $permisos)['mensaje']);
        $resumen['politica']['exigir_prefactura'] = true;
        self::assertStringContainsString('antes de timbrar la factura',
            Presentacion::orientacion_prefactura($resumen, $registro, $permisos)['mensaje']);
        $resumen['politica']['exigir_prefactura'] = false;
        foreach (['bloquear_creacion' => 'antes de crear la factura',
            'bloquear_timbrado' => 'antes de timbrar la factura'] as $modo => $limite) {
            $resumen['control_revision']['modo_proceso'] = $modo;
            self::assertStringContainsString($limite,
                Presentacion::orientacion_prefactura($resumen, $registro, $permisos)['mensaje']);
        }
    }

    public function testPrefacturaAprobacionYExcepcionExigenCapturaVigente(): void
    {
        $resumen = ['politica' => ['permitir_excepciones' => true],
            'control_revision' => ['modo_proceso' => 'bloquear_creacion'],
            'captura_vigente' => true, 'solicitud' => ['solicitud' => ['estado' => 'aprobada']]];
        $registro = ['estado' => 'borrador'];
        $permisos = ['enviar_validacion' => true];
        self::assertStringContainsString('aprobación registrada para la versión guardada',
            Presentacion::orientacion_prefactura($resumen, $registro, $permisos)['mensaje']);
        $resumen['captura_vigente'] = false;
        self::assertStringContainsString('envía la prefactura a revisión',
            Presentacion::orientacion_prefactura($resumen, $registro, $permisos)['mensaje']);
        $resumen['captura_vigente'] = true;
        $resumen['solicitud']['solicitud']['estado'] = 'exceptuada';
        self::assertStringContainsString('autorización por excepción',
            Presentacion::orientacion_prefactura($resumen, $registro, $permisos)['mensaje']);
        $resumen['politica']['permitir_excepciones'] = false;
        self::assertStringContainsString('envía la prefactura a revisión',
            Presentacion::orientacion_prefactura($resumen, $registro, $permisos)['mensaje']);
    }

    public function testPrefacturaSoloCuentaEvidenciaDeEtapasDisponiblesParaElUsuario(): void
    {
        $resumen = ['politica' => [], 'control_revision' => ['modo_proceso' => 'bloquear_timbrado'],
            'captura_vigente' => true, 'solicitud' => [
                'solicitud' => ['estado' => 'en_revision'],
                'etapas' => [
                    ['puede_resolver' => true, 'evidencia' => ['faltantes' => 1]],
                    ['puede_resolver' => true, 'evidencia' => ['faltantes' => 2]],
                    ['puede_resolver' => false, 'evidencia' => ['faltantes' => 19]],
                ],
            ]];
        $resultado = Presentacion::orientacion_prefactura($resumen, ['estado' => 'borrador'], []);
        self::assertStringContainsString('La solicitud está con sus responsables', $resultado['mensaje']);
        self::assertStringContainsString('En tus etapas disponibles faltan 3', $resultado['detalle']);
        self::assertStringNotContainsString('22', $resultado['detalle']);
    }

    public function testPrefacturaSinProcesoOSinPermisosOrientaSinConcederAcceso(): void
    {
        $resumen = ['politica' => ['exigir_prefactura' => true],
            'control_revision' => ['modo_proceso' => null]];
        $registro = ['estado' => 'borrador'];
        self::assertStringContainsString('Pide a un administrador',
            Presentacion::orientacion_prefactura($resumen, $registro, [])['mensaje']);
        self::assertStringStartsWith('Configura y activa',
            Presentacion::orientacion_prefactura($resumen, $registro, ['procesos_validacion' => true])['mensaje']);
        $resumen['control_revision']['modo_proceso'] = 'bloquear_timbrado';
        self::assertStringContainsString('persona con permiso para enviar revisiones',
            Presentacion::orientacion_prefactura($resumen, $registro, [])['mensaje']);
    }

    public function testPrefacturaFacturadaConservaOrigenYAnuladaNoOfreceEnvio(): void
    {
        self::assertStringContainsString('factura vinculada',
            Presentacion::orientacion_prefactura([], ['estado' => 'facturada'], [])['mensaje']);
        self::assertStringContainsString('no admite envío a revisión',
            Presentacion::orientacion_prefactura([], ['estado' => 'anulada'], ['enviar_validacion' => true])['mensaje']);
    }


    public function testPanelInformativoConCambiosDistingueAprobacionHistoricaSinInventarBloqueo(): void
    {
        $resumen = $this->resumenRevision([
            'estado' => 'aprobada', 'cambio_cobro' => true,
            'solicitud' => ['solicitud' => ['estado' => 'aprobada']],
        ]);
        $panel = Presentacion::panel($resumen,
            ['procesos_validacion' => false, 'consulta_validacion' => true], 'sesion', 'csrf-ficticio');
        self::assertSame('aprobada', $panel['estado']);
        self::assertStringContainsString('por sí solo no exige aprobación', $panel['orientacion']['mensaje']);
        self::assertStringNotContainsString('corresponde a esta versión', $panel['mensaje']);
        self::assertStringContainsString('anterior', $panel['mensaje']);
        self::assertTrue($panel['puede_solicitar']);
    }

    public function testPrefacturaConOrientacionDesconocidaConservaConsultaSinInferirPermisos(): void
    {
        foreach ([false, true] as $exigir) {
            foreach (['informativa', 'bloquear_timbrado', null] as $modo) {
                $resumen = ['politica' => ['exigir_prefactura' => $exigir],
                    'control_revision' => ['modo_proceso' => $modo, 'conocido' => false]];
                $orientacion = Presentacion::orientacion_prefactura($resumen, ['estado' => 'borrador'], []);
                self::assertStringContainsString('No se pudo comprobar', $orientacion['mensaje']);
                self::assertStringContainsString('consulta permanece disponible', $orientacion['detalle']);
                self::assertStringContainsString('no concede aprobación', $orientacion['detalle']);
                self::assertStringNotContainsString('no exige una aprobación', $orientacion['mensaje']);
            }
        }
    }

}
