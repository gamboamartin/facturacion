<?php
declare(strict_types=1);
use PHPUnit\Framework\TestCase;
final class RecuperacionControladorTest extends TestCase
{
    private object $ctl;
    private RecuperacionAclPDO $db;
    private string $log;
    private string $errorLogAnterior;
    protected function setUp(): void
    {
        $this->log=tempnam(sys_get_temp_dir(),'qa-recuperacion-log-');
        $this->errorLogAnterior=(string)ini_set('error_log',$this->log);
        require __DIR__.'/soporte.php';
        require RAIZ_REPOSITORIO_PRUEBAS.'/controllers/_recuperacion_timbrado.php';
        $this->ctl = new class {
            use \gamboamartin\facturacion\controllers\_recuperacion_timbrado;
            public PDO $link;
            public int $registro_id = 42;
            public string $link_factura_timbra_xml = 'index.php?seccion=fc_factura&accion=timbra_xml';
            public array $llamadas = [];
            public ?Throwable $fallo = null;
            protected function consultar_intento_recuperacion(int $id): array
            {
                if ($this->fallo) throw $this->fallo;
                $this->llamadas[] = ['consultar', $id];
                return ['estado'=>'revision_requerida','intento'=>str_repeat('a',32)];
            }
            protected function reiniciar_intento_recuperacion(int $id, string $intento, int $usuario): array
            {
                if ($this->fallo) throw $this->fallo;
                $this->llamadas[] = ['reinicializar', $id, $intento, $usuario];
                return ['estado'=>'preparando','reinicializado'=>true];
            }
            protected function autorizar_excepcion_recuperacion(int $id, string $intento, int $usuario, string $motivo): array
            {
                if ($this->fallo) throw $this->fallo;
                $this->llamadas[] = ['autorizar_excepcion', $id, $intento, $usuario, $motivo];
                return ['estado'=>'preparando','excepcion_autorizada'=>true,'evidencia'=>['confirmado_no_emitido'=>false]];
            }
            public function procesar(array $post, array $server): array { return $this->procesar_recuperacion_timbrado($post,$server); }
        };
        $this->db = new RecuperacionAclPDO(); $this->ctl->link = $this->db;
        $_SESSION = ['usuario_id'=>8,'fc_recuperacion_csrf'=>str_repeat('c',64)];
        $_GET = []; $_POST = [];
    }
    protected function tearDown(): void
    {
        $contenido=file_get_contents($this->log);ini_set('error_log',$this->errorLogAnterior);unlink($this->log);
        self::assertStringNotContainsString('SECRET',$contenido);
    }
    private function post(array $datos = []): array
    {
        return $this->ctl->procesar(array_replace(['csrf'=>str_repeat('c',64),'recuperacion_operacion'=>'consultar'],$datos), ['REQUEST_METHOD'=>'POST']);
    }
    public function testMetodosNoPostNoConsultanPermisosNiIntentos(): void
    {
        foreach (['GET','HEAD','PUT','DELETE',''] as $metodo) {
            $r = $this->ctl->procesar(['recuperacion_operacion'=>'reinicializar'],['REQUEST_METHOD'=>$metodo]);
            self::assertSame(405,$r['codigo']); self::assertFalse($r['respuesta']['ok']);
        }
        self::assertSame([],$this->db->consultas); self::assertSame([],$this->ctl->llamadas);
    }
    public function testSinUsuarioAutenticadoNoConsultaAcl(): void
    {
        foreach ([null,0,-1] as $id) {
            $_SESSION['usuario_id']=$id; self::assertSame(403,$this->post()['codigo']);
        }
        self::assertSame([],$this->db->consultas); self::assertSame([],$this->ctl->llamadas);
    }
    public function testAclExigeUsuarioGrupoRelacionAccionYSeccionActivos(): void
    {
        self::assertSame(200,$this->post()['codigo']); [$sql,$params]=$this->db->consultas[0];
        foreach (["u.status='activo'","g.status='activo'","ag.status='activo'","a.status='activo'","s.status='activo'","a.seguridad='activo'","s.descripcion='fc_factura'","'lista','timbra_xml'"] as $clausula) self::assertStringContainsString($clausula,$sql);
        self::assertSame([8],$params);
    }
    public function testFaltaCualquieraDeLosDosPermisosDeniega(): void
    {
        foreach ([0,1,3] as $n) { $this->db->permisos=$n; self::assertSame(403,$this->post()['codigo']); }
        self::assertSame([],$this->ctl->llamadas);
    }
    public function testFalloAlPrepararOEjecutarAclDeniega(): void
    {
        $this->db->prepara=false; self::assertSame(403,$this->post()['codigo']);
        $this->db->prepara=true; $this->db->ejecuta=false; self::assertSame(403,$this->post()['codigo']);
        self::assertSame([],$this->ctl->llamadas);
    }
    public function testCsrfAusenteArrayVacioOIncorrectoNoInvocaServicio(): void
    {
        foreach ([null,[], '', 'otro'] as $token) self::assertSame(403,$this->post(['csrf'=>$token])['codigo']);
        unset($_SESSION['fc_recuperacion_csrf']); self::assertSame(403,$this->post()['codigo']);
        $_SESSION['fc_recuperacion_csrf']=[];self::assertSame(403,$this->post()['codigo']);
        self::assertSame([],$this->ctl->llamadas);
    }
    public function testOperacionInvalidaIncluyendoArraysNuncaInvocaServicio(): void
    {
        foreach ([null,[], '', 'timbrar', 'reiniciar', 1] as $op) self::assertSame(422,$this->post(['recuperacion_operacion'=>$op])['codigo']);
        self::assertSame([],$this->ctl->llamadas);
    }
    public function testFacturaInvalidaNoInvocaServicio(): void
    {
        foreach ([0,-1] as $id) {$this->ctl->registro_id=$id;self::assertSame(422,$this->post()['codigo']);}
        self::assertSame([],$this->ctl->llamadas);
    }
    public function testConsultarUsaFacturaDelControladorYNuncaDatosPost(): void
    {
        $r=$this->post(['registro_id'=>999,'factura_id'=>999,'usuario_id'=>999]);
        self::assertSame(200,$r['codigo']);self::assertTrue($r['respuesta']['ok']);self::assertSame([['consultar',42]],$this->ctl->llamadas);
    }
    public function testReinicioRequiereTokenDeIntentoEstrictoYConfirmacionExplicita(): void
    {
        foreach ([null,[], '', str_repeat('a',31),str_repeat('A',32),str_repeat('g',32),str_repeat('a',32)."\n"] as $token) {
            self::assertSame(422,$this->post(['recuperacion_operacion'=>'reinicializar','intento'=>$token,'confirmar'=>'1'])['codigo']);
        }
        foreach ([null,[], '',1,true,'01'] as $confirmacion) {
            self::assertSame(422,$this->post(['recuperacion_operacion'=>'reinicializar','intento'=>str_repeat('a',32),'confirmar'=>$confirmacion])['codigo']);
        }
        self::assertSame([],$this->ctl->llamadas);
    }
    public function testReinicioUsaUsuarioDeSesionYConservaTokenMostrado(): void
    {
        $r=$this->post(['recuperacion_operacion'=>'reinicializar','intento'=>str_repeat('b',32),'confirmar'=>'1','usuario_id'=>999,'factura_id'=>999]);
        self::assertSame(200,$r['codigo']);self::assertTrue($r['respuesta']['datos']['reinicializado']);
        self::assertSame([['reinicializar',42,str_repeat('b',32),8]],$this->ctl->llamadas);
    }
    public function testExcepcionesInternasNoFiltranSqlSecretosNiTrazas(): void
    {
        $this->db->falla=true;$r=$this->post();self::assertSame(409,$r['codigo']);self::assertStringNotContainsString('SECRET',json_encode($r));
        $this->db->falla=false;$this->ctl->fallo=new RuntimeException('SECRET PAC password SQL /ruta/privada');
        $r=$this->post();self::assertSame(409,$r['codigo']);self::assertFalse($r['respuesta']['ok']);self::assertStringNotContainsString('SECRET',json_encode($r));
    }
    public function testConfiguracionGeneraCsrfYNoSeExponeSinPermiso(): void
    {
        unset($_SESSION['fc_recuperacion_csrf']);$r=$this->ctl->configuracion_recuperacion_timbrado();
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/D',$r['csrf']);self::assertSame(42,$r['factura_id']);self::assertSame($r['csrf'],$_SESSION['fc_recuperacion_csrf']);
        $this->db->permisos=1;self::assertSame([],$this->ctl->configuracion_recuperacion_timbrado());
        $this->db->permisos=2;$this->ctl->registro_id=0;self::assertSame([],$this->ctl->configuracion_recuperacion_timbrado());
    }
    public function testConfiguracionFallaCerradaSinUrlOSiAclFalla(): void
    {
        $this->ctl->link_factura_timbra_xml='';self::assertSame([],$this->ctl->configuracion_recuperacion_timbrado());
        $this->db->falla=true;self::assertSame([],$this->ctl->configuracion_recuperacion_timbrado());
    }
    public function testTemplateOcultaHerramientaSinPermisoYEscapaConfiguracion(): void
    {
        $controlador=$this->ctl;$this->db->permisos=0;ob_start();include RAIZ_REPOSITORIO_PRUEBAS.'/templates/fc_factura/recuperacion_timbrado.php';$html=ob_get_clean();self::assertSame('',trim($html));
        $this->db->permisos=2;$this->ctl->link_factura_timbra_xml='index.php?x=</script><img src=x onerror=evil()>';
        ob_start();include RAIZ_REPOSITORIO_PRUEBAS.'/templates/fc_factura/recuperacion_timbrado.php';$html=ob_get_clean();
        self::assertStringNotContainsString('<img src=x',$html);self::assertStringContainsString('\\u003C',$html);
        preg_match('~data-recuperacion-config>(.*?)</script>~s',$html,$m);self::assertSame($this->ctl->link_factura_timbra_xml,json_decode($m[1],true)['url']);
        self::assertStringContainsString('aria-live="polite"',$html);self::assertStringContainsString('data-recuperacion-reiniciar disabled',$html);
    }
    public function testDispatchRealDeMarcadoresInvalidosNuncaCaeEnTimbrado(): void
    {
        foreach (['get','post_array','post_null','post_unknown'] as $caso) {
            $command=[PHP_BINARY,__DIR__.'/dispatch.php',RAIZ_REPOSITORIO_PRUEBAS,$caso];
            $pipes=[];$proc=proc_open($command,[1=>['pipe','w'],2=>['pipe','w']],$pipes);self::assertIsResource($proc);
            $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$code=proc_close($proc);
            self::assertSame(0,$code,$caso.': '.$err);$data=json_decode($out,true,512,JSON_THROW_ON_ERROR);self::assertFalse($data['ok']);self::assertStringNotContainsString('TIMBRADO_PROHIBIDO',$out.$err);
        }
    }
    private function excepcional(array $cambios = []): array
    {
        return $this->post(array_replace(['recuperacion_operacion'=>'autorizar_excepcion','intento'=>str_repeat('a',32),
            'confirmar'=>'1','aceptar_riesgo'=>'1','motivo'=>'Revisión externa documentada por el administrador.'],$cambios));
    }
    public function testExcepcionRequierePermisoEspecificoAdemasDeListaYTimbrar(): void
    {
        self::assertSame(403,$this->excepcional()['codigo']);self::assertSame([],$this->ctl->llamadas);
        $this->db->permisosExcepcion=3;$this->db->permisos=1;
        self::assertSame(403,$this->excepcional()['codigo']);self::assertSame([],$this->ctl->llamadas);
    }
    public function testConfiguracionExponeFlagExcepcionalSoloConTercerPermisoActivo(): void
    {
        self::assertFalse($this->ctl->configuracion_recuperacion_timbrado()['permite_excepcion']);
        $this->db->permisosExcepcion=3;self::assertTrue($this->ctl->configuracion_recuperacion_timbrado()['permite_excepcion']);
        $query=$this->db->consultas[array_key_last($this->db->consultas)][0];
        foreach(["'lista','timbra_xml','autoriza_reintento'","u.status='activo'","g.status='activo'","ag.status='activo'","a.status='activo'","s.status='activo'","a.seguridad='activo'"]as$clause)self::assertStringContainsString($clause,$query);
    }
    public function testExcepcionRechazaMotivoIncompletoExtensoNoTextoOControl(): void
    {
        $this->db->permisosExcepcion=3;
        foreach([null,[], '',str_repeat('a',19),str_repeat('a',401),str_repeat('a',20)."\0",str_repeat('a',20)."\xFF",str_repeat('a',20)."\n",str_repeat('a',20)."\t",str_repeat('a',20)."\u{200B}",str_repeat('a',20)."\u{2028}"]as$motivo)self::assertSame(422,$this->excepcional(['motivo'=>$motivo])['codigo']);
        self::assertSame([],$this->ctl->llamadas);
    }
    public function testExcepcionRechazaConfirmacionesYTokenIntentoNoEstrictos(): void
    {
        $this->db->permisosExcepcion=3;
        foreach([null,[],1,true,'01','']as$v){self::assertSame(422,$this->excepcional(['aceptar_riesgo'=>$v])['codigo']);self::assertSame(422,$this->excepcional(['confirmar'=>$v])['codigo']);}
        foreach([null,[],str_repeat('a',31),str_repeat('A',32),str_repeat('a',32)."\n"]as$v)self::assertSame(422,$this->excepcional(['intento'=>$v])['codigo']);
        self::assertSame([],$this->ctl->llamadas);
    }
    public function testCsrfExcepcionalVacioOFormatoNoValidoSiempreDeniega(): void
    {
        $this->db->permisosExcepcion=3;
        foreach(['',str_repeat('z',64),str_repeat('a',63)]as$v){$_SESSION['fc_recuperacion_csrf']=$v;self::assertSame(403,$this->excepcional(['csrf'=>$v])['codigo']);}
        self::assertSame([],$this->ctl->llamadas);
    }
    public function testExcepcionUsaUsuarioFacturaYTokenAutoritativosSinConfirmarNoEmision(): void
    {
        $this->db->permisosExcepcion=3;$motivo='Revisión externa realizada; se acepta el riesgo de duplicidad.';
        $r=$this->excepcional(['motivo'=>'  '.$motivo.'  ','usuario_id'=>999,'factura_id'=>999]);
        self::assertSame(200,$r['codigo']);self::assertTrue($r['respuesta']['datos']['excepcion_autorizada']);
        self::assertFalse($r['respuesta']['datos']['evidencia']['confirmado_no_emitido']);
        self::assertSame([['autorizar_excepcion',42,str_repeat('a',32),8,$motivo]],$this->ctl->llamadas);
    }
    public function testExcepcionConTokenObsoletoRetornaErrorYNoSimulaExito(): void
    {
        $this->db->permisosExcepcion=3;$this->ctl->fallo=new InvalidArgumentException('El intento cambió. Actualiza la revisión.');
        $r=$this->excepcional();self::assertSame(422,$r['codigo']);self::assertFalse($r['respuesta']['ok']);self::assertArrayNotHasKey('datos',$r['respuesta']);
    }
    public function testAccionPublicaExcepcionalNuncaInvocaTimbradoInclusoSinMarcador(): void
    {
        $source=RAIZ_REPOSITORIO_PRUEBAS.'/controllers/_recuperacion_timbrado.php';
        $code='require '.var_export($source,true).';$_SESSION=[];$_SERVER["REQUEST_METHOD"]="POST";$_POST=[];$c=new class{use \gamboamartin\facturacion\controllers\_recuperacion_timbrado;public int $registro_id=42;public function timbra_xml(){echo "TIMBRADO_PROHIBIDO";}};$c->autoriza_reintento(false,false);';
        $pipes=[];$p=proc_open([PHP_BINARY,'-r',$code],[1=>['pipe','w'],2=>['pipe','w']],$pipes);self::assertIsResource($p);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);self::assertSame(0,proc_close($p),$err);self::assertFalse(json_decode($out,true,512,JSON_THROW_ON_ERROR)['ok']);self::assertStringNotContainsString('TIMBRADO_PROHIBIDO',$out.$err);
    }

}
