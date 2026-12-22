<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use InvalidArgumentException;
use PDO;
use PDOException;
use PDOStatement;
use RuntimeException;
use Throwable;

/** Flujo opcional previo a factura. No hereda capacidades fiscales del ORM. */
final class fc_prefactura
{
    private readonly int $usuarioId;
    private readonly _prefactura_acceso $acceso;

    public function __construct(private readonly PDO $link, int $usuarioId = 0)
    {
        $this->usuarioId = $usuarioId > 0 ? $usuarioId : _prefactura_acceso::usuario_sesion();
        $this->acceso = new _prefactura_acceso($link, $this->usuarioId);
    }

    public function permisos(): array { return $this->acceso->permisos(); }

    public function catalogos(string $busquedaFactura = ''): array
    {
        $permisos = $this->permisos();
        if (!in_array(true, $permisos, true)) { throw new RuntimeException('No tienes acceso a prefacturas.', 403); }
        return $this->catalogos_captura(busquedaFactura: $busquedaFactura);
    }

    public function listar(array $filtros = [], int $pagina = 1, int $limite = 20): array
    {
        $this->acceso->exigir('lista');
        if ($pagina < 1 || !in_array($limite, [20,50,100], true)) { throw new InvalidArgumentException('La página no es válida.'); }
        if (array_diff(array_keys($filtros), ['q','estado','desde','hasta','fc_csd_id','com_sucursal_id'])) { throw new InvalidArgumentException('Los filtros no son válidos.'); }
        $where = [];$params = [];
        $q = $filtros['q'] ?? '';
        if (!is_string($q) || mb_strlen($q) > 150) { throw new InvalidArgumentException('La búsqueda no es válida.'); }
        if (trim($q) !== '') {
            $where[] = "(p.codigo LIKE ? ESCAPE '!' OR c.rfc LIKE ? ESCAPE '!' OR c.razon_social LIKE ? ESCAPE '!')";
            $valor = '%'.strtr(trim($q), ['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
            array_push($params, $valor, $valor, $valor);
        }
        $estado = $filtros['estado'] ?? '';
        if ($estado !== '') {
            if (!in_array($estado, ['borrador','facturada','anulada'], true)) { throw new InvalidArgumentException('El estado no es válido.'); }
            $where[] = 'p.estado=?';$params[] = $estado;
        }
        foreach (['fc_csd_id','com_sucursal_id'] as $campo) {
            if (($filtros[$campo] ?? '') !== '') { $where[] = 'p.'.$campo.'=?';$params[] = $this->id($filtros[$campo]); }
        }
        foreach (['desde'=>'>=','hasta'=>'<='] as $campo=>$operador) {
            if (($filtros[$campo] ?? '') !== '') {
                $fecha = _prefactura::fecha($filtros[$campo]);
                $where[] = 'p.fecha'.$operador.'?';$params[] = $campo === 'hasta' ? substr($fecha, 0, 10).' 23:59:59' : $fecha;
            }
        }
        $from = ' FROM fc_prefactura p INNER JOIN com_sucursal s ON s.id=p.com_sucursal_id INNER JOIN com_cliente c ON c.id=s.com_cliente_id';
        // La aprobación no modifica el ciclo comercial (borrador/facturada/anulada).
        // Proyecta la última revisión en la misma consulta, sin una consulta por fila.
        $validacion = 'NULL AS validacion_estado';
        if (_prefactura_validacion::disponible($this->link)) {
            $from .= ' LEFT JOIN fc_prefactura_validacion_solicitud v ON v.id=(SELECT MAX(vu.id)
                FROM fc_prefactura_validacion_solicitud vu WHERE vu.prefactura_id=p.id AND '._factura_correccion::ES_OPERATIVA.')';
            $validacion = "CASE WHEN v.id IS NULL THEN NULL
                WHEN p.estado='borrador' AND (v.revision_prefactura<>p.revision OR v.huella_prefactura<>p.huella) THEN 'invalidada'
                ELSE v.estado END AS validacion_estado";
        }
        $where = $where ? ' WHERE '.implode(' AND ', $where) : '';
        $total = (int)$this->sql('SELECT COUNT(*)'.$from.$where, $params)->fetchColumn();
        $paginas = max(1, (int)ceil($total / $limite));$pagina = min($pagina, $paginas);
        $registros = $this->sql('SELECT p.id,p.codigo,p.estado,p.revision,p.fecha,p.total,p.fc_csd_id,p.com_sucursal_id,
            c.rfc AS receptor_rfc,c.razon_social AS receptor,'.$validacion.',
            (SELECT pf.factura_id FROM fc_prefactura_factura pf WHERE pf.prefactura_id=p.id) AS fc_factura_id'.$from.$where.
            ' ORDER BY p.id DESC LIMIT '.$limite.' OFFSET '.(($pagina - 1) * $limite), $params)->fetchAll(PDO::FETCH_ASSOC);
        return compact('registros','total','pagina','paginas','limite');
    }

    public function obtener(int $id, string $accion = 'consulta'): array
    {
        if (!in_array($accion, ['consulta','modifica','genera_pdf','modifica_bd','anular','crear_factura','vincular_factura'], true)) {
            throw new InvalidArgumentException('La acción de consulta no es válida.');
        }
        $this->acceso->exigir($accion);
        return $this->registro($id);
    }

    public function crear(array $datos, ?callable $registrarOrigen = null): array
    {
        $this->acceso->exigir('alta_bd');
        return $this->transaccion(function () use ($datos, $registrarOrigen): array {
            $this->acceso->exigir('alta_bd');
            $captura = (new _prefactura())->normalizar($datos, $this->catalogos_captura($datos));
            $codigo = (new _prefactura_folios($this->link, $this->usuarioId))->reservar();
            $h = $captura['cabecera'];$t = $captura['totales'];
            $this->sql('INSERT INTO fc_prefactura(codigo,fc_csd_id,com_sucursal_id,cat_sat_moneda_id,fecha,
                subtotal,descuento,traslados,retenciones,total,captura,huella,usuario_alta_id,usuario_update_id)
                VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [$codigo,$h['fc_csd_id'],$h['com_sucursal_id'],$h['cat_sat_moneda_id'],$h['fecha'],
                $t['subtotal'],$t['descuento'],$t['traslados'],$t['retenciones'],$t['total'],$this->json($captura),_prefactura::huella($captura),$this->usuarioId,$this->usuarioId]);
            $registro = $this->registro((int)$this->link->lastInsertId());
            if ($registrarOrigen !== null) {
                $registrarOrigen($registro);
            }
            return $registro;
        });
    }

    public function actualizar(int $id, int $revision, array $datos): array
    {
        $this->acceso->exigir('modifica_bd');
        return $this->transaccion(function () use ($id,$revision,$datos): array {
            $actual = $this->registro($id, true);$this->editable($actual, $revision);
            $this->acceso->exigir('modifica_bd');
            $captura = (new _prefactura())->normalizar($datos, $this->catalogos_captura($datos));
            $h = $captura['cabecera'];$t = $captura['totales'];
            $this->sql('UPDATE fc_prefactura SET fc_csd_id=?,com_sucursal_id=?,cat_sat_moneda_id=?,fecha=?,
                subtotal=?,descuento=?,traslados=?,retenciones=?,total=?,captura=?,huella=?,revision=revision+1,usuario_update_id=? WHERE id=? AND revision=?',
                [$h['fc_csd_id'],$h['com_sucursal_id'],$h['cat_sat_moneda_id'],$h['fecha'],$t['subtotal'],$t['descuento'],
                    $t['traslados'],$t['retenciones'],$t['total'],$this->json($captura),_prefactura::huella($captura),$this->usuarioId,$id,$revision]);
            if (_prefactura_validacion::disponible($this->link)) {
                (new _prefactura_validacion($this->link, $this->usuarioId))->invalidar_por_cambio($id, $this->usuarioId);
            }
            return $this->registro($id);
        });
    }

    public function anular(int $id, int $revision): array
    {
        $this->acceso->exigir('anular');
        return $this->transaccion(function () use ($id,$revision): array {
            $actual = $this->registro($id, true);$this->editable($actual, $revision);
            $this->acceso->exigir('anular');
            if (_prefactura_validacion::disponible($this->link)) {
                (new _prefactura_validacion($this->link, $this->usuarioId))->invalidar_por_cambio($id, $this->usuarioId);
            }
            $this->sql("UPDATE fc_prefactura SET estado='anulada',revision=revision+1,usuario_update_id=? WHERE id=? AND revision=?", [$this->usuarioId,$id,$revision]);
            return $this->registro($id);
        });
    }

    public function crear_factura(int $id, int $revision, string $fecha): array
    {
        $this->acceso->exigir('crear_factura');$this->acceso->exigir_factura('alta_bd');
        $fecha = _prefactura::fecha($fecha);
        $inicial = $this->registro($id);
        $csdId = $inicial['cabecera']['fc_csd_id'];
        return (new bloqueo_uso_csd($this->link))->ejecutar($csdId, function () use ($id,$revision,$fecha,$csdId): array {
            return $this->transaccion(function () use ($id,$revision,$fecha,$csdId): array {
                $actual = $this->registro($id, true);
                $this->acceso->exigir('crear_factura');$this->acceso->exigir_factura('alta_bd');
                if ($actual['fc_factura_id'] !== null) { return ['fc_factura_id'=>$actual['fc_factura_id'],'reutilizado'=>true]; }
                $this->editable($actual, $revision);
                _aguaban_prefactura::exigir_envio_vigente($this->link, $id, $revision);
                if ($actual['cabecera']['fc_csd_id'] !== $csdId) { throw new RuntimeException('El CSD de la prefactura cambió. Actualiza la pantalla.', 409); }
                if ($actual['partidas'] === []) { throw new InvalidArgumentException('Agrega al menos un concepto antes de crear la factura.'); }
                if (_prefactura_validacion::disponible($this->link)) {
                    (new _prefactura_validacion($this->link, $this->usuarioId))->exigir_creacion($actual);
                }
                $adapter = new _prefactura_factura($this->link, $this->usuarioId);
                $facturaId = $adapter->crear($actual, $fecha);
                $this->relacionar($actual, $facturaId, 'creada');
                return ['fc_factura_id'=>$facturaId,'reutilizado'=>false];
            });
        });
    }

    public function vincular_factura(int $id, int $revision, int $facturaId): array
    {
        $this->acceso->exigir('vincular_factura');$this->acceso->exigir_factura('consulta');
        $facturaId = $this->id($facturaId);
        return $this->transaccion(function () use ($id,$revision,$facturaId): array {
            $actual = $this->registro($id, true);
            $this->acceso->exigir('vincular_factura');$this->acceso->exigir_factura('consulta');
            if ($actual['fc_factura_id'] !== null) {
                if ($actual['fc_factura_id'] !== $facturaId) { throw new RuntimeException('La prefactura ya tiene otra factura relacionada.', 409); }
                return ['fc_factura_id'=>$facturaId,'reutilizado'=>true];
            }
            $this->editable($actual, $revision);
            _aguaban_prefactura::exigir_envio_vigente($this->link, $id, $revision);
            if (_prefactura_validacion::disponible($this->link)) {
                (new _prefactura_validacion($this->link, $this->usuarioId))->exigir_creacion($actual);
            }
            (new _prefactura_factura($this->link, $this->usuarioId))->comprobar_compatible($actual, $facturaId);
            $this->relacionar($actual, $facturaId, 'vinculada');
            return ['fc_factura_id'=>$facturaId,'reutilizado'=>false];
        });
    }

    public function por_factura(int $facturaId): ?array
    {
        $this->acceso->exigir('consulta');$this->acceso->exigir_factura('consulta');
        $id = $this->sql('SELECT prefactura_id FROM fc_prefactura_factura WHERE factura_id=?', [$this->id($facturaId)])->fetchColumn();
        return $id === false ? null : $this->registro((int)$id);
    }

    private function relacionar(array $prefactura, int $facturaId, string $origen): void
    {
        $this->sql('INSERT INTO fc_prefactura_factura(prefactura_id,factura_id,origen,revision_prefactura,huella,usuario_alta_id)
            VALUES(?,?,?,?,?,?)', [$prefactura['id'],$facturaId,$origen,$prefactura['revision'],$prefactura['huella'],$this->usuarioId]);
        $this->sql("UPDATE fc_prefactura SET estado='facturada',revision=revision+1,usuario_update_id=? WHERE id=?", [$this->usuarioId,$prefactura['id']]);
        if (_prefactura_validacion::disponible($this->link)) {
            (new _prefactura_validacion($this->link, $this->usuarioId))->registrar_conversion((int)$prefactura['id'], $facturaId);
        }
    }

    private function editable(array $registro, int $revision): void
    {
        if ($registro['estado'] !== 'borrador' || $registro['fc_factura_id'] !== null) { throw new RuntimeException('La prefactura ya no admite cambios.', 409); }
        if ($revision <= 0 || $registro['revision'] !== $revision) { throw new RuntimeException('La prefactura cambió. Actualiza la página antes de continuar.', 409); }
    }

    private function registro(int $id, bool $bloquear = false): array
    {
        $this->id($id);
        $r = $this->sql('SELECT * FROM fc_prefactura WHERE id=?'.($bloquear ? ' FOR UPDATE' : ''), [$id])->fetch(PDO::FETCH_ASSOC);
        if (!is_array($r)) { throw new RuntimeException('No se encontró la prefactura.', 404); }
        $captura = json_decode($r['captura'], true, 64, JSON_THROW_ON_ERROR);
        if (!is_array($captura) || !hash_equals($r['huella'], _prefactura::huella($captura))) { throw new RuntimeException('La captura de la prefactura no es consistente.'); }
        $facturaId = $this->sql('SELECT factura_id FROM fc_prefactura_factura WHERE prefactura_id=?'.($bloquear ? ' FOR UPDATE' : ''), [$id])->fetchColumn();
        return ['id'=>(int)$r['id'],'codigo'=>$r['codigo'],'estado'=>$r['estado'],'revision'=>(int)$r['revision'],
            'huella'=>$r['huella'],'fc_factura_id'=>$facturaId === false ? null : (int)$facturaId,
            'fecha_alta'=>$r['fecha_alta'],'fecha_update'=>$r['fecha_update']] + $captura;
    }

    private function transaccion(callable $trabajo): array
    {
        if ($this->link->inTransaction() || (int)$this->sql('SELECT @@autocommit')->fetchColumn() !== 1) { throw new RuntimeException('La operación requiere una transacción propia.'); }
        $this->motores(['fc_prefactura','fc_prefactura_factura']);
        $this->link->beginTransaction();
        try {
            // Un mismo orden de bloqueos evita cruzar edición y aprobación concurrentes.
            if (_prefactura_validacion::disponible($this->link)) {
                (new _prefactura_validacion($this->link, $this->usuarioId))->bloquear_operacion_documento();
            }
            $resultado = $trabajo();
            $this->link->commit();
            return $resultado;
        }
        catch (Throwable $error) { if ($this->link->inTransaction()) { $this->link->rollBack(); }throw $error; }
    }

    private function motores(array $tablas): void
    {
        foreach ($tablas as $tabla) {
            $engine = $this->sql('SELECT ENGINE FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?', [$tabla])->fetchColumn();
            if (strcasecmp((string)$engine, 'InnoDB') !== 0) { throw new RuntimeException('Prefacturas requiere sus tablas transaccionales InnoDB.'); }
        }
    }

    private function catalogos_captura(array $datos = [], string $busquedaFactura = ''): array
    {
        $relaciones = $datos['relaciones'] ?? [];
        if (!is_array($relaciones) || !array_is_list($relaciones) || count($relaciones) > 100) {
            throw new InvalidArgumentException('La captura admite hasta 100 comprobantes relacionados en una lista válida.');
        }
        if (!mb_check_encoding($busquedaFactura, 'UTF-8') || mb_strlen($busquedaFactura, 'UTF-8') > 150
            || preg_match('/[\x00-\x1F\x7F]/u', $busquedaFactura)) {
            throw new InvalidArgumentException('La búsqueda de facturas debe tener como máximo 150 caracteres válidos.');
        }
        $out = [];
        foreach (['cat_sat_forma_pago','cat_sat_metodo_pago','cat_sat_moneda','cat_sat_uso_cfdi','cat_sat_tipo_de_comprobante',
            'cat_sat_regimen_fiscal','cat_sat_obj_imp','cat_sat_conf_imps','cat_sat_tipo_relacion','cat_sat_tipo_factor',
            'cat_sat_tipo_impuesto','com_tipo_producto'] as $tabla) {
            $out[$tabla] = $this->sql('SELECT id,codigo,descripcion FROM '.$tabla." WHERE status='activo' ORDER BY codigo,id")->fetchAll(PDO::FETCH_ASSOC);
        }
        $out['cat_sat_tipo_de_comprobante'] = array_values(array_filter($out['cat_sat_tipo_de_comprobante'], static fn(array $r): bool => $r['codigo'] === 'I'));
        $out['cat_sat_factor'] = $this->sql("SELECT id,codigo,codigo AS descripcion,CAST(factor AS CHAR) AS factor FROM cat_sat_factor WHERE status='activo' ORDER BY factor,id")->fetchAll(PDO::FETCH_ASSOC);
        $out['fc_csd'] = $this->sql("SELECT c.id,c.codigo,c.descripcion_select AS descripcion,c.serie,e.id AS empresa_id,
            e.rfc AS emisor_rfc,e.razon_social AS emisor,e.cat_sat_regimen_fiscal_id,s.dp_calle_pertenece_id,r.codigo AS regimen_codigo
            FROM fc_csd c INNER JOIN org_sucursal s ON s.id=c.org_sucursal_id INNER JOIN org_empresa e ON e.id=s.org_empresa_id
            INNER JOIN cat_sat_regimen_fiscal r ON r.id=e.cat_sat_regimen_fiscal_id
            WHERE c.status='activo' AND s.status='activo' AND e.status='activo' ORDER BY c.id")->fetchAll(PDO::FETCH_ASSOC);
        $out['com_sucursal'] = $this->sql("SELECT s.id,s.codigo,CONCAT(c.rfc,' ',c.razon_social,' · ',s.descripcion) AS descripcion,
            c.id AS cliente_id,c.rfc AS receptor_rfc,c.razon_social AS receptor,c.cat_sat_regimen_fiscal_id,s.dp_calle_pertenece_id,c.com_tipo_cliente_id,c.cat_sat_metodo_pago_id,c.cat_sat_forma_pago_id,c.cat_sat_moneda_id,c.cat_sat_uso_cfdi_id,
            CASE WHEN d.id IS NOT NULL AND cp.id IS NOT NULL THEN 1 ELSE 0 END AS domicilio_completo,d.descripcion_select AS domicilio_fiscal,cp.descripcion AS codigo_postal,CONCAT(rf.codigo,' ',rf.descripcion) AS regimen_fiscal
            FROM com_sucursal s INNER JOIN com_cliente c ON c.id=s.com_cliente_id
            LEFT JOIN dp_calle_pertenece d ON d.id=s.dp_calle_pertenece_id
            LEFT JOIN dp_colonia_postal col ON col.id=d.dp_colonia_postal_id LEFT JOIN dp_cp cp ON cp.id=col.dp_cp_id
            INNER JOIN cat_sat_regimen_fiscal rf ON rf.id=c.cat_sat_regimen_fiscal_id
            WHERE s.status='activo' AND c.status='activo' ORDER BY c.razon_social,s.id")->fetchAll(PDO::FETCH_ASSOC);
        $out['com_tipo_cambio'] = $this->sql("SELECT id,codigo,descripcion_select AS descripcion,cat_sat_moneda_id,CAST(monto AS CHAR) AS monto,fecha
            FROM com_tipo_cambio WHERE status='activo' ORDER BY fecha DESC,id DESC")->fetchAll(PDO::FETCH_ASSOC);
        $out['dp_calle_pertenece'] = $this->sql("SELECT id,codigo,descripcion_select AS descripcion FROM dp_calle_pertenece WHERE status='activo' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
        $out['com_producto'] = $this->sql("SELECT p.id,p.codigo,p.descripcion,CAST(p.precio AS CHAR) AS precio,p.aplica_predial,p.cat_sat_obj_imp_id,
            p.cat_sat_conf_imps_id,p.cat_sat_unidad_id,p.cat_sat_producto_id,CONCAT(u.codigo,' ',u.descripcion) AS unidad,
            COALESCE(NULLIF(p.codigo_sat,''),sat.codigo) AS clave_sat
            FROM com_producto p INNER JOIN cat_sat_unidad u ON u.id=p.cat_sat_unidad_id
            LEFT JOIN cat_sat_producto sat ON sat.id=p.cat_sat_producto_id WHERE p.status='activo' ORDER BY p.descripcion,p.id")->fetchAll(PDO::FETCH_ASSOC);
        foreach (['traslados'=>'cat_sat_traslado_conf','retenciones'=>'cat_sat_retencion_conf'] as $clase=>$tabla) {
            $filas = $this->sql('SELECT cat_sat_conf_imps_id,cat_sat_tipo_factor_id,cat_sat_factor_id,cat_sat_tipo_impuesto_id FROM '.$tabla." WHERE status='activo' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($out['cat_sat_conf_imps'] as &$config) {
                $config[$clase] = [];
                foreach ($filas as $fila) {
                    if ((int)$fila['cat_sat_conf_imps_id'] === (int)$config['id']) {
                        unset($fila['cat_sat_conf_imps_id']);$config[$clase][] = $fila;
                    }
                }
            }
            unset($config);
        }
        $estado_precio = new _producto_precio_estado($this->link);
        $precios_cliente = $this->sql("SELECT id,com_producto_id,com_cliente_id,cat_sat_conf_imps_id,
            CAST(precio AS CHAR) AS precio FROM com_precio_cliente WHERE status='activo'")->fetchAll(PDO::FETCH_ASSOC);
        $precios_tipo_cliente = $this->sql("SELECT id,com_producto_id,com_tipo_cliente_id,
            CAST(precio AS CHAR) AS precio FROM com_conf_precio WHERE status='activo'")->fetchAll(PDO::FETCH_ASSOC);
        $sin_id = static fn(array $fila): array => array_diff_key($fila, ['id'=>true]);
        $out['precios_cliente'] = array_values(array_map($sin_id,$estado_precio->aplicables($precios_cliente,'cliente','id')));
        $out['precios_tipo_cliente'] = array_values(array_map($sin_id,$estado_precio->aplicables($precios_tipo_cliente,'tipo_cliente','id')));
        $out['precios_vigentes'] = [];
        $existe = $this->sql("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='com_precio_producto_vigencia'")->fetchColumn();
        if ((int)$existe > 0) { $out['precios_vigentes'] = $this->sql("SELECT com_producto_id,com_cliente_id,CAST(precio AS CHAR) AS precio,vigente_desde,vigente_hasta FROM com_precio_producto_vigencia WHERE status='activo'")->fetchAll(PDO::FETCH_ASSOC); }
        $out['fecha_precios'] = _precio_producto_vigente::fecha_actual();
        $out['fc_factura'] = [];
        try { $this->acceso->exigir_factura('consulta');$puede = true; }
        catch (RuntimeException $error) { if ($error->getCode() !== 403) { throw $error; }$puede = false; }
        if ($puede) {
            $ids = [];
            foreach ($datos['relaciones'] ?? [] as $relacion) { if (is_array($relacion) && ($relacion['fc_factura_id'] ?? '') !== '') { $ids[] = $this->id($relacion['fc_factura_id']); } }
            $where = $ids ? ' AND f.id IN ('.implode(',', array_fill(0, count($ids), '?')).')' : '';
            $parametros = $ids;
            if ($ids === [] && trim($busquedaFactura) !== '') {
                $where .= " AND (f.folio LIKE ? ESCAPE '!' OR f.codigo LIKE ? ESCAPE '!' OR cl.rfc LIKE ? ESCAPE '!' OR f.folio_fiscal LIKE ? ESCAPE '!')";
                $patron = '%'.strtr(trim($busquedaFactura), ['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
                $parametros = array_fill(0, 4, $patron);
            }
            $out['fc_factura'] = $this->sql("SELECT f.id,f.codigo,f.folio,f.com_sucursal_id,f.fc_csd_id,f.folio_fiscal AS uuid,
                f.etapa,CONCAT(f.folio,' · ',cl.rfc,' ',cl.razon_social) AS descripcion,e.id AS empresa_id,cl.id AS cliente_id
                FROM fc_factura f INNER JOIN fc_csd c ON c.id=f.fc_csd_id INNER JOIN org_sucursal s ON s.id=c.org_sucursal_id
                INNER JOIN org_empresa e ON e.id=s.org_empresa_id INNER JOIN com_sucursal cs ON cs.id=f.com_sucursal_id
                INNER JOIN com_cliente cl ON cl.id=cs.com_cliente_id WHERE f.status='activo' AND f.etapa<>'CANCELADO'".$where.
                ' ORDER BY f.id DESC'.($ids ? '' : ' LIMIT 100'), $parametros)->fetchAll(PDO::FETCH_ASSOC);
            foreach ($out['fc_factura'] as &$f) { $f['uuid_valido'] = $f['etapa'] === 'TIMBRADO' && preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/iD', (string)$f['uuid']) === 1; }unset($f);
        }
        return $out;
    }

    private function id(mixed $id): int
    {
        if ((!is_int($id) && !is_string($id)) || preg_match('/^[1-9]\d{0,15}$/D', (string)$id) !== 1) { throw new InvalidArgumentException('Selecciona un registro válido.'); }
        return (int)$id;
    }

    private function json(array $captura): string
    {
        return json_encode($captura, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    private function sql(string $consulta, array $valores = []): PDOStatement
    {
        try {
            $q = $this->link->prepare($consulta);
            if (!$q || !$q->execute($valores)) { throw new RuntimeException('No se pudo completar la operación de prefacturas.'); }
            return $q;
        } catch (PDOException $error) {
            if ((int)($error->errorInfo[1] ?? 0) === 1062) { throw new RuntimeException('La prefactura o la factura ya tienen una relación registrada. Actualiza la pantalla.', 409); }
            throw new RuntimeException('No se pudo completar la operación de prefacturas. Revisa la configuración de esta interfaz.');
        }
    }
}
