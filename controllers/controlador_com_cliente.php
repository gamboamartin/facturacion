<?php
/**
 * @author Martin Gamboa Vazquez
 * @version 1.0.0
 * @created 2022-05-14
 * @final En proceso
 *
 */
namespace gamboamartin\facturacion\controllers;

use config\generales;
use gamboamartin\errores\errores;
use gamboamartin\direccion_postal\models\dp_pais;
use gamboamartin\facturacion\models\com_agente;
use gamboamartin\facturacion\models\com_cliente;
use gamboamartin\facturacion\models\com_contacto;
use gamboamartin\facturacion\models\fc_layout_nom;
use gamboamartin\facturacion\models\fc_layout_periodo;
use gamboamartin\facturacion\models\datos_adicionales_com_cliente_artistik;
use gamboamartin\template\html;
use PDO;
use stdClass;

class controlador_com_cliente extends \gamboamartin\comercial\controllers\controlador_com_cliente {
    public string $link_asigna_contacto_bd = '';
    public string $link_modifica_telefono_contacto_bd = '';
    public string $link_modifica_porcentaje_comision_bd = '';
    public string $link_modifica_asesor_bd = '';
    public string $descripcion_cliente = '';

    public bool $modo_modifica_telefono = false;
    public int $com_contacto_id_modifica = 0;
    public string $codigo_pais_contacto = '52';
    public string $nombre_contacto_modifica = '';
    public string $foto_actual = '';

    public bool $aplica_relacion_agentes = false;

    public function __construct(
        PDO $link,
        html $html = new \gamboamartin\template_1\html(),
        stdClass $paths_conf = new stdClass()
    ) {
        parent::__construct(link: $link, html: $html, paths_conf: $paths_conf);

        $config_general = new generales();
        if (isset($config_general->aplica_relacion_agentes)) {
            $this->aplica_relacion_agentes = $config_general->aplica_relacion_agentes;
        }

        $this->modelo = new com_cliente(link: $this->link);

        /*
        * Este link se deja EXACTAMENTE con la lógica actual.
        * Sirve para dar de alta contactos desde la vista asigna_contacto.
        */
        $link_asigna_contacto_bd = $this->obj_link->link_alta_bd(
            link: $this->link,
            seccion: 'com_contacto'
        );
        if (errores::$error) {
            $error = $this->errores->error(
                mensaje: 'Error al obtener link',
                data: $link_asigna_contacto_bd
            );
            print_r($error);
            exit;
        }

        $this->link_asigna_contacto_bd = $link_asigna_contacto_bd;

        /*
        * Nuevo link para modificar teléfono SIN entrar por com_contacto como módulo.
        * Entra por com_cliente para evitar problema de menú/permisos.
        */
        $this->link_modifica_telefono_contacto_bd = "index.php?seccion=com_cliente";
        $this->link_modifica_telefono_contacto_bd .= "&accion=modifica_telefono_contacto_bd";

        if (isset($_GET['session_id'])) {
            $this->link_modifica_telefono_contacto_bd .= "&session_id=" . $_GET['session_id'];
        }

        if (isset($_GET['adm_menu_id'])) {
            $this->link_modifica_telefono_contacto_bd .= "&adm_menu_id=" . $_GET['adm_menu_id'];
        }
        try {
            if ($this->accion === 'lista' && $this->correo_cliente_puede('importar_excel')) {
                $this->importadorCliente();
            }
            if ($this->registro_id > 0 && $this->correo_cliente_puede('correo')) {
                $this->link_correo_cliente = $this->correo_cliente_url('correo');
            }
        } catch (\Throwable $e) {
            // La tarjeta es opcional; ante un fallo de permisos no se ofrece la acción.
            $this->link_correo_cliente = '';
        }
    }

    public string $importador_cliente_url = '';
    public array $importador_cliente = [];

    private function importadorCliente(): _cliente_excel_http
    {
        $query = ['seccion'=>'com_cliente', 'accion'=>'importar_excel'];
        foreach (['session_id','adm_menu_id'] as $key) {
            if (is_scalar($_GET[$key] ?? null)) $query[$key] = (string)$_GET[$key];
        }
        $url = 'index.php?'.http_build_query($query);
        $this->importador_cliente_url = $url;
        return new _cliente_excel_http($this->link, (new generales())->url_base, $url);
    }

    public function importar_excel(bool $header = true, bool $ws = false): array
    {
        try {
            if ($ws || isset($_GET['ws']) || !$this->correo_cliente_puede('importar_excel')) {
                throw new \InvalidArgumentException('No tienes acceso al importador.');
            }
            $this->importador_cliente = $this->importadorCliente()->procesar();
            return ['ok'=>true];
        } catch (\Throwable $error) {
            http_response_code($error instanceof \InvalidArgumentException ? 403 : 503);
            header('Content-Type: text/plain; charset=UTF-8');
            exit($error instanceof \InvalidArgumentException ? $error->getMessage()
                : 'No fue posible completar la operación. Revisa el acceso y vuelve a intentarlo.');
        }
    }

    public array $cliente_correos = [];
    public array $cliente_correo_cliente = [];
    public string $cliente_correo_token = '';
    public bool $cliente_correo_puede_guardar = false;
    public string $link_guardar_correo_bd = '';
    public string $cliente_correo_volver = '';
    public string $link_correo_cliente = '';
    public string $cliente_correo_error = '';
    public string $cliente_correo_exito = '';
    private string $cliente_correo_foto_nueva = '';
    private array $cliente_correo_cumpleanos = [];

    private function correo_cliente_puede(string $accion): bool
    {
        $usuario = filter_var($_SESSION['usuario_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$usuario || $usuario < 1) return false;
        $q = $this->link->prepare("SELECT COUNT(*) FROM adm_usuario u
            JOIN adm_grupo g ON g.id=u.adm_grupo_id
            JOIN adm_accion_grupo p ON p.adm_grupo_id=g.id
            JOIN adm_accion a ON a.id=p.adm_accion_id
            JOIN adm_seccion s ON s.id=a.adm_seccion_id
            WHERE u.id=? AND u.status='activo' AND g.status='activo' AND p.status='activo'
            AND a.status='activo' AND a.seguridad='activo' AND s.status='activo'
            AND s.descripcion='com_cliente' AND a.descripcion=?");
        $q->execute([$usuario, $accion]);
        return (int)$q->fetchColumn() > 0;
    }

    private function correo_cliente_url(string $accion): string
    {
        $query = ['seccion'=>'com_cliente', 'accion'=>$accion, 'registro_id'=>$this->registro_id];
        foreach (['session_id','adm_menu_id'] as $key) {
            if (is_scalar($_GET[$key] ?? null)) $query[$key] = (string)$_GET[$key];
        }
        return 'index.php?'.http_build_query($query);
    }

    public function correo(bool $header, bool $ws = false): array|stdClass
    {
        try {
            if (!$this->correo_cliente_puede('correo')) {
                http_response_code(403);
                return $this->errores->error(mensaje:'No tienes permiso para consultar correos del cliente.', data:[]);
            }
            $gestor = new \gamboamartin\facturacion\models\_correos_cliente($this->link);
            $this->cliente_correo_cliente = $gestor->cliente($this->registro_id);
            $this->cliente_correos = $gestor->listar($this->registro_id);
            if (empty($_SESSION['cliente_correo_token']) || !is_string($_SESSION['cliente_correo_token'])) {
                $_SESSION['cliente_correo_token'] = bin2hex(random_bytes(32));
            }
            $this->cliente_correo_token = $_SESSION['cliente_correo_token'];
            $this->cliente_correo_puede_guardar = $this->correo_cliente_puede('guarda_correo_bd');
            $this->link_guardar_correo_bd = $this->correo_cliente_url('guarda_correo_bd');
            $this->cliente_correo_volver = $this->correo_cliente_puede('modifica')
                ? $this->correo_cliente_url('modifica') : $this->correo_cliente_url('lista');
            $feedback = $_SESSION['cliente_correo_feedback'][$this->registro_id] ?? [];
            unset($_SESSION['cliente_correo_feedback'][$this->registro_id]);
            $this->cliente_correo_error = $feedback['error'] ?? '';
            $this->cliente_correo_exito = $feedback['exito'] ?? '';
            $this->accion_titulo = 'Correos de facturación';
            return (object)['cliente'=>$this->cliente_correo_cliente];
        } catch (\Throwable $e) {
            return $this->errores->error(mensaje:'No se pudieron consultar los correos del cliente.', data:[]);
        }
    }

    public function guarda_correo_bd(bool $header, bool $ws = false): array|stdClass
    {
        try {
            if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
                || !$this->correo_cliente_puede('correo') || !$this->correo_cliente_puede('guarda_correo_bd')
                || !is_string($_POST['cliente_correo_token'] ?? null)
                || !is_string($_SESSION['cliente_correo_token'] ?? null)
                || $_SESSION['cliente_correo_token'] === ''
                || !hash_equals($_SESSION['cliente_correo_token'], $_POST['cliente_correo_token'])) {
                http_response_code(403);
                return $this->errores->error(mensaje:'Solicitud no autorizada. Recarga la página e inténtalo nuevamente.', data:[]);
            }
            $gestor = new \gamboamartin\facturacion\models\_correos_cliente($this->link);
            $gestor->guardar($this->registro_id, $_POST);
            $mensaje = ($_POST['operacion'] ?? '') === 'alta'
                ? 'Correo agregado para nuevos comprobantes. No se ha enviado ningún mensaje.'
                : 'Estado actualizado. Los correos inactivos se omitirán al preparar nuevos envíos; no se cancelan envíos ya solicitados.';
            if ($header && !$ws) {
                $_SESSION['cliente_correo_feedback'][$this->registro_id] = ['exito'=>$mensaje];
                header('Location: '.$this->correo_cliente_url('correo'), true, 303);
                exit;
            }
            return (object)['mensaje'=>$mensaje];
        } catch (\Throwable $e) {
            $mensaje = $e instanceof \InvalidArgumentException ? $e->getMessage()
                : 'No se pudo guardar el correo. Inténtalo nuevamente.';
            if ($header && !$ws) {
                $_SESSION['cliente_correo_feedback'][$this->registro_id] = ['error'=>$mensaje];
                errores::$error = false;
                header('Location: '.$this->correo_cliente_url('correo'), true, 303);
                exit;
            }
            return $this->errores->error(mensaje:$mensaje, data:[]);
        }
    }

    public function asigna_contacto(bool $header, bool $ws = false, array $not_actions = array()): array|string
    {
        (new com_contacto($this->link))->valida_tiempo_tokens();

        $this->accion_titulo = 'Asignar contacto';

        /*
        * Defaults para que el alta normal siga funcionando igual.
        */
        $this->modo_modifica_telefono = false;
        $this->com_contacto_id_modifica = 0;
        $this->codigo_pais_contacto = '52';
        $this->nombre_contacto_modifica = '';

        $r_modifica = $this->init_modifica();
        if (errores::$error) {
            return $this->retorno_error(
                mensaje: 'Error al generar salida de template',
                data: $r_modifica,
                header: $header,
                ws: $ws
            );
        }

        $keys_selects = $this->init_selects_inputs();
        if (errores::$error) {
            return $this->retorno_error(
                mensaje: 'Error al inicializar selects',
                data: $keys_selects,
                header: $header,
                ws: $ws
            );
        }

        $this->row_upd->telefono = '';

        /*
        * MODO MODIFICAR TELÉFONO
        * Se activa solo si la URL trae com_contacto_id.
        *
        * Ejemplo:
        * index.php?seccion=com_cliente&accion=asigna_contacto&registro_id=213&com_contacto_id=999
        */
        $com_contacto_id = (int)($_GET['com_contacto_id'] ?? 0);

        if ($com_contacto_id > 0) {

            $this->modo_modifica_telefono = true;
            $this->com_contacto_id_modifica = $com_contacto_id;
            $this->accion_titulo = 'Modificar teléfono de contacto';

            $filtro = array();
            $filtro['com_contacto.id'] = $com_contacto_id;

            $r_contacto = (new com_contacto($this->link))->filtro_and(filtro: $filtro);
            if (errores::$error) {
                return $this->retorno_error(
                    mensaje: 'Error al obtener contacto',
                    data: $r_contacto,
                    header: $header,
                    ws: $ws
                );
            }

            if ((int)$r_contacto->n_registros <= 0) {
                return $this->retorno_error(
                    mensaje: 'Error no existe contacto',
                    data: $com_contacto_id,
                    header: $header,
                    ws: $ws
                );
            }

            $contacto = $r_contacto->registros[0];

            $this->row_upd->telefono = $contacto['com_contacto_telefono'] ?? '';
            $this->codigo_pais_contacto = $contacto['com_contacto_codigo_pais'] ?? '52';
            $this->nombre_contacto_modifica = $contacto['com_contacto_descripcion'] ?? '';
        }

        $base = $this->base_upd(
            keys_selects: $keys_selects,
            params: array(),
            params_ajustados: array()
        );
        if (errores::$error) {
            return $this->retorno_error(
                mensaje: 'Error al integrar base',
                data: $base,
                header: $header,
                ws: $ws
            );
        }

        $button = $this->html->button_href(
            accion: 'modifica',
            etiqueta: 'Ir a Cliente',
            registro_id: $this->registro_id,
            seccion: $this->tabla,
            style: 'warning',
            params: array()
        );
        if (errores::$error) {
            return $this->errores->error(
                mensaje: 'Error al generar link',
                data: $button
            );
        }

        $this->button_com_cliente_modifica = $button;

        $data_view = new stdClass();
        $data_view->names = array(
            'Id',
            'Tipo',
            'Contacto',
            'Teléfono',
            'Correo',
            'Validacion Correo',
            'Acciones'
        );

        $data_view->keys_data = array(
            'com_contacto_id',
            'com_tipo_contacto_descripcion',
            'com_contacto_descripcion',
            'com_contacto_telefono',
            'com_contacto_correo',
            'com_contacto_estatus_correo'
        );

        $data_view->key_actions = 'acciones';
        $data_view->namespace_model = 'gamboamartin\\comercial\\models';
        $data_view->name_model_children = 'com_contacto';

        $contenido_table = $this->contenido_children(
            data_view: $data_view,
            next_accion: __FUNCTION__,
            not_actions: $not_actions
        );
        if (errores::$error) {
            return $this->retorno_error(
                mensaje: 'Error al obtener tbody',
                data: $contenido_table,
                header: $header,
                ws: $ws
            );
        }

        return $contenido_table;
    }

    public function modifica_asesor(bool $header, bool $ws = false): array|stdClass
    {
        $registro_id = $this->registro_id;
        $this->modelo->registro_id = $registro_id;
        $data = $this->modelo->obten_data();

        if (errores::$error) {
            return $this->retorno_error(
                mensaje: 'Error al obtener data de com_cliente', data: $data, header: $header, ws: $ws);
        }

        $this->descripcion_cliente = $data['com_cliente_razon_social'];

        $com_agente_asesor_id = $data['com_cliente_com_agente_asesor_id'];


        $link = "index.php?seccion=com_cliente&accion=modifica_asesor_bd&registro_id={$this->registro_id}&session_id={$_GET['session_id']}";
        $this->link_modifica_asesor_bd = $link;

        $this->inputs = new stdClass();

        $modelo_com_agente = new com_agente(link: $this->link);

        $com_tipo_agente_id = -1;

        if (isset(generales::$tipo_agente_asesor)){
            $com_tipo_agente_id = generales::$tipo_agente_asesor;
        }

        $filtro_select_agente_asesor = ['com_agente.com_tipo_agente_id' => $com_tipo_agente_id];

        $input_select_agente_asesor = $this->html->select_catalogo(cols: 12, con_registros: true, id_selected: $com_agente_asesor_id,
            modelo: $modelo_com_agente, columns_ds: ['com_agente_descripcion_select'],
            disabled: false, filtro: $filtro_select_agente_asesor, label: 'Asesor',name: 'com_agente_asesor_id',
            registros: [], required: true
        );
        if(errores::$error) {
            return $this->retorno_error(
                mensaje: 'Error al generar input_select_agente_asesor',
                data: $input_select_agente_asesor,
                header: $header, ws: $ws
            );
        }

        $this->inputs->input_select_agente_asesor = $input_select_agente_asesor;

        return [];

    }

    public function modifica_asesor_bd(bool $header, bool $ws = false): array|stdClass
    {

        $com_cliente_id = $_POST['com_cliente_id'];
        $com_agente_asesor_id = $_POST['com_agente_asesor_id'];

        $rs = $this->modelo->modifica_bd(
            registro: ['com_agente_asesor_id' => $com_agente_asesor_id],
            id: $com_cliente_id
        );

        if (errores::$error) {
            return $this->retorno_error(
                mensaje: 'Error al modificar el asesor en com_cliente', data: $rs, header: $header, ws: $ws);
        }

        $_SESSION['exito'][]['mensaje'] = 'asesor modificado exitosamente';
        $link = "index.php?seccion=com_cliente&accion=lista&adm_menu_id=41";
        $link .= "&session_id={$_GET['session_id']}";
        header("Location: " . $link);
        exit;
    }

    public function modifica_porcentaje_comision(bool $header, bool $ws = false): array|string
    {

        $this->accion_titulo = 'Modificar porcentaje comision';
        $this->inputs = new stdClass();

        $com_cliente_modelo = new com_cliente($this->link);
        $com_cliente_modelo->registro_id = $this->registro_id;
        $data_cliente = $com_cliente_modelo->obten_data();
        if (errores::$error) {
            return $this->retorno_error(
                mensaje: 'Error al obtener $data_cliente',
                data: $data_cliente, header: $header, ws: $ws
            );
        }

        $com_cliente_porcentaje_comision = $data_cliente['com_cliente_porcentaje_comision'];

        $porcentaje_comision = $this->html->input_text(
            cols: 12,
            disabled: false,
            name: 'porcentaje_comision',
            place_holder: 'Porcentaje Comision',
            row_upd: new stdClass(),
            value_vacio: false,
            value: $com_cliente_porcentaje_comision,
        );
        if (errores::$error) {
            return $this->retorno_error(
                mensaje: 'Error al obtener inputs', data: $porcentaje_comision, header: $header, ws: $ws);
        }

        $this->inputs->porcentaje_comision = $porcentaje_comision;

        $link = "index.php?seccion=com_cliente&accion=modifica_porcentaje_comision_bd&registro_id={$this->registro_id}&session_id={$_GET['session_id']}";
        $this->link_modifica_porcentaje_comision_bd = $link;
        return [];

    }

    public function modifica_porcentaje_comision_bd(bool $header, bool $ws = false): array|string
    {

        $porcentaje_comision = $_POST ['porcentaje_comision'];
        $com_cliente_id = $_POST ['com_cliente_id'];

        $rs = (new com_cliente($this->link))->modifica_bd(
            registro: ['porcentaje_comision' => $porcentaje_comision],
            id: $com_cliente_id,
        );
        if (errores::$error) {
            return $this->retorno_error(
                mensaje: 'Error al modificar el porcentaje comision',
                data: $rs, header: $header, ws: $ws
            );
        }

        $_SESSION['exito'][]['mensaje'] = "Se modifico el porcentaje de comision del com_cliente con ID {$com_cliente_id}";
        $link = "index.php?seccion=com_cliente&accion=lista&adm_menu_id=41";
        $link .= "&session_id={$_GET['session_id']}";
        header("Location: " . $link);
        exit;

    }

    protected function init_datatable(): stdClass
    {
        // Definición de las columnas con sus respectivos títulos
        $columns["com_cliente_id"]["titulo"] = "Id";
        $columns["com_cliente_codigo"]["titulo"] = "Código";
        $columns["com_cliente_razon_social"]["titulo"] = "Razón Social";
        if (property_exists(generales::class, 'datos_adicionales_com_cliente') && generales::$datos_adicionales_com_cliente) {
        $columns["com_cliente_curp"]["titulo"] = "CURP";
        $columns["com_cliente_telefono_emergencia"]["titulo"] = "Tel. Emergencia";
        $columns["com_cliente_horario"]["titulo"] = "Horario";
        $columns["com_cliente_fecha_cumpleanos"]["titulo"] = "Cumpleaños";
        } else {
            $columns["com_cliente_rfc"]["titulo"] = "RFC";
            $columns["cat_sat_regimen_fiscal_descripcion"]["titulo"] = "Régimen Fiscal";
            $columns["com_cliente_n_sucursales"]["titulo"] = "Sucursales";
            $columns["com_cliente_porcentaje_comision"]["titulo"] = "% Comision";
        }
      
        

         if (property_exists(generales::class, 'datos_adicionales_com_cliente') && generales::$datos_adicionales_com_cliente) {
            $columns["com_cliente_nombre_emergencia"]["titulo"] = "Contacto Emergencia";
            $columns["com_cliente_foto"]["titulo"] = "Foto";
        }

        // Filtros aplicables en la búsqueda del DataTable
        $filtro = array(
            "com_cliente.id",
            "com_cliente.codigo",
            "com_cliente.razon_social",
            "com_cliente.rfc",
            "cat_sat_regimen_fiscal.descripcion"
        );

        // Creación del objeto de configuración del DataTable
        $datatables = new stdClass();
        $datatables->columns = $columns; // Asignación de las columnas
        $datatables->filtro = $filtro; // Asignación de los filtros
        $datatables->menu_active = true; // Activación del menú

        return $datatables;
    }

    public function modifica_telefono_contacto_bd(bool $header, bool $ws = false): array|stdClass
    {
        $codigo_pais = trim($_POST['codigo_pais'] ?? '');
        $telefono = trim($_POST['telefono'] ?? '');
        $com_contacto_id = (int)($_POST['com_contacto_id'] ?? 0);
        $com_cliente_id = (int)($_POST['com_cliente_id'] ?? 0);

        if ($com_contacto_id <= 0) {
            return $this->retorno_error(
                mensaje: 'Error com_contacto_id es requerido',
                data: $_POST,
                header: $header,
                ws: $ws
            );
        }

        if ($com_cliente_id <= 0) {
            return $this->retorno_error(
                mensaje: 'Error com_cliente_id es requerido',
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

        /*
        * Validamos que el contacto pertenezca al cliente.
        * Esto evita modificar un contacto ajeno desde otra URL.
        */
        $filtro = array();
        $filtro['com_contacto.id'] = $com_contacto_id;
        $filtro['com_contacto.com_cliente_id'] = $com_cliente_id;

        $r_contacto = (new com_contacto($this->link))->filtro_and(filtro: $filtro);
        if (errores::$error) {
            return $this->retorno_error(
                mensaje: 'Error al validar contacto de cliente',
                data: $r_contacto,
                header: $header,
                ws: $ws
            );
        }

        if ((int)$r_contacto->n_registros <= 0) {
            return $this->retorno_error(
                mensaje: 'Error el contacto no pertenece al cliente',
                data: $_POST,
                header: $header,
                ws: $ws
            );
        }

        /*
        * Aquí usamos la función del modelo com_contacto que ya habíamos preparado.
        */
        $rs = (new com_contacto($this->link))->modifica_telefono(
            com_contacto_id: $com_contacto_id,
            telefono: $telefono,
            codigo_pais: $codigo_pais
        );
        if (errores::$error) {
            return $this->retorno_error(
                mensaje: 'Error al modificar telefono',
                data: $rs,
                header: $header,
                ws: $ws
            );
        }

        $_SESSION['exito'][]['mensaje'] = 'Telefono modificado correctamente';

        $link = "index.php?seccion=com_cliente";
        $link .= "&accion=asigna_contacto";
        $link .= "&registro_id={$com_cliente_id}";

        if (isset($_GET['session_id'])) {
            $link .= "&session_id=" . $_GET['session_id'];
        }

        if (isset($_GET['adm_menu_id'])) {
            $link .= "&adm_menu_id=" . $_GET['adm_menu_id'];
        }

        header("Location: " . $link);
        exit;
    }

    public function init_selects_inputs(): array
    {
        $keys_selects = parent::init_selects_inputs();
        if (errores::$error) {
            return $this->errores->error(mensaje: 'Error al inicializar selectores de cliente', data: $keys_selects);
        }

        // El país predeterminado solo corresponde a un alta sin país capturado.
        $pais_capturado = (int)($_POST['dp_pais_id'] ?? $this->row_upd->dp_pais_id ?? 0);
        if (($this->accion ?? '') !== 'alta' || $pais_capturado > 0 ||
            (int)($keys_selects['dp_pais_id']->id_selected ?? -1) > 0) {
            return $keys_selects;
        }

        $pais = (new dp_pais(link: $this->link))->filtro_and(filtro: [
            'dp_pais.codigo' => 'MEX',
            'dp_pais.status' => 'activo',
        ]);
        if (errores::$error) {
            return $this->errores->error(mensaje: 'Error al consultar el país predeterminado del cliente', data: $pais);
        }
        if ((int)$pais->n_registros !== 1) {
            return $keys_selects;
        }

        $pais_id = (int)$pais->registros[0]['dp_pais_id'];
        $keys_selects['dp_pais_id']->id_selected = $pais_id;
        $keys_selects['dp_estado_id']->con_registros = true;
        $keys_selects['dp_estado_id']->filtro = [
            'dp_pais.id' => $pais_id,
            'dp_estado.status' => 'activo',
        ];

        return $keys_selects;
    }

  public function alta(bool $header, bool $ws = false): array|string
    {
        $r_alta = parent::alta(header: $header, ws: $ws);
        if (errores::$error) {
            return $this->retorno_error(
                mensaje: 'Error al inicializar alta', data: $r_alta, header: $header, ws: $ws
            );
        }

        if ((property_exists(generales::class, 'datos_adicionales_com_cliente') && generales::$datos_adicionales_com_cliente)) {

            $horario = $this->html->input_text(cols: 6, disabled: false, name: 'horario',
                place_holder: 'Horario', row_upd: new stdClass(), value_vacio: false);
            if (errores::$error) {
                return $this->retorno_error(
                    mensaje: 'Error al obtener input', data: $horario, header: $header, ws: $ws);
            }

            $telefono_emergencia = $this->html->input_text(cols: 6, disabled: false, name: 'telefono_emergencia',
                place_holder: 'Teléfono Emergencia', row_upd: new stdClass(), value_vacio: false);
            if (errores::$error) {
                return $this->retorno_error(
                    mensaje: 'Error al obtener input', data: $telefono_emergencia, header: $header, ws: $ws);
            }

            $nombre_emergencia = $this->html->input_text(cols: 6, disabled: false, name: 'nombre_emergencia',
                place_holder: 'Nombre Emergencia', row_upd: new stdClass(), value_vacio: false);
            if (errores::$error) {
                return $this->retorno_error(
                    mensaje: 'Error al obtener input', data: $nombre_emergencia, header: $header, ws: $ws);
            }

            $curp = $this->html->input_text(cols: 6, disabled: false, name: 'curp',
                place_holder: 'CURP', row_upd: new stdClass(), value_vacio: true);
            if (errores::$error) {
                return $this->retorno_error(
                    mensaje: 'Error al obtener input', data: $curp, header: $header, ws: $ws);
            }

            $foto = $this->html->input_file(cols: 6, name: 'foto', row_upd: new stdClass(), 
                value_vacio: true, place_holder: 'Foto del Estudiante', required: false);
            if (errores::$error) {
                return $this->retorno_error(
                    mensaje: 'Error al obtener input', data: $foto, header: $header, ws: $ws);
            }

            $fecha_cumpleanos = $this->html->input_text(cols: 6, disabled: false, name: 'fecha_cumpleanos',
                place_holder: 'Fecha de Cumpleaños', row_upd: new stdClass(), value_vacio: false);
            if (errores::$error) {
                return $this->retorno_error(
                    mensaje: 'Error al obtener input', data: $fecha_cumpleanos, header: $header, ws: $ws);
            }


            $this->inputs->fecha_cumpleanos = $fecha_cumpleanos;
            $this->inputs->foto = $foto;
            $this->inputs->horario = $horario;
            $this->inputs->telefono_emergencia = $telefono_emergencia;
            $this->inputs->nombre_emergencia = $nombre_emergencia;
            $this->inputs->curp = $curp;
        }

        if ($this->aplica_relacion_agentes) {
            $modelo_com_agente = new com_agente(link: $this->link);
            $filtro_input_select_agente_asesor = [
                'com_agente.com_tipo_agente_id' => 2,
            ];
            $columnas_input_select_agente_asesor = [
                'com_agente_id','com_agente_descripcion_select',
            ];

            $input_select_agente_asesor = $this->html->select_catalogo(cols: 12, con_registros: true, id_selected: -1,
                modelo: $modelo_com_agente, columns_ds: $columnas_input_select_agente_asesor,
                disabled: false, filtro: $filtro_input_select_agente_asesor, label: 'Asesor',
                name: 'com_agente_id',
            );
            if(errores::$error) {
                return $this->retorno_error(
                    mensaje: 'Error al generar input_select_agente_asesor',
                    data: $input_select_agente_asesor,
                    header: $header, ws: $ws
                );
            }

            $this->inputs->input_select_agente_asesor = $input_select_agente_asesor;
        }

        $this->cliente_correo_puede_guardar = $this->correo_cliente_puede('correo')
            && $this->correo_cliente_puede('guarda_correo_bd');
        if ($this->cliente_correo_puede_guardar) {
            if (empty($_SESSION['cliente_correo_token']) || !is_string($_SESSION['cliente_correo_token'])) {
                $_SESSION['cliente_correo_token'] = bin2hex(random_bytes(32));
            }
            $this->cliente_correo_token = $_SESSION['cliente_correo_token'];
        }

        $this->include_inputs_alta = (new generales())->path_base . 'templates/inputs/com_cliente/alta.php';


        return $r_alta;
    }
    public function alta_bd(bool $header, bool $ws = false): array|stdClass
    {
        $datos_correos = $_POST['cliente_correos_alta'] ?? [];
        $token = $_POST['cliente_correo_token'] ?? null;
        unset($_POST['cliente_correos_alta'], $_POST['cliente_correo_token']);
        try {
            $direcciones = \gamboamartin\facturacion\models\_correos_cliente::direcciones_alta($datos_correos);
            if (!$direcciones) return $this->alta_cliente_base($header, $ws);
            if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
                || !$this->correo_cliente_puede('correo') || !$this->correo_cliente_puede('guarda_correo_bd')
                || !is_string($token) || !is_string($_SESSION['cliente_correo_token'] ?? null)
                || $_SESSION['cliente_correo_token'] === ''
                || !hash_equals($_SESSION['cliente_correo_token'], $token)) {
                http_response_code(403);
                return $this->errores->error(mensaje:'No tienes autorización para agregar correos. Recarga la página.', data:[]);
            }
        } catch (\InvalidArgumentException $e) {
            return $this->errores->error(mensaje:$e->getMessage(), data:[]);
        }
        $externa = $this->link->inTransaction();
        try {
            if ($externa) $this->link->exec('SAVEPOINT cliente_alta_correos');
            else $this->link->beginTransaction();
            $this->cliente_correo_foto_nueva = '';
            $this->cliente_correo_cumpleanos = [];
            $resultado = $this->alta_cliente_base(false, false, $direcciones);
            if (errores::$error || !is_object($resultado) || !isset($resultado->registro_id)) {
                throw new \RuntimeException('No se pudo guardar el cliente.');
            }
            if ($externa) $this->link->exec('RELEASE SAVEPOINT cliente_alta_correos');
            else $this->link->commit();
        } catch (\Throwable $e) {
            if ($this->link->inTransaction()) {
                if ($externa) {
                    $this->link->exec('ROLLBACK TO SAVEPOINT cliente_alta_correos');
                    $this->link->exec('RELEASE SAVEPOINT cliente_alta_correos');
                } else $this->link->rollBack();
            }
            if ($this->cliente_correo_foto_nueva !== '' && is_file($this->cliente_correo_foto_nueva)) {
                unlink($this->cliente_correo_foto_nueva);
            }
            $this->cliente_correo_cumpleanos = [];
            return $this->errores->error(mensaje:'No se pudo guardar el cliente con sus correos. Revisa los datos e inténtalo nuevamente.', data:[]);
        }
        if ($this->cliente_correo_cumpleanos && !$externa) {
            $this->notifica_cumpleanos_calendar(...$this->cliente_correo_cumpleanos);
        }
        if ($header) $this->retorno_base(registro_id:$resultado->registro_id, result:$resultado, siguiente_view:'modifica', ws:$ws);
        if ($ws) {
            header('Content-Type: application/json');
            echo json_encode($resultado, JSON_THROW_ON_ERROR);
            exit;
        }
        return $resultado;
    }

    private function alta_cliente_base(bool $header, bool $ws = false, array $direcciones = []): array|stdClass
    {
        $datos_adicionales = [];
        $nombre_cliente = $_POST['razon_social'] ?? '';

        if (property_exists(generales::class, 'datos_adicionales_com_cliente') && generales::$datos_adicionales_com_cliente) {
            $campos_extra = ['horario', 'telefono_emergencia', 'nombre_emergencia', 'curp', 'fecha_cumpleanos'];
            foreach ($campos_extra as $campo) {
                $datos_adicionales[$campo] = $_POST[$campo] ?? null;
                unset($_POST[$campo]);
            }
        }

        if (isset($_POST['com_agente_id'])){
            $temporal_id = (int)$_POST['com_agente_id'];
            if ($temporal_id !== -1 && $temporal_id !== 0) {
                $com_agente_id = $_POST['com_agente_id'];
            }
            unset($_POST['com_agente_id']);
        }

        $r_alta = parent::alta_bd(header: false, ws: false);
        if (errores::$error) {
            return $this->retorno_error(
                mensaje: 'Error al dar de alta cliente', data: $r_alta, header: $header, ws: $ws
            );
        }

        $com_cliente_id = $r_alta->registro_id;
        if ($direcciones) {
            $gestor = new \gamboamartin\facturacion\models\_correos_cliente($this->link);
            foreach ($direcciones as $direccion) {
                $gestor->guardar((int)$com_cliente_id, ['operacion'=>'alta','direccion'=>$direccion], participar:true);
            }
        }

        if (isset($com_agente_id)) {
            $rs = (new com_cliente($this->link))->asigna_agente_al_cliente(
                cliente_id: $com_cliente_id,
                agente_asesor_id: $com_agente_id,
            );
            if (errores::$error) {
                return $this->retorno_error(
                    mensaje: 'Error al relacionar al cliente con agente',
                    data: $rs, header: $header, ws: $ws
                );
            }
        }

        if (!empty($datos_adicionales) && isset($r_alta->registro_id)) {
            $datos_adicionales['com_cliente_id'] = $r_alta->registro_id;
            $datos_adicionales['codigo'] = 'DAC_' . $r_alta->registro_id;
            $datos_adicionales['descripcion'] = 'Datos adicionales cliente ' . $r_alta->registro_id;
            $datos_adicionales['descripcion_select'] = 'DAC_' . $r_alta->registro_id;
            $datos_adicionales['alias'] = 'DAC_' . $r_alta->registro_id;
            $datos_adicionales['codigo_bis'] = 'DAC_' . $r_alta->registro_id;

            // Manejo de foto
            if (isset($_FILES['foto']) && $_FILES['foto']['error'] === UPLOAD_ERR_OK) {
                $extension = strtolower(pathinfo($_FILES['foto']['name'], PATHINFO_EXTENSION));
                $extensiones_validas = ['jpg', 'jpeg', 'png', 'webp'];

                if (!in_array($extension, $extensiones_validas)) {
                    return $this->retorno_error(
                        mensaje: 'Error: formato de foto no válido. Use JPG, PNG o WEBP',
                        data: $_FILES['foto'], header: $header, ws: $ws
                    );
                }

                $nombre_archivo = 'cliente_' . $r_alta->registro_id . '_' . time() . '.' . $extension;
                $ruta_destino = (new generales())->path_base . 'archivos/fotos_clientes/' . $nombre_archivo;

                if (!move_uploaded_file($_FILES['foto']['tmp_name'], $ruta_destino)) {
                    return $this->retorno_error(
                        mensaje: 'Error al guardar foto',
                        data: $ruta_destino, header: $header, ws: $ws
                    );
                }

                if ($direcciones) $this->cliente_correo_foto_nueva = $ruta_destino;
                $datos_adicionales['foto'] = 'archivos/fotos_clientes/' . $nombre_archivo;
            }

            $modelo_adicional = new datos_adicionales_com_cliente_artistik(link: $this->link);
            $modelo_adicional->registro = $datos_adicionales;
            $r_adicional = $modelo_adicional->alta_bd();
            if (errores::$error) {
                return $this->retorno_error(
                    mensaje: 'Error al dar de alta datos adicionales',
                    data: $r_adicional, header: $header, ws: $ws
                );
            }

            $fecha_cumpleanos = $datos_adicionales['fecha_cumpleanos'] ?? '';
            if (!empty($fecha_cumpleanos)) {
                $cumpleanos = ['com_cliente_id'=>$r_alta->registro_id, 'nombre'=>$nombre_cliente,
                    'fecha_cumpleanos'=>$fecha_cumpleanos, 'accion'=>'alta'];
                if ($direcciones) $this->cliente_correo_cumpleanos = $cumpleanos;
                else $this->notifica_cumpleanos_calendar(...$cumpleanos);
            }
        }

        if ($header) {
            $this->retorno_base(registro_id: $r_alta->registro_id, result: $r_alta,
                siguiente_view: 'modifica', ws: $ws);
        }
        if ($ws) {
            header('Content-Type: application/json');
            echo json_encode($r_alta, JSON_THROW_ON_ERROR);
            exit;
        }

        return $r_alta;
    }

  public function modifica_datos_adicionales(bool $header, bool $ws = false): array|string
    {

        if (!property_exists(generales::class, 'datos_adicionales_com_cliente') || !generales::$datos_adicionales_com_cliente) {
            return $this->retorno_error(
                mensaje: 'Acción no disponible en este sistema',
                data: [], header: $header, ws: $ws
            );
        }

        $this->accion_titulo = 'Modificar Datos Adicionales';
        $this->inputs = new stdClass();

        // Cargar datos existentes
        $modelo_adicional = new datos_adicionales_com_cliente_artistik(link: $this->link);
        $filtro = array('datos_adicionales_com_cliente_artistik.com_cliente_id' => $this->registro_id);
        $r_datos = $modelo_adicional->filtro_and(filtro: $filtro);

        $row_datos = new stdClass();
        $row_datos->horario = '';
        $row_datos->telefono_emergencia = '';
        $row_datos->nombre_emergencia = '';
        $row_datos->curp = '';
        $this->foto_actual = '';

        if (!errores::$error && $r_datos->n_registros > 0) {
            $datos = $r_datos->registros[0];
            $row_datos->horario = $datos['datos_adicionales_com_cliente_artistik_horario'] ?? '';
            $row_datos->telefono_emergencia = $datos['datos_adicionales_com_cliente_artistik_telefono_emergencia'] ?? '';
            $row_datos->nombre_emergencia = $datos['datos_adicionales_com_cliente_artistik_nombre_emergencia'] ?? '';
            $row_datos->curp = $datos['datos_adicionales_com_cliente_artistik_curp'] ?? '';
            $this->foto_actual = $datos['datos_adicionales_com_cliente_artistik_foto'] ?? '';
        }

        $horario = $this->html->input_text(cols: 6, disabled: false, name: 'horario',
            place_holder: 'Horario', row_upd: new stdClass(), value_vacio: false,
            value: $row_datos->horario);
        if (errores::$error) {
            return $this->retorno_error(
                mensaje: 'Error al obtener input', data: $horario, header: $header, ws: $ws);
        }
        $this->inputs->horario = $horario;

        $telefono_emergencia = $this->html->input_text(cols: 6, disabled: false, name: 'telefono_emergencia',
            place_holder: 'Teléfono Emergencia', row_upd: new stdClass(), value_vacio: false,
            value: $row_datos->telefono_emergencia);
        if (errores::$error) {
            return $this->retorno_error(
                mensaje: 'Error al obtener input', data: $telefono_emergencia, header: $header, ws: $ws);
        }
        $this->inputs->telefono_emergencia = $telefono_emergencia;

        $nombre_emergencia = $this->html->input_text(cols: 6, disabled: false, name: 'nombre_emergencia',
            place_holder: 'Nombre Emergencia', row_upd: new stdClass(), value_vacio: false,
            value: $row_datos->nombre_emergencia);
        if (errores::$error) {
            return $this->retorno_error(
                mensaje: 'Error al obtener input', data: $nombre_emergencia, header: $header, ws: $ws);
        }
        $this->inputs->nombre_emergencia = $nombre_emergencia;

        $curp = $this->html->input_text(cols: 6, disabled: false, name: 'curp',
            place_holder: 'CURP', row_upd: new stdClass(), value_vacio: false,
            value: $row_datos->curp);
        if (errores::$error) {
            return $this->retorno_error(
                mensaje: 'Error al obtener input', data: $curp, header: $header, ws: $ws);
        }
        $this->inputs->curp = $curp;

        $row_datos->fecha_cumpleanos = '';

       
        $row_datos->fecha_cumpleanos = $datos['datos_adicionales_com_cliente_artistik_fecha_cumpleanos'] ?? '';

        $fecha_cumpleanos = $this->html->input_text(cols: 6, disabled: false, name: 'fecha_cumpleanos',
            place_holder: 'Fecha de Cumpleaños', row_upd: new stdClass(), value_vacio: false,
            value: $row_datos->fecha_cumpleanos);
        if (errores::$error) {
            return $this->retorno_error(
                mensaje: 'Error al obtener input', data: $fecha_cumpleanos, header: $header, ws: $ws);
        }
        $this->inputs->fecha_cumpleanos = $fecha_cumpleanos;

        // Botón para volver a modifica
        $button = $this->html->button_href(accion: 'modifica', etiqueta: 'Ir a Cliente',
            registro_id: $this->registro_id, seccion: $this->tabla, style: 'warning', params: array());
        if (errores::$error) {
            return $this->errores->error(mensaje: 'Error al generar link', data: $button);
        }
        $this->button_com_cliente_modifica = $button;

        return [];
    }

    public function modifica_datos_adicionales_bd(bool $header, bool $ws = false): array|stdClass
    {
        if (!property_exists(generales::class, 'datos_adicionales_com_cliente') || !generales::$datos_adicionales_com_cliente) {
            return $this->retorno_error(
                mensaje: 'Acción no disponible en este sistema',
                data: [], header: $header, ws: $ws
            );
        }

        $campos_extra = ['horario', 'telefono_emergencia', 'nombre_emergencia', 'curp', 'fecha_cumpleanos'];
        $datos_adicionales = [];
        foreach ($campos_extra as $campo) {
            $datos_adicionales[$campo] = $_POST[$campo] ?? null;
        }

        $modelo_adicional = new datos_adicionales_com_cliente_artistik(link: $this->link);
        $filtro = array('datos_adicionales_com_cliente_artistik.com_cliente_id' => $this->registro_id);
        $r_datos = $modelo_adicional->filtro_and(filtro: $filtro);

        // Capturar estado anterior del cumpleaños ANTES de modificar
        $fecha_anterior = '';
        $tiene_event_id = false;
        if (!errores::$error && $r_datos->n_registros > 0) {
            $fecha_anterior = $r_datos->registros[0]['datos_adicionales_com_cliente_artistik_fecha_cumpleanos'] ?? '';
            $tiene_event_id = !empty($r_datos->registros[0]['datos_adicionales_com_cliente_artistik_calendar_event_ref'] ?? '');
        }

        // Manejo de foto
        if (isset($_FILES['foto']) && $_FILES['foto']['error'] === UPLOAD_ERR_OK) {
            $extension = strtolower(pathinfo($_FILES['foto']['name'], PATHINFO_EXTENSION));
            $extensiones_validas = ['jpg', 'jpeg', 'png', 'webp'];
            if (in_array($extension, $extensiones_validas)) {
                $nombre_archivo = 'cliente_' . $this->registro_id . '_' . time() . '.' . $extension;
                $ruta_destino = (new generales())->path_base . 'archivos/fotos_clientes/' . $nombre_archivo;
                if (move_uploaded_file($_FILES['foto']['tmp_name'], $ruta_destino)) {
                    $datos_adicionales['foto'] = 'archivos/fotos_clientes/' . $nombre_archivo;
                }
            }
        } elseif (isset($_POST['eliminar_foto']) && $_POST['eliminar_foto'] === '1') {
            $datos_adicionales['foto'] = '';
        }

        if (!errores::$error && $r_datos->n_registros > 0) {
            $id_adicional = $r_datos->registros[0]['datos_adicionales_com_cliente_artistik_id'];
            $r_mod = $modelo_adicional->modifica_bd(registro: $datos_adicionales, id: $id_adicional);
            if (errores::$error) {
                return $this->retorno_error(
                    mensaje: 'Error al modificar datos adicionales',
                    data: $r_mod, header: $header, ws: $ws
                );
            }
        } else {
            $datos_adicionales['com_cliente_id'] = $this->registro_id;
            $datos_adicionales['codigo'] = 'DAC_' . $this->registro_id;
            $datos_adicionales['descripcion'] = 'Datos adicionales cliente ' . $this->registro_id;
            $datos_adicionales['descripcion_select'] = 'DAC_' . $this->registro_id;
            $datos_adicionales['alias'] = 'DAC_' . $this->registro_id;
            $datos_adicionales['codigo_bis'] = 'DAC_' . $this->registro_id;
            $modelo_adicional->registro = $datos_adicionales;
            $r_mod = $modelo_adicional->alta_bd();
            if (errores::$error) {
                return $this->retorno_error(
                    mensaje: 'Error al crear datos adicionales',
                    data: $r_mod, header: $header, ws: $ws
                );
            }
        }

       
        $fecha_nueva = $datos_adicionales['fecha_cumpleanos'] ?? '';

        if ((!empty($fecha_nueva) && !$tiene_event_id) || $fecha_nueva !== $fecha_anterior) {
            $nombre = '';
            $com_cliente_modelo = new com_cliente($this->link);
            $com_cliente_modelo->registro_id = $this->registro_id;
            $data_cliente = $com_cliente_modelo->obten_data();
            if (!errores::$error) {
                $nombre = $data_cliente['com_cliente_razon_social'] ?? '';
            }

            if (!empty($fecha_nueva) && !$tiene_event_id) {
                $accion_calendar = 'alta';
            } elseif (!empty($fecha_nueva) && $tiene_event_id) {
                $accion_calendar = 'modifica';
            } elseif (empty($fecha_nueva) && $tiene_event_id) {
                $accion_calendar = 'elimina';
            } else {
                $accion_calendar = '';
            }

            if (!empty($accion_calendar)) {
                $this->notifica_cumpleanos_calendar(
                    com_cliente_id: $this->registro_id,
                    nombre: $nombre,
                    fecha_cumpleanos: $fecha_nueva,
                    accion: $accion_calendar
                );
            }
        }

        $_SESSION['exito'][]['mensaje'] = 'Datos adicionales modificados correctamente';

        $link = "index.php?seccion=com_cliente&accion=modifica_datos_adicionales";
        $link .= "&registro_id=" . $this->registro_id;
        $link .= "&session_id=" . $_GET['session_id'];
        if (isset($_GET['adm_menu_id'])) {
            $link .= "&adm_menu_id=" . $_GET['adm_menu_id'];
        }
        header("Location: " . $link);
        exit;
    }

    //recordatorio de notificaciones para artiski 

    public function notifica_cumpleanos_calendar(
    int $com_cliente_id,
    string $nombre,
    string $fecha_cumpleanos,
    string $accion
    ): array|bool
    {
        // Validar acción permitida
        $acciones_validas = ['alta', 'modifica', 'elimina'];
        if (!in_array($accion, $acciones_validas, true)) {
            return $this->errores->error(
                mensaje: "Acción no válida para calendar: $accion",
                data: compact('accion')
            );
        }

        // Obtener calendar_event_ref existente (para modifica/elimina)
        $calendar_event_ref = '';
        if ($accion !== 'alta') {
            $datos_adicionales = (new datos_adicionales_com_cliente_artistik($this->link))
                ->filtro_and(filtro: ['datos_adicionales_com_cliente_artistik.com_cliente_id' => $com_cliente_id]);

            if (errores::$error) {
                return $this->errores->error(
                    mensaje: 'Error al obtener datos adicionales',
                    data: $datos_adicionales
                );
            }

            $calendar_event_ref = $datos_adicionales->registros[0]['datos_adicionales_com_cliente_artistik_calendar_event_ref'] ?? '';

            if (empty($calendar_event_ref)) {
                // No hay evento en Calendar, nada que modificar/eliminar
                return true;
            }
        }

        // Disparar webhook a n8n
        $n8n = new _n8n_request();
        $rs = $n8n->request_cumpleanos_calendar(
            com_cliente_id: $com_cliente_id,
            nombre: $nombre,
            fecha_cumpleanos: $fecha_cumpleanos,
            accion: $accion,
            calendar_event_ref: $calendar_event_ref
        );

        if (errores::$error) {
            return $this->errores->error(
                mensaje: 'Error al notificar a n8n calendar',
                data: $rs
            );
        }

        // En alta: guardar el event_id que devuelve n8n/Google Calendar
        if ($accion === 'alta') {
            $response = json_decode($rs['response'], true);
            $event_id = $response['calendar_event_ref'] ?? '';

            if (!empty($event_id)) {
                $datos_model = new datos_adicionales_com_cliente_artistik($this->link);
                $datos = $datos_model->filtro_and(
                    filtro: ['datos_adicionales_com_cliente_artistik.com_cliente_id' => $com_cliente_id]
                );

                if (errores::$error) {
                    return $this->errores->error(mensaje: 'Error al buscar datos adicionales', data: $datos);
                }

                $registro_id = $datos->registros[0]['datos_adicionales_com_cliente_artistik_id'] ?? 0;
                if ($registro_id > 0) {
                    $upd = $datos_model->modifica_bd(
                        registro: ['calendar_event_ref' => $event_id],
                        id: $registro_id
                    );

                    if (errores::$error) {
                        return $this->errores->error(mensaje: 'Error al guardar calendar_event_ref', data: $upd);
                    }
                }
            }
        }

        // En elimina: limpiar el event_id de la BD
        if ($accion === 'elimina') {
            $datos_model = new datos_adicionales_com_cliente_artistik($this->link);
            $datos = $datos_model->filtro_and(
                filtro: ['datos_adicionales_com_cliente_artistik.com_cliente_id' => $com_cliente_id]
            );

            if (!errores::$error && isset($datos->registros[0])) {
                $registro_id = $datos->registros[0]['datos_adicionales_com_cliente_artistik_id'];
                $datos_model->modifica_bd(
                    registro: ['calendar_event_ref' => ''],
                    id: $registro_id
                );
            }
        }

        return $rs;
    }
}
