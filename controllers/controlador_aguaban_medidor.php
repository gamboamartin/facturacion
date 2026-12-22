<?php
namespace gamboamartin\facturacion\controllers;

use gamboamartin\errores\errores;
use gamboamartin\facturacion\models\_aguaban_configuracion_medicion;
use gamboamartin\facturacion\models\aguaban_medidor;
use gamboamartin\facturacion\models\com_cliente;
use gamboamartin\facturacion\models\aguaban_punto_medicion;
use gamboamartin\system\html_controler;
use gamboamartin\system\html_controler\validacion_html;
use gamboamartin\system\links_menu;
use gamboamartin\system\system;
use gamboamartin\template_1\html;
use PDO;
use stdClass;

class controlador_aguaban_medidor extends system
{
    public string $url_submit = '#';
    public string $url_punto_configuracion = '';
    public string $contexto_configuracion = '';

    public function __construct(
        PDO $link,
        html $html = new html(),
        stdClass $paths_conf = new stdClass()
    ) {
        $html = new html_controler(html: $html);

        $modelo = new aguaban_medidor(link: $link);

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

        $datatables->columns['aguaban_medidor_id']['titulo'] = 'Id';
        $datatables->columns['aguaban_medidor_numero_serie']['titulo'] = 'Número de serie';
        $datatables->columns['aguaban_medidor_propietario']['titulo'] = 'Propietario';
        $datatables->columns['aguaban_medidor_marca']['titulo'] = 'Marca';
        $datatables->columns['aguaban_medidor_modelo']['titulo'] = 'Modelo';
        $datatables->columns['aguaban_medidor_diametro_pulgadas']['titulo'] = 'Diámetro';

        $datatables->filtro = array(
            'aguaban_medidor.id',
            'aguaban_medidor.numero_serie',
            'aguaban_medidor.propietario',
            'aguaban_medidor.marca',
            'aguaban_medidor.modelo',
            'aguaban_medidor.diametro_pulgadas'
        );

        return $datatables;
    }

    private function url_formulario(string $accion): string
    {
        $params = array(
            'seccion' => 'aguaban_medidor',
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

        if (errores::$error) {
            return $resultado;
        }

        $row_upd = new stdClass();

        $row_upd->numero_serie = '';
        $row_upd->propietario = null;
        $row_upd->codigo_qr = '';
        $row_upd->marca = '';
        $row_upd->modelo = '';
        $row_upd->diametro_pulgadas = '';
        $row_upd->digitos = '';
        $row_upd->decimales = '';
        $row_upd->lectura_acumulada_actual = '';
        $row_upd->aguaban_punto_medicion_id = null;

        $this->preselecciona_punto($row_upd);
        $this->init_inputs_medidor(row_upd: $row_upd);

        if (errores::$error) {
            return $this->retorno_error(
                mensaje: 'Error al generar los campos del medidor',
                data: $this->inputs,
                header: $header,
                ws: $ws
            );
        }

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
            !isset(
                $this->row_upd->numero_serie,
                $this->row_upd->marca
            )
        ) {
            return $this->retorno_error(
                mensaje: 'Error al recuperar el medidor',
                data: $this->registro_id,
                header: $header,
                ws: $ws
            );
        }

        $this->init_inputs_medidor(row_upd: $this->row_upd);

        if (errores::$error) {
            return $this->retorno_error(
                mensaje: 'Error al generar los campos del medidor',
                data: $this->inputs,
                header: $header,
                ws: $ws
            );
        }

        $punto = (int)($this->row_upd->aguaban_punto_medicion_id ?? 0);
        if ($punto > 0) {
            $this->url_punto_configuracion = (new _aguaban_configuracion_medicion($this->link))
                ->enlace('aguaban_punto_medicion', 'modifica', $punto);
        }

        return $resultado;
    }

    private function preselecciona_punto(stdClass $fila): void
    {
        $seleccion = _aguaban_configuracion_medicion::preseleccion($_GET);
        if ($seleccion === []) {
            return;
        }
        $flujo = new _aguaban_configuracion_medicion($this->link);
        if (!$flujo->puede('aguaban_punto_medicion', 'modifica') && !$flujo->puede('aguaban_punto_medicion', 'lista')) {
            return;
        }

        $modelo = new aguaban_punto_medicion($this->link);
        $punto = $modelo->punto_activo($seleccion['punto']);
        if ($punto === [] || isset($modelo->medidores_asignados($seleccion['punto'])[$seleccion['rol']])) {
            return;
        }

        $fila->aguaban_punto_medicion_id = $seleccion['punto'];
        $fila->propietario = $seleccion['rol'];
        $this->contexto_configuracion = $punto['codigo'] . ' · ' . $punto['descripcion'];
        $this->url_punto_configuracion = $flujo->enlace('aguaban_punto_medicion', 'modifica', $seleccion['punto']);
    }

    /**
     * Genera un input con etiqueta y placeholder independientes,
     * conservando los contenedores nativos del framework.
     */
    private function input_con_placeholder(
        string $name,
        string $label,
        string $placeholder,
        stdClass $row_upd,
        bool $required = true,
        string $regex = ''
    ): array|string {
        $directivas = $this->html->directivas;

        // Generar el input sin etiqueta automática
        $input = $directivas->input_text_base(
            disabled: false,
            name: $name,
            place_holder: $placeholder,
            row_upd: $row_upd,
            value_vacio: false,
            class_css: array('form-control', $name),
            con_label: false,
            regex: $regex,
            required: $required,
            title: $label
        );

        if (errores::$error) {
            return $input;
        }

        // Generar la etiqueta independiente del placeholder
        $label_html = sprintf(
            '<label class="control-label" for="%s">%s</label>',
            htmlspecialchars(
                $name,
                ENT_QUOTES | ENT_SUBSTITUTE,
                'UTF-8'
            ),
            htmlspecialchars(
                $label,
                ENT_QUOTES | ENT_SUBSTITUTE,
                'UTF-8'
            )
        );

        // Integrar la etiqueta y el input
        $html = $directivas->html->div_label(
            html: $input,
            label: $label_html
        );

        if (errores::$error) {
            return $html;
        }

        // Mantener el contenedor nativo del framework
        return $directivas->html->div_group(
            cols: 12,
            html: $html
        );
    }

    private function init_inputs_medidor(
        stdClass $row_upd
    ): void {
        // Campos de texto
        $campos = array(
            'numero_serie' => array(
                'label' => 'Número de serie',
                'required' => true
            ),
            'codigo_qr' => array(
                'label' => 'Código QR Opcional',
                'required' => false
            ),
            'marca' => array(
                'label' => 'Marca',
                'required' => true
            ),
            'modelo' => array(
                'label' => 'Modelo',
                'required' => false
            ),
            'diametro_pulgadas' => array(
                'label' => 'Diámetro en pulgadas',
                'placeholder' => 'Ej. 1/2',
                'required' => true
            ),
            'lectura_acumulada_actual' => array(
                'label' => 'Lectura acumulada actual',
                'placeholder' => 'Ej. 125.350',
                'required' => true
            )
        );

        foreach ($campos as $name => $config) {
            $row_upd->{$name} = $row_upd->{$name} ?? '';

            if (isset($config['placeholder'])) {
                // Campos con etiqueta y ejemplo independientes
                $this->inputs->{$name} = $this->input_con_placeholder(
                    name: $name,
                    label: $config['label'],
                    placeholder: $config['placeholder'],
                    row_upd: $row_upd,
                    required: $config['required']
                );
            } else {
                // Mantener el helper original para los demás campos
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

            if (errores::$error) {
                return;
            }
        }

        // Campos numéricos enteros
        $campos_enteros = array(
            'digitos' => array(
                'label' => 'Dígitos totales del visor',
                'placeholder' => 'Ej. 8'
            ),
            'decimales' => array(
                'label' => 'Dígitos decimales',
                'placeholder' => 'Ej. 0 o 2'
            )
        );

        // Reutilizar la validación original del framework
        $validacion = new validacion_html();

        foreach ($campos_enteros as $name => $config) {
            $this->inputs->{$name} = $this->input_con_placeholder(
                name: $name,
                label: $config['label'],
                placeholder: $config['placeholder'],
                row_upd: $row_upd,
                required: true,
                regex: $name === 'decimales' ? '[0-9]+' : $validacion->patterns['entero_positivo_html']
            );

            if (errores::$error) {
                return;
            }
        }

        $propietarios = array();
        foreach (aguaban_medidor::PROPIETARIOS as $codigo => $descripcion) {
            $propietarios[] = array('codigo' => $codigo, 'descripcion' => $descripcion);
        }

        $this->inputs->propietario = $this->html_base->select(
            cols: 12,
            id_selected: strtolower(trim((string)($row_upd->propietario ?? ''))),
            label: 'Propietario y función del medidor',
            name: 'propietario',
            values: $propietarios,
            columns_ds: ['descripcion'],
            key_value_custom: 'codigo',
            required: true
        );

        if (errores::$error) {
            return;
        }

        $this->inputs->aguaban_punto_medicion_id = $this->selector_punto(
            (int)($row_upd->aguaban_punto_medicion_id ?? 0)
        );
    }

    private function selector_punto(int $punto_actual): array|string
    {
        $modelo_punto = new aguaban_punto_medicion(link: $this->link);
        $puntos = $modelo_punto->puntos_disponibles(punto_actual: $punto_actual);
        $clientes = $this->nombres_clientes($puntos);
        if (errores::$error) {
            return $clientes;
        }
        foreach ($puntos as &$punto) {
            $cliente = $clientes[$punto['com_cliente_id'] ?? 0] ?? '';
            $etiqueta = $punto['codigo'] . ' · ' . $punto['descripcion'];
            $etiqueta .= $cliente !== '' ? ' · ' . $cliente : '';
            $etiqueta .= $punto['status'] !== 'activo' ? ' (inactivo)' : '';
            $punto['descripcion'] = htmlspecialchars($etiqueta, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }

        unset($punto);

        return $this->html_base->select(
            cols: 12,
            id_selected: $punto_actual > 0 ? $punto_actual : -1,
            label: 'Punto de medición',
            name: 'aguaban_punto_medicion_id',
            values: $puntos,
            columns_ds: ['descripcion'],
            key_value_custom: 'id',
            required: false
        );
    }
    private function nombres_clientes(array $puntos): array
    {
        if (!(new _aguaban_configuracion_medicion($this->link))->puede('com_cliente', 'lista')) {
            return [];
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', array_column($puntos, 'com_cliente_id')))));
        if ($ids === []) {
            return [];
        }
        $resultado = (new com_cliente($this->link))->filtro_and(
            columnas: ['com_cliente_id', 'com_cliente_razon_social', 'com_cliente_descripcion'],
            in: ['llave' => 'com_cliente.id', 'values' => $ids]
        );
        if (errores::$error) {
            return $resultado;
        }
        $nombres = [];
        foreach ($resultado->registros as $cliente) {
            $nombres[(int)$cliente['com_cliente_id']] = ($cliente['com_cliente_razon_social'] ?? '') ?: $cliente['com_cliente_descripcion'];
        }
        return $nombres;
    }

}
