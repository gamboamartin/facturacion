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
use gamboamartin\comercial\models\com_tipo_producto;
use gamboamartin\controllers\_controlador_adm_reporte\_filtros;
use gamboamartin\controllers\_controlador_adm_reporte\_table;
use gamboamartin\errores\errores;
use gamboamartin\facturacion\html\fc_factura_html;
use gamboamartin\facturacion\models\_factura_correccion;
use gamboamartin\facturacion\models\_prefactura_acceso;
use gamboamartin\facturacion\models\com_agente;
use gamboamartin\facturacion\models\com_cliente;
use gamboamartin\facturacion\models\fc_cancelacion;
use gamboamartin\facturacion\models\fc_cfdi_sellado;
use gamboamartin\facturacion\models\fc_cuenta_predial;
use gamboamartin\facturacion\models\fc_email;
use gamboamartin\facturacion\models\fc_factura;
use gamboamartin\facturacion\models\fc_factura_documento;
use gamboamartin\facturacion\models\fc_factura_etapa;
use gamboamartin\facturacion\models\fc_factura_relacionada;
use gamboamartin\facturacion\models\fc_layout_factura;
use gamboamartin\facturacion\models\fc_layout_nom;
use gamboamartin\facturacion\models\fc_notificacion;
use gamboamartin\facturacion\models\fc_partida;
use gamboamartin\facturacion\models\fc_relacion;
use gamboamartin\facturacion\models\fc_retenido;
use gamboamartin\facturacion\models\fc_traslado;
use gamboamartin\facturacion\models\fc_uuid_fc;
use gamboamartin\plugins\exportador;
use gamboamartin\system\actions;
use gamboamartin\template\html;
use NumberFormatter;
use PDO;
use stdClass;
use Throwable;

require_once __DIR__.'/_timbrado_masivo.php';
require_once __DIR__.'/_recuperacion_timbrado.php';
require_once __DIR__.'/_complemento_desde_factura.php';
require_once __DIR__.'/_revision_factura.php';

class controlador_fc_factura extends _base_system_fc
{
    use _timbrado_masivo;
    use _recuperacion_timbrado;
    use _complemento_desde_factura;
    use _revision_factura;

    private ?\gamboamartin\facturacion\models\_prefactura_navegacion $prefacturaNavegacion = null;
    public array $correccion_cancelacion = [];


    private function navegacion_prefactura(): \gamboamartin\facturacion\models\_prefactura_navegacion
    {
        return $this->prefacturaNavegacion ??= new \gamboamartin\facturacion\models\_prefactura_navegacion(
            $this->link, \gamboamartin\facturacion\models\_prefactura_acceso::usuario_sesion(), (string)$this->session_id);
    }

    public function accesos_prefactura(): array
    {
        try { return $this->navegacion_prefactura()->accesos(); }
        catch (Throwable) { error_log('No se pudieron preparar los accesos opcionales de prefacturas.'); return []; }
    }

    /** Conserva los soportes de revisión en la prefactura, sin duplicar archivos públicos. */
    public function enlace_adjuntos_prefactura(): string
    {
        try {
            $enlaces = $this->navegacion_prefactura()->vinculos([(int)$this->registro_id]);
            $enlace = $enlaces[(int)$this->registro_id] ?? '';
            return $enlace !== '' ? $enlace.'#pv-adjuntos' : '';
        } catch (Throwable) {
            error_log('No se pudo preparar el enlace privado de evidencias de prefactura.');
            return '';
        }
    }

    public function get_data(bool $header, bool $ws = false, array $not_actions = array())
    {
        $salida = parent::get_data($header, false, $not_actions);
        if (!errores::$error && is_array($salida) && isset($salida['data']) && is_array($salida['data'])) {
            try {
                $vinculos = $this->navegacion_prefactura()->vinculos(array_column($salida['data'], 'fc_factura_id'));
                foreach ($salida['data'] as &$fila) {
                    $url = $vinculos[(int)($fila['fc_factura_id'] ?? 0)] ?? null;
                    if ($url !== null) {
                        $fila['prefactura_consulta'] = '<a href="'.htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                            .'" title="Ver prefactura">Ver prefactura</a>';
                    }
                }
                unset($fila);
            } catch (Throwable) { error_log('No se pudieron preparar los vínculos opcionales de prefacturas.'); }
        }
        if ($ws) {
            if (ob_get_level() > 0) { ob_clean(); }
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($salida, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
            exit;
        }
        return $salida;
    }

    /** Metadatos de presentación: solo identificadores, nunca nombres en atributos HTML. */
    public array $informacion_global_contexto = ['sucursales' => [], 'tipos_ingreso' => []];

    public array|stdClass $keys_selects = array();
    public controlador_com_producto $controlador_com_producto;

    public string $rfc = '';
    public string $razon_social = '';
    public string $descripcion_fc_factura = '';
    public string $layout_asignado = '';

    public string $link_fc_factura_nueva_partida = '';

    public string $link_fc_email_alta_bd = '';
    public string $link_asigna_layout_bd = '';

    public string $link_com_producto = '';

    public string $link_factura_cancela = '';
    public string $link_factura_genera_xml = '';
    public string $link_factura_timbra_xml = '';

    public string $link_exportar_xls ='';
    public string $button_fc_factura_correo = '';

    public int $fc_factura_id = -1;
    public int $fc_partida_id = -1;

    public bool $aplica_relacion_layout_factura = false;
    public bool $aplica_relacion_agentes = false;

    public array $facturas_cliente = array();
    public array $info_relaciones = array();

    public function __construct(PDO      $link, html $html = new \gamboamartin\template_1\html(),
                                stdClass $paths_conf = new stdClass())
    {
        $modelo = new fc_factura(link: $link);
        $this->modelo = $modelo;
        $this->cat_sat_tipo_de_comprobante = 'Ingreso';
        $html_ = new fc_factura_html(html: $html);
        $this->html_fc = $html_;

        parent::__construct(html_: $html_, link: $link, modelo: $modelo, paths_conf: $paths_conf);


        $this->data_selected_alta['cat_sat_forma_pago_id']['id'] = -1;
        $this->data_selected_alta['cat_sat_forma_pago_id']['filtro'] = array();


        $this->data_selected_alta['cat_sat_metodo_pago_id']['id'] = -1;
        $this->data_selected_alta['cat_sat_metodo_pago_id']['filtro'] = array();

        $this->data_selected_alta['cat_sat_moneda_id']['id'] = -1;
        $this->data_selected_alta['cat_sat_moneda_id']['filtro'] = array();

        $this->data_selected_alta['com_tipo_cambio_id']['id'] = -1;
        $this->data_selected_alta['com_tipo_cambio_id']['filtro'] = array();

        $this->data_selected_alta['cat_sat_uso_cfdi_id']['id'] = -1;
        $this->data_selected_alta['cat_sat_uso_cfdi_id']['filtro'] = array();

        $init_ctl = (new _fc_base())->init_base_fc(controler: $this, name_modelo_email: 'fc_email');
        if (errores::$error) {
            $error = $this->errores->error(mensaje: 'Error al inicializar', data: $init_ctl);
            print_r($error);
            die('Error');
        }


        if (isset($_GET['fc_partida_id'])) {
            $this->fc_partida_id = $_GET['fc_partida_id'];
        }

        $this->lista_get_data = true;


        $this->verifica_parents_alta = true;

        $thead_relacion = $this->thead_relacion();
        if (errores::$error) {
            $error = $this->errores->error(mensaje: 'Error al generar html', data: $thead_relacion);
            print_r($error);
            die('Error');
        }

        $link_exportar_xls = $this->obj_link->link_con_id(accion: 'exportar_xls',link: $this->link,
            registro_id:  $this->registro_id,seccion:  $this->tabla);
        if (errores::$error) {
            $error = $this->errores->error(mensaje: 'Error al generar link', data: $link_exportar_xls);
            print_r($error);
            die('Error');
        }

        $this->link_exportar_xls = $link_exportar_xls;

        $this->aplica_relacion_layout_factura = false;
        if (isset($this->conf_generales->aplica_relacion_layout_factura)) {
            $this->aplica_relacion_layout_factura = $this->conf_generales->aplica_relacion_layout_factura;
        }

        if (isset($this->conf_generales->aplica_relacion_agentes)) {
            $this->aplica_relacion_agentes =$this->conf_generales->aplica_relacion_agentes;
        }
    }

    public function actualiza_porcentaje_comision(bool $header, bool $ws = false)
    {
        $fc_factura_id = $this->registro_id;
        $nuevo_porcentaje_comision = $this->modelo->actualiza_porcentaje_comision(fc_factura_id: $fc_factura_id);
        if (errores::$error) {
            return $this->retorno_error(
                mensaje: 'Error en actualiza_porcentaje_comision',
                data: $nuevo_porcentaje_comision,
                header: $header,
                ws: $ws
            );
        }

        $_SESSION['exito'][]['mensaje'] = "fc_factura_id {$fc_factura_id}. porcentaje comision cliente ";
        $_SESSION['exito'][]['mensaje'] .= "actualizado correctamente al {$nuevo_porcentaje_comision}%";
        $link = "index.php?seccion=fc_factura&accion=lista&adm_menu_id=44";
        $link .= "&session_id={$_GET['session_id']}";
        header("Location: " . $link);
        exit;

    }

    public function init_inputs(): array
    {
        $inputs = parent::init_inputs();
        if (errores::$error || !in_array($this->accion, ['alta', 'modifica'], true)) {
            return $inputs;
        }
        $this->informacion_global_contexto = ['sucursales' => [], 'tipos_ingreso' => []];

        try {
            $consulta = $this->link->prepare(
                "SELECT 'sucursal' AS contexto, s.id, c.razon_social AS nombre
                 FROM com_sucursal s INNER JOIN com_cliente c ON c.id = s.com_cliente_id
                 WHERE s.status = 'activo' AND UPPER(TRIM(c.rfc)) = :rfc
                 UNION ALL
                 SELECT 'tipo' AS contexto, id, '' AS nombre
                 FROM cat_sat_tipo_de_comprobante WHERE status = 'activo' AND codigo = :tipo"
            );
            if (!$consulta || !$consulta->execute(['rfc' => 'XAXX010101000', 'tipo' => 'I'])) {
                throw new \RuntimeException('No se pudo consultar el contexto del formulario.');
            }
            foreach ($consulta->fetchAll(PDO::FETCH_ASSOC) as $fila) {
                $id = (int)$fila['id'];
                if ($id <= 0) {
                    continue;
                }
                if ($fila['contexto'] === 'tipo') {
                    $this->informacion_global_contexto['tipos_ingreso'][] = (string)$id;
                    continue;
                }
                $nombre = strtoupper(preg_replace('/\s+/u', ' ', trim((string)$fila['nombre'])) ?? '');
                if ($nombre === 'PUBLICO EN GENERAL') {
                    $this->informacion_global_contexto['sucursales'][] = (string)$id;
                }
            }
        } catch (Throwable $error) {
            return (new errores())->error(mensaje: 'No se pudo identificar la información global del formulario.', data: []);
        }
        return $inputs;
    }

    public function adjunta(bool $header, bool $ws = false): array|stdClass
    {
        $this->modelo_entidad = new fc_factura(link: $this->link);
        $this->modelo_documento = new fc_factura_documento(link: $this->link);

        $r_template = parent::adjunta(header: $header, ws: $ws); // TODO: Change the autogenerated stub
        if (errores::$error) {
            return $this->retorno_error(mensaje: 'Error al generar template', data: $r_template, header: $header, ws: $ws);
        }

        return $r_template;
    }

    public function adjunta_bd(bool $header, bool $ws = false): array|stdClass
    {
        $this->modelo_entidad = new fc_factura(link: $this->link);
        $this->modelo_documento = new fc_factura_documento(link: $this->link);

        $r_template = parent::adjunta_bd(header: $header, ws: $ws); // TODO: Change the autogenerated stub
        if (errores::$error) {
            return $this->retorno_error(mensaje: 'Error al generar template', data: $r_template, header: $header, ws: $ws);
        }

        return $r_template;
    }

    public function ajusta_hora(bool $header, bool $ws = false): array|stdClass
    {
        $this->ctl_partida = new controlador_fc_partida(link: $this->link);
        $this->modelo_entidad = new fc_factura(link: $this->link);
        $this->modelo_partida = new fc_partida(link: $this->link);
        $this->modelo_retencion = new fc_retenido(link: $this->link);
        $this->modelo_traslado = new fc_traslado(link: $this->link);

        $result = parent::ajusta_hora(header: $header, ws: $ws); // TODO: Change the autogenerated stub
        if (errores::$error) {
            return $this->retorno_error(mensaje: 'Error al generar template', data: $result, header: $header, ws: $ws);
        }
        return $result;

    }

    public function alta(bool $header, bool $ws = false): array|string
    {

        $this->modelo_entidad = $this->modelo;

        $r_alta = parent::alta(header: $header, ws: $ws); // TODO: Change the autogenerated stub
        if (errores::$error) {
            return $this->retorno_error(mensaje: 'Error al generar template', data: $r_alta, header: $header, ws: $ws);
        }

        if ($this->aplica_relacion_layout_factura) {
            $modelo_fc_layout_nom = new fc_layout_nom(link: $this->link);
            $filtro_input_select_layout_nom = [
                'fc_layout_nom.asignado_fc_factura' => 'inactivo',
            ];
            $columnas_input_select_layout_nom = [
                'fc_layout_nom_id','fc_layout_nom_descripcion',
            ];

            $input_select_layout = $this->html->select_catalogo(cols: 12, con_registros: true, id_selected: -1,
                modelo: $modelo_fc_layout_nom, columns_ds: $columnas_input_select_layout_nom,
                disabled: false, filtro: $filtro_input_select_layout_nom, label: 'Layout',name: 'fc_layout_nom_id'
            );
            if(errores::$error) {
                return $this->retorno_error(
                    mensaje: 'Error al generar input_select_factura',
                    data: $input_select_layout,
                    header: $header, ws: $ws
                );
            }

            $this->inputs->input_select_layout = $input_select_layout;

            $modelo_com_tipo_producto = new com_tipo_producto(link: $this->link);

            $input_select_com_tipo_producto = $this->html->select_catalogo(cols: 12, con_registros: true,
                id_selected: -1, modelo: $modelo_com_tipo_producto, columns_ds: ['com_tipo_producto_descripcion'],
                label: 'Producto', name: 'com_tipo_producto_id', required: true,
            );
            if(errores::$error) {
                return $this->retorno_error(
                    mensaje: 'Error al generar input_select_com_tipo_producto',
                    data: $input_select_com_tipo_producto,
                    header: $header, ws: $ws
                );
            }

            $this->inputs->input_select_com_tipo_producto = $input_select_com_tipo_producto;
        }

        if ($this->aplica_relacion_agentes) {
//        if (false) {
            $modelo_com_agente = new com_agente(link: $this->link);
            $filtro_input_select_agente_asesor = [
                'com_agente.com_tipo_agente_id' => 2,
            ];
            $filtro_input_select_agente_operador = [
                'com_agente.com_tipo_agente_id' => 1,
            ];
            $columnas_input_select_agente_asesor = [
                'com_agente_id','com_agente_descripcion_select',
            ];

            $input_select_agente_asesor = $this->html->select_catalogo(cols: 12, con_registros: true, id_selected: -1,
                modelo: $modelo_com_agente, columns_ds: $columnas_input_select_agente_asesor,
                disabled: false, filtro: $filtro_input_select_agente_asesor, label: 'Asesor',
                name: 'com_agente_asesor_id',
            );
            if(errores::$error) {
                return $this->retorno_error(
                    mensaje: 'Error al generar input_select_agente_asesor',
                    data: $input_select_agente_asesor,
                    header: $header, ws: $ws
                );
            }

            $input_select_agente_operador = $this->html->select_catalogo(cols: 12, con_registros: true, id_selected: -1,
                modelo: $modelo_com_agente, columns_ds: $columnas_input_select_agente_asesor,
                disabled: false, filtro: $filtro_input_select_agente_operador, label: 'Operador',
                name: 'com_agente_operador_id',
            );
            if(errores::$error) {
                return $this->retorno_error(
                    mensaje: 'Error al generar input_select_agente_operador',
                    data: $input_select_agente_operador,
                    header: $header, ws: $ws
                );
            }

            $ids = [];
            if (isset($this->conf_generales->grupo_ids_puede_select_asesores)) {
                $ids  = $this->conf_generales->grupo_ids_puede_select_asesores;
            }

            $grupo_id = (int) $_SESSION['grupo_id'];

            if (in_array($grupo_id, $ids)) {
                $this->inputs->input_select_agente_asesor = $input_select_agente_asesor;
            }

            $this->inputs->input_select_agente_operador = $input_select_agente_operador;

        }

        return $r_alta;
    }

    public function alta_bd(bool $header, bool $ws = false): array|stdClass
    {
        if (isset($_POST['fc_layout_nom_id'])){
            $temporal_id = (int)$_POST['fc_layout_nom_id'];
            if ($temporal_id !== -1 && $temporal_id !== 0) {
                $fc_layout_nom_id = $temporal_id;
            }
            unset($_POST['fc_layout_nom_id']);
        }

        if (isset($_POST['com_agente_operador_id'])){
            $temporal_id = (int)$_POST['com_agente_operador_id'];
            if ($temporal_id !== -1 && $temporal_id !== 0) {
                $com_agente_operador_id = $temporal_id;
            }
            unset($_POST['com_agente_operador_id']);
        }

        if (isset($_POST['com_agente_asesor_id'])){
            $temporal_id = (int)$_POST['com_agente_asesor_id'];
            if ($temporal_id !== -1 && $temporal_id !== 0) {
                $com_agente_asesor_id = $temporal_id;
            }
            unset($_POST['com_agente_asesor_id']);
        }

        $r_alta = parent::alta_bd(header: false, ws: $ws);
        if (errores::$error) {
            return $this->retorno_error(
                mensaje: 'Error al guardar', data: $r_alta, header: $header, ws: $ws);
        }

        $fc_factura_id = $r_alta->registro_id;

        if (isset($com_agente_operador_id)) {
            $rs = (new com_agente($this->link))->asigna_agente_operador_a_factura(
                agente_operador_id: $com_agente_operador_id,
                factura_id: $fc_factura_id,
            );
            if (errores::$error) {
                return $this->retorno_error(
                    mensaje: 'Error al asignar operador a la factura',
                    data: $rs, header: $header, ws: $ws
                );
            }
        }

        if (isset($com_agente_asesor_id)) {
            $rs = (new com_agente($this->link))->asigna_agente_asesor_a_factura(
                agente_asesor_id: $com_agente_asesor_id,
                factura_id: $fc_factura_id,
            );
            if (errores::$error) {
                return $this->retorno_error(
                    mensaje: 'Error al asignar asesor a la factura',
                    data: $rs, header: $header, ws: $ws
                );
            }
        }

        if (isset($fc_layout_nom_id)) {
            $rs = (new fc_layout_factura($this->link))->relaciona_factura_con_layout(
                fc_factura_id: $fc_factura_id,
                fc_layout_nom_id: $fc_layout_nom_id,
            );
            if (errores::$error) {
                return $this->retorno_error(
                    mensaje: 'Error en relaciona_layout_con_factura',
                    data: $rs, header: $header, ws: $ws
                );
            }
        }

        $link = "index.php?seccion=fc_factura&accion=modifica&registro_id={$fc_factura_id}";
        $link .= "&adm_menu_id=44&session_id={$_GET['session_id']}";

        header("Location: " . $link);
        exit;
    }

    public function alta_partida_bd(bool $header, bool $ws = false)
    {
        $this->modelo_entidad = $this->modelo;
        $this->modelo_partida = new fc_partida(link: $this->link);
        $this->modelo_predial = new fc_cuenta_predial(link: $this->link);
        $this->modelo_relacion = new fc_relacion(link: $this->link);
        $this->modelo_relacionada = new fc_factura_relacionada(link: $this->link);
        $this->modelo_retencion = new fc_retenido(link: $this->link);
        $this->modelo_traslado = new fc_traslado(link: $this->link);
        $this->modelo_uuid_ext = new fc_uuid_fc(link: $this->link);


        $r_alta_partida = parent::alta_partida_bd($header, $ws); // TODO: Change the autogenerated stub
        if (errores::$error) {
            return $this->retorno_error(mensaje: 'Error al insertar', data: $r_alta_partida, header: $header, ws: $ws);
        }

        return $r_alta_partida;

    }

    public function asigna_layout_nom(bool $header, bool $ws = false)
    {
        $fc_factura_id = $this->registro_id;
        $fc_factura_modelo = new fc_factura(link: $this->link);
        $fc_factura_modelo->registro_id = $fc_factura_id;
        $fc_factura_data = $fc_factura_modelo->obten_data();
        if (errores::$error) {
            return $this->retorno_error(
                mensaje: 'Error al obtener datos de la factura',
                data: $fc_factura_data,
                header: $header, ws: $ws
            );
        }

        if ($fc_factura_data['fc_factura_etapa'] !== 'TIMBRADO') {
            return $this->retorno_error(
                mensaje: 'Error, no se puede relacionar una factura no timbrada',
                data: [],
                header: $header, ws: $ws
            );
        }

        if ($fc_factura_data['fc_factura_asignado_fc_layout'] === 'activo' && (float)$fc_factura_data['fc_factura_monto_por_asignar'] == 0) {
            return $this->retorno_error(
                mensaje: 'Error, esta factura ya no se puede relacionar',
                data: [],
                header: $header, ws: $ws
            );
        }

        $monto = $fc_factura_data['fc_factura_total'];
        $fmt = new NumberFormatter('es_MX', NumberFormatter::CURRENCY);
        $monto_formateado = $fmt->formatCurrency($monto, 'MXN');

        $this->descripcion_fc_factura = "{$fc_factura_data['fc_factura_folio']} {$fc_factura_data['com_cliente_descripcion_select']} $monto_formateado";

        $filtro = [
            'fc_layout_factura.fc_factura_id' => $fc_factura_id,
        ];

        $rs1 = (new fc_layout_factura($this->link))->filtro_and(filtro: $filtro);
        if(errores::$error){
            return $this->retorno_error(
                mensaje: 'Error al buscar registro fc_layout_factura',
                data: $rs1,
                header: $header, ws: $ws);
        }

        if ($rs1->n_registros > 0) {
            $d = $rs1->registros[0];
            $this->layout_asignado = "Id:{$d['fc_layout_nom_id']} Descripcion:{$d['fc_layout_nom_descripcion']}";
        }

        $link = "index.php?seccion=fc_factura&accion=asigna_layout_nom_bd&registro_id={$this->registro_id}&session_id={$_GET['session_id']}";
        $this->link_asigna_layout_bd = $link;

        $com_sucursal_id = $fc_factura_data['fc_factura_com_sucursal_id'];

        $this->inputs = new stdClass();

        $modelo_fc_layout_nom = new fc_layout_nom(link: $this->link);
        $columnas_input_select_layout_nom = [
            'fc_layout_nom_id','fc_layout_nom_descripcion',
        ];

        $registros = $modelo_fc_layout_nom->obten_registros_relacionables(com_sucursal_id: $com_sucursal_id);
        if(errores::$error) {
            return $this->retorno_error(
                mensaje: 'Error al obten_registros_relacionables',
                data: $registros,
                header: $header, ws: $ws
            );
        }

        $input_select_layout_nom = $this->html->select_catalogo(cols: 12, con_registros: false, id_selected: -1,
            modelo: $modelo_fc_layout_nom, columns_ds: $columnas_input_select_layout_nom,
            disabled: false, filtro: [], label: 'Layout',name: 'fc_layout_nom_id',
            registros: $registros, required: true
        );
        if(errores::$error) {
            return $this->retorno_error(
                mensaje: 'Error al generar $input_select_layout_nom',
                data: $input_select_layout_nom,
                header: $header, ws: $ws
            );
        }

        $this->inputs->input_select_layout_nom = $input_select_layout_nom;


        return [];
    }
    public function asigna_layout_nom_bd(bool $header, bool $ws = false)
    {
        $fc_factura_id = $_POST['fc_factura_id'];
        $fc_layout_nom_id = $_POST['fc_layout_nom_id'];

        $rs = (new fc_layout_factura($this->link))->relaciona_factura_con_layout(
            fc_factura_id: $fc_factura_id,
            fc_layout_nom_id: $fc_layout_nom_id,
        );
        if(errores::$error) {
            return $this->retorno_error(
                mensaje: 'Error al relaciona_factura_con_layout',
                data: $rs,
                header: $header, ws: $ws
            );
        }

        $_SESSION['exito'][]['mensaje'] = "fc_layout_nom_id={$fc_layout_nom_id} asignada correctamente al fc_factura_id={$fc_factura_id}";
        $link = "index.php?seccion=fc_factura&accion=ver_relaciones&adm_menu_id=44";
        $link .= "&registro_id={$fc_factura_id}";
        $link .= "&session_id={$_GET['session_id']}";
        header("Location: " . $link);
        exit;
    }

    public function calcula_comision(bool $header, bool $ws = false)
    {
        $fc_factura_id = $this->registro_id;
        $nuevo_porcentaje_comision = $this->modelo->recalcula_porcentaje_comision_cliente(fc_factura_id: $fc_factura_id);
        if (errores::$error) {
            return $this->retorno_error(
                mensaje: 'Error en recalcula_porcentaje_comision_cliente',
                data: $nuevo_porcentaje_comision,
                header: $header,
                ws: $ws
            );
        }

        $_SESSION['exito'][]['mensaje'] = "Recalculo de comisión del cliente realizado correctamente.";
        $link = "index.php?seccion=fc_factura&accion=lista&adm_menu_id=44";
        $link .= "&session_id={$_GET['session_id']}";
        header("Location: " . $link);
        exit;

    }

    public function cancela(bool $header, bool $ws = false)
    {
        $this->modelo_entidad = new fc_factura(link: $this->link);
        $r_template = parent::cancela($header, $ws);
        if (errores::$error) {
            return $this->retorno_error(mensaje: 'Error al generar template', data: $r_template, header: $header, ws: $ws);
        }

        $usuario_id = _prefactura_acceso::usuario_sesion();
        $correccion = new _factura_correccion($this->link, $usuario_id);
        try {
            $requiere_revision = $correccion->requiere_revision((int)$this->registro_id);
            $estado = $requiere_revision ? $correccion->estado((int)$this->registro_id) : null;
            $url_revision = '';
            if ($requiere_revision) {
                $prefactura_id = $correccion->prefactura_id((int)$this->registro_id);
                $acceso = new _prefactura_acceso($this->link, $usuario_id);
                if ($prefactura_id !== null && $acceso->permisos()['enviar_validacion']) {
                    $url_revision = _revision_factura_presentacion::url(
                        'enviar_validacion', $prefactura_id, (string)$this->session_id,
                        ['factura_id' => (int)$this->registro_id]
                    ).'&correccion_fiscal=1';
                }
            }
            $motivos = $requiere_revision ? [] : array_column($correccion->motivos(), 'id', 'codigo');
        } catch (Throwable) {
            return $this->retorno_error(mensaje: 'No se pudo comprobar la revisión de la corrección fiscal.',
                data: [], header: $header, ws: $ws);
        }

        $this->correccion_cancelacion = [
            'requiere_revision' => $requiere_revision,
            'estado' => $estado['estado'] ?? '',
            'motivo_aprobado_id' => ($estado['estado'] ?? '') === 'aprobada' ? (int)$estado['motivo_id'] : 0,
            'motivo_aprobado_descripcion' => (string)($estado['motivo_descripcion'] ?? ''),
            'motivo_sustitucion_id' => (int)($motivos['01'] ?? 0),
            'uuid_sustitucion' => (string)($estado['uuid_sustitucion'] ?? ''),
            'url_revision' => $url_revision,
        ];
        return $r_template;
    }

    public function cancela_bd(bool $header, bool $ws = false): array|stdClass
    {
        $motivo_id = filter_var($_POST['cat_sat_motivo_cancelacion_id'] ?? null, FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]);
        $uuid_sustitucion = $_POST['uuid_sustitucion'] ?? null;
        if ($motivo_id === false || ($uuid_sustitucion !== null && !is_string($uuid_sustitucion))) {
            return $this->retorno_error(mensaje: 'Revisa el motivo de cancelación y el UUID del CFDI sustituto.',
                data: [], header: $header, ws: $ws);
        }

        $retorno = '';
        if ($header) {
            $retorno = (new actions())->retorno_alta_bd(link: $this->link, registro_id: $this->registro_id,
                seccion: $this->tabla, siguiente_view: 'lista');
            if (errores::$error) {
                return $this->retorno_error(mensaje: 'Error al generar el enlace de retorno.',
                    data: $retorno, header: $header, ws: $ws);
            }
        }

        $this->modelo_entidad = new fc_factura(link: $this->link);
        $this->modelo_cancelacion = new fc_cancelacion(link: $this->link);
        $this->modelo_cancelacion->asigna_uuid_sustitucion($uuid_sustitucion);
        $this->modelo_etapa = new fc_factura_etapa(link: $this->link);

        $this->link->beginTransaction();

        if ($this->aplica_relacion_layout_factura) {
            try {
                (new _factura_correccion($this->link, _prefactura_acceso::usuario_sesion()))->bloquear_circuito();
            } catch (Throwable) {
                $this->link->rollBack();
                return $this->retorno_error(mensaje: 'No se pudo comprobar la autorización de cancelación.',
                    data: [], header: $header, ws: $ws);
            }
            $fc_layout_factura_modelo = new fc_layout_factura(link: $this->link);
            $rs = $fc_layout_factura_modelo->elimina_con_factura_id(fc_factura_id: $this->registro_id);
            if (errores::$error) {
                $this->link->rollBack();
                return $this->retorno_error(
                    mensaje: 'Error al eliminar las relaciones de la factura',
                    data: $rs,
                    header: $header,
                    ws: $ws
                );
            }
        }

        $r_cancela_bd = $this->modelo_entidad->cancela_bd(cat_sat_motivo_cancelacion_id: $motivo_id,
            modelo_cancelacion: $this->modelo_cancelacion, modelo_etapa: $this->modelo_etapa,
            registro_id: $this->registro_id);
        if (errores::$error) {
            $this->link->rollBack();
            return $this->retorno_error(mensaje: 'Error al cancelar', data: $r_cancela_bd, header: $header, ws: $ws);
        }

        $this->link->commit();
        if ($header) {
            header('Location:'.$retorno);
            exit;
        }
        if ($ws) {
            header('Content-Type: application/json');
            echo json_encode($r_cancela_bd, JSON_THROW_ON_ERROR);
            exit;
        }
        return $r_cancela_bd;
    }

    public function correo(bool $header, bool $ws = false): array|stdClass
    {
        $this->modelo_entidad = new fc_factura(link: $this->link);
        $this->modelo_email = new fc_email(link: $this->link);

        $r_template = parent::correo($header, $ws); // TODO: Change the autogenerated stub
        if (errores::$error) {
            return $this->retorno_error(mensaje: 'Error al generar template', data: $r_template, header: $header, ws: $ws);
        }

        return $r_template;
    }


    public function descarga_xml(bool $header, bool $ws = false)
    {
        $this->modelo_documento = new fc_factura_documento(link: $this->link);

        $r_template = parent::descarga_xml($header, $ws); // TODO: Change the autogenerated stub
        if (errores::$error) {
            return $this->retorno_error(mensaje: 'Error al generar template', data: $r_template, header: $header, ws: $ws);
        }

        return $r_template;
    }

    public function descargar_por_separado(bool $header, bool $ws = false): array|stdClass
    {
        return $this->datos_descarga_por_separado(header: $header, ws: $ws);
    }


    public function duplica(bool $header, bool $ws = false)
    {
        $this->modelo_entidad = new fc_factura(link: $this->link);
        $this->modelo_partida = new fc_partida(link: $this->link);
        $this->modelo_retencion = new fc_retenido(link: $this->link);
        $this->modelo_traslado = new fc_traslado(link: $this->link);


        $r_duplica = parent::duplica(header: $header, ws: $ws); // TODO: Change the autogenerated stub
        if (errores::$error) {
            return $this->retorno_error(mensaje: 'Error al r_duplica', data: $r_duplica, header: $header, ws: $ws);
        }

        return $r_duplica;
    }

    public function elimina_sin_restriccion(bool $header, bool $ws = false)
    {

        $this->modelo_entidad = new fc_factura(link: $this->link);
        $this->modelo_entidad->valida_restriccion = false;


        $r_elimina_bd = parent::elimina_sin_restriccion(header: $header, ws: $ws); // TODO: Change the autogenerated stub
        if (errores::$error) {
            return $this->retorno_error(mensaje: 'Error al r_elimina_bd', data: $r_elimina_bd, header: $header, ws: $ws);
        }

        return $r_elimina_bd;

    }

    public function elimina_relacion(bool $header, bool $ws = false)
    {
        $this->link->beginTransaction();
        $fc_layout_factura_id = $this->registro_id;
        $fc_layout_factura_modelo = new fc_layout_factura(link: $this->link);
        $rs = $fc_layout_factura_modelo->elimina_relacion_con_registro_id(fc_layout_factura_id: $fc_layout_factura_id);
        if (errores::$error) {
            $this->link->rollBack();
            return $this->retorno_error(
                mensaje: 'Error al eliminar relacion',
                data: $rs,
                header: $header,
                ws: $ws
            );
        }
        $fc_factura_id = $rs['fc_factura_id'];

        $this->link->commit();

        header("Location: " . $_SERVER['HTTP_REFERER']);
        exit;

    }

    public function envia_cfdi(bool $header, bool $ws = false)
    {
        $this->modelo_email = new fc_email(link: $this->link);
        $this->modelo_notificacion = new fc_notificacion(link: $this->link);
        $this->modelo_etapa = new fc_factura_etapa(link: $this->link);
        $this->modelo_documento = new fc_factura_documento(link: $this->link);

        $r_envia = parent::envia_cfdi($header, $ws); // TODO: Change the autogenerated stub
        if (errores::$error) {
            return $this->retorno_error(mensaje: 'Error al enviar', data: $r_envia, header: $header, ws: $ws);
        }

        return $r_envia;

    }

    final public function es_plantilla(bool $header, bool $ws): array|stdClass
    {
        $this->modelo_entidad = new fc_factura(link: $this->link);

        $r_upd = parent::es_plantilla(header: $header, ws: $ws); // TODO: Change the autogenerated stub
        if (errores::$error) {
            return $this->retorno_error(mensaje: 'Error al actualizar', data: $r_upd, header: $header, ws: $ws);
        }
        return $r_upd;
    }

    public function exportar_documentos(bool $header, bool $ws = false)
    {

        $this->modelo_traslado = new fc_traslado(link: $this->link);
        $this->modelo_relacion = new fc_relacion(link: $this->link);
        $this->modelo_relacionada = new fc_factura_relacionada(link: $this->link);
        $this->modelo_retencion = new fc_retenido(link: $this->link);
        $this->modelo_predial = new fc_cuenta_predial(link: $this->link);
        $this->modelo_partida = new fc_partida(link: $this->link);
        $this->modelo_entidad = new fc_factura(link: $this->link);
        $this->modelo_documento = new fc_factura_documento(link: $this->link);
        $this->modelo_sello = new fc_cfdi_sellado(link: $this->link);
        $this->modelo_uuid_ext = new fc_uuid_fc(link: $this->link);

        $r_template = parent::exportar_documentos(header: $header, ws: $ws); // TODO: Change the autogenerated stub
        if (errores::$error) {
            return $this->retorno_error(mensaje: 'Error al insertar relacion', data: $r_template, header: $header, ws: $ws);
        }
        return $r_template;
    }

    public function fc_factura_relacionada_alta_bd(bool $header, bool $ws = false)
    {

        $this->modelo_relacion = new fc_relacion(link: $this->link);
        $this->modelo_entidad = new fc_factura(link: $this->link);
        $this->modelo_relacionada = new fc_factura_relacionada(link: $this->link);
        $this->modelo_uuid_ext = new fc_uuid_fc(link: $this->link);

        $r_alta = parent::fc_factura_relacionada_alta_bd($header, $ws); // TODO: Change the autogenerated stub
        if (errores::$error) {
            return $this->retorno_error(mensaje: 'Error al insertar relacion', data: $r_alta, header: $header, ws: $ws);
        }
        return $r_alta;

    }

    public function fc_relacion_alta_bd(bool $header, bool $ws = false)
    {
        $this->modelo_entidad = new fc_factura(link: $this->link);
        $this->modelo_relacion = new fc_relacion(link: $this->link);

        $r_alta = parent::fc_relacion_alta_bd($header, $ws); // TODO: Change the autogenerated stub
        if (errores::$error) {
            return $this->retorno_error(mensaje: 'Error al insertar relacion', data: $r_alta, header: $header, ws: $ws);
        }
        return $r_alta;
    }

    public function genera_pdf(bool $header, bool $ws = false,  bool $descarga = true, bool $guarda = false)
    {
        $this->modelo_documento = (new fc_factura_documento(link: $this->link));
        $this->modelo_entidad = $this->modelo;
        $this->modelo_partida = (new fc_partida(link: $this->link));
        $this->modelo_predial = (new fc_cuenta_predial(link: $this->link));
        $this->modelo_relacion = (new fc_relacion(link: $this->link));
        $this->modelo_relacionada = (new fc_factura_relacionada(link: $this->link));
        $this->modelo_retencion = (new fc_retenido(link: $this->link));
        $this->modelo_sello = (new fc_cfdi_sellado(link: $this->link));
        $this->modelo_traslado = (new fc_traslado(link: $this->link));
        $this->modelo_uuid_ext = (new fc_uuid_fc(link: $this->link));


        $r_genera = parent::genera_pdf($header, $ws, $descarga, $guarda); // TODO: Change the autogenerated stub
        if (errores::$error) {
            return $this->retorno_error(mensaje: 'Error al generar pdf', data: $r_genera, header: $header, ws: $ws);
        }
        return $r_genera;
    }

    public function genera_xml(bool $header, bool $ws = false)
    {
        $this->modelo_entidad = new fc_factura(link: $this->link);
        $this->modelo_documento = new fc_factura_documento(link: $this->link);
        $this->modelo_etapa = new fc_factura_etapa(link: $this->link);
        $this->modelo_partida = new fc_partida(link: $this->link);
        $this->modelo_predial = new fc_cuenta_predial(link: $this->link);
        $this->modelo_relacion = new fc_relacion(link: $this->link);
        $this->modelo_relacionada = new fc_factura_relacionada(link: $this->link);
        $this->modelo_retencion = new fc_retenido(link: $this->link);
        $this->modelo_traslado = new fc_traslado(link: $this->link);
        $this->modelo_uuid_ext = new fc_uuid_fc(link: $this->link);


        $r_xml = parent::genera_xml($header, $ws); // TODO: Change the autogenerated stub
        if (errores::$error) {
            return $this->retorno_error(mensaje: 'Error al generar xml', data: $r_xml, header: $header, ws: $ws);
        }
        return $r_xml;
    }

    public function inserta_factura_plantilla_bd(bool $header, bool $ws = false): array|string
    {

        $this->modelo_entidad = $this->modelo;
        $this->modelo_partida = (new fc_partida(link: $this->link));
        $this->modelo_traslado = (new fc_traslado(link: $this->link));
        $this->modelo_retencion = (new fc_retenido(link: $this->link));

        $r_alta = parent::inserta_factura_plantilla_bd(header: $header, ws: $ws); // TODO: Change the autogenerated stub
        if (errores::$error) {
            return $this->retorno_error(mensaje: 'Error al generar template', data: $r_alta, header: $header, ws: $ws);
        }

        return $r_alta;
    }

    public function modifica(bool $header, bool $ws = false): array|stdClass
    {
        $this->ctl_partida = new controlador_fc_partida(link: $this->link);
        $this->modelo_entidad = $this->modelo;
        $this->modelo_partida = (new fc_partida(link: $this->link));
        $this->modelo_retencion = (new fc_retenido(link: $this->link));
        $this->modelo_traslado = (new fc_traslado(link: $this->link));
        $this->modelo_email = (new fc_email(link: $this->link));


        $r_modifica = parent::modifica(header: $header, ws: $ws); // TODO: Change the autogenerated stub
        if (errores::$error) {
            return $this->retorno_error(mensaje: 'Error al generar template', data: $r_modifica, header: $header, ws: $ws);
        }

        return $r_modifica;
    }

    public function modifica_partida_bd(bool $header, bool $ws = false): array|stdClass
    {

        $this->modelo_partida = new fc_partida(link: $this->link);
        $this->modelo_entidad = new fc_factura(link: $this->link);
        $this->modelo_predial = new fc_cuenta_predial(link: $this->link);

        $r_modifica = parent::modifica_partida_bd(header: $header, ws: $ws); // TODO: Change the autogenerated stub
        if (errores::$error) {

            return $this->retorno_error(mensaje: 'Error al modificar', data: $r_modifica, header: $header, ws: $ws);
        }

        return $r_modifica;

    }

    public function relaciones(bool $header, bool $ws = false)
    {
        $this->modelo_partida = new fc_partida(link: $this->link);
        $this->modelo_entidad = new fc_factura(link: $this->link);
        $this->modelo_retencion = new fc_retenido(link: $this->link);
        $this->modelo_traslado = new fc_traslado(link: $this->link);
        $this->modelo_relacion = new fc_relacion(link: $this->link);
        $this->modelo_relacionada = new fc_factura_relacionada(link: $this->link);
        $this->modelo_etapa = new fc_factura_etapa(link: $this->link);
        $this->modelo_uuid_ext = new fc_uuid_fc(link: $this->link);

        $r_modifica = parent::relaciones($header, $ws); // TODO: Change the autogenerated stub
        if (errores::$error) {
            return $this->retorno_error(mensaje: 'Error al generar template', data: $r_modifica, header: $header, ws: $ws);
        }

        return $r_modifica;
    }

    public function timbra_xml(bool $header, bool $ws = false): array|stdClass
    {
        // Un marcador inválido también debe terminar aquí, nunca caer en un timbrado real.
        if (array_key_exists('recuperacion_operacion', $_POST) || array_key_exists('recuperacion_operacion', $_GET)) {
            $this->respuesta_recuperacion_timbrado();
        }

        $this->modelo_entidad = $this->modelo;
        $this->modelo_documento = new fc_factura_documento(link: $this->link);
        $this->modelo_etapa = new fc_factura_etapa(link: $this->link);
        $this->modelo_partida = new fc_partida(link: $this->link);
        $this->modelo_predial = new fc_cuenta_predial(link: $this->link);
        $this->modelo_relacion = new fc_relacion(link: $this->link);
        $this->modelo_relacionada = new fc_factura_relacionada(link: $this->link);
        $this->modelo_retencion = new fc_retenido(link: $this->link);
        $this->modelo_sello = new fc_cfdi_sellado(link: $this->link);
        $this->modelo_traslado = new fc_traslado(link: $this->link);
        $this->modelo_uuid_ext = new fc_uuid_fc(link: $this->link);

        $r_timbra = parent::timbra_xml(header: $header, ws: $ws);
        if (is_array($r_timbra) && isset($r_timbra['bloqueo_revision'])) {
            return _timbrado_bloqueo_presentacion::responder(
                $r_timbra['bloqueo_revision'], $header, $ws, $this->session_id
            );
        }
        if (errores::$error) {
            return $this->retorno_error(mensaje: 'Error al timbrar', data: $r_timbra, header: $header,
                ws: $ws, class: __CLASS__, file: __FILE__, function: __FUNCTION__, line: __LINE__);
        }

        $rs = (new fc_factura(link: $this->link))->actualiza_agente_operacion_en_fc_factura(
            fc_factura_id: $this->registro_id,
            campo: 'agente_operacion_timbrado_id',
        );

        return $r_timbra;

    }

    public function ver_relaciones(bool $header, bool $ws = false)
    {
        $fc_factura_id = $this->registro_id;

        $info = $this->modelo->obtener_registro_de_relaciones(factura_id: $fc_factura_id);
        if (errores::$error) {
            return $this->retorno_error(
                mensaje: 'Error al obtener informacion de las relaciones',
                data: $info,
                header: $header,
                ws: $ws
            );
        }

        $this->info_relaciones = $info;
    }

    public function verifica_cancelacion(bool $header, bool $ws = false)
    {

        $this->modelo_partida = new fc_partida(link: $this->link);
        $this->modelo_entidad = new fc_factura(link: $this->link);
        $this->modelo_retencion = new fc_retenido(link: $this->link);
        $this->modelo_traslado = new fc_traslado(link: $this->link);
        $this->modelo_etapa = new fc_factura_etapa(link: $this->link);


        $r_verifica = parent::verifica_cancelacion($header, $ws); // TODO: Change the autogenerated stub
        if (errores::$error) {
            return $this->retorno_error(mensaje: 'Error al timbrar', data: $r_verifica, header: $header, ws: $ws);
        }


        return $r_verifica;
    }

    public function exportar_xls(bool $header, bool $ws = false)
    {
        $nombre_hojas = array('Facturas');
        $keys_hojas = array();

        $registros = $this->result_fc_rpt();
        if (errores::$error) {
            return $this->retorno_error(mensaje: 'Error al obtener fc_facturas', data: $registros, header: $header, ws: $ws);
        }

        $ths = (new _table())->ths_array(adm_reporte_descripcion: 'Facturas');
        if (errores::$error) {
            return $this->errores->error(mensaje: 'Error al obtener ths', data: $ths);
        }

        $keys = array();
        foreach ($ths as $data_th) {
            $keys[] = $data_th['campo'];
        }

        $keys_hojas['Facturas'] = new stdClass();
        $keys_hojas['Facturas']->keys = $keys;
        $keys_hojas['Facturas']->registros = $registros->registros;


        $moneda = array();
        $totales_hoja = new stdClass();
        $totales_hoja->Facturas = (array)$registros->totales;
        $xls = (new exportador())->genera_xls(header: $header, name: 'Facturas', nombre_hojas: $nombre_hojas,
            keys_hojas: $keys_hojas, path_base: $this->path_base, moneda: $moneda, totales_hoja: $totales_hoja);
        if (errores::$error) {
            return $this->retorno_error(mensaje: 'Error al obtener xls', data: $xls, header: $header, ws: $ws);
        }

    }

    private function result_fc_rpt(): array|stdClass
    {
        $result = new stdClass();
        $result->registros = array();
        $result->totales = array();

        $table = 'fc_factura';

        $filtro_rango = (new _filtros())->filtro_rango(table: $table);
        if (errores::$error) {
            return $this->errores->error(mensaje: 'Error al obtener filtro_rango', data: $filtro_rango);
        }

        $filtro_text = (new _filtros())->filtro_texto(table: $table);
        if (errores::$error) {
            return $this->errores->error(mensaje: 'Error al obtener filtro_texto', data: $filtro_text);
        }

        $columnas_totales[] = 'fc_factura_sub_total_base';
        $columnas_totales[] = 'fc_factura_total_descuento';
        $columnas_totales[] = 'fc_factura_total_traslados';
        $columnas_totales[] = 'fc_factura_total_retenciones';
        $columnas_totales[] = 'fc_factura_total';
        $result = (new fc_factura(link: $this->link))->filtro_and(
            columnas_totales: $columnas_totales, filtro: $filtro_text, filtro_rango: $filtro_rango);
        if (errores::$error) {
            return $this->errores->error(mensaje: 'Error al obtener fc_facturas', data: $result);
        }

        return $result;
    }

    public function valida_cep(bool $header, bool $ws = false)
    {
        $respuesta = $this->modelo->valida_cep(fecha: '07-01-2025',
            clave_rastreo: 'BNET01002501070038420534',
            insitucion_emisora: '40012', // CLIENTE
            insitucion_receptora: '40072', // EMPRESA
            cuenta: '072534012102254615',
            monto: '43389.21',
            receptor_participante: '1');
        if (errores::$error) {
            return $this->retorno_error(mensaje: 'Error al ejecutar la validación CEP', data: $respuesta, header: $header, ws: $ws);
        }

        return $respuesta;
    }

    public function filtro_and(bool $header, bool $ws): array
    {
        if (!isset($_POST['com_sucursal_id'])) {
            return $this->retorno_error('Error $_POST[com_sucursal_id] debe existir', $_POST, $header, $ws);
        }

        $rs = $this->modelo->obtener_facturas_con_sucursal(com_sucursal_id: $_POST['com_sucursal_id']);
        if (errores::$error) {
            return $this->retorno_error(
                mensaje: 'Error al obtener_facturas_con_sucursal',
                data: $rs, header: $header, ws: $ws
            );
        }

        ob_clean();
        header('Content-Type: application/json');
        $registros = $rs;
        echo json_encode($registros);
        exit;
    }
}
