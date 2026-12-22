<?php
declare(strict_types=1);

use gamboamartin\facturacion\models\{_cliente_catalogos_api, _cliente_error_api, _cliente_lectura_api};
use PHPUnit\Framework\TestCase;

foreach (['_catalogo_facturacion_api', '_permiso_accion_api', '_cliente_error_api', '_cliente_dependencias_api',
    '_cliente_escritura_api', '_cliente_lectura_api', '_cliente_catalogos_api'] as $modelo) {
    require_once dirname(__DIR__, 3) . '/orm/' . $modelo . '.php';
}

final class ClientesLecturaApiTest extends TestCase
{
    public function testCombinaFiltrosParametrizadosYOrdenEstableSinDuplicarClientes(): void
    {
        $texto = "Peña_%'!";
        $patron = "%Peña!_!%'!!%";
        $db = $this->conexion([
            $this->permiso('com_cliente', 'lista', true),
            $this->grupo('inactivo', 'activo'),
            ['information_schema.COLUMNS', [], ['columna' => 1]],
            $this->permiso('com_cliente', 'correo', true),
            ['FROM com_cliente c', [11, 'ABC%', 25, '2026-04-07', $patron, $patron, $patron,
                $patron, $patron, $patron], ['filas' => [
                    ['id' => 3, 'rfc' => 'ABC010101AA1', 'razon_social' => 'Comercio ficticio'],
                    ['id' => 4, 'rfc' => 'ABC010101AA2', 'razon_social' => 'Comercio ficticio'],
                ]], function (string $sql) use ($texto): void {
                    self::assertStringContainsString('contacto.com_cliente_id=c.id AND permiso.adm_usuario_id=?', $sql);
                    self::assertStringContainsString('c.rfc LIKE ? ESCAPE', $sql);
                    self::assertStringContainsString('AND m.dp_estado_id=? AND c.fecha_update < DATE_ADD', $sql);
                    self::assertStringContainsString('AND (c.rfc LIKE ?', $sql);
                    self::assertStringContainsString('OR EXISTS (SELECT 1 FROM com_email_cte', $sql);
                    self::assertStringContainsString('c.nombre_comercial LIKE ?', $sql);
                    self::assertStringNotContainsString($texto, $sql);
                    self::assertStringContainsString('ORDER BY c.razon_social DESC, c.id DESC LIMIT 2 OFFSET 4', $sql);
                }],
        ]);
        $resultado = (new _cliente_lectura_api($db, 7, 11))->lista([
            'rfc_prefijo' => 'abc', 'estado_id' => '25', 'fecha_modificacion_hasta' => '2026-04-07',
            'q' => $texto, 'limite' => '1', 'offset' => '4', 'orden' => 'nombre_desc',
        ]);
        self::assertSame([3], array_column($resultado['registros'], 'id'));
        self::assertSame(5, $resultado['siguiente']);
        self::assertSame(1, $resultado['limite']);
    }

    public function testBusquedaGeneralOmiteCorreoSinAutorizacionYConservaAlcanceRoot(): void
    {
        $db = $this->conexion([
            $this->permiso('com_cliente', 'lista', true),
            $this->grupo('activo', 'activo'),
            ['information_schema.COLUMNS', [], []],
            $this->permiso('com_cliente', 'correo', false),
            $this->permiso('com_email_cte', 'lista', false),
            ['FROM com_cliente c', array_fill(0, 4, '%ejemplo%'), ['filas' => []], function (string $sql): void {
                self::assertStringNotContainsString('com_contacto_user', $sql);
                self::assertStringNotContainsString('com_email_cte', $sql);
                self::assertStringNotContainsString('nombre_comercial', $sql);
                self::assertStringContainsString('ORDER BY c.id ASC LIMIT 26 OFFSET 0', $sql);
            }],
        ]);
        self::assertSame([], (new _cliente_lectura_api($db, 7, 11))->lista(['q' => 'ejemplo'])['registros']);
    }

    public function testElFiltroDeCorreoRechazaConsultasSinPermisoEspecifico(): void
    {
        $db = $this->conexion([
            $this->permiso('com_cliente', 'lista', true),
            $this->grupo('inactivo', 'inactivo'),
            $this->permiso('com_cliente', 'correo', false),
            $this->permiso('com_email_cte', 'lista', false),
        ]);
        $this->expectException(_cliente_error_api::class);
        $this->expectExceptionCode(403);
        (new _cliente_lectura_api($db, 7, 11))->lista(['correo' => 'ejemplo.test']);
    }

    public function testLecturaInternaConBloqueoOcultaRegistrosAjenos(): void
    {
        $db = $this->conexion([
            $this->grupo('inactivo', 'activo'),
            ['SELECT c.* FROM com_cliente c', [11, 42], [], function (string $sql): void {
                self::assertStringContainsString('EXISTS (SELECT 1 FROM com_contacto', $sql);
                self::assertStringEndsWith('c.id=? FOR UPDATE', $sql);
            }],
        ]);
        $this->expectException(_cliente_error_api::class);
        $this->expectExceptionCode(404);
        (new _cliente_lectura_api($db, 7, 11))->registroVisible(42, true);
    }

    public function testCatalogoAplicaRelacionRealDePersonaYNoInterpretaComodines(): void
    {
        $db = $this->conexion([
            $this->permiso('com_cliente', 'lista', false),
            $this->permiso('com_cliente', 'alta_bd', true),
            ['SELECT t.id,t.codigo,t.descripcion FROM cat_sat_regimen_fiscal', [3, '%!%!_%', '%!%!_%'],
                ['filas' => [['id' => 9, 'codigo' => '601', 'descripcion' => 'Régimen ficticio']]],
                function (string $sql): void {
                    self::assertStringContainsString('EXISTS (SELECT 1 FROM cat_sat_conf_reg_tp', $sql);
                    self::assertStringContainsString("conf.status='activo'", $sql);
                    self::assertStringContainsString('ORDER BY t.descripcion,t.id LIMIT 6 OFFSET 0', $sql);
                }],
        ]);
        $r = (new _cliente_catalogos_api($db, 7, 11))->catalogo('regimenes-fiscales',
            ['tipo_persona_id' => '3', 'q' => '%_', 'limite' => '5']);
        self::assertSame([['id' => 9, 'codigo' => '601', 'descripcion' => 'Régimen ficticio']], $r['registros']);
        self::assertNull($r['siguiente']);
    }

    public function testCodigoPostalDevuelveTodasLasUbicacionesSinInventarUnPredeterminado(): void
    {
        $filas = [];
        foreach ([1, 2] as $id) {
            $filas[] = ['id' => $id, 'codigo' => '01000', 'descripcion' => '01000',
                'municipio_id' => $id, 'municipio_codigo' => 'M' . $id, 'municipio_descripcion' => 'Municipio ' . $id,
                'estado_id' => $id, 'estado_codigo' => 'E' . $id, 'estado_descripcion' => 'Estado ' . $id,
                'pais_id' => $id, 'pais_codigo' => 'P' . $id, 'pais_descripcion' => 'País ' . $id];
        }
        $db = $this->conexion([
            $this->permiso('com_cliente', 'lista', true),
            ['FROM dp_cp t', ['01000'], ['filas' => $filas]],
            ['JOIN dp_colonia_postal b', ['01000'], ['filas' => [
                ['id' => 23, 'codigo' => 'COL', 'descripcion' => 'Colonia ficticia',
                    'colonia_postal_id' => 2, 'dp_cp_id' => 2, 'municipio_id' => 2],
            ]]],
        ]);
        $r = (new _cliente_catalogos_api($db, 7, 11))->catalogo('codigos-postales', ['cp' => '01000']);
        self::assertSame('01000', $r['cp']);
        self::assertNull($r['pais']);
        self::assertNull($r['estado']);
        self::assertSame([1, 2], array_column($r['municipios'], 'id'));
        self::assertSame(2, $r['colonias'][0]['municipio_id']);
        self::assertSame(2, $r['colonias'][0]['dp_cp_id']);
    }

    public function testRechazaTablaNoAutorizadaSinPrepararConsultaDinamica(): void
    {
        $db = $this->conexion([$this->permiso('com_cliente', 'lista', true)]);
        $this->expectException(_cliente_error_api::class);
        $this->expectExceptionCode(404);
        (new _cliente_catalogos_api($db, 7, 11))->catalogo('adm_usuario', []);
    }

    private function permiso(string $seccion, string $accion, bool $valor): array
    {
        return ['FROM adm_accion_grupo ag', [7, $seccion, $accion], ['columna' => $valor ? 1 : false]];
    }

    private function grupo(string $root, string $soloMiInfo): array
    {
        return ['FROM adm_usuario u', [11, 7], ['fila' => ['root' => $root, 'solo_mi_info' => $soloMiInfo]]];
    }

    private function conexion(array $consultas): PDO
    {
        $db = $this->createMock(PDO::class);
        $db->expects(self::exactly(count($consultas)))->method('prepare')->willReturnCallback(
            function (string $sql) use (&$consultas): PDOStatement {
                $consulta = array_shift($consultas);
                self::assertIsArray($consulta);
                [$predicado, $parametros, $resultado] = $consulta;
                self::assertStringContainsString($predicado, $sql);
                if (isset($consulta[3])) {
                    $consulta[3]($sql);
                }
                $sentencia = $this->createMock(PDOStatement::class);
                $sentencia->expects(self::once())->method('execute')->with($parametros)->willReturn(true);
                $sentencia->method('fetch')->willReturn($resultado['fila'] ?? false);
                $sentencia->method('fetchAll')->willReturn($resultado['filas'] ?? []);
                $sentencia->method('fetchColumn')->willReturn($resultado['columna'] ?? false);
                return $sentencia;
            }
        );
        return $db;
    }
}
