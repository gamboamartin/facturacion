<?php
declare(strict_types=1);

use ClientesEscrituraQA\Conexion;
use gamboamartin\facturacion\models\{_cliente_error_api, _cliente_escritura_api};
use PHPUnit\Framework\TestCase;

final class ClientesEscrituraApiTest extends TestCase
{
    private Conexion $db;
    private _cliente_escritura_api $servicio;

    protected function setUp(): void
    {
        require_once __DIR__ . '/soporte.php';
        foreach (['_cliente_error_api', '_permiso_accion_api', '_cliente_dependencias_api', '_correos_cliente',
                     '_cliente_correos_api', '_cliente_escritura_api'] as $clase) {
            require_once RAIZ_REPOSITORIO_PRUEBAS . "/orm/$clase.php";
        }
        $this->db = new Conexion();
        $this->servicio = new _cliente_escritura_api($this->db, 3, 7);
    }

    public function testRechazaEliminarSiExistenRegistrosRelacionados(): void
    {
        $this->db->vinculos['com_cliente_documento'] = true;
        $this->confirmaFallo('DELETE', '', null, [], 'CLIENTE_CON_DEPENDENCIAS', 409);
    }

    public function testFallaCerradoSiNoPuedeVerificarLasRelaciones(): void
    {
        $this->db->esquemaCompleto = false;
        $this->confirmaFallo('DELETE', '', null, [], 'RELACIONES_NO_VERIFICADAS', 503);
    }

    public function testEliminaSoloClienteSinRelacionesConModeloNativo(): void
    {
        [$estado, $respuesta] = $this->servicio->opera('DELETE', 17, '', null, []);
        self::assertSame(200, $estado);
        self::assertTrue($respuesta['exito']);
        self::assertSame([['elimina', 17]], $this->db->escrituras);
    }

    public function testUnaBajaRepetidaNoInvocaDosVecesLaTransicion(): void
    {
        $primera = $this->servicio->opera('PATCH', 17, 'estado', null, ['status' => 'inactivo']);
        $repetida = $this->servicio->opera('PATCH', 17, 'estado', null, ['status' => 'inactivo']);

        self::assertSame('activo', $primera[1]['status_anterior']);
        self::assertSame('inactivo', $repetida[1]['status_anterior']);
        self::assertSame('inactivo', $repetida[1]['status']);
        self::assertSame([['estado', 'status', 17]], $this->db->escrituras);
    }

    public function testValidaElPermisoOtraVezAntesDeEscribir(): void
    {
        $datos = ['telefono' => '5500000000'];
        $this->servicio->autoriza('PATCH', 17, '', null, $datos);
        $this->db->acciones = ['lista'];
        $this->confirmaFallo('PATCH', '', null, $datos, 'SIN_PERMISO', 403);
    }

    public function testModificacionConservaCamposOmitidosYDistingueVacio(): void
    {
        $respuesta = $this->servicio->opera('PATCH', 17, '', null, ['numero_interior' => null]);

        self::assertSame([['modifica', 17, ['numero_interior' => '']]], $this->db->escrituras);
        self::assertSame(['numero_interior'], $respuesta[1]['campos_modificados']);
        self::assertSame('Cliente QA', $this->db->cliente['razon_social']);
        self::assertSame('5555555555', $this->db->cliente['telefono']);
    }

    public function testCorreoDeOtroClienteNoSeModifica(): void
    {
        $this->confirmaFallo('PATCH', 'correos', 8, ['correo' => 'externo@example.test'], 'CORREO_NO_ENCONTRADO', 404);
    }

    private function confirmaFallo(string $metodo, string $subrecurso, ?int $subId, array $datos, string $codigo,
        int $estado): void
    {
        try {
            $this->servicio->opera($metodo, 17, $subrecurso, $subId, $datos);
            self::fail('Se esperaba el rechazo de la operación');
        } catch (_cliente_error_api $error) {
            self::assertSame($codigo, $error->codigo);
            self::assertSame($estado, $error->getCode());
            self::assertSame([], $this->db->escrituras);
        }
    }
}
