<?php
declare(strict_types=1);
use PHPUnit\Framework\TestCase;
use gamboamartin\facturacion\models\_prefactura_validacion_reglas as Reglas;
final class ValidacionReglasTest extends TestCase
{
    protected function setUp():void {
        require_once RAIZ_REPOSITORIO_PRUEBAS.'/orm/_prefactura.php';
        require_once RAIZ_REPOSITORIO_PRUEBAS.'/orm/_prefactura_validacion_reglas.php';
    }
    private function config():array{return ['nombre'=>'Revisión comercial','modo'=>'bloquear_timbrado','etapas'=>[
        ['codigo'=>'COMERCIAL','nombre'=>'Comercial','responsables'=>[1,2],'regla'=>'todos'],
        ['codigo'=>'FINAL','nombre'=>'Autorización','responsables'=>[3],'dependencias'=>['COMERCIAL']]]];}
    public function testNormalizaProcesoConDependenciasYAutoaprobacionDesactivada():void {
        $c=Reglas::configurar($this->config());self::assertFalse($c['permitir_autovalidacion']);self::assertSame(['COMERCIAL'],$c['etapas'][1]['dependencias']);
    }
    public function testRechazaDependenciaCircular():void {
        $d=$this->config();$d['etapas'][0]['dependencias']=['FINAL'];$this->expectException(InvalidArgumentException::class);Reglas::configurar($d);
    }
    public function testRechazaDependenciaInexistente():void {
        $d=$this->config();$d['etapas'][1]['dependencias']=['OTRA'];$this->expectException(InvalidArgumentException::class);Reglas::configurar($d);
    }
    public function testRechazaClavesDuplicadas():void {
        $d=$this->config();$d['etapas'][1]['codigo']='comercial';$this->expectException(InvalidArgumentException::class);Reglas::configurar($d);
    }
    public function testCondicionesAplicanEnLimitesExactos():void {
        $d=$this->config();$d+=['empresa_id'=>9,'importe_min'=>'100.10','importe_max'=>'200.20'];$c=Reglas::configurar($d);
        self::assertTrue(Reglas::aplica($c,9,'100.10'));self::assertTrue(Reglas::aplica($c,9,'200.20'));self::assertFalse(Reglas::aplica($c,9,'200.200001'));self::assertFalse(Reglas::aplica($c,8,'150'));
    }
    public function testRechazaRangoInvertido():void {
        $d=$this->config();$d+=['importe_min'=>'20','importe_max'=>'10'];$this->expectException(InvalidArgumentException::class);Reglas::configurar($d);
    }
    public function testReglaTodosMantieneDependenciaBloqueadaHastaUltimaFirma():void {
        $c=Reglas::configurar($this->config());$d=[['etapa'=>'COMERCIAL','usuario_id'=>1,'decision'=>'aprobar']];
        $e=Reglas::etapas($c,$d);self::assertSame('pendiente',$e[0]['estado']);self::assertSame('bloqueada',$e[1]['estado']);
        $d[]=['etapa'=>'COMERCIAL','usuario_id'=>2,'decision'=>'aprobar'];$e=Reglas::etapas($c,$d);self::assertSame('aprobada',$e[0]['estado']);self::assertSame('pendiente',$e[1]['estado']);
    }
    public function testReglaUnoLiberaConUnaFirmaYDevolucionQuedaVisible():void {
        $c=Reglas::configurar($this->config());$c['etapas'][0]['regla']='uno';$e=Reglas::etapas($c,[['etapa'=>'COMERCIAL','usuario_id'=>1,'decision'=>'aprobar']]);self::assertSame('aprobada',$e[0]['estado']);
        $e=Reglas::etapas($c,[['etapa'=>'COMERCIAL','usuario_id'=>1,'decision'=>'devolver']]);self::assertSame('devuelta',$e[0]['estado']);self::assertSame('bloqueada',$e[1]['estado']);
    }
    public function testNoPermiteProcesoSinEtapaObligatoria():void {
        $d=$this->config();foreach($d['etapas']as&$e)$e['obligatoria']=false;unset($e);$this->expectException(InvalidArgumentException::class);Reglas::configurar($d);
    }

    public function testValidarCorreccionFiscalSeActivaConEvidenciaObligatoria(): void
    {
        $config = $this->config();
        self::assertFalse(Reglas::configurar($config)['validar_correccion_fiscal'] ?? false);
        $config['validar_correccion_fiscal'] = '1';
        $config['etapas'][0]['evidencia'] = ['minimo' => 1];
        self::assertTrue(Reglas::configurar($config)['validar_correccion_fiscal']);
        $config['etapas'][0]['evidencia'] = ['documentos' => [
            ['codigo' => 'SOPORTE', 'nombre' => 'Soporte de la corrección', 'obligatorio' => true],
        ]];
        self::assertTrue(Reglas::configurar($config)['validar_correccion_fiscal']);
    }

    public function testValidarCorreccionFiscalRechazaExpedienteSinEvidenciaObligatoria(): void
    {
        $config = $this->config();
        $config['validar_correccion_fiscal'] = true;
        $config['etapas'][0]['obligatoria'] = false;
        $config['etapas'][0]['evidencia'] = ['minimo' => 1];
        $config['etapas'][1]['evidencia'] = ['minimo' => 2, 'documentos' => [
            ['codigo' => 'SOPORTE', 'nombre' => 'Soporte de la corrección', 'obligatorio' => false],
        ]];
        $this->expectException(InvalidArgumentException::class);
        Reglas::configurar($config);
    }
}
