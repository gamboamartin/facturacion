<?php
declare(strict_types=1);

namespace gamboamartin\errores {
    final class errores
    {
        public static bool $error = false;
    }
}

namespace gamboamartin\cat_sat\models {
    final class cat_sat_conf_imps
    {
        public function __construct(\PDO $link)
        {
        }

        public function get_impuestos(int $id): object
        {
            \PHPUnit\Framework\Assert::assertSame(19, $id);
            return (object)[
                'traslados' => [['cat_sat_factor_factor' => '0.160000', 'cat_sat_tipo_factor_codigo' => 'Tasa']],
                'retenciones' => [['cat_sat_factor_factor' => '0.040000', 'cat_sat_tipo_factor_codigo' => 'Tasa']],
            ];
        }
    }
}

namespace gamboamartin\facturacion\models {
    final class com_producto
    {
        public function __construct(\PDO $link)
        {
        }

        public function precio_aplicable_row(int $cliente, int $producto, ?string $fecha = null): array
        {
            \PHPUnit\Framework\Assert::assertSame([31, 61, '2026-01-10'], [$cliente, $producto, $fecha]);
            return [
                'com_producto_precio' => '1500.00', 'cat_sat_conf_imps_id' => 19,
                'precio_origen' => 'cliente_vigente', 'precio_vigencia' => ['id' => 29],
            ];
        }
    }
}

namespace {
    use gamboamartin\facturacion\models\_cliente_error_api;
    use gamboamartin\facturacion\models\_emision_partidas_api;
    use PHPUnit\Framework\TestCase;

    foreach (['_cliente_error_api', '_permiso_accion_api', '_catalogo_facturacion_api',
        '_producto_precio_calculo', '_emision_partidas_api'] as $modelo) {
        require_once dirname(__DIR__, 3) . "/orm/$modelo.php";
    }

    final class EmisionPartidasApiTest extends TestCase
    {
        public function testCotizaPartidaConMotorYProyectaImportesSinEscribir(): void
        {
            $pdo = new PartidasPdoDoble(
                acciones: ['lista', 'alta_partida_bd'],
                quote: ['base'=>'3000.00','descuento'=>'0.00','subtotal'=>'3000.00',
                    'impuestos_trasladados'=>'480.00','impuestos_retenidos'=>'120.00','total'=>'3360.00','excede_base'=>0],
                parametrosCotizacion: ['0.160000', '0.040000', '0', '1500.00', '2'],
                totales: ['base'=>'3000.00','descuento'=>'0.00','subtotal'=>'3000.00',
                    'impuestos_trasladados'=>'480.00','impuestos_retenidos'=>'120.00','total'=>'3360.00'],
            );

            $r = (new _emision_partidas_api($pdo, 4, 72))->valida(11, [
                'operacion' => 'alta', 'datos' => ['com_producto_id'=>61, 'cantidad'=>'2'],
            ]);

            self::assertTrue($r['listo_para_guardar']);
            self::assertSame('1500.00', $r['datos']['valor_unitario']);
            self::assertSame('Servicio ficticio', $r['datos']['descripcion']);
            self::assertSame(19, $r['datos']['cat_sat_conf_imps_id']);
            self::assertSame(29, $r['partida']['vigencia_id']);
            self::assertSame('cliente_vigente', $r['partida']['origen_precio']);
            self::assertSame('3360.00', $r['totales_factura']['total']);
        }

        public function testDeniegaPrecioManualAlGrupoSinSuAccion(): void
        {
            $pdo = new PartidasPdoDoble(
                acciones: ['lista', 'alta_partida_bd'],
                quote: ['base'=>'1650.00','descuento'=>'0.00','subtotal'=>'1650.00',
                    'impuestos_trasladados'=>'264.00','impuestos_retenidos'=>'66.00','total'=>'1848.00','excede_base'=>0],
                parametrosCotizacion: ['0.160000', '0.040000', '0', '1650', '1'],
            );
            $this->expectException(_cliente_error_api::class);
            $this->expectExceptionCode(403);
            (new _emision_partidas_api($pdo, 4, 72))->valida(11, [
                'operacion'=>'alta', 'datos'=>['com_producto_id'=>61,'cantidad'=>'1','valor_unitario'=>'1650','motivo'=>'Prueba'],
            ]);
        }

        public function testMotivoYActorQuedanEnLaAuditoriaDelPrecioYElDescuento(): void
        {
            $pdo = new PartidasPdoDoble(
                acciones: ['alta_partida_bd','precio_manual_api','descuento_partida_api'],
                quote: ['base'=>'1650.00','descuento'=>'165.00','subtotal'=>'1485.00',
                    'impuestos_trasladados'=>'237.60','impuestos_retenidos'=>'59.40','total'=>'1663.20','excede_base'=>0],
                parametrosCotizacion: ['0.160000','0.040000','10','1650','1'],
            );
            $r = (new _emision_partidas_api($pdo, 4, 72))->prepara(PartidasPdoDoble::factura(), 'POST', null, [
                'com_producto_id'=>61,'cantidad'=>'1','valor_unitario'=>'1650','descuento_porcentaje'=>'10',
                'motivo'=>'Ajuste comercial de prueba',
            ]);
            self::assertSame('165.00', $r['datos']['descuento']);
            self::assertSame(['usuario_id'=>72,'origen_precio'=>'manual','valor_unitario_anterior'=>'1500.00',
                'valor_unitario_nuevo'=>'1650','descuento_anterior'=>'0','descuento_nuevo'=>'165.00',
                'motivo'=>'Ajuste comercial de prueba'], $r['auditoria']);
        }

        public function testRechazaDescuentoPorcentualMayorACien(): void
        {
            $pdo = new PartidasPdoDoble(acciones: ['lista', 'alta_partida_bd', 'descuento_partida_api']);
            $r = (new _emision_partidas_api($pdo, 4, 72))->valida(11, [
                'operacion'=>'alta', 'datos'=>['com_producto_id'=>61,'cantidad'=>'1','descuento_porcentaje'=>'100.0001'],
            ]);
            self::assertFalse($r['listo_para_guardar']);
            self::assertSame('DESCUENTO_PORCENTAJE_INVALIDO', $r['errores'][0]['codigo']);
        }

        public function testEdicionConservaPrecioYReglasFiscalesDeLaPartida(): void
        {
            $pdo = new PartidasPdoDoble(
                acciones: ['modifica_partida_bd'],
                quote: ['base'=>'3900.00','descuento'=>'100.00','subtotal'=>'3800.00',
                    'impuestos_trasladados'=>'304.00','impuestos_retenidos'=>'0.00','total'=>'4104.00','excede_base'=>0],
                parametrosCotizacion: ['0.080000','100.00','1300.0000','3'],
                partida: self::partida(),
            );
            $r = (new _emision_partidas_api($pdo, 4, 72))->prepara(PartidasPdoDoble::factura(), 'PATCH', 21, ['cantidad'=>'3']);
            self::assertSame('1300.0000', $r['datos']['valor_unitario']);
            self::assertSame('100.00', $r['datos']['descuento']);
            self::assertArrayNotHasKey('cat_sat_conf_imps_id', $r['datos']);
            self::assertSame('conservado', $r['partida']['origen_precio']);
            self::assertSame([], $r['auditoria']);
        }

        public function testSimulaRetiroDeUltimaPartidaConTotalesEnCero(): void
        {
            $pdo = new PartidasPdoDoble(acciones: ['lista', 'elimina_partida_api'], partida: self::partida(),
                totales: array_fill_keys(['base','descuento','subtotal','impuestos_trasladados','impuestos_retenidos','total'], '0.00'));
            $r = (new _emision_partidas_api($pdo, 4, 72))->valida(11, ['operacion'=>'retiro','partida_id'=>21]);
            self::assertTrue($r['listo_para_guardar']);
            self::assertNull($r['partida']);
            self::assertSame('0.00', $r['totales_factura']['total']);
            self::assertSame(['0','0','0','0','0','0',11,21], $pdo->parametrosTotales);
        }

        public function testRecalculoNoAplicaCambiosDeUnaSimulacion(): void
        {
            $pdo = new PartidasPdoDoble(acciones: ['lista', 'modifica_partida_bd']);
            $this->expectException(_cliente_error_api::class);
            $this->expectExceptionCode(409);
            (new _emision_partidas_api($pdo, 4, 72))->recalcula(11, ['simular'=>false], 'ficticia');
        }

        private static function partida(): array
        {
            return [
                'id'=>21,'com_producto_id'=>61,'codigo'=>'CONCEPTO','descripcion'=>'Concepto ficticio',
                'cantidad'=>'2.0000','valor_unitario'=>'1300.0000','base'=>'2600.00','descuento'=>'100.00',
                'subtotal'=>'2500.00','impuestos_trasladados'=>'200.00','impuestos_retenidos'=>'0.00','total'=>'2700.00',
                'unidad_id'=>3,'unidad_codigo'=>'E48','unidad_descripcion'=>'Unidad de servicio',
            ];
        }
    }

    final class PartidasPdoDoble extends PDO
    {
        public array $parametrosTotales = [];

        public function __construct(
            private readonly array $acciones,
            private readonly array $quote = [],
            private readonly array $parametrosCotizacion = [],
            private readonly array $partida = [],
            private readonly array $totales = [],
        ) {
        }

        public function inTransaction(): bool
        {
            return false;
        }

        public function prepare(string $query, array $options = []): PDOStatement|false
        {
            \PHPUnit\Framework\Assert::assertStringStartsWith('SELECT', $query);
            return new PartidasConsultaDoble(fn(array $parametros): array => $this->filas($query, $parametros));
        }

        private function filas(string $sql, array $parametros): array
        {
            if (str_contains($sql, 'FROM adm_accion_grupo')) {
                \PHPUnit\Framework\Assert::assertSame([4, 'fc_factura'], array_slice($parametros, 0, 2));
                return in_array($parametros[2], $this->acciones, true) ? [[1]] : [];
            }
            if (str_contains($sql, 'FROM fc_factura f')) {
                \PHPUnit\Framework\Assert::assertSame([11], $parametros);
                return [self::factura()];
            }
            if (str_contains($sql, 'FROM com_producto WHERE')) {
                \PHPUnit\Framework\Assert::assertSame([61], $parametros);
                return [['descripcion' => 'Servicio ficticio']];
            }
            if (str_contains($sql, 'FROM fc_partida p')) {
                \PHPUnit\Framework\Assert::assertSame([11, 21], $parametros);
                return [$this->partida];
            }
            if (str_contains($sql, 'FROM fc_traslado i')) {
                \PHPUnit\Framework\Assert::assertSame([21], $parametros);
                return [['cat_sat_factor_factor'=>'0.080000','cat_sat_tipo_factor_codigo'=>'Tasa']];
            }
            if (str_contains($sql, 'FROM fc_retenido i')) {
                \PHPUnit\Framework\Assert::assertSame([21], $parametros);
                return [];
            }
            if (str_contains($sql, 'excede_base')) {
                \PHPUnit\Framework\Assert::assertSame($this->parametrosCotizacion, $parametros);
                return [$this->quote];
            }
            if (str_contains($sql, 'FROM fc_partida WHERE')) {
                $this->parametrosTotales = $parametros;
                return [$this->totales];
            }
            throw new LogicException('Consulta no esperada en la prueba.');
        }

        public static function factura(): array
        {
            return [
                'id'=>11,'serie'=>'T','folio'=>'T0011','folio_fiscal'=>'SIN UUID','fecha_emision'=>'2026-01-10 10:00:00',
                'etapa'=>'ALTA','status'=>'activo','fc_csd_id'=>41,'com_sucursal_id'=>51,
                'emisor_id'=>23,'emisor_razon_social'=>'Emisor ficticio','emisor_rfc'=>'AAA010101AAA',
                'com_cliente_id'=>31,'receptor_razon_social'=>'Receptor ficticio','receptor_rfc'=>'XAXX010101000',
                'moneda'=>'MXN',
            ];
        }
    }

    final class PartidasConsultaDoble extends PDOStatement
    {
        private array $filas = [];

        public function __construct(private readonly Closure $resuelve)
        {
        }

        public function execute(?array $params = null): bool
        {
            $this->filas = ($this->resuelve)($params ?? []);
            return true;
        }

        public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
        {
            return array_shift($this->filas) ?? false;
        }

        public function fetchColumn(int $column = 0): mixed
        {
            return array_values($this->filas[0] ?? [])[$column] ?? false;
        }

        public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
        {
            return $this->filas;
        }
    }
}
