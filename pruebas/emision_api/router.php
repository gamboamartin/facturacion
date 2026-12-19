<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models {
    use PDO;
    use RuntimeException;

    /** El laboratorio comprueba transacción, persistencia y repetición en la frontera ORM. */
    final class fc_relacion
    {
        public function __construct(private readonly PDO $link)
        {
        }

        public function alta_registro(array $datos): object
        {
            if (!$this->link->inTransaction()) {
                throw new RuntimeException('Falta la transacción de la prueba.');
            }
            $q = $this->link->prepare("INSERT INTO fc_relacion (fc_factura_id,cat_sat_tipo_relacion_id,status) VALUES (?,?,'activo')");
            $q->execute([$datos['fc_factura_id'],$datos['cat_sat_tipo_relacion_id']]);
            return (object)['registro_id'=>(int)$this->link->lastInsertId()];
        }
    }

    final class fc_factura_relacionada
    {
        public function __construct(private readonly PDO $link)
        {
        }

        public function alta_registro(array $datos): object
        {
            if (!$this->link->inTransaction()) {
                throw new RuntimeException('Falta la transacción de la prueba.');
            }
            $q = $this->link->prepare("INSERT INTO fc_factura_relacionada (fc_relacion_id,fc_factura_id,status) VALUES (?,?,'activo')");
            $q->execute([$datos['fc_relacion_id'],$datos['fc_factura_id']]);
            return (object)['registro_id'=>(int)$this->link->lastInsertId()];
        }
    }
}

namespace {
    require dirname(__DIR__).'/clientes_api/router.php';
}
