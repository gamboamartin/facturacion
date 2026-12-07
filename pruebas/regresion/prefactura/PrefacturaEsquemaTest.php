<?php
declare(strict_types=1);
use PHPUnit\Framework\TestCase;
final class PrefacturaEsquemaTest extends TestCase
{
    private function normalizar(string $sql): string
    {
        require_once RAIZ_REPOSITORIO_PRUEBAS.'/tools/migrations/_prefactura.php';
        return (new ReflectionMethod(PrefacturaMigracion::class,'normalizarCheck'))->invoke(null,$sql);
    }
    public function testCheckMariaDbConservaSuSemantica(): void
    {
        self::assertSame("estadoin'borrador','facturada','anulada'",$this->normalizar("`estado` in ('borrador','facturada','anulada')"));
        self::assertSame('json_validcaptura',$this->normalizar('json_valid(`captura`)'));
    }
    public function testCheckMysqlConPrefijoYComillasEscapadas(): void
    {
        $sql="(`estado` in (_utf8mb4\\'borrador\\',_utf8mb4\\'facturada\\',_utf8mb4\\'anulada\\'))";
        self::assertSame("estadoin'borrador','facturada','anulada'",$this->normalizar($sql));
        self::assertSame("origenin'creada','vinculada'",$this->normalizar("(`origen` in (_utf8mb4'creada',_utf8mb4'vinculada'))"));
    }
    public function testNormalizarNoAceptaOtraRegla(): void
    {
        self::assertNotSame('revision>0',$this->normalizar('revision >= 0'));
        self::assertNotSame("estadoin'borrador','facturada','anulada'",$this->normalizar("estado in ('borrador','facturada','anulada') OR 1=1"));
    }
}
