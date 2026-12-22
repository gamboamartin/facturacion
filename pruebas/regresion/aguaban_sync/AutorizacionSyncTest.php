<?php
declare(strict_types=1);

use base_movil\v1\proyectos\aguaban\sincronizacion;
use gamboamartin\facturacion\models\aguaban_lectura;
use gamboamartin\facturacion\models\aguaban_lectura_evidencia;
use PHPUnit\Framework\TestCase;

final class AutorizacionSyncTest extends TestCase
{
    private const UUID = '10000000-0000-4000-8000-00000000000a';
    private const FECHA = '2026-12-03';

    private SyncPDO $pdo;
    private sincronizacion $servicio;

    protected function setUp(): void
    {
        require_once __DIR__ . '/soporte.php';
        require_once RAIZ_REPOSITORIO_PRUEBAS . '/orm/_aguaban_ruta_acceso.php';
        require_once RAIZ_REPOSITORIO_PRUEBAS . '/orm/_aguaban_consumo.php';
        require_once RAIZ_REPOSITORIO_PRUEBAS . '/orm/_aguaban_cierre.php';
        require_once RAIZ_REPOSITORIO_PRUEBAS . '/api/base_movil/proyectos/aguaban/sincronizacion.php';

        $this->pdo = new SyncPDO();
        $this->servicio = new sincronizacion($this->pdo);
        aguaban_lectura::$altas = [];
        aguaban_lectura_evidencia::$altas = 0;
        \gamboamartin\errores\errores::$error = false;
        SyncFixture::$body = '';
        SyncFixture::$claims = ['sub' => 7];
        $_SESSION = [];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        http_response_code(200);
    }

    private function llama(string $metodo, array $argumentos): mixed
    {
        return (new ReflectionMethod($this->servicio, $metodo))->invokeArgs($this->servicio, $argumentos);
    }

    private function lectura(array $cambios = []): array
    {
        return $cambios + [
            'uuid' => self::UUID,
            'aguaban_punto_medicion_id' => 10,
            'fecha_programada' => self::FECHA,
            'lectura_actual' => 120,
            'fecha_lectura_campo' => self::FECHA . ' 12:00:00',
        ];
    }

    private function lectura_guardada(array $cambios = []): array
    {
        return $cambios + [
            'id' => 42,
            'aguaban_punto_medicion_id' => 10,
            'aguaban_medidor_id' => null,
            'adm_usuario_id' => 7,
            'fecha_programada' => self::FECHA,
            'turno' => 'manana',
        ];
    }

    private function procesa(array $cambios = []): array
    {
        return $this->llama('procesa_lectura', [
            $this->lectura($cambios),
            7,
            self::FECHA . ' 12:01:00',
            '127.0.0.1',
            new aguaban_lectura($this->pdo),
            new aguaban_lectura_evidencia($this->pdo),
        ]);
    }

    private function lote(array $lecturas): array
    {
        $this->pdo->tx = false;
        SyncFixture::$body = json_encode(['lecturas' => $lecturas], JSON_THROW_ON_ERROR);
        return $this->servicio->aguaban_sincroniza_lecturas();
    }

    private function procesa_evidencia(): array
    {
        $evidencia = [
            'uuid' => 'EVIDENCIA-QA',
            'tipo_evidencia' => 'foto',
            'sha256_hash' => str_repeat('a', 64),
            'ruta_almacenamiento' => 'archivos/qa.jpg',
            'tamano_bytes' => 123,
            'mimetype' => 'image/jpeg',
        ];
        return $this->llama('procesa_evidencia', [
            $evidencia, 42, self::UUID, new aguaban_lectura_evidencia($this->pdo),
        ]);
    }

    private function verifica_conflicto_lectura(array $resultado): void
    {
        self::assertSame(409, $resultado['http_code']);
        self::assertArrayNotHasKey('aguaban_lectura_id', $resultado);
        self::assertSame([], aguaban_lectura::$altas);
        self::assertSame(0, aguaban_lectura_evidencia::$altas);
    }

    public function testOperadorActivoPuedeCapturarConLecturasBloqueadas(): void
    {
        self::assertSame(50, $this->procesa()['aguaban_lectura_id']);
        self::assertCount(1, aguaban_lectura::$altas);
        self::assertNotEmpty($this->pdo->sql);
        foreach ($this->pdo->sql as $consulta) {
            self::assertStringContainsString('LOCK IN SHARE MODE', $consulta);
        }
    }

    public function testOtraRutaActivaPermiteCapturar(): void
    {
        $this->pdo->ruta['adm_usuario_id'] = 9;
        self::assertSame(50, $this->procesa()['aguaban_lectura_id']);
        self::assertCount(1, aguaban_lectura::$altas);
        self::assertFalse($this->pdo->adminActual);
        $consulta = $this->pdo->sql[3];
        self::assertStringContainsString('JOIN aguaban_ruta', $consulta);
        self::assertStringNotContainsString('r.adm_usuario_id', $consulta);
    }

    public function testActorOGrupoInactivoDenegado(): void
    {
        $this->pdo->activo = false;
        $resultado = $this->lote([$this->lectura()]);
        self::assertSame(403, $resultado['http_code']);
        self::assertSame([], aguaban_lectura::$altas);
        self::assertCount(1, $this->pdo->sql);
        self::assertStringContainsString("u.status='activo' AND g.status='activo'", $this->pdo->sql[0]);
    }

    public function testPuntoDeRutaInactivaDenegadoAntesDeConsultarUuid(): void
    {
        $this->pdo->ruta['status'] = 'inactivo';
        $resultado = $this->lote([$this->lectura()]);
        self::assertSame(404, $resultado['http_code']);
        self::assertSame([], aguaban_lectura::$altas);
        self::assertStringContainsString("r.status = 'activo'", $this->pdo->sql[3]);
        self::assertStringNotContainsString('FROM aguaban_lectura', implode(' ', $this->pdo->sql));
    }

    public function testRutaActivaSinAsignacionPermiteCapturar(): void
    {
        $this->pdo->ruta['adm_usuario_id'] = null;
        self::assertSame(50, $this->procesa()['aguaban_lectura_id']);
        self::assertCount(1, aguaban_lectura::$altas);
    }

    public function testAdminConPermisoActualPuedeOtraRuta(): void
    {
        $this->pdo->adminActual = $this->pdo->guardAdmin = true;
        $this->pdo->ruta['adm_usuario_id'] = 9;
        self::assertSame(50, $this->procesa()['aguaban_lectura_id']);
        self::assertStringContainsString('SELECT DISTINCT a.descripcion', implode(' ', $this->pdo->sql));
    }

    public function testSnapshotPermisoViejoNoAutorizaRevocado(): void
    {
        $this->pdo->guardAdmin = true;
        $this->pdo->adminActual = false;
        $this->pdo->lectura = $this->lectura_guardada(['adm_usuario_id' => 9]);
        $this->verifica_conflicto_lectura($this->procesa());
    }

    public function testGuardCompartidoSigueSiendoObligatorio(): void
    {
        $this->pdo->adminActual = true;
        $this->pdo->guardAdmin = false;
        $this->pdo->lectura = $this->lectura_guardada(['adm_usuario_id' => 9]);
        $this->verifica_conflicto_lectura($this->procesa());
    }

    public function testDuplicadoPropioRetornaIdSinInsertar(): void
    {
        $this->pdo->lectura = $this->lectura_guardada();
        $resultado = $this->procesa(['uuid' => strtoupper(self::UUID)]);
        self::assertSame(self::UUID, $resultado['uuid']);
        self::assertSame(42, $resultado['aguaban_lectura_id']);
        self::assertTrue($resultado['duplicada']);
        self::assertSame([], aguaban_lectura::$altas);
    }

    public function testUuidOtroPuntoRetornaConflictoSinIdNiInsertar(): void
    {
        $this->pdo->lectura = $this->lectura_guardada(['aguaban_punto_medicion_id' => 11]);
        $this->verifica_conflicto_lectura($this->procesa());
    }

    public function testUuidOtroActorRetornaConflicto(): void
    {
        $this->pdo->lectura = $this->lectura_guardada(['adm_usuario_id' => 9]);
        $this->verifica_conflicto_lectura($this->procesa());
    }

    public function testAdminSupervisaDuplicadoSinCambiarAutor(): void
    {
        $this->pdo->adminActual = $this->pdo->guardAdmin = true;
        $this->pdo->lectura = $this->lectura_guardada(['adm_usuario_id' => 9]);
        self::assertSame(42, $this->procesa()['aguaban_lectura_id']);
        self::assertSame([], aguaban_lectura::$altas);
        self::assertSame(9, $this->pdo->lectura['adm_usuario_id']);
    }

    public function testEvidenciaAjenaNoDevuelveIdNiInserta(): void
    {
        $this->pdo->evidencia = ['id' => 80, 'aguaban_lectura_id' => 99, 'aguaban_lectura_uuid' => self::UUID];
        $resultado = $this->procesa_evidencia();
        self::assertSame(409, $resultado['http_code']);
        self::assertArrayNotHasKey('aguaban_lectura_evidencia_id', $resultado);
        self::assertSame(0, aguaban_lectura_evidencia::$altas);
    }

    public function testEvidenciaMismoIdPeroUuidInconsistenteRechazada(): void
    {
        $this->pdo->evidencia = ['id' => 80, 'aguaban_lectura_id' => 42, 'aguaban_lectura_uuid' => 'OTRA'];
        self::assertSame(409, $this->procesa_evidencia()['http_code']);
    }

    public function testEvidenciaPropiaEsIdempotenteYSinDml(): void
    {
        $this->pdo->evidencia = ['id' => 80, 'aguaban_lectura_id' => 42, 'aguaban_lectura_uuid' => strtoupper(self::UUID)];
        $resultado = $this->procesa_evidencia();
        self::assertSame(80, $resultado['aguaban_lectura_evidencia_id']);
        self::assertTrue($resultado['duplicada']);
        self::assertSame(0, aguaban_lectura_evidencia::$altas);
    }

    public function testAutorizacionSinTransaccionFallaCerrado(): void
    {
        $this->pdo->tx = false;
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('La autorización requiere una transacción.');
        $this->llama('autoriza_punto_medicion', [7, 10]);
    }

    public function testLoteEnOtraRutaConfirmaConAutorAutenticado(): void
    {
        $this->pdo->ruta['adm_usuario_id'] = 9;
        $resultado = $this->lote([$this->lectura()]);
        self::assertTrue($resultado['exito']);
        self::assertSame(0, $this->pdo->rollbacks);
        self::assertSame(1, $this->pdo->commits);
        self::assertCount(1, aguaban_lectura::$altas);
        self::assertSame(7, aguaban_lectura::$altas[0]['adm_usuario_id']);
    }

    public function testAuditDeSesionPreviaSeReemplazaPorJwt(): void
    {
        $_SESSION['usuario_id'] = 99;
        $resultado = $this->lote([$this->lectura()]);
        self::assertTrue($resultado['exito']);
        self::assertSame(7, $_SESSION['usuario_id']);
        self::assertSame(7, aguaban_lectura::$altas[0]['adm_usuario_id']);
        self::assertSame(1, $this->pdo->commits);
    }

    public function testAuxiliaresNoSonAccionesPublicasDescubribles(): void
    {
        $metodos = (new ReflectionClass(sincronizacion::class))->getMethods(ReflectionMethod::IS_PUBLIC);
        $acciones = array_filter($metodos, static fn(ReflectionMethod $metodo): bool => !$metodo->isConstructor());
        self::assertSame(['aguaban_sincroniza_lecturas'], array_values(array_column($acciones, 'name')));
    }

    public function testPuntoObligatorioNoCreaContingenciaNiResuelveUnaTomaAnterior(): void
    {
        $lectura = $this->lectura(['aguaban_toma_id' => 10, 'codigo_toma' => 'PUNTO-QA', 'numero_serie_medidor' => 'QA']);
        unset($lectura['aguaban_punto_medicion_id']);
        self::assertSame(400, $this->lote([$lectura])['http_code']);
        self::assertSame([], aguaban_lectura::$altas);
        self::assertStringNotContainsString('FROM aguaban_punto_medicion', implode(' ', $this->pdo->sql));
        self::assertStringNotContainsString('FROM aguaban_toma', implode(' ', $this->pdo->sql));
    }

    public function testPuntoInvalidoNoConsultaReferenciasNiDaAltas(): void
    {
        foreach ([null, false, true, 0, -1, 1.5, [], '0', '-1', '1.5', 'abc', str_repeat('9', 40)] as $id) {
            self::assertSame(400, $this->procesa(['aguaban_punto_medicion_id' => $id])['http_code']);
        }
        self::assertStringNotContainsString('FROM aguaban_punto_medicion', implode(' ', $this->pdo->sql));
        self::assertSame([], aguaban_lectura::$altas);
    }

    public function testPuntoInexistenteInactivoOAdministrativoNoCreaRegistro(): void
    {
        $punto = $this->pdo->punto;
        foreach ([[], ['status' => 'inactivo'] + $punto, ['codigo' => 'SIN_PUNTO'] + $punto,
            ['codigo' => 'POR_DEFINIR'] + $punto, ['tipo_punto' => 'administrativo'] + $punto] as $referencia) {
            $this->pdo->punto = $referencia;
            self::assertSame(404, $this->procesa()['http_code']);
        }
        self::assertSame([], aguaban_lectura::$altas);
        $consultas = implode(' ', $this->pdo->sql);
        self::assertStringContainsString("p.codigo NOT IN ('SIN_PUNTO', 'POR_DEFINIR')", $consultas);
        self::assertStringNotContainsString('FROM aguaban_lectura', $consultas);
        self::assertStringNotContainsString('INSERT ', $consultas);
    }

    public function testMedidorExplicitoDelPuntoSeConservaYElOmitidoNoSeInfiere(): void
    {
        self::assertSame(50, $this->procesa(['aguaban_medidor_id' => '21'])['aguaban_lectura_id']);
        self::assertSame(50, $this->procesa()['aguaban_lectura_id']);
        self::assertSame([21, null], array_column(aguaban_lectura::$altas, 'aguaban_medidor_id'));
        $consultas = array_filter($this->pdo->sql, static fn(string $consulta): bool => str_contains($consulta, 'FROM aguaban_medidor'));
        self::assertCount(1, $consultas);
        self::assertStringContainsString("m.aguaban_punto_medicion_id = ? AND m.status = 'activo' LOCK IN SHARE MODE", current($consultas));
        self::assertSame([21, 10], $this->pdo->parametros[array_key_first($consultas)]);
    }

    public function testMedidorDeOtroPuntoOInactivoGeneraConflictoAntesDeConsultarUuid(): void
    {
        $this->pdo->medidores[20]['aguaban_punto_medicion_id'] = 11;
        $this->pdo->medidores[21]['status'] = 'inactivo';
        foreach ([20, 21, 22] as $medidor) {
            $this->verifica_conflicto_lectura($this->procesa(['aguaban_medidor_id' => $medidor]));
        }
        self::assertStringNotContainsString('FROM aguaban_lectura', implode(' ', $this->pdo->sql));
    }

    public function testConservaAmbosMedidoresDelMismoPuntoFechaYTurno(): void
    {
        $respuesta = $this->lote([
            $this->lectura(['aguaban_medidor_id' => 20, 'lectura_actual' => 120]),
            $this->lectura([
                'uuid' => '10000000-0000-4000-8000-00000000000b',
                'aguaban_medidor_id' => 21,
                'lectura_actual' => 85,
            ]),
        ]);

        self::assertTrue($respuesta['exito']);
        self::assertSame(2, $respuesta['registros_procesados']);
        self::assertSame([10, 10], array_column(aguaban_lectura::$altas, 'aguaban_punto_medicion_id'));
        self::assertSame([20, 21], array_column(aguaban_lectura::$altas, 'aguaban_medidor_id'));
        self::assertSame(['manana', 'manana'], array_column(aguaban_lectura::$altas, 'turno'));
        self::assertSame(1, $this->pdo->commits);
    }

    public function testSincronizacionAnteriorNoInsertaDespuesDelCierre(): void
    {
        $this->pdo->cierresInstalados = $this->pdo->periodoCerrado = true;
        $resultado = $this->lote([$this->lectura()]);
        self::assertSame(409, $resultado['http_code']);
        self::assertSame([], aguaban_lectura::$altas);
        self::assertSame(1, $this->pdo->rollbacks);
    }

    public function testUuidOtroMedidorFechaOTurnoGeneraConflictoInclusoParaAdmin(): void
    {
        $this->pdo->adminActual = $this->pdo->guardAdmin = true;
        foreach ([['aguaban_medidor_id' => 20], ['fecha_programada' => '2026-12-02'], ['turno' => 'tarde']] as $diferencia) {
            $this->pdo->lectura = $this->lectura_guardada($diferencia);
            $this->verifica_conflicto_lectura($this->procesa());
        }
    }

    public function testJwtInvalidoNoIniciaLoteNiUsaSesionPhpAnterior(): void
    {
        $_SESSION['usuario_id'] = 99;
        SyncFixture::$claims = ['error' => true];
        self::assertSame(401, $this->lote([$this->lectura()])['http_code']);
        self::assertSame([], $this->pdo->sql);
        self::assertSame(0, $this->pdo->commits);
        self::assertSame([], aguaban_lectura::$altas);
    }

    public function testLoteConConflictoRevierteLaTransaccionSinConfirmarla(): void
    {
        $this->pdo->lectura = $this->lectura_guardada(['adm_usuario_id' => 9]);
        $this->verifica_conflicto_lectura($this->lote([$this->lectura()]));
        self::assertSame(1, $this->pdo->rollbacks);
        self::assertSame(0, $this->pdo->commits);
        self::assertFalse($this->pdo->inTransaction());
    }

    public function testReferenciasYDatosInvalidosSeRechazanAntesDeConsultarDuplicados(): void
    {
        $invalidos = [
            ['uuid' => 'LECTURA-QA'],
            ['fecha_programada' => '2026-02-30'],
            ['turno' => 'noche'],
            ['aguaban_medidor_id' => true],
            ['aguaban_cat_anomalia_id' => true],
        ];
        foreach ($invalidos as $cambios) {
            self::assertSame(400, $this->procesa($cambios)['http_code']);
        }
        self::assertSame([], aguaban_lectura::$altas);
        self::assertStringNotContainsString('FROM aguaban_lectura', implode(' ', $this->pdo->sql));
    }
}
