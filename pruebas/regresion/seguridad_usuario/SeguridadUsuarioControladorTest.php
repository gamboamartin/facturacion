<?php
declare(strict_types=1);
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\TestCase;
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SeguridadUsuarioControladorTest extends TestCase
{
    private function preparar(string $accion='alta_bd'):array {
        require __DIR__.'/soporte_controlador.php';
        require dirname(__DIR__,3).'/orm/_seguridad_experiencia.php';
        require dirname(__DIR__,3).'/orm/_seguridad_usuario_formulario.php';
        require dirname(__DIR__,3).'/controllers/controlador_adm_usuario.php';
        $_SESSION=['usuario_id'=>4];$_GET=['accion'=>$accion];$_SERVER['REQUEST_METHOD']='POST';
        $_POST=array_fill_keys(\gamboamartin\facturacion\models\_seguridad_usuario_formulario::CAMPOS,'dato');$_POST['adm_grupo_id']='7';$_POST['password']='  Clave QA  ';$_POST['csrf']=\gamboamartin\facturacion\models\_seguridad_usuario_formulario::csrf();$_POST['seguridad_formulario']='1';
        $db=new UsuarioPDO();$ctl=new \gamboamartin\facturacion\controllers\controlador_adm_usuario($db);return [$db,$ctl];
    }
    public function testConstructorHeredadoNoRecibePasswordNiCsrfYPostSeRestaura():void { [$db,$ctl]=$this->preparar();$captura=\gamboamartin\acl\controllers\controlador_adm_usuario::$constructorPost;self::assertArrayNotHasKey('password',$captura);self::assertArrayNotHasKey('csrf',$captura);self::assertSame('  Clave QA  ',$_POST['password']);self::assertArrayNotHasKey('password',$_SESSION['registro_en_proceso']['adm_usuario']); }
    public function testAltaDelegaSoloCamposYRetornaIdSinHash():void { [$db,$ctl]=$this->preparar();$_POST['root']='activo';$r=$ctl->alta_bd(false,false);self::assertSame(['ok'=>true,'usuario_id'=>81,'mensaje'=>'Usuario creado. Ya puedes revisar su perfil de acceso.'],$r);self::assertSame('  Clave QA  ',\gamboamartin\acl\controllers\controlador_adm_usuario::$escrituras[0]['password']);self::assertArrayNotHasKey('root',\gamboamartin\acl\controllers\controlador_adm_usuario::$escrituras[0]);self::assertStringNotContainsString('hash-no-publicar',json_encode([$r,$_SESSION]));self::assertArrayNotHasKey('password',$_POST); }
    public function testAclRevocadoNoInvocaEscritura():void { [$db,$ctl]=$this->preparar();$db->permitir=false;$r=$ctl->alta_bd(false,false);self::assertFalse($r['ok']);self::assertSame([],\gamboamartin\acl\controllers\controlador_adm_usuario::$escrituras);self::assertArrayNotHasKey('seguridad_usuario_captura',$_SESSION); }
    public function testCsrfInvalidoNoInvocaEscritura():void { [$db,$ctl]=$this->preparar();$_POST['csrf']='distinto';self::assertFalse($ctl->alta_bd(false,false)['ok']);self::assertSame([],\gamboamartin\acl\controllers\controlador_adm_usuario::$escrituras); }
    public function testGetConTokenNoInvocaEscritura():void { [$db,$ctl]=$this->preparar();$_SERVER['REQUEST_METHOD']='GET';self::assertFalse($ctl->alta_bd(false,false)['ok']);self::assertSame([],\gamboamartin\acl\controllers\controlador_adm_usuario::$escrituras); }
    public function testFlagApagadaConservaDelegacionLegacy():void { [$db,$ctl]=$this->preparar();\config\generales::$habilitar=false;$_POST=['legacy'=>'valor'];$r=$ctl->alta_bd(false,false);self::assertSame(81,$r->registro_id);self::assertSame([['legacy'=>'valor']],\gamboamartin\acl\controllers\controlador_adm_usuario::$escrituras); }
    public function testFalloModeloSoloRecuperaCamposNoSecretos():void { [$db,$ctl]=$this->preparar();\gamboamartin\acl\controllers\controlador_adm_usuario::$fallar=true;$r=$ctl->alta_bd(false,false);self::assertFalse($r['ok']);self::assertSame('dato',$_SESSION['seguridad_usuario_captura']['datos']['user']);self::assertStringNotContainsString('Clave QA',json_encode($_SESSION));self::assertStringNotContainsString('hash-no-publicar',json_encode($_SESSION)); }
    public function testEdicionGrupoInactivoActualSeConservaPeroOtroRechaza():void { [$db,$ctl]=$this->preparar('modifica_bd');$db->grupoStatus='inactivo';self::assertTrue($ctl->modifica_bd(false,false)['ok']);$_POST['password']='';$_POST['csrf']=\gamboamartin\facturacion\models\_seguridad_usuario_formulario::csrf();$db->grupoActual=8;self::assertFalse($ctl->modifica_bd(false,false)['ok']);self::assertCount(1,\gamboamartin\acl\controllers\controlador_adm_usuario::$escrituras); }
    public function testTransaccionAjenaNoSeConfirmaNiRevierte():void { [$db,$ctl]=$this->preparar();$db->tx=true;self::assertFalse($ctl->alta_bd(false,false)['ok']);self::assertTrue($db->tx);self::assertSame(0,$db->commits);self::assertSame(0,$db->rollbacks);self::assertSame([],\gamboamartin\acl\controllers\controlador_adm_usuario::$escrituras); }
    public function testFalloInicioTransaccionNoEscribe():void { [$db,$ctl]=$this->preparar();$db->inicioFalla=true;self::assertFalse($ctl->alta_bd(false,false)['ok']);self::assertSame([],\gamboamartin\acl\controllers\controlador_adm_usuario::$escrituras);self::assertSame(0,$db->commits); }
    public function testFalloModeloRevierteTransaccionPropia():void { [$db,$ctl]=$this->preparar();\gamboamartin\acl\controllers\controlador_adm_usuario::$fallar=true;self::assertFalse($ctl->alta_bd(false,false)['ok']);self::assertSame(0,$db->commits);self::assertSame(1,$db->rollbacks);self::assertFalse($db->tx); }
    public function testCommitInciertoNoOfreceRepetirNiGuardaCaptura():void { [$db,$ctl]=$this->preparar();$db->commitIncierto=true;$r=$ctl->alta_bd(false,false);self::assertFalse($r['ok']);self::assertStringContainsString('Consulta la lista',$r['mensaje']);self::assertStringNotContainsString('Vuelve a intentarlo',$r['mensaje']);self::assertArrayNotHasKey('seguridad_usuario_captura',$_SESSION);self::assertSame(0,$db->rollbacks); }
    public function testNavegacionSePreparaAntesDeEscribir():void { [$db,$ctl]=$this->preparar();$db->navegacionFalla=true;self::assertFalse($ctl->alta_bd(false,false)['ok']);self::assertSame([],\gamboamartin\acl\controllers\controlador_adm_usuario::$escrituras);self::assertSame(1,$db->rollbacks); }
    public function testAltaConfirmadaNoConsultaNadaPostCommit():void { [$db,$ctl]=$this->preparar();self::assertTrue($ctl->alta_bd(false,false)['ok']);self::assertSame(1,$db->commits);self::assertSame(0,$db->queriesPostCommit); }
}
