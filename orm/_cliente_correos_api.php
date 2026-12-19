<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use gamboamartin\errores\errores;
use InvalidArgumentException;
use PDO;

final class _cliente_correos_api
{
    private readonly _correos_cliente $nativo;

    public function __construct(private readonly PDO $link, private readonly _cliente_dependencias_api $dependencias)
    {
        $this->nativo = new _correos_cliente($link);
    }

    public function opera(string $metodo, int $cliente, ?int $correo, array $datos): array
    {
        return match ($metodo) {
            'GET' => [200, ['exito' => true, 'id' => $cliente, 'registros' => $this->lista($cliente)]],
            'POST' => $this->alta($cliente, $datos),
            'PATCH' => $this->modifica($cliente, $correo, $datos),
            'DELETE' => $this->elimina($cliente, $correo, $datos),
            default => throw new _cliente_error_api('Método no permitido', 405, 'METODO_NO_PERMITIDO'),
        };
    }

    public static function dto(array $fila): array
    {
        return ['id' => (int)$fila['id'], 'correo' => $fila['direccion'],
            'status' => $fila['status'], 'principal' => ($fila['predeterminado'] ?? null) === 'activo',
            'envio_facturas' => $fila['status'] === 'activo'];
    }

    private function lista(int $cliente): array
    {
        $q = $this->link->prepare('SELECT id, descripcion AS direccion, status, predeterminado
            FROM com_email_cte WHERE com_cliente_id=? ORDER BY status,id');
        $q->execute([$cliente]);
        return array_map(self::dto(...), $q->fetchAll(PDO::FETCH_ASSOC));
    }

    private function alta(int $cliente, array $datos): array
    {
        if (array_keys($datos) !== ['correo']) {
            throw new _cliente_error_api('Indique el correo del cliente', 422, 'DATOS_INVALIDOS');
        }
        $direccion = $this->direccion($datos['correo']);
        $this->exigeDisponible($cliente, $direccion);
        $this->nativo->guardar($cliente, ['operacion' => 'alta', 'direccion' => $direccion], participar: true);
        $q = $this->link->prepare('SELECT id, descripcion AS direccion, status, predeterminado FROM com_email_cte
            WHERE com_cliente_id=? AND LOWER(TRIM(descripcion))=? FOR UPDATE');
        $q->execute([$cliente, $direccion]);
        $fila = $q->fetch(PDO::FETCH_ASSOC);
        if (!$fila) {
            throw new _cliente_error_api('No se pudo confirmar el registro del correo', 500, 'PERSISTENCIA_NO_CONFIRMADA');
        }
        return [201, ['exito' => true, 'id' => $cliente, 'registro' => self::dto($fila)]];
    }

    private function modifica(int $cliente, int $id, array $datos): array
    {
        if (!$datos || array_diff(array_keys($datos), ['correo', 'status'])) {
            throw new _cliente_error_api('Indique el correo o el estado que quiere modificar', 422, 'DATOS_INVALIDOS');
        }
        $fila = $this->exigePertenencia($cliente, $id);
        $nuevo = array_key_exists('correo', $datos) ? $this->direccion($datos['correo']) : $fila['direccion'];
        $estado = array_key_exists('status', $datos) ? $datos['status'] : $fila['status'];
        if (!in_array($estado, ['activo', 'inactivo'], true)) {
            throw new _cliente_error_api('El estado del correo no es válido', 422, 'ESTADO_INVALIDO');
        }
        if ($nuevo !== $fila['direccion']) {
            $this->renombra($cliente, $id, $nuevo);
        }
        if ($estado !== $fila['status']) {
            $this->nativo->guardar($cliente, ['operacion' => 'status', 'status' => $estado,
                'com_email_cte_id' => $id], participar: true);
        }
        return [200, ['exito' => true, 'id' => $cliente,
            'registro' => self::dto($this->exigePertenencia($cliente, $id))]];
    }

    private function renombra(int $cliente, int $id, string $direccion): void
    {
        $this->exigeDisponible($cliente, $direccion, $id);
        $this->exigeSinVinculos($id);
        $modelo = new com_email_cte($this->link);
        $r = $modelo->modifica_bd(registro: ['descripcion' => $direccion, 'descripcion_select' => $direccion], id: $id);
        $this->verificaModelo($r);
        $idReceptor = (new _email())->get_not_receptor_id(
            com_email_cte: ['com_email_cte_id' => $id, 'com_email_cte_descripcion' => $direccion], link: $this->link
        );
        $this->verificaModelo($idReceptor);
        if ((!is_int($idReceptor) && !is_string($idReceptor)) || (int)$idReceptor < 1) {
            throw new _cliente_error_api('No se pudo resolver el destinatario del correo', 409, 'CORREO_RESTRINGIDO');
        }
        $this->actualizaVinculoFiscal($id, (int)$idReceptor);
    }

    private function actualizaVinculoFiscal(int $id, int $receptor): void
    {
        $q = $this->link->prepare('SELECT id, not_receptor_id FROM fc_receptor_email
            WHERE com_email_cte_id=? FOR UPDATE');
        $q->execute([$id]);
        $enlazado = false;
        $modelo = new fc_receptor_email($this->link);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $fila) {
            if ((int)$fila['not_receptor_id'] === $receptor && !$enlazado) {
                $enlazado = true;
                continue;
            }
            $this->verificaModelo($modelo->elimina_bd(id: (int)$fila['id']));
        }
        if (!$enlazado) {
            $this->verificaModelo($modelo->alta_registro(registro: [
                'com_email_cte_id' => $id, 'not_receptor_id' => $receptor,
            ]));
        }
    }

    private function elimina(int $cliente, int $id, array $datos): array
    {
        if ($datos) {
            throw new _cliente_error_api('La eliminación no admite un cuerpo de datos', 400, 'SOLICITUD_INVALIDA');
        }
        $this->exigePertenencia($cliente, $id);
        $this->exigeSinVinculos($id);
        $this->verificaModelo((new com_email_cte($this->link))->elimina_bd(id: $id));
        return [200, ['exito' => true, 'id' => $cliente, 'correo_id' => $id, 'mensaje' => 'Correo eliminado.']];
    }

    private function exigeSinVinculos(int $id): void
    {
        if ($this->dependencias->correoVinculado($id)) {
            throw new _cliente_error_api('El correo tiene comprobantes o registros vinculados. Puede desactivarlo.',
                409, 'CORREO_CON_DEPENDENCIAS');
        }
    }

    private function direccion(mixed $direccion): string
    {
        try {
            return _correos_cliente::direccion($direccion);
        } catch (InvalidArgumentException $e) {
            throw new _cliente_error_api($e->getMessage(), 422, 'CORREO_INVALIDO');
        }
    }

    private function exigeDisponible(int $cliente, string $direccion, int $excepto = 0): void
    {
        $q = $this->link->prepare('SELECT id FROM com_email_cte
            WHERE com_cliente_id=? AND LOWER(TRIM(descripcion))=? AND id<>? LIMIT 1 FOR UPDATE');
        $q->execute([$cliente, $direccion, $excepto]);
        if ($q->fetchColumn()) {
            throw new _cliente_error_api('El cliente ya tiene registrado ese correo', 409, 'CORREO_DUPLICADO');
        }
    }

    private function exigePertenencia(int $cliente, int $id): array
    {
        $q = $this->link->prepare('SELECT id, descripcion AS direccion, status, predeterminado FROM com_email_cte
            WHERE id=? AND com_cliente_id=? FOR UPDATE');
        $q->execute([$id, $cliente]);
        $fila = $q->fetch(PDO::FETCH_ASSOC);
        if (!$fila) {
            throw new _cliente_error_api('Correo no encontrado en el cliente', 404, 'CORREO_NO_ENCONTRADO');
        }
        return $fila;
    }

    private function verificaModelo(mixed $resultado): void
    {
        if (errores::$error || (is_array($resultado) && !empty($resultado['error']))) {
            throw new _cliente_error_api('El sistema rechazó la operación sobre el correo', 409, 'CORREO_RESTRINGIDO');
        }
    }
}
