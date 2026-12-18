<?php
namespace gamboamartin\facturacion\models;
use base\orm\modelo;
use config\generales;
use DomainException;
use gamboamartin\errores\errores;
use gamboamartin\notificaciones\models\not_adjunto;
use gamboamartin\notificaciones\models\not_emisor;
use gamboamartin\notificaciones\models\not_mensaje;
use gamboamartin\notificaciones\models\not_receptor;
use gamboamartin\notificaciones\models\not_rel_mensaje;
use gamboamartin\validacion\validacion;
use PDO;
use RuntimeException;
use Throwable;
use gamboamartin\proceso\models\pr_proceso;
use gamboamartin\notificaciones\models\not_mensaje_etapa;
use gamboamartin\notificaciones\models\not_rel_mensaje_etapa;
use stdClass;

class _email{
    private errores $error;
    private validacion $validacion;

    public function __construct()
    {
        $this->error = new errores();
        $this->validacion = new validacion();
    }

    /**
     * Genera el asunto de un mensaje para notificaciones
     * @param stdClass $row_entidad Registro de la entidad a integrar asunto
     * @param string $uuid Identificador del SAT
     * @return string|array
     */
    private function asunto(stdClass $row_entidad, string $uuid): string|array
    {
        $keys = array('org_empresa_razon_social','org_empresa_rfc');
        $valida = $this->validacion->valida_existencia_keys(keys: $keys,registro:  $row_entidad);
        if(errores::$error){
            return $this->error->error(mensaje: 'Error al validar row_entidad',data:  $valida);
        }
        $uuid = trim($uuid);
        if($uuid === ''){
            return $this->error->error(mensaje: 'Error uuid esta vacio',data:  $uuid);
        }

        $asunto = "CFDI de $row_entidad->org_empresa_razon_social RFC: $row_entidad->org_empresa_rfc Folio: ";
        $asunto .= "$uuid";
        return $asunto;
    }

    private function com_emails_ctes(stdClass $registro_fc, PDO $link){
        $filtro = array();
        $filtro['com_cliente.id'] = $registro_fc->com_cliente_id;
        $filtro['com_email_cte.status'] = 'activo';

        $r_com_email_cte = (new com_email_cte(link: $link))->filtro_and(filtro: $filtro);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener correos', data: $r_com_email_cte);
        }

        return $r_com_email_cte->registros;
    }

    /** Reutiliza una única preparación pendiente; el reenvío terminado es intencional. */
    final public function crear_notificaciones(_doc $modelo_doc, _data_mail $modelo_email,
        _transacciones_fc $modelo_entidad, _notificacion $modelo_notificacion, PDO $link, int $registro_entidad_id,
        array $archivos_fiscales = []){
        try {
            return (new _correo_guardia($link))->preparar($modelo_entidad->tabla,$registro_entidad_id,
                function() use($modelo_doc,$modelo_email,$modelo_entidad,$modelo_notificacion,$link,$registro_entidad_id,$archivos_fiscales){
                    $pendiente=$this->pendiente($link,$modelo_notificacion,$modelo_entidad->tabla,$registro_entidad_id);
                    if($pendiente!==null){
                        $actuales=$this->fc_emails($modelo_email,$modelo_entidad->tabla,$registro_entidad_id);
                        if(errores::$error)return $actuales;
                        $esperados=array_map(static fn($r)=>strtolower(trim($r['com_email_cte_descripcion'])),$actuales);
                        $rels=$this->destinatarios($link,(int)$pendiente['not_mensaje_id']);
                        $guardados=array_map(static fn($r)=>strtolower(trim($r['not_receptor_email'])),$rels);
                        sort($esperados);sort($guardados);
                        if(count(array_unique($esperados))!==count($esperados)||$esperados!==$guardados)
                            throw new _correo_fallo('Los destinatarios cambiaron. Revise la preparación pendiente antes de enviar.');
                        if ($archivos_fiscales) {
                            $this->valida_adjuntos_pendientes($link, (int)$pendiente['not_mensaje_id'], $archivos_fiscales);
                        }
                        return (object)['not_mensaje_id'=>(int)$pendiente['not_mensaje_id'],'reutilizada'=>true];
                    }
                    return $this->crear_notificaciones_nueva($modelo_doc,$modelo_email,$modelo_entidad,$modelo_notificacion,$link,$registro_entidad_id,$archivos_fiscales);
                });
        }catch(Throwable $e){return $this->fallo_correo($e);}
    }

    private function crear_notificaciones_nueva(_doc $modelo_doc, _data_mail $modelo_email,
                                               _transacciones_fc $modelo_entidad, _notificacion $modelo_notificacion,
                                               PDO $link, int $registro_entidad_id, array $archivos_fiscales = []){

        $row_entidad = $modelo_entidad->registro(registro_id: $registro_entidad_id, retorno_obj: true);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener factura', data: $row_entidad);
        }
        $key_uuid = $modelo_entidad->tabla.'_uuid';
        $uuid = $row_entidad->$key_uuid;

        $not_mensaje_id = $this->inserta_mensaje(link: $link, modelo_notificacion: $modelo_notificacion,
            name_entidad_modelo: $modelo_entidad->tabla, row_entidad: $row_entidad, uuid: $uuid);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al insertar mensaje', data: $not_mensaje_id);
        }

        $r_not_rel_mensaje = $this->inserta_rels_mesajes(link: $link,modelo_email:  $modelo_email,
            name_entidad_modelo:  $modelo_entidad->tabla,not_mensaje_id:  $not_mensaje_id,
            registro_entidad_id: $registro_entidad_id);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al insertar relacion de mensaje', data: $r_not_rel_mensaje);
        }



        $r_not_adjunto = $this->inserta_adjuntos(modelo_doc: $modelo_doc,modelo_entidad:  $modelo_entidad,
            registro_id:  $registro_entidad_id,row_entidad:  $row_entidad,not_mensaje_id:  $not_mensaje_id,
            archivos_fiscales: $archivos_fiscales);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al insertar adjunto', data: $r_not_adjunto);
        }


        $data = new stdClass();
        $data->row_entidad = $row_entidad;
        $data->not_mensaje_id = $not_mensaje_id;
        $data->r_not_rel_mensaje = $r_not_rel_mensaje;
        $data->r_not_adjunto = $r_not_adjunto;
        return $data;
    }

    private function data_email(string $name_entidad_modelo, stdClass $row_entidad, string $uuid){
        $asunto = $this->asunto(row_entidad: $row_entidad, uuid: $uuid);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al generar asunto', data: $asunto);

        }

        $mensaje = $this->mensaje(asunto: $asunto, name_entidad_modelo: $name_entidad_modelo, row_entidad: $row_entidad);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al generar asunto', data: $asunto);
        }

        $data = new stdClass();
        $data->asunto = $asunto;
        $data->mensaje = $mensaje;

        return $data;
    }

    private function documentos(_doc $modelo_doc, _transacciones_fc $modelo_entidad, int $registro_id){
        $filtro = array();
        $filtro[$modelo_entidad->key_filtro_id] = $registro_id;

        $r_fc_factura_documento = $modelo_doc->filtro_and(filtro: $filtro);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener documentos', data: $r_fc_factura_documento);
        }

       return $r_fc_factura_documento->registros;
    }

    final public function envia_factura(string $key_filter_entidad_id, PDO $link, _notificacion $modelo_notificacion, int $registro_id){
        $entidad=strstr($key_filter_entidad_id,'.',true);
        try {
            if(!is_string($entidad))throw new _correo_fallo('Referencia de comprobante inválida.');
            return (new _correo_guardia($link))->ejecutar($entidad,$registro_id,function()use($link,$modelo_notificacion,$entidad,$registro_id){
                $pendiente=$this->pendiente($link,$modelo_notificacion,$entidad,$registro_id);
                if($pendiente===null)throw new _correo_fallo('No hay una notificación preparada por enviar.');
                return $this->notifica_segura($pendiente,$link,$entidad,$registro_id);
            });
        }catch(Throwable $e){return $this->fallo_correo($e);}
    }

    private function existe_receptor(array $com_email_cte, PDO $link){
        $com_email_cte_descripcion = $com_email_cte['com_email_cte_descripcion'];
        $filtro = array();
        $filtro['not_receptor.email'] = $com_email_cte_descripcion;
        $existe_not_receptor = (new not_receptor(link: $link))->existe(filtro: $filtro);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener receptor', data: $existe_not_receptor);
        }
        return $existe_not_receptor;
    }

    private function fc_email_ins(array $com_email_cte, string $key_fc_id, stdClass $registro_fc): array
    {
        $keys = array($key_fc_id);
        $valida = $this->validacion->valida_ids(keys: $keys,registro:  $registro_fc);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al validar registro', data: $valida);
        }

        $keys = array('com_email_cte_id');
        $valida = $this->validacion->valida_ids(keys: $keys,registro:  $com_email_cte);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al validar factura', data: $valida);
        }

        $keys = array('com_email_cte_status');
        $valida = $this->validacion->valida_statuses(keys: $keys,registro:  $com_email_cte);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al validar factura', data: $valida);
        }

        $fc_email[$key_fc_id] = $registro_fc->$key_fc_id;
        $fc_email['com_email_cte_id'] = $com_email_cte['com_email_cte_id'];
        $fc_email['status'] = $com_email_cte['com_email_cte_status'];
        return $fc_email;
    }

    /**
     * Consulta los correos de la selección nativa del comprobante sin preparar un envío.
     *
     * @return list<string>
     */
    final public function destinatarios_activos(_data_mail $modelo_email, string $name_entidad_modelo,
                                                int $registro_entidad_id): array
    {
        $filas = $this->fc_emails($modelo_email, $name_entidad_modelo, $registro_entidad_id, true);
        if (errores::$error) {
            throw new RuntimeException('No se pudieron consultar los destinatarios del comprobante');
        }

        $correos = [];
        foreach ($filas as $fila) {
            $cliente = (int)($fila['com_cliente_id'] ?? 0);
            $correo = trim((string)($fila['com_email_cte_descripcion'] ?? ''));
            $normalizado = strtolower($correo);
            if ($cliente < 1 || $cliente !== (int)($fila['com_email_cte_com_cliente_id'] ?? 0)
                || !filter_var($correo, FILTER_VALIDATE_EMAIL) || isset($correos[$normalizado])) {
                throw new DomainException('Los destinatarios del comprobante requieren revisión', 409);
            }
            $correos[$normalizado] = $correo;
        }

        return array_values($correos);
    }

    private function fc_emails(_data_mail $modelo_email, string $name_entidad_modelo,
                               int $registro_entidad_id, bool $permite_vacio = false){
        $filtro[$name_entidad_modelo.'.id'] = $registro_entidad_id;
        $filtro[$modelo_email->tabla.'.status'] = 'activo';
        $filtro['com_email_cte.status'] = 'activo';
        $r_fc_email = $modelo_email->filtro_and(filtro: $filtro);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener receptores de correo', data: $r_fc_email);
        }

        if (!$permite_vacio && $r_fc_email->n_registros === 0) {
            return $this->error->error(mensaje: 'Error  no hay receptores de correo', data: $r_fc_email);
        }
        return $r_fc_email->registros;
    }

    final public function genera_documentos(_doc $modelo_doc, _transacciones_fc $modelo_entidad, int $registro_id){

        $fc_factura_documentos = $this->documentos(modelo_doc: $modelo_doc, modelo_entidad: $modelo_entidad, registro_id: $registro_id);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener documentos', data: $fc_factura_documentos);
        }


        $docs = $this->maqueta_documentos(_fc_documentos: $fc_factura_documentos);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener documentos', data: $fc_factura_documentos);
        }
        return $docs;
    }

    private function genera_not_mensaje_ins( PDO $link, string $name_entidad_modelo, stdClass $row_entidad, string $uuid){
        $data_mensaje = $this->data_email(name_entidad_modelo: $name_entidad_modelo, row_entidad: $row_entidad, uuid: $uuid);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al generar asunto', data: $data_mensaje);
        }

        $not_emisor = $this->not_emisor(link: $link);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener emisor', data: $not_emisor);
        }

        $not_mensaje_ins = $this->not_mensaje_ins(data_mensaje: $data_mensaje,not_emisor:  $not_emisor);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener emisor', data: $not_emisor);
        }
        return $not_mensaje_ins;
    }

    final public function get_not_receptor_id(array $com_email_cte, PDO $link){
        $existe_not_receptor = $this->existe_receptor(com_email_cte:  $com_email_cte,link: $link);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener receptor', data: $existe_not_receptor);
        }
        if(!$existe_not_receptor){
            $not_receptor_id = $this->inserta_receptor(com_email_cte: $com_email_cte,link:  $link);
            if (errores::$error) {
                return $this->error->error(mensaje: 'Error al insertar receptor', data: $not_receptor_id);
            }
        }
        else{
            $not_receptor_id = $this->not_receptor_id(com_email_cte: $com_email_cte, link: $link);
            if (errores::$error) {
                return $this->error->error(mensaje: 'Error al obtener receptor', data: $not_receptor_id);
            }
        }
        return $not_receptor_id;
    }

    /**
     * Obtiene las notificaciones de una factura
     * @param string $key_filter_entidad_id
     * @param PDO $link Conexion a la base de datos
     * @param int $registro_id Factura a obtener notificaciones
     * @param _notificacion $modelo_notificacion
     * @return array
     */
    private function get_notificaciones(string $key_filter_entidad_id, PDO $link, int $registro_id, _notificacion $modelo_notificacion): array
    {
        $filtro[$key_filter_entidad_id] = $registro_id;
        $r_fc_notificacion = $modelo_notificacion->filtro_and(filtro: $filtro);
        if(errores::$error){
            return $this->error->error(mensaje: 'Error al obtener r_fc_notificacion',data:  $r_fc_notificacion);
        }
        if($r_fc_notificacion->n_registros === 0){
            return $this->error->error(mensaje: 'Error no hay notificaciones asignadas',data:  $r_fc_notificacion);
        }
        return $r_fc_notificacion->registros;
    }

    private function inserta_adjunto(array $doc, string $key_folio, stdClass $row_entidad, int $not_mensaje_id, PDO $link){

        $not_adjunto_ins['not_mensaje_id'] = $not_mensaje_id;
        $not_adjunto_ins['doc_documento_id'] = $doc['doc_documento_id'];
        $not_adjunto_ins['descripcion'] = $row_entidad->$key_folio.'.'.date('YmdHis').mt_rand(10000,99999).
            '.'.$doc['doc_extension_descripcion'];

        $not_adjunto_ins['name_out'] =  $doc['doc_documento_name_out'];
        if($doc['doc_tipo_documento_descripcion'] !=='ADJUNTO') {
            $not_adjunto_ins['name_out'] = $row_entidad->$key_folio . '.' . $doc['doc_extension_descripcion'];
        }

        $r_not_adjunto = (new not_adjunto(link: $link))->alta_registro(registro: $not_adjunto_ins);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al insertar adjunto', data: $r_not_adjunto);
        }
        return $r_not_adjunto;
    }

    private function inserta_adjuntos(_doc $modelo_doc, _transacciones_fc $modelo_entidad, int $registro_id,
        stdClass $row_entidad, int $not_mensaje_id, array $archivos_fiscales){
        $adjuntos = array();
        $docs = $this->genera_documentos(modelo_doc: $modelo_doc,modelo_entidad:  $modelo_entidad,registro_id:  $registro_id);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener documentos', data: $docs);
        }

        $adjuntados = [];
        foreach ($docs as $doc){
            $tipo = $doc['doc_tipo_documento_descripcion'];
            if (isset($archivos_fiscales[$tipo])) {
                if (isset($adjuntados[$tipo]) || $archivos_fiscales[$tipo] !== $doc['doc_documento_ruta_absoluta']) continue;
                $adjuntados[$tipo] = true;
            }
            $key_folio = $modelo_entidad->tabla.'_folio';

            $r_not_adjunto = $this->inserta_adjunto(doc: $doc, key_folio: $key_folio,
                row_entidad: $row_entidad, not_mensaje_id: $not_mensaje_id, link: $modelo_entidad->link);
            if (errores::$error) {
                return $this->error->error(mensaje: 'Error al insertar adjunto', data: $r_not_adjunto);
            }
            $adjuntos[] = $r_not_adjunto;
        }
        if (array_diff_key($archivos_fiscales, $adjuntados)) {
            throw new _correo_fallo('Faltan archivos fiscales para preparar el correo.');
        }
        return $adjuntos;
    }

    private function valida_adjuntos_pendientes(PDO $link, int $mensaje, array $archivos_fiscales): void
    {
        $q = $link->prepare("SELECT t.descripcion AS tipo, d.ruta_absoluta AS ruta
            FROM not_adjunto a JOIN doc_documento d ON d.id=a.doc_documento_id
            JOIN doc_tipo_documento t ON t.id=d.doc_tipo_documento_id
            WHERE a.not_mensaje_id=? AND t.descripcion IN ('xml_sin_timbrar', 'CFDI PDF')");
        $q->execute([$mensaje]);
        $adjuntos = $q->fetchAll(PDO::FETCH_ASSOC);
        if (count($adjuntos) !== count($archivos_fiscales) || array_diff_assoc(
            $archivos_fiscales, array_column($adjuntos, 'ruta', 'tipo'))) {
            throw new _correo_fallo('Los archivos cambiaron. Revise la preparación pendiente antes de enviar.');
        }
    }

    private function inserta_fc_email(array $com_email_cte, string $key_fc_id,modelo $modelo_email, stdClass $registro_fc){
        $fc_email_ins = $this->fc_email_ins(com_email_cte: $com_email_cte, key_fc_id: $key_fc_id,
            registro_fc: $registro_fc);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener fc_email_ins', data: $fc_email_ins);
        }

        //print_r($fc_email_ins);exit;

        $r_alta_fc_email = $modelo_email->alta_registro(registro: $fc_email_ins);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al insertar correos', data: $r_alta_fc_email);
        }
        return $r_alta_fc_email;
    }

    final public function inserta_fc_emails( string $key_fc_id, _data_mail $modelo_email, PDO $link, stdClass $registro_fc){
        $com_emails_ctes = $this->com_emails_ctes(registro_fc: $registro_fc, link: $link);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener correos', data: $com_emails_ctes);
        }

        foreach ($com_emails_ctes as $com_email_cte){
            $r_alta_fc_email = $this->inserta_fc_email(com_email_cte: $com_email_cte, key_fc_id: $key_fc_id,
                modelo_email: $modelo_email, registro_fc: $registro_fc);
            if (errores::$error) {
                return $this->error->error(mensaje: 'Error al insertar correos', data: $r_alta_fc_email);
            }
        }
        return $com_emails_ctes;
    }

    private function inserta_mensaje(PDO $link, _notificacion $modelo_notificacion, string $name_entidad_modelo,
                                     stdClass $row_entidad, string $uuid){
        $not_mensaje_ins = $this->genera_not_mensaje_ins(link: $link, name_entidad_modelo: $name_entidad_modelo,
            row_entidad: $row_entidad, uuid: $uuid);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener emisor', data: $not_mensaje_ins);
        }

        $r_not_mensaje = _correo_notificacion::mensaje($link)->alta_registro(registro: $not_mensaje_ins);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al insertar mensaje', data: $r_not_mensaje);
        }

        $key_entidad_id = $name_entidad_modelo.'_id';

        $fc_notificacion_ins[$key_entidad_id] = $row_entidad->$key_entidad_id;
        $fc_notificacion_ins['not_mensaje_id'] = $r_not_mensaje->registro_id;

        $r_fc_notificacion = $modelo_notificacion->alta_registro(registro: $fc_notificacion_ins);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al insertar fc_notificacion_ins', data: $r_fc_notificacion);
        }


        return $r_not_mensaje->registro_id;
    }

    private function inserta_receptor(array $com_email_cte, PDO $link){
        $not_receptor_ins['email'] = $com_email_cte['com_email_cte_descripcion'];
        $r_not_receptor = (new not_receptor(link: $link))->alta_registro(registro: $not_receptor_ins);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al insertar receptor', data: $r_not_receptor);
        }

        $filtro['not_receptor.id'] = $r_not_receptor->registro_id;
        $filtro['com_email_cte.id'] = $com_email_cte['com_email_cte_id'];
        $existe_fc_receptor_email = (new fc_receptor_email(link: $link))->existe(filtro: $filtro);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al validar si existe', data: $existe_fc_receptor_email);
        }
        if(!$existe_fc_receptor_email) {

            $fc_receptor_email_ins['not_receptor_id'] = $r_not_receptor->registro_id;
            $fc_receptor_email_ins['com_email_cte_id'] = $com_email_cte['com_email_cte_id'];
            $r_fc_receptor_email = (new fc_receptor_email(link: $link))->alta_registro(registro: $fc_receptor_email_ins);
            if (errores::$error) {
                return $this->error->error(mensaje: 'Error al insertar fc_receptor_email_ins', data: $r_fc_receptor_email);
            }
        }

        return $r_not_receptor->registro_id;
    }

    private function inserta_rel_mensaje(array $com_email_cte, PDO $link, int $not_mensaje_id){
        $not_receptor_id = $this->get_not_receptor_id(com_email_cte: $com_email_cte,link:  $link);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener receptor', data: $not_receptor_id);
        }

        $not_rel_mensaje_ins['codigo'] = 'FC-DEST-'.bin2hex(random_bytes(16));
        $not_rel_mensaje_ins['descripcion'] = 'Destinatario '.$not_rel_mensaje_ins['codigo'];
        $not_rel_mensaje_ins['not_mensaje_id'] = $not_mensaje_id;
        $not_rel_mensaje_ins['not_receptor_id'] = $not_receptor_id;
        $r_not_rel_mensaje = _correo_notificacion::destinatario($link)->alta_registro(registro: $not_rel_mensaje_ins);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al insertar relacion de mensaje', data: $r_not_rel_mensaje);
        }
        return $r_not_rel_mensaje;
    }

    private function inserta_rels_mesajes(PDO $link, _data_mail $modelo_email, string $name_entidad_modelo,
                                          int $not_mensaje_id, int $registro_entidad_id){
        $rels = array();
        $fc_emails = $this->fc_emails(modelo_email: $modelo_email, name_entidad_modelo: $name_entidad_modelo,
            registro_entidad_id: $registro_entidad_id);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener receptores de correo', data: $fc_emails);
        }
        foreach ($fc_emails as $fc_email){
            $r_not_rel_mensaje = $this->inserta_rel_mensaje(com_email_cte: $fc_email,link:  $link,not_mensaje_id:  $not_mensaje_id);
            if (errores::$error) {
                return $this->error->error(mensaje: 'Error al insertar relacion de mensaje', data: $r_not_rel_mensaje);
            }
            (new _correo_guardia($link))->preparado($name_entidad_modelo,$registro_entidad_id,$not_mensaje_id,(int)$r_not_rel_mensaje->registro_id);
            $rels[] = $r_not_rel_mensaje;
        }
        return $rels;
    }

    /**
     * POR DOCUMENTAR EN WIKI
     * La función maqueta_documentos se encarga de formar un nuevo array con los documentos que cumplen con los
     * tipos de documentos especificados.
     *
     * @param array $_fc_documentos Array de Documentos a ser filtrado para la maqueta.
     * Los Documentos deben tener la llave 'doc_tipo_documento_descripcion' para ser evaluados.
     *
     * @return array Retorna un array con los documentos cuya 'doc_tipo_documento_descripcion'
     * coincide con alguno de los tipos de documentos especificados ('xml_sin_timbrar', 'CFDI PDF', 'ADJUNTO').
     * Si se encuentra alguna inconsistencia con los datos de entrada, retorna un array con la descripción del error.
     * @version 27.19.0
     */
    private function maqueta_documentos(array $_fc_documentos): array
    {

        $tipos_doc = array('xml_sin_timbrar','CFDI PDF','ADJUNTO');
        $docs = array();
        foreach ($_fc_documentos as $_fc_documento){
            if(!is_array($_fc_documento)){
                return $this->error->error(mensaje: 'Error _fc_documento debe ser array', data: $_fc_documento);
            }
            $keys = array('doc_tipo_documento_descripcion');
            $valida = $this->validacion->valida_existencia_keys(keys: $keys,registro:  $_fc_documento);
            if(errores::$error){
                return $this->error->error(mensaje: 'Error al validar _fc_documento', data: $valida);
            }
            if(in_array($_fc_documento['doc_tipo_documento_descripcion'], $tipos_doc)){
                $docs[] = $_fc_documento;
            }
        }
        return $docs;
    }

    /**
     * Integra el mensaje de envio de una factura
     * @param string $asunto Asunto de correo
     * @param string $name_entidad_modelo Nombre del modelo base facturacion complemento nota etc
     * @param stdClass $row_entidad Registro a integrar datos
     * @return string
     */
    private function mensaje(string $asunto, string $name_entidad_modelo, stdClass $row_entidad): string
    {
        $texto_final = '';
        $key_total = $name_entidad_modelo.'_total';
        $key_leyenda = $name_entidad_modelo.'_leyenda_final_correo';
        if (isset($row_entidad->$key_leyenda)) {
            $texto_final = ". \n" . $row_entidad->$key_leyenda;
        }
        return "Buen día se envia $asunto por un Total de: ".$row_entidad->$key_total.$texto_final;
    }

    private function not_emisor(PDO $link){
        $not_emisores = (new not_emisor(link: $link))->registros_activos();
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener emisor', data: $not_emisores);
        }

        if (empty($not_emisores)) {
            return $this->error->error(mensaje: 'Error no existen emisores configurados', data: $not_emisores);
        }

        $n_emisores = count($not_emisores);
        $indice = mt_rand(0,$n_emisores-1);
        return $not_emisores[$indice];

    }

    private function not_mensaje_ins(stdClass $data_mensaje, array $not_emisor): array
    {
        $not_mensaje_ins['codigo'] = 'FC-CORREO-'.bin2hex(random_bytes(16));
        $not_mensaje_ins['descripcion'] = 'Notificación '.$not_mensaje_ins['codigo'];
        $not_mensaje_ins['asunto'] =  $data_mensaje->asunto;
        $not_mensaje_ins['mensaje'] =  $data_mensaje->mensaje;
        $not_mensaje_ins['not_emisor_id'] =  $not_emisor['not_emisor_id'];
        return $not_mensaje_ins;
    }

    private function not_receptor_id(array $com_email_cte, PDO $link){
        $com_email_cte_descripcion = $com_email_cte['com_email_cte_descripcion'];
        $filtro = array();
        $filtro['not_receptor.email'] = $com_email_cte_descripcion;
        $r_not_receptor = (new not_receptor(link: $link))->filtro_and(filtro: $filtro);
        if (errores::$error) {
            return $this->error->error(mensaje: 'Error al obtener receptor', data: $r_not_receptor);
        }
        if($r_not_receptor->n_registros > 1){
            return $this->error->error(mensaje: 'Error existe mas de un receptor', data: $r_not_receptor);
        }
        if($r_not_receptor->n_registros === 0){
            return $this->error->error(mensaje: 'Error no existe receptor', data: $r_not_receptor);
        }
        return $r_not_receptor->registros[0]['not_receptor_id'];
    }

    private function fallo_correo(Throwable $e):array
    {
        // Nunca se entrega la excepción al serializador del framework (puede contener PDO/secretos).
        $mensaje=$e instanceof _correo_fallo ? $e->getMessage() : 'No se completó el correo. Revise el estado del intento antes de repetir.';
        return $this->error->error(mensaje:$mensaje,data:['codigo'=>'CORREO_NO_COMPLETADO']);
    }

    private function etapa(PDO $link,string $tabla,int $id):string
    {
        $permitidas=['not_mensaje','not_rel_mensaje'];
        if(!in_array($tabla,$permitidas,true))throw new _correo_fallo('Etapa de correo inválida.');
        $q=$link->prepare('SELECT e.descripcion FROM '.$tabla.'_etapa h JOIN pr_etapa_proceso p ON p.id=h.pr_etapa_proceso_id JOIN pr_etapa e ON e.id=p.pr_etapa_id WHERE h.'.$tabla.'_id=? ORDER BY h.id DESC LIMIT 1');
        $q->execute([$id]);$e=$q->fetchColumn();
        if(!in_array($e,['ALTA','ENVIADO'],true))throw new _correo_fallo('La notificación tiene una etapa que requiere revisión.');
        return $e;
    }

    private function pendiente(PDO $link,_notificacion $modelo,string $entidad,int $id):?array
    {
        if(!in_array($entidad,['fc_factura','fc_nota_credito','fc_complemento_pago'],true)
            ||!in_array($modelo->tabla,['fc_notificacion','fc_notificacion_nc','fc_notificacion_cp'],true))
            throw new _correo_fallo('Notificación de comprobante inválida.');
        $q=$link->prepare('SELECT not_mensaje_id FROM '.$modelo->tabla.' WHERE '.$entidad."_id=? AND status='activo' ORDER BY id".($link->inTransaction()?' FOR UPDATE':''));
        $q->execute([$id]);$pendientes=[];
        foreach($q->fetchAll(PDO::FETCH_ASSOC)as$r){
            if($this->etapa($link,'not_mensaje',(int)$r['not_mensaje_id'])!=='ENVIADO')$pendientes[]=$r;
        }
        if(count($pendientes)>1)throw new _correo_fallo('Hay varias notificaciones pendientes. Requieren revisión antes de reenviar.');
        return $pendientes[0]??null;
    }

    private function destinatarios(PDO $link,int $mensaje):array
    {
        $m=new not_rel_mensaje(link:$link);
        $r=$m->filtro_and(filtro:['not_mensaje.id'=>$mensaje]);
        if(errores::$error||$r->n_registros<1)throw new _correo_fallo('No se obtuvieron los destinatarios del mensaje.');
        $vistos=[];
        foreach($r->registros as$v){
            $email=strtolower(trim($v['not_receptor_email']));
            if(!filter_var($email,FILTER_VALIDATE_EMAIL)||isset($vistos[$email])||$v['not_rel_mensaje_status']!=='activo'||$v['not_receptor_status']!=='activo')
                throw new _correo_fallo('Los destinatarios requieren revisión antes de enviar.');
            $vistos[$email]=true;$etapa=$this->etapa($link,'not_rel_mensaje',(int)$v['not_rel_mensaje_id']);
            if($etapa==='ALTA'&&(new _correo_guardia($link))->estado((int)$v['not_rel_mensaje_id'])===null)
                throw new _correo_fallo('La notificación pendiente es anterior al control de envíos. Requiere revisión antes de reenviar.');
        }
        return$r->registros;
    }

    private function validar_destinatarios_actuales(PDO $link,string $entidad,int $id,array $rels):void
    {
        $clases=['fc_factura'=>fc_email::class,'fc_nota_credito'=>fc_email_nc::class,'fc_complemento_pago'=>fc_email_cp::class];
        if(!isset($clases[$entidad]))throw new _correo_fallo('Comprobante de correo inválido.');
        $actuales=$this->fc_emails(new ($clases[$entidad])($link),$entidad,$id);
        if(errores::$error)throw new _correo_fallo('No se obtuvieron los destinatarios activos del comprobante.');
        $esperados=array_map(static fn($r)=>strtolower(trim($r['com_email_cte_descripcion'])),$actuales);
        $guardados=array_map(static fn($r)=>strtolower(trim($r['not_receptor_email'])),$rels);
        sort($esperados);sort($guardados);
        if(count(array_unique($esperados))!==count($esperados)||$esperados!==$guardados)
            throw new _correo_fallo('Los destinatarios cambiaron. Revise la preparación pendiente antes de enviar.');
    }

    private function registrar_enviado(PDO $link,int $id,bool $receptor):void
    {
        $m=$receptor?new not_rel_mensaje(link:$link):new not_mensaje(link:$link);
        $etapa=_correo_notificacion::etapa($link,$receptor);
        $r=(new pr_proceso(link:$link))->inserta_etapa(adm_accion:'envia_mensaje',fecha:'',modelo:$m,modelo_etapa:$etapa,registro_id:$id,valida_existencia_etapa:true);
        if(errores::$error)throw new _correo_fallo('El servidor aceptó el correo pero falta confirmar su registro. No lo reenvíe.');
    }

    private function notifica_segura(array $notificacion,PDO $link,string $entidad,int $id):array
    {
        $mensaje=(int)$notificacion['not_mensaje_id'];$guardia=new _correo_guardia($link);
        $rels=$this->destinatarios($link,$mensaje);
        $this->validar_destinatarios_actuales($link,$entidad,$id,$rels);
        $adj=(new not_adjunto(link:$link))->filtro_and(filtro:['not_mensaje.id'=>$mensaje]);
        if(errores::$error)throw new _correo_fallo('No se obtuvieron los archivos del correo.');
        $transporte=new _correo_transporte();$preparados=[];
        // Valida todos los archivos/destinatarios antes de iniciar ningún transporte.
        foreach($rels as$r){
            $rid=(int)$r['not_rel_mensaje_id'];$estado=$guardia->estado($rid);
            if($this->etapa($link,'not_rel_mensaje',$rid)==='ENVIADO')continue;
            if($estado!==null&&in_array($estado['estado'],['enviando','revision_requerida','completo'],true))
                throw new _correo_fallo('Un destinatario tiene un envío pendiente de revisión.');
            if($estado!==null&&$estado['estado']==='aceptado')continue;
            $preparados[$rid]=$transporte->preparar((object)$r,$adj->registros);
        }
        foreach($rels as$r){
            $rid=(int)$r['not_rel_mensaje_id'];$estado=$guardia->estado($rid);
            if($this->etapa($link,'not_rel_mensaje',$rid)==='ENVIADO'){
                if($estado!==null&&$estado['estado']==='aceptado')$guardia->marcar($rid,'completo','ETAPA_CONFIRMADA');
                continue;
            }
            if($estado!==null&&in_array($estado['estado'],['preparado','no_enviado'],true)){
                $guardia->iniciar($entidad,$id,$mensaje,$rid);
                $resultado=$transporte->enviar($preparados[$rid]);
                if(!$resultado['aceptado']){
                    $guardia->marcar($rid,$resultado['antes_data']?'no_enviado':'revision_requerida',
                        $resultado['antes_data']?'SMTP_ANTES_DATA':'SMTP_RESULTADO_INCIERTO',$resultado['codigo_smtp']);
                    throw new _correo_fallo($resultado['antes_data']?'No se inició la entrega del correo. Puede reintentar la misma notificación.':'No se confirmó la entrega del correo. Se requiere revisión antes de reenviar.');
                }
                $guardia->marcar($rid,'aceptado','SMTP_ACEPTADO');
            }
            $this->registrar_enviado($link,$rid,true);
            $guardia->marcar($rid,'completo','ETAPA_CONFIRMADA');
        }
        $this->registrar_enviado($link,$mensaje,false);
        return ['not_mensaje_id'=>$mensaje,'enviado'=>true];
    }
}
