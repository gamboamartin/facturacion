<?php

namespace gamboamartin\facturacion\models;

use config\generales;
use gamboamartin\comercial\models\com_sucursal;
use gamboamartin\errores\errores;
use PDO;
use PDOException;
use stdClass;

class fc_factura extends _transacciones_fc
{
    private bool $aplica_relacion_agentes = false;
    private ?_timbrado_guardia $guardia_timbrado = null;
    private ?_prefactura_validacion_guardia $guardia_validacion = null;

    public function __construct(PDO $link, bool $valida_atributos_criticos = true)
    {
        $tabla = 'fc_factura';

        // Las sesiones previas a esta ampliación conservan el esquema anterior del ORM.
        if (isset($_SESSION) && is_array($_SESSION) && empty($_SESSION['_fc_factura_global_columnas_v1'])) {
            unset($_SESSION['campos_tabla'][$tabla], $_SESSION['columnas_completas'][$tabla]);
            $_SESSION['_fc_factura_global_columnas_v1'] = true;
        }

        $fc_factura_uuid = "IFNULL($tabla.folio_fiscal,'SIN UUID')";

        $columnas_extra['fc_factura_uuid'] = $fc_factura_uuid;

        parent::__construct(link: $link, tabla: $tabla, columnas_extra: $columnas_extra,
            valida_atributos_criticos: $valida_atributos_criticos);

        $this->NAMESPACE = __NAMESPACE__;

        $this->etiqueta = 'Factura';
        $this->key_fc_id = 'fc_factura_id';

        $conf_generales = new generales();
        if (isset($conf_generales->aplica_relacion_agentes)) {
            $this->aplica_relacion_agentes =$conf_generales->aplica_relacion_agentes;
        }

    }

    public function timbra_xml(_doc $modelo_documento, _etapa $modelo_etapa, _partida $modelo_partida,
                               _cuenta_predial $modelo_predial, _relacion $modelo_relacion,
                               _relacionada $modelo_relacionada, _data_impuestos $modelo_retencion,
                               _sellado $modelo_sello, _data_impuestos $modelo_traslado, _uuid_ext $modelo_uuid_ext,
                               int $registro_id): array|stdClass
    {
        $guardia = new _timbrado_guardia($this->link);
        $descarte = new _emision_descarte_api($this->link);
        try {
            $descarte->exige_no_descartada($registro_id);
            $resultado = $guardia->ejecutar($registro_id, function () use ($guardia, $descarte, $modelo_documento, $modelo_etapa,
                $modelo_partida, $modelo_predial, $modelo_relacion, $modelo_relacionada, $modelo_retencion,
                $modelo_sello, $modelo_traslado, $modelo_uuid_ext, $registro_id): array|stdClass {
                $descarte->exige_no_descartada($registro_id);
                $this->guardia_timbrado = $guardia;
                $this->guardia_validacion = new _prefactura_validacion_guardia($this->link, _prefactura_acceso::usuario_sesion());
                try {
                    $this->guardia_validacion->iniciar($registro_id);
                    return parent::timbra_xml(
                        modelo_documento: $modelo_documento, modelo_etapa: $modelo_etapa,
                        modelo_partida: $modelo_partida, modelo_predial: $modelo_predial,
                        modelo_relacion: $modelo_relacion, modelo_relacionada: $modelo_relacionada,
                        modelo_retencion: $modelo_retencion, modelo_sello: $modelo_sello,
                        modelo_traslado: $modelo_traslado, modelo_uuid_ext: $modelo_uuid_ext, registro_id: $registro_id
                    );
                } catch (_bloqueo_revision_emision $bloqueo) {
                    // También cubre la confirmación de la revisión inmediatamente antes del PAC.
                    $diagnostico=$bloqueo->diagnostico($this->link,$registro_id);
                    errores::$error=true;
                    return ['error'=>1,'bloqueo_revision'=>$diagnostico];
                } finally {
                    $this->guardia_validacion->cancelar();
                    $this->guardia_validacion = null;
                    $this->guardia_timbrado = null;
                }
            });
            if (is_array($resultado) && !empty($resultado['ya_timbrada'])) {
                return $this->error->error(mensaje: 'Error: la factura ya ha sido timbrada', data: $resultado);
            }
            return $resultado;
        } catch (_cliente_error_api $error) {
            return $this->error->error(mensaje: $error->getMessage(), data: $registro_id);
        } catch (PDOException) {
            return $this->error->error(mensaje: 'No se pudo conservar el control del timbrado. Revise el estado del intento.', data: $registro_id);
        } catch (\RuntimeException $error) {
            return $this->error->error(mensaje: $error->getMessage(), data: $registro_id);
        } catch (\Throwable) {
            return $this->error->error(mensaje: 'No se pudo completar el timbrado. Revise el estado del intento.', data: $registro_id);
        }
    }

    protected function antes_timbrar_pac(int $registro_id): void
    {
        if ($this->guardia_timbrado === null) {
            throw new \RuntimeException('No se inicializó la protección del intento de timbrado.');
        }
        $this->guardia_validacion?->confirmar($registro_id);
        $this->guardia_timbrado->antes_pac($registro_id);
    }

    protected function respuesta_timbrado_pac(int $registro_id, mixed $respuesta, bool $error): void
    {
        if ($this->guardia_timbrado === null) {
            throw new \RuntimeException('No se inicializó la protección del intento de timbrado.');
        }
        $this->guardia_timbrado->respuesta_pac($registro_id, $respuesta, $error);
    }

    public function alta_bd(): array|stdClass
    {
        if (array_intersect(['global_periodicidad', 'global_meses', 'global_anio'], array_keys($this->registro)) !== []) {
            $registro = (new _informacion_global())->normaliza_registro($this->registro);
            if (errores::$error) {
                return $registro;
            }
            $this->registro = $registro;
        }
        $this->modelo_email = new fc_email(link: $this->link);
        $this->modelo_etapa = new fc_factura_etapa(link: $this->link);

        $this->registro['aplica_saldo'] = 'inactivo';

        $r_alta_bd = parent::alta_bd(); // TODO: Change the autogenerated stub
        if(errores::$error){
            return $this->error->error(mensaje: 'Error al insertar',data:  $r_alta_bd);
        }

        $regenera = (new _saldos_fc())->regenera_saldos(fc_factura_id: $r_alta_bd->registro_id,link: $this->link);
        if(errores::$error){
            return $this->error->error(mensaje: 'Error al regenera',data:  $regenera);
        }

        $fc_factura_id = $r_alta_bd->registro_id;


        $rs = $this->actualiza_recalcula_comison_cliente(fc_factura_id: $fc_factura_id);
        if(errores::$error){
            return $this->error->error(
                mensaje: 'Error al actualizar y calcular comision en la factura',
                data:  $rs
            );
        }

        $rs = $this->actualiza_agente_operacion_en_fc_factura(fc_factura_id: $fc_factura_id);
        if(errores::$error){
            return $this->error->error(
                mensaje: 'Error al actualiza_agente_operacion_alta en la factura',
                data:  $rs
            );
        }

        if ($this->aplica_relacion_agentes) {
            $rs = $this->actualiza_agente_asesor_en_fc_factura(fc_factura_id: $fc_factura_id);
            if(errores::$error){
                return $this->error->error(
                    mensaje: 'Error al actualiza_agente_asesor_en_fc_factura en la factura',
                    data:  $rs
                );
            }
        }


        return $r_alta_bd;
    }

    public function activa_bd(bool $reactiva = false, int $registro_id = -1): array|stdClass
    {
        $id = $registro_id > 0 ? $registro_id : $this->registro_id;
        try {
            return (new _emision_descarte_api($this->link))->protege_mutacion($id,
                fn(): array|stdClass => parent::activa_bd($reactiva,$registro_id));
        } catch (_cliente_error_api $error) {
            return $this->error->error(mensaje: $error->getMessage(), data: $id);
        }
    }

    public function activa_todo(): array
    {
        $descarte = new _emision_descarte_api($this->link);
        if (!$this->aplica_transacciones_base || !$descarte->instalada()) {
            return parent::activa_todo();
        }
        $descarte->activa_disponibles();
        return ['mensaje'=>'Facturas disponibles activadas con éxito','sql'=>'UPDATE fc_factura'];
    }

    public function elimina_todo(): array
    {
        return $this->protege_baja_masiva(fn(): array => parent::elimina_todo());
    }

    public function elimina_full_childrens(): array
    {
        return $this->protege_baja_masiva(fn(): array => parent::elimina_full_childrens());
    }

    private function protege_baja_masiva(callable $baja): array
    {
        try {
            return (new _emision_descarte_api($this->link))->protege_baja_masiva($baja);
        } catch (_cliente_error_api $error) {
            return $this->error->error(mensaje: $error->getMessage(),data: []);
        }
    }

    public function elimina_bd(int $id): array|stdClass
    {
        try {
            return (new _prefactura_baja_factura($this->link))->ejecutar($id,
                fn(): array|stdClass => (new _emision_descarte_api($this->link))->protege_mutacion($id,
                    fn(): array|stdClass => $this->elimina_factura($id)));
        } catch (_prefactura_baja_bloqueada|_cliente_error_api $error) {
            return $this->error->error(mensaje: $error->getMessage(), data: $id);
        }
    }

    private function elimina_factura(int $id): array|stdClass
    {
        $this->modelo_etapa = new fc_factura_etapa(link: $this->link);
        $this->modelo_partida = new fc_partida(link: $this->link);
        $this->modelo_documento = new fc_factura_documento(link: $this->link);
        $this->modelo_email = new fc_email(link: $this->link);
        $this->modelo_sello = new fc_cfdi_sellado(link: $this->link);
        $this->modelo_relacionada = new fc_factura_relacionada(link: $this->link);
        $this->modelo_notificacion = new fc_notificacion(link: $this->link);
        $this->modelo_relacion = new fc_relacion(link: $this->link);

        $filtro['fc_factura.id'] = $id;
        $del = (new fc_factura_automatica(link: $this->link))->elimina_con_filtro_and(filtro:$filtro);
        if(errores::$error){
            return $this->error->error(mensaje: 'Error al eliminar',data:  $del);
        }
//        if ((new generales())->aplica_relacion_layout_factura) {
//
//        }

        $r_elimina_bd = parent::elimina_bd(id: $id); // TODO: Change the autogenerated stub
        if(errores::$error){
            return $this->error->error(mensaje: 'Error al eliminar',data:  $r_elimina_bd);
        }
        return $r_elimina_bd;
    }


    public function modifica_bd(array $registro, int $id, bool $reactiva = false,
                                bool $verifica_permite_transaccion = true): array|stdClass
    {
        $cobro = [..._prefactura::CABECERA_IDS,'fecha','exportacion','global_periodicidad','global_meses',
            'global_anio','com_tipo_producto_id','sub_total_base','sub_total','total_descuento','total_traslados',
            'total_retenciones','total'];
        $modificar = fn(): array|stdClass => (new _emision_descarte_api($this->link))->protege_mutacion(
            $id, fn(): array|stdClass => $this->modifica_factura($registro,$id,$reactiva,$verifica_permite_transaccion)
        );
        try {
            if (array_intersect($cobro,array_keys($registro)) !== []) {
                return _factura_propuesta::editar($this->link, fn(): array => [$id], $modificar, $this->error);
            }
            return $modificar();
        } catch (_cliente_error_api $error) {
            return $this->error->error(mensaje: $error->getMessage(), data: $id);
        }
    }

    private function modifica_factura(array $registro, int $id, bool $reactiva,
                                      bool $verifica_permite_transaccion): array|stdClass
    {
        if (array_intersect(['global_periodicidad', 'global_meses', 'global_anio'], array_keys($registro)) !== []) {
            $registro = (new _informacion_global())->normaliza_registro($registro);
            if (errores::$error) {
                return $registro;
            }
        }
        $this->modelo_etapa = new fc_factura_etapa(link: $this->link);

        $r_modifica_bd = parent::modifica_bd(registro: $registro,id:  $id,reactiva:  $reactiva,
            verifica_permite_transaccion: $verifica_permite_transaccion); // TODO: Change the autogenerated stub
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al modificar', data: $r_modifica_bd);
        }

        $rs = $this->recalcula_porcentaje_comision_cliente(fc_factura_id: $id);
        if (errores::$error) {
            return $this->error->error(
                mensaje: 'Error al calcular comision en la factura',
                data: $rs
            );
        }


        return $r_modifica_bd;
    }

    public function valida_cep(string $fecha, string $clave_rastreo, string $insitucion_emisora, string $insitucion_receptora,
                               string $cuenta, float $monto, string $receptor_participante): array
    {
        $respuesta = (new _transferencia())->validar(
            fecha: $fecha,
            clave_rastreo: $clave_rastreo,
            insitucion_emisora: $insitucion_emisora,
            insitucion_receptora: $insitucion_receptora,
            cuenta: $cuenta,
            monto: $monto,
            receptor_participante: $receptor_participante
        );
        if(errores::$error){
            return $this->error->error(mensaje: 'Error al validar CEP',data:  $respuesta);
        }

        return $respuesta;
    }

    public function recalcula_porcentaje_comision_cliente(int $fc_factura_id)
    {
        $fc_factura_data = $this->obtener_datos_factura(fc_factura_id: $fc_factura_id);
        if (errores::$error) {
            return $this->error->error(
                mensaje: 'Error al obtener fc_factura_data',
                data:  $fc_factura_data
            );
        }

        $total_factura = $fc_factura_data['fc_factura_total'];

        $sub_total_factura = $fc_factura_data['fc_factura_sub_total'];
        $porcentaje_comision_cliente = $fc_factura_data['fc_factura_porcentaje_comision_cliente'];

        $valor_base = $sub_total_factura / (1 + ($porcentaje_comision_cliente / 100));
        $valor_comision = round($sub_total_factura - $valor_base, 2);

        $consulta = "UPDATE fc_factura SET ";
        $consulta .= " fc_factura.comision_cliente = {$valor_comision},";
        $consulta .= " fc_factura.monto_por_asignar = {$total_factura}";
        $consulta .= " WHERE fc_factura.id = {$fc_factura_id}";
        $rs = $this->ejecuta_sql($consulta);
        if(errores::$error){
            return (new errores())->error('Error al modificar la comision de fc_layout_nom ', $rs);
        }

        return [];
    }

    public function actualiza_porcentaje_comision(int $fc_factura_id)
    {
        $fc_factura_data = $this->obtener_datos_factura(fc_factura_id: $fc_factura_id);
        if (errores::$error) {
            return $this->error->error(
                mensaje: 'Error al obtener fc_factura_data',
                data:  $fc_factura_data
            );
        }

        $nuevo_porcentaje_comision = $fc_factura_data['com_cliente_porcentaje_comision'];

        $consulta = "UPDATE fc_factura SET ";
        $consulta .= " fc_factura.porcentaje_comision_cliente = {$nuevo_porcentaje_comision}";
        $consulta .= " WHERE fc_factura.id = {$fc_factura_id}";
        $rs = $this->ejecuta_sql($consulta);
        if(errores::$error){
            return (new errores())->error('Error al modificar la comision de fc_layout_nom ', $rs);
        }

        return $nuevo_porcentaje_comision;

    }

    private function obtener_datos_factura(int $fc_factura_id)
    {

        $this->registro_id = $fc_factura_id;
        $rs = $this->obten_data();
        if (errores::$error) {
            return $this->error->error(
                mensaje: 'Error al obten_data de fc_factura',
                data:  $rs
            );
        }

        return $rs;
    }

    private function actualiza_recalcula_comison_cliente(int $fc_factura_id)
    {
        $fc_factura_data = $this->obtener_datos_factura(fc_factura_id: $fc_factura_id);
        if (errores::$error) {
            return $this->error->error(
                mensaje: 'Error al obtener fc_factura_data',
                data:  $fc_factura_data
            );
        }

        $total_factura = $fc_factura_data['fc_factura_total'];

        $sub_total_factura = $fc_factura_data['fc_factura_sub_total'];
        $nuevo_porcentaje_comision = $fc_factura_data['com_cliente_porcentaje_comision'];


        $valor_base = $sub_total_factura / (1 + ($nuevo_porcentaje_comision / 100));
        $valor_comision = round($sub_total_factura - $valor_base, 2);

        $consulta = "UPDATE fc_factura SET ";
        $consulta .= " fc_factura.comision_cliente = {$valor_comision} ,";
        $consulta .= " fc_factura.monto_por_asignar = {$total_factura},";
        $consulta .= " fc_factura.porcentaje_comision_cliente = {$nuevo_porcentaje_comision}";
        $consulta .= " WHERE fc_factura.id = {$fc_factura_id}";
        $rs = $this->ejecuta_sql($consulta);
        if(errores::$error){
            return (new errores())->error('Error al actualiza_recalcula_comison_cliente', $rs);
        }

        return [];
    }

    public function asigna_bd(int $id): array
    {

        $consulta = "UPDATE {$this->tabla} SET {$this->tabla}.asignado_fc_layout = 'activo' WHERE {$this->tabla}.id = {$id}";
        $rs = $this->ejecuta_sql($consulta);
        if(errores::$error){
            return (new errores())->error("Error al asignar {$this->tabla}", $rs);
        }

        return [];
    }

    public function desasigna_bd(int $id): array
    {

        $consulta = "UPDATE {$this->tabla} SET {$this->tabla}.asignado_fc_layout = 'inactivo' WHERE {$this->tabla}.id = {$id}";
        $rs = $this->ejecuta_sql($consulta);
        if(errores::$error){
            return (new errores())->error("Error al desasignar {$this->tabla}", $rs);
        }

        return [];
    }

    public function obtener_facturas_con_sucursal(int $com_sucursal_id): array
    {
        $com_sucursal_modelo = new com_sucursal($this->link);
        $com_sucursal_modelo->registro_id = $com_sucursal_id;
        $rs1 = $com_sucursal_modelo->obten_data(columnas: ['com_cliente_id']);
        if (errores::$error) {
            return $this->error->error(
                mensaje: 'Error al obtener data de sucursal',
                data:  $rs1
            );
        }

        $com_cliente_id = $rs1['com_cliente_id'];

        $filtro = [
            'com_cliente.id' => $com_cliente_id,
            'fc_factura.etapa' => 'TIMBRADO',
            'fc_factura.asignado_fc_layout' => 'inactivo',
        ];

        $columnas = [
            'fc_factura_folio','fc_factura_total','com_cliente_razon_social',
            'fc_factura_fecha','fc_factura_id'
        ];

        $rs2 = $this->filtro_and(columnas: $columnas, filtro: $filtro);
        if (errores::$error) {
            return $this->error->error(
                mensaje: 'Error al obtener facturas',
                data:  $rs2
            );
        }

        return $rs2->registros;

    }

    public function obtener_registros_reporte_facturacion(array $request): array
    {
        $fecha_inicial = $request['fecha_inicio'];
        $fecha_fin = $request['fecha_fin'];

        $filtro_rango['fc_factura.fecha']['valor1'] = "$fecha_inicial 00:00:00";
        $filtro_rango['fc_factura.fecha']['valor2'] = "$fecha_fin 23:59:59";

        $filtro = ['fc_factura.etapa' => 'TIMBRADO'];

        $rs = $this->filtro_and(filtro: $filtro, filtro_rango: $filtro_rango);
        if(errores::$error){
            return (new errores())->error("Error al obtener datos", $rs);
        }

        return $rs->registros;
    }

    public function actualiza_agente_asesor_en_fc_factura(
        int $fc_factura_id
    ):array {
        $modelo_fc_factura = new fc_factura($this->link);
        $modelo_fc_factura->registro_id = $fc_factura_id;
        $data = $modelo_fc_factura->obten_data(columnas: ['com_cliente_com_agente_asesor_id']);

        if(errores::$error){
            return (new errores())->error(
                mensaje: "Error al fc_factura data",
                data: $data
            );
        }

        $agente_asesor_id = $data['com_cliente_com_agente_asesor_id'];

        $consulta = "UPDATE fc_factura SET ";
        $consulta .= " fc_factura.agente_asesor_id = {$agente_asesor_id}";
        $consulta .= " WHERE fc_factura.id = {$fc_factura_id}";
        $rs = $this->ejecuta_sql($consulta);
        if(errores::$error){
            return (new errores())->error(
                mensaje: "Error al modificar agente_asesor_id en fc_factura",
                data: $rs
            );
        }

        return [];
    }

    public function actualiza_agente_operacion_en_fc_factura(
        int $fc_factura_id,
        string $campo = 'agente_operacion_alta_id'
    ):array {
        $agente_operacion_id = (new com_agente(link: $this->link))->obtener_agente_operador_id();
        if(errores::$error){
            return (new errores())->error(
                mensaje: "Error al obtener_agente_operador_id",
                data: $agente_operacion_id
            );
        }

        if ($agente_operacion_id === -1) {
            return [];
        }

        $consulta = "UPDATE fc_factura SET ";
        $consulta .= " fc_factura.{$campo} = {$agente_operacion_id}";
        $consulta .= " WHERE fc_factura.id = {$fc_factura_id}";
        $rs = $this->ejecuta_sql($consulta);
        if(errores::$error){
            return (new errores())->error(
                mensaje: "Error al modificar agente_operacion_alta_id en fc_factura",
                data: $rs
            );
        }

        return [];
    }


    public function obtener_registros_reporte_ventas(array $request): array
    {
        $fecha_inicial = $request['fecha_inicio'];
        $fecha_fin = $request['fecha_fin'];

        $filtro_rango['fc_factura.fecha']['valor1'] = "$fecha_inicial 00:00:00";
        $filtro_rango['fc_factura.fecha']['valor2'] = "$fecha_fin 23:59:59";

        $filtro = ['fc_factura.etapa' => 'TIMBRADO'];

        $rs = $this->filtro_and(filtro: $filtro, filtro_rango: $filtro_rango);
        if(errores::$error){
            return (new errores())->error("Error al obtener datos", $rs);
        }

        return $rs->registros;
    }

    public function obten_registros_relacionables(int $com_cliente_id)
    {
        $query = "
                SELECT
                    fc_factura.id as fc_factura_id,
                    fc_factura.folio as fc_factura_folio,
                    fc_factura.total as fc_factura_total,
                    com_cliente.razon_social as com_cliente_razon_social,
                    fc_factura.fecha as fc_factura_fecha,
                    fc_factura.asignado_fc_layout,
                    fc_factura.monto_por_asignar
                FROM
                    fc_factura
                    LEFT JOIN com_sucursal ON fc_factura.com_sucursal_id = com_sucursal.id
                    LEFT JOIN com_cliente ON com_sucursal.com_cliente_id = com_cliente.id
                    WHERE
                    com_cliente.id = :com_cliente_id 
                    AND fc_factura.etapa = 'TIMBRADO' 
                    AND (fc_factura.asignado_fc_layout = 'inactivo' OR fc_factura.monto_por_asignar > 0)
        ";

        try {
            $stmt = $this->link->prepare($query);
            $stmt->execute([
                ':com_cliente_id' => $com_cliente_id,
            ]);
            $rs = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            return (new errores())->error(
                mensaje: $e->getMessage(),
                data:  $e
            );
        }

        return $rs;
    }

    public function obtener_registro_de_relaciones(int $factura_id): array
    {
        $response = [];

        $this->registro_id = $factura_id;
        $rs = $this->obten_data(
            columnas: [
                'fc_factura_id',
                'fc_factura_folio',
                'fc_factura_total',
                'fc_factura_monto_por_asignar',
                'com_cliente_razon_social'
            ]
        );
        if(errores::$error){
            return (new errores())->error("Error al obtener info de la factura", $rs);
        }

        $link_nueva_relacion = "index.php?seccion=fc_factura&accion=asigna_layout_nom&adm_menu_id=44";
        $link_nueva_relacion .= "&session_id={$_GET['session_id']}&registro_id={$rs['fc_factura_id']}";

        $rs['url'] = $link_nueva_relacion;
        $response['factura'] = $rs;

        $fc_layout_factura_modelo = new fc_layout_factura(link: $this->link);

        $data = $fc_layout_factura_modelo->filtro_and(
            columnas: [
                'fc_layout_factura_id',
                'fc_layout_factura_monto_relacionado',
                'fc_layout_nom_id',
                'fc_factura_id',
                'fc_layout_nom_codigo',
                'fc_layout_nom_total',
                'com_cliente_razon_social',
                'fc_layout_periodo_descripcion_select'
            ],
            filtro: [
                'fc_layout_factura.fc_factura_id' => $factura_id
            ]
        );

        if(errores::$error){
            return (new errores())->error("Error filtrar en fc_layout_factura", $data);
        }

        $data = $data->registros;

        $relaciones = [];
        foreach ($data as $key => $registro) {
            $link = "index.php?seccion=fc_factura&accion=elimina_relacion";
            $link .= "&registro_id={$registro['fc_layout_factura_id']}";
            $link .= "&session_id={$_GET['session_id']}";
            $link .= "&view=factura&view_id={$registro['fc_factura_id']}";
            $link .= "&adm_menu_id=44";
            $relaciones[$key] = $registro;
            $relaciones[$key]['url_eliminar'] = $link;
        }

        $response['relaciones'] = $relaciones;

        return $response;
    }

     /**
     * Resumen para el dashboard de la lista de facturas (solo facturas TIMBRADAS).
     */
    public function obtener_indicadores_listado(): array
    {
        // Los alcances personalizados siguen pasando por el generador de filtros ORM.
        $agregado = get_class($this) === self::class && empty($this->filtro_seguridad)
            && empty($this->aplica_seguridad);
        if ($agregado) {
            try { $agregado = $this->link->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'; }
            catch (\Throwable) { $agregado = false; }
        }
        return $agregado ? $this->indicadores_agregados() : $this->indicadores_por_orm();
    }

    /** Transfiere totales y una página de sellos, en lugar de todo el historial. */
    private function indicadores_agregados(): array
    {
        try {
            $q = $this->link->prepare("SELECT COUNT(*) AS facturas, COALESCE(SUM(f.total),0) AS importe,
                COUNT(DISTINCT COALESCE(c.id,0)) AS clientes
                FROM fc_factura f LEFT JOIN com_sucursal s ON s.id=f.com_sucursal_id
                LEFT JOIN com_cliente c ON c.id=s.com_cliente_id WHERE f.etapa=?");
            $q->execute(['TIMBRADO']);
            $totales = $q->fetch(PDO::FETCH_ASSOC);
            $resultado = ['facturas'=>(int)$totales['facturas'], 'importe'=>round((float)$totales['importe'],2),
                'clientes'=>(int)$totales['clientes'], 'ultima'=>''];
            if ($resultado['facturas'] === 0) return $resultado;
            // La proyección normalizada sólo ordena. La validación PHP mantiene las
            // reglas previas, incluso fechas imposibles y espacios de XML históricos.
            $fecha = "REPLACE(REPLACE(REPLACE(REPLACE(TRIM(t.complemento_tfd_fecha_timbrado),CHAR(9),''),CHAR(13),''),CHAR(10),''),'T',' ')";
            $pagina = 100;
            for ($offset=0; ; $offset+=$pagina) {
                $q = $this->link->prepare("SELECT f.id AS fc_factura_id, f.serie AS fc_factura_serie,
                    f.folio AS fc_factura_folio, t.complemento_tfd_fecha_timbrado AS fecha
                    FROM fc_cfdi_sellado t JOIN fc_factura f ON f.id=t.fc_factura_id
                    WHERE f.etapa=? ORDER BY $fecha DESC, f.id DESC LIMIT $pagina OFFSET $offset");
                $q->execute(['TIMBRADO']);
                $sellos = $q->fetchAll(PDO::FETCH_ASSOC);
                foreach ($sellos as $sello) {
                    if ($this->fecha_indicador_valida((string)$sello['fecha']) !== null) {
                        $resultado['ultima'] = $this->folio_indicador($sello);
                        return $resultado;
                    }
                }
                if (count($sellos) < $pagina) return $resultado;
            }
        } catch (\Throwable) {
            return $this->error->error(mensaje:'Error al obtener indicadores de facturación',data:[]);
        }
    }

    private function fecha_indicador_valida(string $fecha): ?string
    {
        $fecha = str_replace('T',' ',trim($fecha," \t\r\n"));
        if (!preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}\z/',$fecha)) return null;
        $instante = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$fecha);
        return $instante !== false && !str_starts_with($fecha,'0000-')
            && $instante->format('Y-m-d H:i:s') === $fecha ? $fecha : null;
    }

    /** Compatibilidad con filtros de seguridad, modelos derivados y otros drivers. */
    private function indicadores_por_orm(): array
    {
        $r_facturas = $this->filtro_and(
            columnas: ['fc_factura_id', 'fc_factura_serie', 'fc_factura_folio', 'fc_factura_total', 'com_cliente_id'],
            filtro: ['fc_factura.etapa' => 'TIMBRADO']
        );
        if (errores::$error) {
            return $this->error->error(
                mensaje: 'Error al obtener facturas timbradas para indicadores',
                data: $r_facturas
            );
        }

        $facturas = 0;
        $importe = 0.0;
        $clientes = [];
        $facturas_por_id = [];

        foreach ($r_facturas->registros as $registro) {
            $facturas++;
            $importe += (float)$registro['fc_factura_total'];
            $clientes[$registro['com_cliente_id']] = true;
            $facturas_por_id[(int)$registro['fc_factura_id']] = $registro;
        }

        $ultima_id = 0;
        $ultima_fecha = '';
        $ultima_folio = '';
        if ($facturas_por_id !== []) {
            // El id indica cuándo se creó la factura, no cuándo se timbró. Leer el
            // FechaTimbrado conservado del TFD sin multiplicar los totales por sellos.
            $r_sellos = (new fc_cfdi_sellado(link: $this->link))->filtro_and(
                columnas: ['fc_factura_id', 'fc_cfdi_sellado_complemento_tfd_fecha_timbrado'],
                filtro: ['fc_factura.etapa' => 'TIMBRADO']
            );
            if (errores::$error) {
                return $this->error->error(
                    mensaje: 'Error al obtener fechas de timbrado para indicadores',
                    data: $r_sellos
                );
            }
            foreach ($r_sellos->registros as $sello) {
                $id = (int)$sello['fc_factura_id'];
                if (!isset($facturas_por_id[$id])) {
                    continue;
                }
                $fecha = $this->fecha_indicador_valida((string)$sello['fc_cfdi_sellado_complemento_tfd_fecha_timbrado']);
                if ($fecha === null) continue;
                if ($fecha > $ultima_fecha || ($fecha === $ultima_fecha && $id > $ultima_id)) {
                    $ultima_id = $id;
                    $ultima_fecha = $fecha;
                    $ultima_folio = $this->folio_indicador($facturas_por_id[$id]);
                }
            }
        }

        return [
            'facturas' => $facturas,
            'importe' => round($importe, 2),
            'clientes' => count($clientes),
            'ultima' => $ultima_folio,
        ];
    }

    /** Conserva el folio completo y agrega la serie solo cuando está separada. */
    private function folio_indicador(array $factura): string
    {
        $folio = trim((string)$factura['fc_factura_folio']);
        $serie = trim((string)$factura['fc_factura_serie']);
        if ($folio === '' || $serie === '' || $folio === $serie
            || str_starts_with($folio, $serie.'-') || str_starts_with($folio, $serie.' ')) {
            return $folio;
        }
        return $serie.'-'.$folio;
    }
}
