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
 public function testOtraRutaActivaPermiteCapturar(): void {
  $this->p->toma['adm_usuario_id'] = 9;
  $r = $this->proceso();
  self::assertSame(50, $r['aguaban_lectura_id']);
  self::assertSame(1, aguaban_lectura::$altas);
  self::assertFalse($this->p->adminActual);
 }
 public function testActorOGrupoInactivoDenegado():void{$this->p->activo=false;$this->expectExceptionCode(403);$this->proceso();}
 public function testTomaORutaInactivaDenegada(): void {
  $this->p->toma = [];
  $this->expectExceptionCode(404);
  $this->proceso();
 }
 public function testRutaActivaSinAsignacionPermiteCapturar(): void {
  $this->p->toma['adm_usuario_id'] = null;
  self::assertSame(50, $this->proceso()['aguaban_lectura_id']);
  self::assertSame(1, aguaban_lectura::$altas);
 }
 public function testAdminConPermisoActualPuedeOtraRuta():void{$this->p->adminActual=$this->p->guardAdmin=true;$this->p->toma['adm_usuario_id']=9;self::assertSame(50,$this->proceso()['aguaban_lectura_id']);}
 public function testSnapshotPermisoViejoNoAutorizaRevocado(): void {
  $this->p->guardAdmin = true;
  $this->p->adminActual = false;
  $this->p->lectura = ['id'=>42, 'aguaban_toma_id'=>10, 'adm_usuario_id'=>9];
  self::assertSame(409, $this->proceso()['http_code']);
  self::assertSame(0, aguaban_lectura::$altas);
 }
 public function testGuardCompartidoSigueSiendoObligatorio(): void {
  $this->p->adminActual = true;
  $this->p->guardAdmin = false;
  $this->p->lectura = ['id'=>42, 'aguaban_toma_id'=>10, 'adm_usuario_id'=>9];
  self::assertSame(409, $this->proceso()['http_code']);
  self::assertSame(0, aguaban_lectura::$altas);
 }
 public function testDuplicadoPropioRetornaIdSinInsertar():void{$this->p->lectura=['id'=>42,'aguaban_toma_id'=>10,'adm_usuario_id'=>7];$r=$this->proceso();self::assertSame(42,$r['aguaban_lectura_id']);self::assertTrue($r['duplicada']);self::assertSame(0,aguaban_lectura::$altas);}
 public function testUuidOtraTomaRetornaConflictoSinIdNiInsertar():void{$this->p->lectura=['id'=>42,'aguaban_toma_id'=>11,'adm_usuario_id'=>7];$r=$this->proceso();self::assertSame(409,$r['http_code']);self::assertArrayNotHasKey('aguaban_lectura_id',$r);self::assertSame(0,aguaban_lectura::$altas);}
 public function testUuidOtroActorRetornaConflicto():void{$this->p->lectura=['id'=>42,'aguaban_toma_id'=>10,'adm_usuario_id'=>9];self::assertSame(409,$this->proceso()['http_code']);self::assertSame(0,aguaban_lectura::$altas);}
 public function testAdminSupervisaDuplicadoSinCambiarAutor():void{$this->p->adminActual=$this->p->guardAdmin=true;$this->p->lectura=['id'=>42,'aguaban_toma_id'=>10,'adm_usuario_id'=>9];self::assertSame(42,$this->proceso()['aguaban_lectura_id']);self::assertSame(0,aguaban_lectura::$altas);}
 public function testEvidenciaAjenaNoDevuelveIdNiInserta():void{$this->p->evidencia=['id'=>80,'aguaban_lectura_id'=>99,'aguaban_lectura_uuid'=>'OTRA'];$r=$this->call('procesa_evidencia',[$this->evidencia(),42,'LECTURA-QA',new aguaban_lectura_evidencia($this->p)]);self::assertSame(409,$r['http_code']);self::assertArrayNotHasKey('aguaban_lectura_evidencia_id',$r);self::assertSame(0,aguaban_lectura_evidencia::$altas);}
 public function testEvidenciaMismoIdPeroUuidInconsistenteRechazada():void{$this->p->evidencia=['id'=>80,'aguaban_lectura_id'=>42,'aguaban_lectura_uuid'=>'OTRA'];self::assertSame(409,$this->call('procesa_evidencia',[$this->evidencia(),42,'LECTURA-QA',new aguaban_lectura_evidencia($this->p)])['http_code']);}
 public function testEvidenciaPropiaEsIdempotenteYSinDml():void{$this->p->evidencia=['id'=>80,'aguaban_lectura_id'=>42,'aguaban_lectura_uuid'=>'lectura-qa'];$r=$this->call('procesa_evidencia',[$this->evidencia(),42,'LECTURA-QA',new aguaban_lectura_evidencia($this->p)]);self::assertSame(80,$r['aguaban_lectura_evidencia_id']);self::assertTrue($r['duplicada']);self::assertSame(0,aguaban_lectura_evidencia::$altas);}
 public function testAutorizacionSinTransaccionFallaCerrado():void{$this->p->tx=false;$this->expectException(RuntimeException::class);$this->call('autoriza_toma',[7,10]);}
 public function testLoteEnOtraRutaConfirmaConAutorAutenticado(): void {
  $this->p->tx = false;
  $this->p->toma['adm_usuario_id'] = 9;
  SyncFixture::$body = json_encode(['lecturas'=>[$this->lectura()]]);
  $r = $this->s->aguaban_sincroniza_lecturas();
  self::assertTrue($r['exito']);
  self::assertSame(0, $this->p->rollbacks);
  self::assertSame(1, $this->p->commits);
  self::assertSame(1, aguaban_lectura::$altas);
  self::assertSame(7, $_SESSION['usuario_id']);
 }
 public function testAuditDeSesionPreviaSeReemplazaPorJwt():void{$this->p->tx=false;$_SESSION['usuario_id']=99;SyncFixture::$body=json_encode(['lecturas'=>[$this->lectura()]]);$r=$this->s->aguaban_sincroniza_lecturas();self::assertTrue($r['exito']);self::assertSame(7,$_SESSION['usuario_id']);self::assertSame(1,$this->p->commits);}
 public function testAuxiliaresNoSonAccionesPublicasDescubribles():void{$r=new ReflectionClass(sincronizacion::class);$public=array_filter($r->getMethods(ReflectionMethod::IS_PUBLIC),fn($m)=>!str_starts_with($m->getName(),'__'));self::assertSame(['aguaban_sincroniza_lecturas'],array_values(array_map(fn($m)=>$m->getName(),$public)));}

 public function testContingenciaRutaExplicitaActivaDeOtroOperador(): void {
  $this->p->rutasAsignadas = [];
  self::assertSame(['id'=>22], $this->call('resuelve_ruta_contingencia', [7, ['aguaban_ruta_id'=>'22']]));
  self::assertSame([[22]], $this->p->parametros);
  self::assertCount(1, $this->p->sql);
  self::assertStringContainsString("r.status='activo'", $this->p->sql[0]);
  self::assertStringContainsString('LOCK IN SHARE MODE', $this->p->sql[0]);
 }
 public function testContingenciaRutaExplicitaInvalidaNoConsultaNiEligeAlternativa(): void {
  foreach ([null, false, true, 0, -1, 1.5, [], '0', '-1', '1.5', 'abc', str_repeat('9', 40)] as $id) {
   $r = $this->call('resuelve_ruta_contingencia', [7, ['aguaban_ruta_id'=>$id]]);
   self::assertSame(400, $r['http_code']);
   self::assertArrayNotHasKey('id', $r);
  }
  self::assertSame([], $this->p->sql);
 }
 public function testContingenciaRutaExplicitaInactivaNoUsaAsignada(): void {
  $this->p->rutaExplicita = [];
  $r = $this->call('resuelve_ruta_contingencia', [7, ['aguaban_ruta_id'=>22]]);
  self::assertSame(404, $r['http_code']);
  self::assertArrayNotHasKey('id', $r);
  self::assertCount(1, $this->p->sql);
 }
 public function testContingenciaSinRutaUsaAsignadaUnica(): void {
  self::assertSame(['id'=>12], $this->call('resuelve_ruta_contingencia', [7, []]));
  self::assertSame([[7]], $this->p->parametros);
  self::assertStringContainsString('LIMIT 2', $this->p->sql[0]);
  self::assertStringContainsString("r.status='activo'", $this->p->sql[0]);
 }
 public function testContingenciaSinAsignadaExigeSeleccionSinElegirPrimeraRuta(): void {
  $this->p->rutasAsignadas = [];
  $r = $this->call('resuelve_ruta_contingencia', [7, []]);
  self::assertSame(400, $r['http_code']);
  self::assertArrayNotHasKey('id', $r);
  self::assertCount(1, $this->p->sql);
 }
 public function testContingenciaVariasAsignadasExigeSeleccion(): void {
  $this->p->rutasAsignadas = [['id'=>12], ['id'=>13]];
  $r = $this->call('resuelve_ruta_contingencia', [7, []]);
  self::assertSame(400, $r['http_code']);
  self::assertArrayNotHasKey('id', $r);
  self::assertCount(1, $this->p->sql);
 }
}
