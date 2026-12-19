<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use config\generales;
use config\pac;
use PDO;

/** Lecturas para captura fiscal. La configuración y los permisos pertenecen a cada instalación. */
final class _emision_catalogos_api
{
    private const TABLAS = [
        'formas-pago' => 'cat_sat_forma_pago',
        'metodos-pago' => 'cat_sat_metodo_pago',
        'monedas' => 'cat_sat_moneda',
        'tipos-cambio' => 'com_tipo_cambio',
        'usos-cfdi' => 'cat_sat_uso_cfdi',
        'regimenes-fiscales' => 'cat_sat_regimen_fiscal',
        'tipos-comprobante' => 'cat_sat_tipo_de_comprobante',
        'tipos-relacion' => 'cat_sat_tipo_relacion',
    ];
    private const EMISOR = ['emisores', 'certificados', 'series', 'lugares-de-expedicion'];
    private const EXPORTACIONES = [
        '01' => 'No aplica', '02' => 'Definitiva con clave A1', '03' => 'Temporal',
        '04' => 'Definitiva con clave distinta de A1 o sin pedimento',
    ];

    public function __construct(private readonly PDO $link, private readonly int $grupo, private readonly int $usuario)
    {
    }

    public function configuracion(array $filtros = []): array
    {
        $this->autorizaCaptura();
        self::compruebaFiltros($filtros, ['fc_csd_id']);
        $emisor = isset($filtros['fc_csd_id'])
            ? $this->emisor(_cliente_lectura_api::id($filtros['fc_csd_id']))
            : $this->emisorPredeterminado();
        $inicia = $this->permite('fc_factura', 'alta_bd');
        $timbra = $this->permite('fc_factura', 'timbra_xml');
        $bloqueos = [];
        if (!$inicia) {
            $bloqueos[] = self::bloqueo('SIN_PERMISO_ALTA', 'Solicitar acceso al alta de facturas.', 'fc_factura', 'alta_bd');
        }
        if ($emisor === null) {
            $bloqueos[] = self::bloqueo('EMISOR_PENDIENTE', 'Seleccionar un CSD activo o registrar uno en Configuraciones.', 'fc_csd', 'alta_bd');
        } elseif (!$emisor['codigo_postal'] || !$emisor['cat_sat_regimen_fiscal_id'] || trim($emisor['serie']) === '') {
            $bloqueos[] = self::bloqueo('EMISOR_INCOMPLETO', 'Completar serie, domicilio y régimen fiscal del emisor.', 'fc_csd', 'modifica_bd');
        }
        $puedeIniciar = !$bloqueos;
        $pacConfigurado = class_exists(pac::class) && trim((string)((new pac())->pac_prov ?? '')) !== '';
        if (!$pacConfigurado) {
            $bloqueos[] = self::bloqueo('PAC_SIN_CONFIGURAR', 'Revisar el proveedor de timbrado en la instalación.',
                'fc_factura', 'timbra_xml');
        }
        if ($emisor !== null && $emisor['vigencia_csd']['estado'] !== 'vigente') {
            $bloqueos[] = self::bloqueo('CSD_NO_VIGENTE', 'Revisar la vigencia del certificado público del emisor.',
                'fc_cer_csd', 'alta_bd');
        }
        if ($emisor !== null && $emisor['vigencia_csd']['estado'] === 'vigente'
            && !$this->filas("SELECT 1 FROM fc_key_csd WHERE fc_csd_id=? AND status='activo' LIMIT 1", [$emisor['id']])) {
            $bloqueos[] = self::bloqueo('CLAVE_CSD_PENDIENTE', 'Integrar la clave privada del CSD desde Configuraciones.',
                'fc_key_csd', 'alta_bd');
        }
        if (!$timbra) {
            $bloqueos[] = self::bloqueo('SIN_PERMISO_TIMBRAR', 'Solicitar acceso al timbrado de facturas.', 'fc_factura', 'timbra_xml');
        }
        return [
            'exito' => true, 'puede_iniciar' => $puedeIniciar,
            'puede_timbrar' => $puedeIniciar && !$bloqueos && $timbra,
            'emisor' => $emisor, 'series' => $emisor === null ? [] : [$emisor['serie']],
            'lugar_expedicion' => $emisor === null ? null : ['id'=>$emisor['dp_calle_pertenece_id'],
                'codigo_postal'=>$emisor['codigo_postal'], 'descripcion'=>$emisor['domicilio']],
            'folio' => ['asignacion' => 'al_guardar', 'reservado' => false, 'serie' => $emisor['serie'] ?? null],
            'valores_predeterminados' => ['exportacion' => '01', 'fc_csd_id' => $emisor['id'] ?? null],
            'pac' => ['estado' => $pacConfigurado ? 'configurado' : 'sin_configurar', 'conectividad_verificada' => false],
            'bloqueos' => $bloqueos,
        ];
    }

    public function catalogo(string $nombre, array $filtros = []): array
    {
        $this->autorizaCaptura();
        if (!isset(self::TABLAS[$nombre]) && !in_array($nombre, self::EMISOR, true) && $nombre !== 'exportaciones') {
            throw new _cliente_error_api('Catálogo de emisión no disponible.', 404, 'CATALOGO_NO_ENCONTRADO');
        }
        $dependencias = match ($nombre) {
            'certificados', 'series', 'lugares-de-expedicion' => ['fc_csd_id'],
            'tipos-cambio' => ['cat_sat_moneda_id'],
            'usos-cfdi' => ['regimen_fiscal_id'],
            default => [],
        };
        self::compruebaFiltros($filtros, ['id', 'q', 'limite', 'offset', ...$dependencias]);
        if (in_array($nombre, self::EMISOR, true)) {
            return $this->catalogoEmisor($nombre, $filtros);
        }
        if ($nombre === 'exportaciones') {
            return $this->exportaciones($filtros);
        }
        $resultado = $this->catalogoFiscal($nombre, $filtros);
        if (isset($filtros['regimen_fiscal_id'])) {
            $this->exigeRegimen(_cliente_lectura_api::id($filtros['regimen_fiscal_id']));
            $resultado['advertencias'] = [self::avisoUso()];
        }
        return $resultado;
    }

    private function catalogoFiscal(string $nombre, array $filtros): array
    {
        $tabla = self::TABLAS[$nombre];
        $predeterminado = $nombre === 'tipos-relacion' ? "'inactivo' AS predeterminado" : 't.predeterminado';
        $select = 'SELECT t.id,t.codigo,t.descripcion,' . $predeterminado;
        $where = " WHERE t.status='activo'";
        $parametros = [];
        if ($nombre === 'tipos-cambio') {
            $select .= ',t.cat_sat_moneda_id,t.fecha,CAST(t.monto AS CHAR) AS monto';
            $where .= " AND t.monto>0 AND EXISTS (SELECT 1 FROM cat_sat_moneda m WHERE m.id=t.cat_sat_moneda_id AND m.status='activo')";
            if (isset($filtros['cat_sat_moneda_id'])) {
                $where .= ' AND t.cat_sat_moneda_id=?';
                $parametros[] = _cliente_lectura_api::id($filtros['cat_sat_moneda_id']);
            }
        }
        if ($nombre === 'tipos-comprobante') {
            $where .= " AND t.codigo='I'";
        }
        return $this->paginaSql($select . " FROM $tabla t" . $where, $parametros, $filtros,
            $nombre === 'tipos-cambio' ? 'fecha DESC,id DESC' : 'codigo,id');
    }

    /** Opciones del emisor derivadas de la misma relación CSD, sucursal emisora y empresa. */
    private function catalogoEmisor(string $nombre, array $filtros): array
    {
        $sql = self::sqlEmisor();
        $parametros = [];
        if (isset($filtros['fc_csd_id'])) {
            $sql .= ' AND c.id=?';
            $parametros[] = _cliente_lectura_api::id($filtros['fc_csd_id']);
        }
        $campos = match ($nombre) {
            'emisores' => ['empresa_id', 'emisor_rfc', 'razon_social'],
            'series' => ['id', 'serie', 'serie'],
            'lugares-de-expedicion' => ['dp_calle_pertenece_id', 'codigo_postal', 'domicilio'],
            default => ['id', 'codigo', 'descripcion'],
        };
        [$id, $codigo, $descripcion] = $campos;
        $proyeccion = "SELECT DISTINCT $id AS id,$codigo AS codigo,$descripcion AS descripcion,'inactivo' AS predeterminado";
        if ($nombre === 'certificados' || $nombre === 'series') {
            $proyeccion .= ', id AS fc_csd_id,empresa_id';
        }
        if ($nombre === 'lugares-de-expedicion') {
            $sql .= ' AND cp.id IS NOT NULL';
        }
        return $this->paginaSql("$proyeccion FROM ($sql) candidatos WHERE $id IS NOT NULL", $parametros, $filtros, 'codigo,id');
    }

    private function exportaciones(array $filtros): array
    {
        [$limite, $offset] = self::pagina($filtros);
        $busqueda = isset($filtros['q']) ? _cliente_lectura_api::texto($filtros['q']) : null;
        $id = isset($filtros['id']) ? _cliente_lectura_api::id($filtros['id']) : null;
        $filas = [];
        foreach (self::EXPORTACIONES as $codigo => $descripcion) {
            if (($id === null || $id === (int)$codigo)
                && ($busqueda === null || mb_stripos("$codigo $descripcion", $busqueda) !== false)) {
                $filas[] = ['id' => (int)$codigo, 'codigo' => $codigo, 'descripcion' => $descripcion,
                    'predeterminado' => $codigo === '01'];
            }
        }
        return self::respuestaPagina(array_slice($filas, $offset, $limite + 1), $limite, $offset);
    }

    public function sucursales(int $clienteId, array $filtros = []): array
    {
        $cliente = $this->cliente($clienteId);
        self::compruebaFiltros($filtros, ['id', 'q', 'limite', 'offset']);
        $seleccion = $this->sucursalPredeterminada($clienteId);
        $resultado = $this->paginaSql(self::sqlSucursal(), [$clienteId], $filtros, 'codigo,id');
        return $resultado + ['cliente_id' => $clienteId, 'sucursal_predeterminada_id' => $seleccion,
            'cliente_activo' => $cliente['status'] === 'activo'];
    }

    public function datosFacturacion(int $clienteId, array $filtros = []): array
    {
        $cliente = $this->cliente($clienteId);
        self::compruebaFiltros($filtros, ['com_sucursal_id', 'q', 'limite', 'offset']);
        $id = isset($filtros['com_sucursal_id']) ? _cliente_lectura_api::id($filtros['com_sucursal_id'])
            : $this->sucursalPredeterminada($clienteId);
        $sucursal = $id === null ? null : $this->sucursal($id, $clienteId);
        $regimen = $this->filaFiscal('regimenes-fiscales', (int)$cliente['cat_sat_regimen_fiscal_id']);
        $usos = $this->catalogoFiscal('usos-cfdi', array_intersect_key($filtros, array_flip(['q', 'limite', 'offset'])));
        $advertencias = [self::avisoUso()];
        if ($sucursal === null) {
            $advertencias[] = ['codigo' => 'SUCURSAL_PENDIENTE',
                'mensaje' => 'Selecciona una sucursal facturable o regístrala en Clientes con el permiso correspondiente.'];
        }
        return ['exito' => true, 'cliente_id' => $clienteId, 'rfc' => $cliente['rfc'],
            'razon_social' => $cliente['razon_social'], 'codigo_postal_fiscal' => $sucursal['codigo_postal'] ?? null,
            'regimen_fiscal' => $regimen, 'sucursal' => $sucursal, 'usos_cfdi' => $usos,
            'valores_predeterminados' => self::defaultsCliente($cliente), 'advertencias' => $advertencias];
    }

    public function cliente(int $id): array
    {
        $this->exige('com_cliente', 'lista');
        return (new _cliente_lectura_api($this->link, $this->grupo, $this->usuario))->registroVisible($id);
    }

    public function sucursal(int $id, ?int $clienteId = null): array
    {
        $this->exige('com_cliente', 'lista');
        if ($clienteId === null) {
            $fila = $this->filas('SELECT com_cliente_id FROM com_sucursal WHERE id=?', [$id])[0] ?? null;
            $clienteId = (int)($fila['com_cliente_id'] ?? 0);
        }
        if ($clienteId < 1) {
            throw new _cliente_error_api('Sucursal facturable no encontrada.', 404, 'SUCURSAL_NO_ENCONTRADA');
        }
        $cliente = $this->cliente($clienteId);
        $fila = $this->filas(self::sqlSucursal() . ' AND s.id=?', [$clienteId, $id])[0] ?? null;
        if ($fila === null) {
            throw new _cliente_error_api('Sucursal facturable no encontrada.', 404, 'SUCURSAL_NO_ENCONTRADA');
        }
        return self::presenta($fila) + ['cliente' => [
            'id' => $clienteId, 'rfc' => $cliente['rfc'], 'razon_social' => $cliente['razon_social'],
            'cat_sat_regimen_fiscal_id' => (int)$cliente['cat_sat_regimen_fiscal_id'],
        ], 'valores_predeterminados' => self::defaultsCliente($cliente)];
    }

    public function sucursalPredeterminada(int $clienteId): ?int
    {
        $this->cliente($clienteId);
        $filas = $this->filas(self::sqlSucursal() . " AND cp.id IS NOT NULL
            ORDER BY s.predeterminado='activo' DESC,s.id LIMIT 2", [$clienteId]);
        if (count($filas) === 1 || (count($filas) === 2 && $filas[0]['predeterminado'] === 'activo'
            && $filas[1]['predeterminado'] !== 'activo')) {
            return (int)$filas[0]['id'];
        }
        return null;
    }

    private static function sqlSucursal(): string
    {
        return "SELECT s.id,s.codigo,s.descripcion,s.com_cliente_id,s.predeterminado,s.dp_calle_pertenece_id,
            cp.descripcion AS codigo_postal
            FROM com_sucursal s JOIN com_cliente c ON c.id=s.com_cliente_id AND c.status='activo'
            LEFT JOIN dp_calle_pertenece d ON d.id=s.dp_calle_pertenece_id AND d.status='activo'
            LEFT JOIN dp_colonia_postal col ON col.id=d.dp_colonia_postal_id AND col.status='activo'
            LEFT JOIN dp_cp cp ON cp.id=col.dp_cp_id AND cp.status='activo'
            WHERE s.com_cliente_id=? AND s.status='activo'";
    }

    public function emisor(int $id): ?array
    {
        $this->autorizaCaptura();
        $fila = $this->filas(self::sqlEmisor() . ' AND c.id=?', [$id])[0] ?? null;
        return $fila === null ? null : $this->presentaEmisor($fila);
    }

    public function emisorPredeterminado(): ?array
    {
        $this->autorizaCaptura();
        $filas = $this->filas(self::sqlEmisor() . ' ORDER BY c.id LIMIT 2');
        return count($filas) === 1 ? $this->presentaEmisor($filas[0]) : null;
    }

    private static function sqlEmisor(): string
    {
        return "SELECT c.id,c.codigo,c.descripcion_select AS descripcion,c.serie,e.id AS empresa_id,
            e.rfc AS emisor_rfc,e.razon_social,r.id AS cat_sat_regimen_fiscal_id,s.dp_calle_pertenece_id,
            cp.descripcion AS codigo_postal,d.descripcion_select AS domicilio
            FROM fc_csd c JOIN org_sucursal s ON s.id=c.org_sucursal_id AND s.status='activo'
            JOIN org_empresa e ON e.id=s.org_empresa_id AND e.status='activo'
            LEFT JOIN cat_sat_regimen_fiscal r ON r.id=e.cat_sat_regimen_fiscal_id AND r.status='activo'
            LEFT JOIN dp_calle_pertenece d ON d.id=s.dp_calle_pertenece_id AND d.status='activo'
            LEFT JOIN dp_colonia_postal col ON col.id=d.dp_colonia_postal_id AND col.status='activo'
            LEFT JOIN dp_cp cp ON cp.id=col.dp_cp_id AND cp.status='activo'
            WHERE c.status='activo'";
    }

    private function presentaEmisor(array $fila): array
    {
        return self::presenta($fila) + ['vigencia_csd' => $this->vigenciaCertificado((int)$fila['id'])];
    }

    /** Solo abre el certificado público, en el mismo almacén de archivos que las descargas nativas. */
    private function vigenciaCertificado(int $csdId): array
    {
        $desconocida = ['estado' => 'sin_verificar', 'vence' => null, 'desde' => null];
        if (!class_exists(generales::class)) {
            return $desconocida;
        }
        $filas = $this->filas("SELECT d.ruta_absoluta FROM fc_cer_csd c
            JOIN doc_documento d ON d.id=c.doc_documento_id AND d.status='activo'
            WHERE c.fc_csd_id=? AND c.status='activo' ORDER BY c.id LIMIT 2", [$csdId]);
        if (count($filas) !== 1) {
            return $desconocida;
        }
        $ruta = realpath((string)$filas[0]['ruta_absoluta']);
        $raiz = realpath(rtrim((string)(new generales())->path_base, '/') . '/archivos');
        if (!$ruta || !$raiz || !str_starts_with($ruta, $raiz . '/') || !is_file($ruta)
            || !in_array(strtolower(pathinfo($ruta, PATHINFO_EXTENSION)), ['cer', 'crt', 'pem'], true)) {
            return $desconocida;
        }
        $contenido = @file_get_contents($ruta, false, null, 0, 65537);
        if ($contenido === false || strlen($contenido) > 65536) {
            return $desconocida;
        }
        if (!str_starts_with(ltrim($contenido), '-----BEGIN CERTIFICATE-----')) {
            $contenido = "-----BEGIN CERTIFICATE-----\n" . chunk_split(base64_encode($contenido), 64, "\n")
                . "-----END CERTIFICATE-----\n";
        }
        $datos = @openssl_x509_parse($contenido);
        if (!is_array($datos) || !isset($datos['validFrom_time_t'], $datos['validTo_time_t'])) {
            return $desconocida;
        }
        $ahora = time();
        $desde = (int)$datos['validFrom_time_t'];
        $vence = (int)$datos['validTo_time_t'];
        $estado = match (true) {
            $ahora < $desde => 'pendiente',
            $ahora > $vence => 'vencido',
            default => 'vigente',
        };
        return ['estado' => $estado, 'vence' => date(DATE_ATOM, $vence), 'desde' => date(DATE_ATOM, $desde)];
    }

    public function filaFiscal(string $nombre, int $id): ?array
    {
        return $this->catalogoFiscal($nombre, ['id' => $id])['registros'][0] ?? null;
    }

    private function exigeRegimen(int $id): void
    {
        if ($this->filaFiscal('regimenes-fiscales', $id) === null) {
            throw new _cliente_error_api('Régimen fiscal no disponible.', 422, 'REGIMEN_FISCAL_INVALIDO');
        }
    }

    public static function defaultsCliente(array $cliente): array
    {
        $defaults = [];
        foreach (['cat_sat_forma_pago_id', 'cat_sat_metodo_pago_id', 'cat_sat_moneda_id', 'cat_sat_uso_cfdi_id'] as $campo) {
            if ((int)($cliente[$campo] ?? 0) > 0) {
                $defaults[$campo] = (int)$cliente[$campo];
            }
        }
        return $defaults;
    }

    public function autorizaCaptura(): void
    {
        if (!$this->permite('fc_factura', 'lista') && !$this->permite('fc_factura', 'alta_bd')
            && !$this->permite('fc_factura', 'modifica_bd')) {
            throw new _cliente_error_api('Sin permiso para consultar datos de captura.', 403, 'PERMISO_INSUFICIENTE');
        }
    }

    public function exige(string $seccion, string $accion): void
    {
        if (!$this->permite($seccion, $accion)) {
            throw new _cliente_error_api('Sin permiso para la operación solicitada.', 403, 'PERMISO_INSUFICIENTE');
        }
    }

    private function permite(string $seccion, string $accion): bool
    {
        return (new _permiso_accion_api($this->link))->permite($this->grupo, $seccion, $accion);
    }

    private function paginaSql(string $sql, array $parametros, array $filtros, string $orden): array
    {
        [$limite, $offset] = self::pagina($filtros);
        $sql = "SELECT candidatos.* FROM ($sql) candidatos WHERE 1=1";
        if (isset($filtros['id'])) {
            $sql .= ' AND id=?';
            $parametros[] = _cliente_lectura_api::id($filtros['id']);
        }
        if (isset($filtros['q'])) {
            $patron = _cliente_lectura_api::contiene(_cliente_lectura_api::texto($filtros['q']));
            $sql .= " AND (codigo LIKE ? ESCAPE '!' OR descripcion LIKE ? ESCAPE '!')";
            array_push($parametros, $patron, $patron);
        }
        $sql .= " ORDER BY $orden LIMIT " . ($limite + 1) . ' OFFSET ' . $offset;
        return self::respuestaPagina(array_map(self::presenta(...), $this->filas($sql, $parametros)), $limite, $offset);
    }

    private static function pagina(array $filtros): array
    {
        return _catalogo_facturacion_api::pagina($filtros + ['limite' => 5]);
    }

    private static function respuestaPagina(array $filas, int $limite, int $offset): array
    {
        $siguiente = count($filas) > $limite && $offset + $limite <= 100000 ? $offset + $limite : null;
        return ['exito' => true, 'registros' => array_slice($filas, 0, $limite), 'limite' => $limite,
            'offset' => $offset, 'siguiente' => $siguiente];
    }

    private static function presenta(array $fila): array
    {
        foreach ($fila as $campo => $valor) {
            if ($valor !== null && ($campo === 'id' || str_ends_with($campo, '_id'))) {
                $fila[$campo] = (int)$valor;
            }
        }
        if (isset($fila['predeterminado'])) {
            $fila['predeterminado'] = $fila['predeterminado'] === 'activo';
        }
        return $fila;
    }

    public static function compruebaFiltros(array $filtros, array $permitidos): void
    {
        if (array_diff(array_keys($filtros), $permitidos) || in_array(null, $filtros, true)) {
            throw new _cliente_error_api('Filtro no permitido o vacío.', 400, 'FILTRO_INVALIDO');
        }
    }

    private static function avisoUso(): array
    {
        return ['codigo' => 'SIN_RELACION_USO_REGIMEN',
            'mensaje' => 'El catálogo nativo de usos CFDI no define una relación directa con el régimen.'];
    }

    private static function bloqueo(string $codigo, string $solucion, string $seccion, string $accion): array
    {
        return ['codigo' => $codigo, 'solucion' => $solucion, 'permiso' => ['seccion' => $seccion, 'accion' => $accion]];
    }

    private function filas(string $sql, array $parametros = []): array
    {
        $consulta = $this->link->prepare($sql);
        $consulta->execute($parametros);
        return $consulta->fetchAll(PDO::FETCH_ASSOC);
    }
}
