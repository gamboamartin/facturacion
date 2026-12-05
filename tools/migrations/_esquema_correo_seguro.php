<?php

declare (strict_types=1);
/** Validación sin DDL implícito ni cambios de permisos. */
final class EsquemaCorreoSeguro
{
    public static function validar(PDO $pdo): void
    {
        $comunes = ['receptor_id' => 'bigint', 'intento' => 'char(32)', 'estado' => 'varchar(24)', 'codigo' => 'varchar(48)', 'codigo_smtp' => 'varchar(3)', 'usuario_id' => 'bigint', 'fecha_alta' => 'timestamp'];
        $esperadas = ['fc_correo_intento' => ['receptor_id' => 'bigint', 'mensaje_id' => 'bigint', 'entidad' => 'varchar(32)', 'registro_id' => 'bigint', 'intento' => 'char(32)', 'estado' => 'varchar(24)', 'codigo' => 'varchar(48)', 'codigo_smtp' => 'varchar(3)', 'usuario_id' => 'bigint', 'fecha_alta' => 'timestamp', 'fecha_update' => 'timestamp'], 'fc_correo_evento' => ['id' => 'bigint'] + $comunes];
        foreach ($esperadas as $tabla => $tipos) {
            $q = $pdo->prepare('SELECT ENGINE,TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
            $q->execute([$tabla]);
            $t = $q->fetch(PDO::FETCH_ASSOC);
            if (!$t || strcasecmp($t['ENGINE'], 'InnoDB') !== 0 || $t['TABLE_TYPE'] !== 'BASE TABLE') {
                throw new RuntimeException('Falta instalar el esquema InnoDB de correo seguro.');
            }
            $cols = $pdo->query('SHOW COLUMNS FROM ' . $tabla)->fetchAll(PDO::FETCH_ASSOC);
            if (array_column($cols, 'Field') !== array_keys($tipos)) {
                throw new RuntimeException('El esquema de correo seguro no coincide con la migración.');
            }
            foreach ($cols as $c) {
                $tipo = preg_replace('/^(bigint|int)\([0-9]+\)/', '$1', strtolower($c['Type']));
                if ($tipo !== $tipos[$c['Field']] || $c['Null'] !== 'NO') {
                    throw new RuntimeException('Tipos de correo seguro incompatibles.');
                }
                if (str_starts_with($c['Field'], 'fecha_') && strtoupper(str_replace('()', '', (string) $c['Default'])) !== 'CURRENT_TIMESTAMP') {
                    throw new RuntimeException('Tiempos de correo seguro incompatibles.');
                }
                if ($c['Field'] === 'fecha_update' && !str_contains(strtoupper($c['Extra']), 'ON UPDATE CURRENT_TIMESTAMP')) {
                    throw new RuntimeException('Falta actualización del tiempo de correo.');
                }
                if ($c['Field'] === 'id' && !str_contains(strtolower($c['Extra']), 'auto_increment')) {
                    throw new RuntimeException('Falta el identificador de eventos de correo.');
                }
            }
            $todos = $pdo->query('SHOW INDEX FROM ' . $tabla)->fetchAll(PDO::FETCH_ASSOC);
            $secundarios = [];
            foreach ($todos as $i) {
                if ($i['Sub_part'] === null && $i['Index_type'] === 'BTREE') {
                    $secundarios[$i['Key_name']][(int) $i['Seq_in_index']] = $i['Column_name'];
                }
            }
            foreach ($secundarios as &$campos) {
                ksort($campos);
                $campos = array_values($campos);
            }
            unset($campos);
            $esperado = $tabla === 'fc_correo_intento' ? ['entidad', 'registro_id', 'estado'] : ['receptor_id', 'id'];
            if (!in_array($esperado, $secundarios, true)) {
                throw new RuntimeException('Falta el índice de consulta del correo seguro.');
            }
            $indices = [];
            foreach ($todos as $i) {
                if ((int) $i['Non_unique'] === 0 && $i['Sub_part'] === null) {
                    $indices[$i['Key_name']][(int) $i['Seq_in_index']] = $i['Column_name'];
                }
            }
            foreach ($indices as &$campos) {
                ksort($campos);
                $campos = array_values($campos);
            }
            unset($campos);
            if (($indices['PRIMARY'] ?? []) !== ($tabla === 'fc_correo_intento' ? ['receptor_id'] : ['id'])) {
                throw new RuntimeException('Clave primaria de correo incompatible.');
            }
            if ($tabla === 'fc_correo_intento' && !in_array(['intento'], $indices, true)) {
                throw new RuntimeException('Falta unicidad del intento de correo.');
            }
        }
    }
}
