<?php
declare(strict_types=1);
use PHPUnit\Framework\TestCase;
use gamboamartin\facturacion\models\_seguridad_usuario_formulario as Formulario;
require_once dirname(__DIR__,3).'/orm/_seguridad_usuario_formulario.php';

final class SeguridadUsuarioFormularioTest extends TestCase
{
    protected function setUp():void { $_SESSION=[]; }
    private function post():array { return array_fill_keys(Formulario::CAMPOS,'dato')+['csrf'=>Formulario::csrf(),'seguridad_formulario'=>'1']; }
    public function testTokenSeGeneraYSeConservaEntreFormularios():void { $a=Formulario::csrf();self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/D',$a);self::assertSame($a,Formulario::csrf()); }
    public function testTokenInvalidoEnSesionSeReemplaza():void { $_SESSION['seguridad_administracion_csrf']='invalido';self::assertNotSame('invalido',Formulario::csrf()); }
    public function testPostConservaPasswordExactaYDescartaColumnasAjena():void { $p=$this->post();$p['adm_grupo_id']='7';$p['password']='  clave de prueba  ';$p['root']='activo';$p['status']='inactivo';$r=Formulario::validar_post($p,'POST');self::assertSame('  clave de prueba  ',$r['password']);self::assertSame(Formulario::CAMPOS,array_keys($r)); }
    public function testGetNoPermiteEscrituraAunqueTokenValido():void { $this->expectExceptionCode(405);Formulario::validar_post($this->post(),'GET'); }
    public function testTokenDistintoRechazaAntesDeCampos():void { $p=$this->post();$p['csrf']=str_repeat('b',64);$this->expectExceptionCode(403);Formulario::validar_post($p,'POST'); }
    public function testMarcadorAusenteRechazaFormularioTruncado():void { $p=$this->post();unset($p['seguridad_formulario']);$this->expectExceptionCode(422);Formulario::validar_post($p,'POST'); }
    public function testCampoAusenteNoSeInterpretaComoVacio():void { $p=$this->post();unset($p['password']);$this->expectExceptionCode(422);Formulario::validar_post($p,'POST'); }
    public function testCampoArrayNoAlcanzaElModelo():void { $p=$this->post();$p['email']=['correo'];$this->expectExceptionCode(422);Formulario::validar_post($p,'POST'); }
    public function testGrupoOverflowNoSeConvierteEnOtroIdentificador():void { $p=$this->post();$p['adm_grupo_id']=str_repeat('9',40);$this->expectExceptionCode(422);Formulario::validar_post($p,'POST'); }
    public function testSesionSoloConservaDatosNoSecretosDeUsuario():void { $_SESSION=['registro_en_proceso'=>['adm_usuario'=>['user'=>'QA','password'=>'secreto','csrf'=>'token','root'=>'activo'],'otra'=>['password'=>'ajena']]];Formulario::limpiar_sesion();self::assertSame('QA',$_SESSION['registro_en_proceso']['adm_usuario']['user']);self::assertArrayNotHasKey('password',$_SESSION['registro_en_proceso']['adm_usuario']);self::assertArrayNotHasKey('csrf',$_SESSION['registro_en_proceso']['adm_usuario']);self::assertSame(['password'=>'ajena'],$_SESSION['registro_en_proceso']['otra']); }
    public function testDtoDomReconoceComillasYEntidadesPeroNuncaHash():void { $inputs=(object)['user'=>"<input name='user' value='A &amp; B' required maxlength='90'>",'adm_grupo_id'=>"<select name='adm_grupo_id'><option value='7' selected>Perfil</option></select>",'password'=>"<input name='password' value='hash_secreto'>"]; $r=Formulario::campos($inputs,'modifica');self::assertSame('A & B',$r['usuario']['user']);self::assertSame('7',$r['usuario']['adm_grupo_id']);self::assertSame('',$r['usuario']['password']);self::assertFalse($r['campos']['password']['required']);self::assertTrue($r['campos']['user']['required']);self::assertSame('90',$r['campos']['user']['maxlength']); }
}
