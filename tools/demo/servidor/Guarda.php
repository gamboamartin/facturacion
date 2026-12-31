<?php
declare(strict_types=1);

namespace Ivitec\Demo;

use RuntimeException;
use Throwable;

/** Restricción previa al controlador nativo, exclusiva del pool de documentación. */
final class Guarda
{
    public function __construct(private Recorrido $servicio, private array $config)
    {
    }

    public function aplicar(): void
    {
        $this->validarSolicitud();
        $this->servicio->depurar();
        $seccion = $_GET['seccion'] ?? 'adm_session';
        $accion = $_GET['accion'] ?? 'login';
        $this->exigir(!$_FILES || ($seccion === 'fc_prefactura' && $accion === 'importar_pedido'));
        if ($seccion === 'adm_session' && $accion === 'login') {
            $this->exigir($_SERVER['REQUEST_METHOD'] === 'GET' && !isset($_GET['session_id']));
            return;
        }
        if ($seccion === 'adm_session' && $accion === 'loguea') {
            $this->login();
            return;
        }
        $this->proteger($seccion, $accion);
    }

    private function validarSolicitud(): void
    {
        $ruta = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
        $this->exigir(($_SERVER['HTTP_HOST'] ?? '') === $this->config['host']
            && ($_SERVER['HTTPS'] ?? '') === 'on'
            && in_array($ruta, [$this->config['ruta'], $this->config['ruta'].'index.php'], true));
        $this->exigir(!isset($_SERVER['HTTP_AUTHORIZATION'])
            && !array_diff(array_keys($_GET), ['seccion','accion','session_id','registro_id','adm_menu_id',
                'mensaje','tipo_mensaje','error']));
        foreach ($_GET as $valor) {
            $this->exigir(is_string($valor));
        }
    }

    private function login(): void
    {
        $this->exigir($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_GET['session_id'])
            && ($_POST['user'] ?? '') === $this->config['usuario']
            && is_string($_POST['password'] ?? null)
            && !array_diff(array_keys($_POST), ['user','password','demo_escenario','demo_caso']));
        $escenario = $_POST['demo_escenario'] ?? '';
        $caso = $_POST['demo_caso'] ?? '';
        $this->exigir(is_string($escenario) && is_string($caso));
        $usuario = $this->servicio->autorizar($escenario, $caso);
        if ($this->servicio->activo()) {
            throw new RuntimeException('Ya hay una ejecución en curso.', 409);
        }
        unset($_POST['demo_escenario'], $_POST['demo_caso']);
        $cookie = bin2hex(random_bytes(32));
        setcookie(Recorrido::COOKIE, $cookie, ['path'=>$this->config['ruta'], 'secure'=>true,
            'httponly'=>true, 'samesite'=>'Strict', 'expires'=>time()+$this->config['vigencia']]);
        ob_start(static fn(): string => '');
        register_shutdown_function(function () use ($usuario, $cookie, $escenario, $caso): void {
            try {
                $nombre = $this->sesionEmitida();
                if ($nombre !== null) {
                    $this->servicio->reservar($usuario, $nombre, $cookie, $escenario, $caso);
                }
            } catch (Throwable) {
                header_remove('Location');
                http_response_code(503);
            }
        });
    }

    /** El identificador procede de la redirección del controlador de Facturación. */
    private function sesionEmitida(): ?string
    {
        foreach (headers_list() as $header) {
            if (!str_starts_with(strtolower($header), 'location:')) {
                continue;
            }
            parse_str((string)parse_url(trim(substr($header, 9)), PHP_URL_QUERY), $datos);
            if (($datos['seccion'] ?? '') === 'adm_session' && ($datos['accion'] ?? '') === 'inicio'
                && preg_match('/^[0-9]{10}$/D', $datos['session_id'] ?? '')) {
                return $datos['session_id'];
            }
        }
        return null;
    }

    private function proteger(string $seccion, string $accion): void
    {
        $nombre = $_GET['session_id'] ?? '';
        $cookie = $_COOKIE[Recorrido::COOKIE] ?? '';
        $this->exigir(preg_match('/^[0-9]{10}$/D', $nombre) === 1
            && is_string($cookie) && preg_match('/^[a-f0-9]{64}$/D', $cookie) === 1);
        $fila = $this->servicio->validar($nombre, $cookie);
        if ($seccion === 'adm_session') {
            $this->exigir($_SERVER['REQUEST_METHOD'] === 'GET' && in_array($accion, ['inicio','logout'], true));
            if ($accion === 'logout') {
                register_shutdown_function(fn() => $this->servicio->cerrar($fila));
                return;
            }
            $this->inicio($fila);
            return;
        }
        $this->exigir($seccion === 'fc_prefactura');
        if ($fila['escenario'] === 'pedido-excel') {
            $this->exigir(!isset($_GET['registro_id']) && $fila['prefactura_id'] === null);
        } else {
            $this->exigir($fila['prefactura_id'] !== null && ($_GET['registro_id'] ?? '') === (string)$fila['prefactura_id']);
        }
        $this->validarAccion($accion, $fila['escenario']);
    }

    public function validarAccion(string $accion, string $escenario): void
    {
        $acciones = match ($escenario) {
            'prefactura-envio' => ['consulta'=>'GET','modifica'=>'GET','modifica_bd'=>'POST'],
            'prefactura-consulta' => ['consulta'=>'GET'],
            'pedido-excel' => ['alta'=>'GET','plantilla_pedido'=>'GET','importar_pedido'=>'POST'],
            default => [],
        };
        $this->exigir(isset($acciones[$accion]) && $acciones[$accion] === $_SERVER['REQUEST_METHOD']);
        $this->exigir(!isset($_POST['registro_id']) && !isset($_POST['accion']) && !isset($_POST['seccion']));
        if ($accion === 'importar_pedido') {
            $this->exigir(array_keys($_FILES) === ['pedido'] && array_keys($_POST) === ['csrf']);
        }
    }

    private function inicio(array $fila): void
    {
        $id = $this->servicio->preparar($fila, static function (\PDO $db, int $usuario, string $caso): int {
            require_once Entorno::DIRECTORIO.'/preparar.php';
            return \demo_preparar($db, $usuario, $caso);
        });
        $escenarios = $this->servicio->escenarios((int)$fila['usuario_id']);
        $destino = $id ? 'index.php?'.http_build_query([
            'seccion'=>'fc_prefactura', 'accion'=>$fila['escenario'] === 'prefactura-envio' ? 'modifica' : 'consulta',
            'registro_id'=>$id, 'session_id'=>$fila['name'],
        ]) : '#';
        if ($fila['escenario'] === 'pedido-excel') {
            $destino = 'index.php?'.http_build_query([
                'seccion'=>'fc_prefactura', 'accion'=>'alta', 'session_id'=>$fila['name'],
            ]);
        }
        $escapar = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $enlace = '<a id="demo-recorrido" data-version="'.$escapar($this->config['version'])
            .'" data-escenarios="'.$escapar(json_encode($escenarios, JSON_THROW_ON_ERROR))
            .'" href="'.$escapar($destino).'">'.($destino !== '#' ? 'Abrir prefactura de demostración' : 'Escenarios disponibles').'</a>';
        ob_start(static function (string $html) use ($enlace): string {
            return preg_replace('/(<body\b[^>]*>)/i', '$1'.$enlace, $html, 1) ?? $html;
        });
    }

    private function exigir(bool $permitido): void
    {
        if (!$permitido) {
            throw new RuntimeException('Solicitud de documentación denegada.', 403);
        }
    }
}
