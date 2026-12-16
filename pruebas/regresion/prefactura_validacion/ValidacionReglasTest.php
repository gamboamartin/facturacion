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

    public function testModalidadDeCargaEsIndependientePorTipoYEtapa(): void
    {
        $config = $this->config();
        $config['etapas'][0]['evidencia'] = [
            'carga_prefactura' => 'solicitante', 'carga_factura' => 'revision',
            'documentos' => [
                ['codigo' => 'RESPALDO', 'nombre' => 'Respaldo de operación', 'obligatorio' => true],
                ['codigo' => 'ANEXO', 'nombre' => 'Anexo complementario', 'obligatorio' => false],
            ],
        ];
        $config['etapas'][1]['evidencia'] = ['carga_prefactura' => 'ambos', 'carga_factura' => 'solicitante', 'minimo' => 2];
        $normalizado = Reglas::configurar($config);
        [$primera, $segunda] = $normalizado['etapas'];

        self::assertSame('solicitante', Reglas::carga_evidencia($primera, 'prefactura'));
        self::assertSame('revision', Reglas::carga_evidencia($primera, 'factura'));
        self::assertSame('ambos', Reglas::carga_evidencia($segunda, 'prefactura'));
        self::assertSame('solicitante', Reglas::carga_evidencia($segunda, 'factura'));
        self::assertSame([$primera, $segunda], Reglas::etapas_carga($normalizado, 'prefactura'));
        self::assertSame([$segunda], Reglas::etapas_carga($normalizado, 'factura'));
        self::assertSame([true, false], array_column($primera['evidencia']['documentos'], 'obligatorio'));
        self::assertSame(2, $segunda['evidencia']['minimo']);
    }

    public function testEvidenciasHistoricasYCorreccionFiscalConservanCargaEnRevision(): void
    {
        $config = Reglas::configurar($this->config());
        $etapa = $config['etapas'][0];
        self::assertArrayNotHasKey('carga_prefactura', $etapa['evidencia']);
        self::assertArrayNotHasKey('carga_factura', $etapa['evidencia']);
        self::assertSame('revision', Reglas::carga_evidencia($etapa, 'prefactura'));
        self::assertSame('revision', Reglas::carga_evidencia($etapa, 'factura'));
        self::assertSame([], Reglas::etapas_carga($config, 'prefactura'));
        $config['etapas'][0]['evidencia']['carga_factura'] = 'solicitante';
        self::assertSame('revision', Reglas::carga_evidencia($config['etapas'][0], 'correccion_fiscal'));
        self::assertSame([], Reglas::etapas_carga($config, 'correccion_fiscal'));
    }

    public function testRechazaModalidadesDeCargaInvalidas(): void
    {
        foreach (['carga_prefactura', 'carga_factura'] as $campo) {
            foreach (['administrador', '', null, true, ['ambos']] as $valor) {
                try {
                    Reglas::evidencia([$campo => $valor]);
                    self::fail('Aceptó una modalidad de carga inválida.');
                } catch (InvalidArgumentException $error) {
                    self::assertSame(422, $error->getCode());
                }
            }
        }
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
