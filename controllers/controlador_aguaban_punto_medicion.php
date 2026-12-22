<?php
namespace gamboamartin\facturacion\controllers;

use gamboamartin\facturacion\models\_aguaban_configuracion_medicion;
use gamboamartin\facturacion\models\aguaban_medidor;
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
    public array $configuracion_equipos = [
        'guardado' => false, 'cliente_id' => 0, 'tipo_punto' => '', 'roles' => [], 'sustitucion' => '', 'inventario' => '',
    ];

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

        $this->init_inputs_punto_medicion(row_upd: $this->row_upd);
        if (!errores::$error) {
            $this->configuracion_equipos = $this->equipos_configuracion($this->row_upd);
        }

        return $resultado;
    }

    private function equipos_configuracion(stdClass $punto): array
    {
        $flujo = new _aguaban_configuracion_medicion($this->link);
        $id = $this->registro_id;
        $mostrarSerie = $flujo->puede('aguaban_medidor', 'lista') || $flujo->puede('aguaban_medidor', 'modifica');
        $alta = $flujo->puede('aguaban_medidor', 'alta') && $flujo->puede('aguaban_medidor', 'alta_bd');
        $roles = [];
        $medidores = $this->modelo->medidores_asignados($id);
        foreach (array_keys(aguaban_medidor::PROPIETARIOS) as $rol) {
            $equipo = $medidores[$rol] ?? null;
            $roles[$rol] = [
                'ocupado' => $equipo !== null,
                'serie' => $mostrarSerie ? (string)($equipo['numero_serie'] ?? '') : '',
                'editar' => $equipo === null ? '' : $flujo->enlace('aguaban_medidor', 'modifica', (int)$equipo['id']),
                'alta' => $equipo === null && $alta && ($punto->status ?? '') === 'activo'
                    ? $flujo->enlace('aguaban_medidor', 'alta', -1, ['punto_configurar' => $id, 'rol' => $rol])
                    : '',
            ];
        }
        return [
            'guardado' => true, 'cliente_id' => (int)($punto->com_cliente_id ?? 0), 'tipo_punto' => (string)$punto->tipo_punto,
            'roles' => $roles, 'sustitucion' => $medidores === [] ? '' : $flujo->enlace_sustitucion($id),
            'inventario' => $flujo->enlace('aguaban_medidor', 'lista', -1),
        ];
    }

    private function selector_cliente(int $clienteActual): array|string
    {
        $modelo = new com_cliente(link: $this->link);
        $identificar = (new _aguaban_configuracion_medicion($this->link))->puede('com_cliente', 'lista');
        $columnas = ['com_cliente_id', 'com_cliente_descripcion'];
        if ($identificar) {
            array_push($columnas, 'com_cliente_razon_social', 'com_cliente_codigo', 'com_cliente_rfc');
        }
        $resultado = $modelo->filtro_and(columnas: $columnas, filtro: ['com_cliente.status' => 'activo']);
        if (errores::$error) {
            return $resultado;
        }
        $clientes = [];
        foreach ($resultado->registros as $fila) {
            $id = (int)$fila['com_cliente_id'];
            $clientes[$id] = ['id' => $id, 'nombre' => self::etiqueta_cliente($fila, $identificar)];
        }
        if ($clienteActual > 0 && !isset($clientes[$clienteActual])) {
            $clientes[$clienteActual] = ['id' => $clienteActual, 'nombre' => "Cliente actual #$clienteActual (fuera del catálogo activo)"];
        }
        return $this->html_base->select(cols: 12, id_selected: $clienteActual > 0 ? $clienteActual : -1,
            label: 'Cliente', name: 'com_cliente_id', values: array_values($clientes),
            columns_ds: ['nombre'], key_value_custom: 'id', required: $clienteActual > 0);
    }

    private static function etiqueta_cliente(array $fila, bool $identificar): string
    {
        $nombre = ($fila['com_cliente_razon_social'] ?? '') ?: $fila['com_cliente_descripcion'];
        $partes = $identificar ? [$nombre, $fila['com_cliente_codigo'] ?? '', $fila['com_cliente_rfc'] ?? ''] : [$nombre];
        return htmlspecialchars(implode(' · ', array_filter($partes)), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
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

        $this->inputs->com_cliente_id = $this->selector_cliente((int)($row_upd->com_cliente_id ?? 0));
        if (errores::$error) {
            return;
        }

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

        $rutas = $modelo->rutas_disponibles((int)($row_upd->aguaban_ruta_id ?? 0));

        foreach ($rutas as &$ruta) {
            $ruta['descripcion'] = htmlspecialchars(
                $ruta['codigo'] . ' - ' . $ruta['descripcion'] . ($ruta['status'] === 'activo' ? '' : ' (inactiva)'),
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
            required: (int)($row_upd->aguaban_ruta_id ?? 0) > 0
        );
    }


}
