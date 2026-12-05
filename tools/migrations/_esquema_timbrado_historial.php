<?php
declare(strict_types=1);

/** Verificación explícita de DDL; jamás crea ni repara tablas durante una solicitud fiscal. */
final class EsquemaTimbradoHistorial
{
    public static function validar(PDO $pdo): void
    {
        $q = $pdo->query("SELECT ENGINE,TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='fc_timbrado_historial'");
        $tabla = $q->fetch(PDO::FETCH_ASSOC);
        if (!$tabla || strcasecmp($tabla['ENGINE'], 'InnoDB') !== 0 || $tabla['TABLE_TYPE'] !== 'BASE TABLE') {
            throw new RuntimeException('El historial de timbrado requiere una tabla InnoDB.');
        }
        $tipos = ['id'=>'bigint','factura_id'=>'bigint','intento'=>'char(32)','evento'=>'varchar(32)','estado'=>'varchar(24)',
            'uuid'=>'varchar(64)','codigo'=>'varchar(64)','mensaje'=>'varchar(500)','confirmado_no_emitido'=>'tinyint unsigned',
            'codigo_pac'=>'varchar(64)','huella_respuesta'=>'char(64)','usuario_id'=>'bigint','fecha_alta'=>'timestamp'];
        $columnas = $pdo->query('SHOW COLUMNS FROM fc_timbrado_historial')->fetchAll(PDO::FETCH_ASSOC);
        if (array_column($columnas, 'Field') !== array_keys($tipos)) {
            throw new RuntimeException('Las columnas del historial no coinciden con la migración.');
        }
        foreach ($columnas as $columna) {
            $tipo = preg_replace('/^(bigint|tinyint)\([0-9]+\)/', '$1', strtolower($columna['Type']));
            if ($tipo !== $tipos[$columna['Field']] || $columna['Null'] !== 'NO') {
                throw new RuntimeException('Los tipos del historial no coinciden con la migración.');
            }
            if ($columna['Field'] === 'id' && !str_contains(strtolower($columna['Extra']), 'auto_increment')) {
                throw new RuntimeException('El historial requiere identidad autoincremental.');
            }
            if (in_array($columna['Field'], ['confirmado_no_emitido', 'usuario_id'], true) && (string)$columna['Default'] !== '0') {
                throw new RuntimeException('La auditoría requiere valores iniciales seguros.');
            }
            if ($columna['Field'] === 'fecha_alta'
                && strtoupper(str_replace('()', '', (string)$columna['Default'])) !== 'CURRENT_TIMESTAMP') {
                throw new RuntimeException('El historial requiere su fecha de registro.');
            }
        }
        $indices = [];
        foreach ($pdo->query('SHOW INDEX FROM fc_timbrado_historial')->fetchAll(PDO::FETCH_ASSOC) as $indice) {
            if ($indice['Sub_part'] !== null) {
                continue;
            }
            $indices[$indice['Key_name']][(int)$indice['Seq_in_index']] = $indice['Column_name'];
        }
        foreach ($indices as &$campos) {
            ksort($campos);
            $campos = array_values($campos);
        }
        unset($campos);
        if (($indices['PRIMARY'] ?? null) !== ['id'] || !in_array(['factura_id','intento','id'], $indices, true)) {
            throw new RuntimeException('Faltan índices del historial de timbrado.');
        }
    }
}
