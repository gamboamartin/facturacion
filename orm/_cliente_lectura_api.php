<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use PDO;
use PDOStatement;

final class _cliente_lectura_api
{
    private const CAMPOS = [
        'id', 'codigo', 'rfc', 'razon_social', 'telefono', 'cp', 'calle', 'colonia',
        'numero_interior', 'numero_exterior', 'status', 'fecha_alta', 'fecha_update',
        'dp_municipio_id', 'com_tipo_cliente_id', 'cat_sat_regimen_fiscal_id', 'cat_sat_tipo_persona_id',
        'cat_sat_uso_cfdi_id', 'cat_sat_moneda_id', 'cat_sat_forma_pago_id',
        'cat_sat_metodo_pago_id', 'cat_sat_tipo_de_comprobante_id',
    ];
    private const CATALOGOS = [
        'tipo_cliente' => 'com_tipo_cliente', 'regimen_fiscal' => 'cat_sat_regimen_fiscal',
        'tipo_persona' => 'cat_sat_tipo_persona', 'uso_cfdi' => 'cat_sat_uso_cfdi',
        'moneda' => 'cat_sat_moneda', 'forma_pago' => 'cat_sat_forma_pago',
        'metodo_pago' => 'cat_sat_metodo_pago', 'tipo_comprobante' => 'cat_sat_tipo_de_comprobante',
        'municipio' => 'dp_municipio', 'estado' => 'dp_estado', 'pais' => 'dp_pais',
    ];
    private const EXACTOS = ['rfc' => 'c.rfc', 'cp' => 'c.cp', 'status' => 'c.status'];
    private const PARCIALES = [
        'codigo' => 'c.codigo', 'razon_social' => 'c.razon_social', 'nombre_comercial' => 'c.nombre_comercial',
        'telefono' => 'c.telefono', 'calle' => 'c.calle', 'colonia' => 'c.colonia',
    ];
    private const IDS = [
        'id' => 'c.id', 'dp_municipio_id' => 'c.dp_municipio_id', 'estado_id' => 'm.dp_estado_id',
        'pais_id' => 'e.dp_pais_id', 'com_tipo_cliente_id' => 'c.com_tipo_cliente_id',
        'cat_sat_regimen_fiscal_id' => 'c.cat_sat_regimen_fiscal_id',
        'cat_sat_tipo_persona_id' => 'c.cat_sat_tipo_persona_id', 'cat_sat_uso_cfdi_id' => 'c.cat_sat_uso_cfdi_id',
    ];
    private const FECHAS = [
        'fecha_alta_desde' => 'c.fecha_alta >= ?', 'fecha_alta_hasta' => 'c.fecha_alta < DATE_ADD(?, INTERVAL 1 DAY)',
        'fecha_modificacion_desde' => 'c.fecha_update >= ?',
        'fecha_modificacion_hasta' => 'c.fecha_update < DATE_ADD(?, INTERVAL 1 DAY)',
    ];
    private const ORDEN = [
        'id_asc' => 'c.id ASC', 'id_desc' => 'c.id DESC',
        'nombre_asc' => 'c.razon_social ASC, c.id ASC', 'nombre_desc' => 'c.razon_social DESC, c.id DESC',
        'fecha_asc' => 'c.fecha_alta ASC, c.id ASC', 'fecha_desc' => 'c.fecha_alta DESC, c.id DESC',
    ];
    private const GEOGRAFIA = ' LEFT JOIN dp_municipio m ON m.id=c.dp_municipio_id
        LEFT JOIN dp_estado e ON e.id=m.dp_estado_id LEFT JOIN dp_pais p ON p.id=e.dp_pais_id';

    private readonly _permiso_accion_api $permisos;
    private ?bool $nombreComercial = null;

    public function __construct(private readonly PDO $link, private readonly int $grupo, private readonly int $usuario)
    {
        $this->permisos = new _permiso_accion_api($link);
    }

    public function lista(array $datos): array
    {
        $this->exigeLista();
        [$limite, $offset] = _catalogo_facturacion_api::pagina($datos);
        $orden = $datos['orden'] ?? 'id_asc';
        if (!is_string($orden) || !isset(self::ORDEN[$orden])) {
            throw new _cliente_error_api('Ordenamiento no válido.', 400, 'FILTRO_INVALIDO');
        }
        [$condiciones, $parametros] = $this->alcance();
        foreach ($datos as $clave => $valor) {
            if (in_array($clave, ['limite', 'offset', 'orden'], true)) {
                continue;
            }
            [$predicado, $valores] = $this->filtro((string)$clave, $valor);
            $condiciones[] = $predicado;
            array_push($parametros, ...$valores);
        }
        $campos = 'c.' . implode(',c.', self::CAMPOS);
        if ($this->tieneNombreComercial()) {
            $campos .= ',c.nombre_comercial';
        }
        $join = array_key_exists('estado_id', $datos) || array_key_exists('pais_id', $datos) ? self::GEOGRAFIA : '';
        $sql = 'SELECT ' . $campos . ' FROM com_cliente c' . $join . self::where($condiciones)
            . ' ORDER BY ' . self::ORDEN[$orden] . ' LIMIT ' . ($limite + 1) . ' OFFSET ' . $offset;
        $filas = $this->consulta($sql, $parametros)->fetchAll(PDO::FETCH_ASSOC);

        return ['exito' => true, 'registros' => array_map(self::presenta(...), array_slice($filas, 0, $limite)),
            'limite' => $limite, 'offset' => $offset, 'siguiente' => count($filas) > $limite ? $offset + $limite : null];
    }

    public function detalle(int $id): array
    {
        $this->exigeLista();
        $fila = $this->registroVisible($id);
        $registro = self::presenta($fila);
        $registro += $this->relaciones($id);
        $registro['correos'] = $this->escritura()->permiteCorreo('GET') ? $this->correosActivos($id) : [];
        $registro['version'] = _cliente_version_api::desde($fila, $this->link);

        return ['exito' => true, 'registro' => $registro, 'acciones_disponibles' => $this->acciones($registro)];
    }

    /** El llamador debe comprobar el permiso de la operación antes de solicitar la fila. */
    public function registroVisible(int $id, bool $bloquea = false): array
    {
        [$condiciones, $parametros] = $this->alcance();
        $condiciones[] = 'c.id=?';
        $parametros[] = $id;
        $sql = 'SELECT c.* FROM com_cliente c' . self::where($condiciones) . ($bloquea ? ' FOR UPDATE' : '');
        $fila = $this->consulta($sql, $parametros)->fetch(PDO::FETCH_ASSOC);
        if (!is_array($fila)) {
            throw new _cliente_error_api('Cliente no encontrado.', 404, 'CLIENTE_NO_ENCONTRADO');
        }
        return $fila;
    }

    /** Las coincidencias son visibles para el consumidor. La decisión de duplicidad es independiente. */
    public function duplicados(string $rfc, ?int $excluir = null): array
    {
        if (!$this->permite('lista')) {
            return [];
        }
        [$condiciones, $parametros] = $this->alcance();
        $condiciones[] = 'c.rfc=?';
        $parametros[] = $rfc;
        if ($excluir !== null) {
            $condiciones[] = 'c.id<>?';
            $parametros[] = $excluir;
        }
        $filas = $this->consulta('SELECT c.id,c.razon_social,c.status FROM com_cliente c'
            . self::where($condiciones) . ' ORDER BY c.id LIMIT 25', $parametros)->fetchAll(PDO::FETCH_ASSOC);
        return array_map(self::presenta(...), $filas);
    }

    private function alcance(): array
    {
        $autorizado = $this->consulta("SELECT g.* FROM adm_usuario u JOIN adm_grupo g ON g.id=u.adm_grupo_id
            WHERE u.id=? AND g.id=? AND u.status='activo' AND g.status='activo'", [$this->usuario, $this->grupo])
            ->fetch(PDO::FETCH_ASSOC);
        if (!$autorizado) {
            throw new _cliente_error_api('La sesión ya no está autorizada.', 401, 'SESION_INVALIDA');
        }
        if (($autorizado['root'] ?? '') === 'activo' || ($autorizado['solo_mi_info'] ?? 'inactivo') === 'inactivo') {
            return [[], []];
        }
        return [['EXISTS (SELECT 1 FROM com_contacto contacto JOIN com_contacto_user permiso
            ON permiso.com_contacto_id=contacto.id WHERE contacto.com_cliente_id=c.id AND permiso.adm_usuario_id=?)'],
            [$this->usuario]];
    }

    private function filtro(string $clave, mixed $valor): array
    {
        if (isset(self::IDS[$clave])) {
            return [self::IDS[$clave] . '=?', [self::id($valor)]];
        }
        if (isset(self::FECHAS[$clave])) {
            return [self::FECHAS[$clave], [self::fecha($valor)]];
        }
        $texto = self::texto($valor);
        if (isset(self::EXACTOS[$clave])) {
            return [self::EXACTOS[$clave] . '=?', [self::exacto($clave, $texto)]];
        }
        if (isset(self::PARCIALES[$clave])) {
            return $this->parcial($clave, $texto);
        }
        return match ($clave) {
            'rfc_prefijo' => self::prefijo($texto),
            'correo' => $this->correo($texto),
            'q' => $this->general($texto),
            default => throw new _cliente_error_api('Filtro desconocido.', 400, 'FILTRO_INVALIDO'),
        };
    }

    private function parcial(string $clave, string $texto): array
    {
        if ($clave === 'nombre_comercial' && !$this->tieneNombreComercial()) {
            return ['1=0', []];
        }
        return [self::PARCIALES[$clave] . " LIKE ? ESCAPE '!'", [self::contiene($texto)]];
    }

    private function general(string $texto): array
    {
        $columnas = ['c.rfc', 'c.razon_social', 'c.codigo', 'c.telefono'];
        if ($this->tieneNombreComercial()) {
            $columnas[] = 'c.nombre_comercial';
        }
        $predicados = array_map(static fn(string $campo): string => "$campo LIKE ? ESCAPE '!'", $columnas);
        $valores = array_fill(0, count($columnas), self::contiene($texto));
        if ($this->escritura()->permiteCorreo('GET')) {
            [$correo, $params] = self::filtroCorreo($texto);
            $predicados[] = $correo;
            array_push($valores, ...$params);
        }
        return ['(' . implode(' OR ', $predicados) . ')', $valores];
    }

    private function correo(string $texto): array
    {
        if (!$this->escritura()->permiteCorreo('GET')) {
            throw new _cliente_error_api('Sin permiso para consultar correos del cliente.', 403, 'PERMISO_DENEGADO');
        }
        return self::filtroCorreo($texto);
    }

    private static function filtroCorreo(string $texto): array
    {
        return ["EXISTS (SELECT 1 FROM com_email_cte ce WHERE ce.com_cliente_id=c.id
            AND ce.status='activo' AND ce.descripcion LIKE ? ESCAPE '!')", [self::contiene($texto)]];
    }

    private function relaciones(int $id): array
    {
        $columnas = [];
        $joins = self::GEOGRAFIA;
        $geografia = ['municipio' => 'm', 'estado' => 'e', 'pais' => 'p'];
        foreach (self::CATALOGOS as $campo => $tabla) {
            $alias = $geografia[$campo] ?? $campo;
            if (!isset($geografia[$campo])) {
                $joins .= " LEFT JOIN $tabla $alias ON $alias.id=c.{$tabla}_id";
            }
            foreach (['id','codigo','descripcion'] as $parte) {
                $columnas[] = "$alias.$parte AS {$campo}_$parte";
            }
        }
        $fila = $this->consulta('SELECT ' . implode(',', $columnas) . ' FROM com_cliente c' . $joins
            . ' WHERE c.id=?', [$id])->fetch(PDO::FETCH_ASSOC) ?: [];
        $salida = [];
        foreach (self::CATALOGOS as $campo => $tabla) {
            $salida[$campo] = isset($fila[$campo . '_id']) ? [
                'id' => (int)$fila[$campo . '_id'], 'codigo' => $fila[$campo . '_codigo'],
                'descripcion' => $fila[$campo . '_descripcion'],
            ] : null;
            if (isset($geografia[$campo])) {
                $salida[$tabla . '_id'] = $salida[$campo]['id'] ?? null;
            }
        }
        return $salida;
    }

    private function correosActivos(int $id): array
    {
        $filas = $this->consulta("SELECT id,descripcion direccion,status,predeterminado FROM com_email_cte
            WHERE com_cliente_id=? AND status='activo' ORDER BY id", [$id])->fetchAll(PDO::FETCH_ASSOC);
        return array_map(_cliente_correos_api::dto(...), $filas);
    }

    private function acciones(array $registro): array
    {
        $activo = $registro['status'] === 'activo';
        $escritura = $this->escritura();
        $baja = $activo && $escritura->permiteEstado('inactivo');
        $elimina = $this->permite('elimina_bd');
        if ($elimina) {
            try {
                $impacto = $escritura->impacto($registro['id']);
                $elimina = $impacto['puede_eliminar'] ?? false;
            } catch (_cliente_error_api $error) {
                if ($error->codigo !== 'RELACIONES_NO_VERIFICADAS') throw $error;
                $elimina = false;
            }
        }
        return ['consultar' => true, 'modificar' => $this->permite('modifica_bd'), 'desactivar' => $baja,
            'reactivar' => !$activo && $escritura->permiteEstado('activo'), 'eliminar' => $elimina];
    }

    private function escritura(): _cliente_escritura_api
    {
        return new _cliente_escritura_api($this->link, $this->grupo, $this->usuario);
    }

    private function tieneNombreComercial(): bool
    {
        return $this->nombreComercial ??= (bool)$this->consulta("SELECT 1 FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='com_cliente' AND COLUMN_NAME='nombre_comercial'")
            ->fetchColumn();
    }

    private function permite(string $accion): bool
    {
        return $this->permisos->permite($this->grupo, 'com_cliente', $accion);
    }

    private function exigeLista(): void
    {
        if (!$this->permite('lista')) {
            throw new _cliente_error_api('Sin permiso para consultar clientes.', 403, 'PERMISO_DENEGADO');
        }
    }

    private function consulta(string $sql, array $parametros = []): PDOStatement
    {
        $consulta = $this->link->prepare($sql);
        $consulta->execute($parametros);
        return $consulta;
    }

    private static function presenta(array $fila): array
    {
        $resultado = array_intersect_key($fila, array_fill_keys([...self::CAMPOS, 'nombre_comercial'], true));
        $resultado['id'] = (int)$fila['id'];
        if (array_key_exists('fecha_update', $resultado)) {
            $resultado['fecha_modificacion'] = $resultado['fecha_update'];
        }
        return $resultado;
    }

    private static function where(array $condiciones): string
    {
        return $condiciones ? ' WHERE ' . implode(' AND ', $condiciones) : '';
    }

    public static function id(mixed $valor): int
    {
        $id = (is_int($valor) || is_string($valor))
            ? filter_var($valor, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
        if ($id === false) {
            throw new _cliente_error_api('Identificador de filtro no válido.', 400, 'FILTRO_INVALIDO');
        }
        return $id;
    }

    public static function texto(mixed $valor): string
    {
        if (!is_string($valor) || !mb_check_encoding($valor, 'UTF-8') || str_contains($valor, "\0")
            || trim($valor) === '' || mb_strlen($valor) > 200) {
            throw new _cliente_error_api('Valor de filtro no válido.', 400, 'FILTRO_INVALIDO');
        }
        return trim($valor);
    }

    public static function contiene(string $texto): string
    {
        return '%' . self::escapaLike($texto) . '%';
    }

    private static function escapaLike(string $texto): string
    {
        return strtr($texto, ['!' => '!!', '%' => '!%', '_' => '!_']);
    }

    private static function prefijo(string $texto): array
    {
        $texto = mb_strtoupper($texto);
        if (preg_match('/\A[A-ZÑ&0-9]{1,13}\z/u', $texto) !== 1) {
            throw new _cliente_error_api('Prefijo de RFC no válido.', 400, 'FILTRO_INVALIDO');
        }
        return ["c.rfc LIKE ? ESCAPE '!'", [self::escapaLike($texto) . '%']];
    }

    private static function exacto(string $clave, string $texto): string
    {
        if ($clave === 'rfc') {
            $texto = mb_strtoupper($texto);
            if (preg_match('/\A[A-ZÑ&]{3,4}[0-9]{6}[A-Z0-9]{3}\z/u', $texto) !== 1) {
                throw new _cliente_error_api('RFC de búsqueda no válido.', 400, 'FILTRO_INVALIDO');
            }
        }
        if ($clave === 'status' && !in_array($texto, ['activo', 'inactivo'], true)) {
            throw new _cliente_error_api('Estado de búsqueda no válido.', 400, 'FILTRO_INVALIDO');
        }
        return $texto;
    }

    private static function fecha(mixed $valor): string
    {
        if (!is_string($valor) || preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $valor, $partes) !== 1
            || !checkdate((int)$partes[2], (int)$partes[3], (int)$partes[1])) {
            throw new _cliente_error_api('Usa el formato AAAA-MM-DD para las fechas.', 400, 'FILTRO_INVALIDO');
        }
        return $valor;
    }
}
