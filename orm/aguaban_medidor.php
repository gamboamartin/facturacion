<?php
namespace gamboamartin\facturacion\models;

use base\orm\bitacoras;
use base\orm\modelo;
use gamboamartin\errores\errores;
use PDO;
use PDOException;
use stdClass;

class aguaban_medidor extends modelo
{
    public const PROPIETARIOS = [
        'aguaban' => 'Aguabán (control)',
        'cliente' => 'Cliente (contraste)',
    ];

    private const INDICE_ASIGNACION_ACTIVA = 'uq_aguaban_medidor_punto_propietario_activo';
    private const CAMPOS_ASIGNACION = ['propietario', 'aguaban_punto_medicion_id', 'status'];

    public function __construct(PDO $link)
    {
        $tabla = 'aguaban_medidor';
        $columnas = array(
            $tabla => false,
            'aguaban_punto_medicion' => $tabla
        );
        $campos_obligatorios = array(
            'numero_serie',
            'propietario',
            'marca'
        );
        $no_duplicados = array('numero_serie');

        parent::__construct(
            link: $link,
            tabla: $tabla,
            campos_obligatorios: $campos_obligatorios,
            columnas: $columnas,
            no_duplicados: $no_duplicados
        );

        $this->NAMESPACE = __NAMESPACE__;
        $this->etiqueta = 'Medidor';
    }

    public function alta_bd(): array|stdClass
    {
        $datos = $this->registro;
        $validacion = $this->valida_nombres_asignacion($datos);
        if (errores::$error) {
            return $validacion;
        }

        $validacion = $this->normaliza_datos($datos, valida_propietario: true);
        if (errores::$error) {
            return $validacion;
        }

        $validacion = $this->valida_asignacion($datos + ['status' => 'activo']);
        if (errores::$error) {
            return $validacion;
        }

        if (!isset($datos['aguaban_punto_medicion_id'])) {
            unset($datos['aguaban_punto_medicion_id']);
        }
        $this->registro = $datos;

        return $this->traduce_conflicto(parent::alta_bd());
    }

    public function modifica_bd(array $registro, int $id, bool $reactiva = false): array|stdClass
    {
        $validacion = $this->valida_nombres_asignacion($registro);
        if (errores::$error) {
            return $validacion;
        }

        if (!array_intersect_key($registro, array_flip(self::CAMPOS_ASIGNACION))) {
            return parent::modifica_bd(registro: $registro, id: $id, reactiva: $reactiva);
        }

        $validacion = $this->normaliza_datos($registro, valida_propietario: array_key_exists('propietario', $registro));
        if (errores::$error) {
            return $validacion;
        }

        $transaccion_propia = !$this->link->inTransaction();
        try {
            if ($transaccion_propia) {
                $this->link->beginTransaction();
            }

            $resultado = $this->modifica_asignacion($registro, $id, $reactiva);
            if ($transaccion_propia && !errores::$error) {
                $this->link->commit();
            }

            return $resultado;
        } catch (PDOException) {
            return $this->error->error(mensaje: 'No se pudo verificar la asignación del medidor.', data: $id);
        } finally {
            if ($transaccion_propia && $this->link->inTransaction()) {
                $this->link->rollBack();
            }
        }
    }

    public function activa_bd(bool $reactiva = false, int $registro_id = -1): array|stdClass
    {
        $id = $registro_id > 0 ? $registro_id : $this->registro_id;
        $actual = $this->asignacion_actual($id);
        if (errores::$error) {
            return $actual;
        }

        $actual['status'] = 'activo';
        $validacion = $this->valida_asignacion($actual, $id);
        if (errores::$error) {
            return $validacion;
        }

        return $this->traduce_conflicto(parent::activa_bd(reactiva: $reactiva, registro_id: $registro_id));
    }

    private function modifica_asignacion(array $registro, int $id, bool $reactiva): array|stdClass
    {
        $actual = $this->asignacion_actual($id, bloquea: true);
        if (errores::$error) {
            return $actual;
        }

        $siguiente = $registro + $actual;
        $propietario = $this->propietario_valido($actual['propietario']);
        // La captura móvil mantiene un bloqueo compartido del medidor mientras guarda la lectura.
        if ($propietario !== null && isset($registro['propietario'])
            && $propietario !== $registro['propietario'] && $this->tiene_lecturas($id)) {
            return $this->error->error(
                mensaje: 'El medidor ya tiene lecturas. Conserva su propietario y asigna otro medidor si necesitas reemplazarlo.',
                data: $id
            );
        }

        $validacion = $this->valida_asignacion($siguiente, $id);
        if (errores::$error) {
            return $validacion;
        }

        if (array_key_exists('aguaban_punto_medicion_id', $registro) && $registro['aguaban_punto_medicion_id'] === null) {
            return $this->desasigna_punto($registro, $actual['aguaban_punto_medicion_id'], $id, $reactiva);
        }

        return $this->traduce_conflicto(parent::modifica_bd(registro: $registro, id: $id, reactiva: $reactiva));
    }

    private function desasigna_punto(array $registro, ?int $punto_actual, int $id, bool $reactiva): array|stdClass
    {
        // El ORM heredado convierte null a texto vacío al modificar una columna numérica.
        // Se conserva su comprobación de acceso y el resto de la edición sigue por la vía nativa.
        unset($registro['aguaban_punto_medicion_id']);
        $resultado = parent::modifica_bd(registro: ['aguaban_punto_medicion_id' => $punto_actual], id: $id,
            reactiva: $reactiva);
        if (errores::$error) {
            return $resultado;
        }

        if ($punto_actual !== null) {
            $resultado = $this->guarda_punto_nulo($id, $resultado);
            if (errores::$error) {
                return $resultado;
            }
        }

        if ($registro !== []) {
            return $this->traduce_conflicto(parent::modifica_bd(registro: $registro, id: $id, reactiva: $reactiva));
        }

        return $resultado;
    }

    private function guarda_punto_nulo(int $id, stdClass $resultado): array|stdClass
    {
        $sql = 'UPDATE aguaban_medidor m JOIN adm_usuario u ON u.id = ? '
            . 'SET m.aguaban_punto_medicion_id = NULL, m.usuario_update_id = u.id WHERE m.id = ?';
        $consulta = $this->link->prepare($sql);
        $consulta->execute([$this->usuario_id, $id]);
        if ($consulta->rowCount() !== 1) {
            return $this->error->error(mensaje: 'No se pudo retirar el medidor del punto.', data: $id);
        }

        $cambio = ['aguaban_punto_medicion_id' => null];
        $bitacora = (new bitacoras())->bitacora(consulta: $sql, funcion: __FUNCTION__, modelo: $this, registro: $cambio);
        if (errores::$error) {
            return $bitacora;
        }

        $resultado->mensaje = 'Medidor sin punto de medición asignado.';
        $resultado->registro = $cambio;
        $resultado->salida = 'exito';
        $resultado->bitacora = $bitacora;

        return $resultado;
    }

    private function normaliza_datos(array &$registro, bool $valida_propietario): true|array
    {
        if ($valida_propietario) {
            $propietario = $this->propietario_valido($registro['propietario'] ?? null);
            if ($propietario === null) {
                return $this->error->error(mensaje: 'Selecciona Aguabán o Cliente como propietario.', data: []);
            }
            $registro['propietario'] = $propietario;
        }

        if (array_key_exists('status', $registro)) {
            $status = is_string($registro['status']) ? strtolower(trim($registro['status'])) : '';
            if (!in_array($status, ['activo', 'inactivo'], true)) {
                return $this->error->error(mensaje: 'El estado del medidor debe ser activo o inactivo.', data: []);
            }
            $registro['status'] = $status;
        }

        if (array_key_exists('aguaban_punto_medicion_id', $registro)) {
            return $this->normaliza_punto($registro);
        }

        return true;
    }

    private function valida_nombres_asignacion(array $registro): true|array
    {
        // El ORM base recorta las claves al generar SQL. Impide que un alias eluda la validación de negocio.
        foreach (array_keys($registro) as $clave) {
            $campo = trim((string)$clave);
            if ($campo !== $clave && in_array($campo, self::CAMPOS_ASIGNACION, true)) {
                return $this->error->error(mensaje: 'Un campo de asignación del medidor tiene espacios en el nombre.', data: []);
            }
        }

        return true;
    }

    private function normaliza_punto(array &$registro): true|array
    {
        $punto = $registro['aguaban_punto_medicion_id'];
        if (in_array($punto, [null, '', -1, '-1'], true)) {
            $registro['aguaban_punto_medicion_id'] = null;
            return true;
        }

        $id = (is_string($punto) || is_int($punto))
            ? filter_var($punto, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : false;
        if ($id === false) {
            return $this->error->error(mensaje: 'Selecciona un punto de medición válido.', data: []);
        }

        $registro['aguaban_punto_medicion_id'] = $id;

        return true;
    }

    private function propietario_valido(mixed $valor): ?string
    {
        if (!is_string($valor)) {
            return null;
        }

        $codigo = strtolower(trim($valor));

        return isset(self::PROPIETARIOS[$codigo]) ? $codigo : null;
    }

    private function asignacion_actual(int $id, bool $bloquea = false): array
    {
        try {
            $sql = 'SELECT propietario, status, aguaban_punto_medicion_id FROM aguaban_medidor WHERE id = ?';
            $consulta = $this->link->prepare($bloquea ? "$sql FOR UPDATE" : $sql);
            $consulta->execute([$id]);
            $actual = $consulta->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException) {
            return $this->error->error(mensaje: 'No se pudo comprobar la asignación del medidor.', data: $id);
        }

        return $actual ?: $this->error->error(mensaje: 'El medidor no existe.', data: $id);
    }

    private function tiene_lecturas(int $id): bool
    {
        $consulta = $this->link->prepare('SELECT 1 FROM aguaban_lectura WHERE aguaban_medidor_id = ? LIMIT 1 FOR UPDATE');
        $consulta->execute([$id]);

        return $consulta->fetchColumn() !== false;
    }

    private function valida_asignacion(array $registro, int $id = 0): true|array
    {
        $punto = (int)($registro['aguaban_punto_medicion_id'] ?? 0);
        $propietario = $this->propietario_valido($registro['propietario'] ?? null);
        $status = strtolower(rtrim($registro['status'] ?? 'activo', ' '));
        if ($punto <= 0 || $propietario === null || $status !== 'activo') {
            return true;
        }

        try {
            $consulta = $this->link->prepare(
                'SELECT 1 FROM aguaban_medidor WHERE aguaban_punto_medicion_id = ? AND LOWER(TRIM(propietario)) = ?'
                . " AND status = 'activo' AND id <> ? LIMIT 1"
            );
            $consulta->execute([$punto, $propietario, $id]);
            $ocupado = $consulta->fetchColumn() !== false;
        } catch (PDOException) {
            return $this->error->error(mensaje: 'No se pudo comprobar la asignación del punto de medición.', data: $punto);
        }

        return $ocupado ? $this->error_rol_ocupado($propietario) : true;
    }

    private function error_rol_ocupado(?string $propietario = null): array
    {
        $rol = self::PROPIETARIOS[$propietario] ?? 'del mismo propietario';

        return $this->error->error(mensaje: "El punto de medición ya tiene un medidor activo $rol.", data: []);
    }

    private function traduce_conflicto(array|stdClass $resultado): array|stdClass
    {
        if (!errores::$error) {
            return $resultado;
        }

        // El modelo base envuelve el error SQL varias veces mediante 'data' o la primera posición.
        $detalle = $resultado;
        while (is_array($detalle)) {
            $mensaje = $detalle['mensaje_limpio'] ?? '';
            if (str_contains($mensaje, '1062') && str_contains($mensaje, self::INDICE_ASIGNACION_ACTIVA)) {
                return $this->error_rol_ocupado();
            }
            $detalle = $detalle['data'] ?? $detalle[0] ?? null;
        }

        return $resultado;
    }
}
