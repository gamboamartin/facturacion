<?php
namespace gamboamartin\facturacion\controllers;

use gamboamartin\facturacion\models\aguaban_punto_medicion;
use gamboamartin\system\html_controler;
use gamboamartin\system\links_menu;
use gamboamartin\system\system;
use gamboamartin\template_1\html;
use gamboamartin\facturacion\models\com_cliente;
use gamboamartin\errores\errores;
use PDO;
use stdClass;

class controlador_aguaban_punto_medicion extends system
{
    public string $url_submit = '#';

    public function __construct(
        PDO $link,
        html $html = new html(),
        stdClass $paths_conf = new stdClass()
    ) {
        $html = new html_controler(html: $html);

        $modelo = new aguaban_punto_medicion(link: $link);

        $obj_link = new links_menu(
            link: $link,
            registro_id: $this->registro_id
        );

        $datatables = $this->init_datatable();

        parent::__construct(
            html: $html,
            link: $link,
            modelo: $modelo,
            obj_link: $obj_link,
            datatables: $datatables
        );
    }

   
    public function init_datatable(): stdClass
    {
        $datatables = new stdClass();

        $datatables->columns = array();

        $datatables->columns['aguaban_punto_medicion_id']['titulo'] = 'Id';
        $datatables->columns['aguaban_punto_medicion_codigo']['titulo'] = 'Código';
        $datatables->columns['aguaban_punto_medicion_descripcion']['titulo'] = 'Punto de medición';
        $datatables->columns['aguaban_punto_medicion_tipo_punto']['titulo'] = 'Tipo de punto';
        $datatables->columns['aguaban_punto_medicion_status_servicio']['titulo'] = 'Estado del servicio';

        $datatables->filtro = array(
            'aguaban_punto_medicion.id',
            'aguaban_punto_medicion.codigo',
            'aguaban_punto_medicion.descripcion',
            'aguaban_punto_medicion.tipo_punto',
            'aguaban_punto_medicion.status_servicio'
        );

        return $datatables;
    }

    private function url_formulario(string $accion): string
    {
        $params = array(
            'seccion' => 'aguaban_punto_medicion',
            'accion' => $accion,
            'registro_id' => $this->registro_id
        );

        foreach (array('session_id', 'adm_menu_id') as $key) {
            if (isset($_GET[$key]) && is_scalar($_GET[$key])) {
                $params[$key] = (string) $_GET[$key];
            }
        }

        return 'index.php?' . http_build_query($params);
    }

    
    public function alta(
        bool $header,
        bool $ws = false
    ): array|string {
        $this->url_submit = $this->url_formulario('alta_bd');

        $resultado = parent::alta(
            header: $header,
            ws: $ws
        );

        if (\gamboamartin\errores\errores::$error) {
            return $resultado;
        }

        $row_upd = new stdClass();

        $row_upd->direccion_servicio = '';
        $row_upd->referencia_ubicacion = '';
        $row_upd->latitud = '';
        $row_upd->longitud = '';
        $row_upd->secuencia_ruta = 0;

        $this->init_inputs_punto_medicion(
            row_upd: $row_upd
        );

        return $resultado;
    }


    
    public function modifica(
        bool $header,
        bool $ws = false
    ): array|stdClass {
        $this->modelo->registro_id = $this->registro_id;

        $this->url_submit = $this->url_formulario('modifica_bd');

        $resultado = parent::modifica(
            header: $header,
            ws: $ws
        );

        if (errores::$error) {
            return $resultado;
        }

        if (
            !isset($this->row_upd) ||
            !($this->row_upd instanceof stdClass) ||
            !isset($this->row_upd->codigo, $this->row_upd->tipo_punto)
        ) {
            return $this->retorno_error(
                mensaje: 'Error al recuperar el punto de medición',
                data: $this->registro_id,
                header: $header,
                ws: $ws
            );
        }

        $this->init_inputs_punto_medicion(
            row_upd: $this->row_upd
        );

        return $resultado;
    }


    private function init_inputs_punto_medicion(
        stdClass $row_upd
    ): void {
        $this->inputs->codigo = $this->html->input_codigo(
            cols: 12,
            row_upd: $row_upd,
            value_vacio: false,
            disabled: false,
            place_holder: 'Código'
        );
        // Campos de texto
        $campos = array(
            'direccion_servicio' => array(
                'label' => 'Dirección del servicio',
                'required' => false
            ),
            'referencia_ubicacion' => array(
                'label' => 'Referencia de ubicación',
                'required' => false
            ),
            'latitud' => array(
                'label' => 'Latitud',
                'required' => true
            ),
            'longitud' => array(
                'label' => 'Longitud',
                'required' => true
            )
        );

        foreach ($campos as $name => $config) {
            $this->inputs->{$name} = $this->html->input_text(
                cols: 12,
                disabled: false,
                name: $name,
                place_holder: $config['label'],
                row_upd: $row_upd,
                value_vacio: false,
                required: $config['required'],
                title: $config['label']
            );
        }

        // Secuencia de ruta
        $this->inputs->secuencia_ruta = $this->html->input_numero_int(
            cols: 12,
            name: 'secuencia_ruta',
            row_upd: $row_upd,
            value_vacio: false,
            place_holder: 'Secuencia de ruta',
            title: 'Secuencia de ruta'
        );

        // Selector de clientes
        $this->inputs->com_cliente_id = $this->html->select_catalogo(
            cols: 12,
            con_registros: true,
            id_selected: $row_upd->com_cliente_id ?? -1,
            modelo: new com_cliente(link: $this->link),
            aplica_default: false,
            columns_ds: ['com_cliente_descripcion'],
            filtro: ['com_cliente.status' => 'activo'],
            label: 'Cliente',
            name: 'com_cliente_id',
            required: false
        );

        // Tipos de punto de medición
        $tipos_punto = array(
            array(
                'codigo' => 'toma',
                'descripcion' => 'Toma'
            ),
            array(
                'codigo' => 'pozo',
                'descripcion' => 'Pozo'
            ),
            array(
                'codigo' => 'cisterna',
                'descripcion' => 'Cisterna'
            )
        );

        $this->inputs->tipo_punto = $this->html_base->select(
            cols: 12,
            id_selected: $row_upd->tipo_punto ?? null,
            label: 'Tipo de punto',
            name: 'tipo_punto',
            values: $tipos_punto,
            columns_ds: ['descripcion'],
            key_value_custom: 'codigo',
            required: true
        );

        // Estados operativos del servicio
        $estados_servicio = array(
            array(
                'codigo' => 'activo',
                'descripcion' => 'Activo'
            ),
            array(
                'codigo' => 'inactivo',
                'descripcion' => 'Inactivo'
            ),
            array(
                'codigo' => 'pendiente',
                'descripcion' => 'Pendiente'
            )
        );

        $this->inputs->status_servicio = $this->html_base->select(
            cols: 12,
            id_selected: $row_upd->status_servicio ?? 'activo',
            label: 'Estado del servicio',
            name: 'status_servicio',
            values: $estados_servicio,
            columns_ds: ['descripcion'],
            key_value_custom: 'codigo',
            required: true
        );

        // Selector dinámico de rutas
       $modelo = $this->modelo;

        if (!$modelo instanceof aguaban_punto_medicion) {
            throw new \LogicException(
                'El modelo debe ser una instancia de aguaban_punto_medicion'
            );
        }

        $rutas = $modelo->rutas_disponibles();

        foreach ($rutas as &$ruta) {
            $ruta['descripcion'] = htmlspecialchars(
                $ruta['codigo'] . ' - ' . $ruta['descripcion'],
                ENT_QUOTES | ENT_SUBSTITUTE,
                'UTF-8'
            );
        }

        unset($ruta);

        $this->inputs->aguaban_ruta_id = $this->html_base->select(
            cols: 12,
            id_selected: $row_upd->aguaban_ruta_id ?? -1,
            label: 'Ruta',
            name: 'aguaban_ruta_id',
            values: $rutas,
            columns_ds: ['descripcion'],
            key_value_custom: 'id',
            required: false
        );
    }


}
