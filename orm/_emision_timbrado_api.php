<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use Closure;
use PDO;
use RuntimeException;

final class _emision_timbrado_api
{
    public function __construct(private readonly PDO $link, private readonly int $grupo, private readonly int $usuario)
    {
    }

    public function confirma(int $id,array $datos,?string $ifMatch,?string $clave,Closure $sesion): array
    {
        $referencia = self::referencia($datos);
        $version = _emision_borrador_api::versionSolicitada($id,$ifMatch);
        $clave = _emision_borrador_api::clave($clave);
        $huella = hash('sha256',json_encode(['timbrado',$id,$version,$referencia],JSON_THROW_ON_ERROR));
        $autoriza = function () use ($sesion): void {
            $sesion();
            $permisos = new _permiso_accion_api($this->link);
            if (!$permisos->permite($this->grupo,'fc_factura','lista')
                || !$permisos->permite($this->grupo,'fc_factura','timbra_xml')) {
                throw new _cliente_error_api('Sin permiso para timbrar esta factura.',403,'SIN_PERMISO');
            }
        };
        $autoriza();
        return (new _emision_cerrojo_api($this->link))->ejecutar($id,fn (): array =>
            $this->ejecuta($id,$version,$referencia,$clave,$huella,$autoriza));
    }

    public static function referencia(array $cuerpo): string
    {
        $referencia = $cuerpo['referencia_revision'] ?? null;
        if (array_diff(array_keys($cuerpo),['referencia_revision'])
            || !is_string($referencia) || !preg_match('/\A[a-f0-9]{64}\z/D',$referencia)) {
            throw new _cliente_error_api('Envía una referencia válida de prevalidación.',400,'REFERENCIA_REVISION_INVALIDA');
        }
        return $referencia;
    }

    private function ejecuta(int $id,string $version,string $referencia,string $clave,string $huella,Closure $autoriza): array
    {
        $autoriza();
        $previa = $this->operacion($clave);
        if ($previa !== false) {
            return $this->repite($previa,$huella);
        }
        $resumen = new _emision_resumen_api($this->link,$this->grupo,$this->usuario);
        $revision = $resumen->prevalidar($id,['version'=>$version]);
        if (!$revision['listo_para_timbrar'] || !hash_equals($revision['referencia_revision'],$referencia)) {
            throw new _cliente_error_api('La revisión del CFDI debe completarse o actualizarse.',409,'REVISION_NO_VIGENTE',
                ['bloqueos'=>$revision['bloqueos']]);
        }

        $nuevo = $this->sql("INSERT INTO fc_emision_operacion_api
            (usuario_id,grupo_id,factura_id,operacion,clave,huella,version_anterior,fecha_alta)
            VALUES (?,?,?,'timbrado',?,?,?,UTC_TIMESTAMP(6)) ON DUPLICATE KEY UPDATE id=id",
            [$this->usuario,$this->grupo,$id,$clave,$huella,$version]);
        $evento = $this->operacion($clave);
        if (!$evento) {
            throw new RuntimeException('No se pudo reservar el intento de la API de timbrado.');
        }
        if ($nuevo->rowCount() !== 1) {
            return $this->repite($evento,$huella);
        }

        $confirmado = false;
        $intento = null;
        $revalida = function (int $factura,array $datosPreparados) use ($resumen,$version,$referencia,$autoriza,$evento,&$confirmado,&$intento): void {
            $autoriza();
            if (!hash_equals($referencia,$resumen->referenciaTimbrado($factura,$version,$datosPreparados))
                || !hash_equals($referencia,$resumen->referenciaTimbrado($factura,$version))) {
                throw new _cliente_error_api('La factura cambió antes de preparar el envío.',412,'VERSION_DESACTUALIZADA');
            }
            $registro = $this->sql("SELECT intento FROM fc_timbrado_intento WHERE factura_id=? AND estado='preparando'",
                [$factura])->fetchColumn();
            if (!is_string($registro)) {
                throw new RuntimeException('La reserva fiscal no se pudo vincular al intento.');
            }
            $intento = _emision_timbrado_consulta::identificador($factura,$registro);
            if ($intento === null) {
                throw new RuntimeException('Identificador del intento fiscal inválido.');
            }
            $this->guarda((int)$evento['id'],202,['operacion_id'=>$intento,'estado'=>'ENVIADO','exito'=>true]);
            $confirmado = true;
        };
        (new _cfdi_operaciones_api($this->link,$this->grupo,$this->usuario,_tipo_cfdi_api::Factura))
            ->timbra_confirmada($id,$revalida);
        if (!$confirmado) {
            $resultado = ['exito'=>false,'estado'=>'ERROR','factura_id'=>$id,'codigo'=>'ENVIO_NO_CONFIRMADO',
                'mensaje'=>'Consulta el intento fiscal antes de continuar.'];
            $this->guarda((int)$evento['id'],409,$resultado);
            return [409,$resultado];
        }

        $resultado = $this->resultado($intento);
        $http = self::estadoHttp($resultado['estado']);
        $this->guarda((int)$evento['id'],$http,$resultado);
        return [$http,$resultado];
    }

    private function repite(array $evento,string $huella): array
    {
        if ($evento['operacion'] !== 'timbrado' || !hash_equals($evento['huella'],$huella)) {
            throw new _cliente_error_api('La clave corresponde a otra solicitud.',409,'IDEMPOTENCIA_CONFLICTO');
        }
        if ($evento['http_estado'] === null) {
            throw new _cliente_error_api('Consulta el último intento antes de volver a emitir.',409,'TIMBRADO_POR_VERIFICAR');
        }
        $resultado = json_decode($evento['respuesta'],true,16,JSON_THROW_ON_ERROR);
        if (isset($resultado['operacion_id'])) {
            $resultado = $this->resultado($resultado['operacion_id']);
            return [self::estadoHttp($resultado['estado']),$resultado];
        }
        return [(int)$evento['http_estado'],$resultado];
    }

    private function resultado(string $intento): array
    {
        $resultado = (new _emision_timbrado_consulta($this->link))->por_operacion($intento);
        if (self::estadoHttp($resultado['estado']) === 409) {
            $resultado['exito'] = false;
            $resultado['mensaje'] = 'El timbrado no se completó. Consulta el estado del intento.';
        }
        return $resultado;
    }

    private static function estadoHttp(string $estado): int
    {
        return match ($estado) {
            'TIMBRADO' => 200,
            'RECHAZADO','ERROR' => 409,
            default => 202,
        };
    }

    private function operacion(string $clave): array|false
    {
        return $this->sql('SELECT id,operacion,huella,http_estado,respuesta FROM fc_emision_operacion_api WHERE usuario_id=? AND clave=?',
            [$this->usuario,$clave])->fetch(PDO::FETCH_ASSOC);
    }

    private function guarda(int $evento,int $http,array $respuesta): void
    {
        $this->sql('UPDATE fc_emision_operacion_api SET http_estado=?,respuesta=? WHERE id=?',
            [$http,json_encode($respuesta,JSON_THROW_ON_ERROR),$evento]);
    }

    private function sql(string $sql,array $valores): \PDOStatement
    {
        $q = $this->link->prepare($sql);
        if (!$q || !$q->execute($valores)) {
            throw new RuntimeException('No se pudo confirmar el registro del intento.');
        }
        return $q;
    }
}
