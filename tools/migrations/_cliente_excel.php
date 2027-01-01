<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

/** Habilita el importador para el administrador autorizado del catálogo de clientes. */
final class ClienteExcelMigracion
{
    public const VERSION = 'cliente-excel-v1';
    private const REQUERIDAS = ['lista', 'alta', 'alta_bd', 'descarga_layout', 'importa_previo_muestra', 'importa_result'];
    private const CORREOS = ['correo', 'guarda_correo_bd'];

    public function __construct(private readonly PDO $db)
    {
    }

    public function preparar(array $grupos, bool $aplicar, ?callable $guardar = null): array
    {
        if ($this->db->inTransaction() || count($grupos) !== 1 || !is_int($grupos[0] ?? null)
            || $grupos[0] < 1 || ($aplicar && !$guardar)) {
            throw new RuntimeException('Indica un grupo administrador y, para aplicar, un diario privado.');
        }
        $base = $this->db->query('SELECT DATABASE()')->fetchColumn();
        $tablas = $this->db->query("SELECT COUNT(*) FROM information_schema.tables
            WHERE table_schema=DATABASE() AND table_name IN ('adm_accion','adm_accion_grupo')
              AND engine='InnoDB'")->fetchColumn();
        if ((int)$tablas !== 2) {
            throw new RuntimeException('Las acciones y permisos requieren tablas transaccionales.');
        }
        $plan = ['version'=>self::VERSION, 'base'=>$base, 'acciones'=>[], 'permisos'=>[], 'filas_nuevas'=>[]];
        $this->db->beginTransaction();
        try {
            $alta = $this->uno("SELECT a.* FROM adm_accion a
                JOIN adm_seccion s ON s.id=a.adm_seccion_id AND s.status='activo'
                JOIN adm_menu m ON m.id=s.adm_menu_id AND m.status='activo'
                WHERE s.descripcion='com_cliente' AND a.descripcion='alta'
                  AND a.status='activo' AND a.seguridad='activo' FOR UPDATE");
            $this->grupo($grupos[0], $alta, $aplicar, $plan);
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

    private function accion(array $alta, bool $aplicar, array &$plan): ?array
    {
        $nombre = 'importar_excel';
        $titulo = 'Importar clientes de Excel';
        $codigo = 'com_cliente.'.$nombre;
        $accion = $this->fila('SELECT * FROM adm_accion WHERE (adm_seccion_id=? AND descripcion=?)
            OR codigo=? OR codigo_bis=?', [$alta['adm_seccion_id'], $nombre, $codigo, $codigo]);
        if ($accion) {
            if ($accion['adm_seccion_id'] !== $alta['adm_seccion_id'] || $accion['descripcion'] !== $nombre
                || $accion['status'] !== 'activo' || $accion['seguridad'] !== 'activo'
                || $accion['es_view'] !== 'activo' || $accion['visible'] !== 'inactivo') {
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
            'etiqueta_label'=>$titulo, 'descripcion_select'=>$titulo, 'titulo'=>$titulo, 'es_view'=>'activo',
            'visible'=>'inactivo', 'inicio'=>'inactivo', 'lista'=>'inactivo', 'es_lista'=>'inactivo',
            'es_modal'=>'inactivo', 'es_status'=>'inactivo', 'target'=>'', 'icono'=>'bi bi-file-earmark-excel'];
        return $this->insertar('adm_accion', array_replace($alta, array_intersect_key($datos, $alta)), $plan);
    }

    private function grupo(int $id, array $alta, bool $aplicar, array &$plan): void
    {
        $this->uno("SELECT id FROM adm_grupo WHERE id=? AND codigo='PA' AND root='activo'
            AND solo_mi_info='inactivo' AND status='activo' FOR UPDATE", [$id]);
        $acciones = ['importar_excel'=>$this->accion($alta, $aplicar, $plan)];
        foreach ([...self::REQUERIDAS, ...self::CORREOS] as $nombre) {
            $acciones[$nombre] = $this->uno("SELECT * FROM adm_accion WHERE adm_seccion_id=?
                AND descripcion=? AND status='activo' AND seguridad='activo' FOR UPDATE",
                [$alta['adm_seccion_id'], $nombre]);
        }
        foreach ($acciones as $nombre=>$accion) {
            $this->permiso($id, $nombre, $accion, $aplicar, $plan);
        }
    }

    private function permiso(int $id, string $nombre, ?array $accion, bool $aplicar, array &$plan): void
    {
        $permiso = $accion ? $this->fila('SELECT status FROM adm_accion_grupo
            WHERE adm_accion_id=? AND adm_grupo_id=? FOR UPDATE', [$accion['id'], $id]) : null;
        if ($permiso) {
            if ($permiso['status'] !== 'activo') {
                throw new RuntimeException('Hay un permiso revocado. No se reactivará.');
            }
            return;
        }
        $correoDemo = $plan['base'] === 'demo_ivitec' && in_array($nombre, self::CORREOS, true);
        if ($nombre !== 'importar_excel' && !$correoDemo) {
            throw new RuntimeException('Falta el permiso previo de clientes para '.$nombre.'.');
        }
        $plan['permisos'][] = ['grupo'=>$id, 'accion'=>$nombre];
        if ($aplicar) {
            $this->conceder($accion, $id, $plan);
        }
    }

    private function conceder(array $accion, int $grupo, array &$plan): void
    {
        $codigo = 'cliente_excel.'.$accion['id'].'.'.$grupo;
        $this->insertar('adm_accion_grupo', [
            'adm_accion_id'=>$accion['id'], 'adm_grupo_id'=>$grupo, 'codigo'=>$codigo,
            'descripcion'=>$accion['etiqueta_label'] ?: $accion['descripcion'], 'status'=>'activo', 'predeterminado'=>'inactivo',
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
                    if (!is_array($fila) || (int)$id !== (int)($fila['id'] ?? 0)
                        || !$this->filaReversible($tabla, $fila)) {
                        throw new RuntimeException('El diario incluye entradas ajenas al importador.');
                    }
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

    private function filaReversible(string $tabla, array $fila): bool
    {
        if ($tabla === 'adm_accion') {
            return ($fila['codigo'] ?? '') === 'com_cliente.importar_excel'
                && ($fila['descripcion'] ?? '') === 'importar_excel';
        }
        return ($fila['codigo'] ?? '') === 'cliente_excel.'.$fila['adm_accion_id'].'.'.$fila['adm_grupo_id'];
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
