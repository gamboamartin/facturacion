<?php
declare(strict_types=1);

namespace gamboamartin\errores {
    class errores
    {
        public static bool $error = false;

        public function error(string $mensaje, mixed $data = []): array
        {
            self::$error = true;
            return ['error' => 1, 'mensaje' => $mensaje, 'data' => $data];
        }
    }
}

namespace base_movil\v1\src {
    class app_sesion
    {
        public function __construct(\PDO $link) {}

        public function valida_token(): array
        {
            return \SyncFixture::$claims;
        }

        public function usuario_para_modelos(int $usuario_id): void
        {
            if (!isset($_SESSION['usuario_id'])) {
                $_SESSION['usuario_id'] = $usuario_id;
            }
        }
    }
}

namespace gamboamartin\facturacion\models {
    class aguaban_lectura
    {
        public array $registro = [];
        public array $campos_tabla = [];
        public static array $altas = [];

        public function __construct(\PDO $link) {}

        public function alta_bd(): object
        {
            self::$altas[] = $this->registro;
            return (object) ['registro_id' => 50];
        }
    }

    class aguaban_lectura_evidencia
    {
        public array $registro = [];
        public array $campos_tabla = [];
        public static int $altas = 0;

        public function __construct(\PDO $link) {}

        public function alta_bd(): object
        {
            self::$altas++;
            return (object) ['registro_id' => 80];
        }
    }
}

namespace base_movil\v1\proyectos\aguaban {
    function file_get_contents(string $ruta): string
    {
        if ($ruta !== 'php://input') {
            throw new \RuntimeException('Ruta de entrada no prevista');
        }
        return \SyncFixture::$body;
    }
}

namespace {
    final class SyncFixture
    {
        public static string $body = '';
        public static array $claims = ['sub' => 7];
    }

    final class SyncPDO extends PDO
    {
        public bool $activo = true;
        public bool $adminActual = false;
        public bool $guardAdmin = false;
        public array $punto = ['id' => 10, 'codigo' => 'PUNTO-QA', 'tipo_punto' => 'toma', 'status' => 'activo'];
        public array $ruta = ['adm_usuario_id' => 7, 'status' => 'activo'];
        public array $medidores = [
            20 => ['id' => 20, 'aguaban_punto_medicion_id' => 10, 'status' => 'activo'],
            21 => ['id' => 21, 'aguaban_punto_medicion_id' => 10, 'status' => 'activo'],
        ];
        public array $lectura = [];
        public array $evidencia = [];
        public array $sql = [];
        public array $parametros = [];
        public bool $tx = true;
        public int $commits = 0;
        public int $rollbacks = 0;
        public bool $cierresInstalados = false;
        public bool $periodoCerrado = false;

        public function __construct() {}

        public function prepare(string $query, array $options = []): PDOStatement|false
        {
            $sql = preg_replace('/\s+/', ' ', trim($query));
            $this->sql[] = $sql;
            return new SyncStatement($this, $sql);
        }

        public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
        {
            if (!str_contains($query, 'information_schema.TABLES')) {
                throw new RuntimeException('Consulta directa no prevista.');
            }
            return new SyncStatement($this, 'CATALOGO_DE_CIERRES');
        }

        public function inTransaction(): bool
        {
            return $this->tx;
        }

        public function beginTransaction(): bool
        {
            $this->tx = true;
            return true;
        }

        public function commit(): bool
        {
            $this->tx = false;
            $this->commits++;
            return true;
        }

        public function rollBack(): bool
        {
            $this->tx = false;
            $this->rollbacks++;
            return true;
        }

        public function filas(string $sql, array $parametros): array
        {
            if ($sql === 'CATALOGO_DE_CIERRES') {
                return [['cantidad' => (int)$this->cierresInstalados]];
            }
            if (str_contains($sql, 'FROM aguaban_medicion_cierre')) {
                return $this->periodoCerrado ? [['id' => 81]] : [];
            }
            if (str_contains($sql, 'SELECT DISTINCT a.descripcion')) {
                return $this->guardAdmin ? [['descripcion' => 'modifica_bd']] : [];
            }
            if (str_contains($sql, 'SELECT ag.id')) {
                return $this->adminActual ? [['id' => 1]] : [];
            }
            if (str_contains($sql, 'SELECT u.id FROM')) {
                return $this->activo ? [['id' => 7]] : [];
            }
            if (str_contains($sql, 'FROM aguaban_punto_medicion p')) {
                if ($this->punto === [] || $this->punto['id'] !== $parametros[0] ||
                    $this->punto['status'] !== 'activo' ||
                    !in_array($this->punto['tipo_punto'], ['toma', 'cisterna', 'pozo'], true) ||
                    in_array($this->punto['codigo'], ['SIN_PUNTO', 'POR_DEFINIR'], true)) {
                    return [];
                }
                if (str_contains($sql, 'JOIN aguaban_ruta') && $this->ruta['status'] !== 'activo') {
                    return [];
                }
                return [$this->punto];
            }
            if (str_contains($sql, 'FROM aguaban_medidor m')) {
                [$medidor_id, $punto_id] = $parametros;
                $medidor = $this->medidores[$medidor_id] ?? null;
                if ($medidor === null || $medidor['status'] !== 'activo' ||
                    $medidor['aguaban_punto_medicion_id'] !== $punto_id) {
                    return [];
                }
                return [$medidor];
            }
            if (str_contains($sql, 'FROM aguaban_lectura_evidencia')) {
                return $this->evidencia === [] ? [] : [$this->evidencia];
            }
            if (str_contains($sql, 'FROM aguaban_lectura WHERE')) {
                return $this->lectura === [] ? [] : [$this->lectura];
            }
            throw new RuntimeException('Consulta no prevista en el doble de sincronización');
        }
    }

    final class SyncStatement extends PDOStatement
    {
        private array $parametros = [];

        public function __construct(private SyncPDO $pdo, private string $sql) {}

        public function execute(?array $params = null): bool
        {
            $this->parametros = $params ?? [];
            $this->pdo->parametros[] = $this->parametros;
            return true;
        }

        public function fetchColumn(int $column = 0): mixed
        {
            $fila = $this->pdo->filas($this->sql, $this->parametros)[0] ?? [];
            return array_values($fila)[$column] ?? false;
        }

        public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
        {
            $filas = $this->pdo->filas($this->sql, $this->parametros);
            return $mode === PDO::FETCH_COLUMN ? array_column($filas, 'descripcion') : $filas;
        }
    }
}
