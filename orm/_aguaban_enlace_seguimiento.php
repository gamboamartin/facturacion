<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use InvalidArgumentException;
use PDO;

/** Consulta de vínculos y estados vigentes, sin replicar el estado comercial. */
final class _aguaban_enlace_seguimiento
{
    private const ESTADOS = ['sin_cierre', 'por_vincular', 'con_prefactura', 'con_factura'];
    private const ESTADO = "CASE WHEN c.id IS NULL THEN 'sin_cierre'
        WHEN v.prefactura_id IS NULL THEN 'por_vincular'
        WHEN pf.factura_id IS NULL THEN 'con_prefactura' ELSE 'con_factura' END";

    public function __construct(private readonly PDO $link, private readonly int $usuario)
    {
    }

    public function listar(array $filtros): array
    {
        (new _aguaban_enlace_acceso($this->link, $this->usuario))->exigir('lista');
        $medicion = new _aguaban_medicion_acceso($this->link, $this->usuario);
        $medicion->exigir('lista');
        $prefactura = new _prefactura_acceso($this->link, $this->usuario);
        $prefactura->exigir('lista');
        [$alcance, $parametros] = $medicion->alcance();
        [$periodo, $fechas] = self::periodo($filtros);
        [$condiciones, $valores] = self::condiciones($filtros);
        $limite = _aguaban_medicion::id($filtros['limite'] ?? 25, 'El límite');
        $offset = _aguaban_medicion::offset($filtros);
        if ($limite > 100) {
            throw new InvalidArgumentException('Consulta hasta 100 registros por página.');
        }
        $permisosFactura = $prefactura->permisos_factura();
        $verFactura = $permisosFactura['consulta'] || $permisosFactura['modifica'];
        $sql = self::consulta($verFactura, $periodo, $alcance, $condiciones);
        $q = $this->link->prepare($sql.' ORDER BY p.codigo,p.id,c.hasta DESC,c.id DESC LIMIT '.($limite + 1).' OFFSET '.$offset);
        $hoy = _aguaban_medicion::hoy()->format('Y-m-d');
        $q->execute([...$fechas, $hoy, ($filtros['desde'] ?? '') ?: null,
            $hoy, ($filtros['hasta'] ?? '') ?: null, ...$parametros, ...$valores]);
        $filas = $q->fetchAll(PDO::FETCH_ASSOC);
        $siguiente = count($filas) > $limite && $offset + $limite <= 100000 ? $offset + $limite : null;
        return ['registros' => array_map(self::dto(...), array_slice($filas, 0, $limite)), 'siguiente' => $siguiente];
    }

    private static function consulta(bool $verFactura, string $periodo, string $alcance, string $condiciones): string
    {
        $factura = $verFactura ? 'pf.factura_id, f.folio AS factura_folio' : 'NULL AS factura_id, NULL AS factura_folio';
        $join = $verFactura ? 'LEFT JOIN fc_factura f ON f.id=pf.factura_id' : '';
        return "SELECT p.id AS punto_id,p.codigo,p.descripcion,cl.razon_social AS receptor,
            c.desde,c.hasta,c.id AS cierre_id,COALESCE(o.volumen_m3,c.volumen_m3) AS volumen_m3,
            r.servicio,r.id AS regla_id,r.iva_incluido,
            (v.prefactura_id IS NULL AND c.id IS NOT NULL AND EXISTS (
                SELECT 1 FROM aguaban_enlace_regla e
                WHERE e.punto_id=p.id AND e.com_cliente_id=p.com_cliente_id
                  AND e.estado='activo' AND e.fecha_tarifa='emision'
            )) AS hay_regla_emision,
            COALESCE(o.precio_m3,r.precio_m3) AS precio_m3,o.importe_servicio,o.fecha_tarifa,
            v.prefactura_id,b.codigo AS prefactura_codigo,b.estado AS prefactura_estado,
            CASE WHEN b.estado='borrador' AND v.revision_envio<>b.revision THEN 'invalidada' ELSE s.estado END AS revision_estado,
            ".self::ESTADO." AS estado,$factura
            FROM aguaban_punto_medicion p
            LEFT JOIN aguaban_medicion_cierre c ON c.punto_id=p.id $periodo
            LEFT JOIN aguaban_medicion_prefactura v ON v.cierre_id=c.id
            LEFT JOIN aguaban_enlace_origen o ON o.cierre_id=c.id
            LEFT JOIN aguaban_enlace_regla r ON r.id=COALESCE(o.regla_id,(
                SELECT rg.id FROM aguaban_enlace_regla rg
                WHERE v.prefactura_id IS NULL AND rg.punto_id=p.id AND rg.com_cliente_id=p.com_cliente_id AND rg.estado='activo'
                  AND rg.vigente_desde<=COALESCE(IF(rg.fecha_tarifa='emision', ?, c.hasta), ?, '9999-12-31')
                  AND (rg.vigente_hasta IS NULL OR rg.vigente_hasta>=COALESCE(
                    IF(rg.fecha_tarifa='emision', ?, c.hasta), ?, '1900-01-01'))
                ORDER BY rg.id DESC LIMIT 1))
            LEFT JOIN fc_prefactura b ON b.id=v.prefactura_id
            LEFT JOIN com_sucursal suc ON suc.id=b.com_sucursal_id
            LEFT JOIN com_cliente cl ON cl.id=COALESCE(suc.com_cliente_id,r.com_cliente_id,p.com_cliente_id)
            LEFT JOIN fc_prefactura_validacion_solicitud s ON s.id=v.solicitud_id
            LEFT JOIN fc_prefactura_factura pf ON pf.prefactura_id=b.id
            $join
            WHERE p.status='activo' AND p.tipo_punto<>'cisterna' AND ($alcance) $condiciones";
    }

    private static function periodo(array $filtros): array
    {
        $desde = $filtros['desde'] ?? '';
        $hasta = $filtros['hasta'] ?? '';
        if (!is_string($desde) || !is_string($hasta)) {
            throw new InvalidArgumentException('Revisa el periodo de consulta.');
        }
        if ($desde !== '' && $hasta !== '' && $desde > $hasta) {
            throw new InvalidArgumentException('La fecha inicial debe preceder a la final.');
        }
        $sql = '';
        $fechas = [];
        if ($desde !== '') {
            $sql .= ' AND c.hasta>=?';
            $fechas[] = _aguaban_medicion::fecha($desde);
        }
        if ($hasta !== '') {
            $sql .= ' AND c.desde<=?';
            $fechas[] = _aguaban_medicion::fecha($hasta);
        }
        return [$sql, $fechas];
    }

    private static function condiciones(array $filtros): array
    {
        if (array_diff(array_keys($filtros), ['desde', 'hasta', 'estado', 'punto_id', 'q', 'limite', 'offset'])) {
            throw new InvalidArgumentException('Hay filtros de enlace desconocidos.');
        }
        $sql = '';
        $valores = [];
        $estado = $filtros['estado'] ?? '';
        if ($estado !== '') {
            if (!in_array($estado, self::ESTADOS, true)) {
                throw new InvalidArgumentException('Selecciona un estado del enlace válido.');
            }
            $sql .= ' AND ('.self::ESTADO.')=?';
            $valores[] = $estado;
        }
        if (($filtros['punto_id'] ?? '') !== '') {
            $sql .= ' AND p.id=?';
            $valores[] = _aguaban_medicion::id($filtros['punto_id'], 'El punto');
        }
        $q = _aguaban_medicion::texto($filtros['q'] ?? '', 120);
        if ($q !== '') {
            $sql .= " AND (p.codigo LIKE ? ESCAPE '!' OR p.descripcion LIKE ? ESCAPE '!'
                OR cl.razon_social LIKE ? ESCAPE '!' OR r.servicio LIKE ? ESCAPE '!')";
            $patron = '%'.strtr($q, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            array_push($valores, $patron, $patron, $patron, $patron);
        }
        return [$sql, $valores];
    }

    private static function dto(array $fila): array
    {
        foreach (['punto_id', 'cierre_id', 'regla_id', 'prefactura_id', 'factura_id', 'iva_incluido'] as $campo) {
            $fila[$campo] = $fila[$campo] === null ? null : (int)$fila[$campo];
        }
        $fila['hay_regla_emision'] = (bool)$fila['hay_regla_emision'];
        $fila['razon'] = match (true) {
            $fila['estado'] === 'sin_cierre' => 'Falta el cierre del periodo.',
            $fila['prefactura_estado'] === 'anulada' => 'La prefactura fue anulada. Revisa el vínculo antes de continuar.',
            $fila['regla_id'] === null && $fila['hay_regla_emision'] => 'Elige una fecha de emisión con tarifa vigente.',
            $fila['estado'] === 'por_vincular' && $fila['regla_id'] === null => 'Falta una regla vigente para la fecha de tarifa y el receptor.',
            default => '',
        };
        return $fila;
    }
}
