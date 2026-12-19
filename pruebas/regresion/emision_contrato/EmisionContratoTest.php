<?php
declare(strict_types=1);

use gamboamartin\facturacion\controllers\_emision_http_api;
use gamboamartin\facturacion\models\_cliente_error_api;
use gamboamartin\facturacion\models\_emision_borrador_api;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__,3).'/controllers/_emision_http_api.php';
require_once dirname(__DIR__,3).'/orm/_emision_borrador_api.php';
require_once dirname(__DIR__,3).'/orm/_cliente_error_api.php';
require_once dirname(__DIR__,3).'/orm/_emision_timbrado_api.php';
require_once dirname(__DIR__,3).'/orm/_emision_resumen_api.php';

final class EmisionContratoTest extends TestCase
{
    public function testDistingueConsultaDeEnvioDelTimbreYCancelacion(): void
    {
        $factura = '/api/v1/facturas/14/';
        self::assertNull(_emision_http_api::ruta($factura.'cancelaciones','POST'));
        self::assertSame(['cancelaciones','14',null],_emision_http_api::ruta($factura.'cancelaciones','GET'));
        self::assertNull(_emision_http_api::ruta($factura.'timbrados','POST',true));
        self::assertNull(_emision_http_api::ruta($factura.'timbrados','GET'));
        self::assertSame(['timbrados','14',null],_emision_http_api::ruta($factura.'timbrados','GET',true));
    }

    public function testRutasNuevasConservanColeccionYVariables(): void
    {
        self::assertNull(_emision_http_api::ruta('/api/v1/facturas','GET'));
        self::assertNull(_emision_http_api::ruta('/api/v1/facturas/3/partidas/2','GET'));
        self::assertSame(['sucursales','4',null],_emision_http_api::ruta('/api/v1/clientes/4/sucursales','GET'));
        self::assertSame(['catalogos',null,'tipos-cambio'],_emision_http_api::ruta('/api/v1/facturas/catalogos/tipos-cambio','GET'));
        self::assertSame('POST',_emision_http_api::metodo('partidas/validar'));
        self::assertSame('GET',_emision_http_api::metodo('acuse'));
    }

    public function testIdempotenciaUsaHuellaYRechazaClaveAusente(): void
    {
        self::assertSame(hash('sha256','operacion-1'),_emision_borrador_api::clave('operacion-1'));
        $this->expectException(_cliente_error_api::class);
        $this->expectExceptionCode(400);
        _emision_borrador_api::clave(null);
    }

    public function testVersionObligatoriaSeLeeDeUnEtagFuerte(): void
    {
        $version = str_repeat('a',64);
        self::assertNull(_emision_borrador_api::versionSolicitada(null,null));
        self::assertSame($version,_emision_borrador_api::versionSolicitada(7,'"'.$version.'"'));
        $this->expectException(_cliente_error_api::class);
        $this->expectExceptionCode(412);
        _emision_borrador_api::versionSolicitada(7,'W/"'.$version.'"');
    }
    public function testLaReferenciaIncluyeActorVersionYDatosFiscales(): void
    {
        $huella = static fn (int $usuario,string $version,string $rfc): string
            => \gamboamartin\facturacion\models\_emision_resumen_api::huellaTimbrado(
                'ficticia',$usuario,1,9,$version,['receptor'=>['rfc'=>$rfc]]);
        $primera = $huella(1,'v1','XAXX010101000');
        self::assertSame($primera,$huella(1,'v1','XAXX010101000'));
        self::assertNotSame($primera,$huella(2,'v1','XAXX010101000'));
        self::assertNotSame($primera,$huella(1,'v2','XAXX010101000'));
        self::assertNotSame($primera,$huella(1,'v1','XEXX010101000'));
    }

    public function testLaConfirmacionExigeReferenciaFiscalSinCamposExtra(): void
    {
        $referencia = str_repeat('b',64);
        $servicio = \gamboamartin\facturacion\models\_emision_timbrado_api::class;
        self::assertSame($referencia,$servicio::referencia(['referencia_revision'=>$referencia]));
        $this->expectException(_cliente_error_api::class);
        $this->expectExceptionCode(400);
        $servicio::referencia(['referencia_revision'=>$referencia,'usuario'=>19]);
    }

    public function testRutasDeAprobacionDistinguenEnviarYRecuperar(): void
    {
        self::assertSame(['aprobaciones','1',null],_emision_http_api::ruta('/api/v1/facturas/1/aprobaciones','POST'));
        self::assertSame(['aprobacion-operacion','1','2'],
            _emision_http_api::ruta('/api/v1/facturas/1/aprobaciones/2','GET'));
        self::assertSame('POST',_emision_http_api::metodo('aprobaciones'));
        self::assertSame('GET',_emision_http_api::metodo('aprobacion-operacion'));
    }
}
