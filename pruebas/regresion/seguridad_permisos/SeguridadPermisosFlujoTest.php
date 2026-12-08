<?php
declare(strict_types=1);
use PHPUnit\Framework\TestCase;
use gamboamartin\facturacion\models\_seguridad_permisos;
require_once dirname(__DIR__,3).'/orm/_seguridad_experiencia.php';
require_once dirname(__DIR__,3).'/orm/_seguridad_permisos.php';
final class PermisosPDO extends PDO {
 public bool $tx=false;public array $writes=[];public int $commits=0;public array $denied=[];public bool $inactive=false;public bool $own=false;
 public function __construct(){} public function inTransaction():bool{return $this->tx;}public function beginTransaction():bool{$this->tx=true;return true;}public function commit():bool{$this->tx=false;$this->commits++;return true;}public function rollBack():bool{$this->tx=false;return true;}
 public function prepare(string $query,array $options=[]):PDOStatement|false{return new PermisosStatement($this,$query);}
 public function rows(string $sql,array $p):array {
 if(str_starts_with($sql,'SELECT a.id FROM'))return in_array($p[2],$this->denied,true)?[]:[['id'=>1]];
 if(str_starts_with($sql,'SELECT u.id,u.'))return [['id'=>8,'grupo_id'=>$this->own?3:2]];
 if(str_starts_with($sql,'SELECT id,codigo'))return [['id'=>3,'codigo'=>'QA','descripcion'=>'Pruebas','status'=>'activo','root'=>'inactivo','usuario_update_id'=>1,'fecha_update'=>'2020-01-01']];
 if(str_starts_with($sql,'SELECT a.id,a.descripcion'))return [['id'=>7,'accion'=>'lista','etiqueta_label'=>'Listado','titulo'=>'','status'=>'activo','seguridad'=>'activo','seccion_id'=>4,'seccion'=>'adm_grupo','seccion_nombre'=>'Perfiles','seccion_status'=>'activo','menu_id'=>1,'menu'=>'Seguridad','menu_status'=>'activo']];
 if(str_starts_with($sql,'SELECT * FROM adm_accion_grupo'))return [['id'=>99,'adm_accion_id'=>7,'adm_grupo_id'=>3,'status'=>$this->inactive?'inactivo':'activo','usuario_update_id'=>1,'fecha_update'=>'2020-01-01','codigo'=>'conservar']];
 if(str_starts_with($sql,'SELECT id,status'))return [['id'=>10,'status'=>'activo']];
 $this->writes[]=[$sql,$p];return []; }
}
final class PermisosStatement extends PDOStatement {
 private array $rows=[];public function __construct(private PermisosPDO $db,private string $sql){}public function execute(?array $params=null):bool{$this->rows=$this->db->rows($this->sql,$params??[]);return true;}public function fetch(int $mode=PDO::FETCH_DEFAULT,int $orientation=PDO::FETCH_ORI_NEXT,int $offset=0):mixed{return $this->rows[0]??false;}public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}public function fetchColumn(int $column=0):mixed{return isset($this->rows[0])?array_values($this->rows[0])[$column]:false;}
}
final class SeguridadPermisosFlujoTest extends TestCase {
 public function testCargaEsSoloLecturaYNoExponeMetadatos():void {$db=new PermisosPDO;$s=new _seguridad_permisos($db,8);$dto=$s->cargar(3);self::assertSame([],$db->writes);self::assertTrue($dto['acciones'][0]['concedida']);self::assertArrayNotHasKey('root',$dto['grupo']);self::assertArrayNotHasKey('codigo',$dto['acciones'][0]);}
 public function testNoOpNoModificaAuditoriaNiMetadatos():void {$db=new PermisosPDO;$s=new _seguridad_permisos($db,8);$dto=$s->cargar(3);self::assertSame(0,$s->guardar(3,$dto['huella'],[['accion_id'=>7,'habilitar'=>true]])['cambios_guardados']);self::assertSame([],$db->writes);self::assertSame(0,$db->commits);}
 public function testRevocacionInactivaMismaFilaConDiario():void {$db=new PermisosPDO;$log=[];$s=new _seguridad_permisos($db,8,static function($r)use(&$log){$log[]=$r;});$dto=$s->cargar(3);$r=$s->guardar(3,$dto['huella'],[['accion_id'=>7,'habilitar'=>false]]);self::assertSame(1,$r['cambios_guardados']);self::assertSame(['inactivo',8,3,99],$db->writes[0][1]);self::assertSame(['PREPARADO','APLICADO'],array_column($log,'estado'));self::assertSame(1,$db->commits);}
 public function testReactivacionNoInsertaDuplicado():void {$db=new PermisosPDO;$db->inactive=true;$s=new _seguridad_permisos($db,8,static function($r){});$dto=$s->cargar(3);$s->guardar(3,$dto['huella'],[['accion_id'=>7,'habilitar'=>true]]);self::assertStringStartsWith('UPDATE',$db->writes[0][0]);self::assertSame(['activo',8,3,99],$db->writes[0][1]);}
 public function testHuellaViejaRevierteSinEscrituras():void {$db=new PermisosPDO;$s=new _seguridad_permisos($db,8);try{$s->guardar(3,str_repeat('a',64),[['accion_id'=>7,'habilitar'=>false]]);self::fail();}catch(RuntimeException $e){self::assertSame(409,$e->getCode());}self::assertFalse($db->tx);self::assertSame([],$db->writes);}
 public function testNoRetiraAccesoCriticoDelPerfilActual():void {$db=new PermisosPDO;$db->own=true;$s=new _seguridad_permisos($db,8);$dto=$s->cargar(3);self::assertFalse($dto['acciones'][0]['editable']);$this->expectException(RuntimeException::class);$s->guardar(3,$dto['huella'],[['accion_id'=>7,'habilitar'=>false]]);}
 public function testFalloAuditoriaRevierteSinCommit():void {$db=new PermisosPDO;$s=new _seguridad_permisos($db,8,static function($r){throw new RuntimeException('fallo simulado');});$dto=$s->cargar(3);try{$s->guardar(3,$dto['huella'],[['accion_id'=>7,'habilitar'=>false]]);self::fail();}catch(RuntimeException $e){self::assertSame('fallo simulado',$e->getMessage());}self::assertSame(0,$db->commits);self::assertFalse($db->tx);}
 public function testNoUsaTransaccionAjena():void {$db=new PermisosPDO;$db->tx=true;$s=new _seguridad_permisos($db,8);try{$s->guardar(3,str_repeat('a',64),[]);self::fail();}catch(RuntimeException){}self::assertTrue($db->tx);self::assertSame(0,$db->commits);}
 public function testCapacidadRetiroAusenteNoEscribe():void {$db=new PermisosPDO;$db->denied=['elimina_bd'];$s=new _seguridad_permisos($db,8);$dto=$s->cargar(3);try{$s->guardar(3,$dto['huella'],[['accion_id'=>7,'habilitar'=>false]]);self::fail();}catch(RuntimeException $e){self::assertSame(403,$e->getCode());}self::assertSame([],$db->writes);}
}
