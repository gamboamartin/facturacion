<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use PDO;

final class _cliente_catalogos_api
{
    private const TABLAS = [
        'tipos-cliente' => 'com_tipo_cliente', 'tipos-persona' => 'cat_sat_tipo_persona',
        'regimenes-fiscales' => 'cat_sat_regimen_fiscal', 'usos-cfdi' => 'cat_sat_uso_cfdi',
        'monedas' => 'cat_sat_moneda', 'formas-pago' => 'cat_sat_forma_pago',
        'metodos-pago' => 'cat_sat_metodo_pago', 'tipos-comprobante' => 'cat_sat_tipo_de_comprobante',
        'paises' => 'dp_pais', 'estados' => 'dp_estado', 'municipios' => 'dp_municipio',
        'colonias' => 'dp_colonia', 'codigos-postales' => 'dp_cp',
    ];
    private const DEPENDENCIAS = [
        'regimenes-fiscales' => ['tipo_persona_id'],
        'usos-cfdi' => ['regimen_fiscal_id'],
        'estados' => ['pais_id'],
        'municipios' => ['estado_id'],
        'colonias' => ['cp'],
        'codigos-postales' => ['cp', 'municipio_id'],
    ];
    private const UBICACION = " JOIN dp_municipio m ON m.id=t.dp_municipio_id AND m.status='activo'
        JOIN dp_estado e ON e.id=m.dp_estado_id AND e.status='activo'
        JOIN dp_pais p ON p.id=e.dp_pais_id AND p.status='activo'";

    public function __construct(private readonly PDO $link, private readonly int $grupo, private readonly int $usuario)
    {
    }

    public function catalogo(string $catalogo, array $datos): array
    {
        $this->autoriza();
        if (!isset(self::TABLAS[$catalogo])) {
            throw new _cliente_error_api('Catálogo no disponible.', 404, 'CATALOGO_NO_ENCONTRADO');
        }
        $permitidos = ['q', 'limite', 'offset', ...(self::DEPENDENCIAS[$catalogo] ?? [])];
        if (array_diff(array_keys($datos), $permitidos)) {
            throw new _cliente_error_api('Filtro no permitido para este catálogo.', 400, 'FILTRO_INVALIDO');
        }
        if ($catalogo === 'codigos-postales' && array_key_exists('cp', $datos)) {
            return $this->direccionPorCp($datos);
        }

        return $this->pagina($catalogo, $datos);
    }

    private function pagina(string $catalogo, array $datos): array
    {
        [$limite, $offset] = _catalogo_facturacion_api::pagina($datos);
        [$where, $parametros, $advertencias] = $this->filtros($catalogo, $datos);
        $tabla = self::TABLAS[$catalogo];
        $sql = "SELECT t.id,t.codigo,t.descripcion FROM $tabla t WHERE t.status='activo'"
            . implode('', $where) . ' ORDER BY t.descripcion,t.id LIMIT ' . ($limite + 1) . ' OFFSET ' . $offset;
        $registros = array_map(self::identidad(...), $this->filas($sql, $parametros));
        $resultado = ['exito' => true, 'registros' => array_slice($registros, 0, $limite), 'limite' => $limite,
            'offset' => $offset, 'siguiente' => count($registros) > $limite ? $offset + $limite : null];
        if ($advertencias) {
            $resultado['advertencias'] = $advertencias;
        }
        return $resultado;
    }

    private function filtros(string $catalogo, array $datos): array
    {
        $where = $parametros = $avisos = [];
        foreach ($datos as $clave => $valor) {
            if ($clave === 'regimen_fiscal_id' && $catalogo === 'usos-cfdi') {
                $this->compruebaRegimen($valor);
                $avisos[] = ['codigo' => 'SIN_RELACION_USO_REGIMEN',
                    'mensaje' => 'El catálogo nativo de usos CFDI no define una relación directa con el régimen.'];
                continue;
            }
            [$sql, $valores] = self::filtro($clave, $valor);
            $where[] = $sql;
            array_push($parametros, ...$valores);
        }
        return [$where, $parametros, $avisos];
    }

    private static function filtro(string $clave, mixed $valor): array
    {
        return match ($clave) {
            'q' => self::busqueda($valor),
            'tipo_persona_id' => [" AND EXISTS (SELECT 1 FROM cat_sat_conf_reg_tp conf
                JOIN cat_sat_tipo_persona tp ON tp.id=conf.cat_sat_tipo_persona_id AND tp.status='activo'
                WHERE conf.cat_sat_regimen_fiscal_id=t.id AND tp.id=? AND conf.status='activo')",
                [_cliente_lectura_api::id($valor)]],
            'pais_id' => [' AND t.dp_pais_id=?', [_cliente_lectura_api::id($valor)]],
            'estado_id' => [' AND t.dp_estado_id=?', [_cliente_lectura_api::id($valor)]],
            'municipio_id' => [' AND t.dp_municipio_id=?', [_cliente_lectura_api::id($valor)]],
            'cp' => [" AND EXISTS (SELECT 1 FROM dp_colonia_postal cp JOIN dp_cp codigo ON codigo.id=cp.dp_cp_id
                WHERE cp.dp_colonia_id=t.id AND codigo.descripcion=? AND cp.status='activo'
                AND codigo.status='activo')", [self::cp($valor)]],
            default => ['', []],
        };
    }

    private static function busqueda(mixed $valor): array
    {
        $patron = _cliente_lectura_api::contiene(_cliente_lectura_api::texto($valor));
        return [" AND (t.codigo LIKE ? ESCAPE '!' OR t.descripcion LIKE ? ESCAPE '!')", [$patron, $patron]];
    }

    private function compruebaRegimen(mixed $valor): void
    {
        if (!$this->filas("SELECT 1 FROM cat_sat_regimen_fiscal WHERE id=? AND status='activo'",
            [_cliente_lectura_api::id($valor)])) {
            throw new _cliente_error_api('Régimen fiscal no disponible.', 422, 'REGIMEN_FISCAL_INVALIDO');
        }
    }

    private function direccionPorCp(array $datos): array
    {
        $cp = self::cp($datos['cp']);
        $parametros = [$cp];
        $where = '';
        if (array_key_exists('municipio_id', $datos)) {
            $where = ' AND m.id=?';
            $parametros[] = _cliente_lectura_api::id($datos['municipio_id']);
        }
        if (array_intersect(['q','limite','offset'], array_keys($datos))) {
            throw new _cliente_error_api('La resolución exacta de CP devuelve todas las ubicaciones.', 400,
                'FILTRO_INVALIDO');
        }
        $sql = "SELECT t.id,t.codigo,t.descripcion,m.id municipio_id,m.codigo municipio_codigo,
            m.descripcion municipio_descripcion,e.id estado_id,e.codigo estado_codigo,
            e.descripcion estado_descripcion,p.id pais_id,p.codigo pais_codigo,p.descripcion pais_descripcion
            FROM dp_cp t" . self::UBICACION . " WHERE t.status='activo' AND t.descripcion=?"
            . $where . ' ORDER BY t.id';
        $filas = $this->filas($sql, $parametros);
        $paises = $estados = $municipios = $codigos = [];
        foreach ($filas as $fila) {
            $paises[$fila['pais_id']] = self::identidad($fila, 'pais_');
            $estados[$fila['estado_id']] = self::identidad($fila, 'estado_') + ['pais_id'=>(int)$fila['pais_id']];
            $municipios[$fila['municipio_id']] = self::identidad($fila, 'municipio_')
                + ['estado_id'=>(int)$fila['estado_id'], 'pais_id'=>(int)$fila['pais_id']];
            $codigos[] = self::identidad($fila) + ['municipio_id'=>(int)$fila['municipio_id']];
        }
        $colonias = $this->coloniasPorCp($cp, $where, $parametros);
        return ['exito' => true, 'cp' => $cp, 'pais' => self::unico($paises), 'estado' => self::unico($estados),
            'paises' => array_values($paises), 'estados' => array_values($estados), 'municipios' => array_values($municipios),
            'colonias' => $colonias, 'registros' => $codigos, 'offset' => 0, 'siguiente' => null];
    }

    private function coloniasPorCp(string $cp, string $where, array $params): array
    {
        $sql = "SELECT col.id,col.codigo,col.descripcion,b.id colonia_postal_id,b.dp_cp_id,m.id municipio_id
            FROM dp_cp t" . self::UBICACION . "
            JOIN dp_colonia_postal b ON b.dp_cp_id=t.id AND b.status='activo'
            JOIN dp_colonia col ON col.id=b.dp_colonia_id AND col.status='activo'
            WHERE t.status='activo' AND t.descripcion=?" . $where . ' ORDER BY col.descripcion,col.id,b.id';
        return array_map(static fn(array $fila): array => self::identidad($fila) + ['cp'=>$cp,
            'colonia_postal_id'=>(int)$fila['colonia_postal_id'], 'dp_cp_id'=>(int)$fila['dp_cp_id'],
            'municipio_id'=>(int)$fila['municipio_id']], $this->filas($sql, $params));
    }

    private static function cp(mixed $valor): string
    {
        if (!is_string($valor) || preg_match('/\A[0-9]{5}\z/', $valor) !== 1) {
            throw new _cliente_error_api('El código postal debe contener cinco dígitos.', 400, 'CODIGO_POSTAL_INVALIDO');
        }
        return $valor;
    }

    private static function unico(array $valores): ?array
    {
        return count($valores) === 1 ? reset($valores) : null;
    }

    private static function identidad(array $fila, string $prefijo = ''): array
    {
        return ['id' => (int)$fila[$prefijo . 'id'], 'codigo' => (string)$fila[$prefijo . 'codigo'],
            'descripcion' => (string)$fila[$prefijo . 'descripcion']];
    }

    private function autoriza(): void
    {
        $permiso = new _permiso_accion_api($this->link);
        if ($this->usuario > 0 && ($permiso->permite($this->grupo, 'com_cliente', 'lista')
            || $permiso->permite($this->grupo, 'com_cliente', 'alta_bd')
            || $permiso->permite($this->grupo, 'com_cliente', 'modifica_bd'))) {
            return;
        }
        throw new _cliente_error_api('Sin permiso para consultar catálogos de clientes.', 403, 'PERMISO_DENEGADO');
    }

    private function filas(string $sql, array $parametros): array
    {
        $q = $this->link->prepare($sql);
        $q->execute($parametros);
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }
}
