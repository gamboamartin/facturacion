<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use gamboamartin\errores\errores;
use PDO;
use PDOException;

final class _producto_guardado_api
{
    public function __construct(private readonly PDO $link, private readonly int $grupo, private readonly int $usuario)
    {
    }

    public function guarda(?int $id, array $datos): array
    {
        if (!$this->link->inTransaction()) {
            throw new \LogicException('La escritura de productos requiere una transacción.');
        }
        $alta = $id === null;
        $validador = new _producto_validacion_api($this->link, $this->grupo, $this->usuario);
        $validado = $validador->validarDatos($alta ? 'alta' : 'modificacion', $datos, $id);
        if (!$validado['listo_para_guardar']) {
            $detalle = array_intersect_key($validado, array_flip(['faltantes', 'errores', 'duplicados']));
            if ($validado['duplicado_detectado']) {
                throw new _cliente_error_api('El código de producto ya existe.', 409, 'PRODUCTO_DUPLICADO', $detalle);
            }
            throw new _cliente_error_api('Existen campos de producto que requieren corrección.', 422,
                'DATOS_INVALIDOS', $detalle);
        }
        $registro = $alta ? $validado['datos'] : array_intersect_key($validado['datos'], $datos);
        $clave = isset($registro['cat_sat_cve_prod_id']) ? $this->claveSat($registro['cat_sat_cve_prod_id']) : null;
        $modelo = new com_producto($this->link);
        try {
            if ($alta) {
                $registro['codigo_sat'] = $clave;
                $resultado = $modelo->alta_registro(registro: $registro);
                $id = (int)($resultado->registro_id ?? 0);
            } else {
                $resultado = $modelo->modifica_api(registro: $registro, id: $id);
            }
        } catch (PDOException $e) {
            if ((int)($e->errorInfo[1] ?? 0) === 1062) {
                throw new _cliente_error_api('El código de producto ya existe.', 409, 'PRODUCTO_DUPLICADO');
            }
            throw $e;
        }
        if (errores::$error || (is_array($resultado) && !empty($resultado['error'])) || $id <= 0) {
            throw new _cliente_error_api('El modelo rechazó la escritura del producto.', 422, 'PRODUCTO_RECHAZADO');
        }
        if (!$alta && $clave !== null) {
            // El método heredado interpreta codigo_sat como ID cuando se incluye en el arreglo de modificación.
            $q = $this->link->prepare('UPDATE com_producto SET codigo_sat=? WHERE id=?');
            $q->execute([$clave, $id]);
        }
        $lectura = new _producto_lectura_api($this->link, $this->grupo, $this->usuario);
        $fila = $lectura->fila($id);
        return [$alta ? 201 : 200, ['exito' => true, 'id' => $id, 'registro' => _producto_lectura_api::registro($fila),
            'version' => $lectura->version($fila)]];
    }

    private function claveSat(int $id): string
    {
        $q = $this->link->prepare("SELECT codigo FROM cat_sat_cve_prod WHERE id=? AND status='activo'");
        $q->execute([$id]);
        $codigo = $q->fetchColumn();
        if (!is_string($codigo) || $codigo === '') {
            throw new _cliente_error_api('La clave SAT del producto no está activa.', 422, 'CATALOGO_INVALIDO');
        }
        return $codigo;
    }
}
