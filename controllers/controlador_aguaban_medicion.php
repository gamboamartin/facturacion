<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\controllers;

use base\controller\controler;
use gamboamartin\administrador\models\adm_menu;
use gamboamartin\administrador\models\adm_seccion;
use gamboamartin\facturacion\models\_aguaban_configuracion_medicion;
use gamboamartin\facturacion\models\_aguaban_medicion;
use gamboamartin\facturacion\models\_aguaban_ocr;
use gamboamartin\facturacion\models\_aguaban_reporte_xlsx;
use gamboamartin\facturacion\models\_aguaban_medicion_acceso;
use gamboamartin\facturacion\models\_aguaban_ruta_acceso;
use PDO;
use RuntimeException;
use stdClass;
use Throwable;

final class controlador_aguaban_medicion extends controler
{
    public array $medicion = [];
    public array $menu_permitido = [];
    public int $adm_menu_id = -1;
    public string $menu_header = '';
    private _aguaban_medicion $servicio;

    public function __construct(PDO $link, stdClass $paths_conf = new stdClass())
    {
        $usuario = _aguaban_ruta_acceso::usuario_sesion();
        $this->servicio = new _aguaban_medicion($link, $usuario);
        try {
            $accion = $_GET['accion'] ?? '';
            (new _aguaban_medicion_acceso($link, $usuario))->exigir(is_string($accion) ? $accion : '');
        } catch (Throwable) {
            http_response_code(403);
            exit('No tienes permiso para acceder a esta operación de Medición.');
        }
        parent::__construct($link);
        $this->paths_conf = $paths_conf;
        $this->seccion = $this->tabla = _aguaban_medicion_acceso::SECCION;
        $this->registro_id = filter_var($_GET['registro_id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
        $this->accion_titulo = $this->seccion_titulo = $this->titulo_lista = 'Operación de medición';
        $this->navegacion();
        $_SESSION['aguaban_medicion_csrf'] ??= bin2hex(random_bytes(32));
        $this->medicion = [
            'csrf' => $_SESSION['aguaban_medicion_csrf'],
            'permiso' => $this->servicio->permisos(),
            'errores' => [],
            'ok' => $_SESSION['aguaban_medicion_ok'] ?? '',
        ];
        unset($_SESSION['aguaban_medicion_ok']);
    }

    private function navegacion(): void
    {
        $secciones = new adm_seccion($this->link);
        $seccion = $secciones->seccion_by_descripcion(_aguaban_medicion_acceso::SECCION);
        $this->adm_menu_id = (int)($seccion->adm_menu_id ?? 0);
        $menus = new adm_menu($this->link);
        $this->menu_permitido = (array)$menus->menus_visibles_permitidos_full();
        $this->secciones_permitidas = $secciones->secciones_permitidas(adm_menu_id: $this->adm_menu_id);
        foreach ($this->menu_permitido as $menu) {
            $url = $this->url('adm_session', 'inicio', ['adm_menu_id' => (int)$menu['adm_menu_id']]);
            $etiqueta = htmlspecialchars((string)$menu['adm_menu_titulo'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $this->menu_header .= '<li><a href="'.htmlspecialchars($url, ENT_QUOTES, 'UTF-8').'">'.$etiqueta.'</a></li>';
        }
    }

    public function url_medicion(string $accion, ?int $id = null, array $extra = []): string
    {
        return $this->url(_aguaban_medicion_acceso::SECCION, $accion,
            ($id === null ? [] : ['registro_id' => $id]) + $extra);
    }

    private function url(string $seccion, string $accion, array $extra = []): string
    {
        $sesion = $this->session_id ?? ($_GET['session_id'] ?? '');
        $datos = ['seccion' => $seccion, 'accion' => $accion];
        if (is_string($sesion) && $sesion !== '') {
            $datos['session_id'] = $sesion;
        }
        return 'index.php?'.http_build_query($datos + $extra + ['adm_menu_id' => $this->adm_menu_id], '', '&', PHP_QUERY_RFC3986);
    }

    public function lista(bool $header = true, bool $ws = false): array
    {
        return $this->leer(function (): void {
            $entrada = array_intersect_key($_GET, ['q' => true, 'offset' => true]);
            $this->medicion['puntos'] = $this->servicio->consulta('puntos', 0, $entrada);
            $this->medicion['q'] = (string)($entrada['q'] ?? '');
            $this->medicion['offset'] = _aguaban_medicion::offset($entrada);
        });
    }

    public function consulta(bool $header = true, bool $ws = false): array
    {
        return $this->leer(fn() => $this->cargar_punto());
    }

    public function reporte(bool $header = true, bool $ws = false): array
    {
        return $this->leer(function (): void {
            $filtros = $this->filtros_reporte();
            $this->medicion += $filtros + ['fecha_hoy' => _aguaban_medicion::hoy()->format('Y-m-d')];
            if (($_GET['xlsx'] ?? null) === '1') {
                $this->descargar_reporte($filtros);
                exit;
            }
            $this->medicion['hoja'] = $this->servicio->hoja_reporte($filtros);
        });
    }

    private function filtros_reporte(): array
    {
        $hoy = _aguaban_medicion::hoy();
        $formato = $_GET['formato'] ?? match ($_GET['modo'] ?? null) {
            'diario' => 'semanal',
            'mensual' => 'mensual',
            default => 'diario',
        };
        if (!in_array($formato, ['diario', 'semanal', 'mensual'], true)) {
            throw new \InvalidArgumentException('Selecciona un formato de reporte válido.');
        }
        $inicio = match ($formato) {
            'semanal' => $hoy->modify('monday this week'),
            'mensual' => $hoy->modify('first day of this month'),
            default => $hoy,
        };
        $desde = _aguaban_medicion::fecha($_GET['desde'] ?? $inicio->format('Y-m-d'));
        $hasta = _aguaban_medicion::fecha($_GET['hasta'] ?? ($formato === 'diario' ? $desde : $hoy->format('Y-m-d')));
        $q = _aguaban_medicion::texto($_GET['q'] ?? '', 100);
        return ['formato' => $formato, 'desde' => $desde, 'hasta' => $hasta, 'q' => $q,
            'offset' => _aguaban_medicion::offset($_GET)];
    }

    private function descargar_reporte(array $filtros): void
    {
        $hoja = $this->servicio->hoja_reporte_completa($filtros);
        $ruta = tempnam(sys_get_temp_dir(), 'aguaban-xlsx-');
        if ($ruta === false) {
            throw new RuntimeException('No se pudo preparar el archivo Excel.', 503);
        }
        try {
            _aguaban_reporte_xlsx::guardar($hoja, $ruta);
            if (headers_sent()) {
                throw new RuntimeException('No se pudo descargar el archivo Excel.', 503);
            }
            $archivo = fopen($ruta, 'rb');
            if ($archivo === false) {
                throw new RuntimeException('No se pudo descargar el archivo Excel.', 503);
            }
            try {
                $nombre = 'aguaban-'.$hoja['formato'].'-'.$hoja['desde'].'-'.$hoja['hasta'].'.xlsx';
                header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
                header('Content-Disposition: attachment; filename="'.$nombre.'"');
                header('Content-Length: '.filesize($ruta));
                header('Cache-Control: private, no-store');
                header('X-Content-Type-Options: nosniff');
                fpassthru($archivo);
            } finally {
                fclose($archivo);
            }
        } finally {
            unlink($ruta);
        }
    }

    private function leer(callable $accion): array
    {
        try {
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
                throw new RuntimeException('Esta pantalla acepta consultas por GET.', 405);
            }
            $accion();
            return ['ok' => true, 'registro' => array_diff_key($this->medicion, ['csrf' => true])];
        } catch (Throwable $error) {
            return $this->mostrar_error($error);
        }
    }

    private function cargar_punto(): void
    {
        $puntoId = _aguaban_medicion::id($this->registro_id, 'El punto');
        $this->medicion['punto'] = $this->servicio->consulta('punto', $puntoId);
        $filtros = $this->filtros();
        $pagina = $_GET['lecturas_offset'] ?? 0;
        $paginaCierres = $_GET['cierres_offset'] ?? 0;
        $this->medicion += $filtros + [
            'lecturas' => $this->servicio->consulta('lecturas', $puntoId, ['offset' => $pagina] + $filtros),
            'cierres' => $this->servicio->consulta('cierres', $puntoId, ['offset' => $paginaCierres]),
            'lecturas_offset' => _aguaban_medicion::offset(['offset' => $pagina]),
            'cierres_offset' => _aguaban_medicion::offset(['offset' => $paginaCierres]),
            'fecha_local' => _aguaban_medicion::hoy()->format('Y-m-d\TH:i'),
            'uuid_captura' => \gamboamartin\facturacion\models\_aguaban_captura::generar_uuid(),
            'max_evidencia_bytes' => _aguaban_medicion_http::limite_evidencia(),
            'url_prefacturas' => $this->url('fc_prefactura', 'lista'),
            'url_configuracion_punto' => (new _aguaban_configuracion_medicion($this->link))
                ->enlace('aguaban_punto_medicion', 'modifica', $puntoId),
            'ocr' => _aguaban_ocr::opciones(),
        ];
        $this->preseleccionar_fecha_captura($filtros);
        $this->cargar_concentrado($puntoId, $filtros);
        $this->cargar_evidencias();
        $this->cargar_envio();
    }

    private function preseleccionar_fecha_captura(array $filtros): void
    {
        if (!isset($_GET['fecha_captura']) || isset($this->medicion['entrada'])) {
            return;
        }
        $fecha = _aguaban_medicion::fecha($_GET['fecha_captura']);
        if ($fecha >= $filtros['desde'] && $fecha <= $filtros['hasta']) {
            $this->medicion['entrada'] = ['fecha_programada' => $fecha, 'fecha_lectura_campo' => ''];
            $turno = $_GET['turno_captura'] ?? null;
            if (in_array($turno, ['manana', 'tarde'], true)) {
                $this->medicion['entrada']['turno'] = $turno;
            }
        }
    }

    private function cargar_concentrado(int $puntoId, array $filtros): void
    {
        if ($this->medicion['punto']['tipo_punto'] === 'cisterna') {
            $this->medicion['concentrado'] = ['registros' => [], 'no_aplica' => true];
            return;
        }
        try {
            $this->medicion['concentrado'] = $this->servicio->consulta('concentrado', $puntoId, $filtros);
        } catch (Throwable $error) {
            $this->mostrar_error($error);
        }
    }

    private function filtros(): array
    {
        $hoy = _aguaban_medicion::hoy();
        return [
            'desde' => _aguaban_medicion::fecha($_GET['desde'] ?? $hoy->format('Y-m-d')),
            'hasta' => _aguaban_medicion::fecha($_GET['hasta'] ?? $hoy->format('Y-m-d')),
            'modo' => _aguaban_medicion::texto($_GET['modo'] ?? 'diurno', 12),
        ];
    }

    private function cargar_evidencias(): void
    {
        $valor = $_GET['lectura_id'] ?? $_POST['lectura_id'] ?? null;
        $lectura = $valor === null ? 0 : _aguaban_medicion::id($valor);
        $this->medicion['seleccion_lectura'] = $lectura;
        if ($lectura > 0) {
            $this->medicion['lectura_seleccionada'] = $this->servicio->lectura_del_punto($lectura, $this->registro_id);
            $this->medicion['evidencias'] = $this->servicio->consulta('evidencias', $lectura)['registros'];
        }
    }

    private function cargar_envio(): void
    {
        $valor = $_GET['cierre_id'] ?? $_POST['cierre_id'] ?? null;
        if ($valor === null) {
            return;
        }
        $id = _aguaban_medicion::id($valor);
        foreach ($this->medicion['cierres']['registros'] as &$cierre) {
            if ((int)$cierre['id'] === $id) {
                $this->opciones_cierre($cierre);
                break;
            }
        }
    }

    private function opciones_cierre(array &$cierre): void
    {
        if (empty($cierre['prefactura_id']) && $this->medicion['permiso']['preparar_prefactura']) {
            $this->medicion['borradores'] = $this->servicio->consulta('borradores', $this->registro_id)['registros'];
        } elseif (!empty($cierre['prefactura_id']) && $this->medicion['permiso']['enviar_prefactura']) {
            $cierre['envio'] = $this->servicio->consulta('opciones_envio', (int)$cierre['id']);
            $cierre['envio']['url_prefactura'] = $this->url('fc_prefactura', 'consulta',
                ['registro_id' => (int)$cierre['prefactura_id']]);
        }
    }

    public function registrar_lectura(bool $header = true, bool $ws = false): array
    {
        if (($_GET['ocr'] ?? null) === '1') {
            $this->leer_foto();
        }
        return $this->post(__FUNCTION__);
    }

    private function leer_foto(): never
    {
        try {
            $archivo = _aguaban_medicion_http::archivo_recibido();
            $this->exigir_formulario();
            _aguaban_medicion_http::formulario_foto(['csrf', 'medidor_id']);
            $punto = _aguaban_medicion::id($this->registro_id, 'El punto');
            // La inferencia no escribe la sesión. Se libera antes de esperar al motor.
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            $resultado = $this->servicio->reconocer_foto($punto, $_POST['medidor_id'] ?? null, $archivo);
            $estado = 200;
            $respuesta = ['exito' => true] + $resultado;
        } catch (Throwable $error) {
            [$estado, $mensaje] = _aguaban_medicion::error($error);
            $respuesta = ['exito' => false, 'mensaje' => $mensaje];
        }
        http_response_code($estado);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($respuesta, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        exit;
    }
    public function adjuntar_evidencia(bool $header = true, bool $ws = false): array { return $this->post(__FUNCTION__, 'lectura_id'); }
    public function revisar_lectura(bool $header = true, bool $ws = false): array { return $this->post(__FUNCTION__, 'lectura_id'); }
    public function configurar_medicion(bool $header = true, bool $ws = false): array { return $this->post(__FUNCTION__); }
    public function resolver_intervalo(bool $header = true, bool $ws = false): array { return $this->post(__FUNCTION__); }
    public function registrar_sustitucion(bool $header = true, bool $ws = false): array { return $this->post(__FUNCTION__); }
    public function cerrar_periodo(bool $header = true, bool $ws = false): array { return $this->post(__FUNCTION__); }
    public function preparar_prefactura(bool $header = true, bool $ws = false): array { return $this->post(__FUNCTION__, 'cierre_id'); }
    public function enviar_prefactura(bool $header = true, bool $ws = false): array { return $this->post(__FUNCTION__, 'cierre_id'); }

    private function post(string $accion, ?string $campoId = null): array
    {
        try {
            $archivo = $this->archivo_de_operacion($accion);
            $this->exigir_formulario();
            $id = _aguaban_medicion::id($campoId === null ? $this->registro_id : ($_POST[$campoId] ?? null));
            if ($campoId === 'lectura_id') {
                $this->servicio->lectura_del_punto($id, $this->registro_id);
            }
            if ($campoId === 'cierre_id') {
                $this->servicio->exigir_cierre_del_punto($id, $this->registro_id);
            }
            $datos = $this->datos_post($campoId);
            $resultado = $this->servicio->escribir($accion, $id, $datos, $archivo);
            $this->redirige($accion, $campoId, $id, $resultado);
        } catch (Throwable $error) {
            $this->medicion['entrada'] = array_intersect_key($_POST, array_flip([
                'uuid', 'medidor_id', 'fecha_programada', 'fecha_lectura_campo', 'turno', 'lectura_actual', 'observaciones',
            ]));
            $respuesta = $this->mostrar_error($error);
            try {
                $this->cargar_punto();
            } catch (Throwable) {
                // Mantener el mensaje original si el punto ya no resulta consultable.
            }
            return $respuesta;
        }
    }

    private function archivo_de_operacion(string $accion): ?array
    {
        if ($accion === 'adjuntar_evidencia') {
            return _aguaban_medicion_http::archivo_recibido();
        }
        if ($accion === 'registrar_lectura') {
            $foto = _aguaban_medicion_http::archivo_recibido('foto_lectura');
            return $foto === [] || ($foto['error'] ?? null) === UPLOAD_ERR_NO_FILE ? null : $foto;
        }
        return null;
    }

    private function exigir_formulario(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            throw new RuntimeException('Esta operación requiere enviar el formulario por POST.', 405);
        }
        if (!is_string($_POST['csrf'] ?? null) || !hash_equals($this->medicion['csrf'], $_POST['csrf'])) {
            throw new RuntimeException('La sesión del formulario venció. Vuelve a abrir el punto.', 403);
        }
    }

    private function datos_post(?string $campoId): array
    {
        $datos = $_POST;
        unset($datos['csrf']);
        if ($campoId !== null) {
            unset($datos[$campoId]);
        }
        if (isset($datos['accion_revision'])) {
            $datos['accion'] = $datos['accion_revision'];
            unset($datos['accion_revision']);
        }
        return array_filter($datos, static fn(mixed $valor): bool => $valor !== '');
    }

    private function redirige(string $accion, ?string $campoId, int $id, array $resultado): never
    {
        $_SESSION['aguaban_medicion_ok'] = match ($accion) {
            'registrar_lectura' => 'La lectura está guardada.',
            'adjuntar_evidencia' => 'La evidencia está vinculada a la lectura.',
            'cerrar_periodo' => 'El periodo quedó conciliado y cerrado.',
            'preparar_prefactura' => 'El cierre quedó asociado a la prefactura.',
            'enviar_prefactura' => 'La prefactura se envió a revisión.',
            default => 'La operación se guardó.',
        };
        $filtros = array_intersect_key($_GET, array_flip(['desde', 'hasta', 'modo']));
        $detalle = match ($campoId) {
            'lectura_id', 'cierre_id' => [$campoId => $id],
            default => match ($accion) {
                'registrar_lectura' => ['lectura_id' => (int)$resultado['id']],
                'cerrar_periodo' => ['cierre_id' => (int)$resultado['id']],
                default => [],
            },
        };
        $ancla = match (true) {
            isset($detalle['lectura_id']) => '#am-evidencias',
            isset($detalle['cierre_id']) => '#am-prefactura',
            default => '#am-consumo',
        };
        header('Location: '.$this->url_medicion('consulta', $this->registro_id, $filtros + $detalle).$ancla, true, 303);
        exit;
    }

    public function descargar_evidencia(bool $header = true, bool $ws = false): array
    {
        return $this->leer(function (): void {
            $lectura = _aguaban_medicion::id($_GET['lectura_id'] ?? null);
            $this->servicio->lectura_del_punto($lectura, $this->registro_id);
            _aguaban_medicion_http::archivo($this->servicio->descargar(
                $lectura,
                _aguaban_medicion::id($_GET['evidencia_id'] ?? null)
            ), ($_GET['ver'] ?? '') === '1');
        });
    }

    private function mostrar_error(Throwable $error): array
    {
        [$estado, $mensaje] = _aguaban_medicion::error($error);
        http_response_code($estado);
        $this->medicion['errores'][] = $mensaje;
        return ['ok' => false, 'mensaje' => $mensaje];
    }

}
