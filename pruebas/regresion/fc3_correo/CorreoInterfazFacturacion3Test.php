<?php
declare(strict_types=1);

use gamboamartin\errores\errores;
use gamboamartin\facturacion\controllers\controlador_fc_factura;
use gamboamartin\facturacion\models\fc_factura;
use PHPUnit\Framework\TestCase;
use Pruebas\CorreoInterfazFacturacion3\Conexion;

final class CorreoInterfazFacturacion3Test extends TestCase
{
    protected function setUp(): void
    {
        require_once __DIR__ . '/soporte.php';
        $this->cargaOverlay();
        require_once RAIZ_REPOSITORIO_PRUEBAS . '/controllers/controlador_fc_factura.php';
        errores::$error = false;
    }

    public function testEnvioDesdeInterfazInicializaEntidadDentroDeLaGuardia(): void
    {
        $link = new Conexion();
        $controlador = $this->controlador($link);
        $entidad = new ReflectionProperty($controlador, 'modelo_entidad');
        self::assertFalse($entidad->isInitialized($controlador));

        self::assertSame(['enviado' => true], $controlador->envia_cfdi(header: false));

        self::assertTrue($entidad->isInitialized($controlador));
        self::assertSame([
            ['guardia', 'fc_factura', 41],
            ['pdf', false, false, false, true],
            ['preparacion', 41],
            ['transporte_controlado', 41, true],
        ], $link->pasos);
        self::assertFalse($link->guardiaActiva);
    }

    public function testEnvioInciertoNoPreparaNiInvocaElTransporte(): void
    {
        $link = new Conexion();
        $link->pendienteRevision = true;
        $controlador = $this->controlador($link);

        $resultado = $controlador->envia_cfdi(header: false);

        self::assertTrue($resultado['error']);
        self::assertStringContainsString('pendiente de revisión', $resultado['data']['mensaje']);
        self::assertSame('CORREO_NO_COMPLETADO', $resultado['data']['data']['codigo']);
        self::assertSame([['guardia', 'fc_factura', 41]], $link->pasos);
        self::assertFalse((new ReflectionProperty($controlador, 'modelo_entidad'))->isInitialized($controlador));
    }

    public function testReenvioNativoNoAbreTransaccionExterna(): void
    {
        $link = new Conexion();

        self::assertSame(['enviado' => true], $this->controlador($link)->envia_factura(header: false));
        self::assertSame([['transporte_controlado', 41, false]], $link->pasos);
    }

    private function controlador(Conexion $link): controlador_fc_factura
    {
        return new class($link) extends controlador_fc_factura {
            public function __construct(Conexion $link)
            {
                $this->link = $link;
                $this->modelo = new fc_factura($link);
            }

            public function genera_pdf(bool $header, bool $ws = false, bool $descarga = true, bool $guarda = false): array
            {
                $this->link->pasos[] = ['pdf', $header, $ws, $descarga, $guarda];
                $this->modelo_entidad = $this->modelo;
                return ['pdf' => true];
            }
        };
    }

    private function cargaOverlay(): void
    {
        $fuente = file_get_contents(__DIR__ . '/controlador-historico.php');
        self::assertIsString($fuente);
        self::assertSame(
            '0d7772baac8592dd856440f3b84483503c6aab7d374d237c6661045b9256c5d1',
            hash('sha256', $fuente),
            'El recorte del controlador histórico cambió.'
        );
        $inicio = strpos($fuente, '    public function envia_cfdi(');
        self::assertNotFalse($inicio);
        $prefijo = substr($fuente, 0, $inicio);
        // Los hunks del parche de producción se anclan a líneas del controlador histórico.
        $relleno = 1413 - substr_count($prefijo, "\n");
        self::assertGreaterThan(0, $relleno);

        $temporal = sys_get_temp_dir() . '/fc3-correo-' . bin2hex(random_bytes(12));
        $controladores = $temporal . '/controllers';
        $archivo = $controladores . '/_base_system_fc.php';
        self::assertTrue(mkdir($controladores, 0700, true));
        try {
            $base = $prefijo . str_repeat("\n", $relleno) . substr($fuente, $inicio);
            self::assertSame(strlen($base), file_put_contents($archivo, $base));
            $parche = RAIZ_REPOSITORIO_PRUEBAS . '/docs/operacion/facturacion3-correo-api.patch';
            $pipes = [];
            $proceso = proc_open(
                ['patch', '--batch', '--forward', '--fuzz=0', '--no-backup-if-mismatch', '-p1'],
                [0 => ['file', $parche, 'r'], 1 => ['pipe', 'w'], 2 => ['redirect', 1]],
                $pipes,
                $temporal
            );
            self::assertIsResource($proceso);
            $diagnostico = stream_get_contents($pipes[1]);
            fclose($pipes[1]);
            self::assertSame(0, proc_close($proceso), (string)$diagnostico);
            self::assertDoesNotMatchRegularExpression('/offset|fuzz/i', (string)$diagnostico);
            require $archivo;
        } finally {
            foreach (glob($controladores . '/_base_system_fc.php*') ?: [] as $resto) {
                unlink($resto);
            }
            rmdir($controladores);
            rmdir($temporal);
        }
    }
}
