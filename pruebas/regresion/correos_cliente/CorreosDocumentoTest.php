<?php
declare(strict_types=1);
    use PHPUnit\Framework\TestCase;
    use gamboamartin\facturacion\models\{_email,_data_mail};
    final class CorreosDocumentoTest extends TestCase {
        protected function setUp():void {require __DIR__.'/soporte_documento.php';}
        private function destinatarios(_data_mail $modelo): mixed {
            require_once RAIZ_REPOSITORIO_PRUEBAS.'/orm/_email.php';
            $r=new ReflectionClass(_email::class);$obj=$r->newInstanceWithoutConstructor();
            $r->getProperty('error')->setValue($obj,new \gamboamartin\errores\errores());
            return $r->getMethod('fc_emails')->invoke($obj,$modelo,'fc_factura',71);
        }
        public function testNuevaNotificacionExigeCorreoMaestroYVinculoActivos():void {
            $m=new _data_mail();$m->filas=[['id'=>9]];
            self::assertSame([['id'=>9]],$this->destinatarios($m));
            self::assertSame([['fc_factura.id'=>71,'fc_email.status'=>'activo','com_email_cte.status'=>'activo']],$m->filtros);
        }
        public function testSinDestinatariosNoCreaMensajeNiInvocaTransporte():void {
            $m=new _data_mail();$r=$this->destinatarios($m);
            self::assertTrue($r['error']);self::assertStringContainsString('no hay receptores',$r['mensaje']);
        }
    }
