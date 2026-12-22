<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use PDO;

final class _producto_dependencias_api
{
    private const OBLIGATORIAS = [
        'fc_partida', 'fc_partida_nc', 'fc_partida_cp', 'com_precio_cliente', 'com_conf_precio',
        'fc_conf_traslado', 'fc_conf_retenido', 'fc_conf_aut_producto',
        'com_precio_producto_vigencia', 'com_producto_precio_estado',
    ];
    private const GRUPOS = [
        'fc_partida'=>'partidas', 'fc_partida_nc'=>'partidas_notas_credito', 'fc_partida_cp'=>'partidas_complementos',
        'com_precio_cliente'=>'precios_cliente', 'com_conf_precio'=>'precios_tipo_cliente',
        'com_precio_producto_vigencia'=>'vigencias', 'com_producto_precio_estado'=>'estados_precio',
        'fc_conf_traslado'=>'impuestos', 'fc_conf_retenido'=>'impuestos',
        'fc_conf_aut_producto'=>'configuraciones_automaticas',
    ];
    private const CONFIGURACION_GENERADA = ['fc_conf_traslado', 'fc_conf_retenido'];

    public function __construct(private readonly PDO $link)
    {
    }

    public function automaticoActivo(int $id): bool
    {
        $q = $this->link->prepare("SELECT 1 FROM fc_conf_aut_producto
            WHERE com_producto_id=? AND status='activo' LIMIT 1");
        $q->execute([$id]);
        return (bool)$q->fetchColumn();
    }

    /** La eliminación ejecuta este inventario dentro de la transacción serializable. */
    public function impacto(int $id): array
    {
        $relaciones = $this->relaciones();
        $rubros = array_fill_keys(array_values(self::GRUPOS), 0)
            + ['facturas'=>0,'notas_credito'=>0,'complementos_pago'=>0,'otros'=>0];
        $bloquea = false;
        $campos = $parametros = $grupos = [];
        foreach ($relaciones as $tabla => $columnas) {
            $where = implode(' OR ', array_map(static fn(string $c): string => "`$c`=?", $columnas));
            $alias = 'r' . count($campos);
            $grupos[$alias] = [self::GRUPOS[$tabla] ?? 'otros', !in_array($tabla, self::CONFIGURACION_GENERADA, true)];
            $campos[] = "(SELECT COUNT(*) FROM `$tabla` WHERE $where) AS $alias";
            array_push($parametros, ...array_fill(0, count($columnas), $id));
        }
        $q = $this->link->prepare('SELECT ' . implode(', ', $campos));
        $q->execute($parametros);
        foreach ($q->fetch(PDO::FETCH_ASSOC) as $alias => $valor) {
            [$grupo, $esIncompatible] = $grupos[$alias];
            $rubros[$grupo] += (int)$valor;
            $bloquea = $bloquea || ($esIncompatible && (int)$valor > 0);
        }
        $documentos = ['fc_partida'=>['fc_factura_id','facturas'], 'fc_partida_nc'=>['fc_nota_credito_id','notas_credito'],
            'fc_partida_cp'=>['fc_complemento_pago_id','complementos_pago']];
        foreach ($documentos as $tabla => [$columna,$rubro]) {
            $q = $this->link->prepare("SELECT COUNT(DISTINCT `$columna`) FROM `$tabla` WHERE com_producto_id=?");
            $q->execute([$id]);
            $rubros[$rubro] = (int)$q->fetchColumn();
        }
        return [$rubros, $bloquea];
    }

    private function relaciones(): array
    {
        $q = $this->link->query("SELECT c.TABLE_NAME tabla,c.COLUMN_NAME columna
            FROM information_schema.COLUMNS c
            JOIN information_schema.TABLES t ON t.TABLE_SCHEMA=c.TABLE_SCHEMA
                AND t.TABLE_NAME=c.TABLE_NAME AND t.TABLE_TYPE='BASE TABLE'
            LEFT JOIN information_schema.KEY_COLUMN_USAGE k ON k.TABLE_SCHEMA=c.TABLE_SCHEMA
                AND k.TABLE_NAME=c.TABLE_NAME AND k.COLUMN_NAME=c.COLUMN_NAME
                AND k.REFERENCED_TABLE_SCHEMA=c.TABLE_SCHEMA AND k.REFERENCED_TABLE_NAME='com_producto'
            WHERE c.TABLE_SCHEMA=DATABASE() AND (k.REFERENCED_COLUMN_NAME='id' OR c.COLUMN_NAME='com_producto_id')
            ORDER BY c.TABLE_NAME,c.COLUMN_NAME");
        $relaciones = [];
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as ['tabla'=>$tabla,'columna'=>$columna]) {
            if (!preg_match('/\A[a-zA-Z0-9_]+\z/D', $tabla) || !preg_match('/\A[a-zA-Z0-9_]+\z/D', $columna)) {
                throw new _cliente_error_api('El esquema de relaciones requiere revisión.', 503, 'RELACIONES_NO_VERIFICADAS');
            }
            $relaciones[$tabla][$columna] = $columna;
        }
        foreach (self::OBLIGATORIAS as $tabla) {
            if (!isset($relaciones[$tabla]['com_producto_id'])) {
                throw new _cliente_error_api('No se pudo verificar la integridad de las relaciones del producto.', 503,
                    'RELACIONES_NO_VERIFICADAS');
            }
        }
        return $relaciones;
    }
}
