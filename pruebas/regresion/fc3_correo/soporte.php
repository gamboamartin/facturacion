<?php
declare(strict_types=1);

namespace gamboamartin\errores {
    final class errores
    {
        public static bool $error = false;
    }
}

namespace Pruebas\CorreoInterfazFacturacion3 {
    use LogicException;
    use PDO;

    /** Registra únicamente el orden de las fronteras del controlador. No abre una conexión. */
    final class Conexion extends PDO
    {
        public array $pasos = [];
        public bool $pendienteRevision = false;
        public bool $guardiaActiva = false;

        public function __construct() {}

        public function beginTransaction(): bool
        {
            throw new LogicException('El envío de la interfaz no debe envolver SMTP en una transacción ajena.');
        }

        public function inTransaction(): bool
        {
            return false;
        }
    }
}

namespace gamboamartin\facturacion\controllers {
    use gamboamartin\errores\errores;
    use gamboamartin\facturacion\models\fc_factura;
    use Pruebas\CorreoInterfazFacturacion3\Conexion;

    class _base_system
    {
        public Conexion $link;
        public fc_factura $modelo;
        public int $registro_id = 41;
        public string $tabla = 'fc_factura';

        public function retorno_error(string $mensaje, mixed $data, bool $header, bool $ws): array
        {
            errores::$error = true;
            return ['error' => true, 'mensaje' => $mensaje, 'data' => $data];
        }
    }
}

namespace gamboamartin\facturacion\models {
    use LogicException;
    use Pruebas\CorreoInterfazFacturacion3\Conexion;
    use RuntimeException;

    class _doc {}
    class _etapa {}
    class _data_mail {}
    class _notificacion {}

    final class fc_factura_documento extends _doc
    {
        public function __construct(Conexion $link) {}
    }

    final class fc_factura_etapa extends _etapa
    {
        public function __construct(Conexion $link) {}
    }

    final class fc_email extends _data_mail
    {
        public function __construct(Conexion $link) {}
    }

    final class fc_notificacion extends _notificacion
    {
        public function __construct(Conexion $link) {}
    }

    class _transacciones_fc
    {
        public string $tabla = 'fc_factura';

        public function __construct(private readonly Conexion $link) {}

        public function inserta_notificacion(
            _doc $modelo_doc,
            _data_mail $modelo_email,
            _notificacion $modelo_notificacion,
            int $registro_id
        ): array {
            if (!$this->link->guardiaActiva) {
                throw new LogicException('La preparación debe ocurrir dentro de la guardia.');
            }
            $this->link->pasos[] = ['preparacion', $registro_id];
            return ['preparada' => true];
        }

        public function envia_factura(_notificacion $modelo_notificacion, int $registro_id): array
        {
            $this->link->pasos[] = ['transporte_controlado', $registro_id, $this->link->guardiaActiva];
            return ['enviado' => true];
        }
    }

    final class fc_factura extends _transacciones_fc {}

    final class _correo_fallo extends RuntimeException {}

    /** Simula la admisión o el rechazo de la guardia real, sin SQL ni SMTP. */
    final class _correo_guardia
    {
        public function __construct(private readonly Conexion $link) {}

        public function ejecutar(string $entidad, int $id, callable $operacion): mixed
        {
            $this->link->pasos[] = ['guardia', $entidad, $id];
            if ($this->link->pendienteRevision) {
                throw new _correo_fallo('Existe un envío de correo pendiente de revisión. No se reenviará automáticamente.');
            }

            $this->link->guardiaActiva = true;
            try {
                return $operacion();
            } finally {
                $this->link->guardiaActiva = false;
            }
        }
    }
}
