<?php
declare(strict_types=1);

use gamboamartin\facturacion\models\_cliente_error_api;
use gamboamartin\facturacion\models\_emision_catalogos_api;
use gamboamartin\facturacion\models\_emision_encabezado_api;
use PHPUnit\Framework\TestCase;

foreach (['_cliente_error_api', '_cliente_lectura_api', '_catalogo_facturacion_api', '_permiso_accion_api',
    '_emision_catalogos_api', '_emision_encabezado_api'] as $modelo) {
    require_once dirname(__DIR__, 3) . "/orm/$modelo.php";
}

final class EmisionEncabezadoApiTest extends TestCase
{
    public function testCapturaInicialEnumeraLosSieteCamposSinConsumirFolio(): void
    {
        $resultado = (new _emision_encabezado_api(new EncabezadoPdoDoble(), 4, 17))
            ->validar(['operacion'=>'alta','datos'=>[]]);

        self::assertFalse($resultado['listo_para_guardar']);
        self::assertSame(['fc_csd_id','com_sucursal_id','cat_sat_forma_pago_id','cat_sat_metodo_pago_id',
            'cat_sat_moneda_id','com_tipo_cambio_id','cat_sat_uso_cfdi_id'], $resultado['faltantes']);
        self::assertSame('al_guardar', $resultado['resolucion_folio']);
        self::assertSame('01', $resultado['valores_predeterminados']->exportacion);
    }

    public function testIdentificaFechaImposibleIdInvalidoYCampoAjeno(): void
    {
        $resultado = (new _emision_encabezado_api(new EncabezadoPdoDoble(), 4, 17))
            ->validar(['operacion'=>'alta','datos'=>['fecha'=>'2026-02-29','fc_csd_id'=>0,'total'=>99]]);

        self::assertSame(['fecha','fc_csd_id','total'], $resultado['invalidos']);
        self::assertFalse($resultado['listo_para_guardar']);
    }

    public function testDeniegaLaValidacionSinPermisoDeAlta(): void
    {
        $this->expectException(_cliente_error_api::class);
        $this->expectExceptionCode(403);

        (new _emision_encabezado_api(new EncabezadoPdoDoble(permite: false), 4, 17))
            ->validar(['operacion'=>'alta','datos'=>[]]);
    }

    public function testEncabezadoDistingueElRegimenDelEmisorYElDelReceptor(): void
    {
        $resultado = (new _emision_encabezado_api(new EncabezadoPdoDoble(), 4, 17))
            ->validar(['operacion'=>'alta','datos'=>self::datos()]);

        self::assertTrue($resultado['listo_para_guardar']);
        self::assertSame(80, $resultado['emisor']['cat_sat_regimen_fiscal_id']);
        self::assertSame(81, $resultado['receptor']['cat_sat_regimen_fiscal_id']);
    }

    public function testRechazaSucursalAjenaAlClienteYTipoDeCambioDeOtraMoneda(): void
    {
        $datos = ['com_cliente_id'=>28, 'cat_sat_moneda_id'=>32] + self::datos();
        $resultado = (new _emision_encabezado_api(new EncabezadoPdoDoble(), 4, 17))
            ->validar(['operacion'=>'alta','datos'=>$datos]);

        self::assertNull($resultado['receptor']);
        self::assertFalse($resultado['listo_para_guardar']);
        self::assertSame(['RECEPTOR_NO_DISPONIBLE','MONEDA_INCOMPATIBLE'],
            array_column($resultado['errores'], 'codigo'));
    }

    public function testConfiguracionSinEmisorComunicaElBloqueoYNoReservaFolio(): void
    {
        $resultado = (new _emision_catalogos_api(new EncabezadoPdoDoble(emisor: false), 4, 17))->configuracion();

        self::assertFalse($resultado['puede_iniciar']);
        self::assertFalse($resultado['puede_timbrar']);
        self::assertFalse($resultado['folio']['reservado']);
        self::assertContains('EMISOR_PENDIENTE', array_column($resultado['bloqueos'], 'codigo'));
    }

    public function testCatalogoFiltraYPaginaClavesDeExportacion(): void
    {
        $servicio = new _emision_catalogos_api(new EncabezadoPdoDoble(), 4, 17);
        $primera = $servicio->catalogo('exportaciones', ['limite'=>2]);
        $temporal = $servicio->catalogo('exportaciones', ['q'=>'Temporal']);

        self::assertSame(['01','02'], array_column($primera['registros'], 'codigo'));
        self::assertSame(2, $primera['siguiente']);
        self::assertSame(['03'], array_column($temporal['registros'], 'codigo'));
        self::assertNull($temporal['siguiente']);
    }

    private static function datos(): array
    {
        return [
            'fc_csd_id'=>15,'com_sucursal_id'=>25,'cat_sat_forma_pago_id'=>11,'cat_sat_metodo_pago_id'=>12,
            'cat_sat_moneda_id'=>31,'com_tipo_cambio_id'=>33,'cat_sat_uso_cfdi_id'=>34,
        ];
    }
}

final class EncabezadoPdoDoble extends PDO
{
    public function __construct(
        private readonly bool $permite = true,
        private readonly bool $emisor = true
    ) {
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (!preg_match('/^SELECT\b/i', $query)) {
            throw new LogicException('La captura de encabezado debe ser de solo lectura.');
        }
        return new EncabezadoConsultaDoble(fn(array $params): array => $this->filas($query, $params));
    }

    private function filas(string $sql, array $params): array
    {
        return match (true) {
            str_contains($sql, 'adm_accion_grupo') => $this->permite ? [[1]] : [],
            str_contains($sql, 'SELECT g.* FROM adm_usuario') => [['root'=>'activo']],
            str_contains($sql, 'SELECT c.* FROM com_cliente') => $this->cliente($params[0]),
            str_contains($sql, 'SELECT com_cliente_id FROM com_sucursal') => [['com_cliente_id'=>27]],
            str_contains($sql, 'FROM com_sucursal s') => $params === [27, 25] ? [[
                'id'=>25,'codigo'=>'S-25','descripcion'=>'Matriz ficticia','predeterminado'=>'activo',
                'com_cliente_id'=>27,'dp_calle_pertenece_id'=>72,'codigo_postal'=>'01000',
            ]] : [],
            str_contains($sql, 'FROM fc_csd c') => $this->emisor ? [[
                'id'=>15,'serie'=>'A','cat_sat_regimen_fiscal_id'=>80,'dp_calle_pertenece_id'=>71,
                'codigo_postal'=>'01100','domicilio'=>'Domicilio ficticio',
            ]] : [],
            str_contains($sql, 'FROM com_tipo_cambio t') => [[
                'id'=>33,'cat_sat_moneda_id'=>31,'codigo'=>'MXN','descripcion'=>'Peso',
            ]],
            str_contains($sql, 'FROM cat_sat_') => [$this->catalogo($sql, $params[0])],
            default => throw new LogicException('Consulta de encabezado sin datos de prueba.'),
        };
    }

    private function cliente(int $id): array
    {
        return [[
            'id'=>$id,'rfc'=>'XAXX010101000','razon_social'=>'Cliente ficticio','status'=>'activo',
            'cat_sat_regimen_fiscal_id'=>81,
        ]];
    }

    private function catalogo(string $sql, int $id): array
    {
        $codigo = match (true) {
            str_contains($sql, 'cat_sat_forma_pago t') => '03',
            str_contains($sql, 'cat_sat_metodo_pago t') => 'PUE',
            default => 'EJEMPLO',
        };
        return ['id'=>$id,'codigo'=>$codigo,'descripcion'=>'Opción ficticia','predeterminado'=>'inactivo'];
    }
}

final class EncabezadoConsultaDoble extends PDOStatement
{
    private array $filas = [];

    public function __construct(private readonly Closure $resolver)
    {
    }

    public function execute(?array $params = null): bool
    {
        $this->filas = ($this->resolver)($params ?? []);
        return true;
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0): mixed
    {
        return $this->filas[0] ?? false;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->filas;
    }

    public function fetchColumn(int $column = 0): mixed
    {
        return $this->filas[0][$column] ?? false;
    }
}
