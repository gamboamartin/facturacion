<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\controllers;

use gamboamartin\errores\errores;
use gamboamartin\facturacion\models\_data_mail;
use gamboamartin\facturacion\models\_doc;
use gamboamartin\facturacion\models\_etapa;
use gamboamartin\facturacion\models\_notificacion;
use gamboamartin\facturacion\models\_transacciones_fc;
use gamboamartin\facturacion\models\fc_factura;
use gamboamartin\facturacion\models\fc_notificacion;
use gamboamartin\system\actions;

class _base_system_fc extends _base_system
{
    public _transacciones_fc $modelo_entidad;
    protected _notificacion $modelo_notificacion;
    protected _doc $modelo_documento;
    protected _etapa $modelo_etapa;
    protected _data_mail $modelo_email;

    // Recorte sin cambios de los métodos históricos desde la línea 1414 de 57c599d.
    public function envia_cfdi(bool $header, bool $ws = false){

        $genera_pdf = $this->genera_pdf(header: false,ws: $ws, descarga: false, guarda: true);
        if(errores::$error){
            return $this->retorno_error(mensaje: 'Error al generar pdf',data:  $genera_pdf, header: $header,ws:$ws);
        }

        $inserta_notificacion = $this->modelo_entidad->inserta_notificacion(modelo_doc: $this->modelo_documento,
            modelo_email: $this->modelo_email, modelo_notificacion: $this->modelo_notificacion, registro_id: $this->registro_id);
        if(errores::$error){
            return $this->retorno_error(mensaje: 'Error al insertar notificacion',data:  $inserta_notificacion, header: $header,ws:$ws);
        }


        $envia_notificacion = $this->modelo_entidad->envia_factura(
            modelo_notificacion: $this->modelo_notificacion, registro_id: $this->registro_id);
        if(errores::$error){
            return $this->retorno_error(mensaje: 'Error al enviar notificacion',data:  $envia_notificacion, header: $header,ws:$ws);
        }

        if($header){

            $retorno = (new actions())->retorno_alta_bd(link: $this->link, registro_id: $this->registro_id,
                seccion: $this->tabla, siguiente_view: "lista");
            if(errores::$error){
                return $this->retorno_error(mensaje: 'Error cambiar de view', data: $retorno,
                    header:  true, ws: $ws);
            }
            header('Location:'.$retorno);
            exit;
        }
        if($ws){
            header('Content-Type: application/json');
            echo json_encode($envia_notificacion, JSON_THROW_ON_ERROR);
            exit;
        }
        return $envia_notificacion;


    }

    public function envia_factura(bool $header, bool $ws = false){

        $modelo_notificacion = new fc_notificacion(link: $this->link);

        $this->link->beginTransaction();
        $notifica = (new fc_factura(link: $this->link))->envia_factura(modelo_notificacion: $modelo_notificacion,
            registro_id: $this->registro_id);
        if(errores::$error){
            $this->link->rollBack();
            return $this->retorno_error(mensaje: 'Error al enviar notificacion',data:  $notifica, header: $header,ws:$ws);
        }
        $this->link->commit();

        if($header){

            $retorno = (new actions())->retorno_alta_bd(link: $this->link, registro_id: $this->registro_id,
                seccion: $this->tabla, siguiente_view: "lista");
            if(errores::$error){
                return $this->retorno_error(mensaje: 'Error cambiar de view', data: $retorno,
                    header:  true, ws: $ws);
            }
            header('Location:'.$retorno);
            exit;
        }
        if($ws){
            header('Content-Type: application/json');
            echo json_encode($notifica, JSON_THROW_ON_ERROR);
            exit;
        }
        return $notifica;

    }
}
