<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

/** Operaciones que comparten la interfaz y los recursos HTTP de Medición. */
final class _aguaban_medicion
{
    private _aguaban_medicion_acceso $acceso;
    private _aguaban_captura $captura;
    private _aguaban_cierre $cierres;
    private _aguaban_prefactura $prefacturas;

    public function __construct(private readonly PDO $link, private readonly int $usuario)
    {
        $this->acceso = new _aguaban_medicion_acceso($link, $usuario);
        $this->captura = new _aguaban_captura($link, $usuario);
        $this->cierres = new _aguaban_cierre($link, $usuario);
        $this->prefacturas = new _aguaban_prefactura($link, $usuario);
    }

    public function permisos(): array
    {
        return $this->acceso->permisos();
    }

    public function punto(int $id): array
    {
        return $this->captura->punto($id);
    }

    public function reconocer_foto(int $punto, mixed $medidor, array $archivo): array
    {
        return (new _aguaban_ocr($this->link, $this->usuario))->reconocer($punto, self::id($medidor, 'El medidor'), $archivo);
    }

    public function lectura_del_punto(int $lectura, int $punto): array
    {
        return $this->captura->detalle($lectura, $punto);
    }

    public function exigir_cierre_del_punto(int $cierre, int $punto): void
    {
        $registro = $this->cierres->obtener($cierre);
        if ((int)$registro['punto_id'] !== $punto) {
            throw new RuntimeException('El cierre no pertenece al punto seleccionado.', 404);
        }
    }

    public function consulta(string $operacion, int $id, array $datos = []): array
    {
        $this->acceso->exigir('lista');
        if ($operacion === 'reporte') {
            $this->acceso->exigir('reporte');
        }
        return match ($operacion) {
            'puntos' => $this->captura->puntos(
                self::texto($datos['q'] ?? '', 120), self::limite($datos), self::offset($datos)
            ),
            'punto' => $this->punto($id),
            'lecturas' => $this->captura->lecturas(
                $id, self::fecha($datos['desde'] ?? ''), self::fecha($datos['hasta'] ?? ''),
                self::limite($datos), self::offset($datos)
            ),
            'evidencias' => ['registros' => $this->captura->evidencias($id)],
            'concentrado' => $this->cierres->concentrado(
                $id, self::fecha($datos['desde'] ?? ''), self::fecha($datos['hasta'] ?? ''),
                self::texto($datos['modo'] ?? 'diurno', 12)
            ),
            'cierres' => $this->prefacturas->enriquecer($this->cierres->listar($id, self::limite($datos), self::offset($datos))),
            'cierre' => $this->cierres->obtener($id),
            'opciones_envio' => $this->prefacturas->opciones($id),
            'borradores' => $this->prefacturas->borradores($id),
            'reporte' => (new _aguaban_reporte($this->link, $this->usuario))->listar($datos),
            default => throw new RuntimeException('Recurso de Medición no encontrado.', 404),
        };
    }

    public function hoja_reporte(array $filtros): array
    {
        $this->acceso->exigir('reporte');
        $hoja = (new _aguaban_reporte($this->link, $this->usuario))->hoja($filtros);
        return $hoja + ['resumen' => _aguaban_resumen_reporte::resumir($hoja)];
    }

    public function hoja_reporte_completa(array $filtros): array
    {
        $maximoPuntos = 250;
        $filtros['offset'] = 0;
        $hoja = $this->hoja_reporte($filtros);
        while ($hoja['siguiente'] !== null) {
            if (count($hoja['filas']) >= $maximoPuntos) {
                throw new InvalidArgumentException('El Excel admite hasta 250 puntos. Acota por ruta, cliente o medidor.');
            }
            $filtros['offset'] = $hoja['siguiente'];
            $pagina = $this->hoja_reporte($filtros);
            array_push($hoja['filas'], ...$pagina['filas']);
            $hoja['siguiente'] = $pagina['siguiente'];
        }
        $hoja['resumen'] = _aguaban_resumen_reporte::resumir($hoja);
        return $hoja;
    }

    public function escribir(string $accion, int $id, array $datos, ?array $archivo = null): array
    {
        $this->acceso->exigir($accion);
        return match ($accion) {
            'registrar_lectura' => $this->captura->crear($id, $datos, $archivo),
            'adjuntar_evidencia' => $this->captura->adjuntar($id, $archivo ?? []),
            'revisar_lectura' => $this->cierres->resolver_lectura($id, $datos),
            'configurar_medicion' => $this->cierres->configurar_tolerancia($id, $datos),
            'resolver_intervalo' => $this->cierres->resolver_intervalo($id, $datos),
            'registrar_sustitucion' => $this->cierres->registrar_sustitucion($id, $datos),
            'cerrar_periodo' => $this->cierres->cerrar($id, $datos),
            'preparar_prefactura' => $this->prefacturas->asociar($id, $datos),
            'enviar_prefactura' => $this->prefacturas->enviar($id, $datos),
            default => throw new RuntimeException('Operación de Medición no encontrada.', 404),
        };
    }

    public function descargar(int $lectura, int $evidencia): array
    {
        return $this->captura->descargar($lectura, $evidencia);
    }

    public static function id(mixed $valor, string $etiqueta = 'El identificador'): int
    {
        if ((!is_int($valor) && !is_string($valor)) || !preg_match('/^[1-9][0-9]*$/D', (string)$valor)
            || filter_var($valor, FILTER_VALIDATE_INT) === false) {
            throw new InvalidArgumentException($etiqueta.' debe ser un entero positivo.');
        }
        return (int)$valor;
    }

    public static function fecha(mixed $valor): string
    {
        if (!is_string($valor) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $valor)) {
            throw new InvalidArgumentException('La fecha debe tener formato AAAA-MM-DD.');
        }
        $fecha = DateTimeImmutable::createFromFormat('!Y-m-d', $valor);
        if ($fecha === false || $fecha->format('Y-m-d') !== $valor || $valor < '1900-01-01') {
            throw new InvalidArgumentException('Selecciona una fecha válida.');
        }
        return $valor;
    }

    public static function hoy(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('America/Mexico_City'));
    }

    public static function texto(mixed $valor, int $maximo): string
    {
        if (!is_string($valor) || !mb_check_encoding($valor, 'UTF-8') || mb_strlen(trim($valor)) > $maximo) {
            throw new InvalidArgumentException('Revisa la longitud y el contenido del texto.');
        }
        return trim($valor);
    }

    public static function offset(array $datos): int
    {
        $valor = $datos['offset'] ?? 0;
        $offset = $valor === 0 || $valor === '0' ? 0 : self::id($valor, 'El desplazamiento');
        if ($offset > 100000) {
            throw new InvalidArgumentException('El desplazamiento máximo es 100000.');
        }
        return $offset;
    }

    private static function limite(array $datos): int
    {
        $limite = self::id($datos['limite'] ?? 25, 'El límite');
        if ($limite > 100) {
            throw new InvalidArgumentException('Consulta hasta 100 registros por página.');
        }
        return $limite;
    }

    public static function error(Throwable $error): array
    {
        $estados = [400, 401, 403, 404, 405, 409, 413, 415, 416, 422, 503];
        $negocio = $error instanceof InvalidArgumentException
            || ($error instanceof RuntimeException && in_array($error->getCode(), $estados, true));
        $estado = $negocio ? (in_array($error->getCode(), $estados, true) ? $error->getCode() : 422) : 500;
        return [$estado, $negocio ? $error->getMessage() : 'No se pudo completar la operación de Medición.'];
    }
}
