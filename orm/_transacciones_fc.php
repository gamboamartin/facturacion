<?php

namespace gamboamartin\facturacion\models;

use base\orm\modelo;
use config\generales;
use config\pac;
use gamboamartin\cat_sat\models\_validacion;
use gamboamartin\cat_sat\models\cat_sat_forma_pago;
use gamboamartin\cat_sat\models\cat_sat_metodo_pago;
use gamboamartin\cat_sat\models\cat_sat_moneda;
use gamboamartin\cat_sat\models\cat_sat_regimen_fiscal;
use gamboamartin\cat_sat\models\cat_sat_tipo_de_comprobante;
use gamboamartin\cat_sat\models\cat_sat_uso_cfdi;
use gamboamartin\comercial\models\com_sucursal;
use gamboamartin\comercial\models\com_tipo_cambio;
use gamboamartin\comercial\models\com_tmp_prod_cs;
use gamboamartin\direccion_postal\models\dp_calle_pertenece;
use gamboamartin\documento\models\doc_documento;
use gamboamartin\documento\models\doc_extension_permitido;
use gamboamartin\errores\errores;
use gamboamartin\plugins\files;
use gamboamartin\proceso\models\pr_proceso;
use gamboamartin\xml_cfdi_4\cfdis;
use gamboamartin\xml_cfdi_4\timbra;
use PDO;
use stdClass;


class _transacciones_fc extends modelo
{

    public _etapa $modelo_etapa;
    protected _data_mail $modelo_email;
    protected _doc $modelo_documento;

    protected _relacionada $modelo_relacionada;
    protected _relacion $modelo_relacion;

    protected _data_impuestos $modelo_traslado;
    protected _data_impuestos $modelo_retencion;
    protected _partida $modelo_partida;
    protected _sellado  $modelo_sello;
    protected _notificacion  $modelo_notificacion;

    protected _uuid_ext $modelo_uuid_ext;

    public bool $valida_restriccion = true;

    protected string $key_fc_id = '';

    public function __construct(PDO $link, string $tabla, array $columnas_extra,
                                bool $valida_atributos_criticos = true)
    {
        $columnas = array($tabla => false, 'fc_csd' => $tabla, 'cat_sat_forma_pago' => $tabla,
            'cat_sat_metodo_pago' => $tabla, 'cat_sat_moneda' => $tabla, 'com_tipo_cambio' => $tabla,
            'cat_sat_uso_cfdi' => $tabla, 'cat_sat_tipo_de_comprobante' => $tabla, 'cat_sat_regimen_fiscal' => $tabla,
            'com_sucursal' => $tabla, 'com_cliente' => 'com_sucursal', 'dp_calle_pertenece' => $tabla,
            'dp_calle' => 'dp_calle_pertenece', 'dp_colonia_postal' => 'dp_calle_pertenece',
            'dp_colonia' => 'dp_colonia_postal', 'dp_cp' => 'dp_colonia_postal', 'dp_municipio' => 'dp_cp',
            'dp_estado' => 'dp_municipio', 'dp_pais' => 'dp_estado', 'org_sucursal' => 'fc_csd',
            'org_empresa' => 'org_sucursal','com_tipo_cliente'=>'com_cliente', 'com_tipo_producto'=> $tabla);

        $renombres['cat_sat_tipo_persona_cliente']['nombre_original'] = 'cat_sat_tipo_persona';
        $renombres['cat_sat_tipo_persona_cliente']['enlace'] = 'com_cliente';
        $renombres['cat_sat_tipo_persona_cliente']['key'] = 'id';
        $renombres['cat_sat_tipo_persona_cliente']['key_enlace'] = 'cat_sat_tipo_persona_id';

        $renombres['cat_sat_tipo_persona_empresa']['nombre_original'] = 'cat_sat_tipo_persona';
        $renombres['cat_sat_tipo_persona_empresa']['enlace'] = 'org_empresa';
        $renombres['cat_sat_tipo_persona_empresa']['key'] = 'id';
        $renombres['cat_sat_tipo_persona_empresa']['key_enlace'] = 'cat_sat_tipo_persona_id';

        $renombres['cat_sat_regimen_fiscal_cliente']['nombre_original'] = 'cat_sat_regimen_fiscal';
        $renombres['cat_sat_regimen_fiscal_cliente']['enlace'] = 'com_cliente';
        $renombres['cat_sat_regimen_fiscal_cliente']['key'] = 'id';
        $renombres['cat_sat_regimen_fiscal_cliente']['key_enlace'] = 'cat_sat_regimen_fiscal_id';

        $renombres['cat_sat_regimen_fiscal_empresa']['nombre_original'] = 'cat_sat_regimen_fiscal';
        $renombres['cat_sat_regimen_fiscal_empresa']['enlace'] = 'org_empresa';
        $renombres['cat_sat_regimen_fiscal_empresa']['key'] = 'id';
        $renombres['cat_sat_regimen_fiscal_empresa']['key_enlace'] = 'cat_sat_regimen_fiscal_id';


        $campos_view['fc_csd_id'] = array('type' => 'selects', 'model' => new fc_csd($link));
        $campos_view['cat_sat_forma_pago_id'] = array('type' => 'selects', 'model' => new cat_sat_forma_pago($link));
        $campos_view['cat_sat_metodo_pago_id'] = array('type' => 'selects', 'model' => new cat_sat_metodo_pago($link));
        $campos_view['cat_sat_moneda_id'] = array('type' => 'selects', 'model' => new cat_sat_moneda($link));
        $campos_view['com_tipo_cambio_id'] = array('type' => 'selects', 'model' => new com_tipo_cambio($link));
        $campos_view['cat_sat_uso_cfdi_id'] = array('type' => 'selects', 'model' => new cat_sat_uso_cfdi($link));
        $campos_view['cat_sat_tipo_de_comprobante_id'] = array('type' => 'selects', 'model' => new cat_sat_tipo_de_comprobante($link));
        $campos_view['dp_calle_pertenece_id'] = array('type' => 'selects', 'model' => new dp_calle_pertenece($link));
        $campos_view['cat_sat_regimen_fiscal_id'] = array('type' => 'selects', 'model' => new cat_sat_regimen_fiscal($link));
        $campos_view['com_sucursal_id'] = array('type' => 'selects', 'model' => new com_sucursal($link));

        $campos_view['folio'] = array('type' => 'inputs');
        $campos_view['serie'] = array('type' => 'inputs');
        $campos_view['version'] = array('type' => 'inputs');
        $campos_view['exportacion'] = array('type' => 'inputs');
        $campos_view['fecha'] = array('type' => 'dates');
        $campos_view['subtotal'] = array('type' => 'inputs');
        $campos_view['descuento'] = array('type' => 'inputs');
        $campos_view['impuestos_trasladados'] = array('type' => 'inputs');
        $campos_view['impuestos_retenidos'] = array('type' => 'inputs');
        $campos_view['total'] = array('type' => 'inputs');

        $campos_obligatorios = array('folio', 'fc_csd_id', 'cat_sat_forma_pago_id', 'cat_sat_metodo_pago_id',
            'cat_sat_moneda_id', 'com_tipo_cambio_id', 'cat_sat_uso_cfdi_id', 'cat_sat_tipo_de_comprobante_id',
            'dp_calle_pertenece_id', 'cat_sat_regimen_fiscal_id', 'com_sucursal_id', 'exportacion');

        $no_duplicados = array('codigo', 'descripcion_select', 'alias', 'codigo_bis');

        $atributos_criticos[] = 'total_descuento';
        $atributos_criticos[] = 'sub_total_base';
        $atributos_criticos[] = 'sub_total';
        $atributos_criticos[] = 'total_traslados';
        $atributos_criticos[] = 'total_retenciones';
        $atributos_criticos[] = 'aplica_saldo';
        $atributos_criticos[] = 'total';
        $atributos_criticos[] = 'monto_pago_nc';
        $atributos_criticos[] = 'monto_pago_cp';
        $atributos_criticos[] = 'saldo';
        $atributos_criticos[] = 'monto_saldo_aplicado';
        $atributos_criticos[] = 'folio_fiscal';
        $atributos_criticos[] = 'etapa';
        $atributos_criticos[] = 'es_plantilla';

        parent::__construct(link: $link, tabla: $tabla, campos_obligatorios: $campos_obligatorios, columnas: $columnas,
            campos_view: $campos_view, columnas_extra: $columnas_extra, no_duplicados: $no_duplicados,
            renombres: $renombres, atributos_criticos: $atributos_criticos,
            valida_atributos_criticos: $valida_atributos_criticos);


    }


    private function ajusta_traslado_exento(string $indice, array $registro, stdClass $value){
        if ($indice < 0) {
            return $this->error->error(
                mensaje: 'Error: el índice debe ser mayor o igual a 0',
                data: $indice,es_final: true
            );
        }

        if($value->tipo_factor === 'Exento'){
            $registro = $this->limpia_traslado_exento(indice: $indice,registro:  $registro);
            if (errores::$error) {
                return $this->error->error(mensaje: 'Error al limpiar registro', data: $registro);
            }

        }
        return $registro;
    }

    private function ajusta_traslados_exentos(array $registro){
        foreach ($registro['traslados'] as $indice=>$value){
            $registro = $this->ajusta_traslado_exento(indice: $indice,registro:  $registro,value:  $value);
            if (errores::$error) {
                return $this->error->error(mensaje: 'Error al limpiar registro', data: $registro);
            }
        }
        return $registro;

    }


    /**
     * @return array|stdClass
     */
    public function alta_bd(): array|stdClass
    {

        $keys = array('fc_csd_id');
        $valida = $this->validacion->valida_ids(keys: $keys, registro: $this->registro);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al validar registro', data: $valida);
        }


        $registro = $this->init_data_alta_bd(registro: $this->registro);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al inicializar registro', data: $registro);
        }

        if(!isset($registro['fecha'])){
            $registro['fecha'] = date('Y-m-d H:i:s');
        }

        $es_fecha = $this->validacion->valida_pattern(key:'fecha', txt: $registro['fecha']);
        if(errores::$error){
            return $this->error->error(mensaje: 'Error al validar fecha', data: $es_fecha);
        }
        if($es_fecha){
            $registro['fecha'] =  $registro['fecha'].' '.date('H:i:s');
        }

        $verifica = (new _validacion())->valida_metodo_pago(link: $this->link, registro: $registro);
        if(errores::$error){
            return $this->error->error(mensaje: 'Error al verifica registro', data: $verifica);
        }

        $this->registro = $registro;

        $r_alta_bd = parent::alta_bd(); // TODO: Change the autogenerated stub
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al dar de alta accion', data: $r_alta_bd);
        }

        $registro_fc = $this->registro(registro_id: $r_alta_bd->registro_id, retorno_obj: true);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener factura', data: $r_alta_bd);
        }

        $r_alta_fc_email = (new _email())->inserta_fc_emails(key_fc_id: $this->key_fc_id,
            modelo_email: $this->modelo_email, link: $this->link, registro_fc: $registro_fc);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al insertar correos', data: $r_alta_fc_email);
        }


        $r_alta_etapa = (new pr_proceso(link: $this->link))->inserta_etapa(adm_accion: __FUNCTION__, fecha: '',
            modelo: $this, modelo_etapa: $this->modelo_etapa, registro_id: $r_alta_bd->registro_id);
        if(errores::$error){
            return $this->error->error(mensaje: 'Error al insertar etapa', data: $r_alta_etapa);
        }


        return $r_alta_bd;
    }

    /**
     * Cancela una factura
     * @param int $cat_sat_motivo_cancelacion_id Motivo de cancelacion
     * @param _cancelacion $modelo_cancelacion Modelo para integrar la cancelacion
     * @param _etapa $modelo_etapa
     * @param int $registro_id Factura a cancelar
     * @return array|stdClass
     */
    public function cancela_bd(int $cat_sat_motivo_cancelacion_id, _cancelacion $modelo_cancelacion,
                               _etapa $modelo_etapa, int $registro_id): array|stdClass
    {
        if ($registro_id <= 0) {
            return $this->error->error(mensaje: 'El documento a cancelar debe existir.', data: []);
        }
        $propia = !$this->link->inTransaction();
        $punto = 'cancelacion_fc_'.bin2hex(random_bytes(6));
        $verifica_previa = $modelo_etapa->verifica_permite_transaccion;
        try {
            if ($propia) { $this->link->beginTransaction(); }
            else { $this->link->exec('SAVEPOINT '.$punto); }

            if ($modelo_cancelacion instanceof fc_cancelacion) {
                (new _factura_correccion($this->link, _prefactura_acceso::usuario_sesion()))->bloquear_circuito();
            }
            $validacion = $this->valida_cancelacion_bloqueada($modelo_cancelacion, $modelo_etapa, $registro_id);
            $resultado = errores::$error ? $validacion : $this->cancela_bd_con_bloqueo(
                $cat_sat_motivo_cancelacion_id, $modelo_cancelacion, $modelo_etapa, $registro_id);
            if (errores::$error) {
                if ($propia) { $this->link->rollBack(); }
                else {
                    $this->link->exec('ROLLBACK TO SAVEPOINT '.$punto);
                    $this->link->exec('RELEASE SAVEPOINT '.$punto);
                }
                return $resultado;
            }
            if ($propia) { $this->link->commit(); }
            else { $this->link->exec('RELEASE SAVEPOINT '.$punto); }
            return $resultado;
        } catch (\Throwable $error) {
            if ($this->link->inTransaction()) {
                if ($propia) { $this->link->rollBack(); }
                else {
                    $this->link->exec('ROLLBACK TO SAVEPOINT '.$punto);
                    $this->link->exec('RELEASE SAVEPOINT '.$punto);
                }
            }
            return $this->error->error(
                mensaje: 'No se pudo completar el registro de la cancelación. Verifica su estado antes de reintentar.',
                data: []);
        } finally {
            $modelo_etapa->verifica_permite_transaccion = $verifica_previa;
        }
    }

    /** Lecturas actuales bajo el bloqueo del documento; también con snapshot externo previo. */
    private function valida_cancelacion_bloqueada(_cancelacion $modelo_cancelacion, _etapa $modelo_etapa,
                                                  int $registro_id): array|bool
    {
        foreach ([$this->tabla, $this->key_id, $modelo_cancelacion->tabla, $modelo_etapa->tabla] as $nombre) {
            if (!preg_match('/^[a-z_][a-z0-9_]*$/D', $nombre)) {
                throw new \RuntimeException('Modelo de cancelación inválido.');
            }
        }
        $q = $this->link->prepare('SELECT etapa FROM `'.$this->tabla.'` WHERE id=? FOR UPDATE');
        if (!$q || !$q->execute([$registro_id])) {
            throw new \RuntimeException('No se pudo bloquear el documento.');
        }
        $documento = $q->fetch(PDO::FETCH_ASSOC);
        if (!$documento) {
            return $this->error->error(mensaje: 'El documento a cancelar no existe.', data: []);
        }
        if ($documento['etapa'] === 'CANCELADO') {
            return $this->error->error(
                mensaje: 'El documento ya tiene una cancelación registrada. No se enviará otra solicitud al PAC.',
                data: ['registro_id' => $registro_id]);
        }
        $tipo_api = _tipo_cfdi_api::tryFrom($this->tabla);
        if ($tipo_api !== null && _cancelacion_factura_api::existe_envio_api($this->link, $registro_id, $tipo_api)) {
            return $this->error->error(
                mensaje: 'La factura ya tiene una operación de cancelación. Consulta su estado antes de volver a solicitarla.',
                data: ['registro_id' => $registro_id]);
        }
        $q = $this->link->prepare('SELECT id FROM `'.$modelo_cancelacion->tabla.'` WHERE `'.
            $this->key_id.'`=? LIMIT 1 FOR UPDATE');
        if (!$q || !$q->execute([$registro_id])) {
            throw new \RuntimeException('No se pudo consultar la cancelación.');
        }
        if ($q->fetch(PDO::FETCH_ASSOC)) {
            return $this->error->error(
                mensaje: 'Ya existe una solicitud de cancelación registrada; verifica su estado antes de volver a enviarla.',
                data: ['registro_id' => $registro_id]);
        }
        $q = $this->link->prepare('SELECT e.id FROM `'.$modelo_etapa->tabla.'` e '.
            'JOIN pr_etapa_proceso p ON p.id=e.pr_etapa_proceso_id JOIN pr_etapa t ON t.id=p.pr_etapa_id '.
            'WHERE e.`'.$this->key_id.'`=? AND t.descripcion=? LIMIT 1 FOR UPDATE');
        if (!$q || !$q->execute([$registro_id, 'CANCELADO'])) {
            throw new \RuntimeException('No se pudo consultar el historial de cancelación.');
        }
        if ($q->fetch(PDO::FETCH_ASSOC)) {
            return $this->error->error(
                mensaje: 'El historial del documento ya registra una cancelación; verifica su estado antes de volver a enviarla.',
                data: ['registro_id' => $registro_id]);
        }
        return true;
    }

    private function cancela_bd_con_bloqueo(int $cat_sat_motivo_cancelacion_id, _cancelacion $modelo_cancelacion,
                                           _etapa $modelo_etapa, int $registro_id): array|stdClass
    {
        $fc_cancelacion_ins[$this->key_id] = $registro_id;
        $fc_cancelacion_ins['cat_sat_motivo_cancelacion_id'] = $cat_sat_motivo_cancelacion_id;

        $r_fc_cancelacion = $modelo_cancelacion instanceof fc_cancelacion
            ? $modelo_cancelacion->alta_con_documento_bloqueado(registro: $fc_cancelacion_ins)
            : $modelo_cancelacion->alta_registro(registro: $fc_cancelacion_ins);
        if(errores::$error){
            return $this->error->error(mensaje: 'Error al cancelar factura',data:  $r_fc_cancelacion);
        }

        $modelo_etapa->verifica_permite_transaccion = false;

        $r_alta_factura_etapa = (new pr_proceso(link: $this->link))->inserta_etapa(adm_accion: 'cancela_bd', fecha: '',
            modelo: $this, modelo_etapa: $modelo_etapa, registro_id: $registro_id);
        if(errores::$error){
            return $this->error->error(mensaje: 'Error al insertar etapa', data: $r_alta_factura_etapa);
        }

        return $r_fc_cancelacion;
    }

    /**
     * Carga un descuento nuevo a un descuento previo
     * @param float $descuento Descuento previo
     * @param _partida $modelo_partida
     * @param array $partida Partida a sumar descuento
     * @return float|array
     * @version 0.117.27
     */
    private function carga_descuento(float $descuento, _partida $modelo_partida, array $partida): float|array
    {
        if ($descuento < 0.0) {
            return $this->error->error(mensaje: 'Error el descuento previo no puede ser menor a 0', data: $descuento);
        }

        $key_partida_id = $modelo_partida->key_id;

        $keys = array($key_partida_id);
        $valida = $this->validacion->valida_ids(keys: $keys, registro: $partida);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al validar partida', data: $valida);
        }


        $descuento_nuevo = $this->descuento_partida(modelo_partida: $modelo_partida,
            registro_partida_id: $partida[$key_partida_id]);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener descuento', data: $descuento_nuevo);
        }
        return round($descuento + $descuento_nuevo, 2);
    }



    protected function data_factura(array $row_entidad): array|stdClass
    {
        if(count($row_entidad) === 0){
            return $this->error->error(mensaje: 'Error la factura pasada no tiene registros', data: $row_entidad);
        }

        $keys = array('conceptos');
        $valida = $this->validacion->valida_existencia_keys(keys: $keys,registro:  $row_entidad);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al valida row_entidad', data: $valida);
        }

        $comprobante = (new _comprobante())->comprobante(name_entidad: $this->tabla, row_entidad: $row_entidad);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener comprobante', data: $comprobante);
        }

        $emisor = $this->emisor(row_entidad: $row_entidad);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener emisor', data: $emisor);
        }

        $receptor = $this->receptor(row_entidad: $row_entidad);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener receptor', data: $receptor);
        }

        $conceptos = $row_entidad['conceptos'];

        $impuestos = (new _impuestos())->impuestos(row_entidad: $row_entidad);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener impuestos', data: $impuestos);
        }

        if(!isset($row_entidad['relacionados'])){
            $row_entidad['relacionados'] = array();
        }



        $data = new stdClass();
        $data->comprobante = $comprobante;
        $data->emisor = $emisor;
        $data->receptor = $receptor;
        $data->conceptos = $conceptos;
        $data->impuestos = $impuestos;
        $data->relacionados = $row_entidad['relacionados'];

        return $data;
    }

    /**
     * Obtiene los datos para maquetar un folio
     * @param int $fc_csd_id CSD en ejecucion
     * @return array|stdClass
     * @version 10.69.3
     */
    private function data_para_folio(int $fc_csd_id): array|stdClass
    {
        if($fc_csd_id <= 0){
            return $this->error->error(mensaje: 'Error fc_csd_id debe ser mayor a 0', data: $fc_csd_id);
        }

        $filtro['fc_csd.id'] = $fc_csd_id;
        $r_registro = $this->filtro_and(filtro: $filtro, limit: 1,order: array($this->tabla.'.folio'=>'DESC'));
        if(errores::$error){
            return $this->error->error(mensaje: 'Error al obtener r_registro', data: $r_registro);
        }

        $fc_csd_serie = $this->fc_csd_serie(fc_csd_id: $fc_csd_id);
        if(errores::$error){
            return $this->error->error(mensaje: 'Error al obtener fc_csd_serie', data: $fc_csd_serie);
        }
        $data = new stdClass();
        $data->r_registro = $r_registro;
        $data->fc_csd_serie = $fc_csd_serie;

        return $data;
    }





    /**
     * Inicializa los datos del emisor para alta
     * @param array $registro Registro en proceso
     * @param stdClass $registro_csd Registro de tipo CSD
     * @return array
     * @version 10.6.0
     */
    private function default_alta_emisor_data(array $registro, stdClass $registro_csd): array
    {
        $keys = array('dp_calle_pertenece_id','cat_sat_regimen_fiscal_id');
        $valida = $this->validacion->valida_ids(keys: $keys,registro:  $registro_csd);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al validar registro_csd', data: $valida);
        }

        $registro['dp_calle_pertenece_id'] = $registro_csd->dp_calle_pertenece_id;
        $registro['cat_sat_regimen_fiscal_id'] = $registro_csd->cat_sat_regimen_fiscal_id;
        return $registro;
    }

    private function defaults_alta_bd(array $registro, stdClass $registro_csd): array
    {

        $keys = array('com_sucursal_id');
        $valida = $this->validacion->valida_ids(keys: $keys, registro: $registro);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al validar registro', data: $valida);
        }

        $keys = array('serie', 'folio');
        $valida = $this->validacion->valida_existencia_keys(keys: $keys, registro: $registro);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al validar registro', data: $valida);
        }

        $registro_com_sucursal = (new com_sucursal($this->link))->registro(
            registro_id: $registro['com_sucursal_id'], retorno_obj: true);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener sucursal', data: $registro_com_sucursal);
        }
        if (!isset($registro['codigo'])) {
            $registro['codigo'] = $registro['serie'] . ' ' . $registro['folio'];
        }
        if (!isset($registro['codigo_bis'])) {
            $registro['codigo_bis'] = $registro['serie'] . ' ' . $registro['folio'];
        }
        if (!isset($registro['descripcion'])) {
            $descripcion = $this->descripcion_select_default(registro: $registro, registro_csd: $registro_csd,
                registro_com_sucursal: $registro_com_sucursal);
            if (errores::$error) {
                return $this->error->error(mensaje: 'Error generar descripcion', data: $descripcion);
            }
            $registro['descripcion'] = $descripcion;
        }
        if (!isset($registro['descripcion_select'])) {
            $descripcion_select = $this->descripcion_select_default(registro: $registro, registro_csd: $registro_csd,
                registro_com_sucursal: $registro_com_sucursal);
            if (errores::$error) {
                return $this->error->error(mensaje: 'Error generar descripcion', data: $descripcion_select);
            }
            $registro['descripcion_select'] = $descripcion_select;
        }
        if (!isset($registro['alias'])) {
            $registro['alias'] = $registro['descripcion_select'];
        }

        $hora = date('h:i:s');
        if (isset($registro['fecha'])) {
            $registro['fecha'] = $registro['fecha'] . ' ' . $hora;
        }
        return $registro;
    }

    /**
     */
    private function del_partidas(array $fc_partidas, _partida $modelo_partida): array
    {
        $dels = array();
        foreach ($fc_partidas as $fc_partida) {
            $del = $modelo_partida->elimina_bd(id: $fc_partida[$modelo_partida->key_id]);
            if (errores::$error) {
                return $this->error->error(mensaje: 'Error al eliminar partida', data: $del);
            }
            $dels[] = $del;
        }
        return $dels;
    }

    private function descripcion_select_default(array    $registro, stdClass $registro_csd,
                                                stdClass $registro_com_sucursal): string
    {
        $descripcion_select = $registro['folio'] . ' ';
        $descripcion_select .= $registro_csd->org_empresa_razon_social . ' ';
        $descripcion_select .= $registro_com_sucursal->com_cliente_razon_social;
        return $descripcion_select;
    }



    /**
     * Obtiene y redondea un descuento de una partida
     * @param _partida $modelo_partida Modelo de la partida
     * @param int $registro_partida_id partida
     * @return float|array
     * @version 0.98.26
     */
    private function descuento_partida(_partida $modelo_partida, int $registro_partida_id): float|array
    {
        if ($registro_partida_id <= 0) {
            return $this->error->error(mensaje: 'Error registro_partida_id debe ser mayor a 0', data: $registro_partida_id);
        }
        $partida = $modelo_partida->registro(registro_id: $registro_partida_id, retorno_obj: true);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener partida', data: $partida);
        }

        $key_out = $modelo_partida->tabla.'_descuento';

        $descuento = $partida->$key_out;

        return round($descuento, 4);


    }

    final public function doc_tipo_documento_id(string $extension)
    {
        $filtro['doc_extension.descripcion'] = $extension;
        $existe_extension = (new doc_extension_permitido($this->link))->existe(filtro: $filtro);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al validar extension del documento', data: $existe_extension);
        }
        if (!$existe_extension) {
            return $this->error->error(mensaje: "Error la extension: $extension no esta permitida", data: $existe_extension);
        }

        $r_doc_extension_permitido = (new doc_extension_permitido($this->link))->filtro_and(filtro: $filtro, limit: 1);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al validar extension del documento', data: $r_doc_extension_permitido);
        }
        return $r_doc_extension_permitido->registros[0]['doc_tipo_documento_id'];
    }

    final public function duplica(_partida $modelo_partida,_data_impuestos $modelo_retencion, _data_impuestos $modelo_traslado, int $registro_id){
        $modelo_partida->modelo_traslado = $modelo_traslado;
        $modelo_partida->modelo_retencion = $modelo_retencion;

        $row_entidad_id = (new _duplica())->inserta_row_entidad(modelo_entidad: $this, registro_id: $registro_id);
        if (errores::$error) {
            $this->link->rollBack();
            return $this->error->error(mensaje: 'Error al insertar registro', data: $row_entidad_id);
        }

        $r_alta_bd_part = (new _duplica())->genera_partidas(modelo_entidad: $this, modelo_partida: $modelo_partida,
            registro_id: $registro_id, row_entidad_id: $row_entidad_id);
        if (errores::$error) {

            return $this->error->error(mensaje: 'Error al insertar registro', data: $r_alta_bd_part);
        }
        return $row_entidad_id;
    }

    public function elimina_bd(int $id): array|stdClass
    {


        $this->modelo_documento->valida_restriccion = $this->valida_restriccion;
        $this->modelo_sello->valida_restriccion = $this->valida_restriccion;
        $this->modelo_relacionada->valida_restriccion = $this->valida_restriccion;

        if($this->valida_restriccion) {
            $permite_transaccion = $this->verifica_permite_transaccion(modelo_etapa: $this->modelo_etapa, registro_id: $id);
            if (errores::$error) {
                return $this->error->error(mensaje: 'Error verificar transaccion', data: $permite_transaccion);
            }
        }

        $del = $this->elimina_partidas(modelo_etapa: $this->modelo_etapa, modelo_partida: $this->modelo_partida,
            name_entidad: $this->tabla, registro_id: $id);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al eliminar partida', data: $del);
        }

        $filtro = array();
        $filtro[$this->key_filtro_id] = $id;

        $r_fc_factura_documento = $this->modelo_documento->elimina_con_filtro_and(filtro: $filtro);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al eliminar', data: $r_fc_factura_documento);
        }
        $r_fc_email = $this->modelo_email->elimina_con_filtro_and(filtro: $filtro);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al eliminar', data: $r_fc_email);
        }
        $r_fc_factura_etapa = $this->modelo_etapa->elimina_con_filtro_and(filtro: $filtro);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al eliminar', data: $r_fc_factura_etapa);
        }


        $r_cfdi_sellado = $this->modelo_sello->elimina_con_filtro_and(filtro: $filtro);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al eliminar', data: $r_cfdi_sellado);
        }
        $r_fc_factura_relacionada = $this->modelo_relacionada->elimina_con_filtro_and(filtro: $filtro);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al eliminar', data: $r_fc_factura_relacionada);
        }
        $r_fc_relacion = $this->modelo_relacion->elimina_con_filtro_and(filtro: $filtro);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al eliminar', data: $r_fc_relacion);
        }

        if($this->tabla === 'fc_factura') {
            $r_fc_nc_rel = (new fc_nc_rel(link: $this->link))->elimina_con_filtro_and(filtro: $filtro);
            if (errores::$error) {
                return $this->error->error(mensaje: 'Error al eliminar', data: $r_fc_nc_rel);
            }
        }

        $r_fc_notificacion = $this->modelo_notificacion->elimina_con_filtro_and(filtro: $filtro);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al eliminar', data: $r_fc_notificacion);
        }


        $r_elimina_factura = parent::elimina_bd(id: $id); // TODO: Change the autogenerated stub
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al eliminar factura', data: $r_elimina_factura);
        }
        return $r_elimina_factura;
    }

    /**
     */
    private function elimina_partidas(_etapa $modelo_etapa, _partida $modelo_partida, string $name_entidad,
                                      int $registro_id): array
    {
        $modelo_partida->valida_restriccion = $this->valida_restriccion;

        if($this->valida_restriccion){
            $permite_transaccion = $this->verifica_permite_transaccion(modelo_etapa: $modelo_etapa, registro_id: $registro_id);
            if (errores::$error) {
                return $this->error->error(mensaje: 'Error verificar transaccion', data: $permite_transaccion);
            }
        }
        $fc_partidas = $this->get_partidas(name_entidad: $name_entidad, modelo_partida: $modelo_partida,
            registro_entidad_id: $registro_id);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener partidas', data: $fc_partidas);
        }

        $del = $this->del_partidas(fc_partidas: $fc_partidas, modelo_partida: $modelo_partida);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al eliminar partida', data: $del);
        }
        return $del;
    }

    /**
     * Obtiene el emisor de una factura
     * @param array $row_entidad Factura a integrar
     * @return array
     * @version 10.25.0
     */
    private function emisor(array $row_entidad): array
    {
        $keys = array('org_empresa_rfc','org_empresa_razon_social','cat_sat_regimen_fiscal_codigo');

        $valida = $this->validacion->valida_existencia_keys(keys: $keys,registro:  $row_entidad);
        if(errores::$error){
            return $this->error->error(mensaje: 'Error al validar $row_entidad',data:  $valida);
        }

        $valida = $this->validacion->valida_rfc(key: 'org_empresa_rfc', registro: $row_entidad);
        if(errores::$error){
            return $this->error->error(mensaje: 'Error al validar $row_entidad',data:  $valida);
        }


        $emisor = array();
        $emisor['rfc'] = $row_entidad['org_empresa_rfc'];
        $emisor['nombre'] = $row_entidad['org_empresa_razon_social'];
        $emisor['regimen_fiscal'] = $row_entidad['cat_sat_regimen_fiscal_codigo'];
        return $emisor;
    }

    final public function envia_factura(_notificacion $modelo_notificacion, int $registro_id){
        $notifica = (new _email())->envia_factura(key_filter_entidad_id: $this->key_filtro_id, link: $this->link,
            modelo_notificacion: $modelo_notificacion, registro_id: $registro_id);
        if(errores::$error){
            return $this->error->error(mensaje: 'Error al enviar notificacion',data:  $notifica);
        }
        return $notifica;
    }


    /**
     * REG
     * Obtiene las etapas de un registro de entidad.
     *
     * Este método busca y devuelve todas las etapas asociadas a un registro de entidad en el sistema.
     * Se filtra la información con base en la clave de filtro de la entidad.
     *
     * @param _etapa $modelo_etapa Modelo que gestiona las etapas.
     *        Ejemplo de uso:
     *        ```php
     *        $modelo_etapa = new _etapa($link);
     *        ```
     *
     * @param int $registro_id Identificador del registro de la entidad del cual se obtendrán las etapas.
     *        - Debe ser mayor a 0.
     *        - Si es menor o igual a 0, se devuelve un error.
     *        Ejemplo de entrada válida:
     *        ```php
     *        $registro_id = 123;
     *        ```
     *        Ejemplo de entrada inválida:
     *        ```php
     *        $registro_id = 0; // Generará un error
     *        ```
     *
     * @return array Retorna un array con las etapas asociadas al registro de la entidad.
     *         Si ocurre un error, devuelve un array con la información del error.
     *
     *         Ejemplo de salida en caso de éxito:
     *         ```php
     *         [
     *             [
     *                 'id' => 1,
     *                 'descripcion' => 'Creada',
     *                 'fecha' => '2024-03-15 10:00:00'
     *             ],
     *             [
     *                 'id' => 2,
     *                 'descripcion' => 'En proceso',
     *                 'fecha' => '2024-03-16 12:30:00'
     *             ]
     *         ]
     *         ```
     *
     *         Ejemplo de salida en caso de error:
     *         ```php
     *         [
     *             'error' => true,
     *             'mensaje' => 'Error al obtener r_etapa',
     *             'data' => []
     *         ]
     *         ```
     *
     * @throws errores Si el `$registro_id` es menor o igual a 0.
     * @throws errores Si `$key_filtro_id` no está inicializado en el modelo.
     * @throws errores Si ocurre un problema al obtener las etapas desde el modelo de etapas.
     */
    private function etapas(_etapa $modelo_etapa, int $registro_id): array
    {
        if($registro_id <= 0){
            return $this->error->error(mensaje: 'Error registro_id debe ser mayor a 0', data: $registro_id,
                es_final: true);
        }
        $key_filtro_id = trim($this->key_filtro_id);
        if($key_filtro_id === ''){
            return $this->error->error(mensaje: 'Error key_filtro_id debe estar inicializado en el modelo',
                data: $key_filtro_id, es_final: true);
        }
        $filtro[$this->key_filtro_id] =  $registro_id;

        $r_etapa = $modelo_etapa->filtro_and(filtro: $filtro);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener r_etapa', data: $r_etapa);
        }
        return $r_etapa->registros;
    }


    /**
     * Obtiene la serie de un CSD
     * @param int $fc_csd_id CSD de obtencion de serie
     * @return array|string
     * @version 10.50.3
     */
    private function fc_csd_serie(int $fc_csd_id): array|string
    {
        if($fc_csd_id <= 0){
            return $this->error->error(mensaje: 'Error fc_csd_id debe ser mayor a 0', data: $fc_csd_id);
        }
        $columnas[] = 'fc_csd_serie';
        $fc_csd = (new fc_csd(link: $this->link))->registro(registro_id: $fc_csd_id, columnas: $columnas);
        if(errores::$error){
            return $this->error->error(mensaje: 'Error al obtener csd', data: $fc_csd);
        }

        return trim($fc_csd['fc_csd_serie']);
    }


    private function folio_str(string $number_folio): string
    {
        $long_nf = strlen($number_folio);
        $n_ceros = 6;
        $i = $long_nf;
        $folio_str = '';

        while($i<$n_ceros){
            $folio_str.='0';
            $i++;
        }

        $folio_str.=$number_folio;
        return $folio_str;
    }

    final protected function from_impuesto(string $entidad_partida, string $tipo_impuesto): string
    {
        $key_id = $entidad_partida.'_id';
        $base = $entidad_partida.'_operacion';
        return "$entidad_partida AS $base LEFT JOIN $tipo_impuesto ON $tipo_impuesto.$key_id = $base.id";
    }




    final public function genera_ruta_archivo_tmp(): array|string
    {
        $ruta_archivos = $this->ruta_archivos();
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al generar ruta de archivos', data: $ruta_archivos);
        }

        $ruta_archivos_tmp = $this->ruta_archivos_tmp(ruta_archivos: $ruta_archivos);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al generar ruta de archivos', data: $ruta_archivos_tmp);
        }
        return $ruta_archivos_tmp;
    }

    /** Una escritura parcial nunca se utiliza como XML para el PAC. */
    protected function guardar_xml_temporal(string $ruta, mixed $contenido): bool
    {
        if (!is_string($contenido) || $contenido === '') return false;
        try {
            $bytes = @file_put_contents($ruta, $contenido, LOCK_EX);
            return $bytes !== false && $bytes === strlen($contenido);
        } catch (\Throwable) {
            return false;
        }
    }

    /** El modelo heredado consume $_FILES; no debe recibir cargas ajenas al XML. */
    protected function actualizar_documento_xml(doc_documento $modelo_documento, array $registro,
                                                int $id, array $archivo): array|stdClass
    {
        $existia_files = array_key_exists('_FILES', $GLOBALS);
        $archivos_anteriores = $existia_files ? $_FILES : null;
        $_FILES = $archivo;
        try {
            return $modelo_documento->modifica_bd(registro: $registro, id: $id);
        } finally {
            if ($existia_files) $_FILES = $archivos_anteriores;
            else unset($_FILES);
        }
    }

    public function genera_xml(_doc $modelo_documento, _etapa $modelo_etapa, _partida $modelo_partida,
                               _cuenta_predial$modelo_predial, _relacion $modelo_relacion,
                               _relacionada $modelo_relacionada, _data_impuestos $modelo_retencion,
                               _data_impuestos $modelo_traslado, _uuid_ext $modelo_uuid_ext, int $registro_id, string $tipo): array|stdClass
    {

        $permite_transaccion = $this->verifica_permite_transaccion(modelo_etapa: $modelo_etapa, registro_id: $registro_id);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error verificar transaccion', data: $permite_transaccion);
        }
        $factura = $this->get_factura(modelo_partida: $modelo_partida, modelo_predial: $modelo_predial,
            modelo_relacion: $modelo_relacion, modelo_relacionada: $modelo_relacionada,
            modelo_retencion: $modelo_retencion, modelo_traslado: $modelo_traslado,
            modelo_uuid_ext: $modelo_uuid_ext, registro_id: $registro_id);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener factura', data: $factura);
        }


        $data_factura = $this->data_factura(row_entidad: $factura);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener datos de la factura', data: $data_factura);
        }

        $informacion_global = [];
        if ($this->tabla === 'fc_factura') {
            $informacion_global = (new _informacion_global())->resolver(registro: $factura,
                comprobante: $data_factura->comprobante, emisor: $data_factura->emisor,
                receptor: $data_factura->receptor, entidad: $this->tabla);
            if (errores::$error) {
                return $informacion_global;
            }
        }

        if(!isset($data_factura->Complemento)){
            $data_factura->Complemento = array();
        }


        if($tipo === 'xml') {
            $ingreso = (new cfdis())->ingreso(comprobante: $data_factura->comprobante, conceptos: $data_factura->conceptos,
                emisor: $data_factura->emisor, impuestos: $data_factura->impuestos, receptor: $data_factura->receptor,
                relacionados: $data_factura->relacionados);
            if (errores::$error) {
                return $this->error->error(mensaje: 'Error al generar xml', data: $ingreso);
            }
        }
        else{
            $ingreso = (new cfdis())->ingreso_json(comprobante: $data_factura->comprobante, conceptos: $data_factura->conceptos,
                emisor: $data_factura->emisor, impuestos: $data_factura->impuestos, receptor: $data_factura->receptor,
                complemento: $data_factura->Complemento, relacionados: $data_factura->relacionados);
            if (errores::$error) {
                return $this->error->error(mensaje: 'Error al generar xml', data: $ingreso);
            }

        }


        if ($informacion_global !== []) {
            $ingreso = (new _informacion_global())->aplicar(contenido: $ingreso, tipo: $tipo,
                informacion: $informacion_global);
            if (errores::$error) {
                return $ingreso;
            }
        }

        $ruta_archivos_tmp = $this->genera_ruta_archivo_tmp();
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener ruta de archivos', data: $ruta_archivos_tmp);
        }

        $documento = array();
        $file = array();
        $file_xml_st = $ruta_archivos_tmp . '/' . $this->registro_id . '.st.xml';
        if (!$this->guardar_xml_temporal($file_xml_st, $ingreso)) {
            return $this->error->error(mensaje: 'No se pudo guardar el XML temporal. No se inició el envío al PAC.', data: []);
        }

        $filtro = array();
        $filtro[$this->key_filtro_id] = $this->registro_id;
        $filtro['doc_extension.codigo'] = 'xml';

        $existe = $modelo_documento->existe(filtro: $filtro);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al validar si existe documento', data: $existe);
        }

        $doc_tipo_documento_id = $this->doc_tipo_documento_id(extension: "xml");
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al validar extension del documento', data: $doc_tipo_documento_id);
        }

        if (!$existe) {

            $file['name'] = $file_xml_st;
            $file['tmp_name'] = $file_xml_st;

            $documento['doc_tipo_documento_id'] = $doc_tipo_documento_id;
            $documento['descripcion'] = $ruta_archivos_tmp;

            $documento = (new doc_documento(link: $this->link))->alta_documento(registro: $documento, file: $file);
            if (errores::$error) {
                return $this->error->error(mensaje: 'Error al guardar xml', data: $documento);
            }

            $fc_factura_documento = array();
            $fc_factura_documento[$this->key_id] = $this->registro_id;
            $fc_factura_documento['doc_documento_id'] = $documento->registro_id;

            $fc_factura_documento = $modelo_documento->alta_registro(registro: $fc_factura_documento);
            if (errores::$error) {
                return $this->error->error(mensaje: 'Error al dar de alta factura documento', data: $fc_factura_documento);
            }
        }
        else {

            $filtro = array();
            $filtro[$this->key_filtro_id] = $this->registro_id;
            $filtro['doc_extension.codigo'] = 'xml';

            $r_fc_factura_documento = $modelo_documento->filtro_and(filtro: $filtro);
            if (errores::$error) {
                return $this->error->error(mensaje: 'Error al obtener factura documento', data: $r_fc_factura_documento);
            }

            if ($r_fc_factura_documento->n_registros > 1) {
                return $this->error->error(mensaje: 'Error solo debe existir una factura_documento', data: $r_fc_factura_documento);
            }
            if ($r_fc_factura_documento->n_registros === 0) {
                return $this->error->error(mensaje: 'Error  debe existir al menos una factura_documento', data: $r_fc_factura_documento);
            }
            $fc_factura_documento = $r_fc_factura_documento->registros[0];

            $doc_documento_id = $fc_factura_documento['doc_documento_id'];

            $registro['descripcion'] = $ruta_archivos_tmp;
            $registro['doc_tipo_documento_id'] = $doc_tipo_documento_id;
            $documento = $this->actualizar_documento_xml(
                modelo_documento: new doc_documento(link: $this->link), registro: $registro,
                id: $doc_documento_id, archivo: ['name'=>$file_xml_st, 'tmp_name'=>$file_xml_st]);
            if (errores::$error) {
                return $this->error->error(mensaje: 'Error  al modificar documento', data: $documento);
            }

            $documento->registro = (new doc_documento(link: $this->link))->registro(registro_id: $documento->registro_id);
            if (errores::$error) {
                return $this->error->error(mensaje: 'Error  al obtener documento', data: $documento);
            }
        }

        $rutas = new stdClass();
        $rutas->file_xml_st = $file_xml_st;
        $rutas->doc_documento_ruta_absoluta = $documento->registro['doc_documento_ruta_absoluta'];

        return $rutas;
    }

    /**
     * Obtiene los datos para relacionar a factura
     * @param _relacion $modelo_relacion Modelo base de relacion
     * @param _relacionada $modelo_relacionada Modelo de detalle de relacion
     * @param _uuid_ext $modelo_uuid_ext
     * @param int $registro_entidad_id Registro base para integrar relacion
     * @return array
     */
    final public function  get_data_relaciones(_relacion $modelo_relacion, _relacionada $modelo_relacionada, _uuid_ext $modelo_uuid_ext,
                                               int $registro_entidad_id): array
    {


        $relaciones = $modelo_relacion->relaciones(modelo_entidad: $this,
            registro_entidad_id: $registro_entidad_id);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener relaciones', data: $relaciones);
        }

        foreach ($relaciones as $indice=>$fc_relacion){
            $relacionadas = $modelo_relacion->facturas_relacionadas(
                modelo_relacionada: $modelo_relacionada, row_relacion: $fc_relacion);
            if (errores::$error) {
                return $this->error->error(mensaje: 'Error al obtener relacionadas', data: $relacionadas);
            }
            $relaciones[$indice]['fc_facturas_relacionadas'] = $relacionadas;
        }

        foreach ($relaciones as $indice=>$fc_relacion){

            $filtro[$modelo_relacion->key_filtro_id] = $fc_relacion[$modelo_relacion->key_id];
            $r_fc_uuid_fc = $modelo_uuid_ext->filtro_and(filtro: $filtro);
            if (errores::$error) {
                return $this->error->error(mensaje: 'Error al obtener r_fc_uuid_fc', data: $r_fc_uuid_fc);
            }

            $relaciones[$indice]['fc_facturas_externas_relacionadas'] = $r_fc_uuid_fc->registros;
        }

        if($modelo_relacion->tabla === 'fc_relacion_nc') {

            foreach ($relaciones as $indice => $fc_relacion) {

                $cat_sat_tipo_relacion_codigo = trim($fc_relacion['cat_sat_tipo_relacion_codigo']);
                if ($cat_sat_tipo_relacion_codigo === '') {
                    return $this->error->error(mensaje: 'Error cat_sat_tipo_relacion_codigo esta vacio',
                        data: $cat_sat_tipo_relacion_codigo);
                }

                $filtro[$modelo_relacion->key_filtro_id] = $fc_relacion[$modelo_relacion->key_id];
                $r_fc_nc = (new fc_nc_rel(link: $this->link))->filtro_and(filtro: $filtro);
                if (errores::$error) {
                    return $this->error->error(mensaje: 'Error al obtener relacion', data: $r_fc_nc);
                }
                $relaciones[$indice]['fc_facturas_relacionadas_nc'] = $r_fc_nc->registros;


            }
        }


        return $relaciones;

    }

    private function get_datos_xml(string $ruta_xml = ""): array
    {
        $xml = simplexml_load_file($ruta_xml);
        $ns = $xml->getNamespaces(true);
        $xml->registerXPathNamespace('c', $ns['cfdi']);
        $xml->registerXPathNamespace('t', $ns['tfd']);

        $xml_data = array();
        $xml_data['cfdi_comprobante'] = array();
        $xml_data['cfdi_emisor'] = array();
        $xml_data['cfdi_receptor'] = array();
        $xml_data['cfdi_conceptos'] = array();
        $xml_data['tfd'] = array();

        $nodos = array();
        $nodos[] = '//cfdi:Comprobante';
        $nodos[] = '//cfdi:Comprobante//cfdi:Emisor';
        $nodos[] = '//cfdi:Comprobante//cfdi:Receptor';
        $nodos[] = '//cfdi:Comprobante//cfdi:Conceptos//cfdi:Concepto';
        $nodos[] = '//t:TimbreFiscalDigital';

        foreach ($nodos as $key => $nodo) {
            foreach ($xml->xpath($nodo) as $value) {
                $data = (array)$value->attributes();
                $data = $data['@attributes'];
                $xml_data[array_keys($xml_data)[$key]] = $data;
            }
        }
        return $xml_data;
    }

    /**
     *
     * @param _partida $modelo_partida Modelo tipo partida
     * @param _cuenta_predial $modelo_predial
     * @param _relacion $modelo_relacion
     * @param _relacionada $modelo_relacionada
     * @param _data_impuestos $modelo_retencion
     * @param _data_impuestos $modelo_traslado
     * @param _uuid_ext $modelo_uuid_ext
     * @param int $registro_id
     * @return array|stdClass|int
     */
    final public function get_factura(_partida $modelo_partida,_cuenta_predial $modelo_predial,
                                      _relacion $modelo_relacion, _relacionada $modelo_relacionada,
                                      _data_impuestos $modelo_retencion, _data_impuestos $modelo_traslado,
                                      _uuid_ext $modelo_uuid_ext, int $registro_id): array|stdClass|int
    {
        $hijo = array();
        $hijo[$modelo_partida->tabla]['filtros'] = array();
        $hijo[$modelo_partida->tabla]['filtros_con_valor'] = array($this->key_filtro_id => $registro_id);
        $hijo[$modelo_partida->tabla]['nombre_estructura'] = 'partidas';
        $hijo[$modelo_partida->tabla]['namespace_model'] = 'gamboamartin\\facturacion\\models';
        $registro = $this->registro(registro_id: $registro_id, hijo: $hijo);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener factura', data: $registro);
        }

        $relacionados = $modelo_relacion->get_relaciones(modelo_entidad: $this,
            modelo_relacionada: $modelo_relacionada, modelo_uuid_ext: $modelo_uuid_ext,
            registro_entidad_id: $registro_id);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener relaciones', data: $relacionados);
        }



        $conceptos = array();
        $total_impuestos_trasladados = 0.0;
        $total_impuestos_retenidos = 0.0;
        $trs_global= array();
        $ret_global= array();
        foreach ($registro['partidas'] as $key => $partida) {

            $datos = (new _conceptos())->integra_partidas(conceptos: $conceptos, key: $key,
                key_filtro_id: $this->key_filtro_id, modelo_partida: $modelo_partida, modelo_predial: $modelo_predial,
                modelo_retencion: $modelo_retencion, modelo_traslado: $modelo_traslado, partida: $partida,
                registro: $registro, registro_id: $registro_id, ret_global: $ret_global,
                total_impuestos_retenidos: $total_impuestos_retenidos,
                total_impuestos_trasladados: $total_impuestos_trasladados, trs_global: $trs_global);


            $ret_global = $datos->ret_global;
            $trs_global = $datos->trs_global;
            $total_impuestos_trasladados = $datos->total_impuestos_trasladados;
            $total_impuestos_retenidos = $datos->total_impuestos_retenidos;
            $conceptos = $datos->conceptos;
            $registro = $datos->registro;

        }

        $key_total = $this->tabla.'_total';
        $key_sub_total = $this->tabla.'_sub_total';
        $key_sub_total_base = $this->tabla.'_sub_total_base';
        $key_descuento = $this->tabla.'_total_descuento';

        $registro['total_descuento'] = number_format($registro[$key_descuento], 2);
        $registro[$key_sub_total_base] = number_format($registro[$key_sub_total_base], 2);

        $registro[$key_total] = round($registro[$key_sub_total]
            + $total_impuestos_trasladados - $total_impuestos_retenidos,2);
        $registro['traslados'] = $trs_global;
        $registro['retenidos'] = $ret_global;


        $registro = $this->ajusta_traslados_exentos(registro: $registro);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al ajustar registro', data: $registro);
        }

        $registro['conceptos'] = $conceptos;

        $registro['total_impuestos_trasladados'] = number_format($total_impuestos_trasladados, 2);
        $registro['total_impuestos_retenidos'] = number_format($total_impuestos_retenidos, 2);
        $registro['relacionados'] = $relacionados;

        return $registro;
    }

    /**
     * Obtiene el total de descuento de una factura
     * @param int $registro_id Identificador de factura
     * @return float|array
     * @version 6.10.0
     */
    final public function get_factura_descuento(int $registro_id): float|array
    {
        if ($registro_id <= 0) {
            return $this->error->error(mensaje: 'Error registro_id debe ser mayor a 0', data: $registro_id);
        }

        $key_descuento = $this->tabla.'_total_descuento';

        $fc_factura = $this->registro(registro_id: $registro_id, columnas: array($key_descuento),
            retorno_obj: true);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener factura', data: $fc_factura);
        }

        return round($fc_factura->$key_descuento,2);

    }

    /**
     * Obtiene los impuestos retenidos de una partida
     * Cambiar por campo de impuestos retenidos
     * @param int $registro_id
     * @return float|array
     */
    final public function get_factura_imp_retenidos(int $registro_id): float|array
    {

        if ($registro_id <= 0) {
            return $this->error->error(mensaje: 'Error registro_id debe ser mayor a 0', data: $registro_id);
        }

        $key_retenciones = $this->tabla.'_total_retenciones';

        $fc_factura = $this->registro(registro_id: $registro_id, columnas: array($key_retenciones),
            retorno_obj: true);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener factura', data: $fc_factura);
        }

        return round($fc_factura->$key_retenciones,2);


    }

    /**
     * Calcula los impuestos trasladados de una factura
     * @param int $registro_id Registro en proceso
     * @return float|array
     * @version 4.14.0
     */
    public function get_factura_imp_trasladados(int $registro_id): float|array
    {
        if ($registro_id <= 0) {
            return $this->error->error(mensaje: 'Error registro_id debe ser mayor a 0', data: $registro_id);
        }

        $key_traslados = $this->tabla.'_total_traslados';

        $fc_factura = $this->registro(registro_id: $registro_id, columnas: array($key_traslados),
            retorno_obj: true);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener factura', data: $fc_factura);
        }

        return round($fc_factura->$key_traslados,2);


    }

    /**
     * Obtiene el subtotal de una factura
     * @param int $registro_id Factura o complemento de pago o NC a obtener info
     * @return float|array
     * @version 6.7.0
     */
    final public function get_factura_sub_total(int $registro_id): float|array
    {
        if ($registro_id <= 0) {
            return $this->error->error(mensaje: 'Error registro_id debe ser mayor a 0', data: $registro_id);
        }
        $key = $this->tabla.'_sub_total';
        $fc_factura = $this->registro(registro_id: $registro_id, columnas: array($key),
            retorno_obj: true);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener factura', data: $fc_factura);
        }


        return round($fc_factura->$key,2);


    }

    /**
     * Obtiene el total de una factura
     * @param int $fc_factura_id Factura a obtener total
     * @return float|array
     */
    final public function get_factura_total(int $fc_factura_id): float|array
    {
        if ($fc_factura_id <= 0) {
            return $this->error->error(mensaje: 'Error $fc_factura_id debe ser mayor a 0', data: $fc_factura_id);
        }
        $key_total = $this->tabla.'_total';
        $fc_factura = $this->registro(registro_id: $fc_factura_id, columnas: array($key_total),
            retorno_obj: true);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener factura', data: $fc_factura);
        }
        return round($fc_factura->$key_total,2);
    }



    /**
     * Obtiene las partidas de una factura
     * @param string $name_entidad
     * @param _partida $modelo_partida
     * @param int $registro_entidad_id Factura a validar
     * @return array
     * @version 0.83.26
     */
    private function get_partidas(string $name_entidad, _partida $modelo_partida, int $registro_entidad_id): array
    {
        if ($registro_entidad_id <= 0) {
            return $this->error->error(mensaje: 'Error registro_entidad_id debe ser mayor a 0', data: $registro_entidad_id);
        }

        $filtro[$name_entidad.'.id'] = $registro_entidad_id;

        $r_fc_partida_cp = $modelo_partida->filtro_and(filtro: $filtro);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener partidas', data: $r_fc_partida_cp);
        }

        return $r_fc_partida_cp->registros;
    }

    private function guarda_documento(string $directorio, string $extension, string $contenido,
                                      _doc $modelo_documento, int $registro_id): array|stdClass
    {
        $ruta_archivos = $this->ruta_archivos(directorio: $directorio);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener ruta de archivos', data: $ruta_archivos);
        }

        $ruta_archivo = "$ruta_archivos/$this->registro_id.$extension";

        $guarda_archivo = (new files())->guarda_archivo_fisico(contenido_file: $contenido, ruta_file: $ruta_archivo);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al guardar archivo', data: $guarda_archivo);
        }

        $tipo_documento = $this->doc_tipo_documento_id(extension: $extension);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al validar extension del documento', data: $tipo_documento);
        }

        $file['name'] = $guarda_archivo;
        $file['tmp_name'] = $guarda_archivo;

        $documento['doc_tipo_documento_id'] = $tipo_documento;
        $documento['descripcion'] = "$this->registro_id.$extension";
        $documento['descripcion_select'] = "$this->registro_id.$extension";

        $documento = (new doc_documento(link: $this->link))->alta_documento(registro: $documento, file: $file);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al guardar jpg', data: $documento);
        }

        $registro[$this->key_id] = $registro_id;
        $registro['doc_documento_id'] = $documento->registro_id;
        $factura_documento = $modelo_documento->alta_registro(registro: $registro);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al guardar relacion factura con documento', data: $factura_documento);
        }

        return $documento;
    }


    /**
     * Inicializa los datos de un registro
     * @param array $registro
     * @return array
     */
    final protected function init_data_alta_bd(array $registro): array
    {
        $keys = array('fc_csd_id');
        $valida = $this->validacion->valida_ids(keys: $keys, registro: $registro);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al validar registro', data: $valida);
        }
        $registro_csd = (new fc_csd($this->link))->registro(registro_id: $registro['fc_csd_id'], retorno_obj: true);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener fc csd', data: $registro_csd);
        }


        $registro = $this->limpia_alta_factura(registro: $registro);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al limpiar keys', data: $registro);
        }


        $registro = $this->default_alta_emisor_data(registro: $registro, registro_csd: $registro_csd);

        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al limpiar keys', data: $registro);
        }

        $keys = array('com_sucursal_id');
        $valida = $this->validacion->valida_ids(keys: $keys, registro: $registro);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al validar registro', data: $valida);
        }


        if(!isset($registro['folio'])){
            $folio = $this->ultimo_folio(fc_csd_id: $registro['fc_csd_id']);
            if (errores::$error) {
                return $this->error->error(mensaje: 'Error al obtener csd', data: $folio);
            }
            $registro['folio'] = $folio;
        }

        if(!isset($registro['serie'])){
            $serie = $registro_csd->fc_csd_serie;

            $registro['serie'] = $serie;
        }

        $keys = array('serie', 'folio');
        $valida = $this->validacion->valida_existencia_keys(keys: $keys, registro: $registro);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al validar registro', data: $valida);
        }

        $registro = $this->defaults_alta_bd(registro: $registro, registro_csd: $registro_csd);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al inicializar registro', data: $registro);
        }


        return $registro;
    }



    final public function inserta_notificacion(_doc $modelo_doc, _data_mail $modelo_email,
                                               _notificacion $modelo_notificacion, int $registro_id){

        $notificaciones = (new _email())->crear_notificaciones(modelo_doc: $modelo_doc,
            modelo_email: $modelo_email, modelo_entidad: $this, modelo_notificacion: $modelo_notificacion,
            link: $this->link, registro_entidad_id: $registro_id);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al insertar notificaciones', data: $notificaciones);
        }
        return $notificaciones;
    }




    /**
     * REG
     * Valida y ajusta la fecha en un registro, agregando la hora actual si la fecha es válida.
     *
     * Esta función verifica si la clave 'fecha' está presente en el array `$registro`.
     * Si existe, valida su formato mediante `valida_pattern`. Si la validación es exitosa,
     * concatena la hora actual (`H:i:s`) a la fecha y la actualiza en el array `$registro`.
     *
     * ### Ejemplo de entrada:
     * ```php
     * $registro = ['fecha' => '2025-03-17'];
     * ```
     *
     * ### Ejemplo de salida (si la fecha es válida):
     * ```php
     * ['fecha' => '2025-03-17 14:30:45'] // Suponiendo que la hora actual es 14:30:45
     * ```
     *
     * ### Ejemplo de salida con error:
     * ```php
     * [
     *    'error' => true,
     *    'mensaje' => 'Error al validar fecha',
     *    'data' => false // Retorno de la validación fallida
     * ]
     * ```
     *
     * @param array $registro El registro que contiene la clave 'fecha' a validar y modificar.
     *
     * #### Estructura esperada de `$registro`:
     * - `'fecha'` (opcional) => `string` Fecha en formato `YYYY-MM-DD`.
     *
     * @return array Retorna el mismo array `$registro`, pero con la fecha modificada si la validación es exitosa.
     * En caso de error, retorna un array con información del error.
     */
    private function integra_fecha(array $registro): array
    {
        if(isset($registro['fecha'])){
            $es_fecha = $this->validacion->valida_pattern(key:'fecha', txt: $registro['fecha']);
            if(errores::$error){
                return $this->error->error(mensaje: 'Error al validar fecha', data: $es_fecha);
            }
            if($es_fecha){
                $registro['fecha'] =  $registro['fecha'].' '.date('H:i:s');
            }
        }
        return $registro;
    }



    /**
     * Limpia los parametros de una factura
     * @param array $registro registro en proceso
     * @return array
     */
    protected function limpia_alta_factura(array $registro): array
    {

        $keys = array('descuento', 'subtotal', 'total', 'impuestos_trasladados', 'impuestos_retenidos');
        foreach ($keys as $key) {
            $registro = $this->limpia_si_existe(key: $key, registro: $registro);
            if (errores::$error) {
                return $this->error->error(mensaje: 'Error al limpiar key', data: $registro);
            }
        }

        return $registro;
    }


    /**
     * Limpia un key de un registro si es que existe
     * @param string $key Key a limpiar
     * @param array $registro Registro para aplicacion de limpieza
     * @return array
     */
    private function limpia_si_existe(string $key, array $registro): array
    {
        $key = trim($key);
        if ($key === '') {
            return $this->error->error(mensaje: 'Error key esta vacio', data: $key);
        }
        if (isset($registro[$key])) {
            unset($registro[$key]);
        }
        return $registro;
    }


    /**
     * REG
     * Elimina los valores de "tasa_o_cuota" e "importe" de un traslado específico en el registro.
     *
     * Esta función toma un índice y un array de registro, y elimina los valores de "tasa_o_cuota"
     * e "importe" del traslado correspondiente al índice indicado dentro del array `traslados`.
     * Se utiliza para limpiar información en caso de exención de impuestos.
     *
     * @param string $indice Índice del traslado dentro del array `traslados`. Debe ser mayor o igual a 0.
     *        Ejemplo válido:
     *        ```php
     *        $indice = "0";
     *        ```
     *        Ejemplo inválido:
     *        ```php
     *        $indice = "-1"; // Retornará un error
     *        ```
     *
     * @param array $registro Array que contiene la información de traslados.
     *        Ejemplo válido:
     *        ```php
     *        $registro = [
     *            'traslados' => [
     *                0 => (object) [
     *                    'tasa_o_cuota' => 0.16,
     *                    'importe' => 160.00,
     *                    'impuesto' => 'IVA'
     *                ]
     *            ]
     *        ];
     *        ```
     *
     * @return array Devuelve el array `$registro` con los valores `tasa_o_cuota` e `importe`
     *         eliminados en el traslado indicado por `$indice`.
     *
     *         Ejemplo de retorno:
     *         ```php
     *         [
     *             'traslados' => [
     *                 0 => (object) [
     *                     'impuesto' => 'IVA'
     *                 ]
     *             ]
     *         ]
     *         ```
     *
     * @throws errores Si `$indice` es menor a 0.
     * @throws errores Si `$registro['traslados'][$indice]` no existe.
     */
    private function limpia_traslado_exento(string $indice, array $registro): array
    {
        // Validar que el índice sea mayor o igual a 0
        if ($indice < 0) {
            return $this->error->error(
                mensaje: 'Error: el índice debe ser mayor o igual a 0',
                data: $indice,es_final: true
            );
        }

        // Eliminar los valores específicos del traslado indicado
        unset($registro['traslados'][$indice]->tasa_o_cuota);
        unset($registro['traslados'][$indice]->importe);

        return $registro;
    }


    /**
     * Modifica un registro de tipo factura nota de credito o complemento de pago
     * @param array $registro Registro en proceso
     * @param int $id Identificador
     * @param bool $reactiva Valida si esta inactivo
     * @param bool $verifica_permite_transaccion Si verifica la transaccion no se ejecutara si esta esta timbrada
     * @return array|stdClass
     */
    public function modifica_bd(array $registro, int $id, bool $reactiva = false,
                                bool $verifica_permite_transaccion = true): array|stdClass
    {

        if($id <= 0){
            return $this->error->error(mensaje: 'Error id debe ser mayor a 0', data: $id, es_final: true);
        }

        if($verifica_permite_transaccion) {
            $permite_transaccion = $this->verifica_permite_transaccion(modelo_etapa: $this->modelo_etapa,
                registro_id: $id);
            if (errores::$error) {
                return $this->error->error(mensaje: 'Error verificar transaccion', data: $permite_transaccion);
            }
        }
        $registro = $this->integra_fecha(registro: $registro);
        if(errores::$error){
            return $this->error->error(mensaje: 'Error al integrar fecha', data: $registro);
        }

        $r_modifica_bd = parent::modifica_bd(registro: $registro,id:  $id,reactiva:  $reactiva);
        // TODO: Change the autogenerated stub
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al modificar', data: $r_modifica_bd);
        }

        $registro = $this->registro(registro_id: $id);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener registro', data: $registro);
        }

        $verifica = (new _validacion())->valida_metodo_pago(link: $this->link, registro: $registro);
        if(errores::$error){
            return $this->error->error(mensaje: 'Error al verifica registro', data: $verifica);
        }


        return $r_modifica_bd;
    }

    final public function modifica_etapa(string $etapa_descripcion, int $registro_id)
    {
        $data_upd['etapa'] = $etapa_descripcion;
        $upd = parent::modifica_bd(registro: $data_upd, id: $registro_id);
        if(errores::$error){
            return $this->error->error(mensaje: 'Error al actualiza etapa registro', data: $upd);
        }
        return $upd;
    }


    /**
     * Obtiene el numero de folio de una factura
     * @param string $fc_csd_serie Serie del CSD
     * @param stdClass $r_registro Registro previo
     * @return int
     */
    private function number_folio(string $fc_csd_serie, stdClass $r_registro): int
    {
        $number_folio = 1;
        if((int)$r_registro->n_registros > 0){
            $fc_factura = $r_registro->registros[0];

            $fc_folio = $fc_factura[$this->tabla.'_folio'];
            $data_explode = $fc_csd_serie.'-';
            $fc_folio_explode = explode($data_explode, $fc_folio);
            if(isset($fc_folio_explode[1])){
                if(is_numeric($fc_folio_explode[1])){
                    $number_folio = (int)$fc_folio_explode[1] + 1;
                }
            }
        }
        return $number_folio;
    }

    /**
     * Obtiene las partidas de una entidad de tipo cfdi
     * @param _partida $modelo_partida Modelo a obtener las partidas
     * @param int $registro_id Registro en proceso
     * @return array
     * @version 10.125.4
     */
    final public function partidas_base(_partida $modelo_partida, int $registro_id): array
    {
        $this->key_filtro_id = trim($this->key_filtro_id);
        if($this->key_filtro_id === ''){
            return $this->error->error(mensaje: 'Error key_filtro_id esta vacio', data: $this->key_filtro_id);
        }
        if($registro_id <= 0){
            return $this->error->error(mensaje: 'Error registro_id debe ser mayor a 0', data: $registro_id);
        }
        $filtro[$this->key_filtro_id] = $registro_id;
        $r_rows_partidas = $modelo_partida->filtro_and(filtro: $filtro);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener rows_partidas', data: $r_rows_partidas);
        }
        return $r_rows_partidas->registros;
    }

    /**
     * REG
     * Determina si una transacción es permitida en función de las etapas asociadas a un registro.
     *
     * Este método verifica si una entidad puede ser modificada o eliminada, revisando su historial de etapas.
     * Si la entidad tiene etapas como "TIMBRADO" o "CANCELADO", la transacción no será permitida.
     *
     * @param _etapa $modelo_etapa Modelo de etapas utilizado para recuperar las etapas del registro.
     * @param int $registro_id Identificador único de la entidad a verificar.
     *        Ejemplo válido:
     *        ```php
     *        $registro_id = 123;
     *        ```
     *        Ejemplo inválido:
     *        ```php
     *        $registro_id = -1; // Generará un error porque debe ser mayor a 0
     *        ```
     *
     * @return bool|array Retorna `true` si la transacción es permitida, `false` si no lo es.
     *         Si ocurre un error durante la validación, devuelve un array con el mensaje de error.
     *
     *         Ejemplo de salida cuando la transacción es permitida:
     *         ```php
     *         true
     *         ```
     *
     *         Ejemplo de salida cuando la transacción no es permitida:
     *         ```php
     *         false
     *         ```
     *
     *         Ejemplo de salida cuando hay un error en la validación:
     *         ```php
     *         [
     *             'mensaje' => 'Error al obtener fc_factura_etapas',
     *             'data' => [...]
     *         ]
     *         ```
     *
     * @throws errores Si `$registro_id` es menor o igual a 0.
     * @throws errores Si ocurre un error al obtener las etapas del registro.
     */
    private function permite_transaccion(_etapa $modelo_etapa, int $registro_id): bool|array
    {
        if($registro_id <= 0){
            return $this->error->error(mensaje: 'Error registro_id debe ser mayor a 0', data: $registro_id,
                es_final: true);
        }
        $etapas = $this->etapas(modelo_etapa: $modelo_etapa, registro_id: $registro_id);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener fc_factura_etapas', data: $etapas);
        }
        $permite_transaccion = $this->valida_permite_transaccion(etapas: $etapas);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener permite_transaccion', data: $permite_transaccion);
        }
        return $permite_transaccion;
    }


    private function receptor(array $row_entidad): array
    {

        $keys = array('com_sucursal_id','cat_sat_uso_cfdi_codigo');

        $valida = $this->validacion->valida_existencia_keys(keys: $keys,registro:  $row_entidad);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al validar $row_entidad', data: $valida);
        }

        $com_sucursal = (new com_sucursal(link: $this->link))->registro(registro_id: $row_entidad['com_sucursal_id']);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener com_sucursal', data: $com_sucursal);
        }

        $domicilio_fiscal_receptor = $com_sucursal['com_sucursal_cp'];



        $receptor = array();
        $receptor['rfc'] = $com_sucursal['com_cliente_rfc'];
        $receptor['nombre'] = $com_sucursal['com_cliente_razon_social'];
        $receptor['domicilio_fiscal_receptor'] = $domicilio_fiscal_receptor; //'91779'; dp_cp_descripcion de com_sucursal.dp_calle_pertenece hacia cp
        $receptor['regimen_fiscal_receptor'] = $com_sucursal['cat_sat_regimen_fiscal_codigo'];
        $receptor['uso_cfdi'] = $row_entidad['cat_sat_uso_cfdi_codigo'];
        return $receptor;
    }





    final public function ruta_archivos(string $directorio = ""): array|string
    {
        $ruta_archivos = (new generales())->path_base . "archivos/$directorio";
        if (!file_exists($ruta_archivos)) {
            mkdir($ruta_archivos, 0777, true);
        }
        if (!file_exists($ruta_archivos)) {
            return $this->error->error(mensaje: "Error no existe $ruta_archivos", data: $ruta_archivos);
        }
        return $ruta_archivos;
    }

    private function ruta_archivos_tmp(string $ruta_archivos): array|string
    {
        $ruta_archivos_tmp = $ruta_archivos . '/tmp';

        if (!file_exists($ruta_archivos_tmp)) {
            mkdir($ruta_archivos_tmp, 0777, true);
        }
        if (!file_exists($ruta_archivos_tmp)) {
            return $this->error->error(mensaje: "Error no existe $ruta_archivos_tmp", data: $ruta_archivos_tmp);
        }
        return $ruta_archivos_tmp;
    }

    final public function status(string $campo, int $registro_id): array|stdClass
    {
        $permite_transaccion = $this->verifica_permite_transaccion(modelo_etapa: $this->modelo_etapa,
            registro_id: $registro_id);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error verificar transaccion', data: $permite_transaccion);
        }
        $r_status = parent::status($campo, $registro_id); // TODO: Change the autogenerated stub
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al cambiar status', data: $r_status);
        }
        return $r_status;
    }

    /**
     * Obtiene el subtotal de una factura
     * @param int $registro_id Factura
     * @param _partida $modelo_partida
     * @param string $name_entidad
     * @return float|int|array
     * @version 0.96.26
     */
    public function sub_total(_partida $modelo_partida, string $name_entidad, int $registro_id): float|int|array
    {
        if ($registro_id <= 0) {
            return $this->error->error(mensaje: 'Error registro_id debe ser mayor a 0', data: $registro_id);
        }

        $partidas = $this->get_partidas(name_entidad: $name_entidad, modelo_partida: $modelo_partida,
            registro_entidad_id: $registro_id);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener partidas', data: $partidas);
        }
        $sub_total = 0;
        foreach ($partidas as $partida) {
            $sub_total += $this->sub_total_partida(fc_partida_id: $partida['fc_partida_id']);
            if (errores::$error) {
                return $this->error->error(mensaje: 'Error al obtener sub total', data: $sub_total);
            }
            $sub_total = round($sub_total, 2);
        }

        if ($sub_total <= 0.0) {
            return $this->error->error(mensaje: 'Error al obtener sub total debe ser mayor a 0', data: $sub_total);
        }

        return $sub_total;

    }

    /**
     * Calcula el subtotal de una partida
     * @param int $fc_partida_id Partida a verificar sub total
     * @return float|array
     * @version 0.95.26
     */
    private function sub_total_partida(int $fc_partida_id): float|array
    {
        if ($fc_partida_id <= 0) {
            return $this->error->error(mensaje: 'Error $fc_partida_id debe ser mayor a 0', data: $fc_partida_id);
        }
        $fc_partida = (new fc_partida($this->link))->registro(registro_id: $fc_partida_id, retorno_obj: true);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener $fc_partida', data: $fc_partida);
        }

        $keys = array('fc_partida_cantidad', 'fc_partida_valor_unitario');
        $valida = $this->validacion->valida_double_mayores_0(keys: $keys, registro: $fc_partida);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al validar partida', data: $valida);
        }


        $cantidad = $fc_partida->fc_partida_cantidad;
        $cantidad = round($cantidad, 4);

        $valor_unitario = $fc_partida->fc_partida_valor_unitario;
        $valor_unitario = round($valor_unitario, 4);

        $sub_total = $cantidad * $valor_unitario;
        return round($sub_total, 4);


    }

    /**
     * Suma el conjunto de partidas para descuento
     * @param _partida $modelo_partida Modelo de tipo partida
     * @param array $partidas Partidas de una factura
     * @return float|array|int
     * @version 0.118.26
     */
    private function suma_descuento_partida(_partida $modelo_partida, array $partidas): float|array|int
    {
        $descuento = 0;
        foreach ($partidas as $partida) {
            if (!is_array($partida)) {
                return $this->error->error(mensaje: 'Error partida debe ser un array', data: $partida);
            }

            $descuento_partida = $this->descuento_partida(modelo_partida: $modelo_partida,
                registro_partida_id: $partida[$modelo_partida->key_id]);
            if (errores::$error) {
                return $this->error->error(mensaje: 'Error al obtener descuento partida', data: $descuento_partida);
            }
            $descuento += $descuento_partida;
        }
        return $descuento;
    }

    /**
     * Suma un subtotal al previo
     * @param array $fc_partida Partida a integrar
     * @param float $subtotal subtotal previo
     * @return array|float
     * @version 2.20.0
     */
    private function suma_sub_total(array $fc_partida, float $subtotal): float|array
    {
        $subtotal = round($subtotal,4);

        $keys = array('fc_partida_id');
        $valida = $this->validacion->valida_ids(keys: $keys, registro: $fc_partida);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al validar fc_partida ', data: $valida);
        }

        $st = (new fc_partida($this->link))->subtotal_partida(registro_partida_id: $fc_partida['fc_partida_id']);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener calculo ', data: $st);
        }
        $subtotal += round($st,4);
        return round($subtotal,4);
    }

    /**
     * Suma los subtotales acumulando por partida
     * @param array $fc_partidas Partidas de una factura
     * @return array|float
     * @version 5.7.1
     */
    private function suma_sub_totales(array $fc_partidas): float|array
    {
        $subtotal = 0.0;
        foreach ($fc_partidas as $fc_partida) {
            if(!is_array($fc_partida)){
                return $this->error->error(mensaje: 'Error fc_partida debe ser un array', data: $fc_partida);
            }
            $keys = array('fc_partida_id');
            $valida = $this->validacion->valida_ids(keys: $keys, registro: $fc_partida);
            if (errores::$error) {
                return $this->error->error(mensaje: 'Error al validar fc_partida ', data: $valida);
            }

            $subtotal = $this->suma_sub_total(fc_partida: $fc_partida,subtotal:  $subtotal);
            if (errores::$error) {
                return $this->error->error(mensaje: 'Error al obtener calculo ', data: $subtotal);
            }
        }
        return $subtotal;
    }

    /** Puntos de seguimiento locales; otras entidades conservan su comportamiento. */
    protected function antes_timbrar_pac(int $registro_id): void
    {
        if (in_array($this->tabla, ['fc_nota_credito','fc_complemento_pago'], true)
            && _guardia_timbrado_documento::existe($this->link)) {
            _guardia_timbrado_documento::reserva(_tipo_cfdi_api::from($this->tabla),$registro_id);
        }
    }

    protected function respuesta_timbrado_pac(int $registro_id, mixed $respuesta, bool $error): void
    {
    }

    public function timbra_xml(_doc $modelo_documento, _etapa $modelo_etapa, _partida $modelo_partida,
                               _cuenta_predial $modelo_predial, _relacion $modelo_relacion,
                               _relacionada $modelo_relacionada, _data_impuestos $modelo_retencion,
                               _sellado $modelo_sello, _data_impuestos $modelo_traslado, _uuid_ext $modelo_uuid_ext,
                               int $registro_id): array|stdClass
    {
        $envio = fn() => $this->timbra_xml_documento(
            $modelo_documento,$modelo_etapa,$modelo_partida,$modelo_predial,$modelo_relacion,
            $modelo_relacionada,$modelo_retencion,$modelo_sello,$modelo_traslado,$modelo_uuid_ext,$registro_id
        );
        if (in_array($this->tabla, ['fc_nota_credito','fc_complemento_pago'], true)
            && _guardia_timbrado_documento::existe($this->link)) {
            try {
                return _guardia_timbrado_documento::ejecutar($this->link,_tipo_cfdi_api::from($this->tabla),$registro_id,$envio);
            } catch (\DomainException $e) {
                return $this->error->error(mensaje: $e->getMessage(),data: []);
            }
        }
        return $envio();
    }

    private function timbra_xml_documento(_doc $modelo_documento, _etapa $modelo_etapa, _partida $modelo_partida,
                               _cuenta_predial $modelo_predial, _relacion $modelo_relacion,
                               _relacionada $modelo_relacionada, _data_impuestos $modelo_retencion,
                               _sellado $modelo_sello, _data_impuestos $modelo_traslado, _uuid_ext $modelo_uuid_ext,
                               int $registro_id): array|stdClass
    {
        $permite_transaccion = $this->verifica_permite_transaccion(modelo_etapa: $modelo_etapa, registro_id: $registro_id);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error verificar transaccion', data: $permite_transaccion);
        }
        $tipo = (new pac())->tipo;
        $timbrada = $modelo_sello->existe(filtro: array($modelo_sello->get_modelo_entidad()->key_id => $registro_id));
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al validar si la factura esta timbrado', data: $timbrada);
        }

        if ($timbrada) {
            return $this->error->error(mensaje: 'Error: la factura ya ha sido timbrada', data: $timbrada);
        }

        $fc_factura = $this->registro(registro_id: $registro_id);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener factura', data: $fc_factura);
        }


        $xml = $this->genera_xml(modelo_documento: $modelo_documento, modelo_etapa: $modelo_etapa,
            modelo_partida: $modelo_partida, modelo_predial: $modelo_predial, modelo_relacion: $modelo_relacion,
            modelo_relacionada: $modelo_relacionada, modelo_retencion: $modelo_retencion,
            modelo_traslado: $modelo_traslado, modelo_uuid_ext: $modelo_uuid_ext, registro_id: $registro_id, tipo: $tipo);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al generar XML', data: $xml);
        }


        $xml_contenido = file_get_contents($xml->doc_documento_ruta_absoluta);


        $filtro_files['fc_csd.id'] = $fc_factura['fc_csd_id'];

        $r_fc_key_pem = (new fc_key_pem(link: $this->link))->filtro_and(filtro: $filtro_files);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener key', data: $r_fc_key_pem);
        }

        $ruta_key_pem = '';
        if((int)$r_fc_key_pem->n_registros === 1){
            $ruta_key_pem = $r_fc_key_pem->registros[0]['doc_documento_ruta_absoluta'];
        }

        $r_fc_cer_pem = (new fc_cer_pem(link: $this->link))->filtro_and(filtro: $filtro_files);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener cer', data: $r_fc_cer_pem);
        }
        $ruta_cer_pem = '';
        if((int)$r_fc_cer_pem->n_registros === 1){
            $ruta_cer_pem = $r_fc_cer_pem->registros[0]['doc_documento_ruta_absoluta'];
        }

        $factura = $this->get_factura(modelo_partida: $modelo_partida, modelo_predial: $modelo_predial,
            modelo_relacion: $modelo_relacion, modelo_relacionada: $modelo_relacionada,
            modelo_retencion: $modelo_retencion, modelo_traslado: $modelo_traslado,
            modelo_uuid_ext: $modelo_uuid_ext, registro_id: $registro_id);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener factura', data: $factura);
        }


        $data_factura = $this->data_factura(row_entidad: $factura);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener datos de la factura', data: $data_factura);
        }



        $pac_prov = (new pac())->pac_prov;
        $this->antes_timbrar_pac($registro_id);
        try {
            $xml_timbrado = (new timbra())->timbra(contenido_xml: $xml_contenido,
                ruta_cer_pem: $ruta_cer_pem, ruta_key_pem: $ruta_key_pem, pac_prov: $pac_prov);
        } catch (\Throwable $error_pac) {
            $this->respuesta_timbrado_pac($registro_id, null, true);
            throw $error_pac;
        }
        $this->respuesta_timbrado_pac($registro_id, $xml_timbrado, errores::$error);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al timbrar XML', data: $xml_timbrado,params: array($fc_factura));
        }


        file_put_contents(filename: $xml->doc_documento_ruta_absoluta, data: $xml_timbrado->xml_sellado);

        $qr_code = $xml_timbrado->qr_code;
        if((new pac())->base_64_qr){
            $qr_code = base64_decode($qr_code);
        }

        $alta_qr = $this->guarda_documento(directorio: "codigos_qr", extension: "jpg", contenido: $qr_code,
            modelo_documento: $modelo_documento, registro_id: $registro_id);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al guardar QR', data: $alta_qr);
        }

        $alta_txt = $this->guarda_documento(directorio: "textos", extension: "txt", contenido: $xml_timbrado->txt,
            modelo_documento: $modelo_documento, registro_id: $registro_id);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al guardar TXT', data: $alta_txt);
        }

        $datos_xml = $this->get_datos_xml(ruta_xml: $xml->doc_documento_ruta_absoluta);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener datos del XML', data: $datos_xml);
        }

        $cfdi_sellado = $modelo_sello->maqueta_datos(
            codigo: $datos_xml['cfdi_comprobante']['NoCertificado'],
            descripcion: $datos_xml['cfdi_comprobante']['NoCertificado'],
            comprobante_sello: $datos_xml['cfdi_comprobante']['Sello'],
            comprobante_certificado: $datos_xml['cfdi_comprobante']['Certificado'],
            comprobante_no_certificado: $datos_xml['cfdi_comprobante']['NoCertificado'],
            complemento_tfd_sl: "", complemento_tfd_fecha_timbrado: $datos_xml['tfd']['FechaTimbrado'],
            complemento_tfd_no_certificado_sat: $datos_xml['tfd']['NoCertificadoSAT'],
            complemento_tfd_rfc_prov_certif: $datos_xml['tfd']['RfcProvCertif'],
            complemento_tfd_sello_cfd: $datos_xml['tfd']['SelloCFD'],
            complemento_tfd_sello_sat: $datos_xml['tfd']['SelloSAT'], uuid: $datos_xml['tfd']['UUID'],
            complemento_tfd_tfd: "", cadena_complemento_sat: $xml_timbrado->txt, key_entidad_id: $this->key_id,
            registro_id: $registro_id);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al maquetar datos para cfdi sellado', data: $cfdi_sellado);
        }

        $alta = $modelo_sello->alta_registro(registro: $cfdi_sellado);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al dar de alta cfdi sellado', data: $alta);
        }

        $r_alta_factura_etapa = (new pr_proceso(link: $this->link))->inserta_etapa(adm_accion: __FUNCTION__, fecha: '',
            modelo: $this, modelo_etapa: $modelo_etapa, registro_id: $registro_id);
        if(errores::$error){
            return $this->error->error(mensaje: 'Error al insertar etapa', data: $r_alta_factura_etapa);
        }

        return $cfdi_sellado;
    }

    /**
     * Obtiene el total de una factura
     * @param int $registro_id Identificador de factura
     * @param _partida $modelo_partida
     * @param string $name_entidad
     * @return float|array
     * @version 0.127.26
     */
    public function total(_partida $modelo_partida, string $name_entidad, int $registro_id): float|array
    {

        if ($registro_id <= 0) {
            return $this->error->error(mensaje: 'Error registro_id debe ser mayor a 0', data: $registro_id);
        }

        $sub_total = $this->sub_total(modelo_partida: $modelo_partida,
            name_entidad: $name_entidad, registro_id: $registro_id);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener sub total', data: $sub_total);
        }
        $descuento = $this->get_factura_descuento(registro_id: $registro_id);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener descuento', data: $descuento);
        }

        $total = $sub_total - $descuento;

        $total = round($total, 2);
        if ($total <= 0.0) {
            return $this->error->error(mensaje: 'Error total debe ser mayor a 0', data: $total);
        }

        return $total;

    }

    final public function ultima_etapa(_etapa $modelo_etapa, int $registro_id)
    {
        $filtro[$this->key_filtro_id] = $registro_id;
        $order[$modelo_etapa->tabla.'.fecha'] = 'DESC';
        $order[$modelo_etapa->tabla.'.id'] = 'DESC';
        $r_etapas = $modelo_etapa->filtro_and(filtro: $filtro, limit: 1, order: $order);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener r_etapas', data: $r_etapas);
        }
        $ultima_etapa = new stdClass();
        if($r_etapas->n_registros > 0){
            $ultima_etapa = $r_etapas->registros_obj[0];
        }

        return $ultima_etapa;

    }

    private function ultimo_folio(int $fc_csd_id){

        $data = $this->data_para_folio(fc_csd_id: $fc_csd_id);
        if(errores::$error){
            return $this->error->error(mensaje: 'Error al obtener data para folio', data: $data);
        }
        $number_folio = $this->number_folio(fc_csd_serie: $data->fc_csd_serie,r_registro:  $data->r_registro);
        if(errores::$error){
            return $this->error->error(mensaje: 'Error al obtener number_folio', data: $number_folio);
        }

        $folio_str = $this->folio_str(number_folio: $number_folio);
        if(errores::$error){
            return $this->error->error(mensaje: 'Error al obtener folio_str', data: $folio_str);
        }

        return $data->fc_csd_serie.'-'.$folio_str;

    }

    /**
     * REG
     * Valida si una transacción puede ser realizada en función de las etapas previas.
     *
     * Este método revisa las etapas asociadas a un registro y determina si la transacción es permitida.
     * Si la entidad ya ha sido "TIMBRADO" o "CANCELADO", la transacción no puede continuar.
     *
     * @param array $etapas Lista de etapas asociadas a una entidad.
     *        Cada etapa es un array con una clave `'pr_etapa_descripcion'` que define su estado.
     *        Ejemplo de entrada válida:
     *        ```php
     *        $etapas = [
     *            ['pr_etapa_descripcion' => 'CREADO'],
     *            ['pr_etapa_descripcion' => 'TIMBRADO']
     *        ];
     *        ```
     *        Ejemplo de entrada inválida:
     *        ```php
     *        $etapas = "TIMBRADO"; // Generará un error por no ser un array
     *        ```
     *
     * @return bool Retorna `true` si la transacción está permitida, `false` si está bloqueada.
     *
     *         Ejemplo de salida cuando la transacción está permitida:
     *         ```php
     *         true
     *         ```
     *
     *         Ejemplo de salida cuando la transacción está bloqueada:
     *         ```php
     *         false
     *         ```
     *
     * @throws errores Si `$etapas` no es un array válido.
     */
    private function valida_permite_transaccion(array $etapas): bool
    {
        $permite_transaccion = true;
        foreach ($etapas as $etapa){
            if($etapa['pr_etapa_descripcion'] === 'TIMBRADO'){
                $permite_transaccion = false;
            }
            if($etapa['pr_etapa_descripcion'] === 'CANCELADO'){
                $permite_transaccion = false;
            }
        }
        return $permite_transaccion;
    }

    /**
     * REG
     * Verifica si una transacción es permitida para un registro en función de sus etapas.
     *
     * Este método consulta las etapas asociadas a un registro y determina si puede ser modificado o eliminado.
     * Si el registro está en una etapa como "TIMBRADO" o "CANCELADO", la transacción será denegada.
     *
     * @param _etapa $modelo_etapa Modelo de etapas utilizado para validar la transacción.
     * @param int $registro_id Identificador único del registro a evaluar.
     *        Ejemplo válido:
     *        ```php
     *        $registro_id = 123;
     *        ```
     *        Ejemplo inválido:
     *        ```php
     *        $registro_id = -5; // Generará un error porque debe ser mayor a 0
     *        ```
     *
     * @return bool|array Retorna `true` si la transacción es permitida, `false` si no lo es.
     *         En caso de error, devuelve un array con el mensaje y los detalles del error.
     *
     *         Ejemplo de salida cuando la transacción es permitida:
     *         ```php
     *         true
     *         ```
     *
     *         Ejemplo de salida cuando la transacción no es permitida:
     *         ```php
     *         [
     *             'mensaje' => 'Error no se permite la eliminación',
     *             'data' => false
     *         ]
     *         ```
     *
     *         Ejemplo de salida cuando hay un error en la validación:
     *         ```php
     *         [
     *             'mensaje' => 'Error al obtener permite_transaccion',
     *             'data' => [...]
     *         ]
     *         ```
     *
     * @throws errores Si `$registro_id` es menor o igual a 0.
     * @throws errores Si ocurre un error al obtener las etapas del registro.
     */
    final public function verifica_permite_transaccion(_etapa $modelo_etapa, int $registro_id): bool|array
    {
        if($registro_id <= 0){
            return $this->error->error(mensaje: 'Error registro_id debe ser mayor a 0', data: $registro_id,
                es_final: true);
        }

        $permite_transaccion = $this->permite_transaccion(modelo_etapa: $modelo_etapa, registro_id: $registro_id);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener permite_transaccion', data: $permite_transaccion);
        }

        if(!$permite_transaccion){
            return $this->error->error(mensaje: 'Error no se permite la eliminacion', data: $permite_transaccion);
        }
        return $permite_transaccion;
    }




}
