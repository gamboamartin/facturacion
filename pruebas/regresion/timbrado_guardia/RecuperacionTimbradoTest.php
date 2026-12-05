<?php
declare(strict_types=1);

use gamboamartin\errores\errores;
use gamboamartin\facturacion\models\{_timbrado_guardia, _timbrado_evidencia};
use PHPUnit\Framework\TestCase;
use Pruebas\TimbradoGuardia\Conexion;

final class RecuperacionTimbradoTest extends TestCase
{
    private Conexion $pdo;
    private _timbrado_guardia $guardia;
    private const UUID = '00000000-0000-4000-8000-000000000001';

    protected function setUp(): void
    {
        require_once __DIR__.'/soporte_guardia.php';
        require_once RAIZ_REPOSITORIO_PRUEBAS.'/orm/bloqueo_uso_csd.php';
        require_once RAIZ_REPOSITORIO_PRUEBAS.'/orm/_timbrado_guardia.php';
        errores::$error = false;
        $this->pdo = new Conexion();
        $this->guardia = new _timbrado_guardia($this->pdo);
    }

    private function revisionConRechazo(): string
    {
        $this->guardia->ejecutar(1, function (): array {
            $this->guardia->antes_pac(1);
            $error = ['error' => true, 'data' => [0 => 'Error', 6 => 'CFDI40130', 7 => 'CONTACTO-PRIVADO-FICTICIO']];
            errores::$error = true;
            $this->guardia->respuesta_pac(1, $error, true);
            return $error;
        });
        // Simula un intento pendiente de verificación que conserva evidencia exacta de rechazo.
        $this->pdo->intentos[1]['estado'] = 'revision_requerida';
        errores::$error = false;
        return $this->pdo->intentos[1]['intento'];
    }

    private function rechaza(callable $operacion): void
    {
        try { $operacion(); self::fail('Debió impedir el reinicio.'); }
        catch (RuntimeException $error) { self::assertNotSame('', $error->getMessage()); }
    }

    public function testRevisionExponeCodigoYHuellaSinRespuestaNiDatosPrivados(): void
    {
        $this->revisionConRechazo();
        $r = $this->guardia->revisar(1);
        self::assertTrue($r['puede_reinicializar']);
        self::assertTrue($r['evidencia']['confirmado_no_emitido']);
        self::assertSame('CFDI40130', $r['evidencia']['codigo_pac']);
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $r['evidencia']['huella_respuesta']);
        self::assertStringNotContainsString('CONTACTO-PRIVADO', json_encode($r));
        self::assertStringNotContainsString('xml_respuesta', json_encode($r));
    }

    public function testRechazoConfirmadoIndicaCorreccionSinReinicio(): void
    {
        $this->revisionConRechazo();
        $this->pdo->intentos[1]['estado'] = 'rechazado';
        $r = $this->guardia->revisar(1);
        self::assertFalse($r['puede_reinicializar']);
        self::assertTrue($r['evidencia']['confirmado_no_emitido']);
        self::assertStringContainsString('Rechazo confirmado', $r['motivo']);
        self::assertStringContainsString('No necesita reinicializar', $r['motivo']);
    }

    public function testReinicioManualConservaHistorialYNoCambiaFactura(): void
    {
        $token = $this->revisionConRechazo(); $fiscal = $this->pdo->facturas;
        $r = $this->guardia->reinicializar(1, $token, 41);
        self::assertTrue($r['reinicializado']);
        self::assertSame('preparando', $r['estado']);
        self::assertFalse($r['puede_reinicializar']);
        self::assertSame($token, $r['intento']);
        self::assertSame($fiscal, $this->pdo->facturas);
        self::assertSame([], $this->pdo->sellos);
        $eventos = array_column($this->pdo->historial, 'evento');
        self::assertContains('respuesta_pac', $eventos);
        self::assertContains('reinicio_autorizado', $eventos);
        $reinicio = array_values(array_filter($this->pdo->historial, static fn ($r): bool => $r['evento'] === 'reinicio_autorizado'))[0];
        self::assertSame(41, $reinicio['usuario_id']);
        self::assertSame('revision_requerida', $reinicio['estado']);
    }

    public function testSiguienteIntentoArchivaElAnteriorSinPerderRechazo(): void
    {
        $token = $this->revisionConRechazo();
        $this->guardia->reinicializar(1, $token, 41);
        $this->guardia->ejecutar(1, static function (): array { errores::$error = true; return ['error' => true]; });
        self::assertNotSame($token, $this->pdo->intentos[1]['intento']);
        $anteriores = array_filter($this->pdo->historial, static fn ($r): bool => $r['intento'] === $token);
        self::assertContains('intento_sustituido', array_column($anteriores, 'evento'));
        self::assertContains('CFDI40130', array_column($anteriores, 'codigo_pac'));
    }

    public function testDobleReinicioNoRepiteTransicion(): void
    {
        $token = $this->revisionConRechazo();
        $this->guardia->reinicializar(1, $token, 41);
        $this->rechaza(fn () => $this->guardia->reinicializar(1, $token, 41));
        self::assertCount(1, array_filter($this->pdo->historial, static fn ($r): bool => $r['evento'] === 'reinicio_autorizado'));
    }

    public function testTokenObsoletoImpideReinicio(): void
    {
        $this->revisionConRechazo();
        $this->rechaza(fn () => $this->guardia->reinicializar(1, str_repeat('b', 32), 41));
        self::assertSame('revision_requerida', $this->pdo->intentos[1]['estado']);
    }

    public function testUuidORespuestaXmlNuncaPermitenReinicio(): void
    {
        foreach (['uuid', 'folio', 'sello', 'xml'] as $tipo) {
            $this->setUp(); $token = $this->revisionConRechazo();
            if ($tipo === 'uuid') $this->pdo->intentos[1]['uuid'] = self::UUID;
            if ($tipo === 'folio') $this->pdo->facturas[1]['folio_fiscal'] = self::UUID;
            if ($tipo === 'sello') $this->pdo->sellos[1] = [self::UUID];
            if ($tipo === 'xml') $this->pdo->intentos[1]['xml_respuesta'] = '<respuesta-no-verificada/>';
            self::assertFalse($this->guardia->revisar(1)['puede_reinicializar'], $tipo);
            $this->rechaza(fn () => $this->guardia->reinicializar(1, $token, 41));
        }
    }

    public function testIntentoSinEvidenciaAntiguaSigueBloqueado(): void
    {
        $token = $this->revisionConRechazo(); $this->pdo->historial = [];
        self::assertFalse($this->guardia->revisar(1)['puede_reinicializar']);
        $this->rechaza(fn () => $this->guardia->reinicializar(1, $token, 41));
    }

    public function testTimeoutRespuestaDesconocidaYEstadoEnCursoSiguenBloqueados(): void
    {
        $token = $this->revisionConRechazo();
        foreach (['enviado', 'aceptado', 'completo', 'preparando'] as $estado) {
            $this->pdo->intentos[1]['estado'] = $estado;
            self::assertFalse($this->guardia->revisar(1)['puede_reinicializar']);
            $this->rechaza(fn () => $this->guardia->reinicializar(1, $token, 41));
        }
        $this->pdo->intentos[1]['estado'] = 'revision_requerida';
        foreach ($this->pdo->historial as &$evento) { $evento['confirmado_no_emitido'] = 0; }
        unset($evento);
        self::assertFalse($this->guardia->revisar(1)['puede_reinicializar']);
    }

    public function testLocksDeFacturaYCsdImpidenRecuperacionConcurrente(): void
    {
        $token = $this->revisionConRechazo();
        $this->pdo->factura_ocupada = true;
        $this->rechaza(fn () => $this->guardia->revisar(1));
        $this->rechaza(fn () => $this->guardia->reinicializar(1, $token, 41));
        $this->pdo->factura_ocupada = false; $this->pdo->csd_ocupado = true;
        $this->rechaza(fn () => $this->guardia->reinicializar(1, $token, 41));
        self::assertSame('revision_requerida', $this->pdo->intentos[1]['estado']);
    }

    public function testSinHistorialDurableNoEnvioNiReinicio(): void
    {
        $this->pdo->esquema_historial = false;
        $this->rechaza(fn () => $this->guardia->ejecutar(1, fn () => self::fail('No debe enviar')));
        self::assertSame([], $this->pdo->intentos);
        $this->setUp(); $token = $this->revisionConRechazo(); $this->pdo->fallar_historial = true;
        $this->rechaza(fn () => $this->guardia->reinicializar(1, $token, 41));
        self::assertSame('revision_requerida', $this->pdo->intentos[1]['estado']);
    }

    public function testUsuarioInvalidoYTransaccionExternaNoSeAceptan(): void
    {
        $token = $this->revisionConRechazo();
        $this->rechaza(fn () => $this->guardia->reinicializar(1, $token, 0));
        $this->pdo->transaccion = true;
        $this->rechaza(fn () => $this->guardia->reinicializar(1, $token, 41));
        self::assertTrue($this->pdo->transaccion);
    }

    public function testCodigoConDocumentoContradictorioNoPruebaRechazo(): void
    {
        foreach ([3, 'data', 'uuid', 'xml_sellado'] as $campo) {
            $r = ['error' => true, 'data' => [0 => 'Error', 6 => 'CFDI40130', $campo => 'EVIDENCIA-FISCAL-FICTICIA']];
            self::assertFalse(_timbrado_evidencia::clasificar($r, true)['confirmado_no_emitido']);
        }
        self::assertFalse(_timbrado_evidencia::clasificar(['error' => true, 'mensaje' => 'Sin timbres CFDI40130'], true)['confirmado_no_emitido']);
    }

    public function testCodigoYMensajesArbitrariosNoSeExponen(): void
    {
        $r = _timbrado_evidencia::clasificar(['error' => true, 'data' => [0 => 'Error', 6 => 'clave-privada-ficticia', 7 => 'correo@example.com']], true);
        self::assertSame('', $r['codigo_pac']);
        self::assertFalse($r['confirmado_no_emitido']);
        self::assertStringNotContainsString('privada', json_encode($r));
        self::assertStringNotContainsString('example.com', json_encode($r));
    }
}
