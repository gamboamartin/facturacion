<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use PDO;
use RuntimeException;

/** Consolida el borrador y consulta la política de emisión sin preparar XML ni llamar al PAC. */
final class _emision_resumen_api
{
    public function __construct(private readonly PDO $link, private readonly int $grupo, private readonly int $usuario)
    {
    }

    public function capacidades(array $datos): array
    {
        $this->sinFiltros($datos);
        $this->exige('lista');
        $acciones = [];
        foreach ([
            'buscar'=>'lista','guardar_borrador'=>'alta_bd','editar_borrador'=>'modifica_bd',
            'agregar_partida'=>'alta_partida_bd',
            'editar_partida'=>'modifica_partida_bd','quitar_partida'=>'elimina_partida_api',
            'relaciones'=>'relaciones','agregar_relacion'=>'fc_relacion_alta_bd','quitar_relacion'=>'elimina_relacion_api',
            'timbrar'=>'timbra_xml','pdf'=>'genera_pdf','xml'=>'descarga_xml','enviar_correo'=>'envia_cfdi',
            'cancelar'=>'cancela_bd','acuse'=>'verifica_cancelacion',
        ] as $nombre => $accion) {
            $acciones[$nombre] = $this->permite($accion);
        }
        $acl = new _permiso_accion_api($this->link);
        $acciones['alta_cliente'] = $acl->permite($this->grupo,'com_cliente','alta_bd');
        $acciones['alta_producto'] = $acl->permite($this->grupo,'com_producto','alta_bd');
        $aclFiscal = ['timbrar'=>$acciones['timbrar'],'cancelar'=>$acciones['cancelar']];
        $acciones['descartar_borrador'] = $this->permite('elimina_bd');
        $acciones['recalcular'] = $acciones['editar_partida'];
        $auditoria = (bool)$this->sql("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
            AND TABLE_NAME='fc_emision_operacion_api' AND ENGINE='InnoDB'")->fetchColumn();
        foreach (['guardar_borrador','editar_borrador','agregar_partida','editar_partida','quitar_partida',
            'agregar_relacion','quitar_relacion','timbrar','cancelar','descartar_borrador','recalcular'] as $escritura) {
            $acciones[$escritura] = $auditoria && $acciones[$escritura];
        }
        $acciones['historial_borrador'] = $auditoria && $this->permite('historial_emision_api');
        $revision = $this->politica();
        return ['exito'=>true, 'capacidades'=>$acciones, 'acl_fiscal'=>$aclFiscal, 'aprobacion_disponible'=>$revision !== null,
            'requiere_aprobacion'=>$revision === null ? false : (bool)$revision['exigir_prefactura'],
            'permite_precio_manual'=>$this->permite('precio_manual_api'),
            'permite_descuentos'=>$this->permite('descuento_partida_api'),
            'multimoneda'=>(bool)$this->sql("SELECT COUNT(*)>1 FROM cat_sat_moneda WHERE status='activo' AND codigo<>'XXX'")->fetchColumn(),
            'vista_previa'=>false];
    }

    public function resumen(int $id, array $datos): array
    {
        $this->exige('lista');
        $antes = $this->version($id);
        $encabezado = $this->encabezado($id);
        $servicio = new _cfdi_operaciones_api($this->link,$this->grupo,$this->usuario,_tipo_cfdi_api::Factura);
        [, $consulta] = $servicio->documento('GET',$id,[]);
        $partidas = (new _emision_partidas_api($this->link,$this->grupo,$this->usuario))->resumen($id,$datos);
        $relaciones = $this->permite('relaciones') ? $servicio->relaciones($id,'GET',null,[])[1] : null;
        $aprobacion = $this->aprobacion($id,[]);
        if (!hash_equals($antes, $this->version($id))) {
            throw new _cliente_error_api('La factura cambió durante la consulta. Vuelve a consultarla.', 409, 'DOCUMENTO_EN_PROCESO');
        }
        return array_replace($partidas, ['exito'=>true,'factura_id'=>$id,'version'=>$antes,'factura'=>$consulta['registro'],
            'encabezado'=>$encabezado,'relaciones'=>$relaciones,'aprobacion'=>$aprobacion]);
    }

    public function aprobacion(int $id, array $datos): array
    {
        $this->sinFiltros($datos);
        $this->exige('lista');
        $this->encabezado($id);
        $politica = $this->politica();
        if ($politica === null) {
            return ['exito'=>true, 'disponible'=>false, 'estado'=>'no_instalada', 'exigir_prefactura'=>false];
        }
        $resultado = ['exito'=>true, 'disponible'=>true, 'exigir_prefactura'=>(bool)$politica['exigir_prefactura']];
        $vinculo = $this->sql('SELECT prefactura_id FROM fc_prefactura_factura WHERE factura_id=?', [$id])->fetchColumn();
        if (!$vinculo) {
            return $resultado + ['estado'=>'sin_prefactura'];
        }
        if (!class_exists(_factura_revision::class) || !_factura_revision::disponible($this->link)) {
            return $resultado + ['estado'=>'consultar_en_sistema'];
        }
        $revision = (new _factura_revision($this->link,$this->usuario))->resumen($id);
        return $resultado + array_intersect_key($revision, array_flip([
            'estado','prefactura','control_revision','puede_enviar','puede_ver_expediente','cambio_cobro',
        ]));
    }

    public function prevalidar(int $id, array $datos): array
    {
        if (array_diff(array_keys($datos), ['version']) || (isset($datos['version']) && !is_string($datos['version']))) {
            throw new _cliente_error_api('Envía una versión válida de la factura.', 400, 'SOLICITUD_INVALIDA');
        }
        $this->exige('lista');
        $this->exige('timbra_xml');
        $cabecera = $this->encabezado($id);
        $version = $this->version($id);
        if (isset($datos['version']) && !hash_equals($version,$datos['version'])) {
            throw new _cliente_error_api('Consulta nuevamente la factura.', 412, 'VERSION_DESACTUALIZADA');
        }
        $bloqueos = [];
        if ($cabecera['status'] !== 'activo' || $cabecera['etapa'] !== 'ALTA'
            || !in_array(trim((string)$cabecera['folio_fiscal']), ['','SIN UUID'], true)) {
            $bloqueos[] = 'FACTURA_FUERA_DE_BORRADOR';
        }
        if (!$this->sql("SELECT 1 FROM fc_partida WHERE fc_factura_id=? AND status='activo' LIMIT 1", [$id])->fetchColumn()) {
            $bloqueos[] = 'FACTURA_SIN_PARTIDAS';
        }
        $aprobacion = $this->aprobacion($id,[]);
        if ($aprobacion['disponible'] && !$this->autorizaEmision($id)) {
            $bloqueos[] = 'APROBACION_PENDIENTE';
        }
        $formato = new _emision_catalogos_api($this->link,$this->grupo,$this->usuario);
        $config = $formato->configuracion(['fc_csd_id'=>(int)$cabecera['fc_csd_id']]);
        foreach ($config['bloqueos'] as $bloqueo) {
            if ($bloqueo['codigo'] !== 'SIN_PERMISO_ALTA') {
                $bloqueos[] = $bloqueo['codigo'];
            }
        }
        if (trim((string)$cabecera['folio']) === '' || trim((string)$cabecera['serie']) === ''
            || ($config['emisor'] !== null && $config['emisor']['serie'] !== $cabecera['serie'])) {
            $bloqueos[] = 'FOLIO_O_SERIE_INCOMPATIBLE';
        }
        $intento = $this->sql("SELECT estado,codigo FROM fc_timbrado_intento WHERE factura_id=?",[$id])->fetch(PDO::FETCH_ASSOC);
        if ($intento && !($intento['estado'] === 'rechazado'
            || ($intento['estado'] === 'preparando' && $intento['codigo'] === 'FALLO_PREVIO'))) {
            $bloqueos[] = 'TIMBRADO_POR_VERIFICAR';
        }
        $referencia = null;
        if (!$bloqueos) {
            try {
                $referencia = $this->referenciaTimbrado($id,$version);
            } catch (_cliente_error_api $error) {
                if ($error->getCode() !== 422) {
                    throw $error;
                }
                $bloqueos[] = $error->codigo;
            }
        }
        if (!hash_equals($version,$this->version($id))) {
            throw new _cliente_error_api('La factura cambió durante la revisión.',412,'VERSION_DESACTUALIZADA');
        }
        return ['exito'=>true,'factura_id'=>$id,'version'=>$version,'aprobacion'=>$aprobacion,
            'listo_para_timbrar'=>$referencia !== null,'referencia_revision'=>$referencia,
            'bloqueos'=>$bloqueos];
    }

    /** Vincula la revisión al usuario, los datos del CFDI y la versión vigente del borrador. */
    public function referenciaTimbrado(int $id, string $version, ?array $fiscal = null): string
    {
        $versionActual = $this->version($id);
        if (!hash_equals($version,$versionActual)) {
            throw new _cliente_error_api('Consulta nuevamente la factura.',412,'VERSION_DESACTUALIZADA');
        }
        $fiscal ??= (new _cfdi_operaciones_api($this->link,$this->grupo,$this->usuario,_tipo_cfdi_api::Factura))
            ->datos_revision_factura($id);
        $base = $this->sql('SELECT DATABASE()')->fetchColumn();
        return self::huellaTimbrado((string)$base,$this->usuario,$this->grupo,$id,$version,$fiscal);
    }

    public static function huellaTimbrado(string $base, int $usuario, int $grupo, int $id, string $version,
        array $fiscal): string
    {
        return hash('sha256',json_encode([$base,$usuario,$grupo,$id,$version,$fiscal],JSON_THROW_ON_ERROR));
    }

    public function historial(int $id, array $filtros): array
    {
        $this->exige('lista');
        $this->exige('historial_emision_api');
        $this->encabezado($id);
        _emision_catalogos_api::compruebaFiltros($filtros, ['usuario_id','accion','fecha_desde','fecha_hasta','limite','offset']);
        [$limite,$offset] = _catalogo_facturacion_api::pagina($filtros);
        $condiciones = ['factura_id=?', 'http_estado IS NOT NULL'];
        $datos = [$id];
        foreach (['usuario_id','accion','fecha_desde','fecha_hasta'] as $campo) {
            if (!isset($filtros[$campo])) {
                continue;
            }
            [$condicion,$valor] = match ($campo) {
                'usuario_id' => ['usuario_id=?', _cliente_lectura_api::id($filtros[$campo])],
                'accion' => ['operacion=?', _cliente_lectura_api::texto($filtros[$campo])],
                'fecha_desde' => ['fecha_alta>=?', self::fecha($filtros[$campo],false)],
                'fecha_hasta' => ['fecha_alta<?', self::fecha($filtros[$campo],true)],
            };
            $condiciones[] = $condicion;
            $datos[] = $valor;
        }
        $where = implode(' AND ',$condiciones);
        $tope = $limite + 1;
        $filas = $this->sql("SELECT id,usuario_id,grupo_id,operacion,correlacion,version_anterior,version_nueva,ajuste,http_estado,fecha_alta
            FROM fc_emision_operacion_api WHERE $where ORDER BY fecha_alta DESC,id DESC LIMIT $tope OFFSET $offset",
            $datos)->fetchAll(PDO::FETCH_ASSOC);
        foreach ($filas as &$fila) {
            $fila['operacion_id'] = 'BOR-' . $fila['id'];
            $fila['ajuste'] = json_decode($fila['ajuste'],true,16,JSON_THROW_ON_ERROR);
            unset($fila['id']);
        }
        unset($fila);
        return ['exito'=>true,'factura_id'=>$id,'registros'=>array_slice($filas,0,$limite),'offset'=>$offset,
            'siguiente'=>(count($filas)>$limite && $offset+$limite<=100000) ? $offset+$limite : null];
    }

    private static function fecha(mixed $valor, bool $hasta): string
    {
        if (!is_string($valor) || preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/D',$valor) !== 1) {
            throw new _cliente_error_api('Usa una fecha YYYY-MM-DD.',400,'FECHA_INVALIDA');
        }
        $dia = \DateTimeImmutable::createFromFormat('!Y-m-d',$valor,new \DateTimeZone('America/Mexico_City'));
        if (!$dia || $dia->format('Y-m-d') !== $valor) {
            throw new _cliente_error_api('Revisa la fecha de búsqueda.',400,'FECHA_INVALIDA');
        }
        return ($hasta ? $dia->modify('+1 day') : $dia)->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    public function vistaPrevia(int $id, array $datos): never
    {
        $this->sinFiltros($datos);
        $this->exige('lista');
        $this->encabezado($id);
        throw new _cliente_error_api('Consulta el resumen del borrador. La vista previa PDF no está disponible.', 503,
            'VISTA_PREVIA_NO_DISPONIBLE');
    }

    public function version(int $id): string
    {
        $cabecera = $this->encabezado($id);
        $huella = hash_init('sha256');
        hash_update($huella, json_encode($cabecera, JSON_THROW_ON_ERROR));
        $consultas = [
            'SELECT * FROM fc_partida WHERE fc_factura_id=? ORDER BY id',
            'SELECT t.* FROM fc_traslado t JOIN fc_partida p ON p.id=t.fc_partida_id WHERE p.fc_factura_id=? ORDER BY t.id',
            'SELECT t.* FROM fc_retenido t JOIN fc_partida p ON p.id=t.fc_partida_id WHERE p.fc_factura_id=? ORDER BY t.id',
            'SELECT t.* FROM fc_cuenta_predial t JOIN fc_partida p ON p.id=t.fc_partida_id WHERE p.fc_factura_id=? ORDER BY t.id',
            'SELECT * FROM fc_relacion WHERE fc_factura_id=? ORDER BY id',
            'SELECT t.* FROM fc_factura_relacionada t JOIN fc_relacion r ON r.id=t.fc_relacion_id WHERE r.fc_factura_id=? ORDER BY t.id',
            'SELECT t.*,u.uuid FROM fc_uuid_fc t JOIN fc_relacion r ON r.id=t.fc_relacion_id
                JOIN fc_uuid u ON u.id=t.fc_uuid_id WHERE r.fc_factura_id=? ORDER BY t.id',
        ];
        foreach ($consultas as $indice => $sql) {
            hash_update($huella, ':' . $indice . ':');
            $q = $this->sql($sql, [$id]);
            while ($fila = $q->fetch(PDO::FETCH_ASSOC)) {
                hash_update($huella, json_encode($fila, JSON_THROW_ON_ERROR));
            }
        }
        return hash_final($huella);
    }

    private function autorizaEmision(int $id): bool
    {
        $this->link->beginTransaction();
        try {
            (new _prefactura_validacion($this->link,$this->usuario))->exigir_emision($id);
            return true;
        } catch (RuntimeException $error) {
            if ($error->getCode() !== 409) {
                throw $error;
            }
            return false;
        } finally {
            $this->link->rollBack();
        }
    }

    private function politica(): ?array
    {
        if (!class_exists(_prefactura_validacion::class) || !_prefactura_validacion::disponible($this->link)) {
            return null;
        }
        $registro = $this->sql('SELECT exigir_prefactura FROM fc_prefactura_validacion_config WHERE id=1')->fetch(PDO::FETCH_ASSOC);
        if (!$registro) {
            throw new _cliente_error_api('Revisa la configuración de aprobación interna.', 503, 'POLITICA_NO_DISPONIBLE');
        }
        return $registro;
    }

    private function encabezado(int $id): array
    {
        $fila = $this->sql("SELECT id,folio,serie,folio_fiscal,fecha,status,etapa,fc_csd_id,com_sucursal_id,
            cat_sat_forma_pago_id,cat_sat_metodo_pago_id,cat_sat_moneda_id,com_tipo_cambio_id,cat_sat_uso_cfdi_id,
            cat_sat_regimen_fiscal_id,dp_calle_pertenece_id,exportacion,observaciones,sub_total_base,total_descuento,
            total_traslados,total_retenciones,total FROM fc_factura
            WHERE id=? AND COALESCE(es_plantilla,'inactivo')<>'activo'", [$id])->fetch(PDO::FETCH_ASSOC);
        if (!$fila) {
            throw new _cliente_error_api('Factura no encontrada.', 404, 'FACTURA_NO_ENCONTRADA');
        }
        return $fila;
    }

    private function sinFiltros(array $datos): void
    {
        if ($datos !== []) {
            throw new _cliente_error_api('La operación no admite filtros.', 400, 'FILTRO_INVALIDO');
        }
    }

    private function exige(string $accion): void
    {
        if (!$this->permite($accion)) {
            throw new _cliente_error_api('Sin permiso para esta acción de la factura.', 403, 'SIN_PERMISO');
        }
    }

    private function permite(string $accion): bool
    {
        return (new _permiso_accion_api($this->link))->permite($this->grupo,'fc_factura',$accion);
    }

    private function sql(string $sql, array $parametros = []): \PDOStatement
    {
        $q = $this->link->prepare($sql);
        if (!$q || !$q->execute($parametros)) {
            throw new RuntimeException('No se pudo consultar la factura.');
        }
        return $q;
    }
}
