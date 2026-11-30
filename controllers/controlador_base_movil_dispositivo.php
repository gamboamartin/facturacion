<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\controllers;

use gamboamartin\errores\errores;
use gamboamartin\facturacion\models\base_movil_dispositivo;
use gamboamartin\system\html_controler;
use gamboamartin\system\links_menu;
use gamboamartin\system\system;
use gamboamartin\template_1\html;
use PDO;
use stdClass;

/**
 * @property base_movil_dispositivo $modelo
 */
class controlador_base_movil_dispositivo extends system
{
    public string $url_submit = '#';
    public string $link_alta = '';
    public string $link_lista = '';
    public string $seccion_titulo = 'Dispositivos Móviles';
    public bool $lista_get_data = true;
    public array|stdClass $registro = [];

    public function __construct(
        PDO $link,
        html $html = new html(),
        stdClass $paths_conf = new stdClass()
    ) {
        $html_ = new html_controler(html: $html);
        $modelo = new base_movil_dispositivo(link: $link);
        $this->seccion = 'base_movil_dispositivo';

        $obj_link = new links_menu(link: $link, registro_id: $this->registro_id);
        $datatables = $this->init_datatable();

        parent::__construct(
            html: $html_,
            link: $link,
            modelo: $modelo,
            obj_link: $obj_link,
            datatables: $datatables,
            paths_conf: $paths_conf
        );

        $session_id = $_GET['session_id'] ?? '';
        $this->link_alta = "index.php?seccion=base_movil_dispositivo&accion=alta" . ($session_id !== '' ? "&session_id={$session_id}" : '');
        $this->link_lista = "index.php?seccion=base_movil_dispositivo&accion=lista" . ($session_id !== '' ? "&session_id={$session_id}" : '');
    }
    
    public function init_datatable(): stdClass
    {
        $datatables = new stdClass();
        $datatables->columns = array();

        $datatables->columns['base_movil_dispositivo_id']['titulo'] = 'Id';
        $datatables->columns['base_movil_dispositivo_uuid']['titulo'] = 'UUID';
        $datatables->columns['base_movil_dispositivo_ip_tunel']['titulo'] = 'IP Túnel';
        $datatables->columns['base_movil_dispositivo_estado_dispositivo']['titulo'] = 'Estado';
        $datatables->columns['base_movil_dispositivo_ultimo_acceso']['titulo'] = 'Último Acceso';
        $datatables->columns['base_movil_dispositivo_status']['titulo'] = 'Estatus';

        $datatables->filtro = array();
        $datatables->filtro[] = 'base_movil_dispositivo.id';
        $datatables->filtro[] = 'base_movil_dispositivo.uuid';
        $datatables->filtro[] = 'base_movil_dispositivo.ip_tunel';
        $datatables->filtro[] = 'base_movil_dispositivo.estado_dispositivo';

        return $datatables;
    }

    public function alta(bool $header, bool $ws = false): array|string
    {
        $session_id = $_GET['session_id'] ?? '';
        $link = "index.php?seccion=base_movil_dispositivo&accion=alta_bd";
        if ($session_id !== '') {
            $link .= "&session_id={$session_id}";
        }
        $this->url_submit = $link;

        $r_alta = parent::alta($header, $ws);
        if (errores::$error) {
            return $this->retorno_error(
                mensaje: 'Error al inicializar formulario de alta',
                data: $r_alta,
                header: $header,
                ws: $ws
            );
        }

        return $r_alta;
    }

    public function alta_bd(bool $header, bool $ws = false): array|stdClass
    {
        $resultado = $this->modelo->registrar_dispositivo(datos: $_POST);
        if (errores::$error) {
            return $this->retorno_error(
                mensaje: 'Error al registrar dispositivo',
                data: $resultado,
                header: $header,
                ws: $ws
            );
        }

        $id = (int)$resultado->registro_id;
        $_SESSION['exito'][]['mensaje'] = "Dispositivo registrado con éxito (ID: {$id}).";

        $session_id = $_GET['session_id'] ?? '';
        $link = "index.php?seccion=base_movil_dispositivo&accion=lista" . ($session_id !== '' ? "&session_id={$session_id}" : '');

        header("Location: " . $link);
        exit;
    }

    public function modifica(bool $header, bool $ws = false, array $keys_selects = array()): array|stdClass
    {
        $registro_id = $this->registro_id;
        if ($registro_id <= 0) {
            return $this->retorno_error(
                mensaje: 'Identificador de dispositivo inválido para modificar',
                data: $registro_id,
                header: $header,
                ws: $ws
            );
        }

        $session_id = $_GET['session_id'] ?? '';
        $link = "index.php?seccion=base_movil_dispositivo&accion=modifica_bd&registro_id={$registro_id}";
        if ($session_id !== '') {
            $link .= "&session_id={$session_id}";
        }
        $this->url_submit = $link;

        $registro = $this->modelo->registro(registro_id: $registro_id);
        if (errores::$error) {
            return $this->retorno_error(
                mensaje: 'Error al obtener datos del dispositivo',
                data: $registro,
                header: $header,
                ws: $ws
            );
        }

        $this->registro = $registro;

        $r_modifica = parent::modifica($header, $ws, $keys_selects);
        if (errores::$error) {
            return $this->retorno_error(
                mensaje: 'Error al inicializar formulario de modificación',
                data: $r_modifica,
                header: $header,
                ws: $ws
            );
        }

        return $r_modifica;
    }

    public function modifica_bd(bool $header, bool $ws = false): array|stdClass
    {
        $registro_id = $this->registro_id;
        if ($registro_id <= 0) {
            return $this->retorno_error(
                mensaje: 'Identificador de dispositivo inválido para actualizar',
                data: $registro_id,
                header: $header,
                ws: $ws
            );
        }

        $resultado = $this->modelo->actualizar_dispositivo(id: $registro_id, datos: $_POST);
        if (errores::$error) {
            return $this->retorno_error(
                mensaje: 'Error al actualizar dispositivo',
                data: $resultado,
                header: $header,
                ws: $ws
            );
        }

        $_SESSION['exito'][]['mensaje'] = "Dispositivo (ID: {$registro_id}) actualizado correctamente.";

        $session_id = $_GET['session_id'] ?? '';
        $link = "index.php?seccion=base_movil_dispositivo&accion=lista" . ($session_id !== '' ? "&session_id={$session_id}" : '');

        header("Location: " . $link);
        exit;
    }

    public function elimina_bd(bool $header, bool $ws = false): array|stdClass
    {
        $registro_id = $this->registro_id;
        if ($registro_id <= 0) {
            return $this->retorno_error(
                mensaje: 'Identificador de dispositivo inválido para eliminar',
                data: $registro_id,
                header: $header,
                ws: $ws
            );
        }

        $resultado = $this->modelo->eliminar_dispositivo(id: $registro_id);
        if (errores::$error) {
            return $this->retorno_error(
                mensaje: 'Error al eliminar dispositivo',
                data: $resultado,
                header: $header,
                ws: $ws
            );
        }

        $_SESSION['exito'][]['mensaje'] = "Dispositivo (ID: {$registro_id}) eliminado con éxito.";

        $session_id = $_GET['session_id'] ?? '';
        $link = "index.php?seccion=base_movil_dispositivo&accion=lista" . ($session_id !== '' ? "&session_id={$session_id}" : '');

        header("Location: " . $link);
        exit;
    }
}