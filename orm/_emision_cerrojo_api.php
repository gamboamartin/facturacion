<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use Closure;
use PDO;
use RuntimeException;

/** Toma el mismo cerrojo que la guardia nativa de timbrado de ambas interfaces. */
final class _emision_cerrojo_api
{
    public function __construct(private readonly PDO $link)
    {
    }

    public function ejecutar(int $id, Closure $operacion): array
    {
        $base = $this->link->query('SELECT DATABASE()')->fetchColumn();
        if ($id < 1 || !is_string($base) || $base === '' || $this->link->inTransaction()) {
            throw new RuntimeException('No se pudo identificar el contexto del borrador.');
        }
        $nombre = 'fc_timbra_' . substr(hash('sha256',$base.':'.$id),0,52);
        if ($this->bloqueo('SELECT GET_LOCK(?, 0)',$nombre) !== 1) {
            throw new _cliente_error_api('La factura se está procesando. Consulta su estado.',409,'DOCUMENTO_EN_PROCESO');
        }
        try {
            return $operacion();
        } finally {
            if ($this->bloqueo('SELECT RELEASE_LOCK(?)',$nombre) !== 1) {
                throw new RuntimeException('No se pudo liberar el bloqueo del borrador.');
            }
        }
    }

    private function bloqueo(string $sql, string $nombre): int
    {
        $q = $this->link->prepare($sql);
        if (!$q || !$q->execute([$nombre])) {
            throw new RuntimeException('No se pudo comprobar el bloqueo del borrador.');
        }
        return (int)$q->fetchColumn();
    }
}
