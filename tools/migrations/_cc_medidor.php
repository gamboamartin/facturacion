<?php
declare(strict_types=1);

/** Alinea el nombre de la FK con el contrato del ORM, conservando las referencias existentes. */
final class CcMedidorMigracion
{
    private const LEGADA = 'tipo_medidor_id';
    private const CANONICA = 'cc_tipo_medidor_id';

    public static function ejecutar(PDO $pdo, string $base, string $modo = 'plan'): array
    {
        if (!in_array($modo, ['plan', 'apply', 'revert'], true)) {
            throw new InvalidArgumentException('Modo de migración desconocido.');
        }
        if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== $base || $pdo->inTransaction()) {
            throw new RuntimeException('Usa la base objetivo con una conexión sin transacción activa.');
        }
        if ($modo === 'plan') {
            return self::resultado($pdo, $modo);
        }

        $llave = 'cc_medidor:' . sha1($base);
        $bloqueo = $pdo->prepare('SELECT GET_LOCK(?, 5)');
        $bloqueo->execute([$llave]);
        if ((int)$bloqueo->fetchColumn() !== 1) {
            throw new RuntimeException('La migración del catálogo está ocupada.');
        }
        try {
            return self::resultado($pdo, $modo);
        } finally {
            $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$llave]);
        }
    }

    private static function resultado(PDO $pdo, string $modo): array
    {
        $origen = self::columna($pdo);
        $destino = $modo === 'revert' ? self::LEGADA : self::CANONICA;
        $antes = self::relacion($pdo, $origen);
        $pendiente = $origen !== $destino;
        $aplicado = $pendiente && $modo !== 'plan';
        if ($aplicado) {
            // Ambos nombres proceden exclusivamente de las constantes de esta clase.
            $pdo->exec("ALTER TABLE cc_medidor RENAME COLUMN $origen TO $destino");
            if (self::columna($pdo) !== $destino || self::relacion($pdo, $destino) !== $antes) {
                throw new RuntimeException('Verifica la relación y el índice de medidores antes de continuar.');
            }
        }
        return [
            'modo' => $modo, 'origen' => $origen, 'destino' => $destino,
            'pendiente' => $pendiente && !$aplicado, 'aplicado' => $aplicado,
            'relacion' => $antes,
        ];
    }

    private static function columna(PDO $pdo): string
    {
        $filas = $pdo->query("SELECT c.COLUMN_NAME, IF(c.IS_NULLABLE='NO', c.COLUMN_TYPE, NULL)
            FROM information_schema.COLUMNS c
            JOIN information_schema.TABLES t ON t.TABLE_SCHEMA=c.TABLE_SCHEMA AND t.TABLE_NAME=c.TABLE_NAME
            WHERE c.TABLE_SCHEMA=DATABASE() AND t.ENGINE='InnoDB'
              AND ((c.TABLE_NAME='cc_medidor' AND c.COLUMN_NAME IN ('tipo_medidor_id','cc_tipo_medidor_id'))
                OR (c.TABLE_NAME='cc_tipo_medidor' AND c.COLUMN_NAME='id' AND c.COLUMN_KEY='PRI'))"
        )->fetchAll(PDO::FETCH_KEY_PAIR);
        $columna = isset($filas[self::CANONICA]) ? self::CANONICA : self::LEGADA;
        if (count($filas) !== 2 || !isset($filas[$columna], $filas['id'])
            || !in_array($filas['id'], ['int', 'bigint'], true) || $filas[$columna] !== $filas['id']) {
            throw new RuntimeException('El catálogo requiere una sola columna de tipo compatible con la clave primaria.');
        }
        return $columna;
    }

    private static function relacion(PDO $pdo, string $columna): array
    {
        $consulta = $pdo->prepare("SELECT k.CONSTRAINT_NAME, r.UPDATE_RULE, r.DELETE_RULE
            FROM information_schema.KEY_COLUMN_USAGE k
            JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA=k.CONSTRAINT_SCHEMA
              AND r.TABLE_NAME=k.TABLE_NAME AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME
            WHERE k.TABLE_SCHEMA=DATABASE() AND k.TABLE_NAME='cc_medidor' AND k.COLUMN_NAME=?
              AND k.REFERENCED_TABLE_SCHEMA=DATABASE() AND k.REFERENCED_TABLE_NAME='cc_tipo_medidor'
              AND k.REFERENCED_COLUMN_NAME='id' AND r.DELETE_RULE='RESTRICT' AND r.UPDATE_RULE='RESTRICT'");
        $consulta->execute([$columna]);
        $llaves = $consulta->fetchAll(PDO::FETCH_ASSOC);
        $indice = $pdo->prepare("SELECT INDEX_NAME FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='cc_medidor' AND COLUMN_NAME=? AND SEQ_IN_INDEX=1
            ORDER BY INDEX_NAME");
        $indice->execute([$columna]);
        $indices = $indice->fetchAll(PDO::FETCH_COLUMN);
        if (count($llaves) !== 1 || !$indices) {
            throw new RuntimeException('Falta una relación restrictiva única o su índice en cc_medidor.');
        }
        return ['fk' => $llaves[0]['CONSTRAINT_NAME'], 'indices' => $indices];
    }
}
