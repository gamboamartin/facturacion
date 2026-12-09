<?php
declare(strict_types=1);
use PHPUnit\Framework\TestCase;

final class ListadosConfiguracionTest extends TestCase
{
    private function habilitada(array $configuracion=[], string $seccion='com_tipo_cliente', string $accion='lista', bool $vistaLocal=false): bool
    {
        $decidir = require RAIZ_REPOSITORIO_PRUEBAS.'/templates/listados/_experiencia.php';
        return $decidir($configuracion, $seccion, $accion, $vistaLocal);
    }
    public function testLoginConservaPresentacionAunqueSeActiveLaExperiencia(): void
    {
        self::assertFalse($this->habilitada(['listados_experiencia'=>true], 'adm_session', 'login'));
        self::assertTrue($this->habilitada([], 'com_cliente'));
    }
    public function testApagadoExplicitoNoSeAnulaPorOpcionesDeFamilia(): void
    {
        foreach (['com_cliente','fc_factura','com_agente','adm_usuario','adm_grupo'] as $seccion) {
            self::assertFalse($this->habilitada(['listados_experiencia'=>false,'lista_v2'=>true,
                'com_agente_v2'=>true,'seguridad_experiencia'=>true], $seccion));
        }
    }
    public function testValorNoBooleanoNoActivaLaOpcionGeneral(): void
    {
        foreach ([null, 0, 1, 'true', 'false', '1'] as $valor) {
            self::assertFalse($this->habilitada(['listados_experiencia'=>$valor]));
        }
        self::assertTrue($this->habilitada(['listados_experiencia'=>true]));
    }
    public function testListadoGenericoRespetaLaOpcionDeVistaClasica(): void
    {
        foreach ([false, 0, '0'] as $valor) {
            self::assertFalse($this->habilitada(['lista_v2'=>$valor]));
        }
        self::assertTrue($this->habilitada(['lista_v2'=>true]));
    }
    public function testVistaPropiaConservaSuConfiguracionIndependiente(): void
    {
        self::assertTrue($this->habilitada(['lista_v2'=>false], 'fc_prefactura', 'lista', true));
        self::assertTrue($this->habilitada(['lista_v2'=>false], 'fc_factura', 'lista', true));
    }
    public function testAgentesRespetaLaPresentacionSeleccionada(): void
    {
        self::assertFalse($this->habilitada([], 'com_agente', 'lista', true));
        self::assertFalse($this->habilitada(['com_agente_v2'=>false], 'com_agente', 'lista', true));
        self::assertTrue($this->habilitada(['com_agente_v2'=>true], 'com_agente', 'lista', true));
    }
    public function testSeguridadRequiereSuMarcaBooleanaExplicita(): void
    {
        foreach (['adm_usuario','adm_grupo'] as $seccion) {
            foreach ([null,false,0,1,'true'] as $valor) {
                self::assertFalse($this->habilitada(['seguridad_experiencia'=>$valor], $seccion, 'lista', true));
            }
            self::assertTrue($this->habilitada(['seguridad_experiencia'=>true], $seccion, 'lista', true));
        }
    }
}
