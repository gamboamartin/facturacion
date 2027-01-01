<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use PDO;

/** Traduce únicamente claves públicas de la instalación. Nunca elige entre coincidencias. */
final class _cliente_excel_catalogos
{
    private const TABLAS = [
        'tipo_persona'=>'cat_sat_tipo_persona', 'tipo_cliente'=>'com_tipo_cliente',
        'regimen_fiscal'=>'cat_sat_regimen_fiscal', 'moneda'=>'cat_sat_moneda',
        'forma_pago'=>'cat_sat_forma_pago', 'metodo_pago'=>'cat_sat_metodo_pago',
        'uso_cfdi'=>'cat_sat_uso_cfdi', 'tipo_comprobante'=>'cat_sat_tipo_de_comprobante',
    ];
    private array $opciones = [];
    private array $etiquetas = [];
    private array $domicilios = [];

    public function __construct(PDO $db, array $filas)
    {
        foreach (self::TABLAS as $campo=>$tabla) {
            $q = $db->query("SELECT id,codigo,descripcion FROM $tabla WHERE status='activo'");
            foreach ($q as $fila) {
                $id = (int)$fila['id'];
                $this->etiquetas[$tabla.'_id'][$id] = $fila['codigo'].' · '.$fila['descripcion'];
                $this->opciones[$campo][self::clave($fila['codigo'])][$id] = $id;
                if (in_array($campo, ['tipo_persona','tipo_cliente'], true)) {
                    $this->opciones[$campo][self::clave($fila['descripcion'])][$id] = $id;
                }
            }
        }
        $this->domicilios($db, array_unique(array_column($filas, 'cp')));
    }

    private static function clave(string $texto): string
    {
        return mb_strtoupper(trim($texto));
    }

    private function domicilios(PDO $db, array $cp): void
    {
        if (!$cp) return;
        $marcas = implode(',', array_fill(0, count($cp), '?'));
        $q = $db->prepare("SELECT p.descripcion cp,m.id municipio_id,m.descripcion municipio,
                c.descripcion colonia,ca.descripcion calle,r.id referencia
            FROM dp_cp p JOIN dp_municipio m ON m.id=p.dp_municipio_id AND m.status='activo'
            LEFT JOIN dp_colonia_postal x ON x.dp_cp_id=p.id AND x.status='activo'
            LEFT JOIN dp_colonia c ON c.id=x.dp_colonia_id AND c.status='activo'
            LEFT JOIN dp_calle_pertenece r ON r.dp_colonia_postal_id=x.id AND r.status='activo'
            LEFT JOIN dp_calle ca ON ca.id=r.dp_calle_id AND ca.status='activo'
            WHERE p.status='activo' AND p.descripcion IN ($marcas)");
        $q->execute(array_values($cp));
        foreach ($q as $fila) {
            $this->domicilios[$fila['cp']][self::clave($fila['municipio'])][(int)$fila['municipio_id']]
                [self::clave($fila['colonia'] ?? '')][self::clave($fila['calle'] ?? '')][] = (int)$fila['referencia'];
        }
    }

    public function resolver(array $fila, array &$errores): array
    {
        $datos = array_intersect_key($fila, array_flip(['rfc','razon_social','telefono','cp','colonia',
            'calle','numero_exterior','numero_interior']));
        foreach (self::TABLAS as $campo=>$tabla) {
            if ($fila[$campo] === '') continue;
            $clave = self::clave($fila[$campo]);
            if ($campo === 'tipo_persona') {
                $clave = match ($clave) {
                    'FÍSICA','FISICA'=>'PF', 'MORAL'=>'PM', default=>$clave,
                };
            }
            $ids = $this->opciones[$campo][$clave] ?? [];
            if (count($ids) !== 1) {
                $errores[$campo] = count($ids) ? 'Hay varias coincidencias en el catálogo.' : 'La clave no existe o está inactiva.';
                continue;
            }
            $datos[$tabla.'_id'] = reset($ids);
        }
        $this->direccion($fila, $datos, $errores);
        return $datos;
    }

    private function direccion(array $fila, array &$datos, array &$errores): void
    {
        $municipios = $this->domicilios[$fila['cp']][self::clave($fila['municipio'])] ?? [];
        if (count($municipios) !== 1) {
            $errores['municipio'] = $municipios ? 'El municipio es ambiguo.' : 'El municipio no corresponde al código postal.';
            return;
        }
        $datos['dp_municipio_id'] = array_key_first($municipios);
        $colonias = reset($municipios);
        $calles = $colonias[self::clave($fila['colonia'])] ?? [];
        if (!$calles) {
            $errores['colonia'] = 'La colonia no corresponde al código postal.';
            return;
        }
        $referencias = $calles[self::clave($fila['calle'])] ?? [];
        if (count($referencias) !== 1 || !$referencias[0]) {
            $errores['calle'] = count($referencias) > 1 ? 'La calle tiene más de una referencia.' : 'Falta la referencia de calle en el catálogo.';
            return;
        }
        $datos['dp_calle_pertenece_id'] = $referencias[0];
    }

    public function predeterminados(array $valores): array
    {
        $resultado = [];
        foreach (self::TABLAS as $campo=>$tabla) {
            $id = $valores[$tabla.'_id'] ?? null;
            if ($id !== null) $resultado[_cliente_excel::COLUMNAS[$campo]] = $this->etiquetas[$tabla.'_id'][$id];
        }
        return $resultado;
    }

    public static function campo(string $nombre): string
    {
        $mapa = array_flip(array_map(static fn($tabla)=>$tabla.'_id', self::TABLAS));
        return $mapa[$nombre] ?? match ($nombre) {
            'dp_municipio_id'=>'municipio', 'dp_calle_pertenece_id'=>'calle', default=>$nombre,
        };
    }
}
