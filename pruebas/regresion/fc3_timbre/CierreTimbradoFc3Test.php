<?php
declare(strict_types=1);

use gamboamartin\errores\errores;
use gamboamartin\facturacion\models\{
    _cuenta_predial, _data_impuestos, _doc, _etapa, _partida, _relacion,
    _relacionada, _sellado, _uuid_ext
};
use PHPUnit\Framework\TestCase;
use Pruebas\Fc3Timbre\{Cierre, Modelo};

final class CierreTimbradoFc3Test extends TestCase
{
    private string $directorio;

    protected function setUp(): void
    {
        require_once __DIR__ . '/soporte.php';
        $this->directorio = sys_get_temp_dir() . '/fc3-timbre-' . bin2hex(random_bytes(8));
        if (!mkdir($this->directorio, 0700)) {
            throw new RuntimeException('No se pudo preparar el directorio aislado');
        }
        Cierre::reiniciar($this->directorio);
    }

    protected function tearDown(): void
    {
        $archivos = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->directorio, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($archivos as $archivo) {
            $archivo->isDir() ? rmdir($archivo->getPathname()) : unlink($archivo->getPathname());
        }
        rmdir($this->directorio);
    }

    public function testFacturaRegistraEtapaConAccionPublicaSinDuplicar(): void
    {
        $this->verificaCierre('fc_factura');
    }

    public function testNotaCreditoRegistraEtapaConAccionPublicaSinDuplicar(): void
    {
        $this->verificaCierre('fc_nota_credito');
    }

    public function testComplementoPagoRegistraEtapaConAccionPublicaSinDuplicar(): void
    {
        $this->verificaCierre('fc_complemento_pago');
    }

    public function testRechazoPacNoRegistraSelloNiEtapa(): void
    {
        Cierre::$resultadoPac = 'rechazado';

        self::assertTrue($this->timbra(new Modelo('fc_factura'))['error']);
        self::assertSame(['xml_previo', 'pac'], Cierre::$eventos);
        self::assertSame('ALTA', Cierre::$etapa);
        self::assertNull(Cierre::$uuid);
        self::assertSame(Cierre::XML_PREVIO, file_get_contents(Cierre::rutaXml()));
    }

    public function testTimeoutPacNoRegistraSelloNiEtapa(): void
    {
        Cierre::$resultadoPac = 'timeout';

        try {
            $this->timbra(new Modelo('fc_nota_credito'));
            self::fail('El PAC simulado debía interrumpir el cierre');
        } catch (RuntimeException $error) {
            self::assertSame('Timeout sintético', $error->getMessage());
        }

        self::assertSame(['xml_previo', 'pac'], Cierre::$eventos);
        self::assertSame('ALTA', Cierre::$etapa);
        self::assertNull(Cierre::$uuid);
        self::assertSame(Cierre::XML_PREVIO, file_get_contents(Cierre::rutaXml()));
    }

    public function testFalloAlGuardarSelloNoRegistraEtapa(): void
    {
        Cierre::$fallaSello = true;

        self::assertTrue($this->timbra(new Modelo('fc_complemento_pago'))['error']);
        self::assertSame(['xml_previo', 'pac', 'jpg', 'txt', 'sello'], Cierre::$eventos);
        self::assertSame('ALTA', Cierre::$etapa);
        self::assertNull(Cierre::$uuid);
        self::assertSame(Cierre::xmlTimbrado(), file_get_contents(Cierre::rutaXml()));
    }

    private function verificaCierre(string $tabla): void
    {
        $modelo = new Modelo($tabla);
        $timbre = $this->timbra($modelo);
        $eventos = ['xml_previo', 'pac', 'jpg', 'txt', 'sello', ['etapa', $tabla, 42, 'timbra_xml']];

        self::assertSame($eventos, Cierre::$eventos);
        self::assertFalse(errores::$error);
        self::assertSame(Cierre::UUID, $timbre['uuid']);
        self::assertSame(Cierre::UUID, Cierre::$uuid);
        self::assertSame('TIMBRADO', Cierre::$etapa);
        self::assertSame(Cierre::xmlTimbrado(), file_get_contents(Cierre::rutaXml()));

        self::assertTrue($this->timbra($modelo)['error']);
        self::assertSame($eventos, Cierre::$eventos, 'No vuelve a emitir ni a registrar otra etapa');
        self::assertSame('TIMBRADO', Cierre::$etapa);
    }

    private function timbra(Modelo $modelo): array|stdClass
    {
        return $modelo->timbra_xml(
            modelo_documento: new _doc(),
            modelo_etapa: new _etapa(),
            modelo_partida: new _partida(),
            modelo_predial: new _cuenta_predial(),
            modelo_relacion: new _relacion(),
            modelo_relacionada: new _relacionada(),
            modelo_retencion: new _data_impuestos(),
            modelo_sello: new _sellado($modelo->tabla),
            modelo_traslado: new _data_impuestos(),
            modelo_uuid_ext: new _uuid_ext(),
            registro_id: 42
        );
    }
}
