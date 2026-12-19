<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use PDO;

/** Inventario conservador de dependencias de clientes y de destinatarios. */
final class _cliente_dependencias_api
{
    private const CLIENTE = 'com_cliente';
    private const SUCURSAL = 'com_sucursal';
    private const CORREO = 'com_email_cte';

    private const RUBROS = [
        'fc_factura' => 'facturas',
        'fc_nota_credito' => 'notas_credito',
        'fc_complemento_pago' => 'complementos_pago',
        'fc_prefactura' => 'prefacturas',
        'com_cuenta' => 'cuentas',
        'com_sucursal' => 'sucursales',
        'com_email_cte' => 'correos',
        'com_contacto' => 'contactos',
        'com_rel_contacto_cte' => 'contactos',
        'com_cliente_documento' => 'documentos',
        'com_rel_prospecto_cte' => 'prospectos',
    ];

    /** @var array<string, array<string, string>>|null */
    private ?array $relaciones = null;

    public function __construct(private readonly PDO $link)
    {
    }

    public function conteos(int $cliente): array
    {
        $conteos = array_fill_keys(array_values(self::RUBROS), 0);
        $conteos['otros'] = 0;
        $columnas = $parametros = [];
        $rubros = [];
        foreach ($this->relacionesCliente() as $tabla => $vinculos) {
            [$where, $valores] = $this->predicado($vinculos, $cliente);
            // El resultado usa aliases internos y no expone nombres de tablas.
            $alias = 'r' . count($columnas);
            $columnas[] = "(SELECT COUNT(*) FROM `$tabla` WHERE $where) AS $alias";
            array_push($parametros, ...$valores);
            $rubros[$alias] = self::RUBROS[$tabla] ?? 'otros';
        }
        $q = $this->link->prepare('SELECT ' . implode(', ', $columnas));
        $q->execute($parametros);
        foreach ($q->fetch(PDO::FETCH_ASSOC) as $alias => $cuenta) {
            $conteos[$rubros[$alias]] += (int)$cuenta;
        }
        return $conteos;
    }

    public function tieneVinculos(int $cliente): bool
    {
        foreach ($this->relacionesCliente() as $tabla => $vinculos) {
            [$where, $valores] = $this->predicado($vinculos, $cliente);
            if ($this->existe($tabla, $where, $valores)) {
                return true;
            }
        }
        return false;
    }

    public function correoVinculado(int $correo): bool
    {
        $relaciones = $this->relaciones();
        foreach (['fc_email', 'fc_email_nc', 'fc_email_cp', 'fc_receptor_email'] as $tabla) {
            $this->exigeRelacion($relaciones, $tabla, 'com_email_cte_id', self::CORREO);
        }
        foreach ($relaciones as $tabla => $vinculos) {
            // El modelo nativo mantiene esta asociación técnica y conserva el receptor.
            if ($tabla === 'fc_receptor_email') {
                continue;
            }
            foreach (array_keys($vinculos, self::CORREO, true) as $columna) {
                if ($this->existe($tabla, "`$columna`=?", [$correo])) {
                    return true;
                }
            }
        }
        return false;
    }

    private function relacionesCliente(): array
    {
        $relaciones = $this->relaciones();
        foreach (['com_sucursal', 'com_email_cte', 'com_cliente_documento', 'com_rel_prospecto_cte'] as $tabla) {
            $this->exigeRelacion($relaciones, $tabla, 'com_cliente_id', self::CLIENTE);
        }
        foreach (['fc_factura', 'fc_nota_credito', 'fc_complemento_pago'] as $tabla) {
            $this->exigeRelacion($relaciones, $tabla, 'com_sucursal_id', self::SUCURSAL);
        }
        return array_diff_key($relaciones, [self::CLIENTE => true]);
    }

    private function exigeRelacion(array $relaciones, string $tabla, string $columna, string $destino): void
    {
        if (($relaciones[$tabla][$columna] ?? null) !== $destino) {
            throw new _cliente_error_api('No se pudo verificar la integridad de las relaciones del cliente', 503,
                'RELACIONES_NO_VERIFICADAS');
        }
    }

    private function relaciones(): array
    {
        if ($this->relaciones !== null) {
            return $this->relaciones;
        }
        // Se identifican claves foráneas y columnas convencionales de instalaciones históricas sin FK.
        $consulta = $this->link->query("SELECT c.TABLE_NAME AS tabla, c.COLUMN_NAME AS columna,
                   k.REFERENCED_TABLE_NAME AS destino
            FROM information_schema.COLUMNS c
            JOIN information_schema.TABLES t ON t.TABLE_SCHEMA=c.TABLE_SCHEMA
                 AND t.TABLE_NAME=c.TABLE_NAME AND t.TABLE_TYPE='BASE TABLE'
            LEFT JOIN information_schema.KEY_COLUMN_USAGE k ON k.TABLE_SCHEMA=c.TABLE_SCHEMA
                 AND k.TABLE_NAME=c.TABLE_NAME AND k.COLUMN_NAME=c.COLUMN_NAME
                 AND k.REFERENCED_TABLE_SCHEMA=c.TABLE_SCHEMA AND k.REFERENCED_COLUMN_NAME='id'
                 AND k.REFERENCED_TABLE_NAME IN ('com_cliente','com_sucursal','com_email_cte')
            WHERE c.TABLE_SCHEMA=DATABASE() AND (k.REFERENCED_TABLE_NAME IS NOT NULL
                OR c.COLUMN_NAME IN ('com_cliente_id','com_sucursal_id','com_email_cte_id'))
            ORDER BY c.TABLE_NAME,c.COLUMN_NAME");
        $relaciones = [];
        foreach ($consulta->fetchAll(PDO::FETCH_ASSOC) as $fila) {
            $tabla = $fila['tabla'];
            $columna = $fila['columna'];
            if (!preg_match('/\A[a-zA-Z0-9_]+\z/', $tabla) || !preg_match('/\A[a-zA-Z0-9_]+\z/', $columna)) {
                throw new _cliente_error_api('La base contiene relaciones de cliente que requieren revisión', 503,
                    'RELACIONES_NO_VERIFICADAS');
            }
            $relaciones[$tabla][$columna] = $fila['destino'] ?? substr($columna, 0, -3);
        }
        return $this->relaciones = $relaciones;
    }

    private function predicado(array $vinculos, int $cliente): array
    {
        $partes = $valores = [];
        foreach ($vinculos as $columna => $destino) {
            $partes[] = match ($destino) {
                self::CLIENTE => "`$columna`=?",
                self::SUCURSAL => "`$columna` IN (SELECT id FROM com_sucursal WHERE com_cliente_id=?)",
                self::CORREO => "`$columna` IN (SELECT id FROM com_email_cte WHERE com_cliente_id=?)",
            };
            $valores[] = $cliente;
        }
        return [implode(' OR ', $partes), $valores];
    }

    private function existe(string $tabla, string $where, array $valores): bool
    {
        $q = $this->link->prepare("SELECT 1 FROM `$tabla` WHERE $where LIMIT 1 FOR UPDATE");
        $q->execute($valores);
        return (bool)$q->fetchColumn();
    }
}
