<?php
declare(strict_types=1);
namespace gamboamartin\facturacion\models;

use Closure;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

/** Administración de concesiones por delta. No modifica acciones, perfiles ni contraseñas. */
final class _seguridad_permisos
{
    public const MAX_CAMBIOS=20000;
    private readonly _seguridad_experiencia $acceso;
    private const PROPIOS_CRITICOS=['adm_grupo.asigna_permiso','adm_grupo.lista','adm_usuario.lista','adm_usuario.alta','adm_usuario.alta_bd','adm_accion_grupo.lista','adm_accion_grupo.alta_bd','adm_accion_grupo.elimina_bd'];
    public function __construct(private readonly PDO $link,int $usuarioId=0,private readonly ?Closure $auditar=null)
    { $this->acceso=new _seguridad_experiencia($link,$usuarioId); }

    private function sql(string $sql,array $datos=[]):\PDOStatement
    { $q=$this->link->prepare($sql);if(!$q||!$q->execute($datos))throw new RuntimeException('No se pudo completar la operación de permisos.');return $q; }
    public static function id(mixed $v):int
    { if((!is_int($v)&&!is_string($v))||!preg_match('/^[1-9][0-9]*$/D',(string)$v)||filter_var($v,FILTER_VALIDATE_INT)===false)throw new InvalidArgumentException('El identificador no es válido.',422);return (int)$v; }
    public static function cambios(mixed $cambios):array
    {
        if(!is_array($cambios)||!array_is_list($cambios)||count($cambios)>self::MAX_CAMBIOS)throw new InvalidArgumentException('La selección de permisos no es válida.',422);
        $out=[];
        foreach($cambios as$c){
            if(!is_array($c)||count($c)!==2||array_diff(['accion_id','habilitar'],array_keys($c))||!is_bool($c['habilitar']))throw new InvalidArgumentException('Cada cambio debe indicar una acción y si se habilita.',422);
            $id=self::id($c['accion_id']);if(isset($out[$id]))throw new InvalidArgumentException('Una acción no puede repetirse en el envío.',422);$out[$id]=['accion_id'=>$id,'habilitar'=>$c['habilitar']];
        }
        ksort($out,SORT_NUMERIC);return array_values($out);
    }
    private function estado(int $grupoId,bool $lock):array
    {
        $grupo=$this->sql('SELECT id,codigo,descripcion,status,root,usuario_update_id,fecha_update FROM adm_grupo WHERE id=?'.($lock?' FOR UPDATE':''),[$grupoId])->fetch(PDO::FETCH_ASSOC);
        if(!$grupo)throw new RuntimeException('El perfil seleccionado no existe.',404);
        if(!in_array($grupo['status'],['activo','inactivo'],true))throw new RuntimeException('El perfil tiene una configuración no compatible.');
        $catalogo=$this->sql('SELECT a.id,a.descripcion AS accion,a.etiqueta_label,a.titulo,a.status,a.seguridad,s.id AS seccion_id,s.descripcion AS seccion,s.etiqueta_label AS seccion_nombre,s.status AS seccion_status,m.id AS menu_id,m.descripcion AS menu,m.status AS menu_status FROM adm_accion a JOIN adm_seccion s ON s.id=a.adm_seccion_id JOIN adm_menu m ON m.id=s.adm_menu_id ORDER BY a.id'.($lock?' LOCK IN SHARE MODE':''))->fetchAll(PDO::FETCH_ASSOC);
        $concesiones=$this->sql('SELECT * FROM adm_accion_grupo WHERE adm_grupo_id=? ORDER BY id'.($lock?' FOR UPDATE':''),[$grupoId])->fetchAll(PDO::FETCH_ASSOC);
        $usuarios=$this->sql('SELECT id,status FROM adm_usuario WHERE adm_grupo_id=? ORDER BY id'.($lock?' LOCK IN SHARE MODE':''),[$grupoId])->fetchAll(PDO::FETCH_ASSOC);
        $huella=hash('sha256',json_encode([$grupo,$catalogo,$concesiones,$usuarios],JSON_THROW_ON_ERROR));
        return compact('grupo','catalogo','concesiones','usuarios','huella');
    }
    private static function etiqueta(array $accion):string
    {
        $nombres=['lista'=>'Consultar listado','get_data'=>'Cargar datos del listado','alta'=>'Nuevo registro','alta_bd'=>'Guardar registro nuevo','modifica'=>'Editar registro','modifica_bd'=>'Guardar cambios','elimina_bd'=>'Eliminar registro o retirar permiso','asigna_permiso'=>'Administrar permisos del perfil','asigna_permiso_seccion'=>'Asignar permisos de una sección','asigna_permiso_seccion_bd'=>'Guardar permisos de la sección'];
        if(isset($nombres[$accion['accion']]))return $nombres[$accion['accion']];
        foreach(['etiqueta_label','titulo']as$campo)if(is_string($accion[$campo]??null)&&trim($accion[$campo])!==''&&$accion[$campo]!==$accion['accion'])return trim($accion[$campo]);
        return ucfirst(str_replace('_',' ',$accion['accion']));
    }
    private function dto(array $estado,array $actor):array
    {
        $conceder=$this->acceso->puede('adm_accion_grupo','alta_bd');$retirar=$this->acceso->puede('adm_accion_grupo','elimina_bd');$propio=(int)$estado['grupo']['id']===$actor['grupo_id'];$porAccion=[];
        foreach($estado['concesiones']as$r)$porAccion[(int)$r['adm_accion_id']][]=$r;
        $acciones=[];
        foreach($estado['catalogo']as$a){
            $filas=$porAccion[(int)$a['id']]??[];$activa=(bool)array_filter($filas,static fn($r)=>$r['status']==='activo');$critica=in_array($a['seccion'].'.'.$a['accion'],self::PROPIOS_CRITICOS,true);$motivo='';
            if(count($filas)>1)$motivo='Hay concesiones duplicadas; solicita revisión administrativa.';
            elseif($a['status']!=='activo'||$a['seccion_status']!=='activo'||$a['menu_status']!=='activo')$motivo='La acción, sección o módulo está inactivo.';
            elseif($a['seguridad']!=='activo')$motivo='Esta acción no se administra mediante concesiones de perfil.';
            elseif($propio&&$critica&&$activa)$motivo='Conserva el acceso de administración de tu propio perfil.';
            elseif($activa&&!$retirar)$motivo='Tu perfil no puede retirar permisos.';
            elseif(!$activa&&!$conceder)$motivo='Tu perfil no puede conceder permisos.';
            $acciones[]=['id'=>(int)$a['id'],'menu_id'=>(int)$a['menu_id'],'menu'=>$a['menu'],'seccion_id'=>(int)$a['seccion_id'],'seccion'=>$a['seccion'],'seccion_nombre'=>$a['seccion_nombre']?:$a['seccion'],'accion'=>$a['accion'],'etiqueta'=>self::etiqueta($a),'concedida'=>$activa,'editable'=>$motivo==='','critica'=>$critica,'motivo_bloqueo'=>$motivo];
        }
        return ['activo'=>true,'tipo'=>'permisos','grupo'=>['id'=>(int)$estado['grupo']['id'],'codigo'=>$estado['grupo']['codigo'],'nombre'=>$estado['grupo']['descripcion'],'status'=>$estado['grupo']['status'],'usuarios_count'=>count($estado['usuarios']),'es_propio'=>$propio],
            'huella'=>$estado['huella'],'acciones'=>$acciones,'permisos'=>['conceder'=>$conceder,'retirar'=>$retirar],'puede_guardar'=>$conceder||$retirar];
    }
    public function cargar(int $grupoId):array
    {
        self::id($grupoId);$this->acceso->exigir('adm_grupo','asigna_permiso');$actor=$this->acceso->actor();return $this->dto($this->estado($grupoId,false),$actor);
    }
    public function guardar(int $grupoId,string $huella,mixed $cambios):array
    {
        self::id($grupoId);$cambios=self::cambios($cambios);
        if(!preg_match('/^[a-f0-9]{64}$/D',$huella))throw new InvalidArgumentException('La revisión de permisos no es válida. Recarga la pantalla.',422);
        if($this->link->inTransaction())throw new RuntimeException('La operación necesita una transacción propia.');
        $this->acceso->exigir('adm_grupo','asigna_permiso');if(!$this->link->beginTransaction())throw new RuntimeException('No se pudo iniciar una operación segura de permisos.');$diario=null;$preparado=false;$confirmado=false;
        try{
            $estado=$this->estado($grupoId,true);$actor=$this->acceso->actor(true);$this->acceso->exigir('adm_grupo','asigna_permiso');
            if(!hash_equals($estado['huella'],$huella))throw new RuntimeException('El perfil, sus integrantes o permisos cambiaron. Recarga y revisa nuevamente antes de guardar.',409);
            $dto=$this->dto($estado,$actor);$indice=[];foreach($dto['acciones']as$a)$indice[$a['id']]=$a;$registros=[];foreach($estado['concesiones']as$r)$registros[(int)$r['adm_accion_id']][]=$r;
            $delta=[];
            foreach($cambios as$c){
                $a=$indice[$c['accion_id']]??null;if(!$a)throw new InvalidArgumentException('Una acción de la selección ya no existe.',422);
                if($a['concedida']===$c['habilitar'])continue;
                if(!$a['editable'])throw new RuntimeException($a['motivo_bloqueo'],403);
                $fila=$registros[$a['id']][0]??null;
                $antes=$fila?array_intersect_key($fila,array_flip(['id','adm_accion_id','adm_grupo_id','status','usuario_update_id','fecha_update'])):null;
                $delta[]=['accion_id'=>$a['id'],'seccion'=>$a['seccion'],'accion'=>$a['accion'],'antes'=>$antes,'habilitar'=>$c['habilitar']];
            }
            if(!$delta){$this->link->rollBack();return ['cambios_guardados'=>0,'operacion'=>null,'auditoria_pendiente'=>false];}
            if(!$this->auditar)throw new RuntimeException('No está disponible la auditoría privada. Contacta al administrador.');
            $updates=['activo'=>[],'inactivo'=>[]];$nuevos=[];
            foreach($delta as$d){if($d['antes'])$updates[$d['habilitar']?'activo':'inactivo'][]=(int)$d['antes']['id'];elseif($d['habilitar'])$nuevos[]=$d['accion_id'];}
            foreach($updates as$status=>$ids)foreach(array_chunk($ids,500)as$chunk){$this->sql('UPDATE adm_accion_grupo SET status=?,usuario_update_id=? WHERE adm_grupo_id=? AND id IN ('.implode(',',array_fill(0,count($chunk),'?')).')',[$status,$actor['id'],$grupoId,...$chunk]);}
            foreach(array_chunk($nuevos,200)as$chunk){$values=[];$params=[];foreach($chunk as$id){$values[]="(?,?,'activo',?,?,?,?,'inactivo')";$codigo='seguridad.'.$grupoId.'.'.$id;array_push($params,$id,$grupoId,$actor['id'],$actor['id'],$codigo,$codigo);} $this->sql('INSERT INTO adm_accion_grupo(adm_accion_id,adm_grupo_id,status,usuario_alta_id,usuario_update_id,codigo,descripcion,predeterminado) VALUES '.implode(',',$values),$params);}
            $diario=['operacion'=>bin2hex(random_bytes(16)),'fecha_utc'=>gmdate('Y-m-d\TH:i:s\Z'),'usuario_id'=>$actor['id'],'grupo_id'=>$grupoId,'huella_anterior'=>$huella,'cambios'=>$delta];
            ($this->auditar)($diario+['estado'=>'PREPARADO']);$preparado=true;
            if(!$this->link->commit())throw new RuntimeException('No se pudo confirmar guardar los permisos. Recarga antes de repetir.',409);$confirmado=true;
        }catch(Throwable$e){
            $revertido=$this->link->inTransaction()&&$this->link->rollBack();
            if($preparado&&$revertido&&$diario)try{($this->auditar)($diario+['estado'=>'REVERTIDO']);}catch(Throwable){error_log('Seguridad: confirmar auditoría de reversa pendiente.');}
            throw $e;
        }
        $pendiente=false;
        if($confirmado&&$diario)try{($this->auditar)($diario+['estado'=>'APLICADO']);}catch(Throwable){$pendiente=true;error_log('Seguridad: auditoría privada preparada pendiente de confirmar.');}
        return ['cambios_guardados'=>count($diario['cambios']),'operacion'=>$diario['operacion'],'auditoria_pendiente'=>$pendiente];
    }
}
