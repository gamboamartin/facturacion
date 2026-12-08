<?php
declare(strict_types=1);
use PHPUnit\Framework\TestCase;
use gamboamartin\facturacion\models\_seguridad_permisos;
use gamboamartin\facturacion\models\_seguridad_experiencia;
use gamboamartin\facturacion\models\_seguridad_auditoria;
require_once dirname(__DIR__,3).'/orm/_seguridad_experiencia.php';
require_once dirname(__DIR__,3).'/orm/_seguridad_permisos.php';
require_once dirname(__DIR__,3).'/orm/_seguridad_auditoria.php';
final class SeguridadPermisosTest extends TestCase {
 public function testFlagEsOptativoYBooleanoEstricto():void {foreach([null,false,0,1,'true','1'] as $v)self::assertFalse(_seguridad_experiencia::habilitada((object)['seguridad_experiencia'=>$v]));self::assertTrue(_seguridad_experiencia::habilitada((object)['seguridad_experiencia'=>true]));}
 public function testDeltaConservaBooleanosYOrdenaIdentificadores():void {self::assertSame([['accion_id'=>2,'habilitar'=>false],['accion_id'=>9,'habilitar'=>true]],_seguridad_permisos::cambios([['accion_id'=>9,'habilitar'=>true],['accion_id'=>'2','habilitar'=>false]]));}
 public function testRechazaDuplicadosSinConsultarBase():void {$this->expectException(InvalidArgumentException::class);_seguridad_permisos::cambios([['accion_id'=>2,'habilitar'=>true],['accion_id'=>2,'habilitar'=>false]]);}
 public function testRechazaValorAmbiguoSinConsultarBase():void {$this->expectException(InvalidArgumentException::class);_seguridad_permisos::cambios([['accion_id'=>2,'habilitar'=>'false']]);}
 public function testRechazaCamposInesperados():void {$this->expectException(InvalidArgumentException::class);_seguridad_permisos::cambios([['accion_id'=>2,'habilitar'=>true,'root'=>true]]);}
 public function testRechazaIdentificadoresNoEnteros():void {foreach([0,-1,true,1.2,'01','1e3','999999999999999999999999999']as$v){try{_seguridad_permisos::id($v);self::fail('Identificador inválido aceptado');}catch(InvalidArgumentException $e){self::assertSame(422,$e->getCode());}}}
 public function testUsuarioSesionNoAceptaCoercion():void {$_SESSION['usuario_id']='01';self::assertSame(0,_seguridad_experiencia::usuario_sesion());$_SESSION['usuario_id']='27';self::assertSame(27,_seguridad_experiencia::usuario_sesion());unset($_SESSION['usuario_id']);}
 public function testAuditoriaMantienePreparadoYConfirmaMismoContenido():void {$dir=sys_get_temp_dir().'/qa-seguridad-'.bin2hex(random_bytes(8));mkdir($dir,0700);try{$a=new _seguridad_auditoria($dir);$r=['operacion'=>str_repeat('a',32),'usuario_id'=>2,'cambios'=>[['accion_id'=>7,'habilitar'=>true]]];$a->guardar($r+['estado'=>'PREPARADO']);$paths=glob($dir.'/*.json');self::assertCount(1,$paths);self::assertSame('PREPARADO',json_decode(file_get_contents($paths[0]),true)['estado']);$a->guardar($r+['estado'=>'APLICADO']);self::assertSame('APLICADO',json_decode(file_get_contents($paths[0]),true)['estado']);self::assertSame(0600,fileperms($paths[0])&0777);}finally{foreach(glob($dir.'/*')as$p)unlink($p);rmdir($dir);}}
 public function testAuditoriaRechazaDirectorioPublicamenteLegible():void {$dir=sys_get_temp_dir().'/qa-seguridad-'.bin2hex(random_bytes(8));mkdir($dir,0755);try{$this->expectException(RuntimeException::class);new _seguridad_auditoria($dir);}finally{rmdir($dir);}}
}
