<?php
declare(strict_types=1);

/** Impide dos medidores operativos del mismo propietario en un punto. */
final class AguabanMedidorRolesMigracion
{
    private const INDICE = 'uq_aguaban_medidor_punto_propietario_activo';
    private const ROL_ACTIVO = "CASE
        WHEN status = 'activo' AND LOWER(TRIM(propietario)) = 'aguaban' THEN 'aguaban'
        WHEN status = 'activo' AND LOWER(TRIM(propietario)) = 'cliente' THEN 'cliente'
        ELSE NULL END";

    public static function ejecutar(PDO $pdo, string $base, string $modo = 'plan'): array
    {
        if (!in_array($modo, ['plan', 'apply', 'revert'], true)) {
            throw new InvalidArgumentException('Modo de migración de roles desconocido.');
        }
        if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== $base || $pdo->inTransaction()) {
            throw new RuntimeException('Abre una conexión exclusiva a la base objetivo sin transacción activa.');
        }

        if ($modo === 'plan') {
            return self::resultado($pdo, $base, $modo);
        }

        self::bloqueo($pdo, $base, true);
        try {
            return self::resultado($pdo, $base, $modo);
        } finally {
            self::bloqueo($pdo, $base, false);
        }
    }

    private static function resultado(PDO $pdo, string $base, string $modo): array
    {
        self::validaEsquema($pdo);
        $instalado = self::indiceInstalado($pdo);
        $cambios = [];
        if ($modo === 'revert' && $instalado) {
            $pdo->exec('ALTER TABLE aguaban_medidor DROP INDEX ' . self::INDICE);
            $cambios[] = 'indice_eliminado';
        }
        if ($modo !== 'revert' && !$instalado) {
            self::compruebaDuplicados($pdo);
            $cambios[] = match ($modo) {
                'apply' => self::instala($pdo),
                default => 'indice_pendiente',
            };
        }

        return [
            'base' => $base,
            'modo' => $modo,
            'indice' => self::INDICE,
            'instalado' => self::indiceInstalado($pdo),
            'cambios' => $cambios,
        ];
    }

    private static function validaEsquema(PDO $pdo): void
    {
        $columnas = $pdo->query("SELECT c.COLUMN_NAME, c.DATA_TYPE
            FROM information_schema.COLUMNS c JOIN information_schema.TABLES t
              ON t.TABLE_SCHEMA = c.TABLE_SCHEMA AND t.TABLE_NAME = c.TABLE_NAME
            WHERE c.TABLE_SCHEMA = DATABASE() AND c.TABLE_NAME = 'aguaban_medidor' AND t.ENGINE = 'InnoDB'
              AND c.COLUMN_NAME IN ('aguaban_punto_medicion_id', 'status', 'propietario')"
        )->fetchAll(PDO::FETCH_KEY_PAIR);
        if (count($columnas) !== 3 || ($columnas['aguaban_punto_medicion_id'] ?? null) !== 'bigint'
            || ($columnas['status'] ?? null) !== 'varchar' || ($columnas['propietario'] ?? null) !== 'varchar') {
            throw new RuntimeException('Aplica primero la migración de puntos de medición y verifica su esquema.');
        }
    }

    private static function indiceInstalado(PDO $pdo): bool
    {
        $consulta = $pdo->prepare("SELECT COLUMN_NAME, NON_UNIQUE, SUB_PART, EXPRESSION
            FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'aguaban_medidor' AND INDEX_NAME = ?
            ORDER BY SEQ_IN_INDEX");
        $consulta->execute([self::INDICE]);
        $partes = $consulta->fetchAll(PDO::FETCH_ASSOC);
        if ($partes === []) {
            return false;
        }
        if (!self::indiceCoincide($partes)) {
            throw new RuntimeException('Existe un índice incompatible con el nombre ' . self::INDICE . '.');
        }
        return true;
    }

    private static function indiceCoincide(array $partes): bool
    {
        return count($partes) === 2
            && $partes[0]['COLUMN_NAME'] === null
            && $partes[1]['COLUMN_NAME'] === 'aguaban_punto_medicion_id'
            && (int)$partes[0]['NON_UNIQUE'] === 0
            && $partes[0]['SUB_PART'] === null
            && $partes[1]['SUB_PART'] === null
            && self::normaliza($partes[0]['EXPRESSION'] ?? '') === self::normaliza(self::ROL_ACTIVO);
    }

    private static function normaliza(string $expresion): string
    {
        // MySQL escapa los literales y agrega paréntesis, acentos graves y prefijos de carácter.
        $expresion = str_replace("\\'", "'", $expresion);
        return preg_replace('/[\s\x60()]+|_utf8mb[34]/', '', strtolower($expresion));
    }

    private static function compruebaDuplicados(PDO $pdo): void
    {
        $rol = self::ROL_ACTIVO;
        $duplicado = $pdo->query("SELECT aguaban_punto_medicion_id AS punto, ($rol) AS rol, COUNT(*) AS medidores
            FROM aguaban_medidor WHERE aguaban_punto_medicion_id IS NOT NULL
            GROUP BY aguaban_punto_medicion_id, rol HAVING rol IS NOT NULL AND COUNT(*) > 1
            ORDER BY punto, rol LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        if (is_array($duplicado)) {
            throw new RuntimeException(sprintf(
                'El punto %s tiene %s medidores activos de propietario %s. Resuelve la asignación antes de migrar.',
                $duplicado['punto'],
                $duplicado['medidores'],
                $duplicado['rol']
            ));
        }
    }

    private static function instala(PDO $pdo): string
    {
        $rol = self::ROL_ACTIVO;
        $indice = self::INDICE;
        try {
            // La expresión va primero para conservar el índice implícito de la clave foránea de punto.
            $pdo->exec("ALTER TABLE aguaban_medidor ADD UNIQUE INDEX $indice (($rol), aguaban_punto_medicion_id)");
        } catch (PDOException $error) {
            if ((int)($error->errorInfo[1] ?? 0) === 1062) {
                self::compruebaDuplicados($pdo);
            }
            throw $error;
        }
        return 'indice_creado';
    }

    private static function bloqueo(PDO $pdo, string $base, bool $obtener): void
    {
        $sql = $obtener ? 'SELECT GET_LOCK(?, 5)' : 'SELECT RELEASE_LOCK(?)';
        $consulta = $pdo->prepare($sql);
        $consulta->execute(['aguaban_medidor_roles:' . $base]);
        if ((int)$consulta->fetchColumn() !== 1 && $obtener) {
            throw new RuntimeException('Ya hay una migración de roles ejecutándose.');
        }
    }
}
