<?php
declare(strict_types=1);

/** Migración explícita y aditiva; no se invoca desde el modelo ni concede permisos. */
final class EsquemaBaseMovilIncidencia
{
    private const TABLA = 'base_movil_incidencia';

    public static function sql(PDO $pdo): string
    {
        $tipos = self::tiposPadres($pdo);
        $columnas = [];
        foreach (self::columnas($tipos) as $nombre => $columna) {
            $columnas[] = '  `'.$nombre.'` '.$columna['sql'];
        }
        return 'CREATE TABLE `'.self::TABLA."` (\n".implode(",\n", $columnas).",\n"
            ."  PRIMARY KEY (`id`),\n"
            ."  KEY `ix_bmi_dispositivo` (`base_movil_dispositivo_id`),\n"
            ."  KEY `ix_bmi_usuario` (`adm_usuario_id`),\n"
            ."  CONSTRAINT `fk_bmi_dispositivo` FOREIGN KEY (`base_movil_dispositivo_id`) REFERENCES `base_movil_dispositivo` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,\n"
            ."  CONSTRAINT `fk_bmi_usuario` FOREIGN KEY (`adm_usuario_id`) REFERENCES `adm_usuario` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT\n"
            .") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    }

    /** Solo lectura; una tabla parecida o parcialmente instalada exige revisión, nunca ALTER automático. */
    public static function validar(PDO $pdo): void
    {
        $esperadas = self::columnas(self::tiposPadres($pdo));
        $tabla = self::tabla($pdo, self::TABLA);
        if (!$tabla || $tabla['TABLE_TYPE'] !== 'BASE TABLE' || strcasecmp($tabla['ENGINE'], 'InnoDB') !== 0
            || $tabla['TABLE_COLLATION'] !== 'utf8mb4_unicode_ci') {
            throw new RuntimeException('La tabla de incidencias debe ser InnoDB con utf8mb4_unicode_ci.');
        }
        $actuales = $pdo->query('SHOW FULL COLUMNS FROM `'.self::TABLA.'`')->fetchAll(PDO::FETCH_ASSOC);
        if (array_column($actuales, 'Field') !== array_keys($esperadas)) {
            throw new RuntimeException('Las columnas de incidencias no coinciden con el contrato de la migración.');
        }
        foreach ($actuales as $actual) {
            $nombre = $actual['Field']; $esperada = $esperadas[$nombre];
            if (self::tipo($actual['Type']) !== $esperada['tipo'] || $actual['Null'] !== $esperada['nulo']
                || self::predeterminado($actual['Default']) !== $esperada['default']) {
                throw new RuntimeException('El tipo, nulabilidad o valor predeterminado de '.$nombre.' no coincide.');
            }
            $extra = strtolower(str_replace('()', '', (string)$actual['Extra']));
            $extra = trim(str_replace('default_generated', '', $extra));
            if ($extra !== $esperada['extra']) {
                throw new RuntimeException('Los atributos de '.$nombre.' no coinciden.');
            }
            $texto = preg_match('/^(?:varchar|text|longtext)/', $esperada['tipo']) === 1;
            if ($texto && $actual['Collation'] !== 'utf8mb4_unicode_ci') {
                throw new RuntimeException('La intercalación de '.$nombre.' no coincide.');
            }
        }
        $indices = [];
        foreach ($pdo->query('SHOW INDEX FROM `'.self::TABLA.'`')->fetchAll(PDO::FETCH_ASSOC) as $indice) {
            if ($indice['Sub_part'] !== null) { throw new RuntimeException('No se permiten índices parciales en incidencias.'); }
            $indices[$indice['Key_name']]['unico'] = (int)$indice['Non_unique'] === 0;
            $indices[$indice['Key_name']]['campos'][(int)$indice['Seq_in_index']] = $indice['Column_name'];
        }
        $esperados = ['PRIMARY'=>['id'], 'ix_bmi_dispositivo'=>['base_movil_dispositivo_id'], 'ix_bmi_usuario'=>['adm_usuario_id']];
        if (count($indices) !== count($esperados)) { throw new RuntimeException('Los índices de incidencias no coinciden.'); }
        foreach ($esperados as $nombre => $campos) {
            $indice = $indices[$nombre] ?? null;
            if (!$indice) { throw new RuntimeException('Falta un índice requerido de incidencias.'); }
            ksort($indice['campos']);
            if (array_values($indice['campos']) !== $campos || $indice['unico'] !== ($nombre === 'PRIMARY')) {
                throw new RuntimeException('La unicidad o columnas del índice '.$nombre.' no coinciden.');
            }
        }
        $q = $pdo->prepare("SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND CONSTRAINT_TYPE='CHECK'");
        $q->execute([self::TABLA]);
        if ((int)$q->fetchColumn() !== 0) { throw new RuntimeException('Incidencias no admite restricciones CHECK adicionales.'); }
        $q = $pdo->prepare("SELECT k.COLUMN_NAME,k.REFERENCED_TABLE_SCHEMA,k.REFERENCED_TABLE_NAME,k.REFERENCED_COLUMN_NAME,r.DELETE_RULE,r.UPDATE_RULE
            FROM information_schema.KEY_COLUMN_USAGE k
            INNER JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA=k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME AND r.TABLE_NAME=k.TABLE_NAME
            WHERE k.TABLE_SCHEMA=DATABASE() AND k.TABLE_NAME=? AND k.REFERENCED_TABLE_NAME IS NOT NULL ORDER BY k.COLUMN_NAME");
        $q->execute([self::TABLA]); $fks = $q->fetchAll(PDO::FETCH_ASSOC);
        $padres = ['adm_usuario_id'=>'adm_usuario', 'base_movil_dispositivo_id'=>'base_movil_dispositivo'];
        $base = self::base($pdo);
        $camposFk = array_column($fks, 'COLUMN_NAME');
        sort($camposFk);
        if ($camposFk !== array_keys($padres)) { throw new RuntimeException('Las relaciones de incidencias no coinciden.'); }
        foreach ($fks as $fk) {
            if (($padres[$fk['COLUMN_NAME']] ?? null) !== $fk['REFERENCED_TABLE_NAME']
                || $fk['REFERENCED_TABLE_SCHEMA'] !== $base || $fk['REFERENCED_COLUMN_NAME'] !== 'id'
                || $fk['DELETE_RULE'] !== 'RESTRICT' || $fk['UPDATE_RULE'] !== 'RESTRICT') {
                throw new RuntimeException('Una relación de incidencias no corresponde a su padre o regla de integridad.');
            }
        }
    }

    /** El recibo solo reclama propiedad cuando esta llamada creó la tabla. El DDL aditivo se conserva al restaurar código anterior. */
    public static function aplicar(PDO $pdo): array
    {
        self::sinTransaccion($pdo);
        $base = self::base($pdo); $candado = self::bloquear($pdo, $base);
        try {
            $sql = self::sql($pdo);
            if (self::tabla($pdo, self::TABLA)) {
                self::validar($pdo);
                return ['creado'=>false, 'tabla'=>self::TABLA, 'base_sha256'=>hash('sha256', $base), 'sql_sha256'=>hash('sha256', $sql)];
            }
            $pdo->exec($sql);
            self::validar($pdo);
            return ['creado'=>true, 'tabla'=>self::TABLA, 'base_sha256'=>hash('sha256', $base),
                'sql_sha256'=>hash('sha256', $sql), 'ddl_sha256'=>hash('sha256', self::ddl($pdo))];
        } finally { self::desbloquear($pdo, $candado); }
    }

    private static function columnas(array $padres): array
    {
        $reglas = [
            'id'=>['bigint','NO',null,'auto_increment'],
            'codigo'=>['varchar(255)','YES',null,''], 'descripcion'=>['varchar(255)','YES',null,''],
            'codigo_bis'=>['varchar(255)','YES',null,''], 'descripcion_select'=>['varchar(1024)','YES',null,''],
            'alias'=>['varchar(255)','YES',null,''], 'status'=>['varchar(255)','NO','activo',''],
            'usuario_alta_id'=>[$padres['adm_usuario'],'NO',null,''], 'usuario_update_id'=>[$padres['adm_usuario'],'NO',null,''],
            'fecha_alta'=>['timestamp','NO','CURRENT_TIMESTAMP',''], 'fecha_update'=>['timestamp','NO','CURRENT_TIMESTAMP','on update current_timestamp'],
            'base_movil_dispositivo_id'=>[$padres['base_movil_dispositivo'],'NO',null,''],
            'adm_usuario_id'=>[$padres['adm_usuario'],'NO',null,''], 'tipo_incidencia'=>['text','NO',null,''],
            'fecha_hora_dispositivo'=>['datetime','NO',null,''], 'fecha_hora_servidor'=>['datetime','NO',null,''],
            'nivel_severidad'=>['text','YES',null,''], 'latitud'=>['double','YES',null,''], 'longitud'=>['double','YES',null,''],
            'datos_diagnostico'=>['longtext','YES',null,'']
        ];
        $salida = [];
        foreach ($reglas as $nombre => [$tipo,$nulo,$default,$extra]) {
            $sql = strtoupper($tipo).($nulo === 'YES' ? ' NULL' : ' NOT NULL');
            if ($default === 'CURRENT_TIMESTAMP') { $sql .= ' DEFAULT CURRENT_TIMESTAMP'; }
            elseif ($default !== null) { $sql .= " DEFAULT '".$default."'"; }
            elseif ($nulo === 'YES') { $sql .= ' DEFAULT NULL'; }
            if ($extra !== '') { $sql .= ' '.strtoupper($extra); }
            $salida[$nombre] = ['tipo'=>$tipo,'nulo'=>$nulo,'default'=>$default,'extra'=>$extra,'sql'=>$sql];
        }
        return $salida;
    }

    private static function tiposPadres(PDO $pdo): array
    {
        $resultado = [];
        foreach (['base_movil_dispositivo','adm_usuario'] as $nombre) {
            $tabla = self::tabla($pdo, $nombre);
            if (!$tabla || $tabla['TABLE_TYPE'] !== 'BASE TABLE' || strcasecmp($tabla['ENGINE'], 'InnoDB') !== 0) {
                throw new RuntimeException('El padre '.$nombre.' debe existir como tabla InnoDB.');
            }
            $columnas = $pdo->query('SHOW COLUMNS FROM `'.$nombre.'`')->fetchAll(PDO::FETCH_ASSOC);
            $id = array_values(array_filter($columnas, static fn(array $c): bool=>$c['Field'] === 'id'));
            if (count($id) !== 1 || $id[0]['Null'] !== 'NO' || !preg_match('/^(?:int|bigint)(?:\(\d+\))?(?: unsigned)?$/Di', $id[0]['Type'])) {
                throw new RuntimeException('El identificador de '.$nombre.' debe ser INT o BIGINT compatible.');
            }
            $indices = $pdo->query('SHOW INDEX FROM `'.$nombre.'`')->fetchAll(PDO::FETCH_ASSOC);
            $primaria = array_values(array_filter($indices, static fn(array $i): bool=>$i['Key_name'] === 'PRIMARY'));
            if (count($primaria) !== 1 || $primaria[0]['Column_name'] !== 'id') {
                throw new RuntimeException('El padre '.$nombre.' debe tener clave primaria simple id.');
            }
            $resultado[$nombre] = self::tipo($id[0]['Type']);
        }
        return $resultado;
    }

    private static function tipo(string $tipo): string { return preg_replace('/^(bigint|int)\(\d+\)/i', '$1', strtolower($tipo)); }
    private static function predeterminado(mixed $valor): mixed
    {
        return is_string($valor) && strtoupper(str_replace('()', '', $valor)) === 'CURRENT_TIMESTAMP' ? 'CURRENT_TIMESTAMP' : $valor;
    }
    private static function tabla(PDO $pdo, string $nombre): array|false
    {
        $q=$pdo->prepare('SELECT ENGINE,TABLE_TYPE,TABLE_COLLATION,TABLE_COMMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
        $q->execute([$nombre]); return $q->fetch(PDO::FETCH_ASSOC);
    }
    private static function base(PDO $pdo): string
    {
        $base=$pdo->query('SELECT DATABASE()')->fetchColumn();
        if (!is_string($base) || $base === '') { throw new RuntimeException('Selecciona una base de datos para la migración.'); }
        return $base;
    }
    private static function ddl(PDO $pdo): string { return (string)$pdo->query('SHOW CREATE TABLE `'.self::TABLA.'`')->fetch(PDO::FETCH_NUM)[1]; }
    private static function sinTransaccion(PDO $pdo): void
    {
        if ($pdo->inTransaction()) { throw new RuntimeException('La migración DDL requiere una conexión sin transacción abierta.'); }
    }
    private static function bloquear(PDO $pdo, string $base): string
    {
        $nombre='bmi_schema_'.substr(hash('sha256',$base),0,48);$q=$pdo->prepare('SELECT GET_LOCK(?,0)');$q->execute([$nombre]);
        if ((int)$q->fetchColumn() !== 1) { throw new RuntimeException('Otra operación de esquema de incidencias está en curso.'); }
        return $nombre;
    }
    private static function desbloquear(PDO $pdo, string $nombre): void
    {
        $q=$pdo->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$nombre]);
        if ((int)$q->fetchColumn() !== 1) { throw new RuntimeException('No se pudo confirmar la liberación del bloqueo de incidencias.'); }
    }
}
