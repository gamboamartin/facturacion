<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use PDO;
use PDOException;
use Throwable;

final class _telegram_sesion_api
{
    public const SECCION = 'adm_usuario';
    public const ACCION = 'telegram_delega';
    public const PREFIJO = 'dlg-';
    private const MINUTOS = 5;

    public function __construct(private readonly PDO $link)
    {
    }

    public function interfaz(): string
    {
        try {
            $id = $this->sql('SELECT interfaz FROM fc_telegram_config WHERE id=1')->fetchColumn();
        } catch (PDOException $error) {
            if ((int)($error->errorInfo[1] ?? 0) !== 1146) {
                throw $error;
            }
            $id = null;
        }
        if (!in_array($id,['ivitec','k3'],true)) {
            throw new _cliente_error_api('La delegación de usuarios requiere configurar esta instalación.',503,
                'DELEGACION_NO_CONFIGURADA');
        }
        return $id;
    }

    public function exigeIntegrador(int $grupo): void
    {
        if (!(new _permiso_accion_api($this->link))->permite($grupo,self::SECCION,self::ACCION)) {
            throw new _cliente_error_api('Sin permiso para administrar vínculos.',403,'SIN_PERMISO_DELEGACION');
        }
    }

    public static function decimal(mixed $id): string
    {
        $maximo = '18446744073709551615';
        if (!is_string($id) || !preg_match('/\A[1-9][0-9]{0,19}\z/D',$id)
            || (strlen($id) === strlen($maximo) && strcmp($id,$maximo)>0)) {
            throw new _cliente_error_api('Envía los identificadores como cadenas decimales válidas.',400,'ID_INVALIDO');
        }
        return $id;
    }

    public function emite(string $vinculo,array $datos,int $integrador,int $grupo,string $interfaz): array
    {
        $this->exigeIntegrador($grupo);
        $telegram = self::decimal($datos['telegram_id'] ?? null);
        $alta = self::decimal($datos['alta_id'] ?? null);
        $revision = $datos['revision'] ?? null;
        if (array_diff(array_keys($datos),['telegram_id','alta_id','revision']) || !is_int($revision) || $revision < 1) {
            throw new _cliente_error_api('Envía Telegram, alta y la revisión vigente.',400,'SOLICITUD_INVALIDA');
        }

        $this->link->beginTransaction();
        try {
            $actual = $this->sql("SELECT u.adm_grupo_id FROM adm_usuario u
                JOIN fc_telegram_config c ON c.id=1 AND c.interfaz=?
                WHERE u.id=? AND u.status='activo' FOR UPDATE",[$interfaz,$integrador])
                ->fetchColumn();
            if ((int)$actual !== $grupo) {
                throw new _cliente_error_api('La autorización del integrador cambió.',403,'SIN_PERMISO_DELEGACION');
            }
            $this->exigeIntegrador($grupo);
            $v = $this->sql("SELECT v.usuario_id,v.revision,v.alta_id,v.activo
                FROM fc_telegram_vinculo v JOIN fc_telegram_titular t ON t.integrador_id=v.integrador_id
                    AND t.telegram_id=v.telegram_id AND t.vinculo_id=v.id
                WHERE v.id=? AND v.integrador_id=? AND v.telegram_id=? FOR UPDATE",
                [$vinculo,$integrador,$telegram])->fetch(PDO::FETCH_ASSOC);
            if (!$v || (int)$v['activo'] !== 1 || $alta !== (string)$v['alta_id']) {
                throw new _cliente_error_api('Vínculo activo no encontrado.',404,'VINCULO_NO_ENCONTRADO');
            }
            if ((string)$v['revision'] !== (string)$revision) {
                throw new _cliente_error_api('Consulta la revisión vigente del vínculo.',412,'VINCULO_DESACTUALIZADO');
            }
            (new _telegram_usuarios_api($this->link,$integrador,$interfaz))->permisos((int)$v['usuario_id'],true);
            $token = self::PREFIJO . bin2hex(random_bytes(32));
            $hash = hash('sha256',$token);
            $this->sql('INSERT INTO fc_telegram_sesion
                (token_hash,vinculo_id,revision,expira_en,integrador_id,interfaz,fecha_alta)
                VALUES (?,?,?,UTC_TIMESTAMP(6)+INTERVAL ' . self::MINUTOS . ' MINUTE,?,?,UTC_TIMESTAMP(6))',
                [$hash,$vinculo,$revision,$integrador,$interfaz]);
            $vence = $this->sql("SELECT DATE_FORMAT(expira_en,'%Y-%m-%dT%H:%i:%sZ') FROM fc_telegram_sesion WHERE token_hash=?",
                [$hash])->fetchColumn();
            $this->link->commit();
            return ['exito'=>true,'session_id'=>$token,'expira_en'=>$vence,'interfaz'=>$interfaz,
                'vinculo_id'=>$vinculo,'usuario_id'=>(string)$v['usuario_id'],'revision'=>$revision];
        } catch (Throwable $error) {
            if ($this->link->inTransaction()) {
                $this->link->rollBack();
            }
            throw $error;
        }
    }

    /** Las sesiones delegadas son exclusivas de REST y jamás se insertan en adm_session. */
    public function resuelve(string $token): ?array
    {
        $bloquea = $this->link->inTransaction() ? ' LOCK IN SHARE MODE' : '';
        $fila = $this->sql("SELECT u.id adm_usuario_id,u.adm_grupo_id,i.id integrador_id,i.adm_grupo_id grupo_integrador,
                v.id vinculo_id
            FROM fc_telegram_sesion s
            JOIN fc_telegram_config cfg ON cfg.id=1 AND cfg.interfaz=s.interfaz AND cfg.interfaz IN ('ivitec','k3')
            JOIN fc_telegram_vinculo v ON v.id=s.vinculo_id AND v.revision=s.revision AND v.activo=1
                AND v.integrador_id=s.integrador_id
            JOIN fc_telegram_titular t ON t.integrador_id=v.integrador_id AND t.telegram_id=v.telegram_id AND t.vinculo_id=v.id
            JOIN fc_telegram_alcance a ON a.integrador_id=v.integrador_id AND a.usuario_id=v.usuario_id AND a.activo=1
            JOIN adm_usuario u ON u.id=v.usuario_id AND u.status='activo'
            JOIN adm_grupo g ON g.id=u.adm_grupo_id AND g.status='activo' AND g.root='inactivo' AND g.solo_mi_info='inactivo'
            JOIN adm_usuario i ON i.id=v.integrador_id AND i.status='activo' AND i.id<>u.id
            WHERE s.token_hash=? AND s.expira_en>UTC_TIMESTAMP(6) LIMIT 1" . $bloquea,
            [hash('sha256',$token)])->fetch(PDO::FETCH_ASSOC);
        if (!$fila) {
            return null;
        }
        if (!$this->puedeDelegar((int)$fila['grupo_integrador']) || $this->puedeDelegar((int)$fila['adm_grupo_id'])) {
            return null;
        }
        return $fila;
    }

    private function puedeDelegar(int $grupo): bool
    {
        $acl = new _permiso_accion_api($this->link);
        if ($this->link->inTransaction()) {
            return isset($acl->efectivos($grupo,true)[self::SECCION][self::ACCION]);
        }
        return $acl->permite($grupo,self::SECCION,self::ACCION);
    }

    public function audita(array $sesion,string $metodo,string $recurso): string
    {
        $id = bin2hex(random_bytes(16));
        $this->sql('INSERT INTO fc_telegram_uso (id,integrador_id,usuario_id,vinculo_id,metodo,recurso,fecha_alta)
            VALUES (?,?,?,?,?,?,UTC_TIMESTAMP(6))',[$id,$sesion['integrador_id'],$sesion['adm_usuario_id'],
            $sesion['vinculo_id'],$metodo,$recurso]);
        return $id;
    }

    public function cierra(string $id,int $estado): void
    {
        $this->sql('UPDATE fc_telegram_uso SET http_estado=? WHERE id=? AND http_estado IS NULL',[$estado,$id]);
    }

    private function sql(string $sql,array $datos=[]): \PDOStatement
    {
        $q = $this->link->prepare($sql);
        $q->execute($datos);
        return $q;
    }
}
