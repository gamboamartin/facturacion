<?php
declare(strict_types=1);

/** Permiso excepcional explícito: no reactiva permisos revocados ni concede otros accesos. */
final class AutorizacionReintentoPermisos
{
    public const VERSION = 'autoriza_reintento_v1';

    public static function preparar(PDO $pdo, int $grupo, string $codigo, bool $aplicar = false, ?callable $guardar = null): array
    {
        if ($grupo < 1 || $codigo === '' || $pdo->inTransaction() || ($aplicar && $guardar === null)) {
            throw new RuntimeException('Indica un perfil exacto y un diario recuperable.');
        }
        self::validar_motores($pdo);
        $pdo->beginTransaction();
        try {
            self::uno($pdo, "SELECT id FROM adm_grupo WHERE id=? AND codigo=? AND status='activo' FOR UPDATE", [$grupo, $codigo]);
            $seccion = self::uno($pdo, "SELECT id FROM adm_seccion WHERE descripcion='fc_factura' AND status='activo' FOR UPDATE");
            $base = null;
            foreach (['lista', 'timbra_xml'] as $nombre) {
                $base = self::uno($pdo, "SELECT * FROM adm_accion WHERE adm_seccion_id=? AND descripcion=? AND status='activo' AND seguridad='activo'", [$seccion['id'], $nombre]);
                self::uno($pdo, "SELECT id FROM adm_accion_grupo WHERE adm_accion_id=? AND adm_grupo_id=? AND status='activo'", [$base['id'], $grupo]);
            }
            $r = ['version'=>self::VERSION, 'base'=>$pdo->query('SELECT DATABASE()')->fetchColumn(),
                'grupo'=>$grupo, 'codigo_grupo'=>$codigo, 'accion'=>'autoriza_reintento', 'filas_nuevas'=>[], 'pendientes'=>[]];
            $accion = self::opcional($pdo, "SELECT * FROM adm_accion WHERE adm_seccion_id=? AND descripcion='autoriza_reintento' FOR UPDATE", [$seccion['id']]);
            if ($accion === null) {
                $r['pendientes'][] = 'accion';
                if ($aplicar) {
                    $datos = $base;
                    unset($datos['id'], $datos['fecha_alta'], $datos['fecha_update']);
                    $datos = array_replace($datos, ['descripcion'=>'autoriza_reintento', 'codigo'=>'fc_factura.autoriza_reintento',
                        'codigo_bis'=>'fc_factura.autoriza_reintento', 'alias'=>'fc_factura.autoriza_reintento',
                        'etiqueta_label'=>'Autorizar reintento excepcional', 'descripcion_select'=>'Autorizar reintento excepcional',
                        'titulo'=>'Autorizar reintento excepcional', 'icono'=>'bi bi-shield-exclamation',
                        'es_view'=>'inactivo', 'es_lista'=>'inactivo', 'visible'=>'inactivo', 'inicio'=>'inactivo',
                        'lista'=>'inactivo', 'es_modal'=>'inactivo']);
                    $id = self::insertar($pdo, 'adm_accion', $datos);
                    $accion = self::uno($pdo, 'SELECT * FROM adm_accion WHERE id=?', [$id]);
                    $r['filas_nuevas']['adm_accion'][$id] = $accion;
                }
            }
            if ($accion !== null) {
                foreach (['status'=>'activo', 'seguridad'=>'activo', 'es_view'=>'inactivo', 'visible'=>'inactivo'] as $campo=>$valor) {
                    if (($accion[$campo] ?? null) !== $valor) throw new RuntimeException('La acción existente está revocada o es incompatible.');
                }
                $ajenos = self::opcional($pdo, "SELECT COUNT(*) AS cantidad FROM adm_accion_grupo WHERE adm_accion_id=? AND adm_grupo_id<>? AND status='activo'", [$accion['id'], $grupo]);
                if ((int)$ajenos['cantidad'] !== 0) throw new RuntimeException('El permiso ya está asignado a otro perfil; requiere revisión explícita.');
            }
            $permiso = $accion === null ? null : self::opcional($pdo, 'SELECT * FROM adm_accion_grupo WHERE adm_accion_id=? AND adm_grupo_id=? FOR UPDATE', [$accion['id'], $grupo]);
            if ($permiso !== null && $permiso['status'] !== 'activo') throw new RuntimeException('No se reactiva un permiso revocado.');
            if ($permiso === null) {
                $r['pendientes'][] = 'permiso';
                if ($aplicar) {
                    $id = self::insertar($pdo, 'adm_accion_grupo', ['adm_accion_id'=>$accion['id'], 'adm_grupo_id'=>$grupo,
                        'codigo'=>$accion['id'].'.'.$grupo, 'descripcion'=>'Autorizar reintento excepcional', 'status'=>'activo',
                        'predeterminado'=>'inactivo', 'usuario_alta_id'=>$accion['usuario_alta_id'], 'usuario_update_id'=>$accion['usuario_update_id']]);
                    $r['filas_nuevas']['adm_accion_grupo'][$id] = self::uno($pdo, 'SELECT * FROM adm_accion_grupo WHERE id=?', [$id]);
                }
            }
            if ($aplicar) { $guardar($r); $pdo->commit(); } else { $pdo->rollBack(); }
            return $r;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    /** Solo revierte las filas nuevas que no hayan cambiado; nunca borra historial fiscal u operativo. */
    public static function revertir(PDO $pdo, array $diario): array
    {
        if ($pdo->inTransaction() || ($diario['version'] ?? '') !== self::VERSION
            || ($diario['base'] ?? '') !== $pdo->query('SELECT DATABASE()')->fetchColumn()) {
            throw new RuntimeException('El diario no corresponde al destino.');
        }
        self::validar_motores($pdo);
        $pdo->beginTransaction();
        try {
            foreach (['adm_accion_grupo', 'adm_accion'] as $tabla) {
                foreach ($diario['filas_nuevas'][$tabla] ?? [] as $id=>$fila) {
                    if (self::uno($pdo, 'SELECT * FROM '.$tabla.' WHERE id=? FOR UPDATE', [$id]) !== $fila) {
                        throw new RuntimeException('Una fila cambió; no se revierte automáticamente.');
                    }
                    if ($tabla === 'adm_accion') {
                        $q = $pdo->prepare('SELECT COUNT(*) FROM adm_accion_grupo WHERE adm_accion_id=?'); $q->execute([$id]);
                        if ((int)$q->fetchColumn() !== 0) throw new RuntimeException('Hay asignaciones posteriores; conserva la acción.');
                    }
                    $q = $pdo->prepare('DELETE FROM '.$tabla.' WHERE id=?'); $q->execute([$id]);
                }
            }
            $pdo->commit();
            return ['revertido'=>true, 'historial_conservado'=>true];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    private static function validar_motores(PDO $pdo): void
    {
        $q = $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() "
            ."AND TABLE_NAME IN ('adm_grupo','adm_seccion','adm_accion','adm_accion_grupo') AND ENGINE='InnoDB' AND TABLE_TYPE='BASE TABLE'");
        if ((int)$q->fetchColumn() !== 4) throw new RuntimeException('El catálogo requiere tablas transaccionales InnoDB.');
    }

    private static function opcional(PDO $pdo, string $sql, array $params = []): ?array
    {
        $q = $pdo->prepare($sql); $q->execute($params); $r = $q->fetch(PDO::FETCH_ASSOC);
        if ($q->fetch(PDO::FETCH_ASSOC)) throw new RuntimeException('El catálogo contiene duplicados.');
        return $r ?: null;
    }
    private static function uno(PDO $pdo, string $sql, array $params = []): array
    { return self::opcional($pdo, $sql, $params) ?? throw new RuntimeException('Falta un perfil o permiso de referencia.'); }
    private static function insertar(PDO $pdo, string $tabla, array $datos): int
    {
        $campos = implode(',', array_map(static fn($c)=>'`'.str_replace('`', '``', $c).'`', array_keys($datos)));
        $q = $pdo->prepare('INSERT INTO '.$tabla.' ('.$campos.') VALUES ('.implode(',', array_fill(0, count($datos), '?')).')');
        $q->execute(array_values($datos));
        return (int)$pdo->lastInsertId();
    }
}
