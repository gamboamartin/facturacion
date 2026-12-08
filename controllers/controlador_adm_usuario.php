<?php
/**
 * @author Martin Gamboa Vazquez
 * @version 1.0.0
 * @created 2022-05-14
 * @final En proceso
 *
 */
namespace gamboamartin\facturacion\controllers;
use stdClass;
use gamboamartin\errores\errores;
use gamboamartin\facturacion\models\adm_usuario;

class controlador_adm_usuario extends \gamboamartin\acl\controllers\controlador_adm_usuario
{
    public array $seguridad_usuario = [];
    public array $seguridad_lista = [];
    public function __construct(\PDO $link, \gamboamartin\template_1\html $html = new \gamboamartin\template_1\html(),
                                stdClass $paths_conf = new stdClass())
    {
        $moderna = \gamboamartin\facturacion\models\_seguridad_experiencia::habilitada();
        $reservados=[];
        if ($moderna) {
            \gamboamartin\facturacion\models\_seguridad_usuario_formulario::limpiar_sesion();
            foreach (['password','csrf','seguridad_formulario'] as $key) {
                if (array_key_exists($key,$_POST)) { $reservados[$key]=$_POST[$key];unset($_POST[$key]); }
            }
        }
        try { parent::__construct(link: $link, html: $html, paths_conf: $paths_conf); }
        finally {
            if ($moderna) { $_POST=array_replace($_POST,$reservados);\gamboamartin\facturacion\models\_seguridad_usuario_formulario::limpiar_sesion(); }
        }
        if (!errores::$error) {
            $campos_view = $this->modelo->campos_view;
            $this->modelo = new adm_usuario(link: $link);
            $this->modelo->campos_view = $campos_view;
        }
    }


    public function lista(bool $header, bool $ws = false): array
    {
        $resultado = parent::lista($header, $ws);
        if (\gamboamartin\errores\errores::$error || !\gamboamartin\facturacion\models\_seguridad_experiencia::habilitada()) {
            return $resultado;
        }
        $acceso = new \gamboamartin\facturacion\models\_seguridad_experiencia($this->link);
        $acceso->exigir('adm_usuario', 'lista');
        $urls = [];
        foreach (['usuarios' => ['adm_usuario', 'lista'], 'grupos' => ['adm_grupo', 'lista'],
                  'nuevo_usuario' => ['adm_usuario', 'alta'], 'nuevo_grupo' => ['adm_grupo', 'alta']] as $key => [$seccion, $accion]) {
            $urls[$key] = $acceso->puede($seccion, $accion) ? $this->url_seguridad($seccion, $accion) : '';
        }
        $this->seguridad_lista = ['activo' => true, 'tipo' => 'usuarios', 'urls' => $urls];
        return $resultado;
    }
    public function alta(bool $header, bool $ws = false): array|string
    {
        $resultado=parent::alta($header,$ws);
        if (!errores::$error && \gamboamartin\facturacion\models\_seguridad_experiencia::habilitada()) {
            $this->preparar_usuario('alta');
        }
        return $resultado;
    }

    private function url_seguridad(string $seccion,string $accion,?int $id=null,array $extra=[]):string
    {
        $q=$this->link->prepare('SELECT adm_menu_id FROM adm_seccion WHERE descripcion=? AND status=\'activo\'');$q->execute([$seccion]);$menu=(int)$q->fetchColumn();
        if($menu<1)return '';
        return 'index.php?'.http_build_query(['seccion'=>$seccion,'accion'=>$accion,'adm_menu_id'=>$menu,'session_id'=>(string)$this->session_id]+($id?['registro_id'=>$id]:[])+$extra,'','&',PHP_QUERY_RFC3986);
    }
    private function preparar_usuario(string $modo):void
    {
        $acceso=new \gamboamartin\facturacion\models\_seguridad_experiencia($this->link);$acceso->exigir('adm_usuario',$modo);
        $data=\gamboamartin\facturacion\models\_seguridad_usuario_formulario::campos($this->inputs,$modo);$data['usuario']['id']=$modo==='modifica'?(int)$this->registro_id:0;
        $flash=$_SESSION['seguridad_usuario_captura']??null;
        if(is_array($flash)&&($flash['modo']??'')===$modo&&(int)($flash['id']??0)===$data['usuario']['id']&&(int)($flash['expira']??0)>=time())$data['usuario']=array_replace($data['usuario'],\gamboamartin\facturacion\models\_seguridad_usuario_formulario::sin_secretos($flash['datos']??[]));
        unset($_SESSION['seguridad_usuario_captura']);
        $selected=(int)($data['usuario']['adm_grupo_id']??0);
        if($modo==='alta'&&!$flash&&isset($_GET['grupo_id'])&&is_string($_GET['grupo_id'])&&preg_match('/^[1-9][0-9]*$/D',$_GET['grupo_id']))$selected=(int)$_GET['grupo_id'];
        $grupos=\gamboamartin\facturacion\models\_seguridad_usuario_formulario::grupos($this->link,$modo==='modifica'?$selected:0);
        $ids=array_column($grupos,'id');$data['usuario']['adm_grupo_id']=in_array($selected,$ids,true)?(string)$selected:'';$data['usuario']['password']='';
        $urlUsuarios=$acceso->puede('adm_usuario','lista')?$this->url_seguridad('adm_usuario','lista'):'';
        $urlGrupos=$acceso->puede('adm_grupo','lista')?$this->url_seguridad('adm_grupo','lista'):'';
        $this->seguridad_usuario=['habilitado'=>true,'modo'=>$modo,'usuario'=>$data['usuario'],'campos'=>$data['campos'],'grupos'=>$grupos,
            'csrf'=>\gamboamartin\facturacion\models\_seguridad_usuario_formulario::csrf(),
            'urls'=>['guardar'=>$this->url_seguridad('adm_usuario',$modo==='alta'?'alta_bd':'modifica_bd',$modo==='modifica'?(int)$this->registro_id:null),
                'volver'=>$urlUsuarios,'usuarios'=>$urlUsuarios,'grupos'=>$urlGrupos,'permisos_base'=>$acceso->puede('adm_grupo','asigna_permiso')?$this->url_seguridad('adm_grupo','asigna_permiso'):''],
            'error'=>is_string($_SESSION['seguridad_usuario_error']??null)?$_SESSION['seguridad_usuario_error']:'',
            'exito'=>is_string($_SESSION['seguridad_usuario_exito']??null)?$_SESSION['seguridad_usuario_exito']:''];
        unset($_SESSION['seguridad_usuario_error'],$_SESSION['seguridad_usuario_exito']);
    }
    public function alta_bd(bool $header,bool $ws=false):array|stdClass
    {
        if(!\gamboamartin\facturacion\models\_seguridad_experiencia::habilitada())return parent::alta_bd($header,$ws);
        return $this->guardar_usuario_seguro('alta',$header,$ws);
    }
    public function modifica_bd(bool $header,bool $ws):array|stdClass
    {
        if(!\gamboamartin\facturacion\models\_seguridad_experiencia::habilitada())return parent::modifica_bd($header,$ws);
        return $this->guardar_usuario_seguro('modifica',$header,$ws);
    }
    private function guardar_usuario_seguro(string $modo,bool $header,bool $ws):array|stdClass
    {
        $post=$_POST;$transaccion=false;$confirmando=false;$destino='';$acceso=new \gamboamartin\facturacion\models\_seguridad_experiencia($this->link);$id=$modo==='modifica'?(int)$this->registro_id:0;
        try {
            $acceso->exigir('adm_usuario',$modo==='alta'?'alta_bd':'modifica_bd');
            if($this->link->inTransaction())throw new \RuntimeException('La operación necesita una transacción propia.');
            if(!$this->link->beginTransaction())throw new \RuntimeException('No se pudo iniciar la operación.');
            $transaccion=true;
            // El controlador nativo detecta esta transacción y no confirma antes de terminar.
            $_POST=\gamboamartin\facturacion\models\_seguridad_usuario_formulario::validar_post($post,$_SERVER['REQUEST_METHOD']??'GET');
            \gamboamartin\facturacion\models\_seguridad_usuario_formulario::validar_grupo($this->link,(int)$_POST['adm_grupo_id'],$id);
            $accionRetorno=$acceso->puede('adm_usuario','modifica')?'modifica':($acceso->puede('adm_usuario','lista')?'lista':$modo);
            $destino=$this->url_seguridad('adm_usuario',$accionRetorno,$accionRetorno==='modifica'&&$id>0?$id:null);
            if($destino==='')throw new \RuntimeException('No está disponible la navegación de usuarios. Contacta al administrador.');
            $resultado=$modo==='alta'?parent::alta_bd(false,false):parent::modifica_bd(false,false);
            if(errores::$error)throw new \RuntimeException('No se pudo guardar el usuario. Revisa los campos y que el nombre de acceso no esté ocupado.',422);
            if($modo==='alta')$id=(int)(is_object($resultado)?($resultado->registro_id??0):($resultado['registro_id']??0));
            if($modo==='alta'&&$id<1)throw new \RuntimeException('No se pudo verificar el identificador del usuario.');
            if($accionRetorno==='modifica')$destino.=(str_contains($destino,'registro_id=')?'':'&registro_id='.$id);
            $confirmando=true;
            if(!$this->link->commit())throw new \RuntimeException('No se pudo confirmar la operación.');
            $transaccion=false;
            $seguro=['ok'=>true,'usuario_id'=>$id,'mensaje'=>$modo==='alta'?'Usuario creado. Ya puedes revisar su perfil de acceso.':'Cambios del usuario guardados.'];
            $_SESSION['seguridad_usuario_exito']=$seguro['mensaje'];unset($_SESSION['seguridad_usuario_captura'],$_SESSION['seguridad_usuario_error']);
        } catch (\Throwable $e) {
            $incierto=$confirmando&&!$this->link->inTransaction();
            if($transaccion&&$this->link->inTransaction())$this->link->rollBack();
            $code=in_array($e->getCode(),[403,405,409,422],true)?$e->getCode():500;http_response_code($code);
            $mensaje=$e instanceof \PDOException||$code===500?'No se pudo guardar el usuario. Vuelve a intentarlo.':$e->getMessage();
            if($incierto)$mensaje='No se pudo verificar la confirmación. Consulta la lista de usuarios antes de repetir esta operación.';
            $seguro=['ok'=>false,'mensaje'=>$mensaje];
            $_SESSION['seguridad_usuario_error']=$mensaje.' Vuelve a escribir la contraseña para continuar.';
            if(!$incierto&&$code!==403&&$code!==405)$_SESSION['seguridad_usuario_captura']=['modo'=>$modo,'id'=>$id,'expira'=>time()+600,'datos'=>\gamboamartin\facturacion\models\_seguridad_usuario_formulario::sin_secretos($post)];
        } finally {
            unset($_POST['password']);\gamboamartin\facturacion\models\_seguridad_usuario_formulario::limpiar_sesion();
            if(isset($this->registro_en_proceso)&&is_array($this->registro_en_proceso))$this->registro_en_proceso=\gamboamartin\facturacion\models\_seguridad_usuario_formulario::sin_secretos($this->registro_en_proceso);
        }
        if($ws){header('Content-Type: application/json; charset=utf-8');echo json_encode($seguro);exit;}
        if($header){
            // La navegación del éxito se preparó antes del commit: ninguna consulta posterior
            // puede presentar una creación confirmada como un intento fallido.
            if(!$seguro['ok'])$destino='index.php?'.http_build_query(['seccion'=>'adm_usuario','accion'=>$modo,'adm_menu_id'=>(int)($_GET['adm_menu_id']??1),'session_id'=>(string)$this->session_id]+($modo==='modifica'?['registro_id'=>$id]:[]),'','&',PHP_QUERY_RFC3986);
            header('Location: '.$destino,true,303);exit;
        }
        return $seguro;
    }

    protected function campos_view(): array
    {
        $campos = parent::campos_view();
        if ($this->accion === 'modifica') {
            // El hash almacenado nunca debe enviarse al navegador.
            unset($campos['password']);
        }
        return $campos;
    }

    public function modifica(bool $header, bool $ws = false): array|stdClass
    {
        $resultado = parent::modifica(header: $header, ws: $ws);
        if (errores::$error) {
            return $resultado;
        }
        $password = $this->html_base->password(disabled: false, id_css: 'password', name: 'password',
            place_holder: 'Dejar vacío para conservar la contraseña actual', required: false, value: '');
        $label = $this->html_base->div_label(html: $password, label: 'Nueva contraseña (opcional)');
        $this->inputs->password = $this->html_base->div_group(cols: 6, html: $label);
        $this->forms_inputs_modifica .= $this->inputs->password;
        if (\gamboamartin\facturacion\models\_seguridad_experiencia::habilitada()) { $this->preparar_usuario('modifica'); }
        return $resultado;
    }

    public function modifica_telefono(bool $header, bool $ws = false): array|stdClass
    {
        $rs = $this->base_modifica_custom();
        if (errores::$error) {
            return $this->retorno_error(
                mensaje: 'Error al procesar usuario',
                data: $rs,
                header: $header,
                ws: $ws
            );
        }

        $telefono = $this->registro['adm_usuario_telefono'] ?? '';

        $registro_stdClass = new stdClass();
        $registro_stdClass->telefono = $telefono;

        $this->inputs = new stdClass();

        $input_telefono = $this->html->input_text_required(
            cols: 6,
            disabled: false,
            name: 'telefono',
            place_holder: 'Telefono',
            row_upd: $registro_stdClass,
            value_vacio: '',
            title: 'Telefono'
        );

        if (errores::$error) {
            return $this->retorno_error(
                mensaje: 'Error al generar input telefono',
                data: $input_telefono,
                header: $header,
                ws: $ws
            );
        }

        $this->inputs->telefono = $input_telefono;

        return [];
    }

    private function base_modifica_custom()
    {
        $adm_usuario_id = $this->registro_id;

        $adm_usuario_modelo = new adm_usuario($this->link);
        $adm_usuario_modelo->registro_id = $adm_usuario_id;

        $data = $adm_usuario_modelo->obten_data();
        if (errores::$error) {
            return $this->errores->error(
                mensaje: 'Error al obtener info de adm_usuario',
                data: $data
            );
        }

        $this->registro = $data;

        return $data;
    }

        public function modifica_telefono_bd(bool $header, bool $ws = false)
        {
            $adm_usuario_id = (int)($_POST['adm_usuario_id'] ?? 0);
            $telefono = (string)($_POST['telefono'] ?? '');
            $codigo_pais = (string)($_POST['codigo_pais'] ?? '');

            if ($adm_usuario_id <= 0) {
                return $this->retorno_error(
                    mensaje: 'Error adm_usuario_id es requerido',
                    data: $_POST,
                    header: $header,
                    ws: $ws
                );
            }

            if ($telefono === '') {
                return $this->retorno_error(
                    mensaje: 'Error telefono es requerido',
                    data: $_POST,
                    header: $header,
                    ws: $ws
                );
            }

            if ($codigo_pais === '') {
                return $this->retorno_error(
                    mensaje: 'Error codigo_pais es requerido',
                    data: $_POST,
                    header: $header,
                    ws: $ws
                );
            }

            $modelo_usuario = new adm_usuario(link: $this->link);

            $rs = $modelo_usuario->modifica_telefono(
                adm_usuario_id: $adm_usuario_id,
                telefono: $telefono,
                codigo_pais: $codigo_pais
            );

            if (errores::$error) {
                return $this->retorno_error(
                    mensaje: 'Error al modificar telefono de usuario',
                    data: $rs,
                    header: $header,
                    ws: $ws
                );
            }

            $_SESSION['exito'][]['mensaje'] = 'Teléfono modificado correctamente';

            $link = "index.php?seccion=adm_usuario&accion=modifica";
            $link .= "&registro_id=" . $adm_usuario_id;

            if (isset($_GET['adm_menu_id'])) {
                $link .= "&adm_menu_id=" . $_GET['adm_menu_id'];
            }

            if (isset($_GET['session_id'])) {
                $link .= "&session_id=" . $_GET['session_id'];
            }

            header("Location: " . $link);
            exit;
        }

        public function valida_telefono(bool $header, bool $ws = false)
        {
            $registro_id = $this->registro_id;

            $modelo_usuario = new adm_usuario(link: $this->link);

            $rs = $modelo_usuario->valida_telefono(registro_id: $registro_id);
            if (errores::$error) {
                return $this->retorno_error(
                    mensaje: 'Error al validar telefono',
                    data: $rs,
                    header: $header,
                    ws: $ws
                );
            }

            $r_n8n = $this->envia_validacion_telefono_n8n(data: $rs);
            if ($r_n8n['error']) {

                return $this->retorno_error(
                    mensaje: 'Error al enviar link de validacion a n8n',
                    data: $r_n8n,
                    header: $header,
                    ws: $ws
                );
            }

            $_SESSION['exito'][]['mensaje'] = 'Link de validacion enviado exitosamente';

            $link = "index.php?seccion=adm_usuario&accion=lista";

            if (isset($_GET['adm_menu_id'])) {
                $link .= "&adm_menu_id=" . $_GET['adm_menu_id'];
            }

            if (isset($_GET['session_id'])) {
                $link .= "&session_id=" . $_GET['session_id'];
            }

            header("Location: " . $link);
            exit;
        }

        private function envia_validacion_telefono_n8n(array $data): array
        {
            $n8n = new _n8n_request();

            $rs = $n8n->request_validacion_telefono_adm_usuario(
                adm_usuario_id: (int)($data['adm_usuario_id'] ?? 0),
                nombre: (string)($data['nombre'] ?? ''),
                url_validacion: (string)($data['url_validacion'] ?? ($data['url'] ?? '')),
                codigo_pais: (string)($data['codigo_pais'] ?? '52'),
                telefono: (string)($data['telefono'] ?? ''),
                telefono_original: (string)($data['telefono_original'] ?? ''),
                estatus_telefono: (string)($data['estatus_telefono'] ?? ''),
                adm_grupo_id: (int)($data['adm_grupo_id'] ?? 0),
                grupo_descripcion: (string)($data['grupo_descripcion'] ?? ''),
                grupo_codigo: (string)($data['grupo_codigo'] ?? ''),
                grupo_alias: (string)($data['grupo_alias'] ?? '')
            );

            if (errores::$error) {
                return [
                    'error' => true,
                    'mensaje' => 'Error al enviar link de validacion a n8n',
                    'data' => $rs
                ];
            }

            $http_code = (int)($rs['status'] ?? 0);
            $curl_error = (string)($rs['error'] ?? '');
            $response = $rs['response'] ?? '';

            if ($curl_error !== '') {
                return [
                    'error' => true,
                    'mensaje' => 'Error CURL al conectar con n8n',
                    'data' => $curl_error
                ];
            }

            if ($http_code < 200 || $http_code >= 300) {
                return [
                    'error' => true,
                    'mensaje' => 'n8n respondio con error',
                    'http_code' => $http_code,
                    'response' => $response
                ];
            }

            return [
                'error' => false,
                'http_code' => $http_code,
                'response' => $response
            ];
        }

        private function retorna_json_admin_telefono(array $data): void
        {
            header('Content-Type: application/json; charset=utf-8');

            echo json_encode(
                $data,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            );

            exit;
        }
}