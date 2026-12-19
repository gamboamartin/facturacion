<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use DomainException;
use PDO;
use RuntimeException;

/** Expone la evidencia local del timbrado sin bloquear la factura ni consultar al PAC. */
final class _emision_timbrado_consulta
{
    public function __construct(private readonly PDO $link)
    {
    }

    public function por_factura(int $id, ?string $intento = null): array
    {
        $fila = $this->sql("SELECT f.id, f.folio_fiscal, f.etapa,
                t.intento, t.estado AS estado_intento, t.uuid AS uuid_intento, t.codigo, t.fecha_update,
                (SELECT COUNT(*) FROM fc_cfdi_sellado s WHERE s.fc_factura_id = f.id) AS sellos,
                (SELECT s.uuid FROM fc_cfdi_sellado s WHERE s.fc_factura_id = f.id LIMIT 1) AS uuid_sello
            FROM fc_factura f LEFT JOIN fc_timbrado_intento t ON t.factura_id = f.id
            WHERE f.id = ? AND COALESCE(f.es_plantilla, 'inactivo') <> 'activo'", [$id])->fetch(PDO::FETCH_ASSOC);
        if (!$fila) {
            throw new DomainException('Factura no encontrada', 404);
        }
        if ($intento !== null && $intento !== $fila['intento']) {
            if (!$this->tablaDisponible('fc_timbrado_historial')) {
                return $this->operacionArchivada($id,$intento,$fila);
            }
            $fila = array_replace($fila, $this->historico($id, $intento));
        }
        return self::respuesta($fila);
    }

    public function por_operacion(string $operacion_id): array
    {
        if (preg_match('/\ATIM-([1-9][0-9]*)-([0-9a-f]{32})\z/', $operacion_id, $partes) !== 1
            || filter_var($partes[1], FILTER_VALIDATE_INT) === false) {
            throw new DomainException('Operación de timbrado no encontrada', 404);
        }
        return $this->por_factura((int)$partes[1], $partes[2]);
    }

    public static function identificador(int $id, ?string $intento): ?string
    {
        return $intento !== null && preg_match('/\A[0-9a-f]{32}\z/', $intento) === 1
            ? 'TIM-'.$id.'-'.$intento : null;
    }

    private function historico(int $id, string $intento): array
    {
        $fila = $this->sql("SELECT intento, estado AS estado_intento, uuid AS uuid_intento, codigo, fecha_alta AS fecha_update
            FROM fc_timbrado_historial
            WHERE factura_id = ? AND intento = ?
              AND evento IN ('intento_sustituido', 'inicio_preparado', 'estado_preparado')
            ORDER BY id DESC LIMIT 1", [$id, $intento])->fetch(PDO::FETCH_ASSOC);
        if (!$fila) {
            throw new DomainException('Operación de timbrado no encontrada', 404);
        }
        // No atribuir el timbre de un intento posterior a otro intento que no registra UUID.
        if ($fila['uuid_intento'] === '') {
            $fila += ['sellos' => 0, 'uuid_sello' => null, 'folio_fiscal' => null, 'etapa' => null];
        }
        return $fila;
    }

    private function tablaDisponible(string $tabla): bool
    {
        return (bool)$this->sql("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
            AND TABLE_NAME=?",[$tabla])->fetchColumn();
    }

    /** Konsulta 3 conserva los intentos que genera la API aun si su guardia anterior no tiene una bitácora. */
    private function operacionArchivada(int $id,string $intento,array $actual): array
    {
        if (!$this->tablaDisponible('fc_emision_operacion_api')) {
            throw new _cliente_error_api('Esta instalación solo permite consultar el intento vigente.',503,
                'HISTORIAL_TIMBRADO_NO_DISPONIBLE');
        }
        $operacion = self::identificador($id,$intento);
        $json = $this->sql("SELECT respuesta FROM fc_emision_operacion_api WHERE factura_id=?
            AND operacion='timbrado' AND JSON_UNQUOTE(JSON_EXTRACT(respuesta,'$.operacion_id'))=?
            ORDER BY fecha_alta DESC,id DESC LIMIT 1",[$id,$operacion])->fetchColumn();
        if ($json === false) {
            throw new _cliente_error_api('El intento no dispone de historial persistido en esta instalación.',404,
                'TIMBRADO_NO_ENCONTRADO');
        }
        $evento = json_decode($json,true,16,JSON_THROW_ON_ERROR);
        $estado = $evento['estado'];
        $uuid = self::uuid($evento['uuid'] ?? null);
        $completo = $estado === 'TIMBRADO' && $uuid !== null && (int)$actual['sellos'] === 1
            && $uuid === self::uuid($actual['folio_fiscal']) && $uuid === self::uuid($actual['uuid_sello']);
        $terminalNegativo = in_array($estado,['RECHAZADO','ERROR'],true);
        return [
            'exito'=>true,'id'=>$id,'factura_id'=>$id,'operacion_id'=>$operacion,
            'estado'=>$completo ? 'TIMBRADO' : ($terminalNegativo ? $estado : 'POR_VERIFICAR'),
            'uuid'=>$completo ? $uuid : null,
            'etapa'=>$completo ? $actual['etapa'] : ($evento['etapa'] ?? null),
            'codigo'=>$evento['codigo'] ?? null,'fecha_actualizacion'=>$evento['fecha_actualizacion'] ?? null,
            'origen_historial'=>'api',
        ];
    }

    private static function respuesta(array $fila): array
    {
        $folio = self::uuid($fila['folio_fiscal']);
        $sello = self::uuid($fila['uuid_sello']);
        $intento = self::uuid($fila['uuid_intento']);
        $confirmado = $folio !== null && (int)$fila['sellos'] === 1 && $folio === $sello
            && ($fila['intento'] === null || $intento === $folio);
        return [
            'exito' => true,
            'id' => (int)$fila['id'],
            'factura_id' => (int)$fila['id'],
            'operacion_id' => self::identificador((int)$fila['id'], $fila['intento']),
            'estado' => $confirmado ? 'TIMBRADO' : self::sin_confirmar($fila),
            'uuid' => $confirmado ? $fila['folio_fiscal'] : null,
            'etapa' => $fila['etapa'],
            'codigo' => $fila['codigo'] ?: null,
            'fecha_actualizacion' => $fila['fecha_update'],
        ];
    }

    private static function sin_confirmar(array $fila): string
    {
        $hayEvidencia = (int)$fila['sellos'] > 0 || self::uuid($fila['folio_fiscal']) !== null
            || self::uuid($fila['uuid_intento']) !== null || in_array($fila['etapa'], ['TIMBRADO', 'CANCELADO'], true);
        if ($hayEvidencia) {
            return 'POR_VERIFICAR';
        }
        return match ($fila['estado_intento']) {
            null => 'SIN_TIMBRAR',
            'preparando' => $fila['codigo'] === 'FALLO_PREVIO' ? 'ERROR' : 'PREPARANDO',
            'enviado' => 'ENVIADO',
            'rechazado' => 'RECHAZADO',
            default => 'POR_VERIFICAR',
        };
    }

    private static function uuid(mixed $valor): ?string
    {
        return is_string($valor) && preg_match('/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/i', $valor) === 1
            ? strtolower($valor) : null;
    }

    private function sql(string $sentencia, array $parametros): \PDOStatement
    {
        $q = $this->link->prepare($sentencia);
        if (!$q || !$q->execute($parametros)) {
            throw new RuntimeException('No se pudo consultar el intento de timbrado.');
        }
        return $q;
    }
}
