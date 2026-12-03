<?php
declare(strict_types=1);
use PHPUnit\Framework\TestCase;
use gamboamartin\errores\errores;
use gamboamartin\facturacion\models\_correos_cliente;
use gamboamartin\facturacion\models\com_email_cte;

final class CorreosClienteModeloTest extends TestCase {
    private CorreosModeloPDO $db;
    private _correos_cliente $modelo;
    protected function setUp(): void {require __DIR__.'/soporte_modelo.php';require RAIZ_REPOSITORIO_PRUEBAS.'/orm/_correos_cliente.php';$this->db=new CorreosModeloPDO();$this->modelo=new _correos_cliente($this->db);}
    private function rechazar(callable $fn): void {try{$fn();self::fail('Debió rechazar la operación.');}catch(InvalidArgumentException $e){self::assertNotSame('',$e->getMessage());}}
    public function testNormalizaDireccionSinInventarla(): void {self::assertSame('cobros@example.invalid',_correos_cliente::direccion('  COBROS@EXAMPLE.INVALID  '));}
    public function testRechazaDireccionAusenteArrayInyeccionYLongitud(): void {foreach([null,[],42,'','sin-arroba',"qa@example.invalid\r\nBcc:otro@example.invalid",str_repeat('a',250).'@example.invalid']as$v)$this->rechazar(fn()=>_correos_cliente::direccion($v));self::assertSame([],com_email_cte::$escrituras);}
    public function testLimite195ConservaDireccionYRechaza196SinPersistir(): void {
        $direccion=static fn(int $n):string=>str_repeat('a',60).'@'.str_repeat('b',50).'.'.str_repeat('c',50).'.'.str_repeat('d',$n-171).'.invalid';
        $limite=$direccion(195);self::assertSame(195,strlen($limite));self::assertSame($limite,_correos_cliente::direccion($limite));
        foreach([196,201]as$n){self::assertNotFalse(filter_var($direccion($n),FILTER_VALIDATE_EMAIL));$this->rechazar(fn()=>_correos_cliente::direccion($direccion($n)));}
        self::assertSame([],com_email_cte::$escrituras);
    }
    public function testClienteInexistenteNoSeInventa(): void {$this->rechazar(fn()=>$this->modelo->cliente(0));$this->rechazar(fn()=>$this->modelo->cliente(999));self::assertSame([],com_email_cte::$escrituras);}
    public function testListaSoloDireccionesDelCliente(): void {$r=$this->modelo->listar(71);self::assertSame([['id'=>9,'direccion'=>'previo@example.invalid','status'=>'activo']],$r);self::assertSame([],com_email_cte::$escrituras);}
    public function testAltaUsaModeloFiscalYClienteDelContexto(): void {$this->modelo->guardar(71,['operacion'=>'alta','direccion'=>' QA@EXAMPLE.INVALID ','com_cliente_id'=>999,'status'=>'inactivo','usuario_alta_id'=>999]);self::assertSame([['alta'=>['com_cliente_id'=>71,'descripcion'=>'qa@example.invalid','descripcion_select'=>'qa@example.invalid','status'=>'activo']]],com_email_cte::$escrituras);self::assertSame(1,$this->db->commits);self::assertStringContainsString('FOR UPDATE',$this->db->consultas[0][0]);}
    public function testAltaDuplicadaNormalizadaIncluyeInactivos(): void {$this->db->emails[9]['status']='inactivo';$this->rechazar(fn()=>$this->modelo->guardar(71,['operacion'=>'alta','direccion'=>' PREVIO@EXAMPLE.INVALID ']));self::assertSame([],com_email_cte::$escrituras);self::assertSame(1,$this->db->rollbacks);self::assertSame('inactivo',$this->db->emails[9]['status']);}
    public function testMismaDireccionOtroClienteNoEsDuplicado(): void {$this->modelo->guardar(71,['operacion'=>'alta','direccion'=>'otro@example.invalid']);self::assertSame(1,$this->db->commits);self::assertCount(1,com_email_cte::$escrituras);}
    public function testStatusIdAjenoSeRechazaSinModificar(): void {$before=$this->db->emails;$this->rechazar(fn()=>$this->modelo->guardar(71,['operacion'=>'status','com_email_cte_id'=>10,'status'=>'inactivo']));self::assertSame([] ,com_email_cte::$escrituras);self::assertSame($before,$this->db->emails);self::assertSame(1,$this->db->rollbacks);}
    public function testStatusSoloCambiaEstadoSinEditarDireccion(): void {$this->modelo->guardar(71,['operacion'=>'status','com_email_cte_id'=>9,'status'=>'inactivo','direccion'=>'cambio@example.invalid']);self::assertSame([['modifica'=>[9,['status'=>'inactivo']]]],com_email_cte::$escrituras);self::assertSame('previo@example.invalid',$this->db->emails[9]['descripcion']);self::assertSame('inactivo',$this->db->emails[9]['status']);}
    public function testStatusRechazaEstadoYIdsMalformados(): void {foreach([['com_email_cte_id'=>9,'status'=>'todos'],['com_email_cte_id'=>[],'status'=>'activo'],['com_email_cte_id'=>0,'status'=>'activo']]as$row)$this->rechazar(fn()=>$this->modelo->guardar(71,['operacion'=>'status']+$row));self::assertSame([],com_email_cte::$escrituras);}
    public function testRechazaEditarEliminarYAsignacionDeOperacionArray(): void {foreach(['modifica','elimina',[],null]as$op)$this->rechazar(fn()=>$this->modelo->guardar(71,['operacion'=>$op]));self::assertSame([],com_email_cte::$escrituras);self::assertSame([],$this->db->consultas);}
    public function testFalloModeloRevierteTransaccionPropia(): void {com_email_cte::$fallar=true;$before=$this->db->emails;try{$this->modelo->guardar(71,['operacion'=>'alta','direccion'=>'qa@example.invalid']);self::fail('Debió propagar fallo.');}catch(RuntimeException $e){self::assertTrue(errores::$error);}self::assertSame(1,$this->db->rollbacks);self::assertSame(0,$this->db->commits);self::assertSame($before,$this->db->emails);self::assertFalse($this->db->inTransaction());}
    public function testTransaccionExternaNoSeConfirmaNiRevierte(): void {$this->db->beginTransaction();try{$this->modelo->guardar(71,['operacion'=>'alta','direccion'=>'qa@example.invalid']);self::fail('Debió rechazar transacción pendiente.');}catch(RuntimeException $e){self::assertSame('Transacción pendiente.',$e->getMessage());}self::assertTrue($this->db->inTransaction());self::assertSame(0,$this->db->rollbacks);self::assertSame(0,$this->db->commits);self::assertSame([],com_email_cte::$escrituras);}
}
