<?php
declare(strict_types=1);

namespace ClientesEscrituraQA {
    use PDO;
    use PDOStatement;
    use RuntimeException;

    final class Conexion extends PDO
    {
        public array $acciones = ['elimina_bd', 'status', 'modifica_bd', 'correo', 'guarda_correo_bd', 'lista'];
        public array $cliente = ['id' => 17, 'status' => 'activo', 'razon_social' => 'Cliente QA',
            'telefono' => '5555555555', 'numero_interior' => 'B'];
        public array $escrituras = [];
        public array $vinculos = [];
        public bool $esquemaCompleto = true;

        public function __construct()
        {
        }

        public function inTransaction(): bool
        {
            return true;
        }

        public function prepare(string $query, array $options = []): PDOStatement|false
        {
            return new Consulta($this, $query);
        }

        public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
        {
            return new Consulta($this, $query);
        }
    }

    final class Consulta extends PDOStatement
    {
        private array $params = [];

        public function __construct(private readonly Conexion $db, private readonly string $sql)
        {
        }

        public function execute(?array $params = null): bool
        {
            $this->params = $params ?? [];
            return true;
        }

        public function fetchColumn(int $column = 0): mixed
        {
            if (str_contains($this->sql, 'FROM adm_usuario')) {
                return $this->params === [7, 3] ? 1 : false;
            }
            if (str_contains($this->sql, 'FROM adm_accion_grupo')) {
                return $this->params[0] === 3 && $this->params[1] === 'com_cliente'
                    && in_array($this->params[2], $this->db->acciones, true) ? 1 : false;
            }
            if (preg_match('/SELECT 1 FROM `([a-z_]+)` WHERE /', $this->sql, $m)) {
                if ($this->params !== [17]) {
                    throw new RuntimeException('El filtro debe usar el ID enlazado del cliente de prueba');
                }
                return isset($this->db->vinculos[$m[1]]) ? 1 : false;
            }
            throw new RuntimeException('Consulta inesperada en la prueba de escritura');
        }

        public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
        {
            if (!str_contains($this->sql, 'information_schema.COLUMNS')) {
                throw new RuntimeException('Consulta inesperada en la prueba de relaciones');
            }
            if (!$this->db->esquemaCompleto) {
                return [];
            }
            $relaciones = [
                'com_sucursal' => 'com_cliente_id', 'com_email_cte' => 'com_cliente_id',
                'com_cliente_documento' => 'com_cliente_id', 'com_rel_prospecto_cte' => 'com_cliente_id',
                'fc_factura' => 'com_sucursal_id', 'fc_nota_credito' => 'com_sucursal_id',
                'fc_complemento_pago' => 'com_sucursal_id',
            ];
            $filas = [];
            foreach ($relaciones as $tabla => $columna) {
                $filas[] = ['tabla' => $tabla, 'columna' => $columna, 'destino' => substr($columna, 0, -3)];
            }
            return $filas;
        }

        public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT,
            int $cursorOffset = 0): mixed
        {
            if (str_contains($this->sql, 'WHERE id=? AND com_cliente_id=?')) {
                return false;
            }
            throw new RuntimeException('Consulta inesperada en la prueba de pertenencia');
        }
    }
}

namespace gamboamartin\errores {
    final class errores
    {
        public static bool $error = false;
    }
}

namespace gamboamartin\facturacion\models {
    use ClientesEscrituraQA\Conexion;

    final class _cliente_lectura_api
    {
        public function __construct(private readonly Conexion $db, int $grupo, int $usuario)
        {
        }

        public function registroVisible(int $id, bool $bloquea = false): array
        {
            if ($id !== $this->db->cliente['id']) {
                throw new _cliente_error_api('Cliente no encontrado', 404, 'CLIENTE_NO_ENCONTRADO');
            }
            return $this->db->cliente;
        }
    }

    final class _cliente_validacion_api
    {
        public function __construct(private readonly Conexion $db, int $grupo, int $usuario)
        {
        }

        public function validar_datos(string $operacion, array $datos, ?int $id = null): array
        {
            return ['datos' => (object)array_replace($this->db->cliente, $datos), 'duplicado_detectado' => false,
                'duplicados' => [], 'listo_para_guardar' => true, 'errores' => [], 'faltantes' => []];
        }
    }

    final class com_cliente
    {
        public function __construct(private readonly Conexion $db)
        {
        }

        public function elimina_bd(int $id): array
        {
            $this->db->escrituras[] = ['elimina', $id];
            return ['exito' => true];
        }

        public function status(string $campo, int $registro_id): array
        {
            $this->db->escrituras[] = ['estado', $campo, $registro_id];
            $this->db->cliente[$campo] = $this->db->cliente[$campo] === 'activo' ? 'inactivo' : 'activo';
            return ['exito' => true];
        }

        public function modifica_bd(array $registro, int $id): array
        {
            $this->db->escrituras[] = ['modifica', $id, $registro];
            $this->db->cliente = array_replace($this->db->cliente, $registro);
            return ['exito' => true];
        }
    }
}
