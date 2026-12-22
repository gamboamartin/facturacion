<?php
declare(strict_types=1);

use gamboamartin\facturacion\models\_emision_acuse_api;
use gamboamartin\facturacion\models\_emision_seguimiento_api;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

foreach (['_tipo_cfdi_api', '_permiso_accion_api', '_motivos_cancelacion_api',
    '_emision_acuse_api', '_emision_timbrado_consulta', '_emision_sustitucion', '_emision_seguimiento_api'] as $clase) {
    require_once dirname(__DIR__, 3).'/orm/'.$clase.'.php';
}

final class EmisionSeguimientoApiTest extends TestCase
{
    private const UUID = '00000000-0000-4000-8000-000000000001';
    private const SUSTITUTO = '00000000-0000-4000-8000-000000000002';
    private const INTENTO = '11111111111111111111111111111111';
    private const CAN = 'CAN-22222222222222222222222222222222';

    public static function estados(): array
    {
        return [
            'donde no hay intento' => [null, null, 'SIN_TIMBRAR'],
            'preparación' => ['preparando', 'PREPARANDO', 'PREPARANDO'],
            'falló antes del PAC' => ['preparando', 'FALLO_PREVIO', 'ERROR'],
            'salió al PAC' => ['enviado', 'ENVIO_INICIADO', 'ENVIADO'],
            'aceptación con persistencia pendiente' => ['aceptado', 'PAC_ACEPTADO', 'POR_VERIFICAR'],
            'requiere revisión' => ['revision_requerida', 'RESPUESTA_INCIERTA', 'POR_VERIFICAR'],
            'rechazo fiscal inequívoco' => ['rechazado', 'CFDI40130', 'RECHAZADO'],
        ];
    }

    #[DataProvider('estados')]
    public function testMapeaLosEstadosDurablesSinAtribuirUuid(?string $nativo, ?string $codigo, string $esperado): void
    {
        $fila = $this->timbrado(['intento' => $nativo !== null ? self::INTENTO : null,
            'estado_intento' => $nativo, 'codigo' => $codigo]);
        $api = $this->api([
            ['SELECT 1 FROM adm_accion_grupo', [7, 'fc_factura', 'lista'], 1],
            ['LEFT JOIN fc_timbrado_intento', [29], $fila],
        ]);

        [$http, $respuesta] = $api->consulta_timbre(29);
        self::assertSame(200, $http);
        self::assertSame($esperado, $respuesta['estado']);
        self::assertNull($respuesta['uuid']);
        self::assertSame($nativo === null ? null : 'TIM-29-'.self::INTENTO, $respuesta['operacion_id']);
    }

    public function testSoloConfirmaUuidCuandoLoAcreditanLaFacturaYElSello(): void
    {
        $fila = $this->timbrado(['intento' => self::INTENTO, 'estado_intento' => 'completo',
            'uuid_intento' => self::UUID, 'folio_fiscal' => self::UUID, 'uuid_sello' => self::UUID, 'sellos' => 1]);
        $api = $this->api([
            ['SELECT 1 FROM adm_accion_grupo', [7, 'fc_factura', 'lista'], 1],
            ['LEFT JOIN fc_timbrado_intento', [29], $fila],
            ['SELECT 1 FROM adm_accion_grupo', [7, 'fc_factura', 'lista'], 1],
            ['LEFT JOIN fc_timbrado_intento', [29], array_replace($fila, ['sellos' => 2])],
        ]);
        $operacion = 'TIM-29-'.self::INTENTO;
        [, $confirmada] = $api->consulta_operacion_timbre($operacion);
        [, $incierta] = $api->consulta_operacion_timbre($operacion);
        self::assertSame($operacion, $confirmada['operacion_id']);
        self::assertSame('TIMBRADO', $confirmada['estado']);
        self::assertSame(self::UUID, $confirmada['uuid']);
        self::assertSame('POR_VERIFICAR', $incierta['estado']);
        self::assertNull($incierta['uuid']);
    }

    public function testUnIntentoHistoricoRechazadoNoTomaElUuidDeOtroIntento(): void
    {
        $fila = $this->timbrado(['intento' => str_repeat('2', 32), 'estado_intento' => 'completo',
            'uuid_intento' => self::UUID, 'folio_fiscal' => self::UUID, 'uuid_sello' => self::UUID, 'sellos' => 1]);
        $api = $this->api([
            ['SELECT 1 FROM adm_accion_grupo', [7, 'fc_factura', 'lista'], 1],
            ['LEFT JOIN fc_timbrado_intento', [29], $fila],
            ['FROM information_schema.TABLES', ['fc_timbrado_historial'], 1],
            ['FROM fc_timbrado_historial', [29, self::INTENTO],
                ['intento' => self::INTENTO, 'estado_intento' => 'rechazado', 'uuid_intento' => '',
                    'codigo' => 'CFDI40130', 'fecha_update' => '2026-12-15 08:30:00']],
        ]);
        [, $respuesta] = $api->consulta_operacion_timbre('TIM-29-'.self::INTENTO);
        self::assertSame('RECHAZADO', $respuesta['estado']);
        self::assertNull($respuesta['uuid']);
    }

    public function testRequiereGrupoAutorizadoAntesDeConsultarLaFactura(): void
    {
        $api = $this->api([['SELECT 1 FROM adm_accion_grupo', [7, 'fc_factura', 'lista'], false]]);
        $this->expectExceptionCode(403);
        $api->consulta_timbre(29);
    }

    public function testPrevalidaSustitucionSinEnviarYRequiereConfirmacionIndependiente(): void
    {
        $api = $this->api([
            ...$this->permisos('cancela_bd'),
            ['FROM fc_factura f', [29], $this->factura()],
            ['FROM fc_cancelacion_api WHERE', [29, self::UUID], false],
            ['FROM cat_sat_motivo_cancelacion', null, [['id' => 4, 'codigo' => '01', 'descripcion' => 'Con relación']]],
            ['fc_factura_relacionada', [self::SUSTITUTO, 11, 29, 29, self::UUID], 1],
            ['SELECT 1 FROM adm_accion_grupo', [7, 'fc_nota_credito', 'lista'], false],
            ['SELECT 1 FROM adm_accion_grupo', [7, 'fc_complemento_pago', 'lista'], false],
        ]);
        [$http, $respuesta] = $api->valida_sustitucion(29, ['uuid_sustitucion' => self::SUSTITUTO]);
        self::assertSame(200, $http);
        self::assertTrue($respuesta['sustitucion_valida']);
        self::assertTrue($respuesta['requiere_cancelacion_independiente']);
        self::assertSame('04', $respuesta['tipo_relacion']);
        self::assertSame([], $respuesta['dependencias']);
    }

    public function testPrevalidaOperacionPendienteSinAutorizarOtraCancelacion(): void
    {
        $operacion = ['id' => self::CAN, 'uuid' => self::UUID, 'estado' => 'POR_VERIFICAR', 'motivo' => '02',
            'uuid_sustitucion' => null, 'fecha_alta' => '2026-12-15 08:15:00', 'fecha_update' => '2026-12-15 08:15:00',
            'con_acuse' => 0, 'origen' => 'api'];
        $api = $this->api([
            ...$this->permisos('cancela_bd'),
            ['FROM fc_factura f', [29], $this->factura()],
            ['FROM fc_cancelacion_api WHERE', [29, self::UUID], $operacion],
            ['FROM cat_sat_motivo_cancelacion', null, [['id' => 9, 'codigo' => '02', 'descripcion' => 'Sin relación']]],
            ['SELECT 1 FROM adm_accion_grupo', [7, 'fc_nota_credito', 'lista'], 1],
            ['FROM fc_nc_rel', [29], 2],
            ['SELECT 1 FROM adm_accion_grupo', [7, 'fc_complemento_pago', 'lista'], false],
        ]);
        [, $respuesta] = $api->prevalida_cancelacion(29, ['motivo' => '02']);
        self::assertFalse($respuesta['listo_para_solicitar']);
        self::assertSame('CANCELACION_REGISTRADA', $respuesta['bloqueos'][0]['codigo']);
        self::assertSame(self::CAN, $respuesta['operacion_pendiente']['operacion_id']);
        self::assertSame(['notas_credito' => 2], $respuesta['dependencias']);
    }

    public function testElHistorialPermiteRecuperarLaOperacionPendienteConPaginacion(): void
    {
        $operacion = ['id' => self::CAN, 'uuid' => self::UUID, 'estado' => 'ENVIANDO', 'motivo' => '02',
            'uuid_sustitucion' => null, 'fecha_alta' => '2026-12-15 08:15:00', 'fecha_update' => '2026-12-15 08:15:00',
            'con_acuse' => 0, 'origen' => 'api'];
        $legado = array_replace($operacion, ['id' => '9', 'origen' => 'web_legado', 'estado' => 'POR_VERIFICAR']);
        $api = $this->api([
            ...$this->permisos('verifica_cancelacion'),
            ['FROM fc_factura f', [29], $this->factura()],
            ['LIMIT 2 OFFSET 0', [29, 29], [$operacion, $legado]],
        ]);
        [$http, $respuesta] = $api->cancelaciones(29, ['limite' => '1', 'offset' => '0']);
        self::assertSame(200, $http);
        self::assertCount(1, $respuesta['registros']);
        self::assertSame(self::CAN, $respuesta['registros'][0]['operacion_id']);
        self::assertSame('ENVIANDO', $respuesta['registros'][0]['estado']);
        self::assertSame(1, $respuesta['siguiente']);
    }

    public function testElAcuseConUuidIncorrectoNoSeExpone(): void
    {
        $api = $this->api([
            ...$this->permisos('verifica_cancelacion'),
            ['FROM fc_cancelacion_api a JOIN fc_factura', [self::CAN], [
                'acuse' => $this->xml(self::SUSTITUTO), 'uuid' => self::UUID, 'folio_fiscal' => self::UUID,
                'estado' => 'CANCELADA', 'factura_id' => 29,
            ]],
        ]);
        [$http, $respuesta] = $api->acuse(self::CAN);
        self::assertSame(409, $http);
        self::assertSame('ACUSE_PENDIENTE', $respuesta['codigo']);
        self::assertArrayNotHasKey('archivo', $respuesta);
    }

    public function testElAcuseValidoConservaLosBytesDelXml(): void
    {
        $xml = $this->xml(self::UUID);
        $api = $this->api([
            ...$this->permisos('verifica_cancelacion'),
            ['FROM fc_cancelacion_api a JOIN fc_factura', [self::CAN], [
                'acuse' => base64_encode($xml), 'uuid' => self::UUID, 'folio_fiscal' => self::UUID,
                'estado' => 'CANCELADA', 'factura_id' => 29,
            ]],
        ]);
        [$http, $respuesta] = $api->acuse(self::CAN);
        self::assertSame(200, $http);
        self::assertSame(['archivo' => $xml, 'formato' => 'xml', 'nombre' => self::CAN.'.xml'], $respuesta);
        self::assertNull(_emision_acuse_api::xml_asociado('<!DOCTYPE Acuse>'.$xml, self::UUID));
    }

    private function api(array $consultas): _emision_seguimiento_api
    {
        $pdo = $this->createMock(PDO::class);
        $pdo->expects(self::never())->method('beginTransaction');
        $preparadas = array_filter($consultas, static fn(array $consulta): bool => $consulta[1] !== null);
        $directas = array_filter($consultas, static fn(array $consulta): bool => $consulta[1] === null);
        $pdo->expects(self::exactly(count($preparadas)))->method('prepare')
            ->willReturnCallback(function (string $sql) use (&$consultas): PDOStatement {
                return $this->sentencia($sql, array_shift($consultas));
            });
        $pdo->expects(self::exactly(count($directas)))->method('query')
            ->willReturnCallback(function (string $sql) use (&$consultas): PDOStatement {
                return $this->sentencia($sql, array_shift($consultas));
            });
        return new _emision_seguimiento_api($pdo, 7);
    }

    private function sentencia(string $sql, array $consulta): PDOStatement
    {
        [$parte, $parametros, $resultado] = $consulta;
        self::assertStringStartsWith('SELECT ', $sql);
        self::assertStringContainsString($parte, $sql);
        $stmt = $this->createMock(PDOStatement::class);
        if ($parametros !== null) {
            $stmt->expects(self::once())->method('execute')->with($parametros)->willReturn(true);
        }
        $stmt->method('fetch')->willReturn($resultado);
        $stmt->method('fetchColumn')->willReturn($resultado);
        $stmt->method('fetchAll')->willReturn(is_array($resultado) ? $resultado : []);
        return $stmt;
    }

    private function permisos(string $accion): array
    {
        return [
            ['SELECT 1 FROM adm_accion_grupo', [7, 'fc_factura', 'lista'], 1],
            ['SELECT 1 FROM adm_accion_grupo', [7, 'fc_factura', $accion], 1],
        ];
    }

    private function timbrado(array $campos): array
    {
        return $campos + ['id' => 29, 'folio_fiscal' => 'SIN UUID', 'etapa' => 'ALTA', 'sellos' => 0,
            'uuid_sello' => null, 'uuid_intento' => null, 'codigo' => null, 'fecha_update' => null];
    }

    private function factura(): array
    {
        return ['id' => 29, 'etapa' => 'TIMBRADO', 'status' => 'activo', 'serie' => 'F', 'folio' => '0012',
            'folio_fiscal' => self::UUID, 'total' => '100.00', 'emisor_id' => 11, 'receptor' => 'CLIENTE FICTICIO',
            'rfc_receptor' => 'XAXX010101000', 'sellos' => 1, 'uuid_sello' => self::UUID, 'cancelacion_local' => 0];
    }

    private function xml(string $uuid): string
    {
        return '<?xml version="1.0"?><Acuse xmlns="http://cancelacfd.sat.gob.mx">'
            .'<Folios><UUID>'.$uuid.'</UUID></Folios></Acuse>';
    }
}
