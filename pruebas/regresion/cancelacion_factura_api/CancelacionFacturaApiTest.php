<?php
declare(strict_types=1);

use gamboamartin\facturacion\models\_cancelacion_factura_api;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 3).'/orm/_cancelacion_factura_api.php';

final class CancelacionFacturaApiTest extends TestCase
{
    private const CFDI = '59347F71-4144-4EE5-A550-DE88CF39E944';
    private const SUSTITUTO = '97310a53-7fef-4559-a445-55766030d991';

    public function testAdmiteClavesSatConVersionYUuidNormalizado(): void
    {
        foreach (['02', '03', '04'] as $motivo) {
            self::assertSame([$motivo, strtolower(self::CFDI), null], $this->valida($motivo, null));
        }
        self::assertSame(['01', strtolower(self::CFDI), self::SUSTITUTO], $this->valida('01', self::SUSTITUTO));
    }

    public function testRechazaVersionesYMotivosFueraDelContrato(): void
    {
        $this->rechaza('02', null, 'v2');
        $this->rechaza('05', null);
        $this->rechaza('02', null, 'v1', 'uuid-ficticio');
    }

    public function testLaSustitucionSoloAplicaA01YElUuidDebeSerDistinto(): void
    {
        $this->rechaza('01', null);
        $this->rechaza('01', strtolower(self::CFDI));
        $this->rechaza('02', self::SUSTITUTO);
    }

    public function testEntregaUnIdentificadorEstableSinPresentarUnEnvioInciertoComoAceptado(): void
    {
        $id = 'CAN-' . str_repeat('1', 32);
        $metodo = new ReflectionMethod(_cancelacion_factura_api::class, 'resultado');
        $pendiente = $metodo->invoke(null, ['id' => $id, 'estado' => 'PENDIENTE']);
        $incierto = $metodo->invoke(null, ['id' => $id, 'estado' => 'POR_VERIFICAR']);
        self::assertSame(['exito' => true, 'operacion_id' => $id, 'estado' => 'PENDIENTE',
            'mensaje' => 'Solicitud enviada al PAC'], $pendiente);
        self::assertSame($id, $incierto['operacion_id']);
        self::assertSame('POR_VERIFICAR', $incierto['estado']);
    }

    private function valida(string $motivo, ?string $sustituto, string $version = 'v1', string $uuid = self::CFDI): array
    {
        return (new ReflectionMethod(_cancelacion_factura_api::class, 'valida_datos'))->invoke(null,
            ['motivo' => $motivo, 'uuid' => $uuid, 'uuid_sustitucion' => $sustituto, 'version' => $version]);
    }

    private function rechaza(string $motivo, ?string $sustituto, string $version = 'v1', string $uuid = self::CFDI): void
    {
        try {
            $this->valida($motivo, $sustituto, $version, $uuid);
            self::fail('La API aceptó una solicitud inválida');
        } catch (DomainException $error) {
            self::assertSame(422, $error->getCode());
        }
    }
}
