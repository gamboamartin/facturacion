<?php
declare(strict_types=1);

namespace gamboamartin\errores {
    final class errores
    {
        public static bool $error = false;
    }
}

namespace gamboamartin\validacion {
    final class validacion
    {
        public function rfc(string $txt): bool
        {
            return preg_match('/\A[A-Z]{3,4}[0-9]{6}[A-Z0-9]{3}\z/D', $txt) === 1;
        }

        public function valida_pattern(string $clave, string $valor): bool
        {
            return $clave === 'telefono_mx' && preg_match('/\A[1-9][0-9]{9}\z/D', $valor) === 1;
        }
    }
}

namespace gamboamartin\cat_sat\models {
    final class _validacion
    {
        public function valida_conf_tipo_persona(\PDO $link, array $registro): bool
        {
            return $registro['cat_sat_tipo_persona_id'] !== 17;
        }

        public function valida_metodo_pago(\PDO $link, array $registro): bool
        {
            return true;
        }
    }
}

namespace gamboamartin\facturacion\models {
    final class com_cliente
    {
        public array $campos_tabla = ['nombre_comercial'];
        public array $campos_obligatorios = ['telefono', 'cat_sat_regimen_fiscal_id'];

        public function __construct(\PDO $link)
        {
        }
    }

    final class _cliente_lectura_api
    {
        public function __construct(\PDO $link, private readonly int $grupo, int $usuario)
        {
        }

        public function registroVisible(int $id): array
        {
            if ($id !== 41) {
                throw new _cliente_error_api('No encontrado.', 404, 'CLIENTE_NO_ENCONTRADO');
            }
            return ['id' => $id, 'razon_social' => 'CLIENTE QA', 'telefono' => '5512345678', 'rfc' => 'TST010101QA1'];
        }

        public function duplicados(string $rfc, ?int $id = null): array
        {
            return $this->grupo === 2 && $rfc === 'DUP010101QA1'
                ? [['id' => 92, 'razon_social' => 'COINCIDENCIA QA', 'status' => 'inactivo']] : [];
        }
    }

    final class _cliente_version_api
    {
        public static function desde(array $registro, \PDO $link): string
        {
            return str_repeat('a', 64);
        }

        public static function verifica(string $actual, string $version): void
        {
            if ($actual !== $version) {
                throw new _cliente_error_api('Cliente desactualizado.', 412, 'VERSION_DESACTUALIZADA');
            }
        }
    }
}

namespace Pruebas\ClientesValidacion {
    use LogicException;
    use PDO;
    use PDOStatement;

    final class Conexion extends PDO
    {
        public function __construct()
        {
        }

        public function prepare(string $query, array $options = []): PDOStatement
        {
            if (!str_starts_with($query, 'SELECT ')) {
                throw new LogicException('La validación no puede escribir en la base.');
            }
            return new Sentencia($query);
        }

        public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement
        {
            return $this->prepare($query);
        }

        public function exec(string $statement): int|false
        {
            throw new LogicException('La validación no puede escribir en la base.');
        }
    }

    final class Sentencia extends PDOStatement
    {
        private array $params = [];

        public function __construct(private readonly string $sql)
        {
        }

        public function execute(?array $params = null): bool
        {
            $this->params = $params ?? [];
            return true;
        }

        public function fetchColumn(int $column = 0): mixed
        {
            return match (true) {
                str_contains($this->sql, 'FROM adm_usuario') => $this->params[0] === 4 ? 1 : false,
                str_contains($this->sql, 'FROM adm_accion_grupo') => in_array($this->params[0], [1, 2, 3], true) ? 1 : false,
                str_contains($this->sql, 'FROM com_cliente') => $this->params[0] === 'DUP010101QA1' ? 1 : false,
                default => throw new LogicException('Consulta de prueba no reconocida.'),
            };
        }

        public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
        {
            return match (true) {
                str_contains($this->sql, 'AS catalogo') => array_map(
                    static fn(string $catalogo): array => ['catalogo'=>$catalogo, 'id'=>1],
                    ['cat_sat_regimen_fiscal', 'cat_sat_moneda', 'cat_sat_forma_pago', 'cat_sat_metodo_pago',
                        'cat_sat_uso_cfdi', 'cat_sat_tipo_de_comprobante', 'com_tipo_cliente', 'dp_calle_pertenece']
                ),
                str_contains($this->sql, 'WHERE NOT EXISTS') => [],
                str_contains($this->sql, 'FROM dp_cp') => $this->params[0] === '01000' ? [7] : [],
                str_contains($this->sql, 'FROM cat_sat_tipo_persona') => [1],
                default => throw new LogicException('Consulta de prueba no reconocida.'),
            };
        }
    }
}
