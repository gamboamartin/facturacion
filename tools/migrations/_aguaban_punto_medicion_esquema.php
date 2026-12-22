<?php
declare(strict_types=1);

/** Describe el esquema que necesita el catálogo de puntos y la captura móvil. */
final class AguabanPuntoMedicionEsquema
{
    private const LEGADO = [
        'com_cliente' => ['id'],
        'adm_usuario' => ['id'],
        'aguaban_ruta' => ['id'],
        'aguaban_cat_anomalia' => ['id'],
        'aguaban_toma' => ['id', 'codigo_toma', 'tipo_punto', 'com_cliente_id', 'aguaban_medidor_id',
            'aguaban_ruta_id', 'secuencia_ruta', 'direccion_servicio', 'referencia_ubicacion', 'latitud',
            'longitud', 'status_servicio', 'status', 'usuario_alta_id', 'usuario_update_id', 'fecha_alta', 'fecha_update'],
        'aguaban_medidor' => ['id', 'fecha_update'],
        'aguaban_lectura' => ['id', 'uuid', 'aguaban_toma_id', 'lectura_anterior', 'fecha_lectura_campo', 'fecha_update'],
        'aguaban_lectura_evidencia' => ['id', 'uuid', 'aguaban_lectura_id', 'aguaban_lectura_uuid'],
    ];

    private const PUNTO = 'aguaban_punto_medicion';

    private const CREAR_PUNTOS = <<<'SQL'
        CREATE TABLE aguaban_punto_medicion (
            id BIGINT NOT NULL AUTO_INCREMENT,
            aguaban_toma_origen_id BIGINT DEFAULT NULL,
            codigo VARCHAR(32) NOT NULL,
            descripcion VARCHAR(150) NOT NULL,
            tipo_punto VARCHAR(20) NOT NULL,
            com_cliente_id BIGINT DEFAULT NULL,
            aguaban_ruta_id BIGINT DEFAULT NULL,
            secuencia_ruta INT UNSIGNED NOT NULL DEFAULT 0,
            direccion_servicio VARCHAR(255) DEFAULT NULL,
            referencia_ubicacion VARCHAR(255) DEFAULT NULL,
            latitud DECIMAL(10,8) DEFAULT NULL,
            longitud DECIMAL(11,8) DEFAULT NULL,
            status_servicio VARCHAR(20) NOT NULL DEFAULT 'activo',
            status VARCHAR(20) NOT NULL DEFAULT 'activo',
            usuario_alta_id BIGINT DEFAULT NULL,
            usuario_update_id BIGINT DEFAULT NULL,
            fecha_alta TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            fecha_update TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_aguaban_punto_codigo (codigo),
            UNIQUE KEY uq_aguaban_punto_toma (aguaban_toma_origen_id),
            KEY idx_aguaban_punto_ruta_secuencia (aguaban_ruta_id, secuencia_ruta),
            KEY idx_aguaban_punto_cliente (com_cliente_id),
            CONSTRAINT fk_aguaban_punto_toma FOREIGN KEY (aguaban_toma_origen_id) REFERENCES aguaban_toma (id),
            CONSTRAINT fk_aguaban_punto_cliente FOREIGN KEY (com_cliente_id) REFERENCES com_cliente (id),
            CONSTRAINT fk_aguaban_punto_ruta FOREIGN KEY (aguaban_ruta_id) REFERENCES aguaban_ruta (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL;

    private const COLUMNAS_PUNTO = [
        'id', 'aguaban_toma_origen_id', 'codigo', 'descripcion', 'tipo_punto', 'com_cliente_id',
        'aguaban_ruta_id', 'secuencia_ruta', 'direccion_servicio', 'referencia_ubicacion', 'latitud',
        'longitud', 'status_servicio', 'status', 'usuario_alta_id', 'usuario_update_id',
        'fecha_alta', 'fecha_update',
    ];

    private const COMPLEMENTOS = [
        'aguaban_medidor' => [
            'aguaban_punto_medicion_id' => ['BIGINT DEFAULT NULL', 'bigint', 'fk_aguaban_medidor_punto', self::PUNTO],
            'propietario' => ['VARCHAR(20) DEFAULT NULL', 'varchar(20)', null, null],
        ],
        'aguaban_lectura' => [
            'aguaban_punto_medicion_id' => ['BIGINT DEFAULT NULL', 'bigint', 'fk_aguaban_lectura_punto', self::PUNTO],
            'aguaban_medidor_id' => ['BIGINT DEFAULT NULL', 'bigint', 'fk_aguaban_lectura_medidor', 'aguaban_medidor'],
            'turno' => ['VARCHAR(20) DEFAULT NULL', 'varchar(20)', null, null],
            'fecha_programada' => ['DATE DEFAULT NULL', 'date', null, null],
        ],
    ];

    private const COLUMNAS_OPCIONALES = [
        'aguaban_toma_id' => 'BIGINT DEFAULT NULL',
        'lectura_anterior' => 'DECIMAL(12,3) DEFAULT NULL',
        'fecha_lectura_campo' => 'DATETIME DEFAULT NULL',
    ];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<string, array<string, array<string, string>>> */
    public function columnas(): array
    {
        $consulta = $this->pdo->query("SELECT c.TABLE_NAME, c.COLUMN_NAME, c.COLUMN_TYPE, c.IS_NULLABLE
            FROM information_schema.COLUMNS c JOIN information_schema.TABLES t
              ON t.TABLE_SCHEMA=c.TABLE_SCHEMA AND t.TABLE_NAME=c.TABLE_NAME
            WHERE c.TABLE_SCHEMA=DATABASE() AND t.ENGINE='InnoDB'");
        $tablas = [];
        foreach ($consulta->fetchAll(PDO::FETCH_ASSOC) as $columna) {
            $tablas[$columna['TABLE_NAME']][$columna['COLUMN_NAME']] = $columna;
        }
        foreach (self::LEGADO as $tabla => $requeridas) {
            self::exigeColumnas($tabla, $tablas[$tabla] ?? [], $requeridas);
        }
        if (isset($tablas[self::PUNTO])) {
            $this->validaPuntos($tablas[self::PUNTO]);
        }
        $this->validaIdentificadores($tablas);
        return $tablas;
    }

    /** @return list<string> */
    public function cambios(array $tablas): array
    {
        $cambios = isset($tablas[self::PUNTO]) ? [] : [self::CREAR_PUNTOS];
        foreach (self::COMPLEMENTOS as $tabla => $campos) {
            $clausulas = $this->complementos($tabla, $campos, $tablas[$tabla]);
            if ($tabla === 'aguaban_lectura') {
                array_push($clausulas, ...self::columnasOpcionales($tablas[$tabla]));
            }
            if ($clausulas !== []) {
                $cambios[] = "ALTER TABLE $tabla\n    " . implode(",\n    ", $clausulas);
            }
        }
        return $cambios;
    }

    private function complementos(string $tabla, array $definiciones, array $columnas): array
    {
        $cambios = [];
        foreach ($definiciones as $columna => [$ddl, $tipo, $fk, $destino]) {
            if (!isset($columnas[$columna])) {
                $cambios[] = "ADD COLUMN $columna $ddl";
            } else {
                self::exigeTipo($tabla, $columna, $columnas[$columna], $tipo, true);
            }
            if ($fk !== null && !$this->tieneRelacion($tabla, $columna, $destino)) {
                $cambios[] = "ADD CONSTRAINT $fk FOREIGN KEY ($columna) REFERENCES $destino (id)";
            }
        }
        return $cambios;
    }

    private static function columnasOpcionales(array $columnas): array
    {
        $cambios = [];
        foreach (self::COLUMNAS_OPCIONALES as $columna => $ddl) {
            self::exigeTipo('aguaban_lectura', $columna, $columnas[$columna], explode(' ', $ddl)[0], false);
            if ($columnas[$columna]['IS_NULLABLE'] === 'NO') {
                $cambios[] = "MODIFY COLUMN $columna $ddl";
            }
        }
        return $cambios;
    }

    private function validaPuntos(array $columnas): void
    {
        self::exigeColumnas(self::PUNTO, $columnas, self::COLUMNAS_PUNTO);
        self::exigeTipo(self::PUNTO, 'id', $columnas['id'], 'bigint', false);
        self::exigeTipo(self::PUNTO, 'aguaban_toma_origen_id', $columnas['aguaban_toma_origen_id'], 'bigint', true);
        $this->exigeUnico(self::PUNTO, 'codigo');
        $this->exigeUnico(self::PUNTO, 'aguaban_toma_origen_id');
        $this->exigeRelacion(self::PUNTO, 'aguaban_toma_origen_id', 'aguaban_toma');
        $this->exigeRelacion(self::PUNTO, 'com_cliente_id', 'com_cliente');
        $this->exigeRelacion(self::PUNTO, 'aguaban_ruta_id', 'aguaban_ruta');
    }

    private function validaIdentificadores(array $tablas): void
    {
        foreach (self::LEGADO as $tabla => $_) {
            self::exigeTipo($tabla, 'id', $tablas[$tabla]['id'], 'bigint', false);
        }
        $this->exigeUnico('aguaban_medidor', 'id');
        $this->exigeUnico('aguaban_toma', 'codigo_toma');
        $this->exigeUnico('aguaban_lectura', 'uuid');
    }

    private static function exigeColumnas(string $tabla, array $columnas, array $requeridas): void
    {
        $faltantes = array_diff($requeridas, array_keys($columnas));
        if ($faltantes !== []) {
            throw new RuntimeException("Esquema InnoDB incompatible en $tabla. Faltan: " . implode(', ', $faltantes));
        }
    }

    private static function exigeTipo(string $tabla, string $nombre, array $columna, string $tipo, bool $nulo): void
    {
        // MariaDB conserva el ancho de presentación de BIGINT y MySQL 8 lo omite.
        $actual = preg_replace('/^bigint\(\d+\)$/', 'bigint', $columna['COLUMN_TYPE']);
        if ($actual !== strtolower($tipo) || ($nulo && $columna['IS_NULLABLE'] !== 'YES')) {
            throw new RuntimeException("Columna incompatible para la migración: $tabla.$nombre.");
        }
    }

    private function exigeUnico(string $tabla, string $columna): void
    {
        $sql = "SELECT INDEX_NAME FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND NON_UNIQUE=0
            GROUP BY INDEX_NAME
            HAVING COUNT(*)=1 AND SUM(COLUMN_NAME=? AND SUB_PART IS NULL)=1";
        $consulta = $this->pdo->prepare($sql);
        $consulta->execute([$tabla, $columna]);
        if ($consulta->fetchColumn() === false) {
            throw new RuntimeException("Falta una clave única para $tabla.$columna.");
        }
    }

    private function exigeRelacion(string $tabla, string $columna, string $referencia): void
    {
        if (!$this->tieneRelacion($tabla, $columna, $referencia)) {
            throw new RuntimeException("Falta la relación requerida para $tabla.$columna.");
        }
    }

    private function tieneRelacion(string $tabla, string $columna, string $referencia): bool
    {
        $sql = "SELECT k.REFERENCED_TABLE_NAME, k.REFERENCED_COLUMN_NAME, k.REFERENCED_TABLE_SCHEMA=DATABASE() AS es_local
            FROM information_schema.KEY_COLUMN_USAGE k
            WHERE k.TABLE_SCHEMA=DATABASE() AND k.TABLE_NAME=? AND k.COLUMN_NAME=?
              AND k.REFERENCED_TABLE_NAME IS NOT NULL";
        $consulta = $this->pdo->prepare($sql);
        $consulta->execute([$tabla, $columna]);
        $resultados = $consulta->fetchAll(PDO::FETCH_ASSOC);
        if ($resultados === []) {
            return false;
        }
        if (count($resultados) !== 1 || !self::relacionCoincide($resultados[0], $referencia)) {
            throw new RuntimeException("Relación existente incompatible para $tabla.$columna.");
        }
        return true;
    }

    private static function relacionCoincide(array $fila, string $referencia): bool
    {
        return $fila['REFERENCED_TABLE_NAME'] === $referencia
            && $fila['REFERENCED_COLUMN_NAME'] === 'id'
            && (int)$fila['es_local'] === 1;
    }
}
