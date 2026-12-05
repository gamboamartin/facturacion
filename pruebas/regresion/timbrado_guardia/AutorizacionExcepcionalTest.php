<?php
declare(strict_types=1);

use gamboamartin\facturacion\models\_timbrado_guardia;
use PHPUnit\Framework\TestCase;
use Pruebas\TimbradoGuardia\Conexion;

final class AutorizacionExcepcionalTest extends TestCase
{
    private Conexion $pdo;
    private _timbrado_guardia $guardia;
    private const TOKEN = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
    private const MOTIVO = 'El administrador acepta el riesgo de este nuevo intento manual.';
    protected function setUp(): void
    {
        require_once __DIR__.'/soporte_guardia.php';
        require_once RAIZ_REPOSITORIO_PRUEBAS.'/orm/bloqueo_uso_csd.php';
        require_once RAIZ_REPOSITORIO_PRUEBAS.'/orm/_timbrado_guardia.php';
        $this->reiniciar();
    }
    private function reiniciar(): void
    {
        $this->pdo = new Conexion(); $this->guardia = new _timbrado_guardia($this->pdo);
        $this->pdo->facturas[1]['folio']='000010000007-000014';$this->pdo->facturas[1]['serie']='00A';
        $this->pdo->intentos[1]=['intento'=>self::TOKEN,'estado'=>'revision_requerida','uuid'=>'','codigo'=>'RESPUESTA_INCIERTA',
            'mensaje'=>'Resultado histórico intacto','xml_respuesta'=>null];
    }
    private function autorizar(string $motivo=self::MOTIVO): array {return $this->guardia->autorizar_excepcion(1,self::TOKEN,2,$motivo);}
    private function rechaza(callable $fn): void
    {
        try{$fn();self::fail('La excepción debía rechazarse');}catch(RuntimeException $e){self::assertNotSame('',$e->getMessage());self::assertStringNotContainsString('SQL ficticio',$e->getMessage());}
    }
    public function test_elegibilidad_y_folio_serie_conservan_ceros(): void
    {
        $r=$this->guardia->revisar(1);self::assertTrue($r['puede_autorizar_excepcion']);self::assertFalse($r['puede_reinicializar']);
        self::assertSame('000010000007-000014',$r['folio']);self::assertSame('00A',$r['serie']);self::assertStringContainsString('sigue incierto',$r['motivo']);self::assertStringContainsString('asumiendo el riesgo',$r['motivo']);
        self::assertSame(['estado','uuid','codigo','mensaje'],array_keys($this->guardia->estado(1)));
    }
    public function test_autorizacion_atomica_audita_snapshot_y_riesgo_sin_tocar_fiscales(): void
    {
        $anterior=$this->pdo->intentos[1];$fiscal=[$this->pdo->facturas,$this->pdo->sellos];$r=$this->autorizar();
        self::assertTrue($r['excepcion_autorizada']);self::assertFalse($r['puede_autorizar_excepcion']);self::assertSame('EXCEPCION_ADMIN',$r['codigo']);self::assertStringContainsString('Autorización administrativa registrada; no se envió',$r['motivo']);
        self::assertSame($fiscal,[$this->pdo->facturas,$this->pdo->sellos]);self::assertCount(2,$this->pdo->historial);
        $snapshot=$this->pdo->historial[0];foreach(['intento','estado','uuid','codigo','mensaje']as$campo)self::assertSame($anterior[$campo],$snapshot[$campo]);
        self::assertSame('snapshot_excepcion_previo',$snapshot['evento']);$evento=$this->pdo->historial[1];
        self::assertSame('excepcion_administrativa',$evento['evento']);self::assertSame(2,$evento['usuario_id']);self::assertNotEmpty($evento['fecha_alta']);
        self::assertStringContainsString('riesgo; no confirma no emisión del PAC',$evento['mensaje']);
        foreach($this->pdo->historial as$e)self::assertSame(0,$e['confirmado_no_emitido']);self::assertFalse($this->pdo->transaccion);
        self::assertCount(2,$this->pdo->liberados);
        self::assertSame($r['motivo'],$this->guardia->revisar(1)['motivo']);
    }
    public function test_motivo_utf8_400_caracteres_cabe_y_html_permanece_texto(): void
    {
        $motivo='<script>alert("texto literal")</script>'.str_repeat('á',360);self::assertLessThanOrEqual(400,preg_match_all('/./us',$motivo));
        $this->autorizar($motivo);self::assertStringEndsWith($motivo,$this->pdo->historial[1]['mensaje']);self::assertLessThanOrEqual(500,preg_match_all('/./us',$this->pdo->historial[1]['mensaje']));
        $this->reiniciar();$this->autorizar(str_repeat('á',400));self::assertCount(2,$this->pdo->historial);
    }
    public function test_motivo_invalido_no_inicia_transaccion_ni_audita(): void
    {
        foreach(['corto',str_repeat('x',401),str_repeat(' ',40),'Texto suficientemente largo'."\n",'Texto suficientemente largo'."\0",str_repeat('a',25)."\xFF",str_repeat('a',25)."\u{202E}"]as$m){
            $this->reiniciar();$antes=$this->pdo->intentos;$this->rechaza(fn()=>$this->autorizar($m));self::assertSame($antes,$this->pdo->intentos);self::assertSame([],$this->pdo->historial);self::assertSame([],$this->pdo->consultas);
        }
    }
    public function test_permiso_adicional_se_verifica_en_modelo_con_todos_los_estados_activos(): void
    {
        $this->pdo->permiso_excepcion=false;$this->rechaza(fn()=>$this->autorizar());self::assertSame([],$this->pdo->historial);
        $sql=implode(' ',$this->pdo->consultas);foreach(["u.status='activo'","g.status='activo'","ag.status='activo'","a.status='activo'","a.seguridad='activo'","s.status='activo'","'lista','timbra_xml','autoriza_reintento'"]as$x)self::assertStringContainsString($x,$sql);
    }
    public function test_tablas_fiscales_o_acl_no_innodb_impiden_excepcion_sin_tocar_legacy(): void
    {
        $this->pdo->motores_excepcion=7;$antes=$this->pdo->intentos;
        self::assertTrue($this->guardia->revisar(1)['puede_autorizar_excepcion']);
        $this->rechaza(fn()=>$this->autorizar());self::assertSame($antes,$this->pdo->intentos);self::assertSame([],$this->pdo->historial);
        $sql=implode(' ',$this->pdo->consultas);foreach(['fc_factura','fc_cfdi_sellado','fc_csd','adm_usuario','adm_grupo','adm_accion_grupo','adm_accion','adm_seccion']as$tabla)self::assertStringContainsString("'".$tabla."'",$sql);
    }
    public function test_usuario_factura_y_token_invalidos_se_rechazan(): void
    {
        foreach([[0,self::TOKEN,2],[1,self::TOKEN,0],[1,self::TOKEN,-2],[1,str_repeat('A',32),2],[1,'a',2]]as[$id,$t,$u]){
            $this->rechaza(fn()=>$this->guardia->autorizar_excepcion($id,$t,$u,self::MOTIVO));
        }self::assertSame([],$this->pdo->historial);
    }
    public function test_factura_o_csd_ocupados_bloquean_sin_mutacion(): void
    {
        foreach(['factura_ocupada','csd_ocupado']as$flag){$this->reiniciar();$this->pdo->$flag=true;$antes=$this->pdo->intentos;$this->rechaza(fn()=>$this->autorizar());self::assertSame($antes,$this->pdo->intentos);self::assertSame([],$this->pdo->historial);}
    }
    public function test_token_obsoleto_y_doble_solicitud_no_se_reaplican(): void
    {
        $this->rechaza(fn()=>$this->guardia->autorizar_excepcion(1,str_repeat('b',32),2,self::MOTIVO));self::assertSame([],$this->pdo->historial);
        $this->autorizar();$hist=$this->pdo->historial;$this->rechaza(fn()=>$this->autorizar());self::assertSame($hist,$this->pdo->historial);
    }
    public function test_solo_revision_requerida_respuesta_incierta_es_elegible(): void
    {
        foreach(['preparando','enviado','aceptado','completo','rechazado']as$estado){$this->reiniciar();$this->pdo->intentos[1]['estado']=$estado;self::assertFalse($this->guardia->revisar(1)['puede_autorizar_excepcion']);$this->rechaza(fn()=>$this->autorizar());}
        $this->reiniciar();$this->pdo->intentos[1]['codigo']='CFDI40130';self::assertFalse($this->guardia->revisar(1)['puede_autorizar_excepcion']);$this->rechaza(fn()=>$this->autorizar());
    }
    public function test_uuid_xml_folio_fiscal_o_cualquier_sello_bloquean(): void
    {
        foreach(['uuid','xml','xml_vacio','folio','sello','sello_vacio']as$tipo){$this->reiniciar();
            if($tipo==='uuid')$this->pdo->intentos[1]['uuid']='identidad';
            if($tipo==='xml')$this->pdo->intentos[1]['xml_respuesta']='<Fiscal/>';
            if($tipo==='xml_vacio')$this->pdo->intentos[1]['xml_respuesta']='';
            if($tipo==='folio')$this->pdo->facturas[1]['folio_fiscal']='identidad';
            if($tipo==='sello')$this->pdo->sellos[1]=['identidad'];
            if($tipo==='sello_vacio')$this->pdo->sellos[1]=[''];
            self::assertFalse($this->guardia->revisar(1)['puede_autorizar_excepcion']);$this->rechaza(fn()=>$this->autorizar());self::assertSame([],$this->pdo->historial);
        }
    }
    public function test_positivo_historico_aun_de_otro_intento_o_fuera_de_los_100_bloquea(): void
    {
        foreach(['uuid','estado','codigo','evento']as$campo){$this->reiniciar();$row=['factura_id'=>1,'intento'=>str_repeat('c',32),'estado'=>'revision_requerida','codigo'=>'RESPUESTA_INCIERTA','uuid'=>'','evento'=>'respuesta_pac'];$row[$campo]=['uuid'=>'identidad','estado'=>' completo ','codigo'=>'PAC_ACEPTADO','evento'=>'TIMBRADA'][$campo];$this->pdo->historial[]=$row;
            for($i=0;$i<110;$i++)$this->pdo->historial[]=['factura_id'=>1,'intento'=>self::TOKEN,'estado'=>'revision_requerida','codigo'=>'RESPUESTA_INCIERTA','uuid'=>'','evento'=>'consulta'];
            $antes=$this->pdo->historial;self::assertFalse($this->guardia->revisar(1)['puede_autorizar_excepcion']);$this->rechaza(fn()=>$this->autorizar());self::assertSame($antes,$this->pdo->historial);
        }
    }
    public function test_fallo_auditoria_primera_o_segunda_insercion_hace_rollback(): void
    {
        foreach([1,2]as$n){$this->reiniciar();$this->pdo->fallar_historial_numero=$n;$antes=$this->pdo->intentos;$this->rechaza(fn()=>$this->autorizar());self::assertSame($antes,$this->pdo->intentos);self::assertSame([],$this->pdo->historial);self::assertFalse($this->pdo->transaccion);}
    }
    public function test_cas_fallido_restaura_snapshot_y_evento(): void
    {
        $this->pdo->fallar_cas_excepcion=true;$antes=$this->pdo->intentos;$this->rechaza(fn()=>$this->autorizar());self::assertSame($antes,$this->pdo->intentos);self::assertSame([],$this->pdo->historial);
    }
    public function test_commit_fallido_no_habilita_reintento(): void
    {
        $this->pdo->fallar_commit=true;$antes=$this->pdo->intentos;$this->rechaza(fn()=>$this->autorizar());self::assertSame($antes,$this->pdo->intentos);self::assertSame([],$this->pdo->historial);self::assertFalse($this->pdo->transaccion);
    }
    public function test_transaccion_del_llamador_no_se_toca(): void
    {
        $this->pdo->transaccion=true;$antes=$this->pdo->intentos;$this->rechaza(fn()=>$this->autorizar());self::assertTrue($this->pdo->transaccion);self::assertSame($antes,$this->pdo->intentos);self::assertSame([],$this->pdo->historial);
    }
    public function test_historial_preexistente_se_conserva_y_no_hay_escrituras_fiscales(): void
    {
        $this->pdo->historial[]=['id'=>1,'factura_id'=>1,'intento'=>self::TOKEN,'estado'=>'revision_requerida','uuid'=>'','codigo'=>'RESPUESTA_INCIERTA','mensaje'=>'Histórico','evento'=>'respuesta_pac','confirmado_no_emitido'=>0,'codigo_pac'=>'','huella_respuesta'=>'','usuario_id'=>0,'fecha_alta'=>'2026-01-01'];$antes=$this->pdo->historial;
        $this->autorizar();self::assertSame($antes[0],$this->pdo->historial[0]);
        foreach($this->pdo->consultas as$sql){self::assertDoesNotMatchRegularExpression('/^(UPDATE|DELETE|INSERT INTO) fc_(factura|cfdi_sellado|partida)\\b/',$sql);}
        self::assertStringContainsString('FOR UPDATE',implode(' ',$this->pdo->consultas));
    }
}
