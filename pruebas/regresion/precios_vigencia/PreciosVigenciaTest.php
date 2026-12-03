<?php
declare(strict_types=1);
use PHPUnit\Framework\TestCase;
use gamboamartin\facturacion\models\_precio_producto_vigente as Politica;
use gamboamartin\facturacion\models\com_precio_producto_vigencia as Vigencias;
use gamboamartin\facturacion\models\com_producto as Producto;
use gamboamartin\errores\errores;
use Pruebas\PreciosVigencia\Conexion;
use Pruebas\PreciosVigencia\Estado;

final class PreciosVigenciaTest extends TestCase {
    private Conexion $db;
    private Vigencias $modelo;
    protected function setUp(): void {
        require __DIR__ . '/soporte.php';
        foreach (['_precio_producto_vigente', 'com_precio_producto_vigencia', 'com_producto'] as $file) require RAIZ_REPOSITORIO_PRUEBAS . '/orm/' . $file . '.php';
        $this->db = new Conexion(); $this->modelo = new Vigencias($this->db);
    }
    private function row(?int $cliente = null, string $precio = '40.00', string $desde = '2000-01-01', ?string $hasta = null): array {
        return ['id' => 1, 'com_producto_id' => 1, 'com_cliente_id' => $cliente, 'precio' => $precio, 'vigente_desde' => $desde, 'vigente_hasta' => $hasta, 'status' => 'activo', 'usuario_alta_id' => 1, 'usuario_update_id' => 1, 'fecha_alta' => 'ANTES', 'fecha_update' => 'ANTES'];
    }
    private function datos(?int $cliente = null, string|int $precio = '25.00', string $desde = '2026-01-01', ?string $hasta = null): array {
        return ['com_producto_id' => 1, 'com_cliente_id' => $cliente, 'precio' => $precio, 'vigente_desde' => $desde, 'vigente_hasta' => $hasta, 'usuario_id' => 1];
    }
    private function precio(array $rows, ?float $tipo = null, ?float $cliente = null, string $fecha = '2026-01-15'): array {
        return Politica::resolver(100, $tipo, $cliente, $rows, 1, 1, $fecha);
    }
    public function testClienteVigenteTieneMayorPrioridad(): void {
        $r = $this->precio([$this->row(null, '40'), $this->row(1, '10')], 80, 60);
        self::assertSame(10.0, $r['precio']); self::assertSame('cliente_vigente', $r['origen']);
    }
    public function testClienteLegadoConservaPrioridadSobreGlobal(): void {
        $r = $this->precio([$this->row()], 80, 60); self::assertSame(60.0, $r['precio']); self::assertSame('cliente', $r['origen']);
    }
    public function testTipoLegadoConservaPrioridadSobreGlobal(): void {
        $r = $this->precio([$this->row()], 80); self::assertSame(80.0, $r['precio']); self::assertSame('tipo_cliente', $r['origen']);
    }
    public function testGlobalSoloSustituyePrecioBase(): void {
        self::assertSame(40.0, $this->precio([$this->row()])['precio']); self::assertSame(100.0, $this->precio([])['precio']);
    }
    public function testFechasInclusivasYVencimientoSinDesplazamiento(): void {
        $row = $this->row(1, '10', '2026-01-01', '2026-01-31');
        foreach (['2025-12-31' => 60.0, '2026-01-01' => 10.0, '2026-01-31' => 10.0, '2026-02-01' => 60.0] as $fecha => $precio) self::assertSame($precio, $this->precio([$row], null, 60, $fecha)['precio']);
        self::assertSame(10.0, $this->precio([$this->row(1, '10')], null, null, '2099-12-31')['precio']);
    }
    public function testOtrosClientesEInactivosNoCambianElPrecio(): void {
        $inactive = $this->row(1, '2'); $inactive['status'] = 'inactivo';
        self::assertSame(100.0, $this->precio([$this->row(2, '1'), $inactive])['precio']);
    }
    public function testSolapesActivosNoSeResuelvenPorUltimoId(): void {
        $this->expectException(DomainException::class); $this->precio([$this->row(), $this->row()]);
    }
    public function testFechaActualUsaDiaMexicoSinCambiarFechasDate(): void {
        self::assertSame('2025-12-31', Politica::fecha_actual(new DateTimeImmutable('2026-01-01T04:30:00+00:00')));
        self::assertTrue(Politica::fecha_valida('2026-01-01')); self::assertFalse(Politica::fecha_valida('2026-02-30'));
    }
    public function testPrecioCeroYMaximoMantienenCentavos(): void {
        self::assertSame('0.00', Politica::normalizar_precio(0)); self::assertSame('2.50', Politica::normalizar_precio('002.5'));
        self::assertSame('999999999999.99', Politica::normalizar_precio('999999999999.99'));
        self::assertSame(999999999999.99, $this->precio([$this->row(null, '999999999999.99')])['precio']);
    }
    public function testPrecioFueraDeDominioSeRechaza(): void {
        foreach (['1000000000000.00', '-1', '1e2', '1.234', '1,20', '', null, true, NAN, INF] as $precio) {
            try { Politica::normalizar_precio($precio); self::fail('Aceptó precio fuera de dominio'); }
            catch (InvalidArgumentException) { self::assertTrue(true); }
        }
    }
    public function testTablaAusenteConservaFallbackSinError(): void {
        $this->db->tabla = false; self::assertSame([], $this->modelo->vigentes([1], 1, '2026-01-01')); self::assertFalse(errores::$error);
    }
    public function testOtroErrorSqlNoSeConfundeConTablaAusente(): void {
        $this->db->fallo = true; $r = $this->modelo->vigentes([1], 1, '2026-01-01'); self::assertTrue(errores::$error); self::assertTrue($r['error']);
    }
    public function testAplicarGlobalRegistraPrecioYAuditoriaBajoLock(): void {
        $r = $this->modelo->aplicar($this->datos(precio: 0)); self::assertFalse(errores::$error); self::assertSame('0.00', $r['precio']); self::assertNull($r['com_cliente_id']);
        self::assertSame(1, $r['usuario_alta_id']); self::assertSame(1, $r['usuario_update_id']); self::assertSame(['begin', 'commit'], $this->db->eventos);
        self::assertStringContainsString('FROM com_producto', $this->db->consultas[0][0]); self::assertStringContainsString('FOR UPDATE', $this->db->consultas[0][0]);
        self::assertTrue((bool)array_filter($this->db->consultas, fn ($c) => str_contains($c[0], 'LIMIT 1 FOR UPDATE')));
    }
    public function testGlobalYClientesDiferentesPuedenCoexistir(): void {
        $this->db->filas = [$this->row()]; self::assertSame(1, $this->modelo->aplicar($this->datos(1))['com_cliente_id']);
        self::assertSame(2, $this->modelo->aplicar($this->datos(2))['com_cliente_id']); self::assertFalse(errores::$error); self::assertCount(3, $this->db->filas);
    }
    public function testSolapeInclusivoNoInsertaNiPierdeHistorial(): void {
        $this->db->filas = [$this->row(null, '10', '2026-01-01', '2026-01-31')]; $before = $this->db->filas;
        $r = $this->modelo->aplicar($this->datos(desde: '2026-01-31', hasta: '2026-02-28'));
        self::assertTrue($r['error']); self::assertSame($before, $this->db->filas); self::assertSame(['begin', 'rollback'], $this->db->eventos);
    }
    public function testPeriodosAdyacentesSinSolapeSePermiten(): void {
        $this->db->filas = [$this->row(null, '10', '2026-01-01', '2026-01-31')];
        $r = $this->modelo->aplicar($this->datos(desde: '2026-02-01')); self::assertSame('2026-02-01', $r['vigente_desde']); self::assertFalse(errores::$error);
    }
    public function testFinAbiertoBloqueaOtroPeriodoActivoDelMismoAlcance(): void {
        $this->db->filas = [$this->row()]; $r = $this->modelo->aplicar($this->datos()); self::assertTrue($r['error']); self::assertCount(1, $this->db->filas);
    }
    public function testEntradaInvalidaNoLlegaASql(): void {
        foreach ([['vigente_desde' => ''], ['vigente_desde' => '2026-02-30'], ['vigente_hasta' => '2025-12-31'], ['com_cliente_id' => -1], ['usuario_id' => 0], ['precio' => '1000000000000.00'], ['status' => 'inactivo']] as $override) {
            errores::$error = false; self::assertTrue($this->modelo->aplicar(array_replace($this->datos(), $override))['error']);
        }
        self::assertSame([], $this->db->consultas); self::assertSame([], $this->db->eventos);
    }
    public function testTransaccionExternaNoSeConfirma(): void {
        $this->db->transaccion = true; $r = $this->modelo->aplicar($this->datos()); self::assertFalse(errores::$error); self::assertSame('25.00', $r['precio']); self::assertTrue($this->db->transaccion);
        self::assertStringStartsWith('SAVEPOINT ', $this->db->eventos[0]); self::assertStringStartsWith('RELEASE SAVEPOINT ', $this->db->eventos[1]); self::assertNotContains('commit', $this->db->eventos);
    }
    public function testFalloEnTransaccionExternaRevierteSoloSuSavepoint(): void {
        $this->db->transaccion = true; $this->db->filas = [$this->row()]; $before = $this->db->filas;
        self::assertTrue($this->modelo->aplicar($this->datos())['error']); self::assertSame($before, $this->db->filas); self::assertTrue($this->db->transaccion);
        self::assertStringStartsWith('ROLLBACK TO SAVEPOINT ', $this->db->eventos[1]); self::assertNotContains('rollback', $this->db->eventos);
    }
    public function testDesactivarConservaPrecioFechasYEsIdempotente(): void {
        $this->db->filas = [$this->row()]; $r = $this->modelo->desactivar(1, 1, 1);
        self::assertSame('inactivo', $r['status']); self::assertSame('40.00', $r['precio']); self::assertSame('2000-01-01', $r['vigente_desde']); self::assertNull($r['vigente_hasta']);
        $before = $this->db->filas; $this->modelo->desactivar(1, 1, 1); self::assertSame($before, $this->db->filas);
        self::assertCount(1, array_filter($this->db->consultas, fn ($q) => str_starts_with($q[0], 'UPDATE ')));
    }
    public function testDesactivarPrecioAjenoNoModificaDatos(): void {
        $this->db->filas = [$this->row()]; $before = $this->db->filas; self::assertTrue($this->modelo->desactivar(1, 2, 1)['error']); self::assertSame($before, $this->db->filas);
    }
    public function testActorInactivoImpideAplicarSinCambiarDatos(): void {
        $this->db->usuarios[1] = false; self::assertTrue($this->modelo->aplicar($this->datos())['error']); self::assertSame([], $this->db->filas);
    }
    public function testCatalogoYPrecioIndividualTienenMismaJerarquiaLegada(): void {
        $this->db->tabla = false; Estado::$tipos[1] = [['com_producto_id' => 1, 'com_conf_precio_precio' => '80.00']];
        Estado::$especiales[1] = [['com_producto_id' => 1, 'com_precio_cliente_precio' => '60.00', 'cat_sat_conf_imps_id' => 9]];
        $producto = new Producto($this->db); $rows = $producto->precios_para_alta([7 => ['com_producto_id' => 1, 'com_producto_precio' => '100.00', 'cat_sat_conf_imps_id' => 3]], 1);
        self::assertSame(60.0, $rows[7]['com_producto_precio']); self::assertSame($rows[7]['com_producto_precio'], $producto->precio_aplicable(1, 1)); self::assertSame(9, $rows[7]['cat_sat_conf_imps_id']);
    }
    public function testPrecioClienteVigenteCeroConservaImpuestosLegados(): void {
        $this->db->filas = [$this->row(null, '40'), $this->row(1, '0')]; Estado::$especiales[1] = [['com_producto_id' => 1, 'com_precio_cliente_precio' => '60', 'cat_sat_conf_imps_id' => 9]];
        $r = (new Producto($this->db))->precio_aplicable_row(1, 1); self::assertSame(0.0, $r['com_producto_precio']); self::assertSame(9, $r['cat_sat_conf_imps_id']); self::assertSame('cliente_vigente', $r['precio_origen']);
    }
    public function testCatalogoAgrupaLecturasYNoConservaPreciosEntreClientes(): void {
        $this->db->filas = [$this->row(null, '40'), $this->row(1, '10'), $this->row(2, '20')]; $productos = [];
        for ($i = 1; $i <= 100; $i++) $productos[$i] = ['com_producto_id' => $i, 'com_producto_precio' => '100.00', 'cat_sat_conf_imps_id' => 3];
        $modelo = new Producto($this->db); foreach ([1 => 10.0, 2 => 20.0] as $cliente => $precio) { $r = $modelo->precios_para_alta($productos, $cliente); self::assertSame($precio, $r[1]['com_producto_precio']); self::assertCount(100, $r); }
        self::assertCount(2, $this->db->consultas); self::assertCount(6, Estado::$lecturas);
    }
    public function testPrecioVigenteSinClienteLegadoUsaImpuestoDelProducto(): void {
        $this->db->filas = [$this->row(1, '10')]; $r = (new Producto($this->db))->precio_aplicable_row(1, 1); self::assertSame(3, $r['cat_sat_conf_imps_id']); self::assertSame(10.0, $r['com_producto_precio']);
    }
    public function testLecturaAmbiguaDevuelveErrorEnLugarDePrecioArbitrario(): void {
        $this->db->filas = [$this->row(), $this->row()]; $r = (new Producto($this->db))->precio_aplicable_row(1, 1); self::assertTrue(errores::$error); self::assertTrue($r['error']);
    }
    public function testCatalogoYResolucionIndividualConservanPrecioImpuestoYCeroConVigencia(): void {
        $productos=[];
        for($id=1;$id<=100;$id++) {
            Estado::$productos[$id]=['precio'=>(string)($id+100),'cat_sat_conf_imps_id'=>3];
            $productos[]=['com_producto_id'=>$id,'com_producto_precio'=>(string)($id+100),'cat_sat_conf_imps_id'=>3];
        }
        Estado::$tipos[1]=[['com_producto_id'=>1,'com_conf_precio_precio'=>'80.00']];
        Estado::$especiales[1]=[['com_producto_id'=>1,'com_precio_cliente_precio'=>'60.00','cat_sat_conf_imps_id'=>9]];
        $this->db->filas=[$this->row(1,'0')];$modelo=new Producto($this->db);
        $lote=$modelo->precios_para_alta($productos,1);
        self::assertCount(3,Estado::$lecturas);self::assertCount(1,$this->db->consultas);
        Estado::$lecturas=[];$this->db->consultas=[];$individuales=[];
        foreach($productos as$row){$r=$modelo->precio_aplicable_row(1,$row['com_producto_id']);$individuales[]=['com_producto_precio'=>$r['com_producto_precio'],'cat_sat_conf_imps_id'=>$r['cat_sat_conf_imps_id']];}
        self::assertSame(array_map(static fn($r)=>['com_producto_precio'=>$r['com_producto_precio'],'cat_sat_conf_imps_id'=>$r['cat_sat_conf_imps_id']],$lote),$individuales);
        self::assertSame(['com_producto_precio'=>0.0,'cat_sat_conf_imps_id'=>9],$individuales[0]);
        self::assertCount(300,Estado::$lecturas);self::assertCount(100,$this->db->consultas);
    }

}
