<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use config\generales;
use DomainException;
use gamboamartin\errores\errores;
use gamboamartin\facturacion\controllers\_doctos;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

final class _cfdi_operaciones_api
{
    private const CABECERA = ['fc_csd_id', 'com_sucursal_id', 'cat_sat_forma_pago_id', 'cat_sat_metodo_pago_id',
        'cat_sat_moneda_id', 'com_tipo_cambio_id', 'cat_sat_uso_cfdi_id', 'cat_sat_regimen_fiscal_id',
        'dp_calle_pertenece_id', 'folio', 'fecha', 'observaciones', 'exportacion'];
    private const PARTIDA = ['com_producto_id', 'cantidad', 'valor_unitario', 'descuento', 'descripcion', 'codigo'];

    public function __construct(private readonly PDO $link, private readonly int $grupo, private readonly int $usuario,
                                private readonly _tipo_cfdi_api $tipo)
    {
    }

    public function documento(string $metodo, ?int $id, array $datos, bool $soloBorradoresActivos = false): array
    {
        $seccion = $this->tipo->value;
        $accion = match ($metodo) {
            'GET' => 'lista', 'POST' => 'alta_bd', 'PATCH', 'PUT' => 'modifica_bd', 'DELETE' => 'elimina_bd',
        };
        $this->exige($seccion, $accion);
        if ($metodo === 'GET') {
            return [200, $this->consulta($id, $datos, $soloBorradoresActivos)];
        }
        if ($this->tipo === _tipo_cfdi_api::Complemento && $metodo === 'POST') {
            return $this->alta_complemento($datos);
        }

        $modelo = $this->modelo($seccion);
        $registro = $metodo === 'DELETE' ? [] : self::campos($datos, self::CABECERA);
        if ($metodo === 'POST') {
            foreach (['fc_csd_id','com_sucursal_id','cat_sat_forma_pago_id','cat_sat_metodo_pago_id',
                'cat_sat_moneda_id','com_tipo_cambio_id','cat_sat_uso_cfdi_id'] as $clave) {
                if (!isset($registro[$clave])) {
                    throw new DomainException('Falta el campo ' . $clave, 422);
                }
            }
            $codigo = $this->tipo === _tipo_cfdi_api::Factura ? 'I' : 'E';
            $registro['cat_sat_tipo_de_comprobante_id'] = $this->sql("SELECT id
                FROM cat_sat_tipo_de_comprobante WHERE codigo=? AND status='activo' LIMIT 1", [$codigo])->fetchColumn();
            if (!$registro['cat_sat_tipo_de_comprobante_id']) {
                throw new DomainException('No existe un tipo de comprobante activo', 422);
            }
        }
        return $this->transaccion(function () use ($metodo, $id, $modelo, $registro): array {
            if ($id !== null) {
                $this->borrador($id);
                if ($this->tipo === _tipo_cfdi_api::Complemento && array_diff(array_keys($registro), ['observaciones'])) {
                    throw new DomainException('La cabecera de pago se deriva de los documentos relacionados', 422);
                }
            }
            $r = match ($metodo) {
                'POST' => $modelo->alta_registro($registro),
                'PATCH', 'PUT' => $modelo->modifica_bd($registro, $id),
                'DELETE' => $modelo->elimina_bd($id),
            };
            $this->verifica_modelo($metodo === 'DELETE' ? 409 : 422);
            return [$metodo === 'POST' ? 201 : 200, ['exito'=>true, 'id'=>$id ?? (int)$r->registro_id]];
        });
    }

    public function partidas(int $id, string $metodo, ?int $partida_id, array $datos, bool $prevalidada = false): array
    {
        $tabla = $this->tipo->partida();
        $fk = $this->tipo->value . '_id';
        $accion = match ($metodo) {
            'GET' => 'lista', 'POST' => 'alta_partida_bd', 'PATCH', 'PUT' => 'modifica_partida_bd',
            'DELETE' => 'elimina_partida_api',
        };
        $this->exige($this->tipo->value, $accion);
        if ($metodo === 'GET') {
            $this->visible($id);
            [$limite,$desde] = _catalogo_facturacion_api::pagina($datos);
            $filtro = $partida_id === null ? '' : ' AND id=?';
            $params = $partida_id === null ? [$id] : [$id,$partida_id];
            $filas = $this->sql("SELECT id,com_producto_id,codigo,descripcion,cantidad,valor_unitario,descuento
                FROM $tabla WHERE $fk=? $filtro ORDER BY id LIMIT " . ($limite+1) . " OFFSET $desde",
                $params)->fetchAll(PDO::FETCH_ASSOC);
            return [200, $this->lectura($filas, $partida_id, $limite, $desde)];
        }
        if ($this->tipo === _tipo_cfdi_api::Complemento) {
            throw new DomainException('La partida de un complemento se genera con el pago', 409);
        }
        $campos = $prevalidada && $this->tipo === _tipo_cfdi_api::Factura
            ? [...self::PARTIDA, 'cat_sat_conf_imps_id'] : self::PARTIDA;
        $r = $metodo === 'DELETE' ? [] : self::campos($datos, $campos);
        if ($metodo === 'POST' && (!isset($r['com_producto_id'],$r['cantidad'],$r['valor_unitario']) || (float)$r['cantidad'] <= 0)) {
            throw new DomainException('Indique producto, cantidad positiva y valor unitario', 422);
        }
        if (isset($r['cantidad']) && (float)$r['cantidad'] <= 0) {
            throw new DomainException('La cantidad debe ser positiva', 422);
        }
        return $this->transaccion(function () use ($id,$metodo,$partida_id,$r,$tabla,$fk): array {
            $this->borrador($id);
            $producto_anterior = null;
            if ($partida_id !== null) {
                $actual = $this->sql("SELECT com_producto_id FROM $tabla WHERE id=? AND $fk=? FOR UPDATE",
                    [$partida_id,$id])->fetch(PDO::FETCH_ASSOC);
                if (!$actual) {
                    throw new DomainException('Partida no encontrada en el documento', 404);
                }
                $producto_anterior = (int)$actual['com_producto_id'];
            }
            if (isset($r['com_producto_id']) && (int)$r['com_producto_id'] !== $producto_anterior
                && !$this->sql("SELECT id FROM com_producto WHERE id=? AND status='activo' FOR UPDATE",
                    [$r['com_producto_id']])->fetchColumn()) {
                throw new DomainException('El producto no está disponible para una nueva partida', 422);
            }
            $modelo = $this->modelo($tabla);
            $resultado = match ($metodo) {
                'POST' => $modelo->alta_registro($r + [$fk => $id]),
                'PATCH', 'PUT' => $modelo->modifica_bd($r, $partida_id),
                'DELETE' => $modelo->elimina_bd($partida_id),
            };
            $this->verifica_modelo($metodo === 'DELETE' ? 409 : 422);
            return [$metodo === 'POST' ? 201 : 200,
                ['exito'=>true,'id'=>$partida_id ?? (int)$resultado->registro_id]];
        });
    }

    public function relaciones(int $id, string $metodo, ?int $relacion_id, array $datos): array
    {
        $permitida = match ($metodo) {
            'GET' => 'relaciones', 'POST' => 'fc_relacion_alta_bd', 'DELETE' => 'elimina_relacion_api',
        };
        $this->exige($this->tipo->value, $permitida);
        if ($metodo === 'GET') {
            return $this->consulta_relaciones($id, $datos);
        }
        $datos = $metodo === 'POST'
            ? self::campos($datos, ['cat_sat_tipo_relacion_id','documento_relacionado_id','fc_uuid_id','fc_factura_id','monto'])
            : [];
        return $this->transaccion(function () use ($id, $relacion_id, $datos, $metodo): array {
            $this->borrador($id, protege_relaciones: true);
            if ($metodo === 'DELETE') {
                return $this->elimina_relacion($id, $relacion_id);
            }
            return $this->alta_relacion($id, $datos);
        });
    }

    private function consulta_relaciones(int $id, array $datos): array
    {
        $s = $this->tipo->value;
        $rel = $this->tipo->relacion();
        $uuid = $this->tipo->uuid_externo();
        $this->visible($id);
        [$limite,$desde] = _catalogo_facturacion_api::pagina($datos);
        $fk = $s . '_id';
        $fk_rel = $rel . '_id';
        $local = $this->tipo->relacionada();
        $aplicadas = $this->tipo === _tipo_cfdi_api::Nota
            ? ", (SELECT GROUP_CONCAT(CONCAT(n.fc_factura_id,CHAR(58),n.monto_aplicado_factura) ORDER BY n.id)
                FROM fc_nc_rel n WHERE n.fc_relacion_nc_id=r.id AND n.status='activo') AS facturas_aplicadas" : '';
        $filas = $this->sql("SELECT r.id,t.codigo AS tipo_relacion,
            (SELECT GROUP_CONCAT(u.uuid ORDER BY u.id) FROM $uuid x
                JOIN fc_uuid u ON u.id=x.fc_uuid_id WHERE x.$fk_rel=r.id AND x.status='activo') AS uuid_externos,
            (SELECT GROUP_CONCAT(l.$fk ORDER BY l.id) FROM $local l
                WHERE l.$fk_rel=r.id AND l.status='activo') AS documentos_locales $aplicadas
            FROM $rel r JOIN cat_sat_tipo_relacion t ON t.id=r.cat_sat_tipo_relacion_id
            WHERE r.$fk=? AND r.status='activo' ORDER BY r.id LIMIT " . ($limite+1) . " OFFSET $desde",
            [$id])->fetchAll(PDO::FETCH_ASSOC);
        foreach ($filas as &$fila) {
            $fila['uuid_externos'] = $fila['uuid_externos'] === null ? [] : explode(',', $fila['uuid_externos']);
            $fila['documentos_locales'] = $fila['documentos_locales'] === null ? [] : array_map('intval', explode(',', $fila['documentos_locales']));
            if (array_key_exists('facturas_aplicadas',$fila)) {
                $fila['facturas_aplicadas'] = $fila['facturas_aplicadas'] === null ? []
                    : array_map(static function (string $par): array {
                        [$factura,$monto] = explode(':',$par,2);
                        return ['fc_factura_id'=>(int)$factura,'monto'=>$monto];
                    },explode(',',$fila['facturas_aplicadas']));
            }
        }
        unset($fila);
        return [200, $this->lectura($filas, null, $limite, $desde)];
    }

    private function elimina_relacion(int $id, ?int $relacion_id): array
    {
        $rel = $this->tipo->relacion();
        $llave = $this->tipo->value . '_id';
        if (!$this->sql("SELECT id FROM $rel WHERE id=? AND $llave=? FOR UPDATE", [$relacion_id,$id])->fetchColumn()) {
            throw new DomainException('Relación no encontrada en este documento', 404);
        }
        $this->modelo($rel)->elimina_bd($relacion_id);
        $this->verifica_modelo(409);
        return [200,['exito'=>true,'id'=>$relacion_id]];
    }

    private function alta_relacion(int $id, array $datos): array
    {
        $rel = $this->tipo->relacion();
        $llave = $this->tipo->value . '_id';
        [$clase,$vinculo] = $this->destino_relacion($id, $datos, $llave);
        $r = $this->modelo($rel)->alta_registro([$llave=>$id,'cat_sat_tipo_relacion_id'=>$datos['cat_sat_tipo_relacion_id']]);
        $this->verifica_modelo(422);
        $id_rel = (int)$r->registro_id;
        $this->modelo($clase)->alta_registro([$rel . '_id'=>$id_rel] + $vinculo);
        $this->verifica_modelo(422);
        return [201,['exito'=>true,'id'=>$id_rel]];
    }

    private function destino_relacion(int $id, array $datos, string $llave): array
    {
        [$local_id,$externo_id,$factura_id] = $this->identificadores_relacion($datos);
        $this->exige($this->tipo->value, 'fc_factura_relacionada_alta_bd');
        if ($local_id !== null) {
            $otro = $this->visible($local_id);
            if ($local_id === $id || !self::tiene_uuid($otro['folio_fiscal'])) {
                throw new DomainException('El comprobante relacionado debe ser distinto y estar timbrado', 422);
            }
            return [$this->tipo->relacionada(),[$llave=>$local_id]];
        }
        if ($factura_id !== null) {
            $this->exige('fc_factura','lista');
            $this->valida_aplicacion_nota($id,$factura_id,(string)$datos['monto']);
            return ['fc_nc_rel',['fc_factura_id'=>$factura_id,'monto_aplicado_factura'=>$datos['monto']]];
        }
        $externo = $this->sql("SELECT uuid FROM fc_uuid WHERE id=? AND status='activo'", [$externo_id])->fetchColumn();
        if (!is_string($externo) || !self::tiene_uuid($externo)) {
            throw new DomainException('El UUID externo no está registrado y activo', 422);
        }
        return [$this->tipo->uuid_externo(),['fc_uuid_id'=>$externo_id]];
    }

    private function identificadores_relacion(array $datos): array
    {
        $local_id = $datos['documento_relacionado_id'] ?? null;
        $externo_id = $datos['fc_uuid_id'] ?? null;
        $factura_id = $datos['fc_factura_id'] ?? null;
        if (!isset($datos['cat_sat_tipo_relacion_id'])
            || count(array_filter([$local_id,$externo_id,$factura_id])) !== 1
            || ($factura_id !== null && ($this->tipo !== _tipo_cfdi_api::Nota
                || !isset($datos['monto']) || (float)$datos['monto'] <= 0))
            || ($factura_id === null && isset($datos['monto']))) {
            throw new DomainException('Indique el tipo y un solo comprobante relacionado', 422);
        }
        return [$local_id,$externo_id,$factura_id];
    }

    private function valida_aplicacion_nota(int $nota, int $factura, string $monto): void
    {
        $v = $this->sql("SELECT f.total AS factura_total, n.total AS nota_total,
                COALESCE((SELECT SUM(fr.monto_aplicado_factura) FROM fc_nc_rel fr
                    JOIN fc_relacion_nc r ON r.id=fr.fc_relacion_nc_id
                    WHERE r.fc_nota_credito_id=n.id AND fr.status='activo' AND r.status='activo'),0) AS aplicado
            FROM fc_factura f JOIN fc_nota_credito n ON n.id=?
            JOIN fc_csd a ON a.id=f.fc_csd_id JOIN org_sucursal sa ON sa.id=a.org_sucursal_id
            JOIN fc_csd b ON b.id=n.fc_csd_id JOIN org_sucursal sb ON sb.id=b.org_sucursal_id
            JOIN com_sucursal ca ON ca.id=f.com_sucursal_id JOIN com_sucursal cb ON cb.id=n.com_sucursal_id
            WHERE f.id=? AND f.etapa='TIMBRADO' AND f.status='activo' AND sa.org_empresa_id=sb.org_empresa_id
              AND ca.com_cliente_id=cb.com_cliente_id AND f.cat_sat_moneda_id=n.cat_sat_moneda_id FOR UPDATE",
            [$nota,$factura])->fetch(PDO::FETCH_ASSOC);
        if (!$v || (float)$monto>(float)$v['factura_total']
            || (float)$monto>round((float)$v['nota_total']-(float)$v['aplicado'],2)) {
            throw new DomainException('La aplicación debe corresponder al emisor, receptor, moneda e importe del CFDI',422);
        }
    }

    public function pagos(int $id, string $metodo, ?int $pago_id, array $datos): array
    {
        $accion = match ($metodo) {
            'GET'=>'lista','POST'=>'alta_bd','PATCH','PUT'=>'modifica_bd','DELETE'=>'elimina_bd',
        };
        $this->exige('fc_pago_pago',$accion);
        if ($metodo === 'GET') {
            $this->exige($this->tipo->value,'lista');
            $this->visible($id);
            [$limite,$offset] = _catalogo_facturacion_api::pagina($datos);
            $where = $pago_id === null ? '' : ' AND pp.id=?';
            $valores = $pago_id === null ? [$id] : [$id,$pago_id];
            $filas = $this->sql("SELECT pp.id,pp.fecha_pago,CAST(pp.monto AS CHAR) AS monto,
                pp.cat_sat_forma_pago_id,pp.cat_sat_moneda_id,pp.com_tipo_cambio_id
                FROM fc_pago_pago pp JOIN fc_pago p ON p.id=pp.fc_pago_id
                WHERE p.fc_complemento_pago_id=? $where ORDER BY pp.id LIMIT " . ($limite+1)
                . " OFFSET " . ($pago_id === null ? $offset : 0),$valores)->fetchAll(PDO::FETCH_ASSOC);
            if ($pago_id !== null && $filas) {
                $filas[0]['facturas'] = $this->sql('SELECT id,fc_factura_id,num_parcialidad,imp_saldo_ant,
                    imp_pagado,imp_saldo_insoluto FROM fc_docto_relacionado WHERE fc_pago_pago_id=? ORDER BY id',
                    [$pago_id])->fetchAll(PDO::FETCH_ASSOC);
            }
            return [200,$this->lectura($filas,$pago_id,$limite,$offset)];
        }
        $this->exige($this->tipo->value,'modifica_bd');
        $facturas = $datos['facturas'] ?? null;
        unset($datos['facturas']);
        $registro = $metodo === 'DELETE' ? [] : self::campos($datos,[
            'fecha_pago','monto','cat_sat_forma_pago_id','com_tipo_cambio_id',
        ]);
        if ($metodo === 'POST' && (!isset($registro['fecha_pago'],$registro['monto'],$registro['cat_sat_forma_pago_id'],
            $registro['com_tipo_cambio_id']) || !is_array($facturas))) {
            throw new DomainException('Indique datos del pago y sus facturas relacionadas',422);
        }
        if ($pago_id !== null && $metodo !== 'DELETE' &&
            (isset($registro['monto']) || isset($registro['com_tipo_cambio_id']) || $facturas !== null)
            && (!isset($registro['monto']) || !is_array($facturas))) {
            throw new DomainException('Para cambiar importes o moneda envíe el monto y la lista completa de aplicaciones',422);
        }
        $aplicaciones = $facturas === null ? [] : self::aplicaciones($facturas,(string)($registro['monto'] ?? ''));
        if ($aplicaciones !== []) $this->exige('fc_complemento_pago','fc_docto_rel_alta_bd');
        return $this->transaccion(function () use ($id,$pago_id,$metodo,$registro,$aplicaciones): array {
            $this->borrador($id);
            if (isset($registro['com_tipo_cambio_id'])) {
                $moneda=$this->sql("SELECT cat_sat_moneda_id FROM com_tipo_cambio WHERE id=? AND status='activo'",
                    [$registro['com_tipo_cambio_id']])->fetchColumn();
                if (!$moneda) throw new DomainException('El tipo de cambio no está activo',422);
                $registro['cat_sat_moneda_id']=(int)$moneda;
            }
            if (isset($registro['cat_sat_forma_pago_id']) && !$this->sql("SELECT 1 FROM cat_sat_forma_pago
                WHERE id=? AND status='activo' AND codigo<>'99'",[$registro['cat_sat_forma_pago_id']])->fetchColumn()) {
                throw new DomainException('Indique una forma de pago efectiva y activa',422);
            }
            $modelo = new fc_pago_pago($this->link);
            if ($pago_id !== null) {
                $anterior = $this->sql('SELECT pp.id,pp.fc_pago_id FROM fc_pago_pago pp JOIN fc_pago p ON p.id=pp.fc_pago_id
                    WHERE pp.id=? AND p.fc_complemento_pago_id=? FOR UPDATE',[$pago_id,$id])->fetch(PDO::FETCH_ASSOC);
                if (!$anterior) throw new DomainException('Pago no encontrado en este complemento',404);
                if ($metodo === 'DELETE') {
                    $modelo->elimina_bd($pago_id);
                    $this->verifica_modelo(409);
                    return [200,['exito'=>true,'id'=>$pago_id]];
                }
                if ($aplicaciones !== []) {
                    $q = $this->sql('SELECT id FROM fc_docto_relacionado WHERE fc_pago_pago_id=? ORDER BY fc_factura_id',[$pago_id]);
                    foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $doc) {
                        (new fc_docto_relacionado($this->link))->elimina_bd((int)$doc);
                        $this->verifica_modelo(409);
                    }
                }
                $modelo->modifica_bd($registro,$pago_id);
            } else {
                $pago = $this->sql("SELECT id FROM fc_pago WHERE fc_complemento_pago_id=? AND status='activo'
                    ORDER BY id LIMIT 1 FOR UPDATE",[$id])->fetchColumn();
                if (!$pago) throw new DomainException('El complemento no tiene cabecera de pagos',409);
                $alta=$modelo->alta_registro($registro+['fc_pago_id'=>(int)$pago]);
                $pago_id=(int)($alta->registro_id ?? 0);
            }
            $this->verifica_modelo(422);
            foreach ($aplicaciones as $factura_id=>$importe) {
                $this->exige('fc_factura','lista');
                $coincide=$this->sql("SELECT 1 FROM fc_factura f JOIN fc_complemento_pago c ON c.id=?
                    JOIN fc_csd a ON a.id=f.fc_csd_id JOIN org_sucursal sa ON sa.id=a.org_sucursal_id
                    JOIN fc_csd b ON b.id=c.fc_csd_id JOIN org_sucursal sb ON sb.id=b.org_sucursal_id
                    JOIN com_sucursal ca ON ca.id=f.com_sucursal_id JOIN com_sucursal cb ON cb.id=c.com_sucursal_id
                    WHERE f.id=? AND f.etapa='TIMBRADO' AND f.status='activo'
                    AND sa.org_empresa_id=sb.org_empresa_id AND ca.com_cliente_id=cb.com_cliente_id",[$id,$factura_id])->fetchColumn();
                if (!$coincide) throw new DomainException('La factura debe estar timbrada y corresponder al mismo emisor y receptor',422);
                (new fc_docto_relacionado($this->link))->alta_registro([
                    'fc_pago_pago_id'=>$pago_id,'fc_factura_id'=>$factura_id,'imp_pagado'=>$importe,
                ]);
                $this->verifica_modelo(422);
            }
            return [$metodo === 'POST' ? 201 : 200,['exito'=>true,'id'=>$pago_id]];
        });
    }

    private static function aplicaciones(array $facturas, string $monto): array
    {
        if (!$facturas || count($facturas)>25 || !array_is_list($facturas)) {
            throw new DomainException('Indique de una a veinticinco facturas relacionadas',422);
        }
        $suma=0;
        $aplicaciones=[];
        foreach ($facturas as $fila) {
            if (!is_array($fila)) throw new DomainException('Aplicación de pago inválida',422);
            $id=self::id($fila['fc_factura_id'] ?? null);
            $importe=$fila['imp_pagado'] ?? '';
            if ((!is_string($importe) && !is_numeric($importe)) ||
                preg_match('/\A[0-9]{1,12}(?:\.[0-9]{1,2})?\z/',(string)$importe)!==1
                || (float)$importe<=0 || isset($aplicaciones[$id])) {
                throw new DomainException('Importe aplicado o factura duplicada',422);
            }
            $aplicaciones[$id]=(string)$importe;
            $suma+=(int)round((float)$importe*100);
        }
        if ($suma !== (int)round((float)$monto*100)) {
            throw new DomainException('La suma de los importes aplicados debe coincidir con el monto de pago',422);
        }
        ksort($aplicaciones);
        return $aplicaciones;
    }

    public function consulta_timbre(int $id): array
    {
        $this->exige($this->tipo->value,'lista');
        $registro=$this->visible($id);
        $uuid=self::tiene_uuid($registro['folio_fiscal']) ? $registro['folio_fiscal'] : null;
        $enviado=$uuid === null && $this->tipo!==_tipo_cfdi_api::Factura
            && _guardia_timbrado_documento::existe($this->link)
            && $this->sql('SELECT 1 FROM fc_timbrado_documento_api WHERE seccion=? AND documento_id=?',
                [$this->tipo->value,$id])->fetchColumn();
        return [200,['exito'=>true,'id'=>$id,'uuid'=>$uuid,
            'estado'=>$uuid !== null ? 'TIMBRADO' : ($enviado ? 'POR_VERIFICAR' : $registro['etapa'])]];
    }

    public function timbra(int $id): array
    {
        $this->exige($this->tipo->value, 'timbra_xml');
        $actual = $this->visible($id);
        if (self::tiene_uuid($actual['folio_fiscal'])) {
            return [200,['exito'=>true,'id'=>$id,'uuid'=>$actual['folio_fiscal'],'reutilizado'=>true]];
        }
        $this->exige_borrador($actual);
        if ($this->tipo !== _tipo_cfdi_api::Factura && !_guardia_timbrado_documento::existe($this->link)) {
            throw new RuntimeException('Falta la migración de protección de timbrado');
        }
        $m = $this->modelos_xml();
        $this->modelo($this->tipo->value)->timbra_xml(...($m + ['registro_id'=>$id]));
        $this->verifica_modelo(409);
        $uuid = $this->visible($id)['folio_fiscal'];
        if (!self::tiene_uuid($uuid)) {
            throw new RuntimeException('No se confirmó la persistencia del timbre');
        }
        return [200,['exito'=>true,'id'=>$id,'uuid'=>$uuid,'reutilizado'=>false]];
    }

    /** Obtiene el contenido fiscal efectivo que se vincula a la referencia de revisión. */
    public function datos_revision_factura(int $id): array
    {
        if ($this->tipo !== _tipo_cfdi_api::Factura) {
            throw new DomainException('Solo se puede revisar el timbrado de facturas',404);
        }
        $this->exige('fc_factura','lista');
        $this->exige('fc_factura','timbra_xml');
        $this->exige_borrador($this->visible($id));
        return (new _emision_factura_nativa($this->link))->revision_fiscal($id,$this->modelos_xml());
    }

    /** El cerrojo y el registro del intento siguen en fc_factura y su guardia nativa. */
    public function timbra_confirmada(int $id, \Closure $antesPac): void
    {
        if ($this->tipo !== _tipo_cfdi_api::Factura) {
            throw new DomainException('Solo se pueden confirmar facturas',404);
        }
        $this->exige('fc_factura','lista');
        $this->exige('fc_factura','timbra_xml');
        $this->exige_borrador($this->visible($id));
        (new _emision_factura_nativa($this->link,$antesPac))->timbra_xml(...($this->modelos_xml()+['registro_id'=>$id]));
    }

    public function destinatarios_correo(int $id): array
    {
        $this->exige('fc_factura', 'envia_cfdi');
        $entidad = $this->modelo('fc_factura');
        $factura = $this->factura_visible_correo($id, $entidad);
        $correos = $this->correos_factura($id);
        $puede_enviar = self::tiene_uuid($factura['folio_fiscal']) && $correos !== []
            && !$this->correo_factura_en_etapa($id, 'ENVIADO');
        if ($puede_enviar) {
            try {
                (new _correo_guardia($this->link))->sin_revision('fc_factura', $id);
                $motor = $this->documentos_factura($entidad, $this->modelo('fc_factura_documento'));
                $puede_enviar = isset($motor->resolver($id, 'xml')['archivos']['xml']);
            } catch (_correo_fallo) {
                $puede_enviar = false;
            }
        }
        return [200, ['exito'=>true, 'factura_id'=>$id,
            'destinatarios'=>array_map(static fn(string $correo): array => ['correo'=>$correo], $correos),
            'puede_enviar'=>$puede_enviar]];
    }

    private function factura_visible_correo(int $id, fc_factura $modelo, ?array $factura = null): array
    {
        $factura ??= $this->visible($id);
        $visible = $modelo->filtro_and(columnas: ['fc_factura_id'], con_sq: false,
            filtro: ['fc_factura.id'=>$id], limit: 1);
        if (errores::$error) throw new RuntimeException('No se pudo verificar la visibilidad de la factura');
        if (empty($visible->registros)) throw new DomainException('Documento no encontrado', 404);
        return $factura;
    }

    private function correos_factura(int $id): array
    {
        return (new _email())->destinatarios_activos($this->modelo('fc_email'), 'fc_factura', $id);
    }

    private function correo_factura_en_etapa(int $id, string $etapa): bool
    {
        return (bool) $this->sql("SELECT 1
            FROM fc_notificacion n
            JOIN not_mensaje_etapa h ON h.id=(SELECT MAX(ultima.id) FROM not_mensaje_etapa ultima
                WHERE ultima.not_mensaje_id=n.not_mensaje_id)
            JOIN pr_etapa_proceso p ON p.id=h.pr_etapa_proceso_id
            JOIN pr_etapa e ON e.id=p.pr_etapa_id
            WHERE n.fc_factura_id=? AND n.status='activo' AND e.descripcion=? LIMIT 1", [$id, $etapa])->fetchColumn();
    }

    private function documentos_factura(fc_factura $entidad, _doc $documento): _descarga_documentos
    {
        return new _descarga_documentos($entidad, $documento, static fn() => null, $this->raiz_archivos(), []);
    }

    public function envio_correo(int $id, ?\Closure $revalida = null): array
    {
        $s = $this->tipo->value;
        $this->exige($s, 'envia_cfdi');
        $es_factura = $this->tipo === _tipo_cfdi_api::Factura;
        $registro = $this->visible($id);
        $entidad = $this->modelo($s);
        if ($es_factura) $registro = $this->factura_visible_correo($id, $entidad, $registro);
        if (!self::tiene_uuid($registro['folio_fiscal'])) {
            throw new DomainException('El documento debe estar timbrado para enviarlo',409);
        }
        $documento = $this->modelo($s.'_documento');
        $notificacion = $this->modelo('fc_notificacion'.$this->tipo->sufijo());
        $operacion = function () use ($s,$id,$entidad,$documento,$notificacion,$es_factura,$revalida): void {
            $revalida?->__invoke();
            if ($es_factura) {
                // Bajo la exclusión nativa del comprobante, un POST repetido reutiliza el envío confirmado.
                if ($this->correo_factura_en_etapa($id, 'ENVIADO')) return;
                if (!$this->correos_factura($id)) {
                    throw new DomainException('La factura no tiene destinatarios activos', 409);
                }
                $motor = $this->documentos_factura($entidad, $documento);
                $xml = $motor->resolver($id, 'xml')['archivos']['xml'] ?? null;
                if ($xml === null) {
                    throw new DomainException('El XML timbrado no está disponible para enviar', 409);
                }
                if (!$this->correo_factura_en_etapa($id, 'ALTA')) {
                    $modelos = $this->modelos_xml();
                    unset($modelos['modelo_etapa']);
                    (new _doctos())->pdf(...array_replace($modelos, [
                        'descarga'=>false, 'guarda'=>true, 'modelo_documento'=>$documento,
                        'modelo_entidad'=>$entidad, 'row_entidad_id'=>$id,
                    ]));
                    $this->verifica_modelo(409);
                }
                $pdf = $motor->pdf_registrado($id);
                if ($pdf === null) throw new DomainException('El PDF no está disponible para enviar', 409);
                (new _email())->crear_notificaciones($documento, $this->modelo('fc_email'), $entidad,
                    $notificacion, $this->link, $id, archivos_fiscales: ['xml_sin_timbrar'=>$xml, 'CFDI PDF'=>$pdf]);
                $this->verifica_modelo(409);
                if ($revalida !== null) {
                    $revalida();
                    $this->exige($s,'envia_cfdi');
                }
                $entidad->envia_factura($notificacion, $id);
                $this->verifica_modelo(409);
                return;
            }
            $this->enviar_documento($id, $entidad, $documento, $notificacion);
        };
        try {
            (new _correo_guardia($this->link))->ejecutar($s, $id, $operacion);
        } catch (_correo_fallo $error) {
            if (!$es_factura) throw $error;
            throw new DomainException('El envío no está disponible. Consulte su estado antes de repetirlo', 409);
        }
        return [200,['exito'=>true,'id'=>$id]];
    }

    private function enviar_documento(int $id, _transacciones_fc $entidad, _doc $documento, _notificacion $notificacion): void
    {
        $modelos = $this->modelos_xml();
        $modelos['modelo_sellado'] = $modelos['modelo_sello'];
        unset($modelos['modelo_sello'], $modelos['modelo_etapa']);
        (new _doctos())->renderizador_pdf($this->tipo->value)->pdf(...array_replace($modelos, [
            'descarga'=>false, 'guarda'=>true, 'link'=>$this->link, 'modelo_documento'=>$documento,
            'modelo_entidad'=>$entidad, 'registro_id'=>$id,
        ]));
        $this->verifica_modelo(409);
        $entidad->inserta_notificacion($documento, $this->modelo('fc_email'.$this->tipo->sufijo()), $notificacion, $id);
        $this->verifica_modelo(409);
        $entidad->envia_factura($notificacion, $id);
        $this->verifica_modelo(409);
    }

    private function raiz_archivos(): string
    {
        $base = realpath((new generales())->path_base);
        if ($base === false) throw new RuntimeException('No se encontró la ruta de documentos');
        return $base . '/archivos';
    }

    public function descarga(int $id, string $formato): array
    {
        $s = $this->tipo->value;
        $this->exige($s, 'lista');
        $this->exige($s, $formato === 'xml' ? 'descarga_xml' : 'genera_pdf');
        $registro = $this->visible($id);
        $temporal = $pdf = null;
        if ($formato === 'pdf') {
            $temporal = sys_get_temp_dir() . '/fc-api-doc-' . bin2hex(random_bytes(16));
            if (!mkdir($temporal, 0700)) throw new RuntimeException('No se pudo preparar la descarga');
        }
        try {
            $render = function (int $rid) use ($temporal, &$pdf): mixed {
                return $this->pdf_temporal($rid, static function (string $bytes) use ($temporal, &$pdf): string {
                    return $pdf = _descarga_documentos::guardar_pdf_temporal($temporal, $bytes);
                });
            };
            $motor = new _descarga_documentos($this->modelo($s),$this->modelo($s.'_documento'),
                $render, $this->raiz_archivos(), []);
            $encontrado = $motor->resolver($id,$formato,$temporal);
            if ($this->tipo === _tipo_cfdi_api::Factura && $formato === 'xml'
                && isset($encontrado['situacion_fiscal']) && !self::tiene_uuid($registro['folio_fiscal'])) {
                throw new DomainException('La factura debe estar timbrada para descargar su XML', 409);
            }
            $ruta = $encontrado['archivos'][$formato] ?? null;
            if ($ruta === null) throw new DomainException('Archivo no disponible',404);
            $contenido = file_get_contents($ruta, false, null, 0, 20971521);
            if (!is_string($contenido) || strlen($contenido)>20971520) {
                throw new DomainException('Archivo no disponible para descarga individual',409);
            }
            return [200,['archivo'=>$contenido,'formato'=>$formato,'nombre'=>"$s-$id.$formato"]];
        } finally {
            if ($pdf !== null && is_file($pdf)) unlink($pdf);
            if ($temporal !== null) rmdir($temporal);
        }
    }

    private function consulta(?int $id, array $datos, bool $soloBorradoresActivos): array
    {
        $s = $this->tipo->value;
        $filtros = ["COALESCE(f.es_plantilla,'inactivo')<>'activo'"];
        $params = [];
        $orden = 'f.id ASC';
        if ($this->tipo === _tipo_cfdi_api::Factura) {
            $busqueda = _filtros_factura_api::prepara($datos);
            [$limite,$desde] = _catalogo_facturacion_api::pagina($datos);
            $this->valida_etapa_factura($busqueda['etapa']);
            $filtros = [...$filtros, ...$busqueda['condiciones']];
            if ($soloBorradoresActivos && $busqueda['etapa'] === 'ALTA') {
                $filtros[] = "f.status='activo'";
            }
            $params = $busqueda['valores'];
            $orden = $busqueda['orden'];
        } else {
            [$limite,$desde] = _catalogo_facturacion_api::pagina($datos);
            foreach (['folio'=>'f.folio','uuid'=>'f.folio_fiscal'] as $campo=>$col) {
                if (array_key_exists($campo,$datos)) {
                    if (!is_string($datos[$campo]) || trim($datos[$campo])==='' || mb_strlen($datos[$campo])>255) {
                        throw new DomainException('Filtro de comprobantes inválido',400);
                    }
                    $filtros[] = "$col=?";
                    $params[] = trim($datos[$campo]);
                }
            }
        }
        if ($id !== null) {
            $filtros[] = 'f.id=?';
            $params[] = $id;
            $desde = 0;
        }
        $where = implode(' AND ',$filtros);
        $filas = $this->sql("SELECT f.id,f.serie,f.folio,f.folio_fiscal AS uuid,f.fecha AS fecha_emision,
            e.razon_social AS emisor_razon_social,e.rfc AS emisor_rfc,c.razon_social AS receptor_razon_social,
            c.rfc AS receptor_rfc,CAST(f.sub_total AS CHAR) AS subtotal,CAST(f.total_traslados AS CHAR) AS traslados,
            CAST(f.total_retenciones AS CHAR) AS retenciones,CAST(f.total AS CHAR) AS total,
            m.codigo AS moneda,f.etapa,f.status
            FROM $s f JOIN fc_csd sd ON sd.id=f.fc_csd_id JOIN org_sucursal os ON os.id=sd.org_sucursal_id
            JOIN org_empresa e ON e.id=os.org_empresa_id JOIN com_sucursal cs ON cs.id=f.com_sucursal_id
            JOIN com_cliente c ON c.id=cs.com_cliente_id JOIN cat_sat_moneda m ON m.id=f.cat_sat_moneda_id
            WHERE $where ORDER BY $orden LIMIT " . ($id === null ? $limite+1 : 1) . " OFFSET $desde",
            $params)->fetchAll(PDO::FETCH_ASSOC);
        foreach ($filas as &$fila) {
            $fila['id'] = (int)$fila['id'];
            $fila['uuid'] = self::tiene_uuid($fila['uuid']) ? $fila['uuid'] : null;
            $fila['emisor'] = ['razon_social'=>$fila['emisor_razon_social'],'rfc'=>$fila['emisor_rfc']];
            $fila['receptor'] = ['razon_social'=>$fila['receptor_razon_social'],'rfc'=>$fila['receptor_rfc']];
            $fila['impuestos'] = ['traslados'=>$fila['traslados'],'retenciones'=>$fila['retenciones']];
            unset($fila['emisor_razon_social'],$fila['emisor_rfc'],$fila['receptor_razon_social'],
                $fila['receptor_rfc'],$fila['traslados'],$fila['retenciones']);
            if ($this->tipo === _tipo_cfdi_api::Complemento && $id !== null) {
                $fila['pagos'] = $this->sql("SELECT pp.id,pp.fecha_pago,CAST(pp.monto AS CHAR) AS monto,m.codigo AS moneda
                    FROM fc_pago_pago pp JOIN fc_pago p ON p.id=pp.fc_pago_id
                    JOIN cat_sat_moneda m ON m.id=pp.cat_sat_moneda_id
                    WHERE p.fc_complemento_pago_id=? AND pp.status='activo' ORDER BY pp.id",[$id])->fetchAll(PDO::FETCH_ASSOC);
            }
        }
        unset($fila);
        $respuesta = $this->lectura($filas,$id,$limite,$desde);
        if ($this->tipo === _tipo_cfdi_api::Factura && ($respuesta['siguiente'] ?? 0) > 100000) {
            $respuesta['siguiente'] = null;
        }
        return $respuesta;
    }

    private function valida_etapa_factura(?string $etapa): void
    {
        if ($etapa === null) {
            return;
        }
        $existe = $this->sql("SELECT 1 FROM pr_etapa t
            JOIN pr_etapa_proceso ep ON ep.pr_etapa_id=t.id AND ep.status='activo'
            JOIN adm_accion a ON a.id=ep.adm_accion_id AND a.status='activo'
            JOIN adm_seccion s ON s.id=a.adm_seccion_id AND s.status='activo'
            WHERE s.descripcion='fc_factura' AND t.status='activo' AND t.descripcion=? LIMIT 1", [$etapa]);
        if (!$existe->fetchColumn()) {
            throw new DomainException('Etapa de factura inválida.', 400);
        }
    }

    private function alta_complemento(array $datos): array
    {
        $id = self::id($datos['fc_factura_id'] ?? null);
        unset($datos['fc_factura_id']);
        $permisos = new _permiso_accion_api($this->link);
        $puede = fn(): bool => $permisos->permite($this->grupo,'fc_factura','lista') &&
            $permisos->permite($this->grupo,'fc_factura','complemento_pago') &&
            $permisos->permite($this->grupo,'fc_complemento_pago','alta_bd') &&
            $permisos->permite($this->grupo,'fc_complemento_pago','modifica');
        if (!$puede()) throw new DomainException('Sin permiso para crear el complemento desde la factura',403);
        try {
            $r = (new _complemento_desde_factura($this->link,$this->usuario,$puede))->crear($id,$datos);
        } catch (InvalidArgumentException $e) {
            throw new DomainException($e->getMessage(),422);
        }
        return [($r['reutilizado'] ?? false) ? 200 : 201,['exito'=>true,'id'=>$r['fc_complemento_pago_id']] + $r];
    }

    private function modelos_xml(): array
    {
        $s = $this->tipo->value;
        $sufijo = $this->tipo->sufijo();
        $nombres = ['modelo_documento'=>$s.'_documento','modelo_etapa'=>$s.'_etapa',
            'modelo_partida'=>$this->tipo->partida(),'modelo_predial'=>'fc_cuenta_predial'.$sufijo,
            'modelo_relacion'=>$this->tipo->relacion(),'modelo_relacionada'=>$this->tipo->relacionada(),
            'modelo_retencion'=>'fc_retenido'.$sufijo,'modelo_sello'=>$this->tipo->sello(),
            'modelo_traslado'=>'fc_traslado'.$sufijo,'modelo_uuid_ext'=>$this->tipo->uuid_externo()];
        return array_map(fn(string $n)=>$this->modelo($n),$nombres);
    }

    private function pdf_temporal(int $id, callable $receptor): mixed
    {
        $render = (new _doctos())->renderizador_pdf($this->tipo->value)->con_salida_temporal($receptor);
        $m = $this->modelos_xml();
        $m['modelo_sellado'] = $m['modelo_sello'];
        unset($m['modelo_sello'],$m['modelo_etapa']);
        return $render->pdf(...($m + ['descarga'=>false,'guarda'=>false,'link'=>$this->link,
            'modelo_entidad'=>$this->modelo($this->tipo->value),'registro_id'=>$id]));
    }

    private function lectura(array $filas, ?int $id, int $limite, int $desde): array
    {
        if ($id !== null) {
            if (!$filas) throw new DomainException('Registro no encontrado',404);
            return ['exito'=>true,'registro'=>$filas[0]];
        }
        return ['exito'=>true,'registros'=>array_slice($filas,0,$limite),'offset'=>$desde,
            'siguiente'=>count($filas)>$limite ? $desde+$limite : null];
    }

    private function visible(int $id, bool $bloquear=false): array
    {
        $tabla=$this->tipo->value;
        $r = $this->sql("SELECT id,status,etapa,folio_fiscal FROM $tabla WHERE id=?
            AND COALESCE(es_plantilla,'inactivo')<>'activo'" . ($bloquear ? ' FOR UPDATE' : ''),[$id])->fetch(PDO::FETCH_ASSOC);
        if (!$r) throw new DomainException('Documento no encontrado',404);
        return $r;
    }

    private function borrador(int $id, bool $protege_relaciones = false): void
    {
        $this->exige_borrador($this->visible($id,true));
        if ($protege_relaciones && $this->tipo === _tipo_cfdi_api::Factura
            && (new _factura_revision($this->link,$this->usuario))->protege_edicion($id)) {
            throw new _cliente_error_api('Los valores aprobados de la factura requieren una propuesta de ajuste.',
                409,'PROPUESTA_REQUERIDA');
        }
        if ($this->tipo !== _tipo_cfdi_api::Factura && _guardia_timbrado_documento::existe($this->link)
            && $this->sql('SELECT 1 FROM fc_timbrado_documento_api WHERE seccion=? AND documento_id=?',
                [$this->tipo->value,$id])->fetchColumn()) {
            throw new DomainException('El envío de timbrado está por verificar. No se puede modificar el documento',409);
        }
    }

    private function exige_borrador(array $doc): void
    {
        if ($doc['status']!=='activo' || $doc['etapa']!=='ALTA' || self::tiene_uuid($doc['folio_fiscal'])) {
            throw new DomainException('La operación requiere un documento activo en borrador',409);
        }
    }

    private static function tiene_uuid(mixed $valor): bool
    {
        return is_string($valor) && preg_match('/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/i',$valor)===1;
    }

    private function exige(string $seccion,string $accion): void
    {
        if (!(new _permiso_accion_api($this->link))->permite($this->grupo,$seccion,$accion)) {
            throw new DomainException('Sin permiso para esta acción del comprobante',403);
        }
    }

    private function verifica_modelo(int $codigo): void
    {
        if (errores::$error) throw new DomainException('El sistema rechazó la operación. Revise el documento y sus datos', $codigo);
    }

    private function modelo(string $nombre): object
    {
        $clase = __NAMESPACE__ . '\\' . $nombre;
        return new $clase($this->link);
    }

    private function transaccion(callable $operacion): array
    {
        if ($this->tipo === _tipo_cfdi_api::Factura && $this->link->inTransaction()) {
            return $operacion();
        }
        $this->link->beginTransaction();
        try {
            if ($this->tipo === _tipo_cfdi_api::Factura) {
                (new _prefactura_validacion($this->link,$this->usuario))->bloquear_operacion_documento();
            }
            $r = $operacion();
            $this->link->commit();
            return $r;
        } catch (Throwable $e) {
            if ($this->link->inTransaction()) $this->link->rollBack();
            throw $e;
        }
    }

    private function sql(string $sql,array $params): \PDOStatement
    {
        $q=$this->link->prepare($sql);
        $q->execute($params);
        return $q;
    }

    private static function campos(array $datos,array $permitidos): array
    {
        if (!$datos || array_diff(array_keys($datos),$permitidos)) {
            throw new DomainException('Indique únicamente los campos permitidos para esta operación',422);
        }
        foreach ($datos as $k=>$v) {
            if (str_ends_with($k,'_id')) {
                $datos[$k]=self::id($v);
            } elseif (in_array($k,['cantidad','valor_unitario','descuento','monto'],true)) {
                if ((!is_string($v) && !is_int($v) && !is_float($v))
                    || preg_match('/\A[0-9]{1,12}(?:\.[0-9]{1,6})?\z/',(string)$v)!==1) {
                    throw new DomainException('Importe inválido en ' . $k,422);
                }
            } elseif (!is_string($v) || mb_strlen($v)>255 || str_contains($v,"\0")) {
                throw new DomainException('Texto inválido en ' . $k,422);
            }
        }
        return $datos;
    }

    private static function id(mixed $v): int
    {
        $id=(is_int($v) || is_string($v)) ? filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]) : false;
        if ($id===false) throw new DomainException('Falta un identificador válido',422);
        return $id;
    }
}
