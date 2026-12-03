<?php
declare(strict_types=1);
use base_movil\v1\proyectos\aguaban\sincronizacion;
use gamboamartin\facturacion\models\aguaban_lectura;
use gamboamartin\facturacion\models\aguaban_lectura_evidencia;
use PHPUnit\Framework\TestCase;
final class AutorizacionSyncTest extends TestCase {
 private SyncPDO$p;private sincronizacion$s;
 protected function setUp():void{
  require_once __DIR__.'/soporte.php';require_once RAIZ_REPOSITORIO_PRUEBAS.'/orm/_aguaban_ruta_acceso.php';require_once RAIZ_REPOSITORIO_PRUEBAS.'/api/base_movil/proyectos/aguaban/sincronizacion.php';
  $this->p=new SyncPDO();$this->s=new sincronizacion($this->p);aguaban_lectura::$altas=aguaban_lectura_evidencia::$altas=0;\gamboamartin\errores\errores::$error=false;$_SESSION=[];$_SERVER['REQUEST_METHOD']='POST';http_response_code(200);
 }
 private function call(string$n,array$a=[]):mixed{return(new ReflectionMethod($this->s,$n))->invokeArgs($this->s,$a);}
 private function lectura():array{return ['uuid'=>'LECTURA-QA','aguaban_toma_id'=>10,'lectura_actual'=>120,'fecha_lectura_campo'=>'2026-12-03 12:00:00'];}
 private function evidencia():array{return ['uuid'=>'EVIDENCIA-QA','tipo_evidencia'=>'foto','sha256_hash'=>str_repeat('a',64),'ruta_almacenamiento'=>'archivos/qa.jpg','tamano_bytes'=>123,'mimetype'=>'image/jpeg'];}
 private function proceso():array{return$this->call('procesa_lectura',[$this->lectura(),7,'2026-12-03 12:01:00','127.0.0.1',new aguaban_lectura($this->p),new aguaban_lectura_evidencia($this->p)]);}
 public function testAsignadoActivoPuedeCapturarConLecturasBloqueadas():void{$r=$this->proceso();self::assertSame(50,$r['aguaban_lectura_id']);self::assertSame(1,aguaban_lectura::$altas);foreach($this->p->sql as$q)self::assertStringContainsString('LOCK IN SHARE MODE',$q);}
 public function testOtraRutaDeniegaAntesLeerUuidOEscribir():void{$this->p->toma['adm_usuario_id']=9;try{$this->proceso();self::fail('Sin autorización');}catch(RuntimeException$e){self::assertSame(403,$e->getCode());}self::assertSame(0,aguaban_lectura::$altas);self::assertFalse((bool)array_filter($this->p->sql,fn($q)=>str_contains($q,'WHERE uuid=')));}
 public function testActorOGrupoInactivoDenegado():void{$this->p->activo=false;$this->expectExceptionCode(403);$this->proceso();}
 public function testTomaORutaInactivaDenegada():void{$this->p->toma=[];$this->expectExceptionCode(403);$this->proceso();}
 public function testRutaSinAsignacionDenegada():void{$this->p->toma['adm_usuario_id']=null;$this->expectExceptionCode(403);$this->proceso();}
 public function testAdminConPermisoActualPuedeOtraRuta():void{$this->p->adminActual=$this->p->guardAdmin=true;$this->p->toma['adm_usuario_id']=9;self::assertSame(50,$this->proceso()['aguaban_lectura_id']);}
 public function testSnapshotPermisoViejoNoAutorizaRevocado():void{$this->p->guardAdmin=true;$this->p->adminActual=false;$this->p->toma['adm_usuario_id']=9;$this->expectExceptionCode(403);$this->proceso();}
 public function testGuardCompartidoSigueSiendoObligatorio():void{$this->p->adminActual=true;$this->p->guardAdmin=false;$this->p->toma['adm_usuario_id']=9;$this->expectExceptionCode(403);$this->proceso();}
 public function testDuplicadoPropioRetornaIdSinInsertar():void{$this->p->lectura=['id'=>42,'aguaban_toma_id'=>10,'adm_usuario_id'=>7];$r=$this->proceso();self::assertSame(42,$r['aguaban_lectura_id']);self::assertTrue($r['duplicada']);self::assertSame(0,aguaban_lectura::$altas);}
 public function testUuidOtraTomaRetornaConflictoSinIdNiInsertar():void{$this->p->lectura=['id'=>42,'aguaban_toma_id'=>11,'adm_usuario_id'=>7];$r=$this->proceso();self::assertSame(409,$r['http_code']);self::assertArrayNotHasKey('aguaban_lectura_id',$r);self::assertSame(0,aguaban_lectura::$altas);}
 public function testUuidOtroActorRetornaConflicto():void{$this->p->lectura=['id'=>42,'aguaban_toma_id'=>10,'adm_usuario_id'=>9];self::assertSame(409,$this->proceso()['http_code']);self::assertSame(0,aguaban_lectura::$altas);}
 public function testAdminSupervisaDuplicadoSinCambiarAutor():void{$this->p->adminActual=$this->p->guardAdmin=true;$this->p->lectura=['id'=>42,'aguaban_toma_id'=>10,'adm_usuario_id'=>9];self::assertSame(42,$this->proceso()['aguaban_lectura_id']);self::assertSame(0,aguaban_lectura::$altas);}
 public function testEvidenciaAjenaNoDevuelveIdNiInserta():void{$this->p->evidencia=['id'=>80,'aguaban_lectura_id'=>99,'aguaban_lectura_uuid'=>'OTRA'];$r=$this->call('procesa_evidencia',[$this->evidencia(),42,'LECTURA-QA',new aguaban_lectura_evidencia($this->p)]);self::assertSame(409,$r['http_code']);self::assertArrayNotHasKey('aguaban_lectura_evidencia_id',$r);self::assertSame(0,aguaban_lectura_evidencia::$altas);}
 public function testEvidenciaMismoIdPeroUuidInconsistenteRechazada():void{$this->p->evidencia=['id'=>80,'aguaban_lectura_id'=>42,'aguaban_lectura_uuid'=>'OTRA'];self::assertSame(409,$this->call('procesa_evidencia',[$this->evidencia(),42,'LECTURA-QA',new aguaban_lectura_evidencia($this->p)])['http_code']);}
 public function testEvidenciaPropiaEsIdempotenteYSinDml():void{$this->p->evidencia=['id'=>80,'aguaban_lectura_id'=>42,'aguaban_lectura_uuid'=>'lectura-qa'];$r=$this->call('procesa_evidencia',[$this->evidencia(),42,'LECTURA-QA',new aguaban_lectura_evidencia($this->p)]);self::assertSame(80,$r['aguaban_lectura_evidencia_id']);self::assertTrue($r['duplicada']);self::assertSame(0,aguaban_lectura_evidencia::$altas);}
 public function testAutorizacionSinTransaccionFallaCerrado():void{$this->p->tx=false;$this->expectException(RuntimeException::class);$this->call('autoriza_toma',[7,10]);}
 public function testLoteAjenoRevierteYNoConfirmaNiEscribe():void{$this->p->tx=false;$this->p->toma['adm_usuario_id']=9;SyncFixture::$body=json_encode(['lecturas'=>[$this->lectura()]]);$r=$this->s->aguaban_sincroniza_lecturas();self::assertSame(403,$r['http_code']);self::assertSame(1,$this->p->rollbacks);self::assertSame(0,$this->p->commits);self::assertSame(0,aguaban_lectura::$altas);}
 public function testAuditDeSesionPreviaSeReemplazaPorJwt():void{$this->p->tx=false;$_SESSION['usuario_id']=99;SyncFixture::$body=json_encode(['lecturas'=>[$this->lectura()]]);$r=$this->s->aguaban_sincroniza_lecturas();self::assertTrue($r['exito']);self::assertSame(7,$_SESSION['usuario_id']);self::assertSame(1,$this->p->commits);}
 public function testAuxiliaresNoSonAccionesPublicasDescubribles():void{$r=new ReflectionClass(sincronizacion::class);$public=array_filter($r->getMethods(ReflectionMethod::IS_PUBLIC),fn($m)=>!str_starts_with($m->getName(),'__'));self::assertSame(['aguaban_sincroniza_lecturas'],array_values(array_map(fn($m)=>$m->getName(),$public)));}
}
