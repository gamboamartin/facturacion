<?php
declare(strict_types=1);

use gamboamartin\facturacion\controllers\_sesion_http;
use PHPUnit\Framework\TestCase;

final class SesionHttpTest extends TestCase
{
    protected function setUp(): void
    {
        require_once RAIZ_REPOSITORIO_PRUEBAS . '/controllers/_sesion_http.php';
    }

    public function testAceptaHashModernoConLaConfiguracionHistorica(): void
    {
        $registrado = password_hash('Credencial de prueba', PASSWORD_BCRYPT, ['cost' => 4]);

        self::assertTrue($this->validaPassword('Credencial de prueba', $registrado, true));
        self::assertFalse($this->validaPassword('Credencial diferente', $registrado, false));
    }

    public function testReconoceMd5RegistradoEnAmbasConfiguraciones(): void
    {
        $registrado = strtoupper(md5('Credencial de prueba'));

        self::assertTrue($this->validaPassword('Credencial de prueba', $registrado, true));
        self::assertTrue($this->validaPassword('Credencial de prueba', $registrado, false));
    }

    public function testElMd5RegistradoNoFuncionaComoPassword(): void
    {
        $registrado = md5('Credencial de prueba');

        self::assertFalse($this->validaPassword($registrado, $registrado, false));
    }

    public function testTextoHistoricoRespetaLaConfiguracion(): void
    {
        self::assertTrue($this->validaPassword('Credencial histórica', 'Credencial histórica', false));
        self::assertFalse($this->validaPassword('Credencial histórica', 'Credencial histórica', true));
        self::assertFalse($this->validaPassword('credencial histórica', 'Credencial histórica', false));
    }

    public function testNoAceptaRegistrosVaciosNiHashesDesconocidosComoTexto(): void
    {
        self::assertFalse($this->validaPassword('', '', false));
        self::assertFalse($this->validaPassword('$algoritmo$desconocido', '$algoritmo$desconocido', false));
    }

    public function testLaNavegacionWebConservaLaSesionActiva(): void
    {
        $_SERVER['REQUEST_URI'] = '/index.php?seccion=adm_session&accion=inicio';
        unset($_SERVER['HTTP_AUTHORIZATION']);
        $_GET = ['session_id' => '1234567890'];
        $_SESSION = ['usuario_id' => 42];

        _sesion_http::procesa_peticion();

        self::assertSame(['session_id' => '1234567890'], $_GET);
        self::assertSame(['usuario_id' => 42], $_SESSION);
    }

    public function testNoInterpretaUnJwtMovilComoSesionDelAdministrador(): void
    {
        $_SERVER['REQUEST_URI'] = '/index.php';
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ejemplo.jwt.movil';
        $_GET = ['ws' => '1'];

        _sesion_http::procesa_peticion();

        self::assertSame(['ws' => '1'], $_GET);
    }

    private function validaPassword(string $password, string $registrado, bool $soloMd5): bool
    {
        $valida = new ReflectionMethod(_sesion_http::class, 'password_valido');
        return $valida->invoke(null, $password, $registrado, $soloMd5);
    }
}
