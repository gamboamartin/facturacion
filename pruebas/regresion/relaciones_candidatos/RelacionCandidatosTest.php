<?php
declare(strict_types=1);
use PHPUnit\Framework\TestCase;
use gamboamartin\facturacion\controllers\_relaciones_base;
use gamboamartin\facturacion\models\fc_nc_rel;
use gamboamartin\errores\errores;

final class RelacionCandidatosTest extends TestCase {
    private _relaciones_base $relaciones;
    private PDO $link;

    protected function setUp(): void {
        require __DIR__ . '/soporte.php';
        require RAIZ_REPOSITORIO_PRUEBAS . '/controllers/_relaciones_base.php';
        $this->relaciones = new _relaciones_base();
        $this->link = new ConexionRelacionesSinRed();
    }

    private function existe(string $entidad, array $candidato, string $key, array $grupo): bool|array {
        return (new ReflectionMethod(_relaciones_base::class, 'existe_factura_rel'))->invoke(
            $this->relaciones, $entidad, $candidato, $key, $this->link, $grupo);
    }

    private function candidatos(array $candidato, array $grupo): array {
        return (new ReflectionMethod(_relaciones_base::class, 'integra_facturas_cliente'))->invoke(
            $this->relaciones, $candidato, [], new \gamboamartin\template\html(), 'fc_factura_id',
            $this->link, 'fc_nota_credito', 'fc_factura_saldo', 'fc_factura_total', 'fc_relacion_nc_id', $grupo);
    }

    public function testNotaConFacturasVinculadasYListaDeNotasVaciaExcluyeCandidato(): void {
        fc_nc_rel::$respuesta = true;
        $candidatos = $this->candidatos(['fc_factura_id' => 11], ['fc_relacion_nc_id' => 7, 'fc_facturas_relacionadas' => []]);
        self::assertSame([], $candidatos);
        self::assertSame([['fc_relacion_nc.id' => '7', 'fc_factura.id' => '11']], fc_nc_rel::$consultas);
    }

    public function testNotaSinVinculoConservaCandidatoYCreaCamposNativos(): void {
        $candidato = ['fc_factura_id' => 11, 'fc_factura_total' => '116.00', 'fc_factura_saldo' => '58.00'];
        $candidatos = $this->candidatos($candidato, ['fc_relacion_nc_id' => 7, 'fc_facturas_relacionadas' => []]);
        self::assertCount(1, $candidatos);
        self::assertSame($candidato, array_intersect_key($candidatos[0], $candidato));
        self::assertStringContainsString("name='fc_facturas_id[11][fc_factura_id]' value='7'", $candidatos[0]['seleccion']);
        self::assertStringContainsString('name="fc_facturas_id_monto[11][fc_relacion_id][7]"', $candidatos[0]['input_monto']);
        self::assertCount(1, fc_nc_rel::$consultas);
    }

    public function testNotaConsultaFcNcRelAunqueLaListaDeNotasEsteVacia(): void {
        self::assertFalse($this->existe('fc_nota_credito', ['fc_factura_id' => 11], 'fc_factura_id', ['fc_relacion_nc_id' => 7, 'fc_facturas_relacionadas' => []]));
        self::assertCount(1, fc_nc_rel::$consultas);
    }

    public function testNotaConsultaUnaVezAunqueLaListaContengaMuchosDocumentos(): void {
        $grupo = ['fc_relacion_nc_id' => 7, 'fc_facturas_relacionadas' => [['fc_nota_credito_id' => 1], ['fc_nota_credito_id' => 2], ['fc_nota_credito_id' => 3]]];
        self::assertFalse($this->existe('fc_nota_credito', ['fc_factura_id' => 11], 'fc_factura_id', $grupo));
        self::assertCount(1, fc_nc_rel::$consultas);
    }

    public function testConsultaNormalizaIdsSinTruncarBigint(): void {
        fc_nc_rel::$respuesta = true;
        self::assertTrue($this->existe('fc_nota_credito', ['fc_factura_id' => '0009223372036854775809'], 'fc_factura_id', ['fc_relacion_nc_id' => '007', 'fc_facturas_relacionadas' => []]));
        self::assertSame([['fc_relacion_nc.id' => '7', 'fc_factura.id' => '9223372036854775809']], fc_nc_rel::$consultas);
    }

    public function testGrupoActualNoOcultaFacturaDeOtroGrupo(): void {
        fc_nc_rel::$respuestas = ['7:11' => true, '8:11' => false];
        self::assertTrue($this->existe('fc_nota_credito', ['fc_factura_id' => 11], 'fc_factura_id', ['fc_relacion_nc_id' => 7, 'fc_facturas_relacionadas' => []]));
        self::assertFalse($this->existe('fc_nota_credito', ['fc_factura_id' => '11'], 'fc_factura_id', ['fc_relacion_nc_id' => 8, 'fc_facturas_relacionadas' => []]));
        self::assertCount(2, fc_nc_rel::$consultas);
    }

    public function testNotasDelMismoOrigenUsanSuListaSinConsultarFacturas(): void {
        self::assertTrue($this->existe('fc_nota_credito', ['fc_nota_credito_id' => '0011'], 'fc_nota_credito_id', ['fc_facturas_relacionadas' => [['fc_nota_credito_id' => 11]]]));
        self::assertSame([], fc_nc_rel::$consultas);
    }

    public function testOrigenExternoNoConfundeFacturaConElMismoId(): void {
        self::assertFalse($this->existe('fc_nota_credito', ['fc_uuid_id' => 11], 'fc_uuid_id', ['fc_relacion_nc_id' => 7, 'fc_facturas_relacionadas' => [['fc_factura_id' => 11]]]));
        self::assertSame([], fc_nc_rel::$consultas);
    }

    public function testFacturaNormalizaIdsYConservaSuPropiaClave(): void {
        self::assertTrue($this->existe('fc_factura', ['fc_factura_id' => 11], 'fc_factura_id', ['fc_facturas_relacionadas' => [['fc_factura_id' => '011']]]));
        self::assertSame([], fc_nc_rel::$consultas);
    }

    public function testComplementoConservaSuPropiaClave(): void {
        self::assertTrue($this->existe('fc_complemento_pago', ['fc_complemento_pago_id' => '11'], 'fc_complemento_pago_id', ['fc_facturas_relacionadas' => [['fc_complemento_pago_id' => 11]]]));
        self::assertSame([], fc_nc_rel::$consultas);
    }

    public function testErrorDeConsultaSePropaga(): void {
        fc_nc_rel::$fallo = true;
        $respuesta = $this->existe('fc_nota_credito', ['fc_factura_id' => 11], 'fc_factura_id', ['fc_relacion_nc_id' => 7, 'fc_facturas_relacionadas' => []]);
        self::assertTrue(errores::$error);
        self::assertSame(['mensaje' => 'Error al validar si existe relacion', 'data' => ['mensaje' => 'Fallo simulado de consulta']], $respuesta);
        self::assertCount(1, fc_nc_rel::$consultas);
    }

    public function testCandidatoSinIdValidoNoConsultaNiConfundeCero(): void {
        foreach ([null, '', 'abc', 0, -1, true, [], 1.5] as $id) {
            self::assertFalse($this->existe('fc_nota_credito', ['fc_factura_id' => $id], 'fc_factura_id', ['fc_relacion_nc_id' => 7, 'fc_facturas_relacionadas' => []]));
        }
        self::assertSame([], fc_nc_rel::$consultas);
        self::assertFalse(errores::$error);
    }

    public function testGrupoDeNotaInvalidoDevuelveErrorSinConsultar(): void {
        $respuesta = $this->existe('fc_nota_credito', ['fc_factura_id' => 11], 'fc_factura_id', ['fc_facturas_relacionadas' => []]);
        self::assertTrue(errores::$error);
        self::assertSame('Error identificador de relacion de nota de credito invalido', $respuesta['mensaje']);
        self::assertSame([], fc_nc_rel::$consultas);
    }

    public function testModeloDeEjecucionDistintoNoConsultaFcNcRel(): void {
        self::assertFalse($this->existe('fc_factura', ['fc_factura_id' => 11], 'fc_factura_id', ['fc_relacion_nc_id' => 7, 'fc_facturas_relacionadas' => [['fc_nota_credito_id' => 11]]]));
        self::assertSame([], fc_nc_rel::$consultas);
    }
}
