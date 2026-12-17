<?php
declare(strict_types=1);

use gamboamartin\facturacion\controllers\_sesion_http;
use gamboamartin\facturacion\models\_catalogo_facturacion_api;
use gamboamartin\facturacion\models\_cfdi_operaciones_api;
use gamboamartin\facturacion\models\_tipo_cfdi_api;
use PHPUnit\Framework\TestCase;

foreach (['orm/_tipo_cfdi_api.php','orm/_catalogo_facturacion_api.php','orm/_cfdi_operaciones_api.php',
    'controllers/_sesion_http.php'] as $ruta) {
    require_once dirname(__DIR__, 3).'/'.$ruta;
}

final class RecursosFacturacionApiTest extends TestCase
{
    public function testCadaTipoConservaSuModeloYUnIdentificadorDistintoDeCancelacion(): void
    {
        foreach ([
            ['facturas','fc_factura','fc_cfdi_sellado','CAN-'],
            ['notas-credito','fc_nota_credito','fc_cfdi_sellado_nc','CNC-'],
            ['complementos-pago','fc_complemento_pago','fc_cfdi_sellado_cp','CCP-'],
        ] as [$ruta,$seccion,$sello,$prefijo]) {
            $tipo = _tipo_cfdi_api::de_recurso($ruta);
            self::assertSame($seccion,$tipo->value);
            self::assertSame($sello,$tipo->sello());
            self::assertSame($prefijo,$tipo->prefijo_operacion());
            self::assertSame($tipo,_tipo_cfdi_api::de_operacion($prefijo.str_repeat('0',32)));
        }
        self::assertNull(_tipo_cfdi_api::de_recurso('fc_factura'));
    }

    public function testLosMetodosDeConsultaNoPuedenTimbrarNiEnviarCorreos(): void
    {
        $m = new ReflectionMethod(_sesion_http::class,'metodos_recurso');
        self::assertSame(['GET','POST'], $m->invoke(null,'timbrados',4,null));
        self::assertSame(['POST'], $m->invoke(null,'correos',4,null));
        self::assertSame(['GET'], $m->invoke(null,'xml',4,null));
        self::assertSame(['GET','PATCH','PUT','DELETE'], $m->invoke(null,'',4,null));
    }

    public function testPaginacionAcotada(): void
    {
        self::assertSame([25,0], _catalogo_facturacion_api::pagina([]));
        self::assertSame([90,20], _catalogo_facturacion_api::pagina(['limite'=>'90','offset'=>'20']));
        $this->expectExceptionCode(400);
        _catalogo_facturacion_api::pagina(['limite'=>'1000']);
    }

    public function testNoAceptaCamposDeAuditoriaNiEstadoEnElCatalogo(): void
    {
        $m = new ReflectionMethod(_catalogo_facturacion_api::class,'datos');
        self::assertSame(['rfc'=>'XAXX010101000'], $m->invoke(null,true,['rfc'=>' xaxx010101000 '],false));
        $this->expectExceptionCode(422);
        $m->invoke(null,false,['usuario_alta_id'=>1,'status'=>'activo'],false);
    }

    public function testLosImportesAplicadosSeOrdenanYSeComparanEnCentavos(): void
    {
        $m = new ReflectionMethod(_cfdi_operaciones_api::class,'aplicaciones');
        $datos = [['fc_factura_id'=>2,'imp_pagado'=>'10.29'],['fc_factura_id'=>1,'imp_pagado'=>'0.71']];
        self::assertSame([1=>'0.71',2=>'10.29'],$m->invoke(null,$datos,'11.00'));
        $this->expectExceptionCode(422);
        $m->invoke(null,$datos,'10.99');
    }

    public function testNoPermiteAplicarDosVecesLaMismaFacturaEnUnPago(): void
    {
        $m = new ReflectionMethod(_cfdi_operaciones_api::class,'aplicaciones');
        $this->expectExceptionCode(422);
        $m->invoke(null,[['fc_factura_id'=>2,'imp_pagado'=>'10.00'],['fc_factura_id'=>2,'imp_pagado'=>'1.00']],'11.00');
    }
}
