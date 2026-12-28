<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\controllers;

use base\controller\controler;
use gamboamartin\administrador\models\adm_menu;
use gamboamartin\administrador\models\adm_seccion;
use gamboamartin\facturacion\models\_aguaban_enlace;
use gamboamartin\facturacion\models\_aguaban_medicion;
use gamboamartin\facturacion\models\_aguaban_ruta_acceso;
use gamboamartin\facturacion\models\_prefactura_acceso;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use stdClass;
use Throwable;

/** Punto de entrada web del enlace entre cierres y prefacturas. */
final class controlador_aguaban_enlace extends controler
{
    private const SECCION = 'aguaban_enlace';
    private const FILTROS = ['q', 'desde', 'hasta', 'punto_id', 'estado', 'offset', 'limite'];
    private const ACCIONES = ['lista', 'configurar', 'guardar_regla', 'previsualizar', 'generar'];

    public array $enlace = [];
    public array $menu_permitido = [];
    public int $adm_menu_id = -1;
    public string $menu_header = '';
    private _aguaban_enlace $servicio;

    public function __construct(PDO $link, stdClass $paths_conf = new stdClass())
    {
        $usuario = _aguaban_ruta_acceso::usuario_sesion();
        $this->servicio = new _aguaban_enlace($link, $usuario);
        $accion = $_GET['accion'] ?? '';
        $permisos = $this->servicio->permisos();
        if (!is_string($accion) || !in_array($accion, self::ACCIONES, true) || !($permisos[$accion] ?? false)) {
            http_response_code(403);
            exit('No tienes permiso para esta operación del enlace.');
        }
        parent::__construct($link);
        $this->paths_conf = $paths_conf;
        $this->seccion = $this->tabla = self::SECCION;
        $this->accion = $accion;
        $this->registro_id = filter_var($_GET['registro_id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
        $this->accion_titulo = $this->seccion_titulo = $this->titulo_lista = 'Enlace de Medición y Prefacturas';
        $this->navegacion();
        $_SESSION['aguaban_enlace_csrf'] ??= bin2hex(random_bytes(32));
        $this->enlace = [
            'permisos' => $permisos,
            'csrf' => $_SESSION['aguaban_enlace_csrf'],
            'mensaje' => $_SESSION['aguaban_enlace_mensaje'] ?? '',
            'fecha' => _aguaban_medicion::hoy()->format('Y-m-d'),
        ];
        unset($_SESSION['aguaban_enlace_mensaje']);
    }

    private function navegacion(): void
    {
        $secciones = new adm_seccion($this->link);
        $seccion = $secciones->seccion_by_descripcion(self::SECCION);
        $this->adm_menu_id = (int)($seccion->adm_menu_id ?? 0);
        $this->menu_permitido = (array)(new adm_menu($this->link))->menus_visibles_permitidos_full();
        $this->secciones_permitidas = $secciones->secciones_permitidas(adm_menu_id: $this->adm_menu_id);
        foreach ($this->menu_permitido as $menu) {
            $url = $this->url('adm_session', 'inicio', (int)$menu['adm_menu_id']);
            $etiqueta = htmlspecialchars((string)$menu['adm_menu_titulo'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $this->menu_header .= '<li><a href="'.htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'">'.$etiqueta.'</a></li>';
        }
    }

    private function url(string $seccion, string $accion, int $menu, array $parametros = []): string
    {
        $datos = ['seccion' => $seccion, 'accion' => $accion, 'adm_menu_id' => $menu];
        if (($this->session_id ?? '') !== '') {
            $datos['session_id'] = $this->session_id;
        }
        return 'index.php?'.http_build_query($datos + $parametros, '', '&', PHP_QUERY_RFC3986);
    }

    public function url_enlace(string $accion, ?int $id = null, array $filtros = []): string
    {
        if (!in_array($accion, self::ACCIONES, true) || ($id !== null && $id < 1)) {
            throw new InvalidArgumentException('La dirección del enlace no es válida.');
        }
        $parametros = array_intersect_key($filtros, array_flip(self::FILTROS));
        if ($id !== null) {
            $parametros['registro_id'] = $id;
        }
        return $this->url(self::SECCION, $accion, $this->adm_menu_id, $parametros);
    }

    private function enlaces_comerciales(): void
    {
        $acceso = new _prefactura_acceso($this->link, _aguaban_ruta_acceso::usuario_sesion());
        $permisos = ['fc_prefactura' => $acceso->permisos(), 'fc_factura' => $acceso->permisos_factura()];
        foreach ($permisos as $seccion => $acciones) {
            $accion = $seccion === 'fc_factura' ? 'modifica' : 'consulta';
            if (empty($acciones[$accion])) {
                continue;
            }
            $registro = (new adm_seccion($this->link))->seccion_by_descripcion($seccion);
            if ((int)($registro->adm_menu_id ?? 0) > 0) {
                $this->enlace['documentos'][$seccion] = $this->url($seccion, $accion, (int)$registro->adm_menu_id);
            }
        }
    }

    public function lista(bool $header = true, bool $ws = false): array
    {
        return $this->ejecutar('lista', function (): void {
            $filtros = array_intersect_key($_GET, array_flip(self::FILTROS));
            $filtros = array_filter($filtros, static fn(mixed $valor): bool => $valor !== '');
            $this->enlace['filtros'] = $filtros;
            $this->enlace['resultado'] = $this->servicio->listar($filtros);
            $this->enlaces_comerciales();
        });
    }

    public function configurar(bool $header = true, bool $ws = false): array
    {
        return $this->ejecutar('configurar', fn() => $this->cargar_configuracion());
    }

    private function cargar_configuracion(): void
    {
        $this->enlace['catalogos'] = $this->servicio->catalogos();
        $this->enlace['reglas'] = $this->servicio->reglas();
    }

    public function guardar_regla(bool $header = true, bool $ws = false): array
    {
        return $this->ejecutar('guardar_regla', function () use ($header, $ws): void {
            $datos = $this->datos_post();
            $this->cargar_configuracion();
            if (isset($_GET['registro_id'])) {
                if (array_keys($datos) !== ['estado'] || !is_string($datos['estado'])) {
                    throw new InvalidArgumentException('Selecciona el estado de la regla.');
                }
                $this->servicio->cambiar_estado($this->id(), $datos['estado']);
            } else {
                $this->enlace['entrada'] = $datos;
                $this->servicio->guardar_regla($datos);
            }
            $this->confirmar('configurar', 'La configuración se guardó.', $header, $ws);
        });
    }

    public function previsualizar(bool $header = true, bool $ws = false): array
    {
        return $this->ejecutar('previsualizar', function (): void {
            $fecha = _aguaban_medicion::fecha($_GET['fecha'] ?? $this->enlace['fecha']);
            $this->enlace['fecha'] = $fecha;
            $this->enlace['vista'] = $this->servicio->previsualizar($this->id(), $fecha);
        });
    }

    public function generar(bool $header = true, bool $ws = false): array
    {
        return $this->ejecutar('generar', function () use ($header, $ws): void {
            $datos = $this->datos_post();
            if (array_diff(array_keys($datos), ['fecha', 'huella']) || !is_string($datos['huella'] ?? null)) {
                throw new InvalidArgumentException('Vuelve a revisar la propuesta antes de generar.');
            }
            $fecha = _aguaban_medicion::fecha($datos['fecha'] ?? null);
            $resultado = $this->servicio->generar($this->id(), $fecha, $datos['huella']);
            $this->enlace['generada'] = $resultado;
            $mensaje = $resultado['reutilizado'] ? 'La prefactura ya estaba vinculada.' : 'La prefactura se creó.';
            $this->confirmar('lista', $mensaje.' '.$resultado['codigo'], $header, $ws);
        });
    }

    private function id(): int
    {
        return _aguaban_medicion::id($_GET['registro_id'] ?? null, 'El identificador');
    }

    private function datos_post(): array
    {
        $csrf = $_POST['csrf'] ?? null;
        if (!is_string($csrf) || !hash_equals($_SESSION['aguaban_enlace_csrf'], $csrf)) {
            throw new RuntimeException('Actualiza la página y vuelve a enviar el formulario.', 403);
        }
        return array_diff_key($_POST, ['csrf' => true]);
    }

    private function confirmar(string $destino, string $mensaje, bool $header, bool $ws): void
    {
        $this->enlace['mensaje'] = $mensaje;
        if ($header && !$ws && ($this->enlace['permisos'][$destino] ?? false)) {
            $_SESSION['aguaban_enlace_mensaje'] = $mensaje;
            header('Location: '.$this->url_enlace($destino), true, 303);
            exit;
        }
    }

    private function ejecutar(string $accion, callable $tarea): array
    {
        try {
            if ($this->accion !== $accion || !($this->enlace['permisos'][$accion] ?? false)) {
                throw new RuntimeException('La acción solicitada no está autorizada.', 403);
            }
            $metodo = in_array($accion, ['generar', 'guardar_regla'], true) ? 'POST' : 'GET';
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== $metodo) {
                throw new RuntimeException('Usa el formulario correspondiente a esta operación.', 405);
            }
            $tarea();
            return ['ok' => true];
        } catch (Throwable $error) {
            [$estado, $mensaje] = _aguaban_medicion::error($error);
            http_response_code($estado);
            $this->enlace['error'] = $mensaje;
            return ['ok' => false, 'mensaje' => $mensaje];
        }
    }
}
