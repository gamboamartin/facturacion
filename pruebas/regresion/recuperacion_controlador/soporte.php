<?php
declare(strict_types=1);
final class RecuperacionAclPDO extends PDO
{
    public int $permisos = 2, $permisosExcepcion = 0;
    public array $consultas = [];
    public bool $prepara = true, $ejecuta = true, $falla = false;
    public function __construct() {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if ($this->falla) throw new RuntimeException('SQL SECRET smtp-password ficticio');
        return $this->prepara ? new RecuperacionAclStatement($this, $query) : false;
    }
}
final class RecuperacionAclStatement extends PDOStatement
{
    public function __construct(private RecuperacionAclPDO $db, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        $this->db->consultas[] = [$this->sql, $params];
        return $this->db->ejecuta;
    }
    public function fetchColumn(int $column = 0): mixed { return str_contains($this->sql, 'autoriza_reintento') ? $this->db->permisosExcepcion : $this->db->permisos; }
}
