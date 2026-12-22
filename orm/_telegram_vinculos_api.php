<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use Closure;
use PDO;
use PDOException;
use PDOStatement;
use RuntimeException;
use Throwable;

/** Vinculación de un alta de Telegram con una cuenta interna, bajo una integración autorizada. */
final class _telegram_vinculos_api
{
    public function __construct(
        private readonly PDO $db,
        private readonly int $integrador,
        private readonly string $interfaz
    ) {
    }

    public function consulta(string $telegramId): array
    {
        $telegramId = _telegram_sesion_api::decimal($telegramId);
        $fila = $this->vigente($telegramId, false);
        if ($fila === null) {
            throw self::error('El vínculo no existe.', 404, 'VINCULO_NO_ENCONTRADO');
        }
        $datos = $this->publica($fila);
        if ((int)$fila['activo'] === 0) {
            return $datos + self::sinPermisos();
        }
        try {
            return $datos + $this->catalogo()->permisos((int)$fila['usuario_id']);
        } catch (_cliente_error_api $e) {
            if ($e->getCode() !== 404) {
                throw $e;
            }
            $datos['estado'] = 'no_disponible';
            return $datos + self::sinPermisos();
        }
    }

    public function put(string $telegramId, array $datos, ?string $ifMatch, ?string $ifNoneMatch, ?string $clave): array
    {
        $telegramId = _telegram_sesion_api::decimal($telegramId);
        $alta = _telegram_sesion_api::decimal($datos['alta_id'] ?? null);
        $usuario = self::usuario($datos['usuario_id'] ?? null);
        $revision = $datos['revision_permisos'] ?? null;
        if (array_diff(array_keys($datos), ['alta_id','usuario_id','revision_permisos'])
            || !is_string($revision) || !preg_match('/\A[A-Za-z0-9_.:-]{1,128}\z/D', $revision)) {
            throw self::error('Indica la revisión vigente de permisos del usuario.', 400, 'REVISION_PERMISOS_INVALIDA');
        }
        self::exigePrecondicion($ifMatch, $ifNoneMatch);
        return $this->muta($telegramId, 'vincular', $clave, [$alta,$usuario,$revision,$ifMatch,$ifNoneMatch],
            function (array $operacion) use ($telegramId,$alta,$usuario,$revision,$ifMatch,$ifNoneMatch): array {
                $permisos = $this->catalogo()->permisos($usuario, true);
                if ($operacion['respuesta'] !== null) {
                    return $this->repite($operacion);
                }
                if (!hash_equals($permisos['revision_permisos'], $revision)) {
                    throw self::error('La revisión de permisos cambió.', 412, 'REVISION_PERMISOS_OBSOLETA');
                }
                $anterior = $this->vigente($telegramId, true);
                $this->exigeRevision($anterior, $ifMatch, $ifNoneMatch);
                $nueva = $this->vincula($telegramId, $alta, $usuario, $anterior, $ifMatch);
                return $this->confirma($operacion['id'], $anterior, $nueva, [
                    'usuario'=>$permisos['usuario'], 'grupo'=>$permisos['grupo'], 'revision_permisos'=>$revision,
                ]);
            });
    }

    public function delete(string $telegramId, ?string $ifMatch, ?string $clave): array
    {
        $telegramId = _telegram_sesion_api::decimal($telegramId);
        self::exigePrecondicion($ifMatch, null);
        return $this->muta($telegramId, 'desvincular', $clave, [$ifMatch],
            function (array $operacion) use ($telegramId,$ifMatch): array {
                if ($operacion['respuesta'] !== null) {
                    return $this->repite($operacion);
                }
                $anterior = $this->vigente($telegramId, true);
                if ($anterior === null) {
                    throw self::error('El vínculo no existe.', 404, 'VINCULO_NO_ENCONTRADO');
                }
                $this->exigeRevision($anterior, $ifMatch, null);
                $nueva = $this->modifica($anterior, (int)$anterior['usuario_id'], false);
                return $this->confirma($operacion['id'], $anterior, $nueva, self::sinPermisos());
            });
    }

    private function muta(string $telegramId, string $operacion, ?string $clave, array $datos, Closure $aplica): array
    {
        if ($clave === null || !preg_match('/\A[A-Za-z0-9_.:-]{1,120}\z/D', $clave)) {
            throw self::error('Envía un Idempotency-Key válido.', 400, 'IDEMPOTENCIA_INVALIDA');
        }
        $hash = hash('sha256', json_encode([$this->interfaz,$operacion,$telegramId,$datos], JSON_THROW_ON_ERROR));
        $this->db->beginTransaction();
        try {
            $this->revalidaIntegrador();
            $reserva = $this->reserva($telegramId, $operacion, hash('sha256', $clave), $hash);
            $r = $aplica($reserva);
            $this->db->commit();
            return $r;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            if ($e instanceof PDOException && in_array((int)($e->errorInfo[1] ?? 0), [1062,1205,1213], true)) {
                throw self::error('El vínculo cambió durante la operación. Vuelve a consultarlo.', 409, 'VINCULO_CONCURRENTE');
            }
            throw $e;
        }
    }

    private function revalidaIntegrador(): void
    {
        $q = $this->sql("SELECT u.id FROM adm_usuario u
            JOIN adm_grupo g ON g.id=u.adm_grupo_id AND g.status='activo'
            JOIN adm_accion_grupo ag ON ag.adm_grupo_id=g.id AND ag.status='activo'
            JOIN adm_accion a ON a.id=ag.adm_accion_id AND a.descripcion='telegram_delega' AND a.status='activo'
            JOIN adm_seccion s ON s.id=a.adm_seccion_id AND s.descripcion='adm_usuario' AND s.status='activo'
            JOIN fc_telegram_config c ON c.id=1 AND c.interfaz=?
            WHERE u.id=? AND u.status='activo' LIMIT 1 FOR UPDATE", [$this->interfaz,$this->integrador]);
        if (!$q->fetchColumn()) {
            throw self::error('La integración carece del permiso para administrar vínculos.', 403, 'INTEGRADOR_SIN_PERMISO');
        }
    }

    private function reserva(string $telegramId, string $operacion, string $clave, string $huella): array
    {
        $id = bin2hex(random_bytes(16));
        $this->sql('INSERT INTO fc_telegram_operacion
            (id,integrador_id,telegram_id,operacion,clave_hash,solicitud_hash,fecha_alta)
            VALUES (?,?,?,?,?,?,UTC_TIMESTAMP(6)) ON DUPLICATE KEY UPDATE id=id',
            [$id,$this->integrador,$telegramId,$operacion,$clave,$huella]);
        $r = $this->sql('SELECT id,solicitud_hash,respuesta FROM fc_telegram_operacion
            WHERE integrador_id=? AND clave_hash=? FOR UPDATE', [$this->integrador,$clave])->fetch(PDO::FETCH_ASSOC);
        if (!$r) {
            throw new RuntimeException('No fue posible recuperar la operación de vínculo.');
        }
        if (!hash_equals($r['solicitud_hash'], $huella)) {
            throw self::error('La clave pertenece a otra solicitud.', 409, 'IDEMPOTENCIA_CONFLICTO');
        }
        return $r;
    }

    private function vigente(string $telegramId, bool $bloquea): ?array
    {
        $filtro = [$this->integrador,$telegramId];
        if ($bloquea) {
            $this->sql('INSERT INTO fc_telegram_titular (integrador_id,telegram_id) VALUES (?,?)
                ON DUPLICATE KEY UPDATE telegram_id=telegram_id', $filtro);
        }
        $r = $this->sql('SELECT v.id,v.integrador_id,v.telegram_id,v.alta_id,v.usuario_id,v.revision,v.activo
            FROM fc_telegram_titular t JOIN fc_telegram_vinculo v ON v.id=t.vinculo_id
                AND v.integrador_id=t.integrador_id AND v.telegram_id=t.telegram_id
            WHERE t.integrador_id=? AND t.telegram_id=?' . ($bloquea ? ' FOR UPDATE' : ''), $filtro)->fetch(PDO::FETCH_ASSOC);
        return $r ?: null;
    }

    private function exigeRevision(?array $anterior, ?string $ifMatch, ?string $ifNoneMatch): void
    {
        if ($ifNoneMatch === '*' && ($anterior === null || (int)$anterior['activo'] === 0)) {
            return;
        }
        if ($ifMatch !== null && $anterior !== null && hash_equals($this->etag($anterior), $ifMatch)) {
            return;
        }
        throw self::error('El vínculo no corresponde a la revisión indicada.', 412, 'VINCULO_REVISION_OBSOLETA');
    }

    private function vincula(string $telegramId, string $alta, int $usuario, ?array $anterior, ?string $ifMatch): array
    {
        if ($anterior !== null && $anterior['alta_id'] === $alta) {
            if ($ifMatch === null) {
                throw self::error('Consulta la revisión del alta antes de vincularla otra vez.', 409, 'ALTA_REGISTRADA');
            }
            return $this->modifica($anterior, $usuario, true);
        }
        $idHistorico = $this->sql('SELECT id FROM fc_telegram_vinculo WHERE integrador_id=? AND telegram_id=?
            AND alta_id=? FOR UPDATE', [$this->integrador,$telegramId,$alta])->fetchColumn();
        if ($idHistorico !== false) {
            throw self::error('El alta pertenece al historial de este titular.', 409, 'ALTA_HISTORICA');
        }
        if ($anterior !== null && (int)$anterior['activo'] === 1) {
            $this->modifica($anterior, (int)$anterior['usuario_id'], false);
        }
        $id = bin2hex(random_bytes(16));
        $this->sql('INSERT INTO fc_telegram_vinculo
            (id,integrador_id,telegram_id,alta_id,usuario_id,revision,activo,fecha_alta,fecha_update)
            VALUES (?,?,?,?,?,1,1,UTC_TIMESTAMP(6),UTC_TIMESTAMP(6))', [$id,$this->integrador,$telegramId,$alta,$usuario]);
        $this->sql('UPDATE fc_telegram_titular SET vinculo_id=? WHERE integrador_id=? AND telegram_id=?',
            [$id,$this->integrador,$telegramId]);
        return [
            'id'=>$id, 'integrador_id'=>$this->integrador, 'telegram_id'=>$telegramId, 'alta_id'=>$alta,
            'usuario_id'=>$usuario, 'revision'=>1, 'activo'=>1,
        ];
    }

    private function modifica(array $fila, int $usuario, bool $activo): array
    {
        if ((int)$fila['usuario_id'] === $usuario && (int)$fila['activo'] === (int)$activo) {
            return $fila;
        }
        $revision = (int)$fila['revision'] + 1;
        $cambio = $this->sql('UPDATE fc_telegram_vinculo SET usuario_id=?,revision=?,activo=?,fecha_update=UTC_TIMESTAMP(6)
            WHERE id=? AND integrador_id=? AND revision=?', [$usuario,$revision,(int)$activo,$fila['id'],$this->integrador,$fila['revision']]);
        if ($cambio->rowCount() !== 1) {
            throw self::error('El vínculo cambió. Vuelve a consultarlo.', 409, 'VINCULO_CONCURRENTE');
        }
        $this->sql('DELETE FROM fc_telegram_sesion WHERE vinculo_id=? AND integrador_id=?', [$fila['id'],$this->integrador]);
        return array_replace($fila, ['usuario_id'=>$usuario, 'revision'=>$revision, 'activo'=>(int)$activo]);
    }

    private function confirma(string $operacion, ?array $anterior, array $fila, array $datos): array
    {
        $respuesta = $this->publica($fila) + $datos + ['auditoria_id'=>$operacion];
        $this->sql('UPDATE fc_telegram_operacion SET vinculo_anterior_id=?,revision_anterior=?,usuario_anterior_id=?,
            vinculo_id=?,revision=?,usuario_id=?,activo=?,respuesta=? WHERE id=?',
            [$anterior['id'] ?? null,$anterior['revision'] ?? null,$anterior['usuario_id'] ?? null,
                $fila['id'],$fila['revision'],$fila['usuario_id'],$fila['activo'],
                json_encode($respuesta, JSON_THROW_ON_ERROR),$operacion]);
        return $respuesta;
    }

    private function repite(array $operacion): array
    {
        return json_decode($operacion['respuesta'], true, 20, JSON_THROW_ON_ERROR);
    }

    private function publica(array $fila): array
    {
        return [
            'exito'=>true, 'interfaz'=>$this->interfaz, 'vinculo_id'=>$fila['id'], 'telegram_id'=>$fila['telegram_id'],
            'alta_id'=>$fila['alta_id'], 'estado'=>(int)$fila['activo'] === 1 ? 'activo' : 'revocado',
            'revision'=>(int)$fila['revision'], 'etag'=>$this->etag($fila),
        ];
    }

    private function etag(array $fila): string
    {
        return '"' . hash('sha256', implode(':', [$this->interfaz,$fila['id'],$fila['revision']])) . '"';
    }

    private static function sinPermisos(): array
    {
        return ['usuario'=>null, 'grupo'=>null, 'revision_permisos'=>null, 'permisos'=>[]];
    }

    private static function exigePrecondicion(?string $ifMatch, ?string $ifNoneMatch): void
    {
        if ($ifMatch === null && $ifNoneMatch === '*') {
            return;
        }
        if ($ifNoneMatch === null && $ifMatch !== null && preg_match('/\A"[a-f0-9]{64}"\z/D', $ifMatch)) {
            return;
        }
        throw self::error('Envía If-None-Match para alta o If-Match con el ETag vigente para cambios.', 412,
            'VINCULO_PRECONDICION_REQUERIDA');
    }

    private static function usuario(mixed $valor): int
    {
        $id = is_int($valor) || is_string($valor)
            ? filter_var($valor, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) : false;
        if ($id === false) {
            throw self::error('Indica usuario_id como identificador interno positivo.', 400, 'IDENTIFICADOR_INVALIDO');
        }
        return $id;
    }

    private function catalogo(): _telegram_usuarios_api
    {
        return new _telegram_usuarios_api($this->db,$this->integrador,$this->interfaz);
    }

    private function sql(string $sql, array $parametros): PDOStatement
    {
        $q = $this->db->prepare($sql);
        if (!$q || !$q->execute($parametros)) {
            throw new RuntimeException('No fue posible consultar el registro de vínculos.');
        }
        return $q;
    }

    private static function error(string $mensaje, int $estado, string $codigo): _cliente_error_api
    {
        return new _cliente_error_api($mensaje,$estado,$codigo);
    }
}
