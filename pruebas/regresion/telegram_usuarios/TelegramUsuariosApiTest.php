<?php
declare(strict_types=1);

use gamboamartin\facturacion\models\_cliente_error_api;
use gamboamartin\facturacion\models\_telegram_usuarios_api;
use PHPUnit\Framework\TestCase;

foreach (['_cliente_error_api','_permiso_accion_api','_telegram_usuarios_api'] as $clase) {
    require_once dirname(__DIR__,3).'/orm/'.$clase.'.php';
}

final class TelegramUsuariosApiTest extends TestCase
{
    public function testPaginaCincoCuentasYEscapaBusquedaLiteralConAlcance(): void
    {
        $filas = array_map(self::fila(...),range(10,15));
        $api = $this->servicio([
            ...self::permisoIntegrador(),
            [['a.integrador_id=? AND a.activo=1',"g.root='inactivo' AND g.solo_mi_info='inactivo'",
                "ac.descripcion='telegram_delega'","u.descripcion LIKE ? ESCAPE '!'",'ORDER BY u.descripcion,u.id LIMIT 6 OFFSET 5'],
                [3,'%Núñez!%!_!!%'],$filas],
        ]);

        $pagina = $api->buscar(['q'=>' Núñez%_! ','pagina'=>'2','limite'=>'5']);
        self::assertSame(['10','11','12','13','14'],array_column($pagina['registros'],'id'));
        self::assertSame(['id'=>'7','nombre'=>'Consulta'],$pagina['registros'][0]['grupo']);
        self::assertSame(3,$pagina['pagina_siguiente']);
        self::assertSame('ivitec',$pagina['interfaz']);
    }

    public function testBuscaIdentificadorExactoSinPerderPrecisionNiDevolverOtrosDatos(): void
    {
        $id = 9007199254740993;
        $api = $this->servicio([
            ...self::permisoIntegrador(),
            [['AND u.id=?','LIMIT 6 OFFSET 0'],[3,$id],[self::fila($id)]],
        ]);

        self::assertSame([[
            'id'=>(string)$id,'nombre'=>'Operador ficticio','activo'=>true,'grupo'=>['id'=>'7','nombre'=>'Consulta'],
        ]],$api->buscar(['q'=>'000' . $id])['registros']);
    }

    public function testDeniegaIntegradorSinAccionNativaAntesDeLeerElAlcance(): void
    {
        $api = $this->servicio([
            ['SELECT u.adm_grupo_id',[3],[[9]]],
            ['SELECT 1 FROM adm_accion_grupo',[9,'adm_usuario','telegram_delega'],[]],
        ]);
        $this->expectExceptionCode(403);
        $api->buscar(['q'=>'ejemplo']);
    }

    public function testOcultaIdFueraDeAlcanceConElMismoErrorQueInexistente(): void
    {
        $api = $this->servicio([
            ...self::permisoIntegrador(),
            [['fc_telegram_alcance','AND u.id=? LIMIT 1'],[3,42],[]],
        ]);
        $this->expectExceptionCode(404);
        $api->permisos(42);
    }

    public function testSoloEnumeraAccionesVigentesYConSoporteDeInstalacion(): void
    {
        $api = $this->servicio([
            ...self::permisoIntegrador(),
            ['AND u.id=? LIMIT 1',[3,14],[self::fila(14)]],
            [['SELECT s.descripcion AS seccion','a.status = \'activo\'','ag.status = \'activo\''],[7],[
                ['seccion'=>'fc_factura','accion'=>'lista'],
                ['seccion'=>'fc_factura','accion'=>'genera_pdf'],
                ['seccion'=>'fc_factura','accion'=>'timbra_xml'],
                ['seccion'=>'com_cliente','accion'=>'status'],
                ['seccion'=>'com_cliente','accion'=>'correo'],
                ['seccion'=>'com_email_cte','accion'=>'modifica_bd'],
                ['seccion'=>'com_producto','accion'=>'aplicar_precio'],
                ['seccion'=>'com_producto','accion'=>'lista'],
                ['seccion'=>'fc_nomina','accion'=>'lista'],
            ]],
            self::tablas('com_cliente_operacion_api'),
        ]);

        $permisos = $api->permisos(14);
        self::assertSame('14',$permisos['usuario']['id']);
        self::assertSame(['facturas.consultar','facturas.descargar_pdf','clientes.baja','clientes.reactivar',
            'clientes.consultar_correos','clientes.modificar_correo',
            'productos.consultar','productos.consultar_precios','productos.consultar_impuestos'],$permisos['permisos']);
        self::assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/',$permisos['revision_permisos']);
    }

    public function testRevisionCambiaConPermisosGrupoEInstalacion(): void
    {
        $permisos = [['seccion'=>'fc_factura','accion'=>'lista']];
        $uno = $this->servicio(self::estado(7,$permisos))->permisos(14)['revision_permisos'];
        $repetida = $this->servicio(self::estado(7,$permisos))->permisos(14)['revision_permisos'];
        $otroGrupo = $this->servicio(self::estado(8,$permisos))->permisos(14)['revision_permisos'];
        $otrosPermisos = $this->servicio(self::estado(7,[]))->permisos(14)['revision_permisos'];
        $otraInterfaz = $this->servicio(self::estado(7,$permisos),'k3')->permisos(14)['revision_permisos'];

        self::assertSame($uno,$repetida);
        self::assertNotSame($uno,$otroGrupo);
        self::assertNotSame($uno,$otrosPermisos);
        self::assertNotSame($uno,$otraInterfaz);
    }

    public function testLeeConBloqueoEnLaTransaccionDelVinculo(): void
    {
        $api = $this->servicio([
            [['SELECT u.adm_grupo_id','LOCK IN SHARE MODE'],[3],[[9]]],
            [['SELECT s.descripcion AS seccion','LOCK IN SHARE MODE'],[9],[['seccion'=>'adm_usuario','accion'=>'telegram_delega']]],
            [['AND u.id=? LIMIT 1','LOCK IN SHARE MODE'],[3,14],[self::fila(14)]],
            [['SELECT s.descripcion AS seccion','LOCK IN SHARE MODE'],[7],[['seccion'=>'fc_factura','accion'=>'lista']]],
            self::tablas(),
        ],transaccion:true);
        self::assertSame(['facturas.consultar'],$api->permisos(14,true)['permisos']);
    }

    public function testSigueOcultandoLaCuentaSiRecibePermisoParaDelegarDuranteLaConsulta(): void
    {
        $api = $this->servicio([
            ...self::permisoIntegrador(),
            ['AND u.id=? LIMIT 1',[3,14],[self::fila(14)]],
            ['SELECT s.descripcion AS seccion',[7],[['seccion'=>'adm_usuario','accion'=>'telegram_delega']]],
        ]);
        $this->expectException(_cliente_error_api::class);
        $this->expectExceptionCode(404);
        $api->permisos(14);
    }

    private static function estado(int $grupo, array $permisos): array
    {
        return [
            ...self::permisoIntegrador(),
            ['AND u.id=? LIMIT 1',[3,14],[self::fila(14,$grupo)]],
            ['SELECT s.descripcion AS seccion',[$grupo],$permisos],
            self::tablas(),
        ];
    }

    private static function permisoIntegrador(): array
    {
        return [
            ['SELECT u.adm_grupo_id',[3],[[9]]],
            ['SELECT 1 FROM adm_accion_grupo',[9,'adm_usuario','telegram_delega'],[[1]]],
        ];
    }

    private static function fila(int $id, int $grupo = 7): array
    {
        return ['id'=>$id,'usuario_nombre'=>'Operador ficticio','grupo_id'=>$grupo,'grupo_nombre'=>'Consulta'];
    }

    private static function tablas(string ...$tablas): array
    {
        return ['FROM information_schema.TABLES',[
            'fc_emision_operacion_api','com_cliente_operacion_api','com_producto_operacion_api',
            'fc_cancelacion_api','fc_timbrado_intento','com_precio_producto_vigencia',
        ],array_map(static fn (string $nombre): array => [$nombre],$tablas)];
    }

    private function servicio(array $consultas, string $interfaz = 'ivitec', bool $transaccion = false): _telegram_usuarios_api
    {
        $db = $this->createMock(PDO::class);
        $db->expects(self::never())->method('beginTransaction');
        $db->method('inTransaction')->willReturn($transaccion);
        $db->expects(self::exactly(count($consultas)))->method('prepare')
            ->willReturnCallback(function (string $sql) use (&$consultas): PDOStatement {
                [$fragmentos,$args,$filas] = array_shift($consultas);
                foreach ((array)$fragmentos as $fragmento) {
                    self::assertStringContainsString($fragmento,$sql);
                }
                $sentencia = $this->createMock(PDOStatement::class);
                $sentencia->expects(self::once())->method('execute')->with($args)->willReturn(true);
                $sentencia->method('fetchColumn')->willReturn($filas ? array_values($filas[0])[0] : false);
                $sentencia->method('fetch')->willReturnCallback(static function () use (&$filas): array|false {
                    return array_shift($filas) ?? false;
                });
                $sentencia->method('fetchAll')->willReturnCallback(
                    static fn (int $modo): array => $modo === PDO::FETCH_COLUMN
                        ? array_map(static fn (array $fila): mixed => array_values($fila)[0],$filas) : $filas,
                );
                return $sentencia;
            });
        return new _telegram_usuarios_api($db,3,$interfaz);
    }
}
