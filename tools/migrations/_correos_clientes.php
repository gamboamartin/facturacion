<?php
declare(strict_types=1);

/** Registro explícito y reversible del acceso a destinatarios fiscales del cliente. */
final class CorreosClientesPermisos
{
    public static function preparar(PDO $pdo, array $grupos, bool $aplicar = false, ?callable $guardar = null): array
    {
        $grupos = array_values(array_unique($grupos));
        if (!$grupos || array_filter($grupos, static fn($id): bool => !is_int($id) || $id < 1)
            || $pdo->inTransaction() || ($aplicar && $guardar === null)) {
            throw new RuntimeException('Indica perfiles explícitos y un diario antes de aplicar.');
        }
        $pdo->beginTransaction();
        try {
            $seccion = self::uno($pdo, "SELECT id FROM adm_seccion WHERE descripcion='com_cliente' AND status='activo' FOR UPDATE");
            $plantillas = [];
            foreach (['modifica', 'modifica_bd'] as $nombre) {
                $plantillas[$nombre] = self::uno($pdo, "SELECT * FROM adm_accion WHERE adm_seccion_id=? AND descripcion=? AND status='activo' AND seguridad='activo'", [$seccion['id'], $nombre]);
            }
            foreach ($grupos as $grupo) {
                self::uno($pdo, "SELECT id FROM adm_grupo WHERE id=? AND status='activo'", [$grupo]);
                foreach ($plantillas as $accion) {
                    self::uno($pdo, "SELECT id FROM adm_accion_grupo WHERE adm_grupo_id=? AND adm_accion_id=? AND status='activo'", [$grupo, $accion['id']]);
                }
            }
            $diario = ['base'=>$pdo->query('SELECT DATABASE()')->fetchColumn(), 'grupos'=>$grupos,
                'acciones_creadas'=>[], 'permisos_creados'=>[], 'pendientes'=>[]];
            foreach (['correo'=>'modifica', 'guarda_correo_bd'=>'modifica_bd'] as $nombre=>$plantilla) {
                $accion = self::opcional($pdo, 'SELECT * FROM adm_accion WHERE adm_seccion_id=? AND descripcion=? FOR UPDATE', [$seccion['id'], $nombre]);
                if ($accion === null) {
                    $diario['pendientes'][] = 'accion:'.$nombre;
                    if ($aplicar) {
                        $datos = $plantillas[$plantilla];
                        unset($datos['id'], $datos['fecha_alta'], $datos['fecha_update']);
                        $datos = array_replace($datos, ['descripcion'=>$nombre, 'codigo'=>'com_cliente.'.$nombre,
                            'codigo_bis'=>'com_cliente.'.$nombre, 'alias'=>'com_cliente.'.$nombre,
                            'descripcion_select'=>'Correos de facturación', 'etiqueta_label'=>'Correos de facturación',
                            'titulo'=>'Correos de facturación', 'icono'=>'bi bi-envelope', 'visible'=>'inactivo',
                            'inicio'=>'inactivo', 'lista'=>'inactivo', 'es_lista'=>$nombre === 'correo' ? 'activo' : 'inactivo']);
                        $id = self::insertar($pdo, 'adm_accion', $datos);
                        $diario['acciones_creadas'][] = $id;
                        $accion = self::uno($pdo, 'SELECT * FROM adm_accion WHERE id=?', [$id]);
                    }
                }
                if ($accion !== null && ($accion['status'] !== 'activo' || $accion['seguridad'] !== 'activo'
                    || $accion['es_view'] !== $plantillas[$plantilla]['es_view'])) {
                    throw new RuntimeException('Acción existente incompatible; no se reactiva ni modifica.');
                }
                foreach ($grupos as $grupo) {
                    $permiso = $accion === null ? null : self::opcional($pdo,
                        'SELECT id,status FROM adm_accion_grupo WHERE adm_accion_id=? AND adm_grupo_id=? FOR UPDATE', [$accion['id'], $grupo]);
                    if ($permiso !== null && $permiso['status'] !== 'activo') {
                        throw new RuntimeException('Permiso revocado; requiere decisión explícita.');
                    }
                    if ($permiso !== null) continue;
                    $diario['pendientes'][] = 'permiso:'.$grupo.':'.$nombre;
                    if ($aplicar) {
                        $codigo = $accion['id'].'.'.$grupo;
                        $diario['permisos_creados'][] = self::insertar($pdo, 'adm_accion_grupo', [
                            'adm_accion_id'=>$accion['id'], 'adm_grupo_id'=>$grupo, 'status'=>'activo',
                            'codigo'=>$codigo, 'descripcion'=>'Correos de facturación', 'predeterminado'=>'inactivo',
                            'usuario_alta_id'=>$accion['usuario_alta_id'], 'usuario_update_id'=>$accion['usuario_update_id']]);
                    }
                }
            }
            if (!$aplicar) $pdo->rollBack();
            else { $guardar($diario); $pdo->commit(); }
            return $diario;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    private static function opcional(PDO $pdo, string $sql, array $params = []): ?array
    {
        $q = $pdo->prepare($sql); $q->execute($params);
        $fila = $q->fetch(PDO::FETCH_ASSOC);
        if ($q->fetch(PDO::FETCH_ASSOC)) throw new RuntimeException('Catálogo duplicado.');
        return $fila ?: null;
    }
    private static function uno(PDO $pdo, string $sql, array $params = []): array
    {
        return self::opcional($pdo, $sql, $params) ?? throw new RuntimeException('Falta un permiso o catálogo de referencia.');
    }
    private static function insertar(PDO $pdo, string $tabla, array $datos): int
    {
        $campos = implode(',', array_map(static fn(string $c): string => '`'.str_replace('`', '``', $c).'`', array_keys($datos)));
        $q = $pdo->prepare('INSERT INTO '.$tabla.' ('.$campos.') VALUES ('.implode(',', array_fill(0,count($datos),'?')).')');
        $q->execute(array_values($datos));
        return (int)$pdo->lastInsertId();
    }
}
