<?php
namespace gamboamartin\facturacion\models;

use gamboamartin\errores\errores;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

/** Administra destinatarios fiscales sin enviar correos ni modificar documentos. */
final class _correos_cliente
{
    public const MAX_DIRECCION = 195;
    public function __construct(private PDO $link) {}

    public function cliente(int $cliente_id): array
    {
        if ($cliente_id < 1) throw new InvalidArgumentException('Selecciona un cliente válido.');
        $q = $this->link->prepare('SELECT id,razon_social,rfc FROM com_cliente WHERE id=?');
        $q->execute([$cliente_id]);
        $cliente = $q->fetch(PDO::FETCH_ASSOC);
        if (!$cliente) throw new InvalidArgumentException('El cliente no existe.');
        return $cliente;
    }

    public function listar(int $cliente_id): array
    {
        $q = $this->link->prepare('SELECT id,descripcion AS direccion,status FROM com_email_cte WHERE com_cliente_id=? ORDER BY status,id');
        $q->execute([$cliente_id]);
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function direccion(mixed $direccion): string
    {
        if (!is_string($direccion)) throw new InvalidArgumentException('Captura una dirección de correo válida.');
        $direccion = strtolower(trim($direccion));
        if (strlen($direccion) > self::MAX_DIRECCION || !filter_var($direccion, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Captura una dirección de correo válida (máximo 195 caracteres).');
        }
        return $direccion;
    }

    public static function direcciones_alta(mixed $datos): array
    {
        if (!is_array($datos) || count($datos) > 10) {
            throw new InvalidArgumentException('Puedes agregar hasta 10 correos de facturación.');
        }
        $direcciones = [];
        foreach ($datos as $direccion) {
            if (is_string($direccion) && trim($direccion) === '') continue;
            $normalizada = self::direccion($direccion);
            if (in_array($normalizada, $direcciones, true)) {
                throw new InvalidArgumentException('Hay correos repetidos. Captura cada dirección una sola vez.');
            }
            $direcciones[] = $normalizada;
        }
        return $direcciones;
    }

    public function guardar(int $cliente_id, array $datos, bool $participar = false): void
    {
        $operacion = $datos['operacion'] ?? '';
        if (!in_array($operacion, ['alta','status'], true)) throw new InvalidArgumentException('La operación no es válida.');
        $externa = $this->link->inTransaction();
        if ($externa && !$participar) throw new RuntimeException('Transacción pendiente.');
        if ($externa) $this->link->exec('SAVEPOINT correos_cliente_guardar');
        else $this->link->beginTransaction();
        try {
            // Serializa altas del mismo cliente para impedir duplicados concurrentes.
            $q = $this->link->prepare('SELECT id FROM com_cliente WHERE id=? FOR UPDATE');
            $q->execute([$cliente_id]);
            if ($cliente_id < 1 || !$q->fetchColumn()) throw new InvalidArgumentException('El cliente no existe.');
            if ($operacion === 'alta') {
                $direccion = self::direccion($datos['direccion'] ?? null);
                $q = $this->link->prepare('SELECT id FROM com_email_cte WHERE com_cliente_id=? AND LOWER(TRIM(descripcion))=?');
                $q->execute([$cliente_id, $direccion]);
                if ($q->fetchColumn()) throw new InvalidArgumentException('Ese correo ya está registrado. Puedes activarlo desde la lista.');
                $resultado = (new com_email_cte($this->link))->alta_registro(registro:[
                    'com_cliente_id'=>$cliente_id, 'descripcion'=>$direccion,
                    'descripcion_select'=>$direccion, 'status'=>'activo'
                ]);
                if (errores::$error || (is_array($resultado) && !empty($resultado['error']))) {
                    throw new RuntimeException('No se pudo registrar el destinatario.');
                }
            } else {
                $id = filter_var($datos['com_email_cte_id'] ?? null, FILTER_VALIDATE_INT);
                $status = $datos['status'] ?? null;
                if (!$id || $id < 1 || !in_array($status, ['activo','inactivo'], true)) {
                    throw new InvalidArgumentException('Selecciona un correo y un estado válidos.');
                }
                $q = $this->link->prepare('SELECT id FROM com_email_cte WHERE id=? AND com_cliente_id=? FOR UPDATE');
                $q->execute([$id, $cliente_id]);
                if (!$q->fetchColumn()) throw new InvalidArgumentException('El correo no pertenece al cliente seleccionado.');
                $resultado = (new com_email_cte($this->link))->modifica_bd(registro:['status'=>$status], id:$id);
                if (errores::$error || (is_array($resultado) && !empty($resultado['error']))) {
                    throw new RuntimeException('No se pudo cambiar el estado del destinatario.');
                }
            }
            if ($externa) $this->link->exec('RELEASE SAVEPOINT correos_cliente_guardar');
            else $this->link->commit();
        } catch (Throwable $e) {
            if ($this->link->inTransaction()) {
                if ($externa) {
                    $this->link->exec('ROLLBACK TO SAVEPOINT correos_cliente_guardar');
                    $this->link->exec('RELEASE SAVEPOINT correos_cliente_guardar');
                } else $this->link->rollBack();
            }
            throw $e;
        }
    }
}
