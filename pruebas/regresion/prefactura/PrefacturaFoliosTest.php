<?php
declare(strict_types=1);
use PHPUnit\Framework\TestCase;
use gamboamartin\facturacion\models\_prefactura_folios;
final class PrefacturaFoliosTest extends TestCase
{
    protected function setUp():void{require_once RAIZ_REPOSITORIO_PRUEBAS.'/orm/_prefactura_folios.php';}
    public function testFoliosCortosYNumeroInicial():void
    {
        self::assertSame('PF-000001',_prefactura_folios::formatear('PF-',1));
        self::assertSame('COT-000150',_prefactura_folios::formatear(' cot- ','150'));
        self::assertSame('2026-999999999',_prefactura_folios::formatear('2026-',999999999));
        self::assertSame('PF1000000',_prefactura_folios::formatear('PF',1000000));
    }
    public function testPrefijosPeligrososOExtensosSeRechazan():void
    {
        foreach(['',[],false,'<script>','PF /','-PF','ÁREA-','ABCDEFGHIJKLM','PF\n']as$valor){try{_prefactura_folios::prefijo($valor);self::fail('Aceptó prefijo inválido');}catch(InvalidArgumentException){self::assertTrue(true);}}
    }
    public function testNumeroDebeSerEnteroPositivoDentroDelLimite():void
    {
        foreach([0,-1,[],true,1.5,'1.5','1e3',1000000000,'9999999999999999999']as$valor){try{_prefactura_folios::numero($valor);self::fail('Aceptó número inválido');}catch(InvalidArgumentException){self::assertTrue(true);}}
        self::assertSame(1,_prefactura_folios::numero('000001'));
    }
}
