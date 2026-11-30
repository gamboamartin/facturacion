<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use base\orm\modelo;
use gamboamartin\errores\errores as GamboamartinErrores;
use InvalidArgumentException;
use PDO;
use stdClass;

class base_movil_dispositivo extends modelo
{
    private const ESTADOS_PERMITIDOS = ['pendiente', 'activo', 'bloqueado'];
    private const STATUS_PERMITIDOS = ['activo', 'inactivo'];

   public function __construct(PDO $link)
    {
        $tabla = 'base_movil_dispositivo';
        $columnas = array($tabla => false);
        $campos_obligatorios = array();

        parent::__construct(link: $link, tabla: $tabla);

        $this->columnas = $columnas;
        $this->campos_obligatorios = $campos_obligatorios;
        $this->NAMESPACE = __NAMESPACE__;
        $this->etiqueta = 'Dispositivo Móvil';
    }

    /**
     * Valida reglas de negocio y registra un nuevo dispositivo móvil.
     */
    public function registrar_dispositivo(array $datos): array|stdClass
    {
        $limpios = $this->sanitizar_datos($datos);
        if (GamboamartinErrores::$error) {
            return $this->error->error(mensaje: 'Error en validación de datos', data: $limpios);
        }

        // Validación de unicidad de UUID
        $existe = $this->filtro_and(filtro: ['base_movil_dispositivo.uuid' => $limpios['uuid']]);
        if (GamboamartinErrores::$error) {
            return $this->error->error(mensaje: 'Error al consultar existencia de UUID', data: $existe);
        }

        if ($existe->n_registros > 0) {
            return $this->error->error(
                mensaje: "El dispositivo con UUID '{$limpios['uuid']}' ya se encuentra registrado",
                data: $existe->registros[0]
            );
        }

        // En este ORM, $this->registro almacena el payload antes de invocar alta_bd()
        $this->registro = $limpios;
        $resultado = $this->alta_bd();
        if (GamboamartinErrores::$error) {
            return $this->error->error(mensaje: 'Error al insertar dispositivo en base de datos', data: $resultado);
        }

        return $resultado;
    }

    /**
     * Valida integridad y actualiza un dispositivo existente.
     */
    public function actualizar_dispositivo(int $id, array $datos): array|stdClass
    {
        if ($id <= 0) {
            return $this->error->error(mensaje: 'Identificador de dispositivo inválido', data: $id);
        }

        $limpios = $this->sanitizar_datos($datos);
        if (GamboamartinErrores::$error) {
            return $this->error->error(mensaje: 'Error en validación de datos', data: $limpios);
        }

        // Validación de colisión: que el UUID no pertenezca a OTRO dispositivo
        $existe = $this->filtro_and(filtro: ['base_movil_dispositivo.uuid' => $limpios['uuid']]);
        if (GamboamartinErrores::$error) {
            return $this->error->error(mensaje: 'Error al verificar colisión de UUID', data: $existe);
        }

        if ($existe->n_registros > 0) {
            $id_encontrado = (int)($existe->registros[0]['base_movil_dispositivo_id'] ?? $existe->registros[0]['id'] ?? 0);
            if ($id_encontrado !== $id) {
                return $this->error->error(
                    mensaje: "El UUID '{$limpios['uuid']}' ya pertenece a otro dispositivo registrado",
                    data: $existe->registros[0]
                );
            }
        }

        $resultado = $this->modifica_bd(registro: $limpios, id: $id);
        if (GamboamartinErrores::$error) {
            return $this->error->error(mensaje: 'Error al actualizar dispositivo en base de datos', data: $resultado);
        }

        return $resultado;
    }

    /**
     * Eliminación de dispositivo por ID.
     */
    public function eliminar_dispositivo(int $id): array|stdClass
    {
        if ($id <= 0) {
            return $this->error->error(mensaje: 'Identificador de dispositivo inválido para eliminar', data: $id);
        }

        $resultado = $this->elimina_bd(id: $id);
        if (GamboamartinErrores::$error) {
            return $this->error->error(mensaje: 'Error al eliminar dispositivo', data: $resultado);
        }

        return $resultado;
    }

    /**
     * Actualiza la bitácora física del hardware sin sesión previa.
     */
    public function actualiza_handshake(int $id, string $ip_tunel = ''): array|stdClass
    {
        if ($id <= 0) {
            return $this->error->error(mensaje: 'Error id de dispositivo inválido', data: $id);
        }

        $registro = ['ultimo_acceso' => date('Y-m-d H:i:s')];
        if ($ip_tunel !== '') {
            $registro['ip_tunel'] = trim($ip_tunel);
        }

        $resultado = $this->modifica_bd_base(registro: $registro, id: $id);
        if (GamboamartinErrores::$error) {
            return $this->error->error(mensaje: 'Error al actualizar handshake de hardware', data: $resultado);
        }

        return $resultado;
    }

    /**
     * Sanitización estricta y defensiva de inputs de hardware.
     */
    private function sanitizar_datos(array $datos): array
    {
        $uuid = trim((string)($datos['uuid'] ?? ''));
        if ($uuid === '') {
            return $this->error->error(mensaje: 'El UUID del dispositivo es obligatorio', data: $datos);
        }

        $ip_tunel = null;
        if (isset($datos['ip_tunel'])) {
            $ip_limpia = trim((string)$datos['ip_tunel']);
            if ($ip_limpia !== '') {
                $ip_tunel = $ip_limpia;
            }
        }

        $estado = 'pendiente';
        if (!empty($datos['estado_dispositivo'])) {
            $estado_recibido = strtolower(trim((string)$datos['estado_dispositivo']));
            if (in_array($estado_recibido, self::ESTADOS_PERMITIDOS, true)) {
                $estado = $estado_recibido;
            }
        }

        $status = 'activo';
        if (!empty($datos['status'])) {
            $status_recibido = strtolower(trim((string)$datos['status']));
            if (in_array($status_recibido, self::STATUS_PERMITIDOS, true)) {
                $status = $status_recibido;
            }
        }

        return [
            'uuid' => $uuid,
            'ip_tunel' => $ip_tunel,
            'estado_dispositivo' => $estado,
            'status' => $status
        ];
    }
}