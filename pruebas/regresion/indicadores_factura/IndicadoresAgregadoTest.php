<?php
declare(strict_types=1);
use PHPUnit\Framework\TestCase;
use gamboamartin\facturacion\models\fc_factura;
use gamboamartin\errores\errores;
final class IndicadoresAgregadoTest extends TestCase {
 private object $db;
 private fc_factura $modelo;
 protected function setUp():void {
  require __DIR__.'/../fc_factura/dobles_factura.php';require __DIR__.'/dobles_indicadores.php';require RAIZ_REPOSITORIO_PRUEBAS.'/orm/fc_factura.php';
  $this->db=new class extends PDO {
   public array $totales=['facturas'=>'2','importe'=>'350.85','clientes'=>'2'],$paginas=[],$consultas=[];
   public bool $fallar=false;
   public function __construct(){}
   public function getAttribute(int $attribute):mixed{return'mysql';}
   public function prepare(string $query,array $options=[]):PDOStatement|false {
    if($this->fallar)throw new PDOException('/secreto/SQL-no-publicable');$this->consultas[]=$query;$db=$this;
    return new class($db) extends PDOStatement {
     public function __construct(private object $db){}
     public function execute(?array $params=null):bool{if($params!==['TIMBRADO'])throw new RuntimeException('Filtro inesperado');return true;}
     public function fetch(int $mode=PDO::FETCH_DEFAULT,int $orientation=PDO::FETCH_ORI_NEXT,int $offset=0):mixed{return$this->db->totales;}
     public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return array_shift($this->db->paginas)??[];}
    };
   }
  };
  $this->modelo=new fc_factura($this->db);
 }
 public function testAgregadoVacioSoloTransfiereTotales():void {$this->db->totales=['facturas'=>0,'importe'=>0,'clientes'=>0];self::assertSame(['facturas'=>0,'importe'=>0.0,'clientes'=>0,'ultima'=>''],$this->modelo->obtener_indicadores_listado());self::assertCount(1,$this->db->consultas);self::assertSame([],$this->modelo->llamadas);}
 public function testAgregadoConservaSerieFolioYValidaFechaReal():void {$this->db->paginas=[[['fc_factura_id'=>30,'fc_factura_serie'=>'A','fc_factura_folio'=>'A-30','fecha'=>'9999-99-99T99:99:99'],['fc_factura_id'=>10,'fc_factura_serie'=>'B','fc_factura_folio'=>'000010','fecha'=>" \t2026-11-23T12:00:00\r\n"]]];self::assertSame(['facturas'=>2,'importe'=>350.85,'clientes'=>2,'ultima'=>'B-000010'],$this->modelo->obtener_indicadores_listado());self::assertCount(2,$this->db->consultas);self::assertStringContainsString('COUNT(DISTINCT COALESCE(c.id,0))',$this->db->consultas[0]);self::assertStringContainsString('f.id DESC LIMIT 100 OFFSET 0',$this->db->consultas[1]);self::assertStringNotContainsString('SELECT *',$this->db->consultas[1]);}
 public function testPaginaInvalidaCompletaBuscaLaSiguienteSinCargarHistorialCompleto():void {$row=['fc_factura_id'=>1,'fc_factura_serie'=>'A','fc_factura_folio'=>'A-1','fecha'=>'2026-02-31T12:00:00'];$this->db->paginas=[array_fill(0,100,$row),[array_replace($row,['fecha'=>'2026-02-28T12:00:00'])]];self::assertSame('A-1',$this->modelo->obtener_indicadores_listado()['ultima']);self::assertCount(3,$this->db->consultas);self::assertStringContainsString('OFFSET 100',$this->db->consultas[2]);}
 public function testErrorSqlRetornaErrorSinExponerConsultaNiRuta():void {$this->db->fallar=true;$r=$this->modelo->obtener_indicadores_listado();self::assertTrue(errores::$error);self::assertTrue($r['error']);self::assertStringNotContainsString('secreto',json_encode($r));}
 public function testFiltroSeguridadConservaOrm():void {$this->modelo->filtro_seguridad=['fc_factura.usuario_alta_id'=>8];self::assertSame(0,$this->modelo->obtener_indicadores_listado()['facturas']);self::assertCount(1,$this->modelo->llamadas);self::assertSame([],$this->db->consultas);}
 public function testSeguridadPorUsuarioPermitidoConservaOrmAunqueFiltroVacio():void {$this->modelo->aplica_seguridad=true;self::assertSame(0,$this->modelo->obtener_indicadores_listado()['facturas']);self::assertCount(1,$this->modelo->llamadas);self::assertSame([],$this->db->consultas);}
}
