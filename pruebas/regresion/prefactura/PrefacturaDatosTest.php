<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use gamboamartin\facturacion\models\_prefactura;

/** Contratos comerciales puros con catálogos ficticios; sin BD, folios, CSD o PAC. */
final class PrefacturaDatosTest extends TestCase
{
    protected function setUp(): void
    {
        require_once RAIZ_REPOSITORIO_PRUEBAS.'/orm/_prefactura.php';
        require_once __DIR__.'/datos.php';
    }

    public function testCalculaTotalesDesdeCantidadesYPrecioCapturados(): void
    {
        $d = prefactura_entrada_ficticia();
        $d['partidas'][0] += ['descripcion'=>'Descripción acordada con cliente'];
        $d['partidas'][0]['cantidad'] = '2';
        $d['partidas'][0]['descuento'] = '10.00';
        $r = (new _prefactura())->normalizar($d,prefactura_catalogos_ficticios());
        self::assertSame(['subtotal'=>'200.00','descuento'=>'10.00','traslados'=>'30.40','retenciones'=>'0.00','total'=>'220.40'],$r['totales']);
        self::assertSame('Descripción acordada con cliente',$r['partidas'][0]['descripcion']);
        self::assertArrayNotHasKey('folio',$r['cabecera']);
        self::assertArrayNotHasKey('uuid',$r['cabecera']);
    }

    public function testPrecioCatalogoYDescripcionSePrecarganSinImponerlos(): void
    {
        $d = prefactura_entrada_ficticia();
        unset($d['partidas'][0]['valor_unitario']);
        $r = (new _prefactura())->normalizar($d,prefactura_catalogos_ficticios());
        self::assertSame('100.000000',$r['partidas'][0]['valor_unitario']);
        self::assertSame('Servicio ficticio',$r['partidas'][0]['descripcion']);
        $d['partidas'][0]['valor_unitario'] = '73.25';
        self::assertSame('73.250000',(new _prefactura())->normalizar($d,prefactura_catalogos_ficticios())['partidas'][0]['valor_unitario']);
    }

    public function testAritmeticaDecimalNoIntroduceErrorBinario(): void
    {
        $d = prefactura_entrada_ficticia();
        $d['partidas'][0]['cantidad'] = '3';
        $d['partidas'][0]['valor_unitario'] = '0.333333';
        $r = (new _prefactura())->normalizar($d,prefactura_catalogos_ficticios());
        self::assertSame('0.999900',$r['partidas'][0]['sub_total_base']);
        self::assertSame('1.00',$r['totales']['subtotal']);
        self::assertSame('0.16',$r['totales']['traslados']);
        self::assertSame('1.16',$r['totales']['total']);
    }

    public function testImpuestoSeRedondeaUnaSolaVezEnLaPrecisionFinal(): void
    {
        $cat = prefactura_catalogos_ficticios();$cat['cat_sat_factor'][0]['factor'] = '0.004950';
        $d = prefactura_entrada_ficticia();$d['partidas'][0]['valor_unitario'] = '1.01';
        $r = (new _prefactura())->normalizar($d,$cat);
        // 1.01 × .004950 = .0049995; no convertir primero a .005000 y cobrar un centavo.
        self::assertSame('0.00',$r['totales']['traslados']);
        self::assertSame('1.01',$r['totales']['total']);
    }

    public function testRechazaTotalesAutoritativosRecibidosDelCliente(): void
    {
        $d = prefactura_entrada_ficticia();$d['totales'] = ['total'=>'1.00'];
        $this->expectException(InvalidArgumentException::class);
        (new _prefactura())->normalizar($d,prefactura_catalogos_ficticios());
    }

    public function testRechazaUuidOFolioInyectadoEnCabecera(): void
    {
        $d = prefactura_entrada_ficticia();$d['cabecera']['folio'] = 'A-RESERVADO';
        $this->expectException(InvalidArgumentException::class);
        (new _prefactura())->normalizar($d,prefactura_catalogos_ficticios());
    }

    public function testRechazaProductoAusenteDelCatalogoVigente(): void
    {
        $d = prefactura_entrada_ficticia();$d['partidas'][0]['com_producto_id'] = '99';
        $this->expectException(InvalidArgumentException::class);
        (new _prefactura())->normalizar($d,prefactura_catalogos_ficticios());
    }

    public function testRechazaDescuentoMayorAlImporte(): void
    {
        $d = prefactura_entrada_ficticia();$d['partidas'][0]['descuento'] = '100.01';
        $this->expectException(InvalidArgumentException::class);
        (new _prefactura())->normalizar($d,prefactura_catalogos_ficticios());
    }

    public function testNetoSinObjetoImpuestoNoAgregaIvaPorDefecto(): void
    {
        $d = prefactura_entrada_ficticia();$d['partidas'][0]['cat_sat_obj_imp_id'] = '2';
        $r = (new _prefactura())->normalizar($d,prefactura_catalogos_ficticios());
        self::assertSame('100.00',$r['totales']['total']);
        self::assertSame([],$r['partidas'][0]['traslados']);
    }

    public function testExentoConservaClasificacionSinCobrarIva(): void
    {
        $d = prefactura_entrada_ficticia();$d['partidas'][0]['traslados'] = [['cat_sat_tipo_factor_id'=>2,'cat_sat_factor_id'=>2,'cat_sat_tipo_impuesto_id'=>1]];
        $r = (new _prefactura())->normalizar($d,prefactura_catalogos_ficticios());
        self::assertSame('100.00',$r['totales']['total']);
        self::assertSame('Exento',$r['partidas'][0]['traslados'][0]['tipo_factor']);
    }

    public function testNoPermiteRetencionExenta(): void
    {
        $d = prefactura_entrada_ficticia();$d['partidas'][0]['retenciones'] = [['cat_sat_tipo_factor_id'=>2,'cat_sat_factor_id'=>2,'cat_sat_tipo_impuesto_id'=>1]];
        $this->expectException(InvalidArgumentException::class);
        (new _prefactura())->normalizar($d,prefactura_catalogos_ficticios());
    }

    public function testCorreosSeValidanYSeEliminanDuplicados(): void
    {
        $d = prefactura_entrada_ficticia();$d['correos'] = ['Cliente@example.invalid','cliente@example.invalid'];
        self::assertSame(['cliente@example.invalid'],(new _prefactura())->normalizar($d,prefactura_catalogos_ficticios())['correos']);
        $d['correos'][] = "invalido\r\nBcc: otro@example.invalid";
        $this->expectException(InvalidArgumentException::class);
        (new _prefactura())->normalizar($d,prefactura_catalogos_ficticios());
    }

    public function testDiferidoExigeFormaPorDefinir(): void
    {
        $d = prefactura_entrada_ficticia();$d['cabecera']['cat_sat_metodo_pago_id'] = '2';
        $this->expectException(InvalidArgumentException::class);
        (new _prefactura())->normalizar($d,prefactura_catalogos_ficticios());
    }

    public function testPublicoGeneralExigeInformacionGlobalReal(): void
    {
        $cat = prefactura_catalogos_ficticios();$cat['com_sucursal'][0]['receptor_rfc']='XAXX010101000';$cat['com_sucursal'][0]['receptor']='PUBLICO EN GENERAL';
        $this->expectException(InvalidArgumentException::class);
        (new _prefactura())->normalizar(prefactura_entrada_ficticia(),$cat);
    }

    public function testGlobalMensualConservaPeriodoCapturado(): void
    {
        $cat = prefactura_catalogos_ficticios();$cat['com_sucursal'][0]['receptor_rfc']='XAXX010101000';$cat['com_sucursal'][0]['receptor']='PUBLICO EN GENERAL';
        $d = prefactura_entrada_ficticia();$d['cabecera'] += ['global_periodicidad'=>'04','global_meses'=>'11','global_anio'=>(string)date('Y')];
        $r = (new _prefactura())->normalizar($d,$cat);
        self::assertSame('04',$r['cabecera']['global_periodicidad']);
        self::assertSame('11',$r['cabecera']['global_meses']);
    }

    public function testRelacionCfdiExigeMismoEmisorYReceptor(): void
    {
        $cat = prefactura_catalogos_ficticios();$cat['fc_factura'][0]['cliente_id']=99;
        $d = prefactura_entrada_ficticia();$d['relaciones'] = [['cat_sat_tipo_relacion_id'=>1,'fc_factura_id'=>7]];
        $this->expectException(InvalidArgumentException::class);
        (new _prefactura())->normalizar($d,$cat);
    }

    public function testRecapturaNoExponeSnapshotNiTotalesComoDatosEditables(): void
    {
        $r = (new _prefactura())->normalizar(prefactura_entrada_ficticia(),prefactura_catalogos_ficticios());
        $captura = _prefactura::datos_captura($r);
        self::assertSame(['cabecera','partidas','correos','relaciones'],array_keys($captura));
        self::assertArrayNotHasKey('total',$captura['partidas'][0]);
        self::assertArrayNotHasKey('unidad',$captura['partidas'][0]);
        self::assertArrayNotHasKey('traslados',$captura['partidas'][0]);
    }

    public function testFechaInexistenteNoSeNormalizaSilenciosamente(): void
    {
        $this->expectException(InvalidArgumentException::class);
        _prefactura::fecha('2026-02-30');
    }

    public function testPrecioIndividualVigenteTienePrioridadYRespetaSuFin(): void
    {
        $cat = prefactura_catalogos_ficticios();$cliente = $cat['com_sucursal'][0]+['com_tipo_cliente_id'=>1];
        $cat['precios_tipo_cliente'] = [['com_producto_id'=>1,'com_tipo_cliente_id'=>1,'precio'=>'70.00']];
        $cat['precios_cliente'] = [['com_producto_id'=>1,'com_cliente_id'=>1,'precio'=>'60.00','cat_sat_conf_imps_id'=>1]];
        $cat['precios_vigentes'] = [
            ['com_producto_id'=>1,'com_cliente_id'=>null,'precio'=>'80.00','vigente_desde'=>'2026-12-01','vigente_hasta'=>null],
            ['com_producto_id'=>1,'com_cliente_id'=>1,'precio'=>'50.00','vigente_desde'=>'2026-12-01','vigente_hasta'=>'2026-12-07'],
        ];
        self::assertSame('50.00',_prefactura::precio_propuesto($cat['com_producto'][0],$cliente,$cat,'2026-12-07'));
        self::assertSame('60.00',_prefactura::precio_propuesto($cat['com_producto'][0],$cliente,$cat,'2026-12-08'));
    }

    public function testPrecioCapturadoExplicitamenteNoSeReemplazaPorPromocion(): void
    {
        $cat = prefactura_catalogos_ficticios();
        $cat['precios_vigentes'] = [['com_producto_id'=>1,'com_cliente_id'=>null,'precio'=>'50.00','vigente_desde'=>'2026-12-01','vigente_hasta'=>null]];
        $d = prefactura_entrada_ficticia();$d['partidas'][0]['valor_unitario']='73.25';
        self::assertSame('73.250000',(new _prefactura())->normalizar($d,$cat)['partidas'][0]['valor_unitario']);
    }

    public function testImportesExponentesNegativosOSeparadosSeRechazan(): void
    {
        foreach (['-1','1e3','1,000.00','1.1234567',1.5] as $valor) {
            try { _prefactura::micro($valor); self::fail('Se aceptó un importe incompatible.'); }
            catch (InvalidArgumentException) { self::assertTrue(true); }
        }
    }
}
