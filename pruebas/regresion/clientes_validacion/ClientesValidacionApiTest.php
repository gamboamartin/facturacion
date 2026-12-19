<?php
declare(strict_types=1);

use gamboamartin\facturacion\models\_cliente_cif_api;
use gamboamartin\facturacion\models\_cliente_error_api;
use gamboamartin\facturacion\models\_cliente_validacion_api;
use PHPUnit\Framework\TestCase;
use Pruebas\ClientesValidacion\Conexion;

final class ClientesValidacionApiTest extends TestCase
{
    private const URL = 'https://siat.sat.gob.mx/app/qr/faces/pages/mobile/validadorqr.jsf?D1=10&D2=1&D3=12345678901_TST010101QA1';

    protected function setUp(): void
    {
        require_once __DIR__ . '/soporte.php';
        foreach (['_cliente_error_api', '_permiso_accion_api', '_cliente_validacion_api', '_cliente_cif_api'] as $fuente) {
            require_once RAIZ_REPOSITORIO_PRUEBAS . '/orm/' . $fuente . '.php';
        }
    }

    public function testCapturaParcialEsDeSoloLecturaYConservaCeroInicial(): void
    {
        $r = $this->servicio()->validar(['operacion'=>'alta', 'datos'=>[
            'rfc'=>' tst010101qa1 ', 'cp'=>'01000', 'razon_social'=>' CLIENTE QA ',
        ]]);
        self::assertTrue($r['exito']);
        self::assertFalse($r['listo_para_guardar']);
        self::assertSame('01000', $r['datos']->cp);
        self::assertSame('TST010101QA1', $r['datos']->rfc);
        self::assertSame('CLIENTE QA', $r['datos']->razon_social);
        self::assertSame(7, $r['valores_sugeridos']->dp_municipio_id);
        self::assertSame(1, $r['valores_predeterminados']->cat_sat_moneda_id);
        self::assertContains('telefono', $r['faltantes']);
        self::assertSame([], $r['errores']);
    }

    public function testIdentificaErroresDeCampoYCombinacionNativa(): void
    {
        $r = $this->servicio()->validar(['operacion'=>'alta', 'datos'=>[
            'telefono'=>'12', 'cp'=>'99998', 'cat_sat_tipo_persona_id'=>17, 'rol'=>'administrador',
        ]]);
        self::assertFalse($r['listo_para_guardar']);
        self::assertSame(
            ['TELEFONO_INVALIDO', 'CAMPO_DESCONOCIDO', 'CODIGO_POSTAL_INVALIDO', 'COMBINACION_FISCAL_INVALIDA'],
            array_column($r['errores'], 'codigo'),
        );
    }

    public function testModificacionCombinaDatosYResuelveVersion(): void
    {
        $entrada = ['operacion'=>'modificacion', 'id'=>41, 'version'=>str_repeat('a', 64),
            'datos'=>['telefono'=>'5511111111']];
        $r = $this->servicio()->validar($entrada);
        self::assertTrue($r['listo_para_guardar']);
        self::assertSame('CLIENTE QA', $r['datos']->razon_social);
        self::assertSame('5511111111', $r['datos']->telefono);

        $entrada['version'] = str_repeat('b', 64);
        $this->expectExceptionCode(412);
        $this->servicio()->validar($entrada);
    }

    public function testDuplicadoOcultoSoloImpideGuardar(): void
    {
        $resultadoVisible = $this->servicio(2)->validar(['operacion'=>'alta','datos'=>['rfc'=>'DUP010101QA1']]);
        self::assertTrue($resultadoVisible['duplicado_detectado']);
        self::assertSame(92, $resultadoVisible['duplicados'][0]['id']);

        $resultadoOculto = $this->servicio(3)->validar(['operacion'=>'alta','datos'=>['rfc'=>'DUP010101QA1']]);
        self::assertTrue($resultadoOculto['duplicado_detectado']);
        self::assertFalse($resultadoOculto['listo_para_guardar']);
        self::assertSame([], $resultadoOculto['duplicados']);
    }

    public function testRechazaValidacionSinPermiso(): void
    {
        $this->expectExceptionCode(403);
        $this->servicio(8)->validar(['operacion'=>'alta','datos'=>[]]);
    }

    public function testQrSoloAceptaElValidadorSatPorHttps(): void
    {
        self::assertSame(self::URL, _cliente_cif_api::url_sat(self::URL));
        self::assertSame(self::URL, _cliente_cif_api::url_sat(str_replace('D3=', 'd3=', self::URL)));
        foreach ([
            str_replace('https:', 'http:', self::URL),
            str_replace('siat.sat.gob.mx', 'ejemplo.test', self::URL),
            str_replace('siat.sat.gob.mx', 'siat.sat.gob.mx:443', self::URL),
            self::URL . '&D1=10',
            self::URL . '#seccion',
            self::URL . '&destino=otro',
        ] as $invalida) {
            self::assertNull(_cliente_cif_api::url_sat($invalida));
        }
    }

    public function testLecturaFiscalConservaDosRegimenesYOcultaCurp(): void
    {
        $html = '<ul data-role="listview"><li>El RFC: TST010101QA1</li></ul>'
            . '<ul data-role="listview"><li><table><tr><td>Nombre:</td><td>PERSONA QA</td></tr>'
            . '<tr><td>CURP:</td><td>VALOR PRIVADO FICTICIO</td></tr></table></li></ul>'
            . '<ul data-role="listview"><li><table><tr><td>CP:</td><td>01000</td></tr></table></li></ul>'
            . '<ul data-role="listview"><li><table><tr><td>Régimen:</td><td>601 PRUEBA</td></tr>'
            . '<tr><td>Régimen:</td><td>603 PRUEBA</td></tr></table></li></ul>';
        $metodo = new ReflectionMethod(_cliente_cif_api::class, 'identidad');
        $resultado = $metodo->invoke(null, $html, self::URL);
        self::assertSame(['601 PRUEBA', '603 PRUEBA'], $resultado['regimenes']);
        self::assertSame('01000', $resultado['domicilio']['cp']);
        self::assertSame(['nombre'=>'PERSONA QA'], $resultado['identificacion']);
    }

    private function servicio(int $grupo = 1): _cliente_validacion_api
    {
        return new _cliente_validacion_api(new Conexion(), $grupo, 4);
    }
}
