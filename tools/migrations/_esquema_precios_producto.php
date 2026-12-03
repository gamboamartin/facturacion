<?php
declare(strict_types=1);

/** Valida metadata sin modificar tablas ni conceder permisos. */
final class EsquemaPreciosProducto
{
    public static function validarPadres(PDO $pdo): void
    {
        foreach (['com_producto', 'com_cliente', 'adm_usuario'] as $tabla) {
            $meta = self::tabla($pdo, $tabla);
            $columnas = self::columnas($pdo, $tabla);
            $id = $columnas['id'] ?? [];
            $pk = self::consulta($pdo, "SELECT COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND INDEX_NAME='PRIMARY' ORDER BY SEQ_IN_INDEX", [$tabla]);
            if ($meta['ENGINE'] !== 'InnoDB' || !self::bigint($id) || ($id['IS_NULLABLE'] ?? '') !== 'NO'
                || ($id['COLUMN_KEY'] ?? '') !== 'PRI' || array_column($pk, 'COLUMN_NAME') !== ['id'] || !isset($columnas['status'])) {
                throw new RuntimeException('Tabla padre incompatible para precios: '.$tabla.'.');
            }
        }
    }

    public static function validar(PDO $pdo): void
    {
        self::validarPadres($pdo);
        $tabla = 'com_precio_producto_vigencia';
        $meta = self::tabla($pdo, $tabla);
        if ($meta['ENGINE'] !== 'InnoDB' || $meta['TABLE_COLLATION'] !== 'utf8mb4_unicode_ci') {
            throw new RuntimeException('Motor o collation de vigencias incompatible.');
        }
        if ((int)$pdo->query('SELECT @@foreign_key_checks')->fetchColumn() !== 1) {
            throw new RuntimeException('La comprobación de claves foráneas debe estar activa.');
        }
        $checksActivos = $pdo->query("SHOW SESSION VARIABLES LIKE 'check_constraint_checks'")->fetch(PDO::FETCH_NUM);
        if ($checksActivos && strtoupper((string)$checksActivos[1]) !== 'ON') {
            throw new RuntimeException('La comprobación de restricciones CHECK debe estar activa.');
        }
        $columnas = self::columnas($pdo, $tabla);
        $esperadas = ['id', 'com_producto_id', 'com_cliente_id', 'precio', 'vigente_desde', 'vigente_hasta',
            'status', 'usuario_alta_id', 'usuario_update_id', 'fecha_alta', 'fecha_update'];
        if (array_keys($columnas) !== $esperadas) throw new RuntimeException('Columnas de vigencias incompatibles.');
        foreach ($columnas as $nombre => $columna) {
            $tipo = strtolower($columna['COLUMN_TYPE']);
            $nullable = in_array($nombre, ['com_cliente_id', 'vigente_hasta'], true) ? 'YES' : 'NO';
            $valido = match ($nombre) {
                'id', 'com_producto_id', 'com_cliente_id', 'usuario_alta_id', 'usuario_update_id' => self::bigint($columna),
                'precio' => $tipo === 'decimal(18,2)',
                'vigente_desde', 'vigente_hasta' => $tipo === 'date',
                'status' => $tipo === 'varchar(20)' && $columna['COLLATION_NAME'] === 'utf8mb4_unicode_ci',
                default => preg_match('/^timestamp(?:\(0\))?$/D', $tipo) === 1,
            };
            $extra = self::normalizar((string)$columna['EXTRA']);
            $default = $columna['COLUMN_DEFAULT'];
            if ($nombre === 'id') $valido = $valido && $extra === 'auto_increment';
            elseif ($nombre === 'fecha_update') $valido = $valido && in_array($extra, ['onupdatecurrent_timestamp', 'default_generatedonupdatecurrent_timestamp'], true);
            elseif ($nombre === 'fecha_alta') $valido = $valido && in_array($extra, ['', 'default_generated'], true);
            else $valido = $valido && $extra === '';
            if (str_starts_with($nombre, 'fecha_')) $valido = $valido && self::normalizar((string)$default) === 'current_timestamp';
            elseif ($nombre === 'status') $valido = $valido && trim((string)$default, "'\"") === 'activo';
            else $valido = $valido && ($default === null || strtoupper((string)$default) === 'NULL');
            if (!$valido || $columna['IS_NULLABLE'] !== $nullable) throw new RuntimeException('Columna de vigencias incompatible: '.$nombre.'.');
        }
        $indices = [];
        foreach (self::consulta($pdo, 'SELECT INDEX_NAME,NON_UNIQUE,COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY INDEX_NAME,SEQ_IN_INDEX', [$tabla]) as $fila) {
            $indices[$fila['INDEX_NAME']][] = $fila['COLUMN_NAME'];
            if ((int)$fila['NON_UNIQUE'] === 0 && $fila['INDEX_NAME'] !== 'PRIMARY') throw new RuntimeException('Restricción única inesperada en vigencias.');
        }
        if (($indices['PRIMARY'] ?? []) !== ['id'] || ($indices['idx_ppv_scope'] ?? []) !== ['com_producto_id', 'com_cliente_id', 'status', 'vigente_desde', 'vigente_hasta']) {
            throw new RuntimeException('Índices de vigencias incompatibles.');
        }
        $fk = self::consulta($pdo, 'SELECT k.COLUMN_NAME,k.REFERENCED_TABLE_SCHEMA,k.REFERENCED_TABLE_NAME,k.REFERENCED_COLUMN_NAME,k.ORDINAL_POSITION,r.DELETE_RULE,r.UPDATE_RULE FROM information_schema.KEY_COLUMN_USAGE k JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA=k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME AND r.TABLE_NAME=k.TABLE_NAME WHERE k.TABLE_SCHEMA=DATABASE() AND k.TABLE_NAME=? AND k.REFERENCED_TABLE_NAME IS NOT NULL', [$tabla]);
        $destinos = ['com_producto_id' => ['com_producto', 'CASCADE'], 'com_cliente_id' => ['com_cliente', 'CASCADE'],
            'usuario_alta_id' => ['adm_usuario', 'RESTRICT'], 'usuario_update_id' => ['adm_usuario', 'RESTRICT']];
        $base = $pdo->query('SELECT DATABASE()')->fetchColumn();
        if (count($fk) !== count($destinos)) throw new RuntimeException('Faltan claves foráneas de vigencias.');
        foreach ($fk as $fila) {
            $esperada = $destinos[$fila['COLUMN_NAME']] ?? null;
            $delete = $fila['DELETE_RULE'] === 'NO ACTION' ? 'RESTRICT' : $fila['DELETE_RULE'];
            if (!$esperada || $fila['REFERENCED_TABLE_SCHEMA'] !== $base || $fila['REFERENCED_TABLE_NAME'] !== $esperada[0]
                || $fila['REFERENCED_COLUMN_NAME'] !== 'id' || (int)$fila['ORDINAL_POSITION'] !== 1 || $delete !== $esperada[1]
                || !in_array($fila['UPDATE_RULE'], ['RESTRICT', 'NO ACTION'], true)) throw new RuntimeException('Clave foránea de vigencias incompatible.');
            unset($destinos[$fila['COLUMN_NAME']]);
        }
        $checks = self::consulta($pdo, "SELECT c.CONSTRAINT_NAME,c.CHECK_CLAUSE FROM information_schema.CHECK_CONSTRAINTS c JOIN information_schema.TABLE_CONSTRAINTS t ON t.CONSTRAINT_SCHEMA=c.CONSTRAINT_SCHEMA AND t.CONSTRAINT_NAME=c.CONSTRAINT_NAME WHERE t.TABLE_SCHEMA=DATABASE() AND t.TABLE_NAME=? AND t.CONSTRAINT_TYPE='CHECK'", [$tabla]);
        $predicados = ['chk_ppv_precio' => 'precio>=0andprecio<=999999999999.99', 'chk_ppv_fechas' => 'vigente_hastaisnullorvigente_hasta>=vigente_desde'];
        if (count($checks) !== 2) throw new RuntimeException('Restricciones CHECK de vigencias incompatibles.');
        foreach ($checks as $check) {
            if (!isset($predicados[$check['CONSTRAINT_NAME']]) || self::normalizar($check['CHECK_CLAUSE']) !== $predicados[$check['CONSTRAINT_NAME']]) throw new RuntimeException('Predicado CHECK de vigencias incompatible.');
        }
        $enforced = self::consulta($pdo, "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='information_schema' AND TABLE_NAME='TABLE_CONSTRAINTS' AND COLUMN_NAME='ENFORCED'");
        if ($enforced && (int)self::consulta($pdo, "SELECT COUNT(*) n FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND CONSTRAINT_TYPE='CHECK' AND ENFORCED<>'YES'", [$tabla])[0]['n'] !== 0) throw new RuntimeException('Hay restricciones CHECK sin aplicar.');
    }

    private static function tabla(PDO $pdo, string $tabla): array
    {
        $filas = self::consulta($pdo, 'SELECT ENGINE,TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND TABLE_TYPE=\'BASE TABLE\'', [$tabla]);
        if (count($filas) !== 1) throw new RuntimeException('Tabla requerida ausente o incompatible: '.$tabla.'.');
        return $filas[0];
    }
    private static function columnas(PDO $pdo, string $tabla): array
    {
        $filas = self::consulta($pdo, 'SELECT COLUMN_NAME,COLUMN_TYPE,COLUMN_KEY,IS_NULLABLE,COLUMN_DEFAULT,EXTRA,COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION', [$tabla]);
        return array_column($filas, null, 'COLUMN_NAME');
    }
    private static function bigint(array $columna): bool { return preg_match('/^bigint(?:\([0-9]+\))?$/D', strtolower($columna['COLUMN_TYPE'] ?? '')) === 1; }
    private static function normalizar(string $valor): string { return strtolower((string)preg_replace('/[\s`()]+/', '', $valor)); }
    private static function consulta(PDO $pdo, string $sql, array $params = []): array
    {
        $q = $pdo->prepare($sql); $q->execute($params); return $q->fetchAll(PDO::FETCH_ASSOC);
    }
}
