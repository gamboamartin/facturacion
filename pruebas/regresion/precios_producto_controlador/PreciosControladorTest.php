<?php
declare(strict_types=1);
use PHPUnit\Framework\TestCase;
use gamboamartin\errores\errores;
use gamboamartin\facturacion\models\com_precio_producto_vigencia;

final class PreciosControladorTest extends TestCase {
    private object $ctl;
    private PrecioAclPDO $db;
    protected function setUp(): void {
        require __DIR__.'/soporte.php';
        require RAIZ_REPOSITORIO_PRUEBAS.'/orm/_precio_producto_vigente.php';
        require RAIZ_REPOSITORIO_PRUEBAS.'/controllers/_precios_producto.php';
        $this->db=new PrecioAclPDO();
        $this->ctl=new class($this->db) {
            use \gamboamartin\facturacion\controllers\_precios_producto;
            public int $registro_id=71;
            public errores $errores;
            public function __construct(public PDO $link){$this->errores=new errores();}
        };
        $_SESSION=['usuario_id'=>8,'precio_csrf_token'=>'TOKEN-QA'];
        $_GET=['registro_id'=>71,'session_id'=>'QA','adm_menu_id'=>'45'];
        $_SERVER['REQUEST_METHOD']='POST';
        $_POST=['ambito'=>'global','com_cliente_id'=>'','precio'=>'0','vigente_desde'=>'2026-12-02','vigente_hasta'=>'','precio_csrf_token'=>'TOKEN-QA'];
        errores::$error=false;http_response_code(200);
    }
    private function denegado(mixed $result): void {self::assertTrue($result['error']);self::assertSame(403,http_response_code());self::assertSame([],com_precio_producto_vigencia::$escrituras);}
    private function permiso(string $accion): void {$this->db->permisos[$accion]=true;}
    public function testConsultaSinSesionNoLeeProducto(): void {unset($_SESSION['usuario_id']);$this->denegado($this->ctl->aplicar_precio(false,true));self::assertSame([],$this->db->consultas);}
    public function testConsultaSinPermisoNoLeeProducto(): void {$this->denegado($this->ctl->aplicar_precio(false,true));self::assertCount(1,$this->db->consultas);}
    public function testAclFiltraUsuarioGrupoAccionYSeccionActivos(): void {$this->ctl->aplicar_precio(false,true);$sql=$this->db->consultas[0][0];foreach(["u.status='activo'","g.status='activo'","p.status='activo'","a.status='activo'","a.seguridad='activo'","s.status='activo'","s.descripcion='com_producto'"]as$clause)self::assertStringContainsString($clause,$sql);self::assertSame([8,'aplicar_precio'],$this->db->consultas[0][1]);}
    public function testConsultaNoEscribeYGeneraToken(): void {$this->permiso('aplicar_precio');unset($_SESSION['precio_csrf_token']);self::assertInstanceOf(stdClass::class,$this->ctl->aplicar_precio(false,true));self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/',$this->ctl->precio_csrf_token);self::assertSame($_SESSION['precio_csrf_token'],$this->ctl->precio_csrf_token);self::assertSame([],com_precio_producto_vigencia::$escrituras);self::assertFalse($this->ctl->puede_aplicar_precio);self::assertSame('',$this->ctl->button_volver_producto);}
    public function testConsultaConservaTokenYPermisosIndependientes(): void {$this->db->permisos=['aplicar_precio'=>true,'desactivar_precio_bd'=>true,'modifica'=>true];$_SESSION['precio_producto_feedback'][71]=['formulario'=>['ambito'=>'cliente','com_cliente_id'=>'21','precio'=>'37.50','vigente_desde'=>'2027-01-01','vigente_hasta'=>''],'mensaje'=>'Fallo <img src=x>'];$this->ctl->aplicar_precio(false,true);self::assertSame('Fallo <img src=x>',$this->ctl->precio_error);self::assertSame('37.50',$this->ctl->precio_formulario['precio']);self::assertArrayNotHasKey(71,$_SESSION['precio_producto_feedback']);self::assertSame('TOKEN-QA',$this->ctl->precio_csrf_token);self::assertFalse($this->ctl->puede_aplicar_precio);self::assertTrue($this->ctl->puede_desactivar_precio);self::assertStringContainsString('accion=modifica',$this->ctl->button_volver_producto);self::assertStringContainsString('registro_id=71',$this->ctl->link_aplicar_precio_bd);}
    public function testConsultaDtoHistorialRespetaAlcancesYEstado(): void {$this->db->permisos=['aplicar_precio'=>true,'desactivar_precio_bd'=>true];com_precio_producto_vigencia::$historial=[['id'=>3,'com_cliente_id'=>21,'status'=>'activo','vigente_desde'=>'2999-01-01','vigente_hasta'=>null,'precio'=>'3.00'],['id'=>4,'com_cliente_id'=>null,'status'=>'inactivo','vigente_desde'=>'2000-01-01','vigente_hasta'=>null,'precio'=>'4.00']];$this->ctl->aplicar_precio(false,true);[$a,$b]=$this->ctl->precio_contexto['historial'];self::assertSame('cliente',$a['ambito']);self::assertSame('Persona QA',$a['cliente_nombre']);self::assertSame('programado',$a['estado']);self::assertStringContainsString('precio_id=3',$a['url_desactivar']);self::assertSame('global',$b['ambito']);self::assertSame('inactivo',$b['estado']);self::assertSame('',$b['url_desactivar']);}
    public function testConsultaProductoAusenteNoEscribe(): void {$this->permiso('aplicar_precio');$this->db->producto=false;self::assertTrue($this->ctl->aplicar_precio(false,true)['error']);self::assertSame([],com_precio_producto_vigencia::$escrituras);}
    public function testEscrituraRequierePost(): void {$this->permiso('aplicar_precio_bd');$_SERVER['REQUEST_METHOD']='GET';$this->denegado($this->ctl->aplicar_precio_bd(false,true));}
    public function testEscrituraRequierePermisoPropioAunquePuedeConsultar(): void {$this->permiso('aplicar_precio');$this->denegado($this->ctl->aplicar_precio_bd(false,true));}
    public function testEscrituraSinTokenRechaza(): void {$this->permiso('aplicar_precio_bd');unset($_POST['precio_csrf_token']);$this->denegado($this->ctl->aplicar_precio_bd(false,true));}
    public function testEscrituraTokenIncorrectoOArrayRechaza(): void {$this->permiso('aplicar_precio_bd');foreach(['OTRO',['TOKEN-QA']]as$token){$_POST['precio_csrf_token']=$token;$this->denegado($this->ctl->aplicar_precio_bd(false,true));}}
    public function testEscrituraAmbitosInvalidosNoLlamaModelo(): void {$this->permiso('aplicar_precio_bd');foreach(['todos','',[]]as$ambito){$_POST['ambito']=$ambito;self::assertTrue($this->ctl->aplicar_precio_bd(false,true)['error']);}self::assertSame([],com_precio_producto_vigencia::$escrituras);}
    public function testClienteCeroNegativoArrayNoLlamaModelo(): void {$this->permiso('aplicar_precio_bd');$_POST['ambito']='cliente';foreach(['0','-1',[],null]as$cliente){$_POST['com_cliente_id']=$cliente;self::assertTrue($this->ctl->aplicar_precio_bd(false,true)['error']);}self::assertSame([],com_precio_producto_vigencia::$escrituras);}
    public function testGlobalNoAceptaClienteInyectado(): void {$this->permiso('aplicar_precio_bd');$_POST['com_cliente_id']='21';self::assertTrue($this->ctl->aplicar_precio_bd(false,true)['error']);self::assertSame([],com_precio_producto_vigencia::$escrituras);}
    public function testProductoYActorSonDelContextoNoDelPost(): void {$this->permiso('aplicar_precio_bd');$_POST+=['registro_id'=>999,'com_producto_id'=>999,'usuario_id'=>999];$this->ctl->aplicar_precio_bd(false,true);$row=com_precio_producto_vigencia::$escrituras[0]['aplicar'];self::assertSame(71,$row['com_producto_id']);self::assertSame(8,$row['usuario_id']);self::assertSame(null,$row['com_cliente_id']);self::assertSame('0',$row['precio']);self::assertSame(null,$row['vigente_hasta']);}
    public function testClienteValidoYFechasLleganSinRecalcular(): void {$this->permiso('aplicar_precio_bd');$_POST=array_replace($_POST,['ambito'=>'cliente','com_cliente_id'=>'21','precio'=>'37.50','vigente_desde'=>'2027-01-01','vigente_hasta'=>'2027-01-31']);$this->ctl->aplicar_precio_bd(false,true);$row=com_precio_producto_vigencia::$escrituras[0]['aplicar'];self::assertSame(21,$row['com_cliente_id']);self::assertSame('37.50',$row['precio']);self::assertSame('2027-01-31',$row['vigente_hasta']);}
    public function testDesactivarNoUsaPermisoDeAplicar(): void {$this->permiso('aplicar_precio_bd');$_GET['precio_id']=31;$this->denegado($this->ctl->desactivar_precio_bd(false,true));}
    public function testDesactivarRequierePostYToken(): void {$this->permiso('desactivar_precio_bd');$_GET['precio_id']=31;$_SERVER['REQUEST_METHOD']='GET';$this->denegado($this->ctl->desactivar_precio_bd(false,true));$_SERVER['REQUEST_METHOD']='POST';unset($_POST['precio_csrf_token']);$this->denegado($this->ctl->desactivar_precio_bd(false,true));}
    public function testDesactivarIdsInvalidosNoEscribe(): void {$this->permiso('desactivar_precio_bd');foreach([0,-1,[],null]as$id){$_GET['precio_id']=$id;self::assertTrue($this->ctl->desactivar_precio_bd(false,true)['error']);}self::assertSame([],com_precio_producto_vigencia::$escrituras);}
    public function testDesactivarProductoYActorAutoritativos(): void {$this->permiso('desactivar_precio_bd');$_GET['precio_id']='31';$_POST+=['precio_id'=>99,'com_producto_id'=>999,'usuario_id'=>999];$this->ctl->desactivar_precio_bd(false,true);self::assertSame([['desactivar'=>[31,71,8]]],com_precio_producto_vigencia::$escrituras);}
}
