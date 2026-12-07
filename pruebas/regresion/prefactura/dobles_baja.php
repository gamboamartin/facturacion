<?php
declare(strict_types=1);
namespace gamboamartin\errores { final class errores { public static bool $error = false; } }
namespace {
 final class PrefacturaBajaPDO extends PDO {
    public mixed $engineRelacion = 'InnoDB';
    public string $engineFactura = 'InnoDB';
    public bool $vinculada = false;
    public bool $transaccion = false;
    public int $autocommit = 1;
    public int $commits = 0;
    public int $rollbacks = 0;
    public int $inicios = 0;
    public array $eventos = [];
    public function __construct() {}
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false {
        $this->eventos[]=$query;
        if(str_contains($query,'@@autocommit'))return new PrefacturaBajaSentencia($this,$this->autocommit);
        return new PrefacturaBajaSentencia($this,str_contains($query,"TABLE_NAME='fc_prefactura_factura'")?$this->engineRelacion:$this->engineFactura);
    }
    public function prepare(string $query, array $options = []): PDOStatement|false {
        $this->eventos[]=$query;
        return new PrefacturaBajaSentencia($this,str_contains($query,'FROM fc_prefactura_factura')?($this->vinculada?7:false):13);
    }
    public function inTransaction(): bool { return $this->transaccion; }
    public function beginTransaction(): bool { $this->transaccion=true;$this->inicios++;return true; }
    public function commit(): bool { $this->transaccion=false;$this->commits++;return true; }
    public function rollBack(): bool { $this->transaccion=false;$this->rollbacks++;return true; }
 }
 final class PrefacturaBajaSentencia extends PDOStatement {
    public function __construct(private readonly PrefacturaBajaPDO $pdo,private readonly mixed $valor) {}
    public function execute(?array $params = null): bool { $this->pdo->eventos[]=$params;return true; }
    public function fetchColumn(int $column = 0): mixed { return $this->valor; }
 }
}
