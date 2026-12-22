<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\controllers;

use gamboamartin\facturacion\models\_emision_catalogos_api;
use gamboamartin\facturacion\models\_cliente_lectura_api;
use gamboamartin\facturacion\models\_emision_aprobaciones_api;
use gamboamartin\facturacion\models\_emision_cancelacion_confirmacion_api;
use gamboamartin\facturacion\models\_emision_encabezado_api;
use gamboamartin\facturacion\models\_emision_partidas_api;
use gamboamartin\facturacion\models\_emision_resumen_api;
use gamboamartin\facturacion\models\_emision_seguimiento_api;
use PDO;

/** Rutas nuevas de la API de emisión. Los recursos previos conservan su contrato. */
final class _emision_http_api
{
    public static function ruta(string $ruta, string $metodo, bool $contrato = false): ?array
    {
        if (preg_match('#\A/api/v1/facturas/(capacidades|configuracion|validar)(?:\z)#D', $ruta, $m)) {
            return [$m[1], null, null];
        }
        if (preg_match('#\A/api/v1/facturas/catalogos/([a-z][a-z-]*)\z#D', $ruta, $m)) {
            return ['catalogos', null, $m[1]];
        }
        if (preg_match('#\A/api/v1/clientes/([1-9][0-9]*)/(sucursales|datos-facturacion)\z#D', $ruta, $m)) {
            return [$m[2], $m[1], null];
        }
        if (preg_match('#\A/api/v1/facturas/([1-9][0-9]*)/aprobaciones(?:/([1-9][0-9]*))?\z#D', $ruta, $m)) {
            return isset($m[2]) ? ['aprobacion-operacion',$m[1],$m[2]] : ['aprobaciones',$m[1],null];
        }
        if (preg_match('#\A/api/v1/facturas/([1-9][0-9]*)/(resumen|prevalidar|aprobacion|vista-previa|recalcular|partidas/validar|cancelaciones/validar|sustituciones/validar|historial|cancelaciones|timbrados)\z#D', $ruta, $m)) {
            if (($m[2] === 'cancelaciones' && $metodo !== 'GET')
                || ($m[2] === 'timbrados' && (!$contrato || $metodo !== 'GET'))) {
                return null;
            }
            return [$m[2], $m[1], null];
        }
        if (preg_match('#\A/api/v1/timbrados/(TIM-[1-9][0-9]*-[0-9a-f]{32})\z#D', $ruta, $m)) {
            return ['intento', null, $m[1]];
        }
        if (preg_match('#\A/api/v1/cancelaciones/(CAN-[0-9a-f]{32})/acuse\z#D', $ruta, $m)) {
            return ['acuse', null, $m[1]];
        }
        return null;
    }

    public static function metodo(string $recurso): string
    {
        return match ($recurso) {
            'validar', 'prevalidar', 'recalcular', 'partidas/validar', 'cancelaciones/validar',
            'sustituciones/validar', 'aprobaciones' => 'POST',
            default => 'GET',
        };
    }

    public function __construct(private readonly PDO $link, private readonly int $grupo, private readonly int $usuario)
    {
    }

    public function ejecuta(string $recurso, ?int $id, ?string $parte, array $datos): array
    {
        if (in_array($recurso, ['configuracion','catalogos','sucursales','datos-facturacion'], true)) {
            $catalogos = new _emision_catalogos_api($this->link, $this->grupo, $this->usuario);
            return [200, match ($recurso) {
                'configuracion' => $catalogos->configuracion($datos),
                'catalogos' => $catalogos->catalogo($parte, $datos),
                'sucursales' => $catalogos->sucursales($id, $datos),
                'datos-facturacion' => $catalogos->datosFacturacion($id, $datos),
            }];
        }
        if (in_array($recurso, ['timbrados','intento','cancelaciones','cancelaciones/validar','sustituciones/validar','acuse'], true)) {
            $seguimiento = new _emision_seguimiento_api($this->link, $this->grupo);
            if ($recurso === 'cancelaciones/validar') {
                [$estado,$respuesta] = $seguimiento->prevalida_cancelacion($id,$datos);
                return [$estado,(new _emision_cancelacion_confirmacion_api($this->link))
                    ->prepara($id,$respuesta,$this->usuario,$this->grupo,
                        parse_url((string)((new \config\generales())->url_base ?? ''),PHP_URL_HOST) ?: null)];
            }
            return match ($recurso) {
                'timbrados' => $seguimiento->consulta_timbre($id),
                'intento' => $seguimiento->consulta_operacion_timbre($parte),
                'cancelaciones' => $seguimiento->cancelaciones($id, $datos),
                'sustituciones/validar' => $seguimiento->valida_sustitucion($id, $datos),
                'acuse' => $seguimiento->acuse($parte),
            };
        }
        if (in_array($recurso,['aprobaciones','aprobacion-operacion'],true)) {
            $aprobaciones = new _emision_aprobaciones_api($this->link,$this->grupo,$this->usuario);
            return [200,$recurso === 'aprobaciones' ? $aprobaciones->ejecuta($id,$datos)
                : $aprobaciones->operacion($id,_cliente_lectura_api::id($parte),$datos)];
        }
        $resumen = new _emision_resumen_api($this->link, $this->grupo, $this->usuario);
        $partidas = new _emision_partidas_api($this->link, $this->grupo, $this->usuario);
        return [200, match ($recurso) {
            'capacidades' => $resumen->capacidades($datos),
            'validar' => (new _emision_encabezado_api($this->link, $this->grupo, $this->usuario))->validar($datos),
            'partidas/validar' => $partidas->valida($id, $datos),
            'recalcular' => $partidas->recalcula($id, $datos, $_SERVER['HTTP_IF_MATCH'] ?? null),
            'resumen' => $resumen->resumen($id, $datos),
            'aprobacion' => $resumen->aprobacion($id, $datos),
            'prevalidar' => $resumen->prevalidar($id, $datos),
            'vista-previa' => $resumen->vistaPrevia($id, $datos),
            'historial' => $resumen->historial($id, $datos),
        }];
    }
}
