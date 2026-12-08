<?php
declare(strict_types=1);
namespace gamboamartin\facturacion\models;
use DOMDocument;
use DOMXPath;
use InvalidArgumentException;
use PDO;
use RuntimeException;

/** Datos de presentación y límite HTTP del formulario; no cambia el modelo de autenticación. */
final class _seguridad_usuario_formulario
{
    public const CAMPOS=['user','nombre','ap','am','email','telefono','adm_grupo_id','password'];
    public static function csrf():string
    {
        $token=$_SESSION['seguridad_administracion_csrf']??null;
        if(!is_string($token)||!preg_match('/^[a-f0-9]{64}$/D',$token))$_SESSION['seguridad_administracion_csrf']=bin2hex(random_bytes(32));
        return $_SESSION['seguridad_administracion_csrf'];
    }
    public static function sin_secretos(array $datos):array
    {
        $out=[];
        foreach(self::CAMPOS as$campo){
            if($campo==='password')continue;
            $v=$datos[$campo]??'';
            if(is_string($v)&&mb_check_encoding($v,'UTF-8'))$out[$campo]=mb_substr($v,0,255);
        }
        return $out;
    }
    public static function limpiar_sesion():void
    {
        if(isset($_SESSION['registro_en_proceso']['adm_usuario'])&&is_array($_SESSION['registro_en_proceso']['adm_usuario'])){
            $_SESSION['registro_en_proceso']['adm_usuario']=self::sin_secretos($_SESSION['registro_en_proceso']['adm_usuario']);
        }
    }
    public static function validar_post(array $post,string $metodo):array
    {
        if($metodo!=='POST')throw new RuntimeException('Usa el formulario para guardar el usuario.',405);
        $token=$post['csrf']??null;$actual=$_SESSION['seguridad_administracion_csrf']??null;
        if(!is_string($token)||!is_string($actual)||strlen($actual)!==64||!hash_equals($actual,$token))throw new RuntimeException('Tu sesión cambió. Recarga la página y vuelve a intentar.',403);
        if(($post['seguridad_formulario']??null)!=='1')throw new InvalidArgumentException('El formulario no llegó completo. Recarga la página.',422);
        $out=[];
        foreach(self::CAMPOS as$campo){
            if(!array_key_exists($campo,$post))throw new InvalidArgumentException('Faltan campos del formulario. Recarga la página.',422);
            if(!is_string($post[$campo])||!mb_check_encoding($post[$campo],'UTF-8'))throw new InvalidArgumentException('Revisa el formato de los datos del usuario.',422);
            // No recortar ni transformar la contraseña: se conserva el contrato vigente.
            $out[$campo]=$post[$campo];
        }
        if(!preg_match('/^[1-9][0-9]*$/D',$out['adm_grupo_id'])||filter_var($out['adm_grupo_id'],FILTER_VALIDATE_INT)===false)throw new InvalidArgumentException('Selecciona un perfil válido.',422);
        return $out;
    }
    public static function campos(object $inputs,string $modo):array
    {
        $html='';foreach(self::CAMPOS as$campo)if(isset($inputs->$campo)&&is_string($inputs->$campo))$html.=$inputs->$campo;
        $doc=new DOMDocument();$old=libxml_use_internal_errors(true);
        try{$doc->loadHTML('<meta charset="utf-8">'.$html,LIBXML_NONET);}finally{libxml_clear_errors();libxml_use_internal_errors($old);}
        $xp=new DOMXPath($doc);$attrs=[];$values=[];
        foreach(self::CAMPOS as$campo){
            $node=$xp->query('//*[@name="'.$campo.'"]')->item(0);$a=['required'=>$node?->hasAttribute('required')??false,'type'=>$node?->getAttribute('type')?:($campo==='password'?'password':'text')];
            if($node)foreach(['maxlength','minlength','pattern','inputmode','autocomplete','min','max','step']as$key)if($node->hasAttribute($key))$a[$key]=$node->getAttribute($key);
            if($campo==='password'){$a['required']=$modo==='alta';$value='';}
            elseif($node&&strtolower($node->nodeName)==='select'){$selected=$xp->query('.//option[@selected]',$node)->item(0);$value=$selected?->getAttribute('value')??'';}
            else{$value=$node?->getAttribute('value')??'';}
            $attrs[$campo]=$a;$values[$campo]=$value;
        }
        return ['campos'=>$attrs,'usuario'=>$values];
    }
    public static function grupos(PDO $pdo,int $seleccionado=0):array
    {
        $sql="SELECT g.id,g.descripcion nombre,g.status,COALESCE(u.total,0) usuarios_count,COALESCE(p.total,0) permisos_count
          FROM adm_grupo g LEFT JOIN(SELECT adm_grupo_id,COUNT(*)total FROM adm_usuario GROUP BY adm_grupo_id)u ON u.adm_grupo_id=g.id
          LEFT JOIN(SELECT ag.adm_grupo_id,COUNT(DISTINCT ag.adm_accion_id)total FROM adm_accion_grupo ag
            JOIN adm_accion a ON a.id=ag.adm_accion_id JOIN adm_seccion s ON s.id=a.adm_seccion_id JOIN adm_menu m ON m.id=s.adm_menu_id
            WHERE ag.status='activo' AND a.status='activo' AND a.seguridad='activo' AND s.status='activo' AND m.status='activo' GROUP BY ag.adm_grupo_id)p ON p.adm_grupo_id=g.id
          WHERE g.status='activo' OR g.id=? ORDER BY g.descripcion,g.id";
        $q=$pdo->prepare($sql);if(!$q||!$q->execute([$seleccionado]))throw new RuntimeException('No se pudieron consultar los perfiles.');$out=[];
        foreach($q->fetchAll(PDO::FETCH_ASSOC)as$r)$out[]=['id'=>(int)$r['id'],'nombre'=>$r['nombre'],'status'=>$r['status'],'usuarios_count'=>(int)$r['usuarios_count'],'permisos_count'=>(int)$r['permisos_count']];return $out;
    }
    public static function validar_grupo(PDO $pdo,int $grupo,int $usuarioActual=0):void
    {
        $q=$pdo->prepare('SELECT status FROM adm_grupo WHERE id=?'.($pdo->inTransaction()?' LOCK IN SHARE MODE':''));
        if(!$q||!$q->execute([$grupo]))throw new RuntimeException('No se pudo verificar el perfil del usuario.');
        $status=$q->fetchColumn();
        if($status==='activo')return;
        if($status!==false&&$usuarioActual>0){$q=$pdo->prepare('SELECT adm_grupo_id FROM adm_usuario WHERE id=?'.($pdo->inTransaction()?' LOCK IN SHARE MODE':''));if(!$q||!$q->execute([$usuarioActual]))throw new RuntimeException('No se pudo verificar el perfil actual.');if((int)$q->fetchColumn()===$grupo)return;}
        throw new InvalidArgumentException('Selecciona un perfil activo para el usuario.',422);
    }
}
