<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\controllers;

use gamboamartin\facturacion\models\_aguaban_medicion;
use InvalidArgumentException;
use JsonException;
use RuntimeException;

final class _aguaban_medicion_http
{
    private const RUTAS = [
        '/puntos' => ['GET' => ['puntos', ['q', 'limite', 'offset']]],
        '/concentrados' => ['GET' => ['reporte', ['desde', 'hasta', 'modo', 'q', 'limite', 'offset']]],
        '/puntos/{id}' => ['GET' => ['punto', []]],
        '/puntos/{id}/lecturas' => [
            'GET' => ['lecturas', ['desde', 'hasta', 'limite', 'offset']], 'POST' => ['registrar_lectura', []],
        ],
        '/lecturas/{id}/evidencias' => ['GET' => ['evidencias', []], 'POST' => ['adjuntar_evidencia', []]],
        '/lecturas/{id}/evidencias/{media}' => ['GET' => ['archivo', ['ver']]],
        '/lecturas/{id}/revision' => ['POST' => ['revisar_lectura', []]],
        '/puntos/{id}/concentrado' => ['GET' => ['concentrado', ['desde', 'hasta', 'modo']]],
        '/puntos/{id}/tolerancia' => ['PATCH' => ['configurar_medicion', []]],
        '/puntos/{id}/aclaraciones' => ['POST' => ['resolver_intervalo', []]],
        '/puntos/{id}/sustituciones' => ['POST' => ['registrar_sustitucion', []]],
        '/puntos/{id}/cierres' => ['GET' => ['cierres', ['limite', 'offset']], 'POST' => ['cerrar_periodo', []]],
        '/puntos/{id}/prefacturas' => ['GET' => ['borradores', []]],
        '/cierres/{id}' => ['GET' => ['cierre', []]],
        '/cierres/{id}/prefactura' => ['GET' => ['opciones_envio', []], 'POST' => ['preparar_prefactura', []]],
        '/cierres/{id}/solicitud' => ['POST' => ['enviar_prefactura', []]],
    ];

    public static function resolver(string $ruta, string $metodo): array
    {
        $prefijo = '/api/v1/aguaban';
        foreach (self::RUTAS as $patron => $metodos) {
            $regex = strtr($patron, ['{id}' => '([1-9][0-9]*)', '{media}' => '([1-9][0-9]*)']);
            if (preg_match('#\A'.$prefijo.$regex.'\z#D', $ruta, $partes) !== 1) {
                continue;
            }
            if (!isset($metodos[$metodo])) {
                header('Allow: '.implode(', ', array_keys($metodos)));
                throw new RuntimeException('Método HTTP no permitido en este recurso.', 405);
            }
            return [...$metodos[$metodo], self::id_opcional($partes[1] ?? null), self::id_opcional($partes[2] ?? null)];
        }
        throw new RuntimeException('Recurso de Medición no encontrado.', 404);
    }

    private static function id_opcional(?string $id): int
    {
        return $id === null ? 0 : _aguaban_medicion::id($id);
    }

    public static function atender(_aguaban_medicion $servicio, string $ruta, string $metodo): array
    {
        [$operacion, $filtros, $id, $media] = self::resolver($ruta, $metodo);
        self::filtros($filtros);
        if ($operacion === 'archivo') {
            self::archivo($servicio->descargar($id, $media), ($_GET['ver'] ?? '') === '1');
        }
        if ($metodo === 'GET') {
            return [200, $servicio->consulta($operacion, $id, $_GET)];
        }
        if ($operacion === 'adjuntar_evidencia') {
            $resultado = $servicio->escribir($operacion, $id, [], self::carga());
        } else {
            $resultado = $servicio->escribir($operacion, $id, self::json());
        }
        $reutilizado = !empty($resultado['reutilizado']) || !empty($resultado['reutilizada']);
        $creado = $metodo === 'POST' && !$reutilizado && (!empty($resultado['creada'])
            || in_array($operacion, ['registrar_lectura', 'adjuntar_evidencia', 'cerrar_periodo', 'enviar_prefactura'], true));
        return [$creado ? 201 : 200, $resultado];
    }

    private static function filtros(array $permitidos): void
    {
        if (array_diff(array_keys($_GET), $permitidos) !== []) {
            throw new InvalidArgumentException('La consulta contiene parámetros desconocidos.', 400);
        }
        foreach ($_GET as $valor) {
            if (!is_string($valor)) {
                throw new InvalidArgumentException('Los filtros deben ser valores de texto.', 400);
            }
        }
    }

    private static function carga(): array
    {
        if (!str_starts_with(strtolower($_SERVER['CONTENT_TYPE'] ?? ''), 'multipart/form-data;')) {
            throw new RuntimeException('Usa multipart/form-data y el campo archivo.', 415);
        }
        if ($_POST !== [] || array_diff(array_keys($_FILES), ['archivo']) !== []) {
            throw new InvalidArgumentException('Envía un solo archivo en el campo archivo.', 400);
        }
        return self::archivo_recibido();
    }

    public static function archivo_recibido(): array
    {
        $archivo = is_array($_FILES['archivo'] ?? null) ? $_FILES['archivo'] : [];
        $post = ini_parse_quantity((string)ini_get('post_max_size'));
        if (($archivo['error'] ?? null) === UPLOAD_ERR_INI_SIZE ||
            ($post > 0 && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > $post)) {
            throw new RuntimeException('La evidencia supera el límite de carga del servidor.', 413);
        }
        return $archivo;
    }

    public static function limite_evidencia(): int
    {
        $limite = (int)(getenv('AGUABAN_MEDICION_MAX_BYTES') ?: 20971520);
        $archivo = ini_parse_quantity((string)ini_get('upload_max_filesize'));
        $post = ini_parse_quantity((string)ini_get('post_max_size'));
        $limites = array_filter([20971520, $limite, $archivo, max(0, $post - 65536)], static fn(int $n): bool => $n > 0);
        return min($limites);
    }

    private static function json(): array
    {
        $tipo = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '', 2)[0]));
        if ($tipo !== 'application/json') {
            throw new RuntimeException('Usa application/json para enviar la operación.', 415);
        }
        $entrada = file_get_contents('php://input', false, null, 0, 65537);
        if (!is_string($entrada) || strlen($entrada) > 65536) {
            throw new RuntimeException('El cuerpo de la solicitud es demasiado grande.', 413);
        }
        try {
            $objeto = json_decode($entrada, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new InvalidArgumentException('El cuerpo JSON no es válido.', 400);
        }
        if (!is_array($objeto) || !str_starts_with(ltrim($entrada), '{')) {
            throw new InvalidArgumentException('Se esperaba un objeto JSON.', 400);
        }
        return $objeto;
    }

    public static function archivo(array $archivo, bool $inline): never
    {
        $mime = $archivo['mime'] ?? '';
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'video/mp4'], true)) {
            throw new RuntimeException('El archivo no está disponible para descarga.', 404);
        }
        $handle = fopen($archivo['ruta'], 'rb');
        if ($handle === false) {
            throw new RuntimeException('El archivo ya no está disponible.', 404);
        }
        $estado = self::rango((int)$archivo['tamano'], $inline);
        self::cabeceras($archivo, $inline);
        self::transmitir($handle, $estado);
    }

    private static function cabeceras(array $archivo, bool $inline): void
    {
        header('Cache-Control: private, no-store');
        header('Content-Type: '.$archivo['mime']);
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; sandbox");
        header("Content-Disposition: ".($inline ? 'inline' : 'attachment')."; filename*=UTF-8''".rawurlencode($archivo['nombre']));
    }

    private static function rango(int $tamano, bool $inline): array
    {
        $rango = $_SERVER['HTTP_RANGE'] ?? '';
        if (!$inline || !preg_match('/^bytes=([0-9]{1,12})-([0-9]{0,12})$/D', $rango, $m)) {
            return [0, $tamano];
        }
        $inicio = (int)$m[1];
        $fin = $m[2] === '' ? $tamano - 1 : min((int)$m[2], $tamano - 1);
        if ($inicio > $fin) {
            header('Content-Range: bytes */'.$tamano);
            throw new RuntimeException('El rango solicitado no está disponible.', 416);
        }
        http_response_code(206);
        header("Content-Range: bytes $inicio-$fin/$tamano");
        return [$inicio, $fin - $inicio + 1];
    }

    private static function transmitir(mixed $handle, array $rango): never
    {
        [$inicio, $restante] = $rango;
        header('Accept-Ranges: bytes');
        header('Content-Length: '.$restante);
        fseek($handle, $inicio);
        while ($restante > 0 && !feof($handle)) {
            $parte = fread($handle, min(65536, $restante));
            if ($parte === false || $parte === '') {
                break;
            }
            echo $parte;
            $restante -= strlen($parte);
        }
        fclose($handle);
        exit;
    }
}
