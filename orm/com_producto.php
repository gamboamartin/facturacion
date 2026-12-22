<?php
namespace gamboamartin\facturacion\models;
use gamboamartin\cat_sat\models\cat_sat_conf_imps;
use gamboamartin\errores\errores;
use stdClass;

class com_producto extends \gamboamartin\comercial\models\com_producto {


    /** Enriquece el catálogo ya leído; no mantiene precios entre solicitudes ni cambia documentos. */
    final public function precios_para_alta(array $productos, int $com_cliente_id): array
    {
        return $this->resolver_catalogo(productos: $productos, com_cliente_id: $com_cliente_id);
    }

    /** Alternativa propia al método final del paquete comercial. */
    final public function precio_aplicable(int $com_cliente_id, int $com_producto_id): float|array
    {
        $row = $this->precio_aplicable_row(com_cliente_id: $com_cliente_id, com_producto_id: $com_producto_id);
        if (errores::$error) return $row;
        return $row['com_producto_precio'];
    }

    /** Precio e impuestos observados juntos, para no mezclar lecturas de configuraciones diferentes. */
    final public function precio_aplicable_row(int $com_cliente_id, int $com_producto_id, ?string $fecha = null): array
    {
        $producto = $this->registro(registro_id: $com_producto_id, columnas_en_bruto: true, retorno_obj: true);
        if (errores::$error) return $this->error->error(mensaje: 'Error al obtener producto', data: $producto);
        $productos = $this->resolver_catalogo(productos: [[
            'com_producto_id' => $com_producto_id,
            'com_producto_precio' => $producto->precio,
            'cat_sat_conf_imps_id' => $producto->cat_sat_conf_imps_id,
        ]], com_cliente_id: $com_cliente_id, detalle: true, fecha: $fecha);
        if (errores::$error) return $productos;
        return $productos[0];
    }

    private function resolver_catalogo(array $productos, int $com_cliente_id, bool $detalle = false, ?string $fecha = null): array
    {
        if (count($productos) === 0) return [];
        $cliente = $com_cliente_id === 0 ? null : (new \gamboamartin\comercial\models\com_cliente(link: $this->link))->registro(
            registro_id: $com_cliente_id, columnas_en_bruto: true, retorno_obj: true);
        if (errores::$error) return $this->error->error(mensaje: 'Error al obtener cliente', data: $cliente);
        $primero = reset($productos);
        $this->precio_base_catalogo($primero['com_producto_precio']);
        $ids_catalogo = array_values(array_unique(array_map('intval', array_column($productos, 'com_producto_id'))));
        $in_catalogo = ['llave' => 'com_producto.id', 'values' => $ids_catalogo];
        $tipos = $cliente === null ? (object)['registros' => []] : (new \gamboamartin\comercial\models\com_conf_precio(link: $this->link))->filtro_and(
            filtro: ['com_tipo_cliente.id' => $cliente->com_tipo_cliente_id], in: $in_catalogo);
        if (errores::$error) return $this->error->error(mensaje: 'Error al obtener precio', data: $tipos);
        $por_tipo = [];
        try {
            foreach ($this->filtra_precio_legacy($tipos->registros, 'tipo_cliente', 'com_conf_precio_id') as $row) {
                $por_tipo[(int)$row['com_producto_id']][] = $row;
            }
        } catch (\PDOException) {
            return $this->error->error(mensaje: 'No se pudo verificar el estado del precio por tipo de cliente.', data: []);
        }
        if (count($por_tipo[(int)$primero['com_producto_id']] ?? []) > 1) return $this->error_precio_duplicado($por_tipo[(int)$primero['com_producto_id']]);
        $clientes = $cliente === null ? (object)['registros' => []] : (new \gamboamartin\comercial\models\com_precio_cliente(link: $this->link))->filtro_and(
            filtro: ['com_cliente.id' => $com_cliente_id], in: $in_catalogo);
        if (errores::$error) return $this->error->error(mensaje: 'Error al obtener precio', data: $clientes);
        $por_cliente = [];
        try {
            foreach ($this->filtra_precio_legacy($clientes->registros, 'cliente', 'com_precio_cliente_id') as $row) {
                $por_cliente[(int)$row['com_producto_id']][] = $row;
            }
        } catch (\PDOException) {
            return $this->error->error(mensaje: 'No se pudo verificar el estado del precio por cliente.', data: []);
        }
        $observados = [];
        foreach ($productos as $indice => $producto) {
            $id = (int)$producto['com_producto_id'];
            $base = $this->precio_base_catalogo($producto['com_producto_precio']);
            if (count($por_tipo[$id] ?? []) > 1) return $this->error_precio_duplicado($por_tipo[$id]);
            if (count($por_cliente[$id] ?? []) > 1) return $this->error_precio_duplicado($por_cliente[$id]);
            $tipo = isset($por_tipo[$id]) ? round($por_tipo[$id][0]['com_conf_precio_precio'], 2) : null;
            $especial = isset($por_cliente[$id]) ? round($por_cliente[$id][0]['com_precio_cliente_precio'], 2) : null;
            if (isset($por_cliente[$id])) $productos[$indice]['cat_sat_conf_imps_id'] = $por_cliente[$id][0]['cat_sat_conf_imps_id'];
            $productos[$indice]['com_producto_precio'] = round($especial ?? $tipo ?? $base, 2);
            $observados[$indice] = ['base' => $base, 'tipo' => $tipo, 'cliente' => $especial];
        }
        $fecha ??= _precio_producto_vigente::fecha_actual();
        $vigencias = (new com_precio_producto_vigencia(link: $this->link))->vigentes(
            com_productos_id: $ids_catalogo, com_cliente_id: $com_cliente_id, fecha: $fecha);
        if (errores::$error) return $this->error->error(mensaje: 'Error al obtener precios con vigencia', data: $vigencias);
        $por_producto = [];
        foreach ($vigencias as $row) $por_producto[(int)$row['com_producto_id']][] = $row;
        foreach ($productos as $indice => $producto) {
            $id = (int)$producto['com_producto_id'];
            try {
                $resuelto = _precio_producto_vigente::resolver(precio_base: $observados[$indice]['base'],
                    precio_tipo: $observados[$indice]['tipo'], precio_cliente: $observados[$indice]['cliente'],
                    vigencias: $por_producto[$id] ?? [], com_producto_id: $id, com_cliente_id: $com_cliente_id, fecha: $fecha);
            } catch (\DomainException $e) {
                return $this->error->error(mensaje: $e->getMessage(), data: ['com_producto_id' => $id]);
            }
            $productos[$indice]['com_producto_precio'] = $resuelto['precio'];
            if ($detalle) {
                $productos[$indice]['precio_origen'] = $resuelto['origen'];
                $productos[$indice]['precio_vigencia'] = $resuelto['vigencia'];
                $productos[$indice]['precios_observados'] = $observados[$indice];
                $productos[$indice]['precio_vigencia_disponible'] = $resuelto['cliente_vigente'] ?? $resuelto['global_vigente'];
                $productos[$indice]['precios_observados']['general_vigencia'] = $resuelto['global_vigente']['precio'] ?? null;
                $productos[$indice]['precios_observados']['cliente_vigencia'] = $resuelto['cliente_vigente']['precio'] ?? null;
            }
        }
        return $productos;
    }

    private function filtra_precio_legacy(array $filas, string $tipo, string $columna): array
    {
        // Los registros sin identidad no pueden tener una marca de configuración.
        if (!array_column($filas, $columna)) {
            return $filas;
        }
        return (new _producto_precio_estado($this->link))->aplicables($filas, $tipo, $columna);
    }

    /** Conserva la coerción float del método original, sin convertir texto inválido en cero. */
    private function precio_base_catalogo(float $precio): float
    {
        return $precio;
    }

    /** Rechaza las filas ambiguas observadas, sin releer ni mezclar versiones. */
    private function error_precio_duplicado(array $registros): array
    {
        $datos = (object)['n_registros' => count($registros), 'registros' => $registros];
        $error = $this->error->error(mensaje: 'Error existe mas de un precio', data: $datos);
        return $this->error->error(mensaje: 'Error al obtener precio', data: $error);
    }

    final public function alta_bd(array $keys_integra_ds = array('codigo', 'descripcion')): array|stdClass
    {
        if (!$this->precio_es_valido($this->registro)) {
            return $this->error->error(mensaje: 'El precio del producto debe ser numérico y finito',
                data: ['campo' => 'precio']);
        }

        $r_alta_bd = parent::alta_bd(keys_integra_ds: $keys_integra_ds); // TODO: Change the autogenerated stub
        if(errores::$error){
            return $this->error->error(mensaje: 'Error al dar de alta producto',data:  $r_alta_bd);
        }

        $r_alta_conf = $this->regenera_data_confs(cat_sat_conf_imps_id: $this->registro['cat_sat_conf_imps_id'],
            com_producto_id:  $r_alta_bd->registro_id);
        if(errores::$error){
            return $this->error->error(mensaje: 'Error al insertar configuracion',data:  $r_alta_conf);
        }


        return $r_alta_bd;
    }

    final public function elimina_bd(int $id): array|stdClass
    {
        $filtro['com_producto.id'] = $id;
        $r_elimina_tr = (new fc_conf_traslado(link: $this->link))->elimina_con_filtro_and(filtro: $filtro);
        if(errores::$error){
            return $this->error->error(mensaje: 'Error al eliminar conf traslado',data:  $r_elimina_tr);
        }
        $r_elimina_re = (new fc_conf_retenido(link: $this->link))->elimina_con_filtro_and(filtro: $filtro);
        if(errores::$error){
            return $this->error->error(mensaje: 'Error al eliminar conf retencion',data:  $r_elimina_re);
        }
        $r_fc_conf_aut_producto = (new fc_conf_aut_producto(link: $this->link))->elimina_con_filtro_and(filtro: $filtro);
        if(errores::$error){
            return $this->error->error(mensaje: 'Error al eliminar fc_conf_aut_producto',data:  $r_fc_conf_aut_producto);
        }

        $r_elimina_bd = parent::elimina_bd(id: $id); // TODO: Change the autogenerated stub
        if(errores::$error){
            return $this->error->error(mensaje: 'Error al eliminar',data:  $r_elimina_bd);
        }
        return $r_elimina_bd;

    }

    private function fc_conf_ins(int $com_producto_id, array $conf): array
    {
        $fc_conf_ins['com_producto_id'] = $com_producto_id;
        $fc_conf_ins['cat_sat_tipo_factor_id'] = $conf['cat_sat_tipo_factor_id'];
        $fc_conf_ins['cat_sat_factor_id'] = $conf['cat_sat_factor_id'];
        $fc_conf_ins['cat_sat_tipo_impuesto_id'] = $conf['cat_sat_tipo_impuesto_id'];
        return $fc_conf_ins;
    }

    private function inserta_conf(int $com_producto_id, array $conf, string $entidad){
        $fc_conf = $this->fc_conf_ins(com_producto_id: $com_producto_id,conf:  $conf);
        if(errores::$error){
            return $this->error->error(mensaje: 'Error al maquetar conf',data:  $fc_conf);
        }

        $r_alta_conf = new stdClass();

        if($entidad === 'fc_conf_retenido'){
            $r_alta_conf = (new fc_conf_retenido(link: $this->link))->alta_registro(registro: $fc_conf);
            if(errores::$error){
                return $this->error->error(mensaje: 'Error al insertar¿ configuracion',data:  $r_alta_conf);
            }
        }
        if($entidad === 'fc_conf_traslado'){
            $r_alta_conf = (new fc_conf_traslado(link: $this->link))->alta_registro(registro: $fc_conf);
            if(errores::$error){
                return $this->error->error(mensaje: 'Error al insertar¿ configuracion',data:  $r_alta_conf);
            }
        }
        return $r_alta_conf;


    }

    private function inserta_configuraciones(int $com_producto_id, array $configuraciones, string $entidad){
        $confs = array();
        foreach ($configuraciones as $conf){

            $r_alta_conf = $this->inserta_conf(com_producto_id: $com_producto_id,conf:  $conf, entidad: $entidad);
            if(errores::$error){
                return $this->error->error(mensaje: 'Error al insertar configuracion',data:  $r_alta_conf);
            }
            $confs[] = $r_alta_conf;
        }
        return $confs;
    }

    private function inserta_configuraciones_impuestos(int $com_producto_id, array $retenciones, array $traslados){
        $data = new stdClass();
        $r_alta_conf = $this->inserta_configuraciones(com_producto_id: $com_producto_id,
            configuraciones:  $retenciones,entidad:  'fc_conf_retenido');
        if(errores::$error){
            return $this->error->error(mensaje: 'Error al insertar configuracion',data:  $r_alta_conf);
        }
        $data->fc_conf_retencion = $r_alta_conf;

        $r_alta_conf = $this->inserta_configuraciones(com_producto_id: $com_producto_id,
            configuraciones:  $traslados,entidad:  'fc_conf_traslado');
        if(errores::$error){
            return $this->error->error(mensaje: 'Error al insertar configuracion',data:  $r_alta_conf);
        }
        $data->fc_conf_traslado = $r_alta_conf;


        return $data;
    }

    private function inserta_data_confs(int $cat_sat_conf_imps_id, int $com_producto_id){
        $confs = (new cat_sat_conf_imps(link: $this->link))->get_impuestos(cat_sat_conf_imps_id: $cat_sat_conf_imps_id);
        if(errores::$error){
            return $this->error->error(mensaje: 'Error al obtener confs',data:  $confs);
        }

        $retenciones = $confs->retenciones;
        $traslados = $confs->traslados;

        $r_alta_conf = $this->inserta_configuraciones_impuestos(com_producto_id: $com_producto_id,
            retenciones:  $retenciones,traslados:   $traslados);
        if(errores::$error){
            return $this->error->error(mensaje: 'Error al insertar configuracion',data:  $r_alta_conf);
        }

        return $r_alta_conf;
    }

    final public function modifica_bd(array $registro, int $id, bool $reactiva = false,
                                      array $keys_integra_ds = array('codigo', 'descripcion')): array|stdClass
    {
        if (!$this->precio_es_valido($registro)) {
            return $this->error->error(mensaje: 'El precio del producto debe ser numérico y finito',
                data: ['campo' => 'precio']);
        }
        $r_modifica_bd = parent::modifica_bd($registro, $id, $reactiva, $keys_integra_ds); // TODO: Change the autogenerated stub
        if(errores::$error){
            return $this->error->error(mensaje: 'Error al modificar configuracion',data:  $r_modifica_bd);
        }

        $com_producto = $this->registro(registro_id: $id, retorno_obj: true);
        if(errores::$error){
            return $this->error->error(mensaje: 'Error al obtener producto',data:  $com_producto);
        }


        $r_alta_conf = $this->regenera_data_confs(cat_sat_conf_imps_id: $com_producto->cat_sat_conf_imps_id,
            com_producto_id:  $id);
        if(errores::$error){
            return $this->error->error(mensaje: 'Error al insertar configuracion',data:  $r_alta_conf);
        }

        return $r_modifica_bd;

    }

    /** Las actualizaciones parciales conservan el precio cuando no lo reciben. */
    private function precio_es_valido(array $registro): bool
    {
        return !array_key_exists('precio', $registro)
            || (is_numeric($registro['precio']) && is_finite((float)$registro['precio']));
    }

    /** Cambiar solo el precio no debe regenerar la configuración fiscal del producto. */
    final public function cambia_precio_base(int $id, string $precio): array|stdClass
    {
        return $this->modifica_api(registro: ['precio' => _precio_producto_vigente::normalizar_precio($precio)], id: $id);
    }

    /** Conserva los impuestos materializados en una actualización parcial. */
    final public function modifica_api(array $registro, int $id): array|stdClass
    {
        if (!$this->precio_es_valido($registro)) {
            return $this->error->error(mensaje: 'El precio del producto debe ser numérico y finito',
                data: ['campo' => 'precio']);
        }

        $fiscales = array_intersect_key($registro, ['cat_sat_conf_imps_id' => true, 'cat_sat_obj_imp_id' => true]);
        if ($fiscales) {
            $actual = $this->registro(registro_id: $id, columnas_en_bruto: true, retorno_obj: true);
            if (errores::$error) {
                return $actual;
            }
            foreach ($fiscales as $campo => $valor) {
                if ((int)$valor !== (int)($actual->$campo ?? 0)) {
                    return $this->modifica_bd(registro: $registro, id: $id);
                }
            }
        }
        return parent::modifica_bd(registro: $registro, id: $id);
    }

    final public function regenera_data_confs(int $cat_sat_conf_imps_id, int $com_producto_id){
        $filtro['com_producto.id'] = $com_producto_id;
        $del = (new fc_conf_traslado(link: $this->link))->elimina_con_filtro_and(filtro: $filtro);
        if(errores::$error){
            return $this->error->error(mensaje: 'Error al eliminar configuracion',data:  $del);
        }
        $del = (new fc_conf_retenido(link: $this->link))->elimina_con_filtro_and(filtro: $filtro);
        if(errores::$error){
            return $this->error->error(mensaje: 'Error al eliminar configuracion',data:  $del);
        }

        $inserta_data_confs = $this->inserta_data_confs(
            cat_sat_conf_imps_id: $cat_sat_conf_imps_id,com_producto_id:  $com_producto_id);
        if(errores::$error){
            return $this->error->error(mensaje: 'Error al insertar configuracion',data:  $inserta_data_confs);
        }

        return $inserta_data_confs;


    }


}
