<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use gamboamartin\facturacion\models\_prefactura_acceso;

/** Contratos ACL sin BD; la semántica SQL y la revocación concurrente se prueban aparte. */
final class PrefacturaAccesoTest extends TestCase
{
    protected function setUp(): void
    {
        require_once RAIZ_REPOSITORIO_PRUEBAS.'/orm/_prefactura_acceso.php';
        $_SESSION = [];
    }

    public function testSesionRechazaIdentidadesNoEnteras(): void
    {
        foreach ([null, 0, -1, '', '0', '01', '1 OR 1=1', 1.5, true, [], '99999999999999999999999999999999'] as $id) {
            $_SESSION['usuario_id'] = $id;
            self::assertSame(0, _prefactura_acceso::usuario_sesion());
        }
        foreach ([1, '27'] as $id) {
            $_SESSION['usuario_id'] = $id;
            self::assertSame((int)$id, _prefactura_acceso::usuario_sesion());
        }
    }

    public function testSesionAusenteNiegaTodoSinConsultar(): void
    {
        $pdo = new PrefacturaPDODoble();
        $acceso = new _prefactura_acceso($pdo, 0);
        self::assertSame(array_fill_keys(_prefactura_acceso::ACCIONES, false), $acceso->permisos());
        self::assertSame([], $pdo->consultas);
    }

    public function testSoloReconoceAccionesPermitidasYNoTimbrado(): void
    {
        $pdo = new PrefacturaPDODoble();
        $pdo->acciones['fc_prefactura'] = ['lista', 'consulta', 'timbra_xml', 'alta_bd'];
        $permisos = (new _prefactura_acceso($pdo, 7))->permisos();
        self::assertTrue($permisos['lista']);
        self::assertTrue($permisos['alta_bd']);
        self::assertFalse($permisos['crear_factura']);
        self::assertArrayNotHasKey('timbra_xml', $permisos);
        self::assertSame([7, 'fc_prefactura'], $pdo->consultas[0]);
    }

    public function testReconsultaRevocacionEnCadaOperacion(): void
    {
        $pdo = new PrefacturaPDODoble();
        $pdo->acciones['fc_prefactura'] = ['crear_factura'];
        $acceso = new _prefactura_acceso($pdo, 7);
        $acceso->exigir('crear_factura');
        $pdo->acciones['fc_prefactura'] = [];
        $this->expectException(RuntimeException::class);
        $this->expectExceptionCode(403);
        $acceso->exigir('crear_factura');
    }

    public function testPermisoPrefacturaNoConcedeAltaFactura(): void
    {
        $pdo = new PrefacturaPDODoble();
        $pdo->acciones['fc_prefactura'] = ['crear_factura'];
        $acceso = new _prefactura_acceso($pdo, 7);
        $acceso->exigir('crear_factura');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionCode(403);
        $acceso->exigir_factura();
    }

    public function testPermisoFacturaSeVerificaEnSeccionCorrecta(): void
    {
        $pdo = new PrefacturaPDODoble();
        $pdo->acciones['fc_factura'] = ['alta_bd'];
        (new _prefactura_acceso($pdo, 7))->exigir_factura();
        self::assertSame([7, 'fc_factura'], $pdo->consultas[0]);
    }

    public function testAccionDesconocidaSeNiegaInclusoConRespuestaPermisiva(): void
    {
        $pdo = new PrefacturaPDODoble();
        $pdo->acciones['fc_prefactura'] = ['timbra_xml'];
        $this->expectException(RuntimeException::class);
        $this->expectExceptionCode(403);
        (new _prefactura_acceso($pdo, 7))->exigir('timbra_xml');
    }

    public function testFalloAlVerificarPermisoNoSeConvierteEnAutorizacion(): void
    {
        $pdo = new PrefacturaPDODoble();
        $pdo->fallar = true;
        $this->expectException(RuntimeException::class);
        (new _prefactura_acceso($pdo, 7))->exigir('lista');
    }
}

final class PrefacturaPDODoble extends PDO
{
    public array $acciones = [];
    public array $consultas = [];
    public bool $fallar = false;

    public function __construct() {}

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new PrefacturaSentenciaDoble($this);
    }

    public function inTransaction(): bool { return false; }
}

final class PrefacturaSentenciaDoble extends PDOStatement
{
    private array $parametros = [];
    public function __construct(private readonly PrefacturaPDODoble $pdo) {}
    public function execute(?array $params = null): bool
    {
        $this->parametros = $params ?? [];
        $this->pdo->consultas[] = $this->parametros;
        return !$this->pdo->fallar;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->pdo->acciones[$this->parametros[1]] ?? [];
    }
}
