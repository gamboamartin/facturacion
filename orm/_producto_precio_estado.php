<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use PDO;
use PDOException;
use WeakMap;

/** La marca explícita conserva la selección histórica de precios sin marca. */
final class _producto_precio_estado
{
    /** @var WeakMap<PDO,bool>|null */
    private static ?WeakMap $instalada = null;

    public function __construct(private readonly PDO $link)
    {
    }

    public function aplicables(array $filas, string $tipo, string $columna): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', array_column($filas, $columna)))));
        if (!$ids) {
            return $filas;
        }
        if (!$this->instalada()) {
            return $filas;
        }
        $comodines = implode(',', array_fill(0, count($ids), '?'));
        try {
            $q = $this->link->prepare("SELECT precio_id FROM com_producto_precio_estado
                WHERE tipo=? AND status='inactivo' AND precio_id IN ($comodines)");
            $q->execute([$tipo, ...$ids]);
            $desactivados = array_fill_keys($q->fetchAll(PDO::FETCH_COLUMN), true);
        } catch (PDOException $e) {
            if ($e->getCode() === '42S02' || ($e->errorInfo[0] ?? null) === '42S02') {
                return $filas;
            }
            throw $e;
        }
        return array_filter($filas, static fn(array $fila): bool => !isset($desactivados[(int)($fila[$columna] ?? 0)]));
    }

    private function instalada(): bool
    {
        self::$instalada ??= new WeakMap();
        if (!isset(self::$instalada[$this->link])) {
            $q = $this->link->query("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
                AND TABLE_NAME='com_producto_precio_estado' AND TABLE_TYPE='BASE TABLE'");
            self::$instalada[$this->link] = (bool)$q->fetchColumn();
        }
        return self::$instalada[$this->link];
    }
}
