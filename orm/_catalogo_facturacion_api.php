<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use DomainException;
use gamboamartin\errores\errores;
use PDO;
use Throwable;

final class _catalogo_facturacion_api
{
    private const CLIENTE = [
        'razon_social', 'rfc', 'telefono', 'calle', 'numero_exterior', 'numero_interior', 'cp', 'colonia',
        'dp_municipio_id', 'com_tipo_cliente_id', 'cat_sat_tipo_persona_id', 'cat_sat_regimen_fiscal_id',
        'cat_sat_moneda_id', 'cat_sat_forma_pago_id', 'cat_sat_metodo_pago_id', 'cat_sat_uso_cfdi_id',
        'cat_sat_tipo_de_comprobante_id',
    ];
    private const PRODUCTO = [
        'codigo', 'descripcion', 'precio', 'cat_sat_cve_prod_id', 'cat_sat_unidad_id', 'cat_sat_obj_imp_id',
        'cat_sat_conf_imps_id', 'com_tipo_producto_id',
    ];

    public function __construct(private readonly PDO $link, private readonly int $grupo)
    {
    }

    public function opera(string $recurso, string $metodo, ?int $id, array $datos): array
    {
        $cliente = $recurso === 'clientes';
        $seccion = $cliente ? 'com_cliente' : 'com_producto';
        $accion = match ($metodo) {
            'GET' => 'lista', 'POST' => 'alta_bd', 'PATCH', 'PUT' => 'modifica_bd', 'DELETE' => 'elimina_bd',
        };
        if (!(new _permiso_accion_api($this->link))->permite($this->grupo, $seccion, $accion)) {
            throw new DomainException('Sin permiso para esta acción de catálogo', 403);
        }
        $modelo = $cliente ? new com_cliente($this->link) : new com_producto($this->link);
        if ($metodo === 'GET') {
            return $this->consulta($modelo, $seccion, $id, $datos);
        }
        $registro = $metodo === 'DELETE' ? [] : self::datos($cliente, $datos, $id === null);
        $this->link->beginTransaction();
        try {
            if ($id !== null) {
                $visible = $this->filas($modelo, [$seccion . '.id' => $id], 1);
                if (!$visible) {
                    throw new DomainException('Registro no encontrado', 404);
                }
                $q = $this->link->prepare("SELECT id FROM $seccion WHERE id=? FOR UPDATE");
                $q->execute([$id]);
                if (!$q->fetchColumn()) {
                    throw new DomainException('Registro no encontrado', 404);
                }
            }
            $clave_sat = null;
            if (!$cliente && isset($registro['cat_sat_cve_prod_id'])) {
                $q = $this->link->prepare("SELECT codigo FROM cat_sat_cve_prod WHERE id=? AND status='activo'");
                $q->execute([$registro['cat_sat_cve_prod_id']]);
                $clave_sat = $q->fetchColumn();
                if (!is_string($clave_sat) || $clave_sat === '') {
                    throw new DomainException('La clave SAT del producto no está activa',422);
                }
                if ($metodo === 'POST') {
                    $registro['codigo_sat'] = $clave_sat;
                }
            }
            $resultado = match ($metodo) {
                'POST' => $modelo->alta_registro($registro),
                'PATCH', 'PUT' => $modelo->modifica_bd($registro, $id),
                'DELETE' => $modelo->elimina_bd($id),
            };
            if (errores::$error || ($metodo === 'POST' && (int)($resultado->registro_id ?? 0) <= 0)) {
                throw new DomainException('El sistema rechazó la operación. Revise los datos o las relaciones del registro',
                    $metodo === 'DELETE' ? 409 : 422);
            }
            if ($id !== null && $clave_sat !== null) {
                // La modificación heredada interpreta codigo_sat como ID. Conservamos el código textual derivado.
                $q = $this->link->prepare('UPDATE com_producto SET codigo_sat=? WHERE id=?');
                $q->execute([$clave_sat,$id]);
            }
            $this->link->commit();
            return [$metodo === 'POST' ? 201 : 200, ['exito' => true, 'id' => $id ?? (int)$resultado->registro_id]];
        } catch (Throwable $error) {
            if ($this->link->inTransaction()) {
                $this->link->rollBack();
            }
            throw $error;
        }
    }

    private function consulta(object $modelo, string $seccion, ?int $id, array $datos): array
    {
        $cliente = $seccion === 'com_cliente';
        $busqueda = $cliente ? 'rfc' : 'codigo';
        $filtro = $id === null ? [] : [$seccion . '.id' => $id];
        if (array_key_exists($busqueda, $datos)) {
            $valor = $datos[$busqueda];
            // filtro_and usa los operadores del ORM; se aceptan claves literales con caracteres acotados.
            $patron = $cliente ? '/\A[A-ZÑ&]{3,4}[0-9]{6}[A-Z0-9]{3}\z/u' : '/\A[\p{L}\p{N} ._-]{1,120}\z/u';
            if ($id !== null || !is_string($valor) || preg_match($patron, $valor) !== 1) {
                throw new DomainException('Criterio de búsqueda inválido', 400);
            }
            $filtro[$seccion . '.' . $busqueda] = $valor;
        }
        [$limite, $desde] = self::pagina($datos);
        $filas = $this->filas($modelo, $filtro, $id === null ? $limite + 1 : 1, $id === null ? $desde : 0);
        $campos = $cliente ? self::CLIENTE : self::PRODUCTO;
        $salida = [];
        foreach (array_slice($filas, 0, $limite) as $fila) {
            $r = ['id' => (int)$fila[$seccion . '_id']];
            foreach (array_merge($cliente ? ['status'] : ['status','codigo_sat'], $campos) as $campo) {
                if (array_key_exists($seccion . '_' . $campo, $fila)) {
                    $r[$campo] = $fila[$seccion . '_' . $campo];
                }
            }
            $salida[] = $r;
        }
        if ($id !== null) {
            if (!$salida) {
                throw new DomainException('Registro no encontrado', 404);
            }
            return [200, ['exito' => true, 'registro' => $salida[0]]];
        }
        return [200, ['exito' => true, 'registros' => $salida, 'offset' => $desde,
            'siguiente' => count($filas) > $limite ? $desde + $limite : null]];
    }

    private function filas(object $modelo, array $filtro, int $limite, int $desde = 0): array
    {
        $r = $modelo->filtro_and(filtro: $filtro, limit: $limite, offset: $desde, order: [$modelo->tabla . '.id' => 'ASC']);
        if (errores::$error || !is_array($r->registros ?? null)) {
            throw new \RuntimeException('No se pudo consultar el catálogo');
        }
        return $r->registros;
    }

    public static function pagina(array $datos): array
    {
        $limite = filter_var($datos['limite'] ?? '25', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);
        $offset = filter_var($datos['offset'] ?? '0', FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 100000]]);
        if ($limite === false || $offset === false) {
            throw new DomainException('Paginación inválida', 400);
        }
        return [$limite, $offset];
    }

    private static function datos(bool $cliente, array $datos, bool $alta): array
    {
        $permitidos = $cliente ? self::CLIENTE : self::PRODUCTO;
        if (!$datos || array_diff(array_keys($datos), $permitidos)) {
            throw new DomainException('El cuerpo contiene campos desconocidos o está vacío', 422);
        }
        $obligatorios = $cliente ? ['razon_social', 'rfc', 'telefono', 'numero_exterior', 'cp', 'dp_municipio_id']
            : self::PRODUCTO;
        if ($alta && array_diff($obligatorios, array_keys($datos))) {
            throw new DomainException('Faltan datos obligatorios del catálogo', 422);
        }
        foreach ($datos as $campo => $valor) {
            if (str_ends_with($campo, '_id')) {
                $id = (is_int($valor) || is_string($valor)) ? filter_var($valor, FILTER_VALIDATE_INT,
                    ['options' => ['min_range' => 1]]) : false;
                if ($id === false) {
                    throw new DomainException('El campo ' . $campo . ' requiere un identificador válido', 422);
                }
                $datos[$campo] = $id;
            } elseif ($campo === 'precio') {
                if ((!is_string($valor) && !is_numeric($valor)) || !preg_match('/\A[0-9]{1,12}(?:\.[0-9]{1,6})?\z/', (string)$valor)) {
                    throw new DomainException('El precio requiere un decimal mayor o igual a cero', 422);
                }
            } elseif (!is_string($valor) || mb_strlen($valor) > 255 || str_contains($valor, "\0")) {
                throw new DomainException('El campo ' . $campo . ' requiere texto válido', 422);
            }
        }
        if (isset($datos['rfc'])) {
            $datos['rfc'] = mb_strtoupper(trim($datos['rfc']));
            if (preg_match('/\A[A-ZÑ&]{3,4}[0-9]{6}[A-Z0-9]{3}\z/u', $datos['rfc']) !== 1) {
                throw new DomainException('El RFC no tiene el formato requerido', 422);
            }
        }
        return $datos;
    }
}
