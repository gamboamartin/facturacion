<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use config\generales;
use gamboamartin\proceso\models\pr_proceso;
use gamboamartin\errores\errores;
use gamboamartin\xml_cfdi_4\timbra;
use PDO;
use RuntimeException;
use stdClass;

class _pac_cancelacion_factura_api
{
    public function __construct(private readonly PDO $link, private readonly _tipo_cfdi_api $tipo = _tipo_cfdi_api::Factura)
    {
    }

    public function certificado(array $factura): stdClass
    {
        $csd = (new fc_csd($this->link))->data((int)$factura['fc_csd_id']);
        if (errores::$error || !$csd instanceof stdClass
            || !is_readable($csd->ruta_cer) || !is_readable($csd->ruta_key)) {
            throw new RuntimeException('El certificado de la factura no está disponible');
        }
        return $csd;
    }

    public function enviar(array $operacion, array $factura, stdClass $csd): ?string
    {
        $resultado = (new timbra())->cancela(
            motivo_cancelacion: $operacion['motivo'],
            rfc_emisor: $factura['emisor'],
            rfc_receptor: $factura['receptor'],
            uuid: $operacion['uuid'],
            pass_csd: $csd->fc_csd_password,
            ruta_cer: $csd->ruta_cer,
            ruta_key: $csd->ruta_key,
            total: $factura['total'],
            uuid_sustitucion: $operacion['uuid_sustitucion'] ?? ''
        );
        if (errores::$error || !$resultado instanceof stdClass || ($resultado->tipo_resultado ?? '') !== 'success') {
            throw new RuntimeException('El PAC no confirmó la recepción de la solicitud');
        }
        return is_string($resultado->acuse ?? null) && $resultado->acuse !== '' ? $resultado->acuse : null;
    }

    public function estado_sat(array $operacion, array $factura): ?string
    {
        $resultado = (new timbra())->consulta_estado_sat(
            $factura['emisor'], $factura['receptor'], $factura['total'], $operacion['uuid']
        );
        if (errores::$error || !$resultado instanceof stdClass) {
            throw new RuntimeException('El PAC no pudo consultar el estado del CFDI');
        }

        if (strcasecmp(trim((string)($resultado->mensaje ?? '')), 'Cancelado') === 0) {
            return 'CANCELADA';
        }
        $estatus = mb_strtolower(trim((string)($resultado->result->EstatusCancelacion ?? '')));
        return in_array($estatus, ['solicitud rechazada', 'rechazada'], true) ? 'RECHAZADA' : null;
    }

    /** Se ejecuta con la factura bloqueada y solo tras la confirmación fiscal. */
    public function registra_cancelacion(array $operacion, array $factura): void
    {
        $id = (int)$factura['id'];
        if ($factura['etapa'] === 'CANCELADO') {
            return;
        }
        if ($this->tipo === _tipo_cfdi_api::Factura && ((new generales())->aplica_relacion_layout_factura ?? false)) {
            (new fc_layout_factura($this->link))->elimina_con_factura_id($id);
            if (errores::$error) {
                throw new RuntimeException('No se pudo liberar el vínculo de layout');
            }
        }

        $clase = __NAMESPACE__ . '\\' . $this->tipo->cancelacion();
        (new $clase($this->link))->registra_confirmada_api(
            $id, (int)$operacion['motivo_id'], $operacion['id']
        );
        if (errores::$error) {
            throw new RuntimeException('No se pudo registrar la cancelación confirmada');
        }

        $documento = __NAMESPACE__ . '\\' . $this->tipo->value;
        $clase_etapa = $documento . '_etapa';
        $etapa = new $clase_etapa($this->link);
        $etapa->verifica_permite_transaccion = false;
        (new pr_proceso($this->link))->inserta_etapa(
            $this->accion_confirmada(), '', new $documento($this->link), $etapa, $id, 'CANCELADO'
        );
        if (errores::$error) {
            throw new RuntimeException('No se pudo actualizar la etapa de la factura');
        }
    }

    public function accion_confirmada(): string
    {
        $sql = "SELECT a.descripcion FROM pr_etapa_proceso p
            JOIN pr_etapa t ON t.id = p.pr_etapa_id
            JOIN adm_accion a ON a.id = p.adm_accion_id
            JOIN adm_seccion s ON s.id = a.adm_seccion_id
            WHERE s.descripcion = :seccion AND t.descripcion = 'CANCELADO'
              AND a.descripcion IN ('cancelado_sat', 'cancela_bd')
            ORDER BY a.descripcion = 'cancelado_sat' DESC LIMIT 1";
        $q = $this->link->prepare($sql);
        $q->execute(['seccion' => $this->tipo->value]);
        $accion = $q->fetchColumn();
        if (!is_string($accion)) {
            throw new RuntimeException('Falta la transición configurada a CANCELADO');
        }
        return $accion;
    }
}
