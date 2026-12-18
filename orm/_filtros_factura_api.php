<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use DateTimeImmutable;
use DomainException;

/** Valida la consulta y traduce las opciones públicas a predicados SQL fijos. */
final class _filtros_factura_api
{
    private const TEXTOS = ['folio'=>255, 'folio_parcial'=>255, 'serie'=>255, 'uuid'=>36,
        'cliente'=>255, 'rfc'=>13, 'etapa'=>255];
    private const RANGOS = ['fecha_desde', 'fecha_hasta', 'total_min', 'total_max'];
    private const ORDENES = [
        'id_asc'=>'f.id ASC', 'id_desc'=>'f.id DESC',
        'fecha_asc'=>'f.fecha ASC, f.id ASC', 'fecha_desc'=>'f.fecha DESC, f.id DESC',
    ];
    private const EXACTOS = ['folio'=>'f.folio', 'serie'=>'f.serie', 'uuid'=>'f.folio_fiscal', 'etapa'=>'f.etapa'];

    /**
     * Conserva los nombres originales de los parámetros. PHP normaliza puntos y espacios en $_GET
     * y sustituye parámetros repetidos, lo que podría cambiar silenciosamente la consulta.
     *
     * @return array<string,string>
     */
    public static function entrada_http(string $query): array
    {
        if ($query === '') {
            return [];
        }
        $datos = [];
        foreach (explode('&', $query) as $par) {
            [$nombre, $valor] = array_pad(explode('=', $par, 2), 2, '');
            $nombre = urldecode($nombre);
            if (array_key_exists($nombre, $datos)) {
                throw new DomainException('No se admiten parámetros repetidos.', 400);
            }
            $datos[$nombre] = urldecode($valor);
        }
        return $datos;
    }

    /**
     * @param array<string,mixed> $datos
     * @return array{condiciones:list<string>, valores:list<int|string>, orden:string, etapa:?string}
     */
    public static function prepara(array $datos): array
    {
        $permitidos = [...array_keys(self::TEXTOS), ...self::RANGOS, 'cliente_id', 'orden', 'limite', 'offset'];
        if (array_diff(array_keys($datos), $permitidos)) {
            throw new DomainException('La consulta contiene parámetros desconocidos.', 400);
        }
        foreach ($datos as $nombre => $valor) {
            if (!is_string($valor) || trim($valor) === '' || !mb_check_encoding($valor, 'UTF-8')
                || preg_match('/[\x00-\x1f\x7f]/', $valor) === 1) {
                throw new DomainException('Los parámetros deben contener un valor de texto válido.', 400);
            }
            $datos[$nombre] = trim($valor);
        }
        if (isset($datos['folio'], $datos['folio_parcial'])) {
            throw new DomainException('Folio y folio_parcial son mutuamente excluyentes.', 400);
        }
        foreach (self::TEXTOS as $nombre => $maximo) {
            if (isset($datos[$nombre]) && mb_strlen($datos[$nombre], 'UTF-8') > $maximo) {
                throw new DomainException('Longitud inválida del filtro ' . $nombre . '.', 400);
            }
        }
        if (isset($datos['uuid']) && !preg_match('/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/i', $datos['uuid'])) {
            throw new DomainException('UUID inválido.', 400);
        }

        $orden = self::ORDENES[$datos['orden'] ?? 'id_asc'] ?? null;
        if ($orden === null) {
            throw new DomainException('Ordenamiento inválido.', 400);
        }
        $condiciones = [];
        $valores = [];
        foreach (self::EXACTOS as $nombre => $columna) {
            if (isset($datos[$nombre])) {
                $condiciones[] = "$columna = ?";
                $valores[] = $datos[$nombre];
            }
        }
        if (isset($datos['folio_parcial'])) {
            $condiciones[] = "f.folio LIKE ? ESCAPE '!'";
            $valores[] = '%' . self::literal_like($datos['folio_parcial']) . '%';
        }
        if (isset($datos['cliente'])) {
            $condiciones[] = "c.razon_social LIKE ? ESCAPE '!'";
            $valores[] = '%' . self::literal_like($datos['cliente']) . '%';
        }
        if (isset($datos['rfc'])) {
            $rfc = mb_strtoupper($datos['rfc'], 'UTF-8');
            if (!preg_match('/\A[A-ZÑ&0-9]{1,13}\z/u', $rfc)) {
                throw new DomainException('RFC o prefijo inválido.', 400);
            }
            $condiciones[] = "c.rfc LIKE ? ESCAPE '!'";
            $valores[] = self::literal_like($rfc) . '%';
        }
        if (isset($datos['cliente_id'])) {
            $id = ctype_digit($datos['cliente_id']) ? filter_var(ltrim($datos['cliente_id'], '0'),
                FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) : false;
            if ($id === false) {
                throw new DomainException('Identificador de cliente inválido.', 400);
            }
            $condiciones[] = 'cs.com_cliente_id = ?';
            $valores[] = $id;
        }
        self::fechas($datos, $condiciones, $valores);
        self::importes($datos, $condiciones, $valores);

        return ['condiciones'=>$condiciones, 'valores'=>$valores, 'orden'=>$orden, 'etapa'=>$datos['etapa'] ?? null];
    }

    private static function literal_like(string $valor): string
    {
        return strtr($valor, ['!'=>'!!', '%'=>'!%', '_'=>'!_']);
    }

    private static function fechas(array $datos, array &$condiciones, array &$valores): void
    {
        $desde = self::fecha($datos['fecha_desde'] ?? null);
        $hasta = self::fecha($datos['fecha_hasta'] ?? null);
        if ($desde !== null && $hasta !== null && $desde > $hasta) {
            throw new DomainException('El rango de fechas es inválido.', 400);
        }
        if ($desde !== null) {
            $condiciones[] = 'f.fecha >= ?';
            $valores[] = $desde->format('Y-m-d H:i:s');
        }
        if ($hasta !== null) {
            // DATETIME no admite el año 10000. En su último día se usa el último instante soportado.
            $condiciones[] = $hasta->format('Y-m-d') === '9999-12-31' ? 'f.fecha <= ?' : 'f.fecha < ?';
            $valores[] = $hasta->format('Y-m-d') === '9999-12-31'
                ? '9999-12-31 23:59:59.999999' : $hasta->modify('+1 day')->format('Y-m-d H:i:s');
        }
    }

    private static function fecha(?string $valor): ?DateTimeImmutable
    {
        if ($valor === null) {
            return null;
        }
        $fecha = preg_match('/\A[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}\z/', $valor)
            ? DateTimeImmutable::createFromFormat('!Y-m-d', $valor) : false;
        if ($fecha === false || $fecha->format('Y-m-d') !== $valor) {
            throw new DomainException('Use fechas válidas con formato YYYY-MM-DD.', 400);
        }
        return $fecha;
    }

    private static function importes(array $datos, array &$condiciones, array &$valores): void
    {
        $minimo = self::importe($datos['total_min'] ?? null);
        $maximo = self::importe($datos['total_max'] ?? null);
        if ($minimo !== null && $maximo !== null
            && strcmp(str_pad($minimo, 66, '0', STR_PAD_LEFT), str_pad($maximo, 66, '0', STR_PAD_LEFT)) > 0) {
            throw new DomainException('El rango de importes es inválido.', 400);
        }
        foreach (['>='=>$minimo, '<='=>$maximo] as $operador=>$importe) {
            if ($importe !== null) {
                // El esquema histórico usa DOUBLE a 4 decimales. La comparación usa su escala contable.
                $condiciones[] = "CAST(f.total AS DECIMAL(65,4)) $operador CAST(? AS DECIMAL(65,4))";
                $valores[] = $importe;
            }
        }
    }

    private static function importe(?string $valor): ?string
    {
        if ($valor === null) {
            return null;
        }
        if (!preg_match('/\A[0-9]{1,61}(?:\.[0-9]{1,4})?\z/', $valor)) {
            throw new DomainException('Use importes no negativos con hasta cuatro decimales.', 400);
        }
        [$entero, $fraccion] = array_pad(explode('.', $valor, 2), 2, '');
        return (ltrim($entero, '0') ?: '0') . '.' . str_pad($fraccion, 4, '0');
    }
}
