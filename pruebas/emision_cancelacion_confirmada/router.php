<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models {
    use PDO;
    use RuntimeException;
    use stdClass;

    /** Frontera fiscal simulada. No carga configuración fiscal ni bibliotecas PAC. */
    final class _pac_cancelacion_factura_api
    {
        public function __construct(private readonly PDO $link, _tipo_cfdi_api $tipo = _tipo_cfdi_api::Factura)
        {
        }

        public function certificado(array $factura): stdClass
        {
            return new stdClass();
        }

        public function accion_confirmada(): string
        {
            return 'cancelado_sat';
        }

        public function enviar(array $operacion, array $factura, stdClass $csd): ?string
        {
            if ($this->link->inTransaction()) {
                throw new RuntimeException('El envío simulado se inició antes de hacer durable la reserva.');
            }
            $q = $this->link->prepare("SELECT 1 FROM fc_cancelacion_api c JOIN fc_emision_operacion_api a
                ON JSON_UNQUOTE(JSON_EXTRACT(a.respuesta,'$.operacion_id'))=c.id
                WHERE c.id=? AND c.estado='ENVIANDO'");
            $q->execute([$operacion['id']]);
            if (!$q->fetchColumn()) {
                throw new RuntimeException('Falta la reserva nativa o su clave de recuperación.');
            }
            $q = $this->link->prepare('INSERT INTO qa_envio_cancelacion VALUES (?,1)
                ON DUPLICATE KEY UPDATE llamadas=llamadas+1');
            $q->execute([$operacion['id']]);
            usleep(250000);
            if ((int)$factura['id'] === 2) {
                throw new RuntimeException('Tiempo de espera simulado.');
            }
            return '<Acuse xmlns="http://cancelacfd.sat.gob.mx"><Folios><UUID>'.
                $operacion['uuid'].'</UUID></Folios></Acuse>';
        }

        public function estado_sat(array $operacion, array $factura): ?string
        {
            return (int)$factura['id'] === 2 ? null : 'CANCELADA';
        }

        public function registra_cancelacion(array $operacion, array $factura): void
        {
            $q = $this->link->prepare("UPDATE fc_factura SET etapa='CANCELADO' WHERE id=?");
            $q->execute([$factura['id']]);
            $q = $this->link->prepare('INSERT INTO fc_cancelacion (fc_factura_id,cat_sat_motivo_cancelacion_id,codigo_bis)
                VALUES (?,?,?)');
            $q->execute([$factura['id'],$operacion['motivo_id'],$operacion['id']]);
        }
    }
}

namespace {
    require dirname(__DIR__).'/clientes_api/router.php';
}
