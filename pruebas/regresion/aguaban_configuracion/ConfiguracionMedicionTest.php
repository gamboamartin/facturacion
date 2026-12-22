<?php
declare(strict_types=1);

use gamboamartin\facturacion\models\_aguaban_configuracion_medicion;
use gamboamartin\facturacion\models\aguaban_medidor;
use PHPUnit\Framework\TestCase;

final class ConfiguracionMedicionTest extends TestCase
{
    private array $consultaOriginal;
    private array $sesionOriginal;

    protected function setUp(): void
    {
        $this->consultaOriginal = $_GET;
        $this->sesionOriginal = $_SESSION ?? [];
        require_once RAIZ_REPOSITORIO_PRUEBAS . '/orm/_aguaban_ruta_acceso.php';
        require_once RAIZ_REPOSITORIO_PRUEBAS . '/orm/_aguaban_medicion_acceso.php';
        class_alias(MedidorConfiguracionFicticio::class, aguaban_medidor::class);
        require_once RAIZ_REPOSITORIO_PRUEBAS . '/orm/_aguaban_configuracion_medicion.php';
    }

    protected function tearDown(): void
    {
        $_GET = $this->consultaOriginal;
        $_SESSION = $this->sesionOriginal;
    }

    public function testPreseleccionAdmiteSolamentePuntoPositivoYRolConocido(): void
    {
        self::assertSame(['punto' => 42, 'rol' => 'aguaban'],
            _aguaban_configuracion_medicion::preseleccion(['punto_configurar' => '42', 'rol' => 'aguaban']));
        self::assertSame(['punto' => 7, 'rol' => 'cliente'],
            _aguaban_configuracion_medicion::preseleccion(['punto_configurar' => 7, 'rol' => 'cliente']));
        foreach ([[0, 'aguaban'], ['-1', 'aguaban'], [['42'], 'aguaban'], ['42', ['cliente']], ['42', 'admin']] as [$id, $rol]) {
            self::assertSame([], _aguaban_configuracion_medicion::preseleccion(['punto_configurar' => $id, 'rol' => $rol]));
        }
    }

    public function testEnlaceConsultaPermisosNativosYConservaLosParametrosEnFormaSegura(): void
    {
        $_GET = ['session_id' => 'sesion+ficticia', 'adm_menu_id' => 3, 'otro' => 'ignorado'];
        $_SESSION = ['usuario_id' => 3, 'permite' => [1 => ['aguaban_medidor' => ['modifica' => true]]]];
        $consulta = $this->createMock(PDOStatement::class);
        $consulta->expects(self::once())->method('execute')->with([3, 'aguaban_medidor'])->willReturn(true);
        $consulta->expects(self::once())->method('fetchAll')->with(PDO::FETCH_COLUMN)->willReturn(['alta']);
        $pdo = $this->createMock(PDO::class);
        $pdo->expects(self::once())->method('prepare')->with(self::stringContains("ag.status = 'activo'"))->willReturn($consulta);
        $flujo = new _aguaban_configuracion_medicion($pdo);
        self::assertSame('', $flujo->enlace('aguaban_medidor', 'modifica', 42));
        self::assertSame('', $flujo->enlace('aguaban_medidor', 'lista', -1));
        $enlace = $flujo->enlace('aguaban_medidor', 'alta', -1,
            ['seccion' => 'otra', 'punto_configurar' => 42, 'rol' => 'aguaban']);
        self::assertStringStartsWith('index.php?', $enlace);
        parse_str((string)parse_url($enlace, PHP_URL_QUERY), $params);
        self::assertSame([
            'seccion' => 'aguaban_medidor', 'accion' => 'alta', 'registro_id' => '-1',
            'session_id' => 'sesion+ficticia', 'adm_menu_id' => '3', 'punto_configurar' => '42', 'rol' => 'aguaban',
        ], $params);
    }
}

final class MedidorConfiguracionFicticio
{
    public const PROPIETARIOS = ['aguaban' => 'Control', 'cliente' => 'Contraste'];
}
