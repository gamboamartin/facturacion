<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use Closure;
use gamboamartin\errores\errores;
use PDO;

class _emision_factura_nativa extends fc_factura
{
    private ?array $fiscalPreparado = null;

    public function __construct(PDO $link, private readonly ?Closure $antesPac = null)
    {
        parent::__construct($link);
    }

    /** Extrae los datos fiscales con el mismo motor que arma el CFDI, sin generar archivos. */
    public function revision_fiscal(int $id, array $modelos): array
    {
        $datos = $this->get_factura(
            modelo_partida:$modelos['modelo_partida'], modelo_predial:$modelos['modelo_predial'],
            modelo_relacion:$modelos['modelo_relacion'], modelo_relacionada:$modelos['modelo_relacionada'],
            modelo_retencion:$modelos['modelo_retencion'], modelo_traslado:$modelos['modelo_traslado'],
            modelo_uuid_ext:$modelos['modelo_uuid_ext'], registro_id:$id
        );
        if (errores::$error || !is_array($datos)) {
            throw new _cliente_error_api('Revisa las partidas, los impuestos y las relaciones del borrador.',422,'CFDI_INCOMPLETO');
        }
        $fiscal = parent::data_factura($datos);
        if (errores::$error || !is_object($fiscal)) {
            throw new _cliente_error_api('Revisa los datos fiscales del emisor y receptor.',422,'CFDI_INCOMPLETO');
        }
        return $this->valoresFiscales($datos,$fiscal);
    }

    protected function data_factura(array $row_entidad): array|\stdClass
    {
        $fiscal = parent::data_factura($row_entidad);
        if ($this->antesPac !== null && $this->fiscalPreparado === null && !errores::$error && is_object($fiscal)) {
            $this->fiscalPreparado = $this->valoresFiscales($row_entidad,$fiscal);
        }
        return $fiscal;
    }

    private function valoresFiscales(array $fila, object $fiscal): array
    {
        $global = class_exists(_informacion_global::class) && isset($fiscal->comprobante,$fiscal->emisor,$fiscal->receptor)
            ? (new _informacion_global())->resolver($fila,$fiscal->comprobante,$fiscal->emisor,$fiscal->receptor) : [];
        if (errores::$error) {
            throw new _cliente_error_api('Revisa la información global de la factura.',422,'INFORMACION_GLOBAL_INVALIDA');
        }
        return (array)$fiscal + ['informacion_global'=>$global];
    }

    protected function antes_timbrar_pac(int $registro_id): void
    {
        if ($this->antesPac !== null) {
            if ($this->fiscalPreparado === null) {
                throw new _cliente_error_api('No se pudo vincular el XML a la revisión.',409,'XML_SIN_REVISION');
            }
            ($this->antesPac)($registro_id,$this->fiscalPreparado);
        }
        parent::antes_timbrar_pac($registro_id);
    }
}
