<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\controllers;

use base\controller\controler;
use Dompdf\Dompdf;
use Dompdf\Options;
use gamboamartin\administrador\models\adm_menu;
use gamboamartin\administrador\models\adm_seccion;
use gamboamartin\errores\errores;
use gamboamartin\facturacion\models\_prefactura_acceso;
use gamboamartin\facturacion\models\fc_prefactura;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use stdClass;
use Throwable;

/** Flujo comercial opcional. No hereda métodos de emisión, cancelación ni timbrado. */
final class controlador_fc_prefactura extends controler
{
    public array $prefactura_config = [];
    public array $menu_permitido = [];
    public int $adm_menu_id = -1;
    public string $menu_header = '';
    private fc_prefactura $prefacturas;

    public function __construct(PDO $link, stdClass $paths_conf = new stdClass())
    {
        $accion = is_string($_GET['accion'] ?? null) ? $_GET['accion'] : '';
        $usuario = _prefactura_acceso::usuario_sesion();
        try {
            (new _prefactura_acceso($link, $usuario))->exigir($accion);
        } catch (Throwable) {
            http_response_code(403);
            header('Content-Type: text/plain; charset=utf-8');
            exit('No tienes permiso para acceder a prefacturas.');
        }
        $this->prefacturas = new fc_prefactura($link, $usuario);
        parent::__construct($link);
        $this->paths_conf = $paths_conf;
        $this->tabla = 'fc_prefactura';
        $this->seccion = 'fc_prefactura';
        $this->accion = $accion;
        $this->registro_id = $this->id_seguro();
        $this->accion_titulo = 'Prefacturas';
        $this->seccion_titulo = 'Prefacturas';
        $this->titulo_lista = 'Prefacturas';
        $this->prefactura_config = $this->configuracion();
        $this->navegacion();
    }

    public function url_prefactura(string $accion, ?int $id = null, array $extra = []): string
    {
        if (!in_array($accion, _prefactura_acceso::ACCIONES, true) || ($id !== null && $id <= 0)) {
            throw new InvalidArgumentException('La dirección de prefacturas no es válida.');
        }
        $query = ['seccion' => 'fc_prefactura', 'accion' => $accion];
        $sesion = isset($this->session_id) ? $this->session_id : ($_GET['session_id'] ?? '');
        if (is_string($sesion) && $sesion !== '') {
            $query['session_id'] = $sesion;
        }
        if ($this->adm_menu_id > 0) {
            $query['adm_menu_id'] = $this->adm_menu_id;
        }
        if ($id !== null) {
            $query['registro_id'] = $id;
        }
        foreach (['q', 'estado', 'desde', 'hasta', 'pagina', 'limite', 'factura_q'] as $key) {
            if (isset($extra[$key]) && is_scalar($extra[$key])) {
                $query[$key] = (string)$extra[$key];
            }
        }
        return 'index.php?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    public function url_factura_vinculada(int $id): string
    {
        if ($id <= 0) { return ''; }
        try {
            (new _prefactura_acceso($this->link, _prefactura_acceso::usuario_sesion()))->exigir_factura('modifica');
            $seccion = (new adm_seccion($this->link))->seccion_by_descripcion('fc_factura');
            if (errores::$error || !is_object($seccion) || (int)($seccion->adm_menu_id ?? 0) <= 0) { return ''; }
            return 'index.php?'.http_build_query(['seccion'=>'fc_factura','accion'=>'modifica','registro_id'=>$id,
                'session_id'=>$this->session_id,'adm_menu_id'=>(int)$seccion->adm_menu_id], '', '&', PHP_QUERY_RFC3986);
        } catch (Throwable) {
            return '';
        }
    }

    public function lista(bool $header = true, bool $ws = false): array|stdClass
    {
        return $this->leer('lista', function (): void {
            $filtros = array_intersect_key($_GET, array_flip(['q', 'estado', 'desde', 'hasta']));
            $this->prefactura_config['filtros'] = $filtros;
            $this->prefactura_config['resultado'] = $this->prefacturas->listar($filtros,
                $this->entero($_GET['pagina'] ?? '1', 'La página'),
                $this->entero($_GET['limite'] ?? '20', 'El tamaño de página'));
        });
    }

    public function alta(bool $header = true, bool $ws = false): array|stdClass
    {
        return $this->leer('alta', function (): void {
            $this->prefactura_config['catalogos'] = $this->prefacturas->catalogos();
            $this->prefactura_config['registro'] = ['estado' => 'borrador', 'revision' => 0,
                'cabecera' => ['fecha' => date('Y-m-d'), 'exportacion' => '01'],
                'partidas' => [], 'correos' => [], 'relaciones' => [], 'totales' => []];
            $this->recuperar_captura('alta');
        });
    }

    public function modifica(bool $header = true, bool $ws = false): array|stdClass
    {
        return $this->leer_registro('modifica', true);
    }

    public function consulta(bool $header = true, bool $ws = false): array|stdClass
    {
        return $this->leer_registro('consulta', true);
    }

    public function alta_bd(bool $header = true, bool $ws = false): array|stdClass
    {
        return $this->escribir('alta_bd', fn(): array => $this->prefacturas->crear($this->datos()),
            'La prefactura se guardó. Puedes revisar su contenido antes de crear la factura.', $header, $ws);
    }

    public function modifica_bd(bool $header = true, bool $ws = false): array|stdClass
    {
        return $this->escribir('modifica_bd', fn(): array => $this->prefacturas->actualizar(
            $this->id(), $this->revision(), $this->datos()), 'Los cambios de la prefactura se guardaron.', $header, $ws);
    }

    public function anular(bool $header = true, bool $ws = false): array|stdClass
    {
        return $this->escribir('anular', fn(): array => $this->prefacturas->anular($this->id(), $this->revision()),
            'La prefactura quedó anulada; se conserva para consulta.', $header, $ws);
    }

    public function crear_factura(bool $header = true, bool $ws = false): array|stdClass
    {
        return $this->escribir('crear_factura', function (): array {
            $fecha = $_POST['fecha_factura'] ?? null;
            if (!is_string($fecha)) {
                throw new InvalidArgumentException('Revisa la fecha de la nueva factura.');
            }
            return $this->prefacturas->crear_factura($this->id(), $this->revision(), $fecha);
        }, 'La factura quedó creada y vinculada. Debes revisarla y timbrarla desde Factura.', $header, $ws);
    }

    public function vincular_factura(bool $header = true, bool $ws = false): array|stdClass
    {
        return $this->escribir('vincular_factura', fn(): array => $this->prefacturas->vincular_factura(
            $this->id(), $this->revision(), $this->entero($_POST['fc_factura_id'] ?? null, 'La factura')),
            'La factura existente quedó vinculada a esta prefactura.', $header, $ws);
    }

    public function configurar_folios(bool $header = true, bool $ws = false): array|stdClass
    {
        $servicio = new \gamboamartin\facturacion\models\_prefactura_folios($this->link, _prefactura_acceso::usuario_sesion());
        try {
            $this->exigir('configurar_folios');
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
                $csrf = $_POST['csrf'] ?? null;
                if (!is_string($csrf) || !hash_equals($this->prefactura_config['csrf'], $csrf)) {
                    throw new RuntimeException('La sesión del formulario cambió. Actualiza la pantalla antes de guardar.',403);
                }
                $this->prefactura_config['folios'] = $servicio->configurar($_POST['prefijo'] ?? null,
                    $_POST['inicial'] ?? null, $_POST['revision'] ?? null);
                if ($header && !$ws) {
                    $_SESSION['fc_prefactura_exito'] = 'La numeración quedó configurada para las nuevas prefacturas.';
                    header('Location: '.$this->url_prefactura('configurar_folios'),true,303);exit;
                }
                return ['ok'=>true];
            }
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') { throw new RuntimeException('Método no permitido.',405); }
            $this->prefactura_config['folios'] = $servicio->estado();
            return ['ok'=>true];
        } catch (Throwable $error) {
            try {$this->prefactura_config['folios'] = $servicio->estado();}catch(Throwable){}
            if ($error instanceof InvalidArgumentException && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
                foreach (['prefijo','inicial'] as $campo) {
                    if (is_string($_POST[$campo] ?? null)) { $this->prefactura_config['folios'][$campo] = $_POST[$campo]; }
                }
            }
            return $this->error($error);
        }
    }

    /** Solo renderiza el documento comercial guardado. No crea XML ni archivos fiscales. */
    public function genera_pdf(bool $header = true, bool $ws = false): array|stdClass
    {
        try {
            $this->exigir('genera_pdf');
            $registro = $this->prefacturas->obtener($this->id(), 'genera_pdf');
            ob_start();
            try {
                require __DIR__.'/../views/fc_prefactura/pdf.php';
                $html = (string)ob_get_contents();
            } finally {
                ob_end_clean();
            }
            $options = new Options();
            $options->setIsRemoteEnabled(false);
            $options->setIsPhpEnabled(false);
            $options->setIsJavascriptEnabled(false);
            $options->setChroot(realpath(__DIR__.'/../views/fc_prefactura'));
            $dompdf = new Dompdf($options);
            $dompdf->loadHtml($html, 'UTF-8');
            $dompdf->setPaper('letter');
            $dompdf->render();
            $pdf = $dompdf->output();
            if ($header && !$ws) {
                header('Content-Type: application/pdf');
                header('Content-Disposition: inline; filename="prefactura-'.$this->id().'.pdf"');
                header('Cache-Control: private, no-store');
                header('X-Content-Type-Options: nosniff');
                echo $pdf;
                exit;
            }
            return ['ok' => true, 'contenido_pdf' => $pdf];
        } catch (Throwable $error) {
            $resultado = $this->error($error);
            if ($header && !$ws) {
                if (($this->prefactura_config['permisos']['consulta'] ?? false) && $this->id_seguro() > 0) {
                    $_SESSION['fc_prefactura_error'] = $resultado['mensaje'];
                    header('Location: '.$this->url_prefactura('consulta', $this->id_seguro()), true, 303);
                    exit;
                }
                header('Content-Type: text/plain; charset=utf-8');
                exit($resultado['mensaje']);
            }
            return $resultado;
        }
    }

    private function configuracion(): array
    {
        if (!is_string($_SESSION['fc_prefactura_csrf'] ?? null)
            || !preg_match('/^[a-f0-9]{64}$/D', $_SESSION['fc_prefactura_csrf'])) {
            $_SESSION['fc_prefactura_csrf'] = bin2hex(random_bytes(32));
        }
        $exito = $_SESSION['fc_prefactura_exito'] ?? '';
        $error = $_SESSION['fc_prefactura_error'] ?? '';
        unset($_SESSION['fc_prefactura_exito'], $_SESSION['fc_prefactura_error']);
        return ['csrf' => $_SESSION['fc_prefactura_csrf'], 'permisos' => $this->prefacturas->permisos(),
            'urls' => [], 'registro' => [], 'catalogos' => [], 'filtros' => [], 'factura_q' => '',
            'permisos_factura' => (new _prefactura_acceso($this->link, _prefactura_acceso::usuario_sesion()))->permisos_factura(),
            'resultado' => ['registros' => [], 'total' => 0, 'pagina' => 1, 'paginas' => 1, 'limite' => 20],
            'error' => is_string($error) ? $error : '', 'exito' => is_string($exito) ? $exito : ''];
    }

    private function navegacion(): void
    {
        $secciones = new adm_seccion($this->link);
        $seccion = $secciones->seccion_by_descripcion('fc_prefactura');
        if (errores::$error || !is_object($seccion) || (int)($seccion->adm_menu_id ?? 0) <= 0) {
            throw new RuntimeException('No se pudo identificar el menú de prefacturas.');
        }
        $this->adm_menu_id = (int)$seccion->adm_menu_id;
        $menus = (new adm_menu($this->link))->menus_visibles_permitidos_full();
        $permitidas = $secciones->secciones_permitidas(adm_menu_id: $this->adm_menu_id);
        if (errores::$error || !is_array($menus) || !is_array($permitidas)) {
            throw new RuntimeException('No se pudo cargar la navegación permitida.');
        }
        $this->menu_permitido = $menus;
        $this->secciones_permitidas = $permitidas;
        foreach ($menus as $menu) {
            $menuId = (int)($menu['adm_menu_id'] ?? 0);
            if ($menuId <= 0 || !is_string($menu['adm_menu_titulo'] ?? null)) {
                throw new RuntimeException('La navegación contiene un menú inválido.');
            }
            $url = 'index.php?'.http_build_query(['seccion' => 'adm_session', 'accion' => 'inicio',
                'session_id' => $this->session_id, 'adm_menu_id' => $menuId], '', '&', PHP_QUERY_RFC3986);
            $this->menu_header .= '<li><a href="'.htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'">'
                .htmlspecialchars($menu['adm_menu_titulo'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</a></li>';
        }
        foreach (_prefactura_acceso::ACCIONES as $accion) {
            $this->prefactura_config['urls'][$accion] = $this->url_prefactura($accion);
        }
    }

    private function leer_registro(string $accion, bool $catalogos): array
    {
        return $this->leer($accion, function () use ($accion, $catalogos): void {
            $busqueda = $_GET['factura_q'] ?? '';
            if (!is_string($busqueda) || mb_strlen($busqueda) > 150) {
                throw new InvalidArgumentException('La búsqueda de facturas debe ser texto de hasta 150 caracteres.');
            }
            $this->prefactura_config['factura_q'] = $busqueda;
            $this->prefactura_config['registro'] = $this->prefacturas->obtener($this->id(), $accion);
            if ($catalogos) {
                $this->prefactura_config['catalogos'] = $this->prefacturas->catalogos($busqueda);
            }
            if ($accion === 'modifica' && ($this->prefactura_config['registro']['estado'] ?? '') === 'borrador') {
                $this->recuperar_captura('modifica');
            } elseif ($accion === 'modifica') {
                unset($_SESSION['fc_prefactura_captura']);
            }
        });
    }

    private function leer(string $accion, callable $leer): array
    {
        try {
            $this->exigir($accion);
            $leer();
            return ['ok' => true];
        } catch (Throwable $error) {
            return $this->error($error);
        }
    }

    private function escribir(string $accion, callable $escribir, string $mensaje, bool $header, bool $ws): array
    {
        $capturaAutorizada = false;
        $capturaConservada = false;
        try {
            $this->exigir($accion);
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
                throw new RuntimeException('Esta operación requiere enviar el formulario.', 405);
            }
            $csrf = $_POST['csrf'] ?? null;
            if (!is_string($csrf) || !is_string($_SESSION['fc_prefactura_csrf'] ?? null)
                || !hash_equals($_SESSION['fc_prefactura_csrf'], $csrf)) {
                throw new RuntimeException('La sesión del formulario venció. Actualiza la pantalla.', 403);
            }
            $capturaAutorizada = true;
            $registro = $escribir();
            $this->prefactura_config['registro'] = $registro;
            $this->prefactura_config['exito'] = $mensaje;
            if ($header && !$ws) {
                $_SESSION['fc_prefactura_exito'] = $mensaje;
                $destino = ($this->prefactura_config['permisos']['consulta'] ?? false) ? 'consulta' : 'lista';
                $id = $destino === 'consulta' ? (int)($registro['id'] ?? $this->id_seguro()) : null;
                header('Location: '.$this->url_prefactura($destino, $id), true, 303);
                exit;
            }
            return ['ok' => true, 'registro' => $registro, 'mensaje' => $mensaje];
        } catch (Throwable $error) {
            if ($capturaAutorizada && in_array($accion, ['alta_bd', 'modifica_bd'], true)
                && ($this->prefactura_config['permisos'][$accion] ?? false)) {
                try {
                    $datos = $this->datos();
                    $captura = $datos + ['id' => $this->id_seguro(),
                        'revision' => $_POST['revision'] ?? 0, 'estado' => 'borrador', 'totales' => []];
                    if (strlen(json_encode($captura, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE)) <= 2*1024*1024) {
                        $this->prefactura_config['registro'] = $captura;
                        $this->prefactura_config['catalogos'] = $this->prefacturas->catalogos();
                        $capturaConservada = true;
                    }
                } catch (Throwable) {
                    $this->prefactura_config['registro'] = [];
                }
            }
            if (!in_array($accion, ['alta_bd', 'modifica_bd'], true) && $this->id_seguro() > 0) {
                try {
                    $this->prefactura_config['registro'] = $this->prefacturas->obtener($this->id_seguro(), $accion);
                    $this->prefactura_config['catalogos'] = $this->prefacturas->catalogos();
                } catch (Throwable) {
                    $this->prefactura_config['registro'] = [];
                }
            }
            $resultado = $this->error($error);
            if ($header && !$ws) {
                $destino = match ($accion) {
                    'alta_bd' => 'alta', 'modifica_bd' => 'modifica', default => 'consulta',
                };
                if ($destino !== 'alta' && $this->id_seguro() <= 0) {
                    $destino = 'lista';
                }
                if (($this->prefactura_config['permisos'][$destino] ?? false) === true) {
                    $_SESSION['fc_prefactura_error'] = $resultado['mensaje'];
                    if ($capturaAutorizada && $capturaConservada && in_array($destino, ['alta', 'modifica'], true)) {
                        $_SESSION['fc_prefactura_captura'] = ['accion' => $destino, 'id' => $this->id_seguro(),
                            'registro' => $this->prefactura_config['registro'], 'expira' => time()+600];
                    }
                    header('Location: '.$this->url_prefactura($destino, $destino === 'alta' ? null : $this->id_seguro()), true, 303);
                    exit;
                }
                header('Content-Type: text/plain; charset=utf-8');
                exit($resultado['mensaje']);
            }
            return $resultado;
        }
    }

    private function datos(): array
    {
        $esperadas = $_POST['pf_partidas_esperadas'] ?? null;
        if (($_POST['pf_form_completo'] ?? null) !== '1'
            || (!is_string($esperadas) && !is_int($esperadas))
            || !preg_match('/^(?:0|[1-9][0-9]{0,2})$/D', (string)$esperadas)
            || !is_array($_POST['partidas'] ?? []) || (int)$esperadas !== count($_POST['partidas'] ?? [])) {
            throw new InvalidArgumentException('La captura llegó incompleta. No se guardó ningún cambio. Revisa el tamaño del formulario antes de volver a enviarlo.');
        }
        $datos = [];
        foreach (['cabecera', 'partidas', 'correos', 'relaciones'] as $campo) {
            $valor = $_POST[$campo] ?? [];
            if (!is_array($valor)) {
                throw new InvalidArgumentException('Revisa la captura de '.$campo.'.');
            }
            $maximo = match ($campo) { 'partidas' => 500, 'correos' => 30, 'relaciones' => 100, default => 30 };
            if (count($valor) > $maximo) {
                throw new InvalidArgumentException('La captura de '.$campo.' excede el tamaño permitido.');
            }
            $datos[$campo] = $valor;
        }
        foreach ($datos['partidas'] as &$partida) {
            if (!is_array($partida)) {
                throw new InvalidArgumentException('Revisa los conceptos de la prefactura.');
            }
            foreach (['traslados', 'retenciones'] as $clase) {
                $marcador = '_manual_'.$clase;
                if (array_key_exists($marcador, $partida)) {
                    if ($partida[$marcador] !== '1') {
                        throw new InvalidArgumentException('Revisa la selección de impuestos.');
                    }
                    $partida[$clase] ??= [];
                    unset($partida[$marcador]);
                }
            }
        }
        unset($partida);
        return $datos;
    }

    private function recuperar_captura(string $accion): void
    {
        $captura = $_SESSION['fc_prefactura_captura'] ?? null;
        unset($_SESSION['fc_prefactura_captura']);
        if (is_array($captura) && ($captura['accion'] ?? '') === $accion
            && (int)($captura['id'] ?? -1) === $this->id_seguro()
            && (int)($captura['expira'] ?? 0) >= time() && is_array($captura['registro'] ?? null)) {
            if ($accion === 'modifica' && (int)($this->prefactura_config['registro']['revision'] ?? -1)
                !== (int)($captura['registro']['revision'] ?? -2)) {
                return;
            }
            $this->prefactura_config['registro'] = $captura['registro'];
        }
    }

    private function exigir(string $accion): void
    {
        (new _prefactura_acceso($this->link, _prefactura_acceso::usuario_sesion()))->exigir($accion);
        $this->prefactura_config['permisos'] = $this->prefacturas->permisos();
    }

    private function id(): int
    {
        return $this->entero($_GET['registro_id'] ?? null, 'El identificador de prefactura');
    }

    private function id_seguro(): int
    {
        try {
            return $this->id();
        } catch (Throwable) {
            return 0;
        }
    }

    private function revision(): int
    {
        return $this->entero($_POST['revision'] ?? null, 'La revisión de prefactura');
    }

    private function entero(mixed $valor, string $nombre): int
    {
        if ((!is_int($valor) && !is_string($valor)) || !preg_match('/^[1-9][0-9]*$/D', (string)$valor)
            || filter_var($valor, FILTER_VALIDATE_INT) === false) {
            throw new InvalidArgumentException($nombre.' debe ser un entero positivo.');
        }
        return (int)$valor;
    }

    private function error(Throwable $error): array
    {
        $conocido = ($error instanceof InvalidArgumentException || $error instanceof RuntimeException)
            && !$error instanceof \PDOException;
        $mensaje = $conocido ? $error->getMessage() : 'No se pudo completar la operación de prefactura.';
        $codigo = in_array($error->getCode(), [403,404,405,409], true) ? $error->getCode() : ($conocido ? 422 : 500);
        http_response_code($codigo);
        $this->prefactura_config['error'] = $mensaje;
        return ['ok' => false, 'mensaje' => $mensaje];
    }
}
