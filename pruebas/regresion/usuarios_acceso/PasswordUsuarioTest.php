<?php
declare(strict_types=1);
use PHPUnit\Framework\TestCase;
use gamboamartin\facturacion\models\adm_usuario;
final class PasswordUsuarioTest extends TestCase {
    private function modelo(): adm_usuario {
        require __DIR__.'/soporte.php';
        require RAIZ_REPOSITORIO_PRUEBAS.'/orm/adm_usuario.php';
        return new adm_usuario();
    }
    public function testAltaHashCompatibleConLoginPreservaPerfil(): void {
        $modelo = $this->modelo();
        $modelo->registro = ['password'=>'Clave ficticia 123', 'adm_grupo_id'=>3, 'status'=>'activo'];
        $resultado = $modelo->alta_bd();
        self::assertTrue(password_verify('Clave ficticia 123', $resultado['password']));
        self::assertSame(3, $resultado['adm_grupo_id']);
        self::assertSame('activo', $resultado['status']);
    }
    public function testAltaTextoHexadecimalTambienSeHashea(): void {
        $modelo = $this->modelo();
        $modelo->registro = ['password'=>str_repeat('a',32)];
        self::assertTrue(password_verify(str_repeat('a',32), $modelo->alta_bd()['password']));
    }
    public function testCambioDePasswordNoConfundeTextoHexadecimalConHash(): void {
        $modelo = $this->modelo();
        $modelo->actual = ['password'=>md5('Anterior ficticia')];
        $resultado = $modelo->modifica_bd(['password'=>str_repeat('b',32)], 3);
        self::assertTrue(password_verify(str_repeat('b',32), $resultado['password']));
    }
    public function testEdicionVaciaConservaPasswordYNoCambiaPerfil(): void {
        $modelo = $this->modelo();
        $registro = ['password'=>'', 'adm_grupo_id'=>3, 'telefono'=>'5550000000'];
        self::assertSame(['adm_grupo_id'=>3,'telefono'=>'5550000000'], $modelo->modifica_bd($registro, 3));
    }
    public function testEstadoSinPasswordNoIntervieneLaCredencial(): void {
        $modelo = $this->modelo();
        self::assertSame(['status'=>'inactivo'], $modelo->modifica_bd(['status'=>'inactivo'], 3));
    }
    public function testFormularioAnteriorNoDuplicaHash(): void {
        $modelo = $this->modelo();
        $hash = md5('Anterior ficticia');
        $modelo->actual = ['password'=>$hash];
        self::assertSame(['nombre'=>'Persona'], $modelo->modifica_bd(['nombre'=>'Persona','password'=>$hash], 3));
    }
    public function testRegistroAnteriorTextoPlanoSeNormalizaAlEditarPassword(): void {
        $modelo = $this->modelo();
        $modelo->actual = ['password'=>'Anterior ficticia'];
        $resultado = $modelo->modifica_bd(['password'=>'Anterior ficticia'], 3);
        self::assertTrue(password_verify('Anterior ficticia', $resultado['password']));
    }
    public function testAltaSinPasswordRechazaSinIncluirSecretos(): void {
        $modelo = $this->modelo();
        self::assertSame(['error'=>'La contraseña es obligatoria'], $modelo->alta_bd());
    }
}
