<?php
declare(strict_types=1);
use PHPUnit\Framework\TestCase;
use gamboamartin\facturacion\models\{_prefactura,_prefactura_validacion_reglas,_factura_revision_reglas};
final class FacturaRevisionReglasTest extends TestCase
{
    protected function setUp():void
    {require_once RAIZ_REPOSITORIO_PRUEBAS.'/orm/_prefactura.php';require_once RAIZ_REPOSITORIO_PRUEBAS.'/orm/_prefactura_validacion_reglas.php';require_once RAIZ_REPOSITORIO_PRUEBAS.'/orm/_factura_revision_reglas.php';}
    private function documento():array
    {
        return ['id'=>11,'codigo'=>'A-000011','estado'=>'ALTA','cabecera'=>array_fill_keys(_prefactura::CABECERA_IDS,1)+['fecha'=>'2026-12-09 00:00:00','observaciones'=>'Nota libre','folio'=>'A-11','serie'=>'A','status'=>'activo','etapa'=>'ALTA'],
            'snapshot'=>['emisor'=>['id'=>1,'rfc'=>'AAA010101AAA','nombre'=>'Empresa ficticia','regimen_fiscal'=>'601','domicilio'=>'Domicilio ficticio'],'receptor'=>['id'=>2,'rfc'=>'BBB010101BBB','nombre'=>'Cliente ficticio','regimen_fiscal'=>'601','domicilio'=>'Destino ficticio']],
            'partidas'=>[['id'=>20,'com_producto_id'=>1,'cat_sat_obj_imp_id'=>2,'descripcion'=>'Producto','cantidad'=>'1','valor_unitario'=>'100','descuento'=>'0','traslados'=>[['id'=>7,'cat_sat_tipo_factor_id'=>1,'cat_sat_factor_id'=>1,'cat_sat_tipo_impuesto_id'=>1,'total'=>'16']],'retenciones'=>[],'prediales'=>[]]],
            'totales'=>['subtotal'=>'100','descuento'=>'0','traslados'=>'16','retenciones'=>'0','total'=>'116'],'correos'=>['prueba@example.test'],'relaciones'=>[],
            'catalogos_fiscales'=>['com_tipo_cambio:1'=>['monto'=>'1']],'catalogos_productos'=>['1'=>['codigo'=>'P1','unidad_codigo'=>'E48']],'relaciones_externas'=>[]];
    }
    public function testCorreoObservacionesEstadoYFolioNoAlteranCobro():void
    {$a=$this->documento();$b=$a;$b['correos']=['otro@example.test'];$b['cabecera']['observaciones']='Otra nota';$b['cabecera']['folio']='A-12';$b['cabecera']['etapa']='PREPARANDO';$b['estado']='PREPARANDO';$b['codigo']='A-12';self::assertSame(_factura_revision_reglas::huella($a),_factura_revision_reglas::huella($b));}
    public function testCantidadInvalidaAprobacionAunqueTotalNoRecalculado():void
    {$a=$this->documento();$b=$a;$b['partidas'][0]['cantidad']='2';self::assertNotSame(_factura_revision_reglas::huella($a),_factura_revision_reglas::huella($b));}
    public function testPrecioDescuentoYFormaPagoCambianHuella():void
    {$a=$this->documento();foreach(['precio','descuento','pago']as$caso){$b=$a;if($caso==='precio')$b['partidas'][0]['valor_unitario']='99';elseif($caso==='descuento')$b['partidas'][0]['descuento']='1';else$b['cabecera']['cat_sat_forma_pago_id']=2;self::assertNotSame(_factura_revision_reglas::huella($a),_factura_revision_reglas::huella($b));}}
    public function testTipoCambioCatalogadoYUuidExternoCambianHuella():void
    {$a=$this->documento();$b=$a;$b['catalogos_fiscales']['com_tipo_cambio:1']['monto']='2';self::assertNotSame(_factura_revision_reglas::huella($a),_factura_revision_reglas::huella($b));$b=$a;$b['relaciones_externas']=[['documento'=>['uuid'=>'00000000-0000-4000-8000-000000000001']]];self::assertNotSame(_factura_revision_reglas::huella($a),_factura_revision_reglas::huella($b));}
    public function testImportesEquivalentesYAuditoriaDePartidaNoInvalidan():void
    {$a=$this->documento();$b=$a;$b['partidas'][0]['cantidad']='1.000000';$b['partidas'][0]['id']=991;$b['partidas'][0]['fecha_update']='2026-12-10';$b['partidas'][0]['traslados'][0]['id']=99;$b['totales']['total']='116.000000';self::assertSame(_factura_revision_reglas::huella($a),_factura_revision_reglas::huella($b));}
    public function testDerivadosMonetariosYBaseImpuestoAlteranCobroSinCambiarCabecera():void
    {$a=$this->documento();$b=$a;$b['partidas'][0]['sub_total_base']='99';self::assertNotSame(_factura_revision_reglas::huella($a),_factura_revision_reglas::huella($b));$b=$a;$b['partidas'][0]['traslados'][0]['base']='100';self::assertNotSame(_factura_revision_reglas::huella($a),_factura_revision_reglas::huella($b));}
    public function testFechaDeFacturaCambiaHuella():void
    {$a=$this->documento();$b=$a;$b['cabecera']['fecha']='2026-12-10 00:00:00';self::assertNotSame(_factura_revision_reglas::huella($a),_factura_revision_reglas::huella($b));}
    public function testComparacionOrigenToleraFechaDeConversionYCertificadoMismaIdentidad():void
    {$a=$this->documento();$pf=$a;unset($pf['partidas'][0]['prediales']);$pf['partidas'][0]['cuenta_predial']='';$pf['cabecera']['fecha']='2026-12-01';$pf['cabecera']['fc_csd_id']=2;self::assertSame(_factura_revision_reglas::comparable($pf,true),_factura_revision_reglas::comparable($a));}
    public function testTipoProductoNoSeleccionadoEquivaleAlDefaultNativo():void
    {$a=$this->documento();$b=$a;$b['cabecera']['com_tipo_producto_id']=-1;self::assertSame(_factura_revision_reglas::comparable($a,true),_factura_revision_reglas::comparable($b));$b['cabecera']['com_tipo_producto_id']=4;self::assertNotSame(_factura_revision_reglas::comparable($a,true),_factura_revision_reglas::comparable($b));}
    public function testAliasesYAuditoriaDeCatalogosNoAlteranCobro():void
    {$a=$this->documento();$b=$a;$b['catalogos_fiscales']['com_tipo_cambio:1']['descripcion']='Alias nuevo';$b['catalogos_fiscales']['com_tipo_cambio:1']['usuario_update_id']=99;$b['catalogos_productos']['1']['descripcion']='Nombre comercial distinto';self::assertSame(_factura_revision_reglas::huella($a),_factura_revision_reglas::huella($b));}
    public function testDiferenciasExplicanCambiosSinPublicarExpedienteEntero():void
    {$a=$this->documento();$b=$a;$b['totales']['total']='117';$d=_factura_revision_reglas::diferencias($a,$b);self::assertCount(1,$d);self::assertSame('totales',$d[0]['campo']);self::assertSame('116.000000',$d[0]['anterior']['total']);self::assertSame('117.000000',$d[0]['actual']['total']);}
    public function testPoliticasAdmitidasSonTres():void
    {foreach(['conservar','coincidir','adenda']as$p)self::assertSame($p,_factura_revision_reglas::politica($p));}
    public function testPoliticaDesconocidaSeRechaza():void
    {$this->expectException(InvalidArgumentException::class);_factura_revision_reglas::politica('sin_control');}
    public function testAdendaExigeMotivoCompleto():void
    {$this->expectException(InvalidArgumentException::class);_factura_revision_reglas::motivo('Cambió');}
    public function testMotivoExplicitoSeConserva():void
    {self::assertSame('Corrección del precio acordado con el cliente.',_factura_revision_reglas::motivo('Corrección del precio acordado con el cliente.'));}
}
