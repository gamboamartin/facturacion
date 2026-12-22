<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\controllers;

use config\database;
use DomainException;
use config\generales;
use gamboamartin\administrador\models\adm_session;
use gamboamartin\errores\errores;
use gamboamartin\facturacion\models\_consulta_factura_api;
use gamboamartin\facturacion\models\_cancelacion_factura_api;
use gamboamartin\facturacion\models\_pac_cancelacion_factura_api;
use gamboamartin\facturacion\models\_permiso_accion_api;
use gamboamartin\facturacion\models\_tipo_cfdi_api;
use gamboamartin\facturacion\models\_telegram_sesion_api;
use gamboamartin\facturacion\models\_catalogo_facturacion_api;
use gamboamartin\facturacion\models\_cliente_error_api;
use gamboamartin\facturacion\models\_cliente_escritura_api;
use gamboamartin\facturacion\models\_cfdi_operaciones_api;
use gamboamartin\facturacion\models\_filtros_factura_api;
use gamboamartin\facturacion\models\_emision_borrador_api;
use gamboamartin\facturacion\models\_emision_resumen_api;
use gamboamartin\facturacion\models\_emision_timbrado_api;
use gamboamartin\facturacion\models\_motivos_cancelacion_api;
use gamboamartin\facturacion\models\_aguaban_medicion;
use PDO;
use RuntimeException;
use Throwable;

/** Entrada JSON y adaptación de credenciales Bearer a la sesión del administrador. */
final class _sesion_http
{
    private const RUTA = '/api/sesion';
    private const RUTA_FACTURAS = '/api/facturas';
    private const RUTA_MOTIVOS = '/api/v1/motivos-cancelacion';
    private const MAX_BYTES = 8192;
    private const TOKEN = 'api-[a-f0-9]{64}';
    private const TOKEN_REST = '(?:api-|dlg-)[a-f0-9]{64}';
    private static ?string $recursoDelegado = null;
    private static ?string $referenciaDelegada = null;
    private static ?_telegram_sesion_api $auditoriaDelegada = null;
    private const SESION_INVALIDA = 'Sesión inválida o vencida';

    public static function procesa_peticion(): void
    {
        $ruta = explode('?', $_SERVER['REQUEST_URI'] ?? '', 2)[0];
        $metodo = $_SERVER['REQUEST_METHOD'] ?? '';
        self::protege_delegacion($ruta,$metodo);
        if ($ruta === self::RUTA) {
            unset($_GET['session_id']);
            self::loguea();
        }
        if ($ruta === '/api/v1/telegram' || str_starts_with($ruta,'/api/v1/telegram/')) {
            self::telegram($ruta,$metodo);
        }
        if ($ruta === self::RUTA_FACTURAS || $ruta === self::RUTA_MOTIVOS) {
            self::consulta_get($ruta);
        }
        if ($ruta === '/api/v1/aguaban' || str_starts_with($ruta, '/api/v1/aguaban/')) {
            self::medicion_aguaban($ruta, $metodo);
        }

        $emision = str_starts_with($ruta, '/api/v1/')
            ? _emision_http_api::ruta($ruta, $metodo, self::contrato_emision()) : null;
        if ($emision !== null) {
            self::recursos_v1([$ruta, 'emision', $emision[1] ?? '', $emision[0], $emision[2] ?? '']);
        }

        if (preg_match('#\A/api/v1/(facturas|notas-credito|complementos-pago)/([1-9][0-9]*)/cancelaciones\z#',
            $ruta, $partes) === 1) {
            if ($partes[1] === 'facturas' && $metodo === 'POST' && self::contrato_emision()) {
                self::recursos_v1([$ruta,'facturas',$partes[2],'cancelaciones']);
            }
            self::cancelaciones('POST', $partes[2], _tipo_cfdi_api::de_recurso($partes[1]));
        }
        if (preg_match('#\A/api/v1/cancelaciones/((?:CAN|CNC|CCP)-[0-9a-f]{32})\z#', $ruta, $partes) === 1) {
            self::cancelaciones('GET', $partes[1], _tipo_cfdi_api::de_operacion($partes[1]));
        }

        if ($ruta === '/api/v1/clientes' || str_starts_with($ruta, '/api/v1/clientes/')) {
            $cliente = _clientes_http_api::ruta($ruta);
            if ($cliente !== null) {
                self::recursos_v1([$ruta, 'clientes', ...$cliente]);
            }
            self::envia_json(404, ['exito'=>false,'codigo'=>'RECURSO_NO_ENCONTRADO','mensaje'=>'Recurso de clientes no encontrado']);
        }
        if ($ruta === '/api/v1/productos' || str_starts_with($ruta, '/api/v1/productos/')) {
            $producto = _productos_http_api::ruta($ruta);
            if ($producto !== null) {
                self::recursos_v1([$ruta, 'productos', ...$producto]);
            }
            self::envia_json(404, ['exito'=>false,'codigo'=>'RECURSO_NO_ENCONTRADO','mensaje'=>'Recurso de productos no encontrado']);
        }
        if (preg_match('#\A/api/v1/(facturas|notas-credito|complementos-pago)'
            . '(?:/([1-9][0-9]*)(?:/(partidas|relaciones|pagos|timbrados|xml|pdf|correos|duplicar)(?:/([1-9][0-9]*))?)?)?\z#',
            $ruta, $partes) === 1) {
            self::recursos_v1($partes);
        }

        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET'
            && preg_match('#\A/api/v1/facturas/([^/]+)\z#', $ruta, $referencia) === 1) {
            self::recursos_v1([$ruta, 'facturas', $referencia[1]]);
        }

        if (str_starts_with($ruta, '/api/v1/')) {
            self::envia_json(404, ['exito'=>false,'mensaje'=>'Recurso de API no encontrado']);
        }

        if (($_GET['seccion'] ?? null) === 'com_cliente'
            && ($_GET['accion'] ?? null) === _cliente_escritura_api::ACCION_ELIMINAR_CORREO) {
            self::envia_json(404, ['exito'=>false,'codigo'=>'RECURSO_NO_ENCONTRADO','mensaje'=>'Recurso no encontrado']);
        }
        if (($_GET['seccion'] ?? null) === 'com_producto' && in_array($_GET['accion'] ?? null,
            [_productos_http_api::ACCION_ESTADO, _productos_http_api::ACCION_HISTORIAL], true)) {
            self::envia_json(404, ['exito'=>false,'codigo'=>'RECURSO_NO_ENCONTRADO','mensaje'=>'Recurso no encontrado']);
        }

        // La sesión de integración solo se recibe en cabecera para evitar que viaje en URLs.
        $session_id = $_GET['session_id'] ?? '';
        if (is_string($session_id) && preg_match('/\A(?:api-|dlg-)/i',ltrim($session_id))) {
            self::responde(401, self::SESION_INVALIDA);
        }

        $autorizacion = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
        if (!preg_match('/\ABearer\s+api-/i', $autorizacion)) {
            return;
        }
        if (!self::es_https() || ($_GET['ws'] ?? null) !== '1' || $session_id !== '' ||
            !preg_match('/\A(?i:Bearer) (' . self::TOKEN . ')\z/', $autorizacion, $partes)) {
            self::responde(401, self::SESION_INVALIDA);
        }

        try {
            $config = new generales();
            if (!$config->aplica_seguridad) {
                self::falla_servicio();
            }
            if (self::sesion_bearer(self::conexion(), $partes[1]) === null) {
                self::responde(401, self::SESION_INVALIDA);
            }
        } catch (Throwable) {
            self::falla_servicio();
        }

        ini_set('display_errors', '0');
        if (is_string($_GET['seccion'] ?? null) && is_string($_GET['accion'] ?? null)
            && _tipo_cfdi_api::tryFrom(strtolower(trim($_GET['seccion']))) !== null
            && strtolower(trim($_GET['accion'])) === 'cancela_bd') {
            self::responde(403, 'La cancelación con Bearer se integra desde el servicio v1');
        }
        if (is_string($_GET['seccion'] ?? null) && is_string($_GET['accion'] ?? null)) {
            $seccion = strtolower(trim($_GET['seccion']));
            $accion = strtolower(trim($_GET['accion']));
            if (in_array($seccion, ['com_cliente', 'com_email_cte'], true) && $accion === 'elimina_bd') {
                self::responde(403, 'La eliminación de clientes y correos con Bearer se integra desde el servicio v1');
            }
            if ($seccion === 'com_producto' && $accion === 'elimina_bd') {
                self::responde(403, 'La eliminación de productos con Bearer se integra desde el servicio v1');
            }
        }
        ini_set('session.use_cookies', '0');
        ini_set('session.use_trans_sid', '0');
        header('Cache-Control: no-store');
        $_GET['session_id'] = $partes[1];
    }

    private static function protege_delegacion(string $ruta,string $metodo): void
    {
        $cabecera = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
        if (!preg_match('/\ABearer\s+dlg-/i',$cabecera)) {
            return;
        }
        if (!preg_match('/\A(?i:Bearer) (dlg-[a-f0-9]{64})\z/D',$cabecera) || array_key_exists('session_id',$_GET)) {
            self::envia_json(401,['exito'=>false,'codigo'=>'SESION_INVALIDA','mensaje'=>self::SESION_INVALIDA]);
        }
        self::$recursoDelegado = _telegram_http_api::negocio($ruta,$metodo,self::contrato_emision());
        if (self::$recursoDelegado === null) {
            self::envia_json(403,['exito'=>false,'codigo'=>'ALCANCE_SESION_DELEGADA',
                'mensaje'=>'La sesión delegada solo admite operaciones de negocio habilitadas.']);
        }
    }

    private static function telegram(string $ruta,string $metodo): never
    {
        if (!self::es_https()) {
            self::envia_json(403,['exito'=>false,'codigo'=>'HTTPS_REQUERIDO','mensaje'=>'Se requiere HTTPS.']);
        }
        if (array_key_exists('session_id',$_GET) || !preg_match('/\A(?i:Bearer) (' . self::TOKEN . ')\z/D',
            $_SERVER['HTTP_AUTHORIZATION'] ?? '',$token)) {
            self::envia_json(401,['exito'=>false,'codigo'=>'SESION_INVALIDA','mensaje'=>self::SESION_INVALIDA]);
        }
        ini_set('display_errors','0');
        try {
            $link = self::conexion();
            $sesion = self::sesion_bearer($link,$token[1]);
            if ($sesion === null) {
                throw new _cliente_error_api(self::SESION_INVALIDA,401,'SESION_INVALIDA');
            }
            (new _telegram_sesion_api($link))->exigeIntegrador((int)$sesion['adm_grupo_id']);
            $partes = _telegram_http_api::ruta($ruta);
            if ($partes === null) {
                throw new _cliente_error_api('Recurso de vínculos no encontrado.',404,'RECURSO_NO_ENCONTRADO');
            }
            [$recurso,$id,$permitidos] = $partes;
            if (!in_array($metodo,$permitidos,true)) {
                header('Allow: ' . implode(', ',$permitidos));
                throw new _cliente_error_api('Método no permitido.',405,'METODO_NO_PERMITIDO');
            }
            if (($metodo !== 'GET' && $_GET !== []) || ($recurso === 'vinculos' && $metodo === 'GET' && $_GET !== [])) {
                throw new _cliente_error_api('La operación no admite filtros.',400,'FILTRO_INVALIDO');
            }
            [$estado,$respuesta] = (new _telegram_http_api($link,(int)$sesion['adm_usuario_id'],(int)$sesion['adm_grupo_id']))
                ->atiende($metodo,$recurso,$id,in_array($metodo,['PUT','POST'],true) ? self::datos_json() : $_GET,$_SERVER);
            if (isset($respuesta['etag']) && preg_match('/\A"[a-f0-9]{64}"\z/D',$respuesta['etag'])) {
                header('ETag: ' . $respuesta['etag']);
            }
            self::envia_json($estado,$respuesta);
        } catch (DomainException $error) {
            $estado = $error->getCode();
            self::envia_json($estado,['exito'=>false,
                'codigo'=>$error instanceof _cliente_error_api ? $error->codigo : self::error_clientes($estado),
                'mensaje'=>$error->getMessage()] + ($error instanceof _cliente_error_api ? $error->detalle : []));
        } catch (Throwable) {
            error_log('Facturación: error interno del servicio de vínculos');
            self::envia_json(503,['exito'=>false,'codigo'=>'SERVICIO_NO_DISPONIBLE','mensaje'=>'Servicio de vínculos no disponible.']);
        }
    }

    private static function contexto_api(array $sesion): array
    {
        $datos = ['usuario_id'=>(int)$sesion['adm_usuario_id'],'grupo_id'=>(int)$sesion['adm_grupo_id']];
        if (isset($sesion['integrador_id'])) {
            $datos['integrador_id'] = (int)$sesion['integrador_id'];
        }
        return $datos;
    }

    private static function cierra_delegacion(int $estado): void
    {
        if (self::$referenciaDelegada === null) {
            return;
        }
        try {
            self::$auditoriaDelegada->cierra(self::$referenciaDelegada,$estado);
        } catch (Throwable) {
            error_log('Facturación: el resultado de una solicitud delegada requiere conciliarse.');
        }
    }

    private static function consulta_get(string $ruta): never
    {
        $es_catalogo = $ruta === self::RUTA_MOTIVOS;
        $error = $es_catalogo ? ['exito' => false] : ['error' => true];

        if (!self::es_https()) {
            self::envia_json(403, $error + ['mensaje' => 'La consulta requiere HTTPS']);
        }
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
            header('Allow: GET');
            self::envia_json(405, $error + ['mensaje' => 'Método no permitido']);
        }

        $autorizacion = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
        if (array_key_exists('session_id', $_GET) ||
            !preg_match('/\A(?i:Bearer) (' . self::TOKEN_REST . ')\z/', $autorizacion, $partes)) {
            self::envia_json(401, $error + ['mensaje' => self::SESION_INVALIDA]);
        }

        ini_set('display_errors', '0');
        try {
            $link = self::conexion();
            $sesion = self::sesion_bearer($link, $partes[1]);
            if ($sesion === null) {
                self::envia_json(401, $error + ['mensaje' => self::SESION_INVALIDA]);
            }
            $grupo_id = (int)$sesion['adm_grupo_id'];
            if ($es_catalogo) {
                $permiso = new _permiso_accion_api($link);
                if (!$permiso->permite($grupo_id, 'cat_sat_motivo_cancelacion', 'lista')
                    && !$permiso->permite($grupo_id, 'fc_factura', 'cancela_bd')) {
                    self::envia_json(403, $error + ['mensaje' => 'Sin permiso para consultar motivos de cancelación']);
                }
                $registros = (new _motivos_cancelacion_api($link))->registros();
                self::envia_json(200, ['exito' => true, 'registros' => $registros]);
            }
            [$estado, $respuesta] = (new _consulta_factura_api($link))->consulta($grupo_id, $_GET);
        } catch (Throwable) {
            error_log('Facturación: error interno en ' . $ruta);
            $mensaje = $es_catalogo ? 'Catálogo de motivos de cancelación no disponible'
                : 'Servicio de consulta de facturas no disponible';
            self::envia_json(503, $error + ['mensaje' => $mensaje]);
        }
        self::envia_json($estado, $respuesta);
    }

    private static function contrato_emision(): bool
    {
        return ($_SERVER['HTTP_X_CONTRATO_EMISION'] ?? '') === '1';
    }

    private static function medicion_aguaban(string $ruta, string $metodo): never
    {
        ini_set('display_errors', '0');
        if (!self::es_https()) {
            self::envia_json(403, ['exito' => false, 'mensaje' => 'Se requiere HTTPS.']);
        }
        if (isset($_GET['session_id']) || !preg_match('/\A(?i:Bearer) ('.self::TOKEN.')\z/D',
            $_SERVER['HTTP_AUTHORIZATION'] ?? '', $token)) {
            self::envia_json(401, ['exito' => false, 'mensaje' => self::SESION_INVALIDA]);
        }
        try {
            $link = self::conexion();
            $sesion = self::sesion_bearer($link, $token[1]);
            if ($sesion === null) {
                self::envia_json(401, ['exito' => false, 'mensaje' => self::SESION_INVALIDA]);
            }
            $_SESSION = self::contexto_api($sesion);
            [$estado, $respuesta] = _aguaban_medicion_http::atender(
                new _aguaban_medicion($link, (int)$sesion['adm_usuario_id']), $ruta, $metodo
            );
            self::envia_json($estado, ['exito' => true] + $respuesta);
        } catch (Throwable $error) {
            [$estado, $mensaje] = _aguaban_medicion::error($error);
            if ($estado >= 500) {
                error_log('Facturación: no se pudo atender el recurso de medición de Aguabán');
            }
            self::envia_json($estado, ['exito' => false, 'mensaje' => $mensaje]);
        }
    }

    private static function recursos_v1(array $ruta): never
    {
        $error = ['exito' => false];
        $esCliente = $ruta[1] === 'clientes';
        $esProducto = $ruta[1] === 'productos';
        $esEmision = $ruta[1] === 'emision';
        $esFacturaAmpliada = $ruta[1] === 'facturas' && self::contrato_emision();
        $esCatalogo = $esCliente || $esProducto || $esEmision || $esFacturaAmpliada;
        if ($esCatalogo) $error['codigo'] = 'HTTPS_REQUERIDO';
        if (!self::es_https()) {
            self::envia_json(403, $error + ['mensaje' => 'Se requiere HTTPS']);
        }
        if (array_key_exists('session_id', $_GET) || !preg_match('/\A(?i:Bearer) (' . self::TOKEN_REST . ')\z/',
            $_SERVER['HTTP_AUTHORIZATION'] ?? '', $token)) {
            if ($esCatalogo) $error['codigo'] = 'SESION_INVALIDA';
            self::envia_json(401, $error + ['mensaje' => self::SESION_INVALIDA]);
        }

        ini_set('display_errors', '0');
        $consulta_facturas = $ruta[1] === 'facturas' && ($ruta[3] ?? '') === ''
            && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET';
        $anterior = $_SESSION ?? [];
        $respondida = false;
        $nivel = ob_get_level();
        ob_start($esCatalogo ? static fn(string $salida): string => '' : null);
        if ($esCatalogo) {
            // Métodos heredados pueden ejecutar exit. Se descarta la salida de diagnóstico.
            register_shutdown_function(static function () use (&$respondida, $nivel): void {
                if (!$respondida) {
                    self::descarta_salida_clientes($nivel);
                    self::envia_json(500, ['exito'=>false,'codigo'=>'ERROR_INTERNO','mensaje'=>'Servicio no disponible']);
                }
            });
        }
        try {
            $link = self::conexion();
            $sesion = self::sesion_bearer($link, $token[1]);
            if ($sesion === null) {
                if ($esCatalogo) throw new _cliente_error_api(self::SESION_INVALIDA, 401, 'SESION_INVALIDA');
                self::envia_json(401, $error + ['mensaje' => self::SESION_INVALIDA]);
            }
            $grupo = (int)$sesion['adm_grupo_id'];
            $usuario = (int)$sesion['adm_usuario_id'];
            $_SESSION = self::contexto_api($sesion);
            $tipo = _tipo_cfdi_api::de_recurso($ruta[1]);
            $id = self::id_en_ruta($ruta[2] ?? '');
            $subrecurso = $ruta[3] ?? '';
            $sub_id = $esProducto || $esEmision ? null : self::id_en_ruta($ruta[4] ?? '');
            $parte = $esProducto && ($ruta[4] ?? '') !== '' ? $ruta[4] : null;
            if (!$esCliente && !$esProducto && !$esEmision && (($tipo === null && $subrecurso !== '')
                || ($sub_id !== null && !in_array($subrecurso, ['partidas','relaciones','pagos'], true))
                || ($subrecurso === 'pagos' && $tipo !== _tipo_cfdi_api::Complemento))) {
                throw new DomainException('Recurso no encontrado', 404);
            }
            if ($subrecurso === 'duplicar' && !$esFacturaAmpliada) {
                throw new DomainException('Recurso no encontrado',404);
            }
            $permitidos = match (true) {
                $esCliente => _clientes_http_api::metodos($id, $subrecurso, $sub_id),
                $esProducto => _productos_http_api::metodos($id, $subrecurso, $parte),
                $esEmision => [_emision_http_api::metodo($subrecurso)],
                default => self::metodos_recurso($subrecurso, $id, $sub_id, $tipo),
            };
            if (!$permitidos) {
                throw new DomainException('Recurso no encontrado', 404);
            }
            $metodo = $_SERVER['REQUEST_METHOD'] ?? '';
            if (!in_array($metodo, $permitidos, true)) {
                header('Allow: ' . implode(', ', $permitidos));
                throw new DomainException('Método no permitido', 405);
            }
            if ($esCatalogo && $metodo === 'DELETE' && file_get_contents('php://input', false, null, 0, 1) !== '') {
                throw new _cliente_error_api('DELETE no admite cuerpo.', 400, 'SOLICITUD_INVALIDA');
            }
            $omiteJson = $esCliente ? $subrecurso === 'leer-cif'
                : ($subrecurso === 'correos' || (!$esFacturaAmpliada && $subrecurso === 'timbrados'));
            $datos = in_array($metodo, ['POST','PATCH','PUT'], true) && !$omiteJson
                ? self::datos_json($esEmision && $subrecurso === 'prevalidar') : $_GET;
            if ($consulta_facturas && isset($_SERVER['QUERY_STRING'])) {
                $datos = _filtros_factura_api::entrada_http($_SERVER['QUERY_STRING']);
            }
            if ($esEmision) {
                if (($ruta[2] ?? '') !== '' && $id === null) {
                    throw new _cliente_error_api('El identificador no es válido.', 400, 'ID_INVALIDO');
                }
                if ($subrecurso === 'recalcular' && ($datos['simular'] ?? true) === false) {
                    $revalida = self::revalida_sesion($link,$token[1],$grupo,$usuario);
                    [$estado,$respuesta] = self::escribe_emision($link,$grupo,$usuario,'POST',$subrecurso,$id,null,$datos,$revalida);
                } else {
                    [$estado,$respuesta] = (new _emision_http_api($link,$grupo,$usuario))
                        ->ejecuta($subrecurso,$id,($ruta[4] ?? '') === '' ? null : $ruta[4],$datos);
                }
            } elseif ($esCliente || $esProducto || $esFacturaAmpliada) {
                $revalida = self::revalida_sesion($link,$token[1],$grupo,$usuario);
                $entrada = $metodo === 'DELETE' ? [] : $datos;
                [$estado,$respuesta] = match (true) {
                    $esProducto => (new _productos_http_api($link,$grupo,$usuario))
                        ->ejecuta($metodo,$id,$subrecurso,$parte,$entrada,$revalida),
                    $esCliente => (new _clientes_http_api($link,$grupo,$usuario))
                        ->ejecuta($metodo,$id,$subrecurso,$sub_id,$ruta[5] ?? '',$entrada,$revalida),
                    default => self::factura_ampliada($link,$grupo,$usuario,$metodo,$id,$subrecurso,$sub_id,$entrada,$revalida),
                };
            } elseif ($tipo === null) {
                [$estado,$respuesta] = (new _catalogo_facturacion_api($link,$grupo))->opera($ruta[1],$metodo,$id,$datos);
            } else {
                $servicio = new _cfdi_operaciones_api($link,$grupo,$usuario,$tipo);
                [$estado,$respuesta] = match ($subrecurso) {
                    'partidas' => $servicio->partidas($id,$metodo,$sub_id,$datos),
                    'relaciones' => $servicio->relaciones($id,$metodo,$sub_id,$datos),
                    'pagos' => $servicio->pagos($id,$metodo,$sub_id,$datos),
                    'timbrados' => $metodo === 'GET' ? $servicio->consulta_timbre($id) : $servicio->timbra($id),
                    'correos' => $metodo === 'GET' ? $servicio->destinatarios_correo($id) : $servicio->envio_correo($id),
                    'xml', 'pdf' => $servicio->descarga($id,$subrecurso),
                    default => $servicio->documento($metodo,$id,$datos),
                };
            }
        } catch (DomainException $e) {
            $estado = $e->getCode();
            $respuesta = ['exito' => false, 'mensaje' => $e->getMessage()];
            if ($esCatalogo) {
                $respuesta['codigo'] = $e instanceof _cliente_error_api ? $e->codigo : self::error_clientes($estado);
                if ($e instanceof _cliente_error_api) $respuesta += $e->detalle;
            }
        } catch (Throwable) {
            error_log('Facturación: error interno en API de recursos');
            $estado = $consulta_facturas || $esCatalogo ? 500 : 503;
            $respuesta = ['exito' => false, 'mensaje' => 'Servicio no disponible'];
            if ($esCatalogo) $respuesta['codigo'] = 'ERROR_INTERNO';
        } finally {
            if ($esCatalogo) self::descarta_salida_clientes($nivel);
            else ob_end_clean();
            $_SESSION = $anterior;
        }
        if ($estado === 200 && isset($respuesta['archivo'])) {
            $respondida = true;
            self::cierra_delegacion(200);
            $formato = $respuesta['formato'];
            http_response_code(200);
            header('Content-Type: ' . ($formato === 'pdf' ? 'application/pdf' : 'application/xml'));
            header('Content-Disposition: attachment; filename="' . $respuesta['nombre'] . '"');
            header('Cache-Control: no-store');
            header('X-Content-Type-Options: nosniff');
            echo $respuesta['archivo'];
            exit;
        }
        $version = $respuesta['version'] ?? $respuesta['registro']['version'] ?? null;
        if ($esCatalogo && $estado < 300 && is_string($version) && preg_match('/\A[a-f0-9]{64}\z/D', $version)) {
            header('ETag: "' . $version . '"');
        }
        if ($esFacturaAmpliada && $estado === 202 && isset($respuesta['operacion_id'])) {
            $ubicacion = $subrecurso === 'timbrados' ? 'timbrados' : 'cancelaciones';
            header('Location: /api/v1/' . $ubicacion . '/' . rawurlencode($respuesta['operacion_id']));
        }
        $respondida = true;
        self::envia_json($estado,$respuesta);
    }

    private static function revalida_sesion(PDO $link,string $token,int $grupo,int $usuario): \Closure
    {
        return static function () use ($link,$token,$grupo,$usuario): void {
            $actual = self::sesion_bearer($link,$token);
            if ($actual === null) {
                throw new _cliente_error_api(self::SESION_INVALIDA,401,'SESION_INVALIDA');
            }
            if ((int)$actual['adm_grupo_id'] !== $grupo || (int)$actual['adm_usuario_id'] !== $usuario) {
                throw new _cliente_error_api('El grupo del usuario cambió. Consulta de nuevo.',403,'GRUPO_MODIFICADO');
            }
        };
    }

    private static function escribe_emision(PDO $link,int $grupo,int $usuario,string $metodo,string $recurso,
        ?int $id,?int $parte,array $datos,\Closure $sesion): array
    {
        return (new _emision_borrador_api($link,$grupo,$usuario))->escribe($metodo,$recurso,$id,$parte,$datos,
            $_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? null,$_SERVER['HTTP_IF_MATCH'] ?? null,
            $_SERVER['HTTP_X_CORRELATION_ID'] ?? null,$sesion);
    }

    private static function factura_ampliada(PDO $link, int $grupo, int $usuario, string $metodo,
        ?int $id, string $recurso, ?int $parte, array $datos, \Closure $sesion): array
    {
        if ($metodo !== 'GET' && in_array($recurso, ['', 'partidas', 'relaciones', 'duplicar'], true)) {
            if ($metodo === 'DELETE' && $recurso === '') {
                if (($_SERVER['HTTP_X_CONFIRMAR_DESCARTE'] ?? '') !== '1') {
                    throw new _cliente_error_api('Confirma el descarte del borrador.',428,'CONFIRMACION_REQUERIDA');
                }
                $datos = ['confirmar'=>true];
            }
            return self::escribe_emision($link,$grupo,$usuario,$metodo,$recurso,$id,$parte,$datos,$sesion);
        }
        $servicio = new _cfdi_operaciones_api($link,$grupo,$usuario,_tipo_cfdi_api::Factura);
        if ($recurso === 'timbrados') {
            return (new _emision_timbrado_api($link,$grupo,$usuario))->confirma($id,$datos,
                $_SERVER['HTTP_IF_MATCH'] ?? null,$_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? null,$sesion);
        }
        if ($recurso === 'cancelaciones') {
            return (new _cancelacion_factura_api($link,new _pac_cancelacion_factura_api($link,_tipo_cfdi_api::Factura)))
                ->solicita_confirmada($id,$datos,$usuario,$grupo,$_SERVER['HTTP_IF_MATCH'] ?? null,
                    $_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? null,$sesion,$_SERVER['HTTP_X_CORRELATION_ID'] ?? null);
        }
        return match ($recurso) {
            'partidas' => $servicio->partidas($id,$metodo,$parte,$datos),
            'relaciones' => $servicio->relaciones($id,$metodo,$parte,$datos),
            'correos' => $metodo === 'GET' ? $servicio->destinatarios_correo($id)
                : $servicio->envio_correo($id,self::$recursoDelegado !== null ? $sesion : null),
            'xml','pdf' => $servicio->descarga($id,$recurso),
            default => self::factura_ampliada_lectura($link,$grupo,$usuario,$id,$datos,$servicio),
        };
    }

    private static function factura_ampliada_lectura(PDO $link,int $grupo,int $usuario,?int $id,array $datos,
        _cfdi_operaciones_api $servicio): array
    {
        if ($id === null) {
            return $servicio->documento('GET',null,$datos,true);
        }
        if (!(new _permiso_accion_api($link))->permite($grupo,'fc_factura','lista')) {
            throw new _cliente_error_api('Sin permiso para consultar la factura.',403,'SIN_PERMISO');
        }
        $resumen = new _emision_resumen_api($link,$grupo,$usuario);
        $version = $resumen->version($id);
        [$estado,$respuesta] = $servicio->documento('GET',$id,$datos);
        if (!hash_equals($version,$resumen->version($id))) {
            throw new _cliente_error_api('La factura cambió durante la consulta.',409,'DOCUMENTO_EN_PROCESO');
        }
        return [$estado,$respuesta + ['version'=>$version]];
    }

    private static function error_clientes(int $estado): string
    {
        return match ($estado) {
            400 => 'SOLICITUD_INVALIDA', 401 => 'SESION_INVALIDA', 403 => 'SIN_PERMISO',
            404 => 'REGISTRO_NO_ENCONTRADO', 405 => 'METODO_NO_PERMITIDO', 409 => 'CONFLICTO',
            412 => 'VERSION_DESACTUALIZADA', 413 => 'ARCHIVO_DEMASIADO_GRANDE', 415 => 'TIPO_NO_SOPORTADO',
            422 => 'DATOS_INVALIDOS', 429 => 'LIMITE_EXCEDIDO', 503 => 'SERVICIO_NO_DISPONIBLE',
            default => 'ERROR_INTERNO',
        };
    }

    private static function descarta_salida_clientes(int $nivel): void
    {
        while (ob_get_level() > $nivel && @ob_end_clean()) {
            // Retira también los buffers que abrió un modelo heredado.
        }
    }

    private static function id_en_ruta(string $valor): ?int
    {
        if ($valor === '') return null;
        if (!preg_match('/\A[1-9][0-9]*\z/', $valor)) {
            throw new DomainException('Identificador inválido',400);
        }
        $id = filter_var($valor,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if ($id === false) throw new DomainException('Identificador inválido',400);
        return $id;
    }

    private static function metodos_recurso(string $subrecurso, ?int $id, ?int $sub_id, ?_tipo_cfdi_api $tipo = null): array
    {
        return match ($subrecurso) {
            'timbrados' => ['GET','POST'],
            'cancelaciones', 'duplicar' => ['POST'],
            'correos' => $tipo === _tipo_cfdi_api::Factura ? ['GET', 'POST'] : ['POST'],
            'xml', 'pdf' => ['GET'],
            'relaciones' => $sub_id === null ? ['GET','POST'] : ['DELETE'],
            'partidas', 'pagos' => $sub_id === null ? ['GET','POST'] : ['GET','PATCH','PUT','DELETE'],
            default => $id === null ? ['GET','POST'] : ['GET','PATCH','PUT','DELETE'],
        };
    }

    private static function cancelaciones(string $metodo, string $referencia, _tipo_cfdi_api $tipo): never
    {
        $error = ['exito' => false];
        if (!self::es_https()) {
            self::envia_json(403, $error + ['mensaje' => 'Se requiere HTTPS']);
        }
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== $metodo) {
            header('Allow: ' . $metodo);
            self::envia_json(405, $error + ['mensaje' => 'Método no permitido']);
        }
        if (array_key_exists('session_id', $_GET) || !preg_match('/\A(?i:Bearer) (' . self::TOKEN_REST . ')\z/',
            $_SERVER['HTTP_AUTHORIZATION'] ?? '', $partes)) {
            self::envia_json(401, $error + ['mensaje' => self::SESION_INVALIDA]);
        }

        ini_set('display_errors', '0');
        $sesion_previa = $_SESSION ?? [];
        ob_start();
        try {
            $link = self::conexion();
            $sesion = self::sesion_bearer($link, $partes[1]);
            if ($sesion === null) {
                self::envia_json(401, $error + ['mensaje' => self::SESION_INVALIDA]);
            }
            $usuario_id = (int)$sesion['adm_usuario_id'];
            $grupo_id = (int)$sesion['adm_grupo_id'];
            $_SESSION = self::contexto_api($sesion);
            $servicio = new _cancelacion_factura_api($link, new _pac_cancelacion_factura_api($link, $tipo), $tipo);
            if ($metodo === 'POST') {
                $id = filter_var($referencia, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($id === false) {
                    throw new DomainException('Identificador de factura inválido', 400);
                }
                [$estado, $respuesta] = $servicio->solicita($id, self::datos_json(), $usuario_id, $grupo_id);
            } else {
                $revalida = self::$recursoDelegado === null ? null
                    : self::revalida_sesion($link,$partes[1],$grupo_id,$usuario_id);
                [$estado, $respuesta] = $servicio->consulta($referencia,$grupo_id,
                    $tipo === _tipo_cfdi_api::Factura && (self::contrato_emision() || $revalida !== null),$revalida);
            }
        } catch (DomainException $rechazo) {
            $estado = $rechazo->getCode();
            $respuesta = $error + ['mensaje' => $rechazo->getMessage()];
        } catch (Throwable) {
            error_log('Facturación: error interno en la API de cancelaciones');
            $estado = 503;
            $respuesta = $error + ['mensaje' => 'Servicio de cancelaciones no disponible'];
        } finally {
            ob_end_clean();
            $_SESSION = $sesion_previa;
        }
        if ($estado === 202) {
            header('Location: /api/v1/cancelaciones/' . $respuesta['operacion_id']);
        }
        self::envia_json($estado, $respuesta);
    }

    private static function datos_json(bool $aceptaVacio = false): array
    {
        $tipo = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '', 2)[0]));
        if ($tipo !== 'application/json') {
            throw new DomainException('El contenido debe ser application/json', 415);
        }
        $cuerpo = file_get_contents('php://input', false, null, 0, self::MAX_BYTES + 1);
        if ($cuerpo === false || strlen($cuerpo) > self::MAX_BYTES) {
            throw new DomainException('Solicitud demasiado grande', 413);
        }
        $datos = json_decode($cuerpo, true, 8);
        if ($aceptaVacio && $datos === [] && str_starts_with(ltrim($cuerpo),'{')) {
            return [];
        }
        if (!is_array($datos) || array_is_list($datos)) {
            throw new DomainException('Indique los datos en un objeto JSON', 400);
        }
        return $datos;
    }

    private static function sesion_bearer(PDO $link, string $token): ?array
    {
        if (str_starts_with($token,'dlg-')) {
            if (self::$recursoDelegado === null) {
                return null;
            }
            $servicio = new _telegram_sesion_api($link);
            try {
                $sesion = $servicio->resuelve($token);
            } catch (\PDOException $error) {
                if ((int)($error->errorInfo[1] ?? 0) === 1146) {
                    return null;
                }
                throw $error;
            }
            if ($sesion !== null && self::$referenciaDelegada === null) {
                self::$referenciaDelegada = $servicio->audita($sesion,$_SERVER['REQUEST_METHOD'],self::$recursoDelegado);
                self::$auditoriaDelegada = $servicio;
                $_SERVER['HTTP_X_CORRELATION_ID'] = self::$referenciaDelegada;
                header('X-Audit-Id: ' . self::$referenciaDelegada);
            }
            return $sesion;
        }
        $consulta = $link->prepare("SELECT u.id AS adm_usuario_id, u.adm_grupo_id
            FROM adm_session s
            JOIN adm_usuario u ON u.id = s.adm_usuario_id AND u.status = 'activo'
            JOIN adm_grupo g ON g.id = u.adm_grupo_id AND g.status = 'activo'
            WHERE s.name = :session_id AND s.status = 'activo'
              AND s.fecha_alta >= CURRENT_TIMESTAMP - INTERVAL 8 HOUR
            LIMIT 1");
        $consulta->execute(['session_id' => $token]);
        $sesion = $consulta->fetch(PDO::FETCH_ASSOC);
        return $sesion === false ? null : $sesion;
    }

    private static function loguea(): never
    {
        if (!self::es_https()) {
            self::responde(403, 'La autenticación requiere HTTPS');
        }
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            header('Allow: POST');
            self::responde(405, 'Método no permitido');
        }
        $tipo = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '', 2)[0]));
        if ($tipo !== 'application/json') {
            self::responde(415, 'El contenido debe ser application/json');
        }

        $cuerpo = file_get_contents('php://input', false, null, 0, self::MAX_BYTES + 1);
        if ($cuerpo === false || strlen($cuerpo) > self::MAX_BYTES) {
            self::responde(413, 'Solicitud demasiado grande');
        }
        $datos = json_decode($cuerpo, true, 8);
        $usuario = $datos['user'] ?? null;
        $password = $datos['password'] ?? null;
        if (!is_string($usuario) || trim($usuario) === '' || strlen($usuario) > 255 ||
            !is_string($password) || $password === '' || strlen($password) > 1024) {
            self::responde(400, 'Se requieren user y password en JSON');
        }

        ini_set('display_errors', '0');
        ob_start();
        try {
            $config = new generales();
            if (!$config->aplica_seguridad) {
                throw new RuntimeException('La integración requiere permisos del administrador');
            }
            $link = self::conexion();
            $consulta = $link->prepare("SELECT u.id, u.password
                FROM adm_usuario u
                JOIN adm_grupo g ON g.id = u.adm_grupo_id AND g.status = 'activo'
                WHERE u.user = :usuario AND u.status = 'activo'
                LIMIT 2");
            $consulta->execute(['usuario' => $usuario]);
            $usuarios = $consulta->fetchAll(PDO::FETCH_ASSOC);
            if (count($usuarios) !== 1 || !self::password_valido(
                $password, (string)$usuarios[0]['password'], $config->encripta_md5
            )) {
                $session_id = null;
            } else {
                $session_id = self::crea_sesion($link, (int)$usuarios[0]['id']);
            }
        } catch (Throwable) {
            ob_end_clean();
            self::falla_servicio();
        }
        ob_end_clean();

        if ($session_id === null) {
            self::responde(401, 'Credenciales incorrectas');
        }
        self::responde(200, session_id: $session_id);
    }

    private static function password_valido(string $password, string $registrado, bool $solo_md5): bool
    {
        if ($registrado === '') {
            return false;
        }
        if (password_get_info($registrado)['algo'] !== null) {
            return password_verify($password, $registrado);
        }

        // Reconoce credenciales MD5 previas a la migración sin cambiarlas por esta vía.
        if (preg_match('/\A[a-f0-9]{32}\z/i', $registrado) === 1) {
            return hash_equals(strtolower($registrado), md5($password));
        }

        return !$solo_md5 && !str_starts_with($registrado, '$') && hash_equals($registrado, $password);
    }

    private static function crea_sesion(PDO $link, int $usuario_id): string
    {
        $session_id = 'api-' . bin2hex(random_bytes(32));
        $anterior = $_SESSION ?? [];
        $_SESSION['usuario_id'] = $usuario_id;
        try {
            $sesion = new adm_session($link);
            $sesion->registro = [
                'name' => $session_id,
                'adm_usuario_id' => $usuario_id,
                'numero_empresa' => 1,
                'fecha' => date('Y-m-d'),
                'fecha_ultima_ejecucion' => time(),
                'ip_publica' => filter_var($_SERVER['REMOTE_ADDR'] ?? '', FILTER_VALIDATE_IP) ?: '',
                'status' => 'activo',
            ];
            $sesion->alta_bd();
            if (errores::$error) {
                throw new RuntimeException('No se pudo registrar la sesión');
            }
            return $session_id;
        } finally {
            $_SESSION = $anterior;
        }
    }

    private static function conexion(): PDO
    {
        $config = new database();
        return new PDO(
            "mysql:host={$config->db_host};dbname={$config->db_name};charset=utf8mb4",
            $config->db_user,
            $config->db_password,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
        );
    }

    private static function es_https(): bool
    {
        return in_array($_SERVER['HTTPS'] ?? '', ['on', '1'], true);
    }

    private static function falla_servicio(): never
    {
        error_log('Facturación: error interno del servicio de sesión HTTP');
        self::responde(503, 'Servicio de autenticación no disponible');
    }

    private static function responde(int $estado, string $mensaje = '', string $session_id = ''): never
    {
        self::envia_json($estado, $estado === 200 ? ['error' => false, 'session_id' => $session_id]
            : ['error' => true, 'mensaje' => $mensaje]);
    }

    private static function envia_json(int $estado, array $respuesta): never
    {
        self::cierra_delegacion($estado);
        http_response_code($estado);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        if ($estado === 401) {
            header('WWW-Authenticate: Bearer');
        }
        echo json_encode($respuesta, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        exit;
    }
}
