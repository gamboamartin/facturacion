<?php
declare(strict_types=1);

/** Agrega las acciones del pedido sin alterar permisos previos ni documentos. */
final class PrefacturaPedidoMigracion
{
    public const VERSION = 'prefactura-pedido-v1';
    private const ACCIONES = [
        'plantilla_pedido' => 'Descargar plantilla de pedido',
        'importar_pedido' => 'Importar pedido de Excel',
    ];

    public function __construct(private readonly PDO $db)
    {
    }

    public function preparar(array $grupos, bool $aplicar, ?callable $guardar = null): array
    {
        if ($this->db->inTransaction() || !$grupos || ($aplicar && !$guardar)) {
            throw new RuntimeException('Indica los grupos y, para aplicar, un diario privado.');
        }
        $base = $this->db->query('SELECT DATABASE()')->fetchColumn();
        $plan = ['version'=>self::VERSION, 'base'=>$base, 'acciones'=>[], 'permisos'=>[], 'filas_nuevas'=>[]];
        $this->db->beginTransaction();
        try {
            $alta = $this->uno("SELECT a.* FROM adm_accion a
                JOIN adm_seccion s ON s.id=a.adm_seccion_id AND s.status='activo'
                JOIN adm_menu m ON m.id=s.adm_menu_id AND m.status='activo'
                WHERE s.descripcion='fc_prefactura' AND a.descripcion='alta'
                  AND a.status='activo' AND a.seguridad='activo' FOR UPDATE");
            $acciones = ['alta'=>$alta];
            foreach (self::ACCIONES as $nombre=>$titulo) {
                $acciones[$nombre] = $this->accion($alta, $nombre, $titulo, $aplicar, $plan);
            }
            foreach (array_unique($grupos) as $id) {
                $this->grupo($id, $acciones, $aplicar, $plan);
            }
            if ($aplicar) {
                $guardar($plan);
                $this->db->commit();
            }
            return $plan;
        } finally {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
        }
    }

    private function accion(array $alta, string $nombre, string $titulo, bool $aplicar, array &$plan): ?array
    {
        $codigo = 'fc_prefactura.'.$nombre;
        $accion = $this->fila('SELECT * FROM adm_accion WHERE (adm_seccion_id=? AND descripcion=?)
            OR codigo=? OR codigo_bis=?', [$alta['adm_seccion_id'], $nombre, $codigo, $codigo]);
        $vista = $nombre === 'importar_pedido' ? 'activo' : 'inactivo';
        if ($accion) {
            if ($accion['adm_seccion_id'] !== $alta['adm_seccion_id'] || $accion['descripcion'] !== $nombre
                || $accion['status'] !== 'activo' || $accion['seguridad'] !== 'activo'
                || $accion['es_view'] !== $vista || $accion['visible'] !== 'inactivo') {
                throw new RuntimeException('Acción incompatible o revocada. Revisa el catálogo.');
            }
            return $accion;
        }
        $plan['acciones'][] = $nombre;
        if (!$aplicar) {
            return null;
        }
        unset($alta['id'], $alta['fecha_alta'], $alta['fecha_update']);
        $datos = ['descripcion'=>$nombre, 'codigo'=>$codigo, 'codigo_bis'=>$codigo, 'alias'=>$nombre,
            'etiqueta_label'=>$titulo, 'descripcion_select'=>$titulo, 'titulo'=>$titulo, 'es_view'=>$vista,
            'visible'=>'inactivo', 'inicio'=>'inactivo', 'lista'=>'inactivo', 'es_lista'=>'inactivo',
            'es_modal'=>'inactivo', 'es_status'=>'inactivo', 'target'=>'', 'icono'=>'bi bi-file-earmark-excel'];
        return $this->insertar('adm_accion', array_replace($alta, array_intersect_key($datos, $alta)), $plan);
    }

    private function grupo(int $id, array $acciones, bool $aplicar, array &$plan): void
    {
        $grupo = $this->uno("SELECT id, codigo, root FROM adm_grupo WHERE id=? AND status='activo'", [$id]);
        $demo = preg_match('/^demo_[a-z0-9_]+_docs$/D', $plan['base']) === 1
            && $grupo['codigo'] === 'DOC' && $grupo['root'] === 'inactivo';
        foreach ($acciones as $nombre=>$accion) {
            $permiso = $accion ? $this->fila('SELECT status FROM adm_accion_grupo
                WHERE adm_accion_id=? AND adm_grupo_id=?', [$accion['id'], $id]) : null;
            if ($permiso && $permiso['status'] !== 'activo') {
                throw new RuntimeException('Hay un permiso revocado. No se reactivará.');
            }
            if ($permiso) {
                continue;
            }
            if ($nombre === 'alta' && !$demo) {
                throw new RuntimeException('El grupo debe tener acceso a Nueva prefactura.');
            }
            $plan['permisos'][] = ['grupo'=>$id, 'accion'=>$nombre];
            if ($aplicar) {
                $this->conceder($accion, $id, $plan);
            }
        }
    }

    private function conceder(array $accion, int $grupo, array &$plan): void
    {
        $codigo = 'pf_pedido.'.$accion['id'].'.'.$grupo;
        $this->insertar('adm_accion_grupo', [
            'adm_accion_id'=>$accion['id'], 'adm_grupo_id'=>$grupo, 'codigo'=>$codigo,
            'descripcion'=>$accion['etiqueta_label'], 'status'=>'activo', 'predeterminado'=>'inactivo',
            'usuario_alta_id'=>$accion['usuario_alta_id'], 'usuario_update_id'=>$accion['usuario_update_id'],
        ], $plan);
    }

    public function revertir(array $diario): void
    {
        if (($diario['version'] ?? null) !== self::VERSION
            || ($diario['base'] ?? null) !== $this->db->query('SELECT DATABASE()')->fetchColumn()) {
            throw new RuntimeException('El diario no corresponde a la instalación.');
        }
        $this->db->beginTransaction();
        try {
            foreach (['adm_accion_grupo', 'adm_accion'] as $tabla) {
                foreach ($diario['filas_nuevas'][$tabla] ?? [] as $id=>$fila) {
                    $actual = $this->uno("SELECT * FROM $tabla WHERE id=? FOR UPDATE", [$id]);
                    if ($actual !== $fila || ($tabla === 'adm_accion' && $this->fila(
                        'SELECT id FROM adm_accion_grupo WHERE adm_accion_id=?', [$id]))) {
                        throw new RuntimeException('El catálogo cambió. Revisa los permisos antes de revertir.');
                    }
                    $this->db->prepare("DELETE FROM $tabla WHERE id=?")->execute([$id]);
                }
            }
            $this->db->commit();
        } finally {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
        }
    }

    private function insertar(string $tabla, array $datos, array &$plan): array
    {
        $campos = implode(',', array_map(static fn(string $c): string => '`'.$c.'`', array_keys($datos)));
        $marcas = implode(',', array_fill(0, count($datos), '?'));
        $this->db->prepare("INSERT INTO $tabla ($campos) VALUES ($marcas)")->execute(array_values($datos));
        $id = (int)$this->db->lastInsertId();
        $fila = $this->uno("SELECT * FROM $tabla WHERE id=?", [$id]);
        $plan['filas_nuevas'][$tabla][$id] = $fila;
        return $fila;
    }

    private function uno(string $sql, array $datos = []): array
    {
        return $this->fila($sql, $datos) ?? throw new RuntimeException('Falta una referencia del catálogo.');
    }

    private function fila(string $sql, array $datos): ?array
    {
        $q = $this->db->prepare($sql);
        $q->execute($datos);
        $filas = $q->fetchAll(PDO::FETCH_ASSOC);
        if (count($filas) > 1) {
            throw new RuntimeException('El catálogo presenta referencias duplicadas.');
        }
        return $filas[0] ?? null;
    }
}
