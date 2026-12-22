<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use config\generales;
use PDO;
use PDOException;
use RuntimeException;

final class _emision_aprobaciones_api
{
    public function __construct(private readonly PDO $link, private readonly int $grupo, private readonly int $usuario)
    {
    }

    public function operacion(int $id,int $solicitud,array $datos): array
    {
        if ($datos !== []) {
            throw new _cliente_error_api('La consulta no admite filtros.',400,'FILTRO_INVALIDO');
        }
        $this->autoriza($id);
        $this->vinculada($id,$solicitud);
        return $this->nativa(fn (): array => (new _prefactura_validacion($this->link,$this->usuario))->detalle($solicitud));
    }

    public function ejecuta(int $id,array $datos): array
    {
        return (new _emision_cerrojo_api($this->link))->ejecutar($id,function () use ($id,$datos): array {
            $this->autoriza($id);
            $operacion = $datos['operacion'] ?? null;
            return $this->nativa(fn (): array => match ($operacion) {
                'enviar' => $this->envia($id,$datos),
                'aprobar','devolver' => $this->resuelve($id,$operacion,$datos),
                default => throw new _cliente_error_api('Selecciona enviar, aprobar o devolver.',400,'OPERACION_INVALIDA'),
            });
        });
    }

    private function envia(int $id,array $datos): array
    {
        _emision_catalogos_api::compruebaFiltros($datos,['operacion','revision_prefactura','motivo']);
        $revision = _cliente_lectura_api::id($datos['revision_prefactura'] ?? null);
        if (!class_exists(_factura_revision::class) || !_factura_revision::disponible($this->link)) {
            throw new _cliente_error_api('La instalación carece de revisión de facturas vinculadas.',503,'APROBACION_NO_DISPONIBLE');
        }
        return (new _factura_revision($this->link,$this->usuario))->enviar($id,$revision,
            $this->texto($datos['motivo'] ?? ''));
    }

    private function resuelve(int $id,string $decision,array $datos): array
    {
        _emision_catalogos_api::compruebaFiltros($datos,['operacion','solicitud_id','revision','etapa','observaciones']);
        $solicitud = _cliente_lectura_api::id($datos['solicitud_id'] ?? null);
        $revision = _cliente_lectura_api::id($datos['revision'] ?? null);
        $this->vinculada($id,$solicitud);
        $config = new generales();
        $almacen = _prefactura_evidencia_http::directorio((string)$config->path_base,$config->path_evidencias_prefactura ?? null);
        return (new _prefactura_validacion($this->link,$this->usuario))->resolver($solicitud,
            $this->texto($datos['etapa'] ?? ''),$decision,$this->texto($datos['observaciones'] ?? ''),$revision,$almacen);
    }

    private function vinculada(int $id,int $solicitud): void
    {
        $q = $this->link->prepare('SELECT 1 FROM fc_prefactura_validacion_solicitud WHERE id=? AND factura_id=?');
        $q->execute([$solicitud,$id]);
        if (!$q->fetchColumn()) {
            throw new _cliente_error_api('Solicitud de aprobación no encontrada.',404,'APROBACION_NO_ENCONTRADA');
        }
    }

    private function autoriza(int $id): void
    {
        (new _cfdi_operaciones_api($this->link,$this->grupo,$this->usuario,_tipo_cfdi_api::Factura))->documento('GET',$id,[]);
        if (!class_exists(_prefactura_validacion::class) || !_prefactura_validacion::disponible($this->link)) {
            throw new _cliente_error_api('La aprobación interna no está instalada en esta interfaz.',503,'APROBACION_NO_DISPONIBLE');
        }
    }

    private function nativa(callable $leer): array
    {
        try {
            $resultado = $leer();
        } catch (RuntimeException $error) {
            if ($error instanceof _cliente_error_api || $error instanceof PDOException
                || !in_array($error->getCode(),[403,404,409,422],true)) {
                throw $error;
            }
            throw new _cliente_error_api($error->getMessage(),$error->getCode(),'APROBACION_RECHAZADA');
        }
        return ['exito'=>true,'operacion_id'=>(int)$resultado['solicitud']['id']] + $resultado;
    }

    private function texto(mixed $valor): string
    {
        if (!is_string($valor) || mb_strlen($valor)>500) {
            throw new _cliente_error_api('Revisa los valores enviados para aprobación.',400,'SOLICITUD_INVALIDA');
        }
        return $valor;
    }
}
