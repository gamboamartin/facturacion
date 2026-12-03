<?php
declare(strict_types=1);
use PHPUnit\Framework\TestCase;
use gamboamartin\facturacion\models\{_data_mail,_transacciones_fc};
final class CorreosDataMailTest extends TestCase {
    private function modelo(string $tabla,string $entidad):_data_mail {
        $m=new class extends _data_mail {public function entidad(string $tabla):void {$this->modelo_entidad=new _transacciones_fc($tabla);}};
        $m->tabla=$tabla;$m->key_id=$tabla.'_id';$m->entidad($entidad);$m->registro=[$entidad.'_id'=>71,'com_email_cte_id'=>9];
        $m->link=new class extends PDO {public function __construct(){}};
        $m->validacion=new class {public function valida_ids(array $keys,array $registro):bool {return true;}};
        return$m;
    }
    protected function setUp():void {require __DIR__.'/soporte_data_mail.php';require RAIZ_REPOSITORIO_PRUEBAS.'/orm/_data_mail.php';}
    private function comprobar(string $tabla,string $entidad):void {$r=$this->modelo($tabla,$entidad)->alta_bd();self::assertSame($tabla.'.71.9',$r->registro['codigo']);self::assertSame('000010000007243081-000002 qa@example.invalid',$r->registro['descripcion']);}
    public function testFacturaCodigoUsaClavesSinDuplicarDescripcion():void {$this->comprobar('fc_email','fc_factura');}
    public function testNotaCreditoCodigoUsaClavesSinDuplicarDescripcion():void {$this->comprobar('fc_email_nc','fc_nota_credito');}
    public function testComplementoCodigoUsaClavesSinDuplicarDescripcion():void {$this->comprobar('fc_email_cp','fc_complemento_pago');}
    public function testFolio255UsaEtiquetaCortaSinCambiarCorreoNiFolio():void {_transacciones_fc::$folio=str_repeat('A',255);$r=$this->modelo('fc_email','fc_factura')->alta_bd();self::assertSame('Comprobante #71: qa@example.invalid',$r->registro['descripcion']);self::assertSame(str_repeat('A',255),_transacciones_fc::$folio);self::assertSame('fc_email.71.9',$r->registro['codigo']);}
    public function testCodigoExplicitoSeConserva():void {$m=$this->modelo('fc_email','fc_factura');$m->registro['codigo']='CUSTOM';$r=$m->alta_bd();self::assertSame('CUSTOM',$r->registro['codigo']);}
    public function testVinculoExistenteRetornaCodigoLegadoSinAlta():void {$m=$this->modelo('fc_email','fc_factura');$m->existente=true;$r=$m->alta_bd();self::assertSame(55,$r->registro_id);self::assertSame('LEGADO',$r->registro['codigo']);self::assertArrayNotHasKey('codigo',$m->registro);}
}
