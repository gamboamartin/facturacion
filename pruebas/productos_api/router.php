<?php
declare(strict_types=1);

namespace gamboamartin\cat_sat\models {
    final class cat_sat_conf_imps
    {
        public function __construct(private readonly \PDO $link)
        {
        }

        public function get_impuestos(int $id): object
        {
            $impuestos = new \stdClass();
            foreach (['traslados' => 'cat_sat_traslado_conf', 'retenciones' => 'cat_sat_retencion_conf'] as $tipo => $tabla) {
                $q = $this->link->prepare("SELECT f.factor AS cat_sat_factor_factor, t.codigo AS cat_sat_tipo_factor_codigo
                    FROM $tabla conf JOIN cat_sat_factor f ON f.id=conf.cat_sat_factor_id
                    JOIN cat_sat_tipo_factor t ON t.id=conf.cat_sat_tipo_factor_id WHERE conf.cat_sat_conf_imps_id=?");
                $q->execute([$id]);
                $impuestos->$tipo = $q->fetchAll(\PDO::FETCH_ASSOC);
            }
            return $impuestos;
        }
    }
}

namespace gamboamartin\facturacion\models {
    /** Se sustituye el ORM de escritura. El router, la ACL y la transacción usan código real. */
    final class com_producto
    {
        public array $campos_tabla = ['codigo','descripcion','precio','cat_sat_cve_prod_id','cat_sat_unidad_id',
            'cat_sat_obj_imp_id','cat_sat_conf_imps_id','com_tipo_producto_id'];
        public array $campos_obligatorios = ['codigo','descripcion','precio','cat_sat_cve_prod_id','cat_sat_unidad_id',
            'cat_sat_obj_imp_id','cat_sat_conf_imps_id','com_tipo_producto_id'];

        public function __construct(private readonly \PDO $link)
        {
        }

        public function status(string $campo, int $registro_id): object
        {
            $q = $this->link->prepare("UPDATE com_producto SET status=IF(status='activo','inactivo','activo') WHERE id=?");
            $q->execute([$registro_id]);
            return (object)['registro_id'=>$registro_id];
        }

        public function alta_registro(array $registro): object
        {
            $columnas = [...$this->campos_tabla, 'codigo_sat'];
            $fila = array_intersect_key($registro, array_flip($columnas));
            $q = $this->link->prepare('INSERT INTO com_producto (' . implode(',', array_keys($fila)) . ') VALUES ('
                . implode(',', array_fill(0, count($fila), '?')) . ')');
            $q->execute(array_values($fila));
            return (object)['registro_id'=>(int)$this->link->lastInsertId()];
        }

        public function modifica_bd(array $registro, int $id): object
        {
            $fila = array_intersect_key($registro, array_flip($this->campos_tabla));
            $set = array_map(static fn(string $campo): string => "$campo=?", array_keys($fila));
            $q = $this->link->prepare('UPDATE com_producto SET ' . implode(',', $set) . ' WHERE id=?');
            $q->execute([...array_values($fila),$id]);
            return (object)['registro_id'=>$id];
        }

        public function modifica_api(array $registro, int $id): object
        {
            return $this->modifica_bd($registro, $id);
        }

        public function precio_aplicable_row(int $cliente, int $producto, ?string $fecha = null): array
        {
            $q = $this->link->prepare('SELECT precio,cat_sat_conf_imps_id FROM com_producto WHERE id=?');
            $q->execute([$producto]);
            $fila = $q->fetch(\PDO::FETCH_ASSOC);
            $q = $this->link->prepare('SELECT * FROM com_precio_producto_vigencia WHERE com_producto_id=?');
            $q->execute([$producto]);
            $r = _precio_producto_vigente::resolver((float)$fila['precio'],null,null,$q->fetchAll(\PDO::FETCH_ASSOC),
                $producto,$cliente,$fecha ?? _precio_producto_vigente::fecha_actual());
            return [
                'com_producto_precio'=>$r['precio'],'cat_sat_conf_imps_id'=>$fila['cat_sat_conf_imps_id'],
                'precio_origen'=>$r['origen'],'precio_vigencia'=>$r['vigencia'],'precio_vigencia_disponible'=>$r['vigencia'],
                'precios_observados'=>['base'=>$fila['precio'],'tipo'=>null,'cliente'=>null,
                    'general_vigencia'=>$r['origen'] === 'global_vigente' ? $r['vigencia']['precio'] : null,
                    'cliente_vigencia'=>$r['origen'] === 'cliente_vigente' ? $r['vigencia']['precio'] : null],
            ];
        }

        public function elimina_bd(int $id): object
        {
            if (!$this->link->inTransaction()) {
                throw new \RuntimeException('El doble requiere la transacción de la API.');
            }
            $q = $this->link->prepare('DELETE FROM com_producto WHERE id=?');
            $q->execute([$id]);
            return (object)['registro_id'=>$id];
        }
    }
}

namespace {
    require dirname(__DIR__) . '/clientes_api/router.php';
}
