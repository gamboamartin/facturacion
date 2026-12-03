<?php
declare(strict_types=1);
use PHPUnit\Framework\TestCase;
use gamboamartin\errores\errores;
use gamboamartin\facturacion\models\{_correos_cliente,com_email_cte,datos_adicionales_com_cliente_artistik};
use gamboamartin\facturacion\controllers\controlador_com_cliente;
use gamboamartin\comercial\controllers\controlador_com_cliente as PadreCliente;
final class CorreosAltaClienteTest extends TestCase {
 private controlador_com_cliente $ctl;
 private CorreosModeloPDO $db;
 protected function setUp():void {
  require __DIR__.'/soporte_alta_cliente.php';
  require RAIZ_REPOSITORIO_PRUEBAS.'/orm/_correos_cliente.php';
  require RAIZ_REPOSITORIO_PRUEBAS.'/controllers/controlador_com_cliente.php';
  $this->db=new CorreosModeloPDO();$this->db->emails=[];
  $this->ctl=(new ReflectionClass(controlador_com_cliente::class))->newInstanceWithoutConstructor();
  $this->ctl->link=$this->db;$this->ctl->errores=new errores();
  $_SESSION=['usuario_id'=>8,'cliente_correo_token'=>'TOKEN-QA'];$_GET=[];
  $_POST=['razon_social'=>'Cliente ficticio','cliente_correos_alta'=>[' QA@EXAMPLE.INVALID ','','otro@example.invalid'],'cliente_correo_token'=>'TOKEN-QA'];
  $_FILES=['documento'=>['name'=>'','error'=>UPLOAD_ERR_NO_FILE]];
  $_SERVER['REQUEST_METHOD']='POST';http_response_code(200);
 }
 private function rechazaAntesDeAlta():void {$r=$this->ctl->alta_bd(false,false);self::assertTrue($r['error']);self::assertSame([],PadreCliente::$altas);self::assertArrayNotHasKey(200,$this->db->clientes);self::assertSame([],com_email_cte::$escrituras);}
 public function testAltaConCorreosNormalizadosEsAtomica():void {$r=$this->ctl->alta_bd(false,false);self::assertSame(200,$r->registro_id);self::assertSame(1,$this->db->commits);self::assertCount(2,$this->db->emails);foreach($this->db->emails as$email)self::assertSame(200,$email['com_cliente_id']);self::assertSame('qa@example.invalid',array_values($this->db->emails)[0]['descripcion']);self::assertArrayHasKey(200,$this->db->sucursales);}
 public function testCamposCorreoNoLleganAlModeloClienteNiCambianCif():void {$_FILES['documento']=['name'=>'cif-ficticia.pdf','tmp_name'=>'/sin-documento-real','error'=>UPLOAD_ERR_NO_FILE];$_POST['com_cliente_id']=999;$this->ctl->alta_bd(false,false);$native=PadreCliente::$altas[0];self::assertArrayNotHasKey('cliente_correos_alta',$native['post']);self::assertArrayNotHasKey('cliente_correo_token',$native['post']);self::assertSame($_FILES,$native['files']);foreach($this->db->emails as$email)self::assertSame(200,$email['com_cliente_id']);}
 public function testAltaLegacySinCampoCorreoMantieneFlujoNativo():void {unset($_POST['cliente_correos_alta'],$_POST['cliente_correo_token']);$r=$this->ctl->alta_bd(false,false);self::assertSame(200,$r->registro_id);self::assertCount(1,PadreCliente::$altas);self::assertSame([],com_email_cte::$escrituras);self::assertSame(0,$this->db->commits);}
 public function testAltaConCamposVaciosNoExigePermisoNiTokenNuevo():void {$_POST['cliente_correos_alta']=['','  '];unset($_POST['cliente_correo_token']);$this->db->permisos=[];$r=$this->ctl->alta_bd(false,false);self::assertSame(200,$r->registro_id);self::assertCount(1,PadreCliente::$altas);self::assertSame([],com_email_cte::$escrituras);}
 public function testAltaConCorreosRequierePost():void {$_SERVER['REQUEST_METHOD']='GET';$this->rechazaAntesDeAlta();self::assertSame(403,http_response_code());}
 public function testAltaConCorreosRequiereAmbosPermisos():void {foreach([['correo'=>true],['guarda_correo_bd'=>true],[]]as$p){$this->db->permisos=$p;$_POST['cliente_correos_alta']=['qa@example.invalid'];$_POST['cliente_correo_token']='TOKEN-QA';$this->rechazaAntesDeAlta();self::assertSame(403,http_response_code());}}
 public function testAltaConCorreosRechazaTokensInvalidos():void {foreach([null,'',[], 'OTRO']as$token){$_POST['cliente_correos_alta']=['qa@example.invalid'];$_POST['cliente_correo_token']=$token;$this->rechazaAntesDeAlta();}}
 public function testListaDuplicadaOMalformadaNoCreaCliente():void {foreach([[' QA@EXAMPLE.INVALID ','qa@example.invalid'],['sin-arroba'],[['qa@example.invalid']],'qa@example.invalid',array_fill(0,11,'qa@example.invalid')]as$list){$_POST['cliente_correos_alta']=$list;$_POST['cliente_correo_token']='TOKEN-QA';$this->rechazaAntesDeAlta();}}
 public function testFalloSegundoCorreoRevierteClienteSucursalYPrimerCorreoAntesArtistik():void {\config\generales::$datos_adicionales_com_cliente=true;$_POST['fecha_cumpleanos']='2000-01-01';com_email_cte::$fallarAlta=2;$r=$this->ctl->alta_bd(false,false);self::assertTrue($r['error']);self::assertSame(1,$this->db->rollbacks);self::assertArrayNotHasKey(200,$this->db->clientes);self::assertSame([],$this->db->sucursales);self::assertSame([],$this->db->emails);self::assertSame([],datos_adicionales_com_cliente_artistik::$altas);}
 public function testFalloClienteRevierteYNoIntentaCorreos():void {PadreCliente::$fallar=true;$r=$this->ctl->alta_bd(false,false);self::assertTrue($r['error']);self::assertArrayNotHasKey(200,$this->db->clientes);self::assertSame([],com_email_cte::$escrituras);self::assertSame(1,$this->db->rollbacks);}
 public function testTransaccionExternaExitosaSigueBajoControlDelCaller():void {$this->db->beginTransaction();$this->ctl->alta_bd(false,false);self::assertTrue($this->db->inTransaction());self::assertSame(0,$this->db->commits);self::assertArrayHasKey(200,$this->db->clientes);$this->db->rollBack();self::assertArrayNotHasKey(200,$this->db->clientes);self::assertSame([],$this->db->emails);}
 public function testFalloEnTransaccionExternaConservaTrabajoPrevio():void {$this->db->beginTransaction();$this->db->clientes[99]=['id'=>99];com_email_cte::$fallarAlta=2;$r=$this->ctl->alta_bd(false,false);self::assertTrue($r['error']);self::assertTrue($this->db->inTransaction());self::assertArrayHasKey(99,$this->db->clientes);self::assertArrayNotHasKey(200,$this->db->clientes);self::assertSame([],$this->db->emails);self::assertSame(0,$this->db->rollbacks);}
 public function testParserPermiteDiezDireccionesEIgnoraVacios():void {$r=[];for($n=0;$n<10;$n++)$r[]='qa'.$n.'@example.invalid';self::assertSame($r,_correos_cliente::direcciones_alta($r));self::assertSame([],_correos_cliente::direcciones_alta(['',' ']));}
 public function testArtistikSinCorreoConservaDatosAdicionales():void {\config\generales::$datos_adicionales_com_cliente=true;$_POST['cliente_correos_alta']=[];$_POST['horario']='QA';$_POST['fecha_cumpleanos']='';$r=$this->ctl->alta_bd(false,false);self::assertSame(200,$r->registro_id);self::assertSame('QA',datos_adicionales_com_cliente_artistik::$altas[0]['horario']);self::assertArrayNotHasKey('horario',PadreCliente::$altas[0]['post']);}
}
