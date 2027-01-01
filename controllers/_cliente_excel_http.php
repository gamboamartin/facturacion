<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\controllers;

use gamboamartin\facturacion\models\_cliente_excel;
use gamboamartin\facturacion\models\_cliente_excel_importador;
use InvalidArgumentException;
use PDO;

final class _cliente_excel_http
{
    private const SESION = 'cliente_excel_previa';
    private readonly _cliente_excel_importador $servicio;

    public function __construct(PDO $db, string $interfaz, private readonly string $url)
    {
        $usuario = filter_var($_SESSION['usuario_id'] ?? null, FILTER_VALIDATE_INT);
        $grupo = filter_var($_SESSION['grupo_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$usuario || !$grupo) throw new InvalidArgumentException('Inicia sesión de nuevo.');
        $this->servicio = new _cliente_excel_importador($db, $usuario, $grupo, $interfaz);
    }

    public function procesar(): array
    {
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        $destino = $this->servicio->destino();
        $csrf = $_SESSION['cliente_excel_csrf'] ??= bin2hex(random_bytes(32));
        $pantalla = $destino + ['url'=>$this->url,'csrf'=>$csrf,'error'=>'','vista'=>null,'resultado'=>null];
        $previa = $_SESSION[self::SESION] ?? [];
        if (($previa['vence'] ?? 0) < time() || !hash_equals($this->servicio->contexto($destino), $previa['contexto'] ?? '')) {
            unset($_SESSION[self::SESION]);
        }
        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            if (($_GET['formato'] ?? '') === 'plantilla') {
                $this->descargar(_cliente_excel::plantilla($destino['maxFilas']), 'plantilla-clientes.xlsx',
                    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            }
            return $pantalla;
        }
        $this->validarPost($csrf);
        return $this->procesarPost($pantalla);
    }

    private function validarPost(string $csrf): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !is_string($_POST['csrf'] ?? null)
            || !hash_equals($csrf, $_POST['csrf'])) {
            throw new InvalidArgumentException('Actualiza la página y repite la revisión.');
        }
    }

    private function procesarPost(array $pantalla): array
    {
        // Los modelos heredados agregan mensajes por registro. Solo se presenta el resultado del lote.
        $previos = array_intersect_key($_SESSION, ['exito'=>true,'error_resultado'=>true]);
        $out = \gamboamartin\errores\errores::$out;
        try {
            return $this->accion($pantalla);
        } catch (InvalidArgumentException $error) {
            $pantalla['error'] = $error->getMessage();
            return $pantalla;
        } finally {
            unset($_SESSION['exito'], $_SESSION['error_resultado']);
            $_SESSION += $previos;
            \gamboamartin\errores\errores::$out = $out;
            \gamboamartin\errores\errores::$error = false;
        }
    }

    private function accion(array $pantalla): array
    {
        $paso = $_POST['paso'] ?? '';
        if ($paso === 'validar') {
            unset($_SESSION[self::SESION]);
            $vista = $this->servicio->revisar($this->archivo());
            $_SESSION[self::SESION] = $vista;
            foreach ($_SESSION[self::SESION]['detalle'] as &$fila) unset($fila['nombre']);
            unset($fila);
            $pantalla['vista'] = $vista;
            return $pantalla;
        }
        $vista = $this->previa();
        if ($paso === 'reporte') {
            if (!isset($vista['detalle'])) throw new InvalidArgumentException('La revisión ya se cerró.');
            $this->descargar(self::reporte($vista), 'revision-clientes.csv', 'text/csv; charset=UTF-8');
        }
        if ($paso !== 'confirmar') throw new InvalidArgumentException('Selecciona una operación válida.');
        $pantalla['resultado'] = $this->servicio->confirmar($this->archivo(), $vista);
        // Solo se conserva la huella necesaria para responder a un reintento de la misma confirmación.
        unset($_SESSION[self::SESION]['detalle']);
        return $pantalla;
    }

    private function previa(): array
    {
        $vista = $_SESSION[self::SESION] ?? null;
        if (!$vista || !is_string($_POST['token'] ?? null) || !hash_equals($vista['token'], $_POST['token'])) {
            throw new InvalidArgumentException('La revisión venció o cambió. Vuelve a cargar el archivo.');
        }
        return $vista;
    }

    private function archivo(): string
    {
        $archivo = $_FILES['archivo'] ?? [];
        if (array_keys($_FILES) !== ['archivo'] || ($archivo['error'] ?? null) !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException('Selecciona un archivo XLSX dentro del límite de carga.');
        }
        if (!is_string($archivo['tmp_name'] ?? null) || !is_uploaded_file($archivo['tmp_name'])
            || !is_string($archivo['name'] ?? null) || !str_ends_with(strtolower($archivo['name']), '.xlsx')) {
            throw new InvalidArgumentException('Selecciona un archivo XLSX dentro del límite de carga.');
        }
        return $archivo['tmp_name'];
    }

    public static function reporte(array $vista): string
    {
        $csv = fopen('php://memory','w+');
        fputcsv($csv, ['Fila','Estado','Campo','Causa','Corrección'], ',', '"', '');
        foreach ($vista['detalle'] ?? [] as $fila) {
            foreach ($fila['mensajes'] ?: [['campo'=>'','causa'=>'','correccion'=>'']] as $mensaje) {
                $datos = [$fila['fila'], $fila['estado'], $mensaje['campo'], $mensaje['causa'], $mensaje['correccion']];
                fputcsv($csv, array_map(static fn($v)=>preg_match('/^[\s=+@-]/u', (string)$v) ? "'".$v : $v,
                    $datos), ',', '"', '');
            }
        }
        rewind($csv);
        $contenido = stream_get_contents($csv);
        fclose($csv);
        return "\xEF\xBB\xBF".$contenido;
    }

    private function descargar(string $datos, string $nombre, string $tipo): never
    {
        while (ob_get_level() && ob_end_clean()) {}
        header('Content-Type: '.$tipo);
        header('Content-Disposition: attachment; filename="'.$nombre.'"');
        header('Content-Length: '.strlen($datos));
        exit($datos);
    }
}
