<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use gamboamartin\comercial\models\com_email_cte;
use gamboamartin\errores\errores;
use PDO;
use PDOException;
use PDOStatement;
use RuntimeException;

/** Adaptador explícito al borrador nativo; nunca genera XML, sella ni transmite al PAC. */
final class _prefactura_factura
{
    private const array TABLAS = ['fc_factura','fc_partida','fc_traslado','fc_retenido','fc_cuenta_predial',
        'fc_email','com_email_cte','fc_relacion','fc_factura_relacionada','fc_factura_etapa'];

    public function __construct(private readonly PDO $link, private readonly int $usuarioId) {}

    public function crear(array $prefactura, string $fecha): int
    {
        $this->exigir($this->link->inTransaction(), 'La creación necesita la transacción de prefactura.');
        $this->exigir(_prefactura_acceso::usuario_sesion() === $this->usuarioId, 'La sesión cambió. Vuelve a ingresar antes de crear la factura.');
        $this->motores();
        $this->referencias_vigentes($prefactura);
        $cabecera = $prefactura['cabecera'];
        $cabecera['fecha'] = substr(_prefactura::fecha($fecha), 0, 10);
        $cabecera['version'] = '4.0';
        // Valores iniciales de autoridad que el formulario nativo aporta al alta; el ORM recalcula desde las partidas.
        foreach (['total_descuento','sub_total_base','sub_total','total_traslados','total_retenciones','total','monto_pago_nc',
            'monto_pago_cp','saldo','monto_saldo_aplicado','cantidad','valor_unitario','descuento'] as $campo) { $cabecera[$campo] = '0'; }
        $cabecera['aplica_saldo'] = 'inactivo';$cabecera['es_plantilla'] = 'inactivo';$cabecera['folio_fiscal'] = 'SIN UUID';$cabecera['etapa'] = 'ALTA';
        // El modelo genera su serie/folio, las etapas y sus saldos iniciales habituales.
        $modelo = new _prefactura_factura_nativa($this->link);
        $id = $this->alta($modelo, $cabecera, 'No se pudo crear el borrador de factura.');
        foreach ($prefactura['partidas'] as $partida) { $this->crear_partida($id, $partida); }
        $this->correos($id, $prefactura);
        $this->relaciones($id, $prefactura['relaciones']);
        $this->comprobar_compatible($prefactura, $id);
        $f = $this->sql('SELECT etapa,folio_fiscal FROM fc_factura WHERE id=? FOR UPDATE', [$id])->fetch(PDO::FETCH_ASSOC);
        $this->exigir(is_array($f) && $f['etapa'] === 'ALTA' && in_array(trim((string)$f['folio_fiscal']), ['', 'SIN UUID'], true),
            'No se confirmó una factura pendiente de timbrar.');
        $this->exigir((int)$this->sql('SELECT COUNT(*) FROM fc_cfdi_sellado WHERE fc_factura_id=?', [$id])->fetchColumn() === 0,
            'El documento creado contiene información fiscal inesperada.');
        return $id;
    }

    public function comprobar_compatible(array $prefactura, int $facturaId): void
    {
        $this->exigir($this->link->inTransaction(), 'La vinculación necesita la transacción de prefactura.');
        $f = $this->sql("SELECT f.*,CAST(f.sub_total_base AS CHAR) AS sub_total_base,CAST(f.total_descuento AS CHAR) AS total_descuento,CAST(f.total_traslados AS CHAR) AS total_traslados,CAST(f.total_retenciones AS CHAR) AS total_retenciones,CAST(f.total AS CHAR) AS total,e.id AS empresa_id,e.rfc AS emisor_rfc,cl.id AS cliente_id,cl.rfc AS receptor_rfc
            FROM fc_factura f INNER JOIN fc_csd c ON c.id=f.fc_csd_id INNER JOIN org_sucursal s ON s.id=c.org_sucursal_id
            INNER JOIN org_empresa e ON e.id=s.org_empresa_id INNER JOIN com_sucursal cs ON cs.id=f.com_sucursal_id
            INNER JOIN com_cliente cl ON cl.id=cs.com_cliente_id WHERE f.id=? FOR UPDATE", [$facturaId])->fetch(PDO::FETCH_ASSOC);
        _bloqueo_revision_emision::exigir(is_array($f) && $f['status'] === 'activo' && !in_array(strtoupper(trim((string)$f['etapa'])), ['CANCELADO','CANCELADA'], true),
            'Selecciona una factura activa y sin cancelación.');
        $e = $prefactura['snapshot']['emisor'];$r = $prefactura['snapshot']['receptor'];
        _bloqueo_revision_emision::exigir((int)$f['empresa_id'] === (int)$e['id'] && strcasecmp(trim($f['emisor_rfc']), trim($e['rfc'])) === 0
            && (int)$f['cliente_id'] === (int)$r['id'] && strcasecmp(trim($f['receptor_rfc']), trim($r['rfc'])) === 0,
            'La factura debe tener el mismo emisor y receptor que la prefactura.');
        foreach (_prefactura::CABECERA_IDS as $campo) {
            if ($campo === 'fc_csd_id') { continue; } // Otro certificado de la misma empresa conserva la identidad.
            _bloqueo_revision_emision::exigir((int)$f[$campo] === (int)$prefactura['cabecera'][$campo], 'Los datos de pago, moneda o domicilio de la factura no coinciden.');
        }
        foreach (['exportacion','observaciones','global_periodicidad','global_meses','global_anio','com_tipo_producto_id'] as $campo) {
            if ($campo === 'com_tipo_producto_id' && !array_key_exists($campo, $prefactura['cabecera'])) { continue; }
            _bloqueo_revision_emision::exigir(trim((string)($f[$campo] ?? '')) === trim((string)($prefactura['cabecera'][$campo] ?? '')),
                'Los datos complementarios de la factura no coinciden con la prefactura.');
        }
        foreach (['subtotal'=>'sub_total_base','descuento'=>'total_descuento','traslados'=>'total_traslados','retenciones'=>'total_retenciones','total'=>'total'] as $campo=>$columna) {
            _bloqueo_revision_emision::exigir($this->moneda($f[$columna]) === $prefactura['totales'][$campo], 'Los importes de la factura no coinciden con la prefactura.');
        }
        $partidas = $this->sql('SELECT p.*,CAST(p.cantidad AS CHAR) AS cantidad,CAST(p.valor_unitario AS CHAR) AS valor_unitario,CAST(p.descuento AS CHAR) AS descuento FROM fc_partida p WHERE fc_factura_id=? ORDER BY id FOR UPDATE', [$facturaId])->fetchAll(PDO::FETCH_ASSOC);
        _bloqueo_revision_emision::exigir(count($partidas) === count($prefactura['partidas']), 'Los conceptos de la factura no coinciden con la prefactura.');
        foreach ($partidas as $indice=>$partida) {
            $esperada = $prefactura['partidas'][$indice];
            foreach (['com_producto_id','cat_sat_obj_imp_id'] as $campo) { _bloqueo_revision_emision::exigir((int)$partida[$campo] === (int)$esperada[$campo], 'El producto o el objeto de impuesto no coinciden.'); }
            _bloqueo_revision_emision::exigir($partida['descripcion'] === $esperada['descripcion'], 'La descripción de un concepto no coincide.');
            foreach (['cantidad','valor_unitario'] as $campo) { _bloqueo_revision_emision::exigir($this->numero($partida[$campo]) === _prefactura::micro($esperada[$campo]), 'La cantidad o el precio del concepto no coinciden.'); }
            _bloqueo_revision_emision::exigir($this->moneda($partida['descuento']) === $esperada['descuento'], 'El descuento del concepto no coincide.');
            foreach (['traslados'=>'fc_traslado','retenciones'=>'fc_retenido'] as $clase=>$tabla) {
                $reales = $this->sql('SELECT cat_sat_tipo_factor_id,cat_sat_factor_id,cat_sat_tipo_impuesto_id,CAST(total AS CHAR) AS total FROM '.$tabla.' WHERE fc_partida_id=? ORDER BY id FOR UPDATE', [$partida['id']])->fetchAll(PDO::FETCH_ASSOC);
                _bloqueo_revision_emision::exigir($this->impuestos_comparables($reales) === $this->impuestos_comparables($esperada[$clase]), 'El desglose de impuestos no coincide.');
            }
            $prediales = $this->sql('SELECT descripcion FROM fc_cuenta_predial WHERE fc_partida_id=? ORDER BY id FOR UPDATE', [$partida['id']])->fetchAll(PDO::FETCH_COLUMN);
            _bloqueo_revision_emision::exigir($prediales === ($esperada['cuenta_predial'] === '' ? [] : [$esperada['cuenta_predial']]), 'La cuenta predial no coincide.');
        }
        $correos = $this->sql('SELECT c.descripcion FROM fc_email e INNER JOIN com_email_cte c ON c.id=e.com_email_cte_id WHERE e.fc_factura_id=? FOR UPDATE', [$facturaId])->fetchAll(PDO::FETCH_COLUMN);
        $correos = array_values(array_unique(array_map(static fn(string $v): string => strtolower(trim($v)), $correos)));sort($correos);
        _bloqueo_revision_emision::exigir($correos === $prefactura['correos'], 'Los destinatarios de la factura no coinciden con la prefactura.');
        $relaciones = $this->sql('SELECT r.cat_sat_tipo_relacion_id,fr.fc_factura_id FROM fc_relacion r
            INNER JOIN fc_factura_relacionada fr ON fr.fc_relacion_id=r.id WHERE r.fc_factura_id=? FOR UPDATE', [$facturaId])->fetchAll(PDO::FETCH_ASSOC);
        $esperadas = array_map(static fn(array $v): array => array_intersect_key($v, array_flip(['cat_sat_tipo_relacion_id','fc_factura_id'])), $prefactura['relaciones']);
        _bloqueo_revision_emision::exigir($this->relaciones_comparables($relaciones) === $this->relaciones_comparables($esperadas), 'Los comprobantes relacionados no coinciden.');
        $cancelaciones = $this->sql("SELECT e.descripcion FROM fc_factura_etapa fe INNER JOIN pr_etapa_proceso ep ON ep.id=fe.pr_etapa_proceso_id
            INNER JOIN pr_etapa e ON e.id=ep.pr_etapa_id WHERE fe.fc_factura_id=? FOR UPDATE", [$facturaId])->fetchAll(PDO::FETCH_COLUMN);
        foreach ($cancelaciones as $etapa) { _bloqueo_revision_emision::exigir(!str_contains(strtoupper($etapa), 'CANCELAD'), 'La factura registra una cancelación.'); }
    }

    private function crear_partida(int $facturaId, array $p): void
    {
        $datos = array_intersect_key($p, array_flip(['com_producto_id','descripcion','cantidad','valor_unitario','descuento','cat_sat_obj_imp_id','cat_sat_conf_imps_id']));
        $datos['fc_factura_id'] = $facturaId;
        // La partida nativa inserta primero y acumula los impuestos después.
        $datos['total'] = $datos['total_traslados'] = $datos['total_retenciones'] = '0';
        if ($p['cuenta_predial'] !== '') { $datos['cuenta_predial'] = $p['cuenta_predial']; }
        $modelo = new _prefactura_partida_nativa($this->link, $p['cuenta_predial']);
        $id = $this->alta($modelo, $datos, 'No se pudo copiar un concepto a la factura.');
        // El ciclo nativo recalcula cada impuesto y los totales; nunca se fuerzan los del formulario.
        foreach (['traslados'=>'fc_traslado','retenciones'=>'fc_retenido'] as $clase=>$tabla) {
            $ids = $this->sql('SELECT id FROM '.$tabla.' WHERE fc_partida_id=? ORDER BY id FOR UPDATE', [$id])->fetchAll(PDO::FETCH_COLUMN);
            foreach ($ids as $impuestoId) {
                $impuestoModelo = $clase === 'traslados' ? new fc_traslado($this->link) : new fc_retenido($this->link);
                $this->resultado($impuestoModelo->elimina_bd((int)$impuestoId), 'No se pudo sustituir la configuración de impuestos.');
            }
            foreach ($p[$clase] as $impuesto) {
                $impuestoModelo = $clase === 'traslados' ? new fc_traslado($this->link) : new fc_retenido($this->link);
                $this->alta($impuestoModelo, ['fc_partida_id'=>$id,'cat_sat_tipo_factor_id'=>$impuesto['cat_sat_tipo_factor_id'],
                    'cat_sat_factor_id'=>$impuesto['cat_sat_factor_id'],'cat_sat_tipo_impuesto_id'=>$impuesto['cat_sat_tipo_impuesto_id'],
                    'descripcion'=>'Impuesto revisado en prefactura'], 'No se pudo copiar un impuesto de la prefactura.');
            }
        }
        if ($p['cuenta_predial'] !== '' && (int)$this->sql('SELECT COUNT(*) FROM fc_cuenta_predial WHERE fc_partida_id=?', [$id])->fetchColumn() === 0) {
            $this->alta(new _prefactura_predial_nativo($this->link, $p['cuenta_predial']), ['fc_partida_id'=>$id], 'No se pudo copiar la cuenta predial.');
        }
        // La descripción automática del catálogo no reemplaza la edición revisada.
        $this->resultado($modelo->modifica_bd(['descripcion'=>$p['descripcion']], $id), 'No se pudo conservar la descripción del concepto.');
    }

    private function correos(int $facturaId, array $prefactura): void
    {
        // El alta nativa propone contactos del cliente; esta captura conserva los revisados expresamente.
        $ids = $this->sql('SELECT id FROM fc_email WHERE fc_factura_id=? FOR UPDATE', [$facturaId])->fetchAll(PDO::FETCH_COLUMN);
        foreach ($ids as $id) { $this->resultado((new fc_email($this->link))->elimina_bd((int)$id), 'No se pudo conservar la selección de correos.'); }
        foreach ($prefactura['correos'] as $email) {
            $contactos = $this->sql('SELECT id,status FROM com_email_cte WHERE com_cliente_id=? AND LOWER(TRIM(descripcion))=? ORDER BY id FOR UPDATE',
                [$prefactura['snapshot']['receptor']['id'],$email])->fetchAll(PDO::FETCH_ASSOC);
            $this->exigir(count($contactos) <= 1, 'Existe más de un contacto para el mismo correo. Revisa el catálogo del cliente.');
            if ($contactos !== []) {
                $this->exigir($contactos[0]['status'] === 'activo', 'Un destinatario está desactivado en el cliente. Revísalo antes de crear la factura.');
                $contacto = (int)$contactos[0]['id'];
            } else {
                $contacto = $this->alta(new com_email_cte($this->link), ['com_cliente_id'=>$prefactura['snapshot']['receptor']['id'],
                    'descripcion'=>$email], 'No se pudo integrar un destinatario de la prefactura.');
            }
            $this->alta(new fc_email($this->link), ['fc_factura_id'=>$facturaId,'com_email_cte_id'=>$contacto], 'No se pudo copiar el destinatario a la factura.');
        }
    }

    private function relaciones(int $facturaId, array $relaciones): void
    {
        $grupos = [];
        foreach ($relaciones as $r) {
            $origen = $this->sql("SELECT f.folio_fiscal,f.etapa,f.status FROM fc_factura f WHERE f.id=? FOR UPDATE", [$r['fc_factura_id']])->fetch(PDO::FETCH_ASSOC);
            $this->exigir(is_array($origen) && $origen['status'] === 'activo' && $origen['etapa'] === 'TIMBRADO'
                && strcasecmp($origen['folio_fiscal'], $r['uuid']) === 0, 'Un comprobante relacionado cambió. Revisa la prefactura.');
            $tipo = (int)$r['cat_sat_tipo_relacion_id'];
            if (!isset($grupos[$tipo])) { $grupos[$tipo] = $this->alta(new fc_relacion($this->link),
                ['fc_factura_id'=>$facturaId,'cat_sat_tipo_relacion_id'=>$tipo], 'No se pudo crear la relación CFDI.'); }
            $this->alta(new fc_factura_relacionada($this->link), ['fc_relacion_id'=>$grupos[$tipo],'fc_factura_id'=>$r['fc_factura_id']], 'No se pudo copiar un comprobante relacionado.');
        }
    }

    private function referencias_vigentes(array $prefactura): void
    {
        $csd = $this->sql("SELECT c.status,e.status AS empresa_status,s.status AS sucursal_status,e.id AS empresa_id,e.rfc,e.razon_social,e.cat_sat_regimen_fiscal_id,s.dp_calle_pertenece_id,dp.descripcion_select AS domicilio
            FROM fc_csd c INNER JOIN org_sucursal s ON s.id=c.org_sucursal_id INNER JOIN org_empresa e ON e.id=s.org_empresa_id INNER JOIN dp_calle_pertenece dp ON dp.id=s.dp_calle_pertenece_id WHERE c.id=? FOR UPDATE",
            [$prefactura['cabecera']['fc_csd_id']])->fetch(PDO::FETCH_ASSOC);
        $this->exigir(is_array($csd) && $csd['status'] === 'activo' && $csd['empresa_status'] === 'activo' && $csd['sucursal_status'] === 'activo' && $csd['razon_social'] === $prefactura['snapshot']['emisor']['nombre']
            && $csd['domicilio'] === $prefactura['snapshot']['emisor']['domicilio'] && (int)$csd['empresa_id'] === (int)$prefactura['snapshot']['emisor']['id']
            && strcasecmp($csd['rfc'], $prefactura['snapshot']['emisor']['rfc']) === 0
            && (int)$csd['cat_sat_regimen_fiscal_id'] === $prefactura['cabecera']['cat_sat_regimen_fiscal_id']
            && (int)$csd['dp_calle_pertenece_id'] === $prefactura['cabecera']['dp_calle_pertenece_id'],
            'Los datos del emisor cambiaron. Revisa y guarda de nuevo la prefactura.');
        $receptor = $this->sql('SELECT c.id,c.rfc,c.razon_social,c.status,s.status AS sucursal_status,c.cat_sat_regimen_fiscal_id,
            s.dp_calle_pertenece_id,dp.descripcion_select AS domicilio,r.codigo AS regimen_codigo,r.descripcion AS regimen_descripcion,
            dp.descripcion_select AS domicilio_fiscal,cp.descripcion AS codigo_postal,CONCAT(r.codigo,\' \',r.descripcion) AS regimen_fiscal
            FROM com_sucursal s INNER JOIN com_cliente c ON c.id=s.com_cliente_id
            INNER JOIN dp_calle_pertenece dp ON dp.id=s.dp_calle_pertenece_id
            INNER JOIN dp_colonia_postal col ON col.id=dp.dp_colonia_postal_id INNER JOIN dp_cp cp ON cp.id=col.dp_cp_id
            INNER JOIN cat_sat_regimen_fiscal r ON r.id=c.cat_sat_regimen_fiscal_id WHERE s.id=? FOR UPDATE',
            [$prefactura['cabecera']['com_sucursal_id']])->fetch(PDO::FETCH_ASSOC);
        $snapshot = $prefactura['snapshot']['com_sucursal'];
        $this->exigir(is_array($receptor) && $receptor['status'] === 'activo' && $receptor['sucursal_status'] === 'activo'
            && (int)$receptor['id'] === (int)$prefactura['snapshot']['receptor']['id']
            && strcasecmp($receptor['rfc'], $prefactura['snapshot']['receptor']['rfc']) === 0
            && $receptor['razon_social'] === $prefactura['snapshot']['receptor']['nombre']
            && (int)$receptor['cat_sat_regimen_fiscal_id'] === (int)$snapshot['cat_sat_regimen_fiscal_id']
            && (int)$receptor['dp_calle_pertenece_id'] === (int)$snapshot['dp_calle_pertenece_id']
            && $receptor['domicilio'] === $prefactura['snapshot']['receptor']['domicilio']
            && $receptor['regimen_codigo'].' '.$receptor['regimen_descripcion'] === $prefactura['snapshot']['receptor']['regimen_fiscal'],
            'Los datos del receptor cambiaron. Revisa la prefactura.');
        foreach (['domicilio_fiscal','codigo_postal','regimen_fiscal'] as $campo) {
            if (isset($snapshot[$campo])) {
                $this->exigir($receptor[$campo] === $snapshot[$campo], 'El domicilio fiscal o régimen del receptor cambió. Revisa la prefactura.');
            }
        }
        foreach (_prefactura::CABECERA_IDS as $campo) {
            if (in_array($campo, ['fc_csd_id','com_sucursal_id'], true)) { continue; }
            $tabla = substr($campo, 0, -3);
            $this->exigir($this->sql("SELECT id FROM $tabla WHERE id=? AND status='activo' LOCK IN SHARE MODE", [$prefactura['cabecera'][$campo]])->fetchColumn() !== false,
                'Una selección fiscal dejó de estar activa. Revisa la prefactura.');
        }
        $cambio = $this->sql('SELECT CAST(monto AS CHAR) AS monto,cat_sat_moneda_id FROM com_tipo_cambio WHERE id=? LOCK IN SHARE MODE',
            [$prefactura['cabecera']['com_tipo_cambio_id']])->fetch(PDO::FETCH_ASSOC);
        $this->exigir(is_array($cambio) && (int)$cambio['cat_sat_moneda_id'] === $prefactura['cabecera']['cat_sat_moneda_id']
            && $this->numero($cambio['monto']) === $this->numero($prefactura['snapshot']['com_tipo_cambio']['monto']),
            'El tipo de cambio cambió. Revisa la prefactura.');
        foreach ($prefactura['partidas'] as $p) {
            $producto = $this->sql("SELECT p.status,p.codigo,p.aplica_predial,p.cat_sat_unidad_id,p.cat_sat_producto_id,
                CONCAT(u.codigo,' ',u.descripcion) AS unidad,COALESCE(NULLIF(p.codigo_sat,''),sat.codigo) AS clave_sat
                FROM com_producto p INNER JOIN cat_sat_unidad u ON u.id=p.cat_sat_unidad_id
                LEFT JOIN cat_sat_producto sat ON sat.id=p.cat_sat_producto_id WHERE p.id=? FOR UPDATE", [$p['com_producto_id']])->fetch(PDO::FETCH_ASSOC);
            $this->exigir(is_array($producto) && $producto['status'] === 'activo' && (int)$producto['cat_sat_unidad_id'] === $p['cat_sat_unidad_id']
                && (int)$producto['cat_sat_producto_id'] === $p['cat_sat_producto_id'] && $producto['unidad'] === $p['unidad']
                && $producto['clave_sat'] === $p['clave_sat'] && $producto['codigo'] === $p['codigo_producto']
                && $producto['aplica_predial'] === $p['aplica_predial'], 'La unidad, clave SAT o datos del producto cambiaron. Revisa la prefactura.');
            foreach ([...$p['traslados'], ...$p['retenciones']] as $i) {
                $esCuota = strcasecmp($i['tipo_factor'], 'Cuota') === 0 || strcasecmp($i['tipo_factor_descripcion'] ?? '', 'Cuota') === 0;
                $this->exigir(!$esCuota, 'La prefactura incluye una cuota: el cálculo nativo de factura debe habilitarse antes de convertir esta configuración. No se creó ningún documento.');
                $factor = $this->sql("SELECT CAST(f.factor AS CHAR) AS factor,tf.codigo AS tipo_factor,tf.descripcion AS tipo_descripcion,ti.codigo AS impuesto
                    FROM cat_sat_factor f INNER JOIN cat_sat_tipo_factor tf ON tf.id=? INNER JOIN cat_sat_tipo_impuesto ti ON ti.id=?
                    WHERE f.id=? AND f.status='activo' AND tf.status='activo' AND ti.status='activo' FOR UPDATE",
                    [$i['cat_sat_tipo_factor_id'],$i['cat_sat_tipo_impuesto_id'],$i['cat_sat_factor_id']])->fetch(PDO::FETCH_ASSOC);
                $this->exigir(is_array($factor) && $this->numero($factor['factor']) === _prefactura::micro($i['tasa'])
                    && $factor['tipo_factor'] === $i['tipo_factor'] && $factor['tipo_descripcion'] === $i['tipo_factor_descripcion']
                    && $factor['impuesto'] === $i['impuesto'], 'Una tasa o configuración de impuesto cambió. Revisa y guarda de nuevo la prefactura.');
            }
        }
    }

    private function alta(object $modelo, array $datos, string $mensaje): int
    {
        $this->exigir(!errores::$error, 'No se puede continuar mientras exista un error previo.');
        $r = $modelo->alta_registro(registro: $datos);
        $this->exigir(!errores::$error && is_object($r) && isset($r->registro_id) && (int)$r->registro_id > 0, $mensaje);
        return (int)$r->registro_id;
    }

    private function resultado(mixed $resultado, string $mensaje): void
    {
        $this->exigir(!errores::$error && (is_array($resultado) || is_object($resultado)), $mensaje);
    }

    private function impuestos_comparables(array $filas): array
    {
        $out = [];
        foreach ($filas as $r) { $out[] = implode(':', [(int)$r['cat_sat_tipo_factor_id'],(int)$r['cat_sat_factor_id'],(int)$r['cat_sat_tipo_impuesto_id'],$this->moneda($r['total'])]); }
        sort($out);return $out;
    }

    private function relaciones_comparables(array $filas): array
    {
        $out = [];
        foreach ($filas as $r) { $out[] = (int)$r['cat_sat_tipo_relacion_id'].':'.(int)$r['fc_factura_id']; }
        sort($out);return $out;
    }

    private function numero(mixed $valor): int
    {
        // Los DOUBLE heredados llegan como string en PDO; normalizar sin efectuar cálculos binarios.
        $this->exigir(is_string($valor) || is_int($valor), 'La factura contiene un importe no representable de forma exacta.');
        return _prefactura::micro($valor);
    }

    private function moneda(mixed $valor): string { return _prefactura::importe($this->numero($valor)); }

    private function motores(): void
    {
        foreach (self::TABLAS as $tabla) {
            $engine = $this->sql('SELECT ENGINE FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?', [$tabla])->fetchColumn();
            $this->exigir(strcasecmp((string)$engine, 'InnoDB') === 0, 'La conversión requiere las tablas nativas transaccionales InnoDB.');
        }
    }

    private function sql(string $consulta, array $valores = []): PDOStatement
    {
        try {
            $q = $this->link->prepare($consulta);
            if (!$q || !$q->execute($valores)) { throw new RuntimeException('No se pudo completar la copia de la prefactura.'); }
            return $q;
        } catch (PDOException) { throw new RuntimeException('No se pudo completar la copia. La operación se revertirá sin emitir documentos.'); }
    }

    private function exigir(bool $condicion, string $mensaje): void
    {
        if (!$condicion) { throw new RuntimeException($mensaje, 409); }
    }
}


/** Adaptación local del predial heredado: el alta nativa conserva toda la lógica de factura. */
final class _prefactura_partida_nativa extends fc_partida
{
    public function __construct(PDO $link, private readonly string $cuentaPredial)
    {
        parent::__construct($link);
    }

    public function alta_bd(array $keys_integra_ds = ['codigo','descripcion']): array|\stdClass
    {
        $this->modelo_entidad = new fc_factura($this->link);
        $this->modelo_retencion = new fc_retenido($this->link);
        $this->modelo_traslado = new fc_traslado($this->link);
        $this->modelo_predial = new _prefactura_predial_nativo($this->link, $this->cuentaPredial);
        $this->modelo_etapa = new fc_factura_etapa($this->link);
        return _partida::alta_bd($keys_integra_ds);
    }
}

/** El pipeline heredado envía solo la partida; la cuenta procede del snapshot ya validado. */
final class _prefactura_predial_nativo extends fc_cuenta_predial
{
    public function __construct(PDO $link, private readonly string $cuentaPredial)
    {
        parent::__construct($link);
    }

    public function alta_bd(array $keys_integra_ds = ['descripcion']): array|\stdClass
    {
        $this->registro['descripcion'] = $this->cuentaPredial;
        return parent::alta_bd($keys_integra_ds);
    }
}


/** El alta heredada descarta totales de captura: inicializa ceros sin depender de defaults SQL. */
final class _prefactura_factura_nativa extends fc_factura
{
    protected function limpia_alta_factura(array $registro): array
    {
        $registro = parent::limpia_alta_factura($registro);
        // Sólo valores iniciales de autoridad; las partidas nativas calculan los importes reales.
        $registro['total'] = '0';
        $registro['descuento'] = '0';
        return $registro;
    }
}
