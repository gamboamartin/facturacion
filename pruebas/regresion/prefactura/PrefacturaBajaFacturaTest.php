<?php
declare(strict_types=1);
use PHPUnit\Framework\TestCase;
use gamboamartin\facturacion\models\_prefactura_baja_factura;
use gamboamartin\errores\errores;

/** Guardia real con PDO doble; la protección de hijos se prueba además en MariaDB real. */
final class PrefacturaBajaFacturaTest extends TestCase
{
    protected function setUp(): void {
        require_once __DIR__.'/dobles_baja.php';
        require_once RAIZ_REPOSITORIO_PRUEBAS.'/orm/_prefactura_acceso.php';
        require_once RAIZ_REPOSITORIO_PRUEBAS.'/orm/_prefactura_validacion.php';
        require_once RAIZ_REPOSITORIO_PRUEBAS.'/orm/_prefactura_baja_factura.php';
        errores::$error=false;
    }
    public function testInterfazSinModuloDelegaSinCambiarSuTransaccion(): void {
        $p=new PrefacturaBajaPDO();$p->engineRelacion=false;$calls=0;$resultado=(object)['registro_id'=>13];
        $r=(new _prefactura_baja_factura($p))->ejecutar(13,function()use(&$calls,$resultado){$calls++;return$resultado;});
        self::assertSame($resultado,$r);self::assertSame(1,$calls);self::assertSame(0,$p->inicios+$p->commits+$p->rollbacks);
        $original=new DomainException('Fallo nativo ficticio',55);
        try{(new _prefactura_baja_factura($p))->ejecutar(13,static fn()=>throw $original);self::fail('La excepción nativa no se propagó');}
        catch(DomainException$recibida){self::assertSame($original,$recibida);}
        self::assertSame(0,$p->inicios+$p->commits+$p->rollbacks);
    }
    public function testVinculadaNiegaAntesDeEjecutarEliminacionDeHijos(): void {
        $p=new PrefacturaBajaPDO();$p->vinculada=true;$calls=0;
        try{(new _prefactura_baja_factura($p))->ejecutar(13,function()use(&$calls){$calls++;});self::fail('Se aceptó baja vinculada');}
        catch(RuntimeException$e){self::assertSame(409,$e->getCode());}
        self::assertSame(0,$calls);self::assertSame(1,$p->rollbacks);self::assertSame(0,$p->commits);
    }
    public function testSinVinculoBloqueaAntesDeEliminarYConfirmaSoloSuTransaccion(): void {
        $p=new PrefacturaBajaPDO();$p->validacionInstalada=true;$observado=[];
        (new _prefactura_baja_factura($p))->ejecutar(13,function()use($p,&$observado){$observado=$p->eventos;return(object)['registro_id'=>13];});
        self::assertSame(1,$p->inicios);self::assertSame(1,$p->commits);self::assertSame(0,$p->rollbacks);
        $bloqueos=array_values(array_filter($observado,static fn($v)=>is_string($v)&&str_contains($v,'FOR UPDATE')));
        self::assertCount(3,$bloqueos);
        self::assertStringContainsString('FROM fc_prefactura_validacion_config',$bloqueos[0]);
        self::assertStringContainsString('FROM fc_factura ',$bloqueos[1]);
        self::assertStringContainsString('FROM fc_prefactura_factura ',$bloqueos[2]);
    }
    public function testExcepcionRevierteTransaccionPropia(): void {
        $p=new PrefacturaBajaPDO();
        try{(new _prefactura_baja_factura($p))->ejecutar(13,static fn()=>throw new RuntimeException('Fallo ficticio'));self::fail('Se perdió excepción');}
        catch(RuntimeException$e){self::assertSame('Fallo ficticio',$e->getMessage());}
        self::assertSame(1,$p->rollbacks);self::assertSame(0,$p->commits);
    }
    public function testErrorLegacyRevierteSinDeclararExito(): void {
        $p=new PrefacturaBajaPDO();$error=['error'=>true];
        $r=(new _prefactura_baja_factura($p))->ejecutar(13,static function()use($error){errores::$error=true;return$error;});
        self::assertSame($error,$r);self::assertSame(1,$p->rollbacks);self::assertSame(0,$p->commits);
    }
    public function testTransaccionAjenaSeConservaTrasFallo(): void {
        $p=new PrefacturaBajaPDO();$p->transaccion=true;
        try{(new _prefactura_baja_factura($p))->ejecutar(13,static fn()=>throw new RuntimeException('Fallo ficticio'));}
        catch(RuntimeException){}
        self::assertTrue($p->transaccion);self::assertSame(0,$p->inicios+$p->commits+$p->rollbacks);
    }
    public function testMotorNoTransaccionalNiegaSinEjecutarCallback(): void {
        $p=new PrefacturaBajaPDO();$p->engineRelacion='MyISAM';$calls=0;
        try{(new _prefactura_baja_factura($p))->ejecutar(13,function()use(&$calls){$calls++;});self::fail('Aceptó MyISAM');}
        catch(RuntimeException$e){self::assertSame(409,$e->getCode());}
        self::assertSame(0,$calls);self::assertSame(0,$p->inicios);
    }
    public function testAutocommitDesactivadoNoIniciaNiEjecutaBaja(): void {
        $p=new PrefacturaBajaPDO();$p->autocommit=0;$calls=0;
        try{(new _prefactura_baja_factura($p))->ejecutar(13,function()use(&$calls){$calls++;});self::fail('Aceptó autocommit cero');}
        catch(RuntimeException$e){self::assertSame(409,$e->getCode());}
        self::assertSame(0,$calls);self::assertSame(0,$p->inicios+$p->commits+$p->rollbacks);
    }
}
