<?php
declare(strict_types=1);
use PHPUnit\Framework\TestCase;
use gamboamartin\facturacion\models\{_prefactura_validacion, _prefactura_validacion_guardia};
final class ValidacionGuardiaTest extends TestCase
{
    private PDO $db;
    protected function setUp(): void {
        require_once __DIR__.'/soporte_guardia.php';
        require_once RAIZ_REPOSITORIO_PRUEBAS.'/orm/_prefactura_validacion_guardia.php';
        _prefactura_validacion::$instalado=true; _prefactura_validacion::$restrictiva=true;
        _prefactura_validacion::$rechazar=false; _prefactura_validacion::$comprobaciones=0;
        $this->db=new class extends PDO {
            public bool $tx=false; public int $commits=0; public int $rollbacks=0;
            public function __construct() {}
            public function inTransaction():bool{return $this->tx;}
            public function beginTransaction():bool{$this->tx=true;return true;}
            public function commit():bool{$this->tx=false;$this->commits++;return true;}
            public function rollBack():bool{$this->tx=false;$this->rollbacks++;return true;}
        };
    }
    public function testModuloAusenteNoAbreTransaccion():void {
        _prefactura_validacion::$instalado=false;$g=new _prefactura_validacion_guardia($this->db);$g->iniciar(7);$g->confirmar(7);$g->cancelar();
        self::assertFalse($this->db->inTransaction());self::assertSame(0,_prefactura_validacion::$comprobaciones);
    }
    public function testModoInformativoLiberaAntesDePreparar():void {
        _prefactura_validacion::$restrictiva=false;$g=new _prefactura_validacion_guardia($this->db);$g->iniciar(7);$g->confirmar(7);$g->cancelar();
        self::assertSame(1,$this->db->commits);self::assertSame(1,_prefactura_validacion::$comprobaciones);self::assertSame(0,$this->db->rollbacks);
    }
    public function testRestriccionMantieneBloqueoHastaXmlYRevalida():void {
        $g=new _prefactura_validacion_guardia($this->db);$g->iniciar(7);self::assertTrue($this->db->inTransaction());$g->confirmar(7);$g->cancelar();
        self::assertSame(2,_prefactura_validacion::$comprobaciones);self::assertSame(1,$this->db->commits);self::assertSame(0,$this->db->rollbacks);
    }
    public function testDocumentoNoAprobadoRevierteYPropaga():void {
        _prefactura_validacion::$rechazar=true;$g=new _prefactura_validacion_guardia($this->db);
        try{$g->iniciar(7);self::fail('Se permitió emisión');}catch(RuntimeException $e){self::assertStringContainsString('aprobación',$e->getMessage());}
        self::assertFalse($this->db->inTransaction());self::assertSame(1,$this->db->rollbacks);
    }
    public function testErrorAntesDelPacCancelaSinCommit():void {
        $g=new _prefactura_validacion_guardia($this->db);$g->iniciar(7);$g->cancelar();$g->cancelar();self::assertSame(1,$this->db->rollbacks);self::assertSame(0,$this->db->commits);
    }
    public function testNoAceptaTransaccionAjena():void {
        $this->db->beginTransaction();$g=new _prefactura_validacion_guardia($this->db);
        try{$g->iniciar(7);self::fail('Aceptó TX ajena');}catch(RuntimeException $e){self::assertStringContainsString('pendientes',$e->getMessage());}
        $g->cancelar();self::assertTrue($this->db->inTransaction());self::assertSame(0,$this->db->rollbacks);
    }
    public function testDetectaTransaccionPerdida():void {
        $g=new _prefactura_validacion_guardia($this->db);$g->iniciar(7);$this->db->commit();$this->expectException(RuntimeException::class);$g->confirmar(7);
    }
    public function testNoConfirmaOtraFactura():void {
        $g=new _prefactura_validacion_guardia($this->db);$g->iniciar(7);try{$g->confirmar(8);self::fail('Otra factura');}catch(RuntimeException){$g->cancelar();}self::assertSame(1,$this->db->rollbacks);self::assertSame(0,$this->db->commits);
    }
}
