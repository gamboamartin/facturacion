<?php
declare(strict_types=1);

namespace Ivitec\Demo;

use PDO;
use RuntimeException;
use gamboamartin\facturacion\models\_prefactura_acceso;

/** Una sola ejecución en una instalación con una única identidad de documentación. */
final class Recorrido
{
    public const COOKIE = 'IVITEC_DOC_RUN';
    public const CASOS = ['floreria', 'papeleria'];

    public function __construct(private PDO $db, private array $config)
    {
    }

    private function consulta(string $sql, array $datos = []): \PDOStatement
    {
        $q = $this->db->prepare($sql);
        $q->execute($datos);
        return $q;
    }

    public function identidad(): int
    {
        $id = $this->consulta("SELECT u.id FROM adm_usuario u JOIN adm_grupo g ON g.id=u.adm_grupo_id
            WHERE u.user=? AND g.codigo=? AND u.status='activo' AND g.status='activo' AND g.root='inactivo'
            AND (SELECT COUNT(*) FROM adm_usuario)=1", [$this->config['usuario'], $this->config['grupo']])->fetchColumn();
        if (!$id) {
            throw new RuntimeException('Identidad de documentación no habilitada.', 403);
        }
        return (int)$id;
    }

    public function escenarios(int $usuario): array
    {
        $acl = (new _prefactura_acceso($this->db, $usuario))->permisos();
        $permitidos = $this->config['escenarios'];
        return [
            'prefactura-envio' => in_array('prefactura-envio', $permitidos, true)
                && $acl['consulta'] && $acl['modifica'] && $acl['modifica_bd'],
            'prefactura-consulta' => in_array('prefactura-consulta', $permitidos, true) && $acl['consulta'],
            'pedido-excel' => in_array('pedido-excel', $permitidos, true)
                && $acl['alta'] && ($acl['plantilla_pedido'] ?? false) && ($acl['importar_pedido'] ?? false),
        ];
    }

    public function autorizar(string $escenario, string $caso): int
    {
        $usuario = $this->identidad();
        $casoPermitido = $escenario === 'pedido-excel' ? $caso === 'pedido-demo' : in_array($caso, self::CASOS, true);
        if (!$casoPermitido
            || ($escenario !== 'listar' && !($this->escenarios($usuario)[$escenario] ?? false))) {
            throw new RuntimeException('Escenario o caso no autorizado.', 403);
        }
        return $usuario;
    }

    public function reservar(int $usuario, string $nombre, string $cookie, string $escenario, string $caso): void
    {
        $id = $this->consulta("SELECT id FROM adm_session WHERE name=? AND adm_usuario_id=? AND status='activo'",
            [$nombre, $usuario])->fetchColumn();
        if (!$id) {
            throw new RuntimeException('La sesión de Facturación no está activa.', 401);
        }
        $this->consulta('INSERT INTO demo_recorrido (ranura,sesion_id,usuario_id,navegador,escenario,caso,vence)
            VALUES (1,?,?,?,?,?,?)', [$id, $usuario, hash('sha256', $cookie), $escenario, $caso, time()+$this->config['vigencia']]);
    }

    public function activo(): ?array
    {
        $fila = $this->consulta("SELECT r.*,s.name FROM demo_recorrido r LEFT JOIN adm_session s
            ON r.sesion_id=s.id AND r.usuario_id=s.adm_usuario_id AND s.status='activo' WHERE r.ranura=1")
            ->fetch(PDO::FETCH_ASSOC);
        return $fila ?: null;
    }

    public function validar(string $nombre, string $cookie): array
    {
        $fila = $this->activo();
        if (!$fila || $fila['vence'] <= time() || !hash_equals((string)$fila['name'], $nombre)
            || !hash_equals($fila['navegador'], hash('sha256', $cookie))) {
            throw new RuntimeException('La sesión de documentación venció o no corresponde.', 401);
        }
        if ($this->autorizar($fila['escenario'], $fila['caso']) !== (int)$fila['usuario_id']) {
            throw new RuntimeException('La identidad de la sesión cambió.', 403);
        }
        return $fila;
    }

    /** La semilla y su vínculo se confirman juntos, antes de mostrar el ejercicio. */
    public function preparar(array $fila, callable $semilla): int
    {
        if (in_array($fila['escenario'], ['listar', 'pedido-excel'], true) || $fila['prefactura_id'] !== null) {
            return (int)$fila['prefactura_id'];
        }
        $this->db->beginTransaction();
        try {
            $usuario = (int)$fila['usuario_id'];
            $id = $semilla($this->db, $usuario, $fila['caso']);
            $borrador = $this->consulta("SELECT id FROM fc_prefactura WHERE id=? AND usuario_alta_id=?
                AND estado='borrador' FOR UPDATE", [$id, $usuario])->fetchColumn();
            if (!$borrador || $this->consulta('UPDATE demo_recorrido SET prefactura_id=?
                WHERE ranura=1 AND sesion_id=? AND prefactura_id IS NULL', [$id, $fila['sesion_id']])->rowCount() !== 1) {
                throw new RuntimeException('No se pudo asociar el borrador.');
            }
            $this->db->commit();
            return $id;
        } finally {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
        }
    }

    /** Conserva cualquier registro sin vínculo con esta ejecución. */
    public function cerrar(array $fila): void
    {
        $this->db->beginTransaction();
        try {
            $datos = [$fila['sesion_id'], $fila['usuario_id']];
            if ($fila['prefactura_id'] !== null) {
                $this->consulta("DELETE FROM fc_prefactura WHERE id=? AND usuario_alta_id=? AND estado='borrador'",
                    [$fila['prefactura_id'], $fila['usuario_id']]);
            }
            $this->consulta('DELETE FROM adm_session WHERE id=? AND adm_usuario_id=?', $datos);
            $this->consulta('DELETE FROM demo_recorrido WHERE ranura=1 AND sesion_id=? AND usuario_id=?', $datos);
            $this->db->commit();
        } finally {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
        }
    }

    public function depurar(bool $revocar = false): void
    {
        $fila = $this->activo();
        if ($fila && ($revocar || $fila['vence'] <= time() || !$fila['name'] || !$this->habilitado($fila))) {
            $this->cerrar($fila);
        }
    }

    private function habilitado(array $fila): bool
    {
        try {
            return $this->autorizar($fila['escenario'], $fila['caso']) === (int)$fila['usuario_id'];
        } catch (RuntimeException $e) {
            if ($e->getCode() !== 403) {
                throw $e;
            }
            return false;
        }
    }
}
