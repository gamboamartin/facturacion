<?php

namespace gamboamartin\facturacion\controllers;

use gamboamartin\errores\errores;
use gamboamartin\facturacion\models\aguaban_cat_anomalia;
use gamboamartin\system\html_controler;
use gamboamartin\system\links_menu;
use gamboamartin\system\system;
use gamboamartin\template_1\html;
use PDO;
use stdClass;

class controlador_aguaban_cat_anomalia extends system
{
    public string $url_submit = '#';

    public function __construct(
        PDO $link,
        html $html = new html(),
        stdClass $paths_conf = new stdClass()
    ) {
        $html = new html_controler(html: $html);

        $modelo = new aguaban_cat_anomalia(link: $link);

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

        $datatables->columns['aguaban_cat_anomalia_id']['titulo'] = 'Id';
        $datatables->columns['aguaban_cat_anomalia_codigo']['titulo'] = 'Código';
        $datatables->columns['aguaban_cat_anomalia_descripcion']['titulo'] = 'Descripción';
        $datatables->columns['aguaban_cat_anomalia_requiere_foto']['titulo'] = 'Requiere foto';
        $datatables->columns['aguaban_cat_anomalia_permite_lectura']['titulo'] = 'Permite lectura';

        $datatables->filtro = array(
            'aguaban_cat_anomalia.id',
            'aguaban_cat_anomalia.codigo',
            'aguaban_cat_anomalia.descripcion'
        );

        return $datatables;
    }

        public function get_data(
        bool $header,
        bool $ws = false,
        array $not_actions = array()
    ) {
        $salida = parent::get_data(
            $header,
            false,
            $not_actions
        );

        if (
            !errores::$error &&
            is_array($salida) &&
            isset($salida['data']) &&
            is_array($salida['data'])
        ) {
            foreach ($salida['data'] as &$fila) {
                $campos = array(
                    'aguaban_cat_anomalia_requiere_foto',
                    'aguaban_cat_anomalia_permite_lectura'
                );

                foreach ($campos as $campo) {
                    if (array_key_exists($campo, $fila)) {
                        $fila[$campo] = $this->formato_booleano(
                            $fila[$campo]
                        );
                    }
                }
            }

            unset($fila);
        }

        if ($ws) {
            if (ob_get_level() > 0) {
                ob_clean();
            }

            header('Content-Type: application/json; charset=utf-8');

            echo json_encode(
                $salida,
                JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE
            );

            exit;
        }

        return $salida;
    }

    private function formato_booleano(mixed $valor): string
    {
        return match ($valor) {
            1, '1', true => 'Sí',
            0, '0', false => 'No',
            default => 'No definido'
        };
    }

    private function url_formulario(string $accion): string
    {
        $params = array(
            'seccion' => 'aguaban_cat_anomalia',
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

        $row_upd->codigo = '';
        $row_upd->descripcion = '';
        $row_upd->requiere_foto = 1;
        $row_upd->permite_lectura = 1;

        $this->init_inputs_anomalia(
            row_upd: $row_upd
        );

        if (errores::$error) {
            return $this->retorno_error(
                mensaje: 'Error al generar los campos de la anomalía',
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
                $this->row_upd->codigo,
                $this->row_upd->descripcion,
                $this->row_upd->requiere_foto,
                $this->row_upd->permite_lectura
            )
        ) {
            return $this->retorno_error(
                mensaje: 'Error al recuperar la anomalía',
                data: $this->registro_id,
                header: $header,
                ws: $ws
            );
        }

        $this->init_inputs_anomalia(
            row_upd: $this->row_upd
        );

        if (errores::$error) {
            return $this->retorno_error(
                mensaje: 'Error al generar los campos de la anomalía',
                data: $this->inputs,
                header: $header,
                ws: $ws
            );
        }

        return $resultado;
    }

    private function init_inputs_anomalia(
        stdClass $row_upd
    ): void {
        // Campos de identificación
        $campos = array(
            'codigo' => array(
                'label' => 'Código',
                'required' => true
            ),
            'descripcion' => array(
                'label' => 'Descripción',
                'required' => true
            )
        );

        foreach ($campos as $name => $config) {
            $row_upd->{$name} = $row_upd->{$name} ?? '';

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

            if (errores::$error) {
                return;
            }
        }

        // Opciones booleanas
        $opciones = array(
            array(
                'codigo' => '1',
                'descripcion' => 'Sí'
            ),
            array(
                'codigo' => '0',
                'descripcion' => 'No'
            )
        );

        // Configuración de los campos operativos
        $campos_booleanos = array(
            'requiere_foto' => 'Requiere fotografía',
            'permite_lectura' => 'Permite lectura'
        );

        foreach ($campos_booleanos as $name => $label) {
            $this->inputs->{$name} = $this->html_base->select(
                cols: 12,
                id_selected: (string) ($row_upd->{$name} ?? 1),
                label: $label,
                name: $name,
                values: $opciones,
                columns_ds: ['descripcion'],
                key_value_custom: 'codigo',
                required: true
            );

            if (errores::$error) {
                return;
            }
        }
    }
}
