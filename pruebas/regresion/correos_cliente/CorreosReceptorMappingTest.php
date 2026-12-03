<?php
declare(strict_types=1);
    use PHPUnit\Framework\TestCase;
    use gamboamartin\facturacion\models\fc_receptor_email;
    final class CorreosReceptorMappingTest extends TestCase {
        private fc_receptor_email $modelo;
        protected function setUp():void {
            require __DIR__.'/soporte_mapping.php';
            require RAIZ_REPOSITORIO_PRUEBAS.'/orm/fc_receptor_email.php';
            $this->modelo=(new ReflectionClass(fc_receptor_email::class))->newInstanceWithoutConstructor();
            $this->modelo->link=new class extends PDO {public function __construct(){}};
            $this->modelo->validacion=new class {public function valida_ids(array $keys,array $registro):bool {return true;}};
            $this->modelo->registro=['not_receptor_id'=>1,'com_email_cte_id'=>9];
        }
        public function testMismoCorreoNoSeDuplicaEnDescripcionMapping():void {$r=$this->modelo->alta_bd();self::assertSame('qa@example.invalid',$r->registro['descripcion']);}
        public function testCorreosDiferentesConservanDescripcionPrevia():void {\gamboamartin\notificaciones\models\not_receptor::$direccion='otro@example.invalid';$r=$this->modelo->alta_bd();self::assertSame('otro@example.invalid qa@example.invalid',$r->registro['descripcion']);}
        public function testDescripcionExplicitaSeConserva():void {$this->modelo->registro['descripcion']='Vínculo anterior';$r=$this->modelo->alta_bd();self::assertSame('Vínculo anterior',$r->registro['descripcion']);}
    }
