<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\controllers;

use Closure;
use config\generales;
use gamboamartin\facturacion\models\{
    _cliente_catalogos_api, _cliente_cif_api, _cliente_error_api, _cliente_escritura_api, _cliente_lectura_api,
    _cliente_operacion_api, _cliente_validacion_api, _cliente_version_api
};
use PDO;

final class _clientes_http_api
{
    public static function ruta(string $ruta): ?array
    {
        $base = '/api/v1/clientes';
        if ($ruta === $base) {
            return ['', '', '', ''];
        }
        if (preg_match('#\A/api/v1/clientes/(validar|leer-cif|catalogos/([a-z-]+))\z#D', $ruta, $m)) {
            return ['', isset($m[2]) ? 'catalogos' : $m[1], '', $m[2] ?? ''];
        }
        if (preg_match('#\A/api/v1/clientes/([1-9][0-9]*)(?:/(estado|correos)(?:/([1-9][0-9]*))?)?\z#D', $ruta, $m)) {
            return [$m[1], $m[2] ?? '', $m[3] ?? '', ''];
        }
        return null;
    }

    public static function metodos(?int $id, string $subrecurso, ?int $subId): array
    {
        return match ($subrecurso) {
            'validar', 'leer-cif' => ['POST'],
            'catalogos' => ['GET'],
            'estado' => $subId === null ? ['PATCH'] : [],
            'correos' => $subId === null ? ['GET', 'POST'] : ['PATCH', 'DELETE'],
            default => $id === null ? ['GET', 'POST'] : ['GET', 'PATCH', 'PUT', 'DELETE'],
        };
    }

    public function __construct(private readonly PDO $link, private readonly int $grupo, private readonly int $usuario)
    {
    }

    public function ejecuta(string $metodo, ?int $id, string $subrecurso, ?int $subId, string $catalogo,
        array $datos, Closure $revalida): array
    {
        if ($metodo === 'GET') {
            return $this->lee($id, $subrecurso, $catalogo, $datos);
        }
        return match ($subrecurso) {
            'validar' => [200, (new _cliente_validacion_api($this->link, $this->grupo, $this->usuario))->validar($datos)],
            'leer-cif' => [200, (new _cliente_cif_api($this->link, $this->grupo, $this->usuario))->leer(self::archivo())],
            default => $this->escribe($metodo, $id, $subrecurso, $subId, $datos, $revalida),
        };
    }

    private function lee(?int $id, string $subrecurso, string $catalogo, array $datos): array
    {
        if ($subrecurso === 'catalogos') {
            return [200, (new _cliente_catalogos_api($this->link, $this->grupo, $this->usuario))->catalogo($catalogo, $datos)];
        }
        if ($subrecurso === 'correos') {
            return $this->escritura()->opera('GET', $id, 'correos', null, $datos);
        }
        $lectura = $this->lectura();
        if ($id === null) {
            return [200, $lectura->lista($datos)];
        }
        if (($datos['incluir'] ?? null) === 'impacto_eliminacion') {
            return [200, $this->escritura()->impacto($id)];
        }
        if (isset($datos['incluir'])) {
            throw new _cliente_error_api('El parámetro incluir es inválido.', 400, 'FILTRO_INVALIDO');
        }
        return [200, $lectura->detalle($id)];
    }

    private function escribe(string $metodo, ?int $id, string $subrecurso, ?int $subId, array $datos, Closure $revalida): array
    {
        $escritura = $this->escritura();
        $autoriza = static function () use ($escritura, $metodo, $id, $subrecurso, $subId, $datos, $revalida): void {
            $revalida();
            $escritura->autoriza($metodo, $id, $subrecurso, $subId, $datos);
        };
        $version = _cliente_version_api::encabezado($_SERVER['HTTP_IF_MATCH'] ?? null);
        $operacion = implode(':', [$metodo, $id ?? '', $subrecurso, $subId ?? '']);
        $auditoria = new _cliente_operacion_api($this->link, $this->usuario, $this->grupo,
            hash('sha256', (new generales())->url_base));
        $eliminacion = $metodo === 'DELETE' && $subrecurso === '';
        return $auditoria->ejecuta($operacion, $id, ['datos' => $datos, 'if_match' => $version],
            $_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? null, $_SERVER['HTTP_X_CORRELATION_ID'] ?? null, $autoriza,
            function () use ($escritura, $autoriza, $metodo, $id, $subrecurso, $subId, $datos, $version, $eliminacion): array {
                if ($id !== null) {
                    $fila = $this->lectura()->registroVisible($id, true);
                    _cliente_version_api::verifica(_cliente_version_api::desde($fila, $this->link), $version, $eliminacion);
                    $autoriza();
                }
                [$estado,$respuesta] = $escritura->opera($metodo, $id, $subrecurso, $subId, $datos);
                $cliente = $id ?? (int)($respuesta['id'] ?? 0);
                if ($cliente > 0 && !$eliminacion) {
                    $respuesta['version'] = _cliente_version_api::lee($this->link, $cliente);
                }
                return [$estado, $respuesta];
            },
            function (int $cliente) use ($eliminacion): void {
                if (!$eliminacion || _cliente_version_api::lee($this->link, $cliente) !== null) {
                    $this->lectura()->registroVisible($cliente);
                }
            });
    }

    private static function archivo(): array
    {
        $tipo = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '', 2)[0]));
        if ($tipo !== 'multipart/form-data') {
            throw new _cliente_error_api('Envía el PDF como documento multipart.', 415, 'TIPO_NO_SOPORTADO');
        }
        $archivo = $_FILES['documento'] ?? null;
        if (!is_array($archivo)) {
            if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > _cliente_cif_api::TAMANO_PDF + 65_536) {
                throw new _cliente_error_api('El documento excede el tamaño permitido.', 413, 'ARCHIVO_DEMASIADO_GRANDE');
            }
            throw new _cliente_error_api('Falta el archivo documento.', 400, 'DOCUMENTO_REQUERIDO');
        }
        return $archivo;
    }

    private function lectura(): _cliente_lectura_api
    {
        return new _cliente_lectura_api($this->link, $this->grupo, $this->usuario);
    }

    private function escritura(): _cliente_escritura_api
    {
        return new _cliente_escritura_api($this->link, $this->grupo, $this->usuario);
    }
}
