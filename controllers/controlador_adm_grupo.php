<?php
namespace gamboamartin\facturacion\controllers;

use gamboamartin\facturacion\models\_seguridad_auditoria;
use gamboamartin\facturacion\models\_seguridad_experiencia;
use gamboamartin\facturacion\models\_seguridad_permisos;
use InvalidArgumentException;
use RuntimeException;
use stdClass;
use Throwable;

class controlador_adm_grupo extends \gamboamartin\acl\controllers\controlador_adm_grupo
{
    public array $seguridad_config=[];
    public array $seguridad_lista = [];
    public array $seguridad_usuarios_grupo=[];


    public function lista(bool $header, bool $ws = false): array
    {
        $resultado = parent::lista($header, $ws);
        if (\gamboamartin\errores\errores::$error || !\gamboamartin\facturacion\models\_seguridad_experiencia::habilitada()) {
            return $resultado;
        }
        $acceso = new \gamboamartin\facturacion\models\_seguridad_experiencia($this->link);
        $acceso->exigir('adm_grupo', 'lista');
        $urls = [];
        foreach (['usuarios' => ['adm_usuario', 'lista'], 'grupos' => ['adm_grupo', 'lista'],
                  'nuevo_usuario' => ['adm_usuario', 'alta'], 'nuevo_grupo' => ['adm_grupo', 'alta']] as $key => [$seccion, $accion]) {
            $urls[$key] = $acceso->puede($seccion, $accion) ? $this->seguridad_url($seccion, $accion) : '';
        }
        $this->seguridad_lista = ['activo' => true, 'tipo' => 'grupos', 'urls' => $urls];
        return $resultado;
    }
    private function seguridad_acceso():_seguridad_experiencia
    {return new _seguridad_experiencia($this->link);}
    private function seguridad_servicio():_seguridad_permisos
    {
        return new _seguridad_permisos($this->link,0,static function(array $registro):void{
            $config=new \config\generales();(new _seguridad_auditoria(_seguridad_auditoria::directorio($config)))->guardar($registro);
        });
    }
    private function seguridad_csrf():string
    {
        $token=$_SESSION['seguridad_administracion_csrf']??null;
        if(!is_string($token)||!preg_match('/^[a-f0-9]{64}$/D',$token)){$token=bin2hex(random_bytes(32));$_SESSION['seguridad_administracion_csrf']=$token;}
        return $token;
    }
    private function seguridad_url(string $seccion,string $accion,?int $id=null,array $extra=[]):string
    {
        $q=$this->link->prepare("SELECT adm_menu_id FROM adm_seccion WHERE descripcion=? AND status='activo'");if(!$q||!$q->execute([$seccion]))throw new RuntimeException('No se pudo preparar la navegación de seguridad.');
        $menu=(int)$q->fetchColumn();if($menu<1)return '';
        $sesion=$this->session_id??($_GET['session_id']??'');$query=['seccion'=>$seccion,'accion'=>$accion,'adm_menu_id'=>$menu];if(is_string($sesion)&&$sesion!=='')$query['session_id']=$sesion;if($id!==null)$query['registro_id']=$id;
        foreach(['grupo_id']as$campo)if(isset($extra[$campo]))$query[$campo]=_seguridad_permisos::id($extra[$campo]);
        return 'index.php?'.http_build_query($query,'','&',PHP_QUERY_RFC3986);
    }
    private function seguridad_error(Throwable $error):string
    {
        $conocido=($error instanceof InvalidArgumentException||$error instanceof RuntimeException)&&!$error instanceof \PDOException;
        $codigo=in_array($error->getCode(),[403,404,405,409,422],true)?$error->getCode():($conocido?422:500);http_response_code($codigo);
        return $conocido?$error->getMessage():'No se pudo completar la operación. Recarga y vuelve a intentarlo.';
    }
    public function asigna_permiso(bool $header=true,bool $ws=false):array|string
    {
        if(!_seguridad_experiencia::habilitada())return parent::asigna_permiso($header,$ws);
        $error='';$exito='';$id=0;$datos=null;
        try{
            $this->seguridad_acceso()->exigir('adm_grupo','asigna_permiso');$id=_seguridad_permisos::id($_GET['registro_id']??$this->registro_id??null);$metodo=$_SERVER['REQUEST_METHOD']??'GET';
            if($metodo==='POST'){
                $token=$_POST['csrf']??null;
                if(!is_string($token)||$token===''||!hash_equals($this->seguridad_csrf(),$token))throw new RuntimeException('Tu sesión cambió. Recarga la pantalla antes de guardar.',403);
                if(($_POST['seguridad_completo']??null)!=='1'||($_POST['confirmacion']??null)!=='1')throw new InvalidArgumentException('Revisa y confirma el resumen de cambios antes de guardar.',422);
                $json=$_POST['cambios_json']??null;$huella=$_POST['huella']??null;$cantidad=$_POST['cambios_cantidad']??null;
                if(!is_string($json)||strlen($json)>1048576||!is_string($huella)||(!is_string($cantidad)&&!is_int($cantidad))||!preg_match('/^(?:0|[1-9][0-9]{0,4})$/D',(string)$cantidad))throw new InvalidArgumentException('La selección de permisos no llegó completa. Recarga y vuelve a intentarlo.',422);
                try{$cambios=json_decode($json,true,64,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new InvalidArgumentException('La selección de permisos no es válida.',422);}
                $cambios=_seguridad_permisos::cambios($cambios);if(count($cambios)!==(int)$cantidad)throw new InvalidArgumentException('Faltan cambios en el envío. No se guardó la selección.',422);
                $r=$this->seguridad_servicio()->guardar($id,$huella,$cambios);$exito=$r['cambios_guardados']>0?$r['cambios_guardados'].' cambios guardados. Se aplican a los usuarios de este perfil.':'No había cambios pendientes.';
                if($r['auditoria_pendiente'])$exito.=' La confirmación del diario está pendiente de revisión administrativa.';
                if($header&&!$ws){$_SESSION['seguridad_administracion_exito']=$exito;header('Location: '.$this->seguridad_url('adm_grupo','asigna_permiso',$id),true,303);exit;}
            }elseif($metodo!=='GET')throw new RuntimeException('Usa el formulario para guardar los permisos.',405);
            $datos=$this->seguridad_servicio()->cargar($id);
        }catch(Throwable $e){$error=$this->seguridad_error($e);if($id>0)try{$datos=$this->seguridad_servicio()->cargar($id);}catch(Throwable){} }
        $this->seguridad_config=$datos??['activo'=>true,'tipo'=>'permisos','grupo'=>null,'acciones'=>[],'permisos'=>['conceder'=>false,'retirar'=>false],'puede_guardar'=>false,'huella'=>''];
        $this->seguridad_config['csrf']=$this->seguridad_csrf();$this->seguridad_config['urls']=['grupos'=>$this->seguridad_url('adm_grupo','lista'),'usuarios'=>$this->seguridad_url('adm_usuario','lista'),'guardar'=>$id>0?$this->seguridad_url('adm_grupo','asigna_permiso',$id):'','volver'=>$this->seguridad_url('adm_grupo','lista')];
        $flash=$_SESSION['seguridad_administracion_exito']??'';unset($_SESSION['seguridad_administracion_exito']);$this->seguridad_config['error']=$error;$this->seguridad_config['exito']=$exito!==''?$exito:(is_string($flash)?$flash:'');
        return $this->seguridad_config;
    }
    public function usuarios(bool $header=true,bool $ws=false,array $not_actions=[]):array|string
    {
        if(!_seguridad_experiencia::habilitada())return parent::usuarios($header,$ws,$not_actions);
        $this->seguridad_acceso()->exigir('adm_grupo','usuarios');$id=_seguridad_permisos::id($_GET['registro_id']??$this->registro_id??null);
        $resultado=parent::usuarios($header,$ws,$not_actions);if(\gamboamartin\errores\errores::$error)return $resultado;
        $q=$this->link->prepare('SELECT id,descripcion FROM adm_grupo WHERE id=?');if(!$q||!$q->execute([$id]))throw new RuntimeException('No se pudo consultar el perfil.');$grupo=$q->fetch(\PDO::FETCH_ASSOC);if(!$grupo)throw new RuntimeException('El perfil no existe.',404);
        $this->seguridad_usuarios_grupo=['activo'=>true,'grupo'=>['id'=>$id,'nombre'=>$grupo['descripcion']],'urls'=>['nuevo_usuario'=>$this->seguridad_acceso()->puede('adm_usuario','alta')?$this->seguridad_url('adm_usuario','alta',null,['grupo_id'=>$id]):'','grupos'=>$this->seguridad_url('adm_grupo','lista'),'permisos'=>$this->seguridad_acceso()->puede('adm_grupo','asigna_permiso')?$this->seguridad_url('adm_grupo','asigna_permiso',$id):''],'error'=>'','exito'=>''];
        return $resultado;
    }
}
