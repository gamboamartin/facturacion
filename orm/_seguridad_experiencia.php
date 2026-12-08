<?php
declare(strict_types=1);
namespace gamboamartin\facturacion\models;

use PDO;
use RuntimeException;

/** Activación por interfaz y comprobación vigente de permisos, sin atajos por nombre de perfil. */
final class _seguridad_experiencia
{
    private readonly int $usuarioId;
    public function __construct(private readonly PDO $link,int $usuarioId=0)
    { $this->usuarioId=$usuarioId>0?$usuarioId:self::usuario_sesion(); }

    public static function habilitada(?object $config=null):bool
    {
        if($config===null){if(!class_exists(\config\generales::class))return false;$config=new \config\generales();}
        return ($config->seguridad_experiencia??false)===true;
    }
    public static function usuario_sesion():int
    {
        $id=$_SESSION['usuario_id']??null;
        if((!is_int($id)&&!is_string($id))||!preg_match('/^[1-9][0-9]*$/D',(string)$id))return 0;
        $v=filter_var($id,FILTER_VALIDATE_INT);return is_int($v)&&$v>0?$v:0;
    }
    public function actor(bool $lock=false):array
    {
        if($this->usuarioId<1)throw new RuntimeException('Inicia sesión para administrar la seguridad.',403);
        $q=$this->link->prepare("SELECT u.id,u.adm_grupo_id AS grupo_id FROM adm_usuario u JOIN adm_grupo g ON g.id=u.adm_grupo_id WHERE u.id=? AND u.status='activo' AND g.status='activo'".($lock?' LOCK IN SHARE MODE':''));
        if(!$q||!$q->execute([$this->usuarioId]))throw new RuntimeException('No se pudo verificar tu acceso.');
        $r=$q->fetch(PDO::FETCH_ASSOC);if(!$r)throw new RuntimeException('Tu usuario o perfil no tiene acceso activo.',403);
        return ['id'=>(int)$r['id'],'grupo_id'=>(int)$r['grupo_id']];
    }
    public function puede(string $seccion,string $accion):bool
    {
        if($this->usuarioId<1)return false;
        $q=$this->link->prepare("SELECT a.id FROM adm_usuario u JOIN adm_grupo g ON g.id=u.adm_grupo_id JOIN adm_accion_grupo ag ON ag.adm_grupo_id=g.id JOIN adm_accion a ON a.id=ag.adm_accion_id JOIN adm_seccion s ON s.id=a.adm_seccion_id JOIN adm_menu m ON m.id=s.adm_menu_id WHERE u.id=? AND u.status='activo' AND g.status='activo' AND ag.status='activo' AND a.status='activo' AND a.seguridad='activo' AND s.status='activo' AND m.status='activo' AND s.descripcion=? AND a.descripcion=?".($this->link->inTransaction()?' LOCK IN SHARE MODE':''));
        if(!$q||!$q->execute([$this->usuarioId,$seccion,$accion]))throw new RuntimeException('No se pudo verificar el permiso solicitado.');
        return $q->fetchColumn()!==false;
    }
    public function exigir(string $seccion,string $accion):void
    {if(!$this->puede($seccion,$accion))throw new RuntimeException('No tienes permiso para realizar esta operación de seguridad.',403);}
}
