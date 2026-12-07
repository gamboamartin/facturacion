<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use gamboamartin\facturacion\controllers\controlador_fc_prefactura;
use gamboamartin\facturacion\models\fc_prefactura;

/** Límite HTTP real con servicio y framework dobles: no carga aplicación ni abre PDO. */
final class ControladorPrefacturaTest extends TestCase
{
    private fc_prefactura $servicio;
    private controlador_fc_prefactura $controlador;

    protected function setUp(): void
    {
        require_once RAIZ_REPOSITORIO_PRUEBAS.'/orm/_prefactura_acceso.php';
        require_once RAIZ_REPOSITORIO_PRUEBAS.'/orm/_prefactura_folios.php';
        require_once __DIR__.'/dobles_controlador.php';
        require_once RAIZ_REPOSITORIO_PRUEBAS.'/controllers/controlador_fc_prefactura.php';
        $this->servicio = new fc_prefactura();
        $this->controlador = (new ReflectionClass(controlador_fc_prefactura::class))->newInstanceWithoutConstructor();
        $this->controlador->link = new PrefacturaControladorPDO();
        (new ReflectionProperty(controlador_fc_prefactura::class, 'prefacturas'))->setValue($this->controlador, $this->servicio);
        $this->controlador->prefactura_config = ['permisos'=>$this->servicio->permisos(), 'registro'=>[], 'error'=>''];
        $_GET = ['registro_id'=>'13'];
        $_SESSION = ['usuario_id'=>7, 'fc_prefactura_csrf'=>str_repeat('a',64)];
        $_POST = ['pf_form_completo'=>'1','pf_partidas_esperadas'=>'0','csrf'=>str_repeat('a',64), 'revision'=>'1', 'cabecera'=>['observaciones'=>'FICTICIO'],
            'partidas'=>[], 'correos'=>[], 'relaciones'=>[]];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        http_response_code(200);
    }

    public function testConfigurarFoliosRechazaCsrfInvalidoSinEscrituras(): void
    {
        $_SERVER['REQUEST_METHOD']='POST';$_POST=['csrf'=>'incorrecto','prefijo'=>'PF-','inicial'=>'1','revision'=>'1'];
        $this->controlador->prefactura_config['csrf']=str_repeat('a',64);
        $r=$this->controlador->configurar_folios(header:false,ws:false);
        self::assertFalse($r['ok']);self::assertSame(403,http_response_code());self::assertSame(0,$this->servicio->escrituras);
    }

    public function testConfigurarFoliosRechazaMetodoDistintoDeGetPost(): void
    {
        $_SERVER['REQUEST_METHOD']='PUT';$this->controlador->prefactura_config['csrf']=str_repeat('a',64);
        $r=$this->controlador->configurar_folios(header:false,ws:false);
        self::assertFalse($r['ok']);self::assertSame(405,http_response_code());self::assertSame(0,$this->servicio->escrituras);
    }

    public function testAltaPorGetNoEscribe(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $r = $this->controlador->alta_bd(false, true);
        self::assertFalse($r['ok']);
        self::assertSame(405, http_response_code());
        self::assertSame([], $this->controlador->prefactura_config['registro']);
        self::assertArrayNotHasKey('fc_prefactura_captura', $_SESSION);
        self::assertSame(0, $this->servicio->lecturasCatalogo);
        self::assertSame(0, $this->servicio->escrituras);
    }

    public function testAltaSinCsrfNoEscribe(): void
    {
        unset($_POST['csrf']);
        $r = $this->controlador->alta_bd(false, true);
        self::assertFalse($r['ok']);
        self::assertSame(403, http_response_code());
        self::assertSame([], $this->controlador->prefactura_config['registro']);
        self::assertArrayNotHasKey('fc_prefactura_captura', $_SESSION);
        self::assertSame(0, $this->servicio->lecturasCatalogo);
        self::assertSame(0, $this->servicio->escrituras);
    }

    public function testAltaCsrfDeOtroFormularioNoEscribe(): void
    {
        $_POST['csrf'] = str_repeat('b',64);
        $r = $this->controlador->alta_bd(false, true);
        self::assertFalse($r['ok']);
        self::assertSame(403, http_response_code());
        self::assertSame([], $this->controlador->prefactura_config['registro']);
        self::assertArrayNotHasKey('fc_prefactura_captura', $_SESSION);
        self::assertSame(0, $this->servicio->lecturasCatalogo);
        self::assertSame(0, $this->servicio->escrituras);
    }

    public function testAltaEnvuelveSoloCapturaSinMetadatosDeAutoridad(): void
    {
        $_POST += ['id'=>99, 'estado'=>'facturada', 'usuario_alta_id'=>99, 'total'=>'999999'];
        $r = $this->controlador->alta_bd(false, true);
        self::assertTrue($r['ok']);
        self::assertSame(1, $this->servicio->escrituras);
        self::assertSame(['cabecera','partidas','correos','relaciones'], array_keys($this->servicio->datosRecibidos));
        self::assertSame(['observaciones'=>'FICTICIO'], $this->servicio->datosRecibidos['cabecera']);
    }

    public function testRevisionAusenteDetieneModificacionAntesDeServicio(): void
    {
        unset($_POST['revision']);
        $r = $this->controlador->modifica_bd(false, true);
        self::assertFalse($r['ok']);
        self::assertSame(422, http_response_code());
        self::assertSame(0, $this->servicio->escrituras);
    }

    public function testConflictoConservaLaCapturaYNoInventaExito(): void
    {
        $this->servicio->fallo = new RuntimeException('La prefactura cambió. Actualiza la revisión.',409);
        $r = $this->controlador->modifica_bd(false, true);
        self::assertFalse($r['ok']);
        self::assertSame(409, http_response_code());
        self::assertSame($_POST['cabecera'], $this->controlador->prefactura_config['registro']['cabecera']);
    }

    public function testErrorSqlNoExponeDetallesPrivados(): void
    {
        $this->servicio->fallo = new PDOException('SQL DATOS-PRIVADOS-SINTETICOS');
        $r = $this->controlador->alta_bd(false, true);
        self::assertFalse($r['ok']);
        self::assertSame(500, http_response_code());
        self::assertStringNotContainsString('DATOS-PRIVADOS', $r['mensaje']);
    }

    public function testCrearFacturaPorGetNoEscribe(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_POST['fecha_factura'] = '2026-12-07';
        $r = $this->controlador->crear_factura(false, true);
        self::assertFalse($r['ok']);
        self::assertSame(405, http_response_code());
        self::assertSame([], $this->controlador->prefactura_config['registro']);
        self::assertArrayNotHasKey('fc_prefactura_captura', $_SESSION);
        self::assertSame(0, $this->servicio->lecturasCatalogo);
        self::assertSame(0, $this->servicio->escrituras);
    }

    public function testVincularSinCsrfNoEscribe(): void
    {
        unset($_POST['csrf']);
        $_POST['fc_factura_id'] = '19';
        $r = $this->controlador->vincular_factura(false, true);
        self::assertFalse($r['ok']);
        self::assertSame(403, http_response_code());
        self::assertSame([], $this->controlador->prefactura_config['registro']);
        self::assertArrayNotHasKey('fc_prefactura_captura', $_SESSION);
        self::assertSame(0, $this->servicio->lecturasCatalogo);
        self::assertSame(0, $this->servicio->escrituras);
    }

    public function testFormularioTruncadoNoSeGuarda(): void
    {
        unset($_POST['pf_form_completo']);
        $r = $this->controlador->alta_bd(false, true);
        self::assertFalse($r['ok']);
        self::assertSame(0, $this->servicio->escrituras);
    }

    public function testConteoDePartidasDistintoDetieneCapturaParcial(): void
    {
        $_POST['pf_partidas_esperadas'] = '2';
        $r = $this->controlador->alta_bd(false, true);
        self::assertFalse($r['ok']);
        self::assertSame(0, $this->servicio->escrituras);
    }

    public function testCapturaExcesivaNoSeRetieneEnSesionNiEnVista(): void
    {
        $_POST['cabecera']['observaciones'] = str_repeat('x', 3*1024*1024);
        $this->servicio->fallo = new InvalidArgumentException('El texto excede el tamaño permitido.');
        $r = $this->controlador->alta_bd(false, true);
        self::assertFalse($r['ok']);
        self::assertSame([], $this->controlador->prefactura_config['registro']);
        self::assertArrayNotHasKey('fc_prefactura_captura', $_SESSION);
        self::assertSame(0, $this->servicio->lecturasCatalogo);
    }

    public function testUrlRechazaTimbradoYNoHeredaOperacionesFiscales(): void
    {
        self::assertFalse(method_exists($this->controlador,'timbra_xml'));
        self::assertFalse(method_exists($this->controlador,'genera_xml'));
        $this->expectException(InvalidArgumentException::class);
        $this->controlador->url_prefactura('timbra_xml',13);
    }
}
