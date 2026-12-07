<?php
declare(strict_types=1);
use PHPUnit\Framework\TestCase;
use gamboamartin\facturacion\models\_prefactura_navegacion;
final class PrefacturaNavegacionTest extends TestCase
{
    private function pdo(array $permisos): PrefacturaNavPDO
    {
        require_once RAIZ_REPOSITORIO_PRUEBAS.'/orm/_prefactura_acceso.php';
        require_once RAIZ_REPOSITORIO_PRUEBAS.'/orm/_prefactura_navegacion.php';
        return new PrefacturaNavPDO($permisos);
    }
    public function testSinPermisosNoConsultaTablasOpcionales(): void
    {
        $p=$this->pdo([]);$nav=new _prefactura_navegacion($p,0,'QA');
        self::assertSame([],$nav->accesos());self::assertSame([],$nav->vinculos([1]));self::assertSame(0,$p->consultas);
    }
    public function testAccesosListaYAltaSonIndependientes(): void
    {
        foreach(['lista','alta']as$accion){$p=$this->pdo(['fc_prefactura'=>[$accion]]);$nav=new _prefactura_navegacion($p,1,'QA & #');$a=$nav->accesos();self::assertSame([$accion],array_keys($a));parse_str(parse_url($a[$accion]['url'],PHP_URL_QUERY),$q);self::assertSame('QA & #',$q['session_id']);self::assertSame($accion,$q['accion']);}
    }
    public function testVinculosExigenConsultaYListaFactura(): void
    {
        foreach([['fc_prefactura'=>['lista'],'fc_factura'=>['lista']],['fc_prefactura'=>['consulta'],'fc_factura'=>[]]]as$permisos){$p=$this->pdo($permisos);$nav=new _prefactura_navegacion($p,1,'QA');self::assertSame([],$nav->vinculos([1]));self::assertSame(0,$p->consultasVinculos);}
    }
    public function testConsultaEnLoteSoloFacturasDePaginaYVinculadas(): void
    {
        $p=$this->pdo(['fc_prefactura'=>['consulta'],'fc_factura'=>['lista']]);$nav=new _prefactura_navegacion($p,1,'QA');$v=$nav->vinculos([2,2,3,'1 OR 1=1',0,-1]);self::assertSame([2],array_keys($v));self::assertSame([[2,3]],$p->idsConsultados);self::assertSame(1,$p->consultasVinculos);parse_str(parse_url($v[2],PHP_URL_QUERY),$q);self::assertSame('91',$q['registro_id']);self::assertSame('consulta',$q['accion']);
    }
}
final class PrefacturaNavPDO extends PDO
{
    public int $consultas=0;public int $consultasVinculos=0;public array $idsConsultados=[];
    public function __construct(public array $permisos){}
    public function inTransaction():bool{return false;}
    public function prepare(string $query,array $options=[]):PDOStatement|false{$this->consultas++;return new PrefacturaNavStatement($this,$query);}
    public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false{$this->consultas++;return new PrefacturaNavStatement($this,$query);}
}
final class PrefacturaNavStatement extends PDOStatement
{
    private array $params=[];
    public function __construct(private PrefacturaNavPDO $pdo,private string $sql){}
    public function execute(?array $params=null):bool{$this->params=$params??[];if(str_contains($this->sql,'FROM fc_prefactura_factura')){$this->pdo->consultasVinculos++;$this->pdo->idsConsultados[]=$this->params;}return true;}
    public function fetchColumn(int $column=0):mixed{return str_contains($this->sql,'SELECT adm_menu_id')?44:false;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{if(str_contains($this->sql,'FROM fc_prefactura_factura'))return in_array(2,$this->params,true)?[['factura_id'=>2,'prefactura_id'=>91]]:[];return $this->pdo->permisos[$this->params[1]??'']??[];}
}
