<?php
declare(strict_types=1);
use PHPUnit\Framework\TestCase;
use gamboamartin\errores\errores;
use gamboamartin\facturacion\models\_correos_cliente;
use gamboamartin\facturacion\controllers\controlador_com_cliente;

final class CorreosClienteControladorTest extends TestCase {
    private controlador_com_cliente $ctl;
    private CorreoAclPDO $db;
    protected function setUp(): void {
        require __DIR__.'/soporte_controlador.php';
        require RAIZ_REPOSITORIO_PRUEBAS.'/controllers/controlador_com_cliente.php';
        $this->db=new CorreoAclPDO();
        $this->ctl=(new ReflectionClass(controlador_com_cliente::class))->newInstanceWithoutConstructor();
        $this->ctl->link=$this->db;$this->ctl->errores=new errores();$this->ctl->registro_id=71;
        $_SESSION=['usuario_id'=>8,'cliente_correo_token'=>'TOKEN-QA'];
        $_GET=['registro_id'=>71,'session_id'=>'QA','adm_menu_id'=>'41'];
        $_POST=['cliente_correo_token'=>'TOKEN-QA','operacion'=>'alta','direccion'=>'qa@example.invalid'];
        $_SERVER['REQUEST_METHOD']='POST';http_response_code(200);errores::$error=false;
    }
    private function autorizar(): void {$this->db->permisos=['correo'=>true,'guarda_correo_bd'=>true];}
    private function denegado(mixed $r): void {self::assertTrue($r['error']);self::assertSame(403,http_response_code());self::assertSame([],_correos_cliente::$llamadas);}
    public function testConsultaSinSesionNoConsultaDatos(): void {unset($_SESSION['usuario_id']);$this->denegado($this->ctl->correo(false,true));self::assertSame([],$this->db->consultas);}
    public function testConsultaSinPermisoNoConsultaCliente(): void {$this->denegado($this->ctl->correo(false,true));self::assertCount(1,$this->db->consultas);}
    public function testAclExigeTodasLasEntidadesActivas(): void {$this->ctl->correo(false,true);[$sql,$params]=$this->db->consultas[0];foreach(["u.status='activo'","g.status='activo'","p.status='activo'","a.status='activo'","a.seguridad='activo'","s.status='activo'","s.descripcion='com_cliente'"]as$clause)self::assertStringContainsString($clause,$sql);self::assertSame([8,'correo'],$params);}
    public function testConsultaSoloLeeClienteYGestionNoImplicaEscritura(): void {$this->db->permisos=['correo'=>true];$r=$this->ctl->correo(false,true);self::assertInstanceOf(stdClass::class,$r);self::assertSame([['cliente',71],['listar',71]],_correos_cliente::$llamadas);self::assertFalse($this->ctl->cliente_correo_puede_guardar);self::assertSame('TOKEN-QA',$this->ctl->cliente_correo_token);self::assertStringContainsString('accion=lista',$this->ctl->cliente_correo_volver);}
    public function testConsultaGeneraTokenYConservaContextoUrl(): void {$this->autorizar();unset($_SESSION['cliente_correo_token']);$this->ctl->correo(false,true);self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/',$this->ctl->cliente_correo_token);self::assertSame($_SESSION['cliente_correo_token'],$this->ctl->cliente_correo_token);parse_str(parse_url($this->ctl->link_guardar_correo_bd,PHP_URL_QUERY),$q);self::assertSame(['seccion'=>'com_cliente','accion'=>'guarda_correo_bd','registro_id'=>'71','session_id'=>'QA','adm_menu_id'=>'41'],$q);}
    public function testFeedbackEsPorClienteYSeConsumeUnaVez(): void {$this->autorizar();$_SESSION['cliente_correo_feedback']=[71=>['error'=>'Fallo <img>'],72=>['exito'=>'Otro cliente']];$this->ctl->correo(false,true);self::assertSame('Fallo <img>',$this->ctl->cliente_correo_error);self::assertArrayNotHasKey(71,$_SESSION['cliente_correo_feedback']);self::assertArrayHasKey(72,$_SESSION['cliente_correo_feedback']);}
    public function testEscrituraRechazaGetSinInvocarModelo(): void {$this->autorizar();$_SERVER['REQUEST_METHOD']='GET';$this->denegado($this->ctl->guarda_correo_bd(false,true));}
    public function testEscrituraRequiereAmbosPermisos(): void {foreach([['correo'=>true],['guarda_correo_bd'=>true],[]]as$permisos){$this->db->permisos=$permisos;$this->denegado($this->ctl->guarda_correo_bd(false,true));}}
    public function testEscrituraRechazaTokenAusenteIncorrectoYArray(): void {$this->autorizar();foreach([null,'OTRO',[]]as$token){$_POST['cliente_correo_token']=$token;$this->denegado($this->ctl->guarda_correo_bd(false,true));}}
    public function testEscrituraRechazaTokenDeSesionAusenteYArray(): void {$this->autorizar();foreach([null,[]]as$token){$_SESSION['cliente_correo_token']=$token;$this->denegado($this->ctl->guarda_correo_bd(false,true));}}
    public function testTokensVaciosNoPermitenEscritura(): void {$this->autorizar();$_SESSION['cliente_correo_token']='';$_POST['cliente_correo_token']='';$this->denegado($this->ctl->guarda_correo_bd(false,true));}
    public function testContextoClienteAutoritativoIgnoraClienteInyectado(): void {$this->autorizar();$_POST+=['registro_id'=>999,'com_cliente_id'=>999,'usuario_id'=>999];$r=$this->ctl->guarda_correo_bd(false,true);self::assertInstanceOf(stdClass::class,$r);self::assertSame('guardar',_correos_cliente::$llamadas[0][0]);self::assertSame(71,_correos_cliente::$llamadas[0][1]);}
    public function testModeloRechazaDatosYRetornaErrorSinRedireccionWs(): void {$this->autorizar();_correos_cliente::$fallar=true;$r=$this->ctl->guarda_correo_bd(false,true);self::assertTrue($r['error']);self::assertSame('Datos de prueba inválidos.',$r['mensaje']);self::assertCount(1,_correos_cliente::$llamadas);}
}
