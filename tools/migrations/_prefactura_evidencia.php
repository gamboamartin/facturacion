<?php
declare(strict_types=1);
require_once __DIR__.'/_prefactura_validacion.php';

/** Instalación optativa. El DDL se registra antes de ejecutarse porque MySQL hace commit implícito. */
final class PrefacturaEvidenciaMigracion
{
    public const VERSION = 'prefactura-evidencia-v1';
    private const TABLA = 'fc_prefactura_validacion_evidencia';
    private const SQL = __DIR__.'/sql/fc_prefactura_validacion_evidencia.sql';
    private const SQL_DOCUMENTOS = __DIR__.'/sql/fc_prefactura_validacion_evidencia_documentos.sql';

    public static function preparar(PDO $pdo, bool $aplicar = false, ?callable $guardar = null, bool $clasificar_documentos = false): array
    {
        if ($pdo->inTransaction() || ($aplicar && $guardar === null)) {
            throw new RuntimeException('Se requiere conexión libre y diario privado durable.');
        }
        $base = (string)$pdo->query('SELECT DATABASE()')->fetchColumn();
        if ($base === '') { throw new RuntimeException('Selecciona la base de la interfaz.'); }
        $lock = 'pf_validacion_'.substr(hash('sha256', $base), 0, 40);
        $q = $pdo->prepare('SELECT GET_LOCK(?,0)');$q->execute([$lock]);
        if ((int)$q->fetchColumn() !== 1) { throw new RuntimeException('Otra instalación de validaciones está en curso.'); }
        try {
            PrefacturaValidacionMigracion::validarEsquema($pdo);
            $existe = self::filas($pdo, 'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', [self::TABLA]) !== [];
            $clasificacionInstalada = $existe && self::inspeccionarEsquema($pdo);
            $sql = file_get_contents(self::SQL);
            if (!is_string($sql) || substr_count($sql, 'CREATE TABLE '.self::TABLA.' (') !== 1) {
                throw new RuntimeException('Falta la definición de evidencias.');
            }
            $plan = ['version'=>self::VERSION, 'base'=>$base, 'estado'=>'PLAN_SOLO_LECTURA',
                'tabla'=>self::TABLA, 'crear_tabla'=>!$existe, 'tabla_creada'=>false,
                'sql_sha256'=>hash('sha256', $sql), 'permisos_modificados'=>0,
                'configuraciones_modificadas'=>0, 'decisiones_modificadas'=>0, 'facturas_modificadas'=>0];
            $sqlDocumentos = null;
            if ($clasificar_documentos) {
                $sqlDocumentos = file_get_contents(self::SQL_DOCUMENTOS);
                if (!is_string($sqlDocumentos) || substr_count($sqlDocumentos, 'ALTER TABLE '.self::TABLA) !== 1) {
                    throw new RuntimeException('Falta la definición de clasificación de documentos.');
                }
                $plan['version'] = 'prefactura-evidencia-documentos-v1';
                $plan['agregar_documento_codigo'] = !$clasificacionInstalada;
                $plan['documento_codigo_agregado'] = false;
                $plan['sql_documentos_sha256'] = hash('sha256', $sqlDocumentos);
            }
            if (!$aplicar) { return $plan; }
            $plan['estado'] = 'PREPARADO';
            $guardar($plan); // Nunca crear una tabla sin dejar primero intención durable.
            if (!$existe) {
                $pdo->exec($sql);
                $plan['tabla_creada'] = true;
            }
            if ($sqlDocumentos !== null && !$clasificacionInstalada) {
                $pdo->exec($sqlDocumentos);
                $plan['documento_codigo_agregado'] = true;
            }
            if (!self::inspeccionarEsquema($pdo) && $clasificar_documentos) {
                throw new RuntimeException('No se confirmó la clasificación de documentos.');
            }
            $plan['estado'] = 'APLICADO';
            $guardar($plan);
            return $plan;
        } finally {
            $q = $pdo->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$lock]);
            if ((int)$q->fetchColumn() !== 1) { throw new RuntimeException('No se confirmó liberar la instalación; revisa el diario.'); }
        }
    }

    public static function validarEsquema(PDO $pdo): void
    {
        self::inspeccionarEsquema($pdo);
    }

    private static function inspeccionarEsquema(PDO $pdo): bool
    {
        if ((int)$pdo->query('SELECT @@foreign_key_checks')->fetchColumn() !== 1) {
            throw new RuntimeException('Las claves foráneas deben estar activas.');
        }
        $meta = self::filas($pdo, 'SELECT ENGINE,TABLE_TYPE,TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', [self::TABLA]);
        if (count($meta) !== 1 || strcasecmp((string)$meta[0]['ENGINE'], 'InnoDB') !== 0
            || $meta[0]['TABLE_TYPE'] !== 'BASE TABLE' || $meta[0]['TABLE_COLLATION'] !== 'utf8mb4_unicode_ci') {
            throw new RuntimeException('La tabla de evidencias debe ser InnoDB y utf8mb4_unicode_ci.');
        }
        $tipos = ['id'=>'bigint', 'solicitud_id'=>'bigint', 'etapa'=>'varchar(32)', 'usuario_id'=>'bigint',
            'nombre_original'=>'varchar(200)', 'extension'=>'varchar(10)', 'mime'=>'varchar(120)',
            'tamano'=>'bigint unsigned', 'sha256'=>'char(64)', 'clave'=>'char(64)',
            'status'=>'varchar(20)', 'fecha_alta'=>'timestamp', 'fecha_retiro'=>'timestamp'];
        $cols = self::filas($pdo, 'SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLLATION_NAME,COLUMN_DEFAULT,EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION', [self::TABLA]);
        $clasificacionInstalada = in_array('documento_codigo', array_column($cols, 'COLUMN_NAME'), true);
        if ($clasificacionInstalada) { $tipos['documento_codigo'] = 'varchar(32)'; }
        if (array_column($cols, 'COLUMN_NAME') !== array_keys($tipos)) { throw new RuntimeException('Columnas de evidencias incompatibles.'); }
        foreach ($cols as $c) {
            $nombre = $c['COLUMN_NAME'];
            $tipo = preg_replace('/\bbigint\(\d+\)/', 'bigint', strtolower($c['COLUMN_TYPE']));
            $extra = strtolower($c['EXTRA']);
            $default = self::valorDefault($c['COLUMN_DEFAULT']);
            $esperado = match ($nombre) { 'status'=>'activo', 'fecha_alta'=>'current_timestamp', default=>null };
            if ($tipo !== $tipos[$nombre] || $c['IS_NULLABLE'] !== (in_array($nombre, ['fecha_retiro','documento_codigo'], true) ? 'YES' : 'NO')
                || $default !== $esperado || str_contains($extra, 'auto_increment') !== ($nombre === 'id')
                || trim(str_replace('default_generated', '', $extra)) !== ($nombre === 'id' ? 'auto_increment' : '')) {
                throw new RuntimeException('Tipo, default o auditoría de evidencias incompatible.');
            }
            if (preg_match('/^(?:varchar|char)/', $tipo) && $c['COLLATION_NAME'] !== 'utf8mb4_unicode_ci') {
                throw new RuntimeException('El texto de evidencias requiere utf8mb4_unicode_ci.');
            }
        }
        $indices = [];
        foreach (self::filas($pdo, 'SHOW INDEX FROM '.self::TABLA) as $i) {
            if ($i['Sub_part'] !== null || strcasecmp((string)$i['Index_type'], 'BTREE') !== 0) {
                throw new RuntimeException('Índice parcial o incompatible en evidencias.');
            }
            $indices[$i['Key_name']]['columnas'][(int)$i['Seq_in_index']] = $i['Column_name'];
            $indices[$i['Key_name']]['unico'] = (int)$i['Non_unique'] === 0;
        }
        $esperados = ['PRIMARY'=>['columnas'=>['id'], 'unico'=>true],
            'uq_pf_evidencia_clave'=>['columnas'=>['clave'], 'unico'=>true],
            'idx_pf_evidencia_etapa'=>['columnas'=>['solicitud_id','etapa','status','id'], 'unico'=>false]];
        foreach ($indices as &$i) { ksort($i['columnas']);$i['columnas'] = array_values($i['columnas']); }unset($i);
        ksort($indices);ksort($esperados);
        if ($indices !== $esperados) { throw new RuntimeException('Índices de evidencias incompatibles.'); }
        $fks = self::filas($pdo, 'SELECT k.COLUMN_NAME,k.REFERENCED_TABLE_NAME,k.REFERENCED_COLUMN_NAME,r.DELETE_RULE,r.UPDATE_RULE FROM information_schema.KEY_COLUMN_USAGE k INNER JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA=k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME AND r.TABLE_NAME=k.TABLE_NAME WHERE k.TABLE_SCHEMA=DATABASE() AND k.TABLE_NAME=? AND k.REFERENCED_TABLE_NAME IS NOT NULL', [self::TABLA]);
        if (count($fks) !== 1 || $fks[0]['COLUMN_NAME'] !== 'solicitud_id'
            || $fks[0]['REFERENCED_TABLE_NAME'] !== 'fc_prefactura_validacion_solicitud'
            || $fks[0]['REFERENCED_COLUMN_NAME'] !== 'id'
            || !in_array($fks[0]['DELETE_RULE'], ['RESTRICT','NO ACTION'], true)
            || !in_array($fks[0]['UPDATE_RULE'], ['RESTRICT','NO ACTION'], true)) {
            throw new RuntimeException('La relación de evidencias con la solicitud es incompatible.');
        }
        if (self::filas($pdo, 'SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE=?', [self::TABLA]) !== []) {
            throw new RuntimeException('La tabla de evidencias tiene disparadores no previstos.');
        }
        return $clasificacionInstalada;
    }

    private static function valorDefault(mixed $valor): ?string
    {
        if ($valor === null || strtoupper((string)$valor) === 'NULL') { return null; }
        $valor = (string)$valor;
        if (preg_match('/^current_timestamp(?:\(\))?$/i', $valor)) { return 'current_timestamp'; }
        return strlen($valor) >= 2 && $valor[0] === "'" && str_ends_with($valor, "'") ? substr($valor, 1, -1) : $valor;
    }

    private static function filas(PDO $pdo, string $sql, array $args = []): array
    {
        $q = $pdo->prepare($sql);$q->execute($args);
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }
}
