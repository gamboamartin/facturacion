<?php
namespace gamboamartin\facturacion\models;


use base\orm\modelo;
use gamboamartin\cat_sat\models\cat_sat_motivo_cancelacion;
use gamboamartin\errores\errores;
use gamboamartin\xml_cfdi_4\timbra;
use InvalidArgumentException;
use PDOException;
use RuntimeException;
use stdClass;


class _cancelacion extends modelo {

    protected _transacciones_fc $modelo_entidad;
    protected _sellado $modelo_sello;
    private bool $documento_bloqueado = false;
    private ?string $uuid_sustitucion = null;

    /** Dato para el PAC y la autorización, fuera de las columnas de la cancelación. */
    final public function asigna_uuid_sustitucion(?string $uuid): void
    {
        $this->uuid_sustitucion = $uuid === null || trim($uuid) === '' ? null : strtoupper(trim($uuid));
    }

    /** Entrada del flujo transaccional que bloquea el documento y registra su etapa. */
    final public function alta_con_documento_bloqueado(array $registro): array|stdClass
    {
        $this->documento_bloqueado = true;
        try {
            return $this->alta_registro(registro: $registro);
        } finally {
            $this->documento_bloqueado = false;
            $this->uuid_sustitucion = null;
        }
    }

    /** Persiste la confirmación sin reenviar la solicitud al PAC. */
    final public function registra_confirmada_api(int $documento_id, int $motivo_id, string $operacion_id): array|stdClass
    {
        $llave = match ($this->tabla) {
            'fc_cancelacion' => 'fc_factura_id',
            'fc_cancelacion_nc' => 'fc_nota_credito_id',
            'fc_cancelacion_cp' => 'fc_complemento_pago_id',
            default => throw new \LogicException('Tipo de cancelación no disponible en la API'),
        };
        $this->registro = [
            $llave => $documento_id,
            'cat_sat_motivo_cancelacion_id' => $motivo_id,
            'codigo' => $operacion_id,
            'codigo_bis' => $operacion_id,
            'descripcion' => 'Cancelación confirmada ' . $operacion_id,
        ];
        return parent::alta_bd();
    }

    public function alta_bd(): array|stdClass
    {
        $cat_sat_motivo_cancelacion = (new cat_sat_motivo_cancelacion(link: $this->link))->registro(
            registro_id: $this->registro['cat_sat_motivo_cancelacion_id'], retorno_obj: true);
        if(errores::$error){
            return $this->error->error(mensaje: 'Error al obtener motivo de cancelacion',
                data: $cat_sat_motivo_cancelacion);
        }

        $fc_factura = $this->modelo_entidad->registro(
            registro_id: $this->registro[$this->modelo_entidad->key_id], retorno_obj: true);
        if(errores::$error){
            return $this->error->error(mensaje: 'Error al obtener fc_factura', data: $fc_factura);
        }

        $key_id = $this->modelo_entidad->key_id;

        $filtro[$this->modelo_entidad->key_filtro_id] = $fc_factura->$key_id;

        $fc_cfdi_sellado = $this->modelo_sello->filtro_and(filtro:$filtro);
        if(errores::$error){
            return $this->error->error(mensaje: 'Error al obtener fc_cfdi_sellado', data: $fc_cfdi_sellado);
        }

        $key_uuid_sello = $this->modelo_sello->tabla.'_uuid';
        $uuid = $fc_cfdi_sellado->registros[0][$key_uuid_sello] ?? '';
        if (trim($uuid) === '') {
            return $this->error->error(mensaje: 'El documento no tiene un UUID timbrado para cancelar.', data: []);
        }

        $motivo_cancelacion = $cat_sat_motivo_cancelacion->cat_sat_motivo_cancelacion_codigo;
        $uuid_sustitucion = '';
        if ($this->modelo_entidad->tabla === 'fc_factura') {
            try {
                $uuid_sustitucion = $this->valida_correccion_factura(
                    (int)$fc_factura->$key_id, (int)$this->registro['cat_sat_motivo_cancelacion_id'],
                    (string)$motivo_cancelacion, $uuid
                );
            } catch (PDOException) {
                return $this->error->error(mensaje: 'No se pudo comprobar la autorización de cancelación.', data: []);
            } catch (InvalidArgumentException | RuntimeException $error) {
                return $this->error->error(mensaje: $error->getMessage(), data: []);
            }
        }

        $key_folio = $this->modelo_entidad->tabla.'_folio';

        $codigo = $fc_factura->$key_folio.''.$cat_sat_motivo_cancelacion->cat_sat_motivo_cancelacion_codigo;
        $codigo .= date('YmdHis');

        if(!isset($this->registro['codigo'])){

            $this->registro['codigo'] = $codigo;
        }

        if(!isset($this->registro['descripcion'])){
            $descripcion = $fc_factura->$key_folio.''.$cat_sat_motivo_cancelacion->cat_sat_motivo_cancelacion_descripcion;
            $descripcion .= date('YmdHis');
            $this->registro['descripcion'] = $descripcion;
        }
        if(!isset($this->registro['codigo_bis'])){
            $codigo_bis = $codigo;
            $this->registro['codigo_bis'] = $codigo_bis;
        }

        $rfc_emisor = $fc_factura->org_empresa_rfc;
        $rfc_receptor = $fc_factura->com_cliente_rfc;


        $data_csd = (new fc_csd(link: $this->link))->data($fc_factura->fc_csd_id);
        if(errores::$error){
            return $this->error->error(mensaje: 'Error al obtener rutas', data: $data_csd);
        }


        $key_total = $this->modelo_entidad->tabla.'_total';

        $cancela = (new timbra())->cancela(motivo_cancelacion: $motivo_cancelacion,rfc_emisor:  $rfc_emisor,
            rfc_receptor:  $rfc_receptor,uuid:  $uuid,pass_csd: $data_csd->fc_csd_password,ruta_cer: $data_csd->ruta_cer,
            ruta_key: $data_csd->ruta_key,total: $fc_factura->$key_total,uuid_sustitucion: $uuid_sustitucion);

        if(errores::$error){
            return $this->error->error(mensaje: 'Error al cancelar',data: $cancela);
        }


        $r_alta_bd = parent::alta_bd(); // TODO: Change the autogenerated stub
        if(errores::$error){
            return $this->error->error(mensaje: 'Error al dar de alta',data: $r_alta_bd);
        }
        return $r_alta_bd;
    }


    private function valida_correccion_factura(int $factura_id, int $motivo_id, string $motivo, string $uuid): string
    {
        $usuario_id = _prefactura_acceso::usuario_sesion();
        if ($usuario_id <= 0) {
            throw new RuntimeException('Inicia sesión antes de solicitar la cancelación.', 403);
        }
        $correccion = new _factura_correccion($this->link, $usuario_id);
        if (!$this->documento_bloqueado) {
            if ($this->link->inTransaction()) {
                $correccion->bloquear_circuito();
            }
            if ($correccion->requiere_revision($factura_id, $this->link->inTransaction())) {
                throw new RuntimeException('Abre la cancelación desde la factura para continuar con la corrección fiscal.', 409);
            }
        }

        $sustitucion = $this->uuid_sustitucion;
        if ($motivo === '01') {
            if ($sustitucion === null || !preg_match('/^[0-9A-F]{8}(?:-[0-9A-F]{4}){3}-[0-9A-F]{12}$/D', $sustitucion)) {
                throw new InvalidArgumentException('Indica el UUID del CFDI sustituto para cancelar con el motivo 01.');
            }
            if (strcasecmp($sustitucion, $uuid) === 0) {
                throw new InvalidArgumentException('El UUID sustituto debe ser distinto al del CFDI que se cancela.');
            }
        } elseif ($sustitucion !== null) {
            throw new InvalidArgumentException('El UUID sustituto solo se admite con el motivo SAT 01.');
        }

        $correccion->exigir_cancelacion($factura_id, $motivo_id, $sustitucion, $uuid);
        return $sustitucion ?? '';
    }
}
