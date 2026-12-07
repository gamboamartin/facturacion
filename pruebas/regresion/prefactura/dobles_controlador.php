<?php
declare(strict_types=1);
namespace base\controller {
    class controler {
        public \PDO $link;
        public string $session_id = 'QA-SESSION';
    }
}
namespace gamboamartin\facturacion\models {
    /** Doble explícito: prueba el límite HTTP, no persistencia ni modelos fiscales. */
    final class fc_prefactura {
        public int $escrituras = 0;
        public int $lecturasCatalogo = 0;
        public array $datosRecibidos = [];
        public ?\Throwable $fallo = null;
        public function permisos(): array { return array_fill_keys(_prefactura_acceso::ACCIONES, true); }
        public function catalogos(): array { $this->lecturasCatalogo++;return []; }
        public function crear(array $datos): array {
            $this->escrituras++;
            if ($this->fallo !== null) { throw $this->fallo; }
            $this->datosRecibidos = $datos;
            return ['id'=>13,'codigo'=>'PF-FICTICIA','revision'=>1,'estado'=>'borrador'] + $datos;
        }
        public function actualizar(int $id, int $revision, array $datos): array { return $this->crear($datos); }
        public function crear_factura(int $id, int $revision, string $fecha): array {
            $this->escrituras++;
            return ['fc_factura_id'=>19,'reutilizado'=>false];
        }
        public function vincular_factura(int $id, int $revision, int $factura): array {
            $this->escrituras++;
            return ['fc_factura_id'=>$factura,'reutilizado'=>false];
        }
        public function anular(int $id, int $revision): array { $this->escrituras++; return ['id'=>$id]; }
    }
}
namespace {
    final class PrefacturaControladorPDO extends PDO {
        public function __construct() {}
        public function inTransaction(): bool { return false; }
        public function prepare(string $query, array $options = []): PDOStatement|false { return new PrefacturaControladorSentencia(); }
    }
    final class PrefacturaControladorSentencia extends PDOStatement {
        public function __construct() {}
        public function execute(?array $params = null): bool { return true; }
        public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return \gamboamartin\facturacion\models\_prefactura_acceso::ACCIONES; }
    }
}
