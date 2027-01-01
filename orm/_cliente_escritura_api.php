<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use gamboamartin\errores\errores;
use InvalidArgumentException;
use PDO;

final class _cliente_escritura_api
{
    public const ACCION_ELIMINAR_CORREO = 'elimina_correo_api';

    private readonly _permiso_accion_api $permisos;
    private readonly _cliente_lectura_api $lectura;
    private readonly _cliente_dependencias_api $dependencias;

    public function __construct(
        private readonly PDO $link,
        private readonly int $grupo,
        private readonly int $usuario,
    ) {
        $this->permisos = new _permiso_accion_api($link);
        $this->lectura = new _cliente_lectura_api($link, $grupo, $usuario);
        $this->dependencias = new _cliente_dependencias_api($link);
    }

    private function permite(string $accion, string $seccion = 'com_cliente'): bool
    {
        return $this->permisos->permite($this->grupo, $seccion, $accion);
    }

    public function permiteEstado(string $estado): bool
    {
        $accion = $estado === 'activo' ? 'activa_bd' : 'desactiva_bd';
        return $this->permite($accion) || $this->permite('status');
    }

    public function autoriza(string $metodo, ?int $id, string $subrecurso, ?int $subId, array $datos = []): void
    {
        $this->validaUsuario();
        $permitido = match ($subrecurso) {
            'estado' => $this->autorizaEstado($datos),
            'correos' => $this->permiteCorreo($metodo),
            '' => $this->permite(match ($metodo) {
                'POST' => 'alta_bd',
                'PATCH', 'PUT' => 'modifica_bd',
                'DELETE' => 'elimina_bd',
                default => throw new _cliente_error_api('Método no permitido', 405, 'METODO_NO_PERMITIDO'),
            }),
            default => false,
        };
        $this->exigePermiso($permitido);
    }

    private function validaUsuario(): void
    {
        $q = $this->link->prepare("SELECT 1 FROM adm_usuario
            WHERE id=? AND adm_grupo_id=? AND status='activo'");
        $q->execute([$this->usuario, $this->grupo]);
        if (!$q->fetchColumn()) {
            throw new _cliente_error_api('La sesión ya no está vigente', 401, 'SESION_INVALIDA');
        }
    }

    private function exigePermiso(bool $permitido): void
    {
        if (!$permitido) {
            throw new _cliente_error_api('No tiene permiso para esta operación de clientes', 403, 'SIN_PERMISO');
        }
    }

    private function autorizaEstado(array $datos): bool
    {
        $estado = $datos['status'] ?? null;
        if (array_keys($datos) !== ['status'] || !in_array($estado, ['activo', 'inactivo'], true)) {
            throw new _cliente_error_api('Indique un estado activo o inactivo', 422, 'ESTADO_INVALIDO');
        }
        return $this->permiteEstado($estado);
    }

    public function permiteCorreo(string $metodo): bool
    {
        $consulta = $this->permite('correo') || $this->permite('lista', 'com_email_cte');
        if (!$consulta || $metodo === 'GET') {
            return $consulta;
        }
        if ($metodo === 'DELETE') {
            return $this->permite(self::ACCION_ELIMINAR_CORREO)
                || $this->permite('elimina_bd', 'com_email_cte');
        }
        $accion = $metodo === 'POST' ? 'alta_bd' : 'modifica_bd';
        return ($this->permite('correo') && $this->permite('guarda_correo_bd'))
            || $this->permite($accion, 'com_email_cte');
    }

    public function opera(string $metodo, ?int $id, string $subrecurso, ?int $subId, array $datos): array
    {
        $this->autoriza($metodo, $id, $subrecurso, $subId, $datos);
        $escritura = $metodo !== 'GET';
        if ($escritura && !$this->link->inTransaction()) {
            throw new \LogicException('La escritura de clientes requiere una transacción abierta');
        }
        $anterior = $id === null ? [] : $this->lectura->registroVisible($id, $escritura);
        if ($subrecurso === 'correos') {
            return (new _cliente_correos_api($this->link, $this->dependencias))->opera($metodo, $id, $subId, $datos);
        }
        if ($subrecurso === 'estado') {
            return $this->estado($id, $anterior, $datos['status']);
        }
        return match ($metodo) {
            'POST' => $this->alta($datos),
            'PATCH', 'PUT' => $this->modifica($id, $anterior, $datos),
            'DELETE' => $this->elimina($id, $anterior, $datos),
            default => throw new _cliente_error_api('Método no permitido', 405, 'METODO_NO_PERMITIDO'),
        };
    }

    public function impacto(int $id): array
    {
        $this->validaUsuario();
        $elimina = $this->permite('elimina_bd');
        $desactiva = $this->permiteEstado('inactivo');
        $this->exigePermiso($this->permite('lista') && ($elimina || $desactiva));
        $registro = $this->lectura->registroVisible($id);
        $dependencias = $this->dependencias->conteos($id);
        $bloqueos = [];
        if (!$elimina) {
            $bloqueos[] = 'No tiene permiso para eliminar el cliente.';
        }
        if (array_sum($dependencias) > 0) {
            $bloqueos[] = 'El cliente tiene registros relacionados.';
        }
        return ['exito' => true, 'id' => $id, 'puede_eliminar' => !$bloqueos,
            'puede_desactivar' => $desactiva && $registro['status'] === 'activo',
            'dependencias' => $dependencias, 'motivos_bloqueo' => $bloqueos];
    }

    private function normaliza(string $operacion, array $datos, ?int $id = null): array
    {
        if ($datos === []) {
            throw new _cliente_error_api('El cuerpo de la solicitud está vacío', 422, 'DATOS_INVALIDOS');
        }
        if (array_key_exists('numero_interior', $datos) && $datos['numero_interior'] === null) {
            $datos['numero_interior'] = '';
        }
        $validacion = (new _cliente_validacion_api($this->link, $this->grupo, $this->usuario))
            ->validar_datos($operacion, $datos, $id);
        if ($validacion['duplicado_detectado']) {
            throw new _cliente_error_api('Existe un cliente registrado con el mismo RFC', 409,
                'CLIENTE_DUPLICADO', ['coincidencias' => $validacion['duplicados']]);
        }
        if (!$validacion['listo_para_guardar']) {
            throw new _cliente_error_api('Existen campos que requieren corrección', 422, 'DATOS_INVALIDOS',
                ['errores' => $validacion['errores'], 'faltantes' => $validacion['faltantes']]);
        }
        return (array)$validacion['datos'];
    }

    private function alta(array $datos): array
    {
        return $this->altaValidada($this->normaliza('alta', $datos));
    }

    /** El lote reutiliza el alta real tras validar todas las filas en la misma transacción. */
    public function altaValidada(array $registro): array
    {
        if (!$this->link->inTransaction()) {
            throw new \LogicException('El alta requiere una transacción abierta');
        }
        $this->autoriza('POST', null, '', null);
        // El alta heredada espera el campo del formulario. La API JSON no registra documentos.
        $archivos = $_FILES;
        $_FILES = ['documento' => ['name' => '', 'error' => UPLOAD_ERR_NO_FILE]];
        try {
            $resultado = (new com_cliente($this->link))->alta_registro(registro: $registro);
        } finally {
            $_FILES = $archivos;
        }
        $this->verificaModelo($resultado);
        $id = (int)($resultado->registro_id ?? 0);
        if ($id < 1) {
            throw new _cliente_error_api('No se pudo confirmar el registro del cliente', 500, 'PERSISTENCIA_NO_CONFIRMADA');
        }
        $registro = $this->lectura->registroVisible($id);
        $respuesta = array_intersect_key($registro, array_flip(['codigo', 'razon_social', 'rfc', 'status']));
        return [201, ['exito' => true, 'mensaje' => 'Cliente registrado correctamente.', 'id' => $id] + $respuesta];
    }

    private function modifica(int $id, array $anterior, array $datos): array
    {
        $normalizados = array_intersect_key($this->normaliza('modificacion', $datos, $id), $datos);
        $cambios = array_filter($normalizados, static fn ($valor, string $campo): bool =>
            !array_key_exists($campo, $anterior) || (string)$anterior[$campo] !== (string)$valor, ARRAY_FILTER_USE_BOTH);
        if (isset($cambios['dp_municipio_id'])) {
            $cambios = $this->domicilioMunicipio($cambios);
        }
        if ($cambios) {
            $resultado = (new com_cliente($this->link))->modifica_bd(registro: $cambios, id: $id);
            $this->verificaModelo($resultado);
        }
        return [200, ['exito' => true, 'mensaje' => 'Cliente actualizado correctamente.',
            'id' => $id, 'campos_modificados' => array_keys($cambios)]];
    }

    private function domicilioMunicipio(array $cambios): array
    {
        $q = $this->link->prepare('SELECT m.descripcion AS municipio, e.descripcion AS estado, p.descripcion AS pais
            FROM dp_municipio m JOIN dp_estado e ON e.id=m.dp_estado_id
            JOIN dp_pais p ON p.id=e.dp_pais_id WHERE m.id=?');
        $q->execute([$cambios['dp_municipio_id']]);
        $domicilio = $q->fetch(PDO::FETCH_ASSOC);
        if (!$domicilio) {
            throw new _cliente_error_api('No se pudo resolver el municipio', 422, 'CATALOGO_INVALIDO');
        }
        return $domicilio + $cambios;
    }

    private function estado(int $id, array $anterior, string $estado): array
    {
        $previo = $anterior['status'];
        if (!in_array($previo, ['activo', 'inactivo'], true)) {
            throw new _cliente_error_api('El estado actual del cliente requiere revisión', 409, 'ESTADO_NO_TRANSICIONABLE');
        }
        if ($previo !== $estado) {
            // El bloqueo de fila permite usar la transición nativa de forma idempotente.
            $resultado = (new com_cliente($this->link))->status(campo: 'status', registro_id: $id);
            $this->verificaModelo($resultado, 409);
            if ($this->lectura->registroVisible($id, true)['status'] !== $estado) {
                throw new _cliente_error_api('No se pudo confirmar el nuevo estado del cliente', 500,
                    'PERSISTENCIA_NO_CONFIRMADA');
            }
        }
        $mensaje = $estado === 'activo' ? 'Cliente activo.' : 'Cliente inactivo.';
        return [200, ['exito' => true, 'id' => $id, 'status_anterior' => $previo, 'status' => $estado,
            'mensaje' => $mensaje]];
    }

    private function elimina(int $id, array $anterior, array $datos): array
    {
        if ($datos) {
            throw new _cliente_error_api('La eliminación no admite un cuerpo de datos', 400, 'SOLICITUD_INVALIDA');
        }
        if ($this->dependencias->tieneVinculos($id)) {
            throw new _cliente_error_api('El cliente tiene operaciones relacionadas y no puede eliminarse.', 409,
                'CLIENTE_CON_DEPENDENCIAS', ['puede_desactivar' =>
                    $anterior['status'] === 'activo' && $this->permiteEstado('inactivo')]);
        }
        $this->verificaModelo((new com_cliente($this->link))->elimina_bd(id: $id), 409);
        return [200, ['exito' => true, 'id' => $id, 'mensaje' => 'Cliente eliminado correctamente.']];
    }

    private function verificaModelo(mixed $resultado, int $estado = 422): void
    {
        if (errores::$error || (is_array($resultado) && !empty($resultado['error']))) {
            throw new _cliente_error_api('El sistema rechazó la operación. Revise los datos o sus relaciones.',
                $estado, $estado === 409 ? 'OPERACION_RESTRINGIDA' : 'DATOS_INVALIDOS');
        }
    }
}
