<?php
declare(strict_types=1);

namespace gamboamartin\errores {
    final class errores
    {
        public static bool $error = false;
        public function error(string $mensaje, mixed $data): array
        {
            self::$error = true;
            return ['error' => true, 'mensaje' => $mensaje, 'data' => $data];
        }
    }
}

namespace Pruebas\TimbradoGuardia {
    require_once RAIZ_REPOSITORIO_PRUEBAS.'/orm/_timbrado_historial.php';
    require_once RAIZ_REPOSITORIO_PRUEBAS.'/orm/_timbrado_evidencia.php';
    use PDO;
    use PDOException;
    use PDOStatement;
    use RuntimeException;

    /** Almacén efímero en memoria: no abre conexiones ni llama PAC. */
    final class Conexion extends PDO
    {
        public array $facturas = [1 => ['id' => 1, 'fc_csd_id' => 7, 'folio_fiscal' => '']];
        public array $sellos = [];
        public array $borradores_descartados = [];
        public array $intentos = [];
        public array $consultas = [];
        public array $liberados = [];
        public bool $transaccion = false;
        public int $auto = 1;
        public bool $esquema = true;
        public bool $esquema_historial = true;
        public bool $fallar_historial = false;
        public array $historial = [];
        public bool $factura_ocupada = false;
        public bool $csd_ocupado = false;
        public bool $fallar_envio = false;
        public bool $permiso_excepcion = true;
        public int $motores_excepcion = 8;
        public bool $fallar_commit = false;
        public bool $fallar_cas_excepcion = false;
        public int $fallar_historial_numero = 0;
        private ?array $snapshot = null;
        private int $altas_historial_tx = 0;

        public function exec(string $statement): int|false
        {
            if ($statement !== 'SET TRANSACTION ISOLATION LEVEL SERIALIZABLE') throw new RuntimeException('SQL inesperado');
            $this->consultas[] = $statement; return 0;
        }
        public function beginTransaction(): bool
        {
            if ($this->transaccion) throw new RuntimeException('TX ya abierta');
            $this->snapshot = [$this->facturas, $this->sellos, $this->intentos, $this->historial];
            $this->altas_historial_tx = 0; $this->transaccion = true; return true;
        }
        public function commit(): bool
        {
            if ($this->fallar_commit) throw new PDOException('Fallo privado de commit');
            $this->transaccion = false; $this->snapshot = null; return true;
        }

        public function __construct() {}
        public function inTransaction(): bool { return $this->transaccion; }
        public function rollBack(): bool {
            if ($this->snapshot !== null) [$this->facturas, $this->sellos, $this->intentos, $this->historial] = $this->snapshot;
            $this->snapshot = null; $this->transaccion = false; return true;
        }
        public function prepare(string $query, array $options = []): PDOStatement|false
        {
            return new Sentencia($this, $query);
        }
        public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
        {
            $s = $this->prepare($query); $s->execute(); return $s;
        }
        public function ejecutar(string $sql, array $valores): array
        {
            $this->consultas[] = $sql;
            if (str_starts_with($sql, 'SELECT 1 FROM fc_emision_operacion_api')) {
                $encontrado = str_contains($sql,'factura_id=?')
                    ? in_array($valores[0],$this->borradores_descartados,true) : $this->borradores_descartados !== [];
                return [$encontrado ? [[1]] : [], 0];
            }
            if (str_starts_with($sql, 'SELECT 1 FROM information_schema.TABLES')) {
                return [$valores === ['fc_emision_operacion_api'] && $this->borradores_descartados !== [] ? [[1]] : [],0];
            }
            if ($sql === 'SELECT id FROM fc_factura WHERE id=? FOR UPDATE') {
                return [isset($this->facturas[$valores[0]]) ? [[$valores[0]]] : [],0];
            }
            if ($sql === 'SELECT DATABASE()') { return [[['base' => 'qa_ficticia']], 0]; }
            if ($sql === 'SELECT @@SESSION.autocommit') { return [[[$this->auto]], 0]; }
            if (str_starts_with($sql, 'SELECT COUNT(*) FROM information_schema.TABLES')) return [[[str_contains($sql, "('fc_timbrado_intento','fc_timbrado_historial')") ? (int)$this->esquema+(int)$this->esquema_historial : $this->motores_excepcion]],0];
            if (str_contains($sql, "TABLE_NAME='fc_prefactura_factura'")) { return [[], 0]; }
            if (str_contains($sql, "TABLE_NAME='fc_timbrado_historial'")) { return [$this->esquema_historial ? [['ENGINE' => 'InnoDB']] : [], 0]; }
            if (str_starts_with($sql, 'SELECT ENGINE FROM')) { return [$this->esquema ? [['ENGINE' => 'InnoDB']] : [], 0]; }
            if (str_contains($sql, 'WHERE 1=0')) { return [[], 0]; }
            if (str_starts_with($sql, 'SELECT GET_LOCK')) {
                $ocupado = str_starts_with($valores[0], 'fc_timbra_') ? $this->factura_ocupada : $this->csd_ocupado;
                return [[[$ocupado ? 0 : 1]], 0];
            }
            if (str_starts_with($sql, 'SELECT RELEASE_LOCK')) { $this->liberados[] = $valores[0]; return [[[1]], 0]; }
            if (str_starts_with($sql, 'SELECT id FROM fc_csd')) { return [$valores[0] === 7 ? [['id' => 7]] : [], 0]; }
            if (str_starts_with($sql, 'SELECT a.descripcion FROM adm_usuario')) {
                return [$this->permiso_excepcion ? [['descripcion'=>'lista'],['descripcion'=>'timbra_xml'],['descripcion'=>'autoriza_reintento']] : [],0];
            }
            if (str_starts_with($sql, 'SELECT folio,serie FROM fc_factura')) {
                return [isset($this->facturas[$valores[0]]) ? [['folio'=>$this->facturas[$valores[0]]['folio']??'A-000001','serie'=>$this->facturas[$valores[0]]['serie']??'A']] : [],0];
            }
            if (str_starts_with($sql, 'SELECT uuid,estado,codigo,evento FROM fc_timbrado_historial')) {
                return [array_values(array_filter($this->historial,static fn(array $f):bool=>$f['factura_id']===$valores[0])),0];
            }
            if (str_starts_with($sql, 'SELECT intento,estado,uuid,codigo,mensaje,xml_respuesta FROM')) {
                return [isset($this->intentos[$valores[0]]) ? [$this->intentos[$valores[0]]] : [],0];
            }
            if (str_starts_with($sql, "UPDATE fc_timbrado_intento SET estado='preparando',codigo='EXCEPCION_ADMIN'")) {
                [$mensaje,$id,$intento]=$valores;$f=$this->intentos[$id]??[];
                if($this->fallar_cas_excepcion||($f['intento']??'')!==$intento||($f['estado']??'')!=='revision_requerida'||($f['codigo']??'')!=='RESPUESTA_INCIERTA'||($f['uuid']??'')!==''||($f['xml_respuesta']??null)!==null)return[[],0];
                $this->intentos[$id]['estado']='preparando';$this->intentos[$id]['codigo']='EXCEPCION_ADMIN';$this->intentos[$id]['mensaje']=$mensaje;return[[],1];
            }
            if (str_starts_with($sql, 'SELECT id,fc_csd_id,folio_fiscal FROM')) {
                return [isset($this->facturas[$valores[0]]) ? [$this->facturas[$valores[0]]] : [], 0];
            }
            if (str_starts_with($sql, 'SELECT uuid FROM fc_cfdi_sellado')) {
                return [array_map(static fn ($uuid): array => ['uuid' => $uuid], $this->sellos[$valores[0]] ?? []), 0];
            }
            if (str_starts_with($sql, 'SELECT intento,estado,uuid,codigo,mensaje FROM')) {
                return [isset($this->intentos[$valores[0]]) ? [$this->intentos[$valores[0]]] : [], 0];
            }
            if (str_starts_with($sql, 'INSERT INTO fc_timbrado_historial ')) {
                if ($this->fallar_historial || ($this->transaccion && ++$this->altas_historial_tx === $this->fallar_historial_numero)) { throw new PDOException('No se puede insertar auditoría ficticia'); }
                $fila = array_combine(['factura_id','intento','evento','estado','uuid','codigo','mensaje','confirmado_no_emitido','codigo_pac','huella_respuesta','usuario_id'], $valores);
                $fila['id'] = count($this->historial) + 1; $fila['fecha_alta'] = '2026-12-04 12:00:00';
                $this->historial[] = $fila; return [[], 1];
            }
            if (str_starts_with($sql, 'SELECT confirmado_no_emitido,codigo_pac,huella_respuesta FROM fc_timbrado_historial')) {
                foreach (array_reverse($this->historial) as $f) {
                    if ($f['factura_id'] === $valores[0] && $f['intento'] === $valores[1] && $f['evento'] === 'respuesta_pac') { return [[$f], 0]; }
                }
                return [[], 0];
            }
            if (str_starts_with($sql, 'SELECT id,intento,evento,estado,uuid,codigo,mensaje,codigo_pac,usuario_id,fecha_alta FROM fc_timbrado_historial')) {
                $filas = array_values(array_filter(array_reverse($this->historial), static fn (array $f): bool => $f['factura_id'] === $valores[0]));
                $campos = ['id','intento','evento','estado','uuid','codigo','mensaje','codigo_pac','usuario_id','fecha_alta'];
                return [array_map(static fn (array $f): array => array_intersect_key($f,array_flip($campos)), array_slice($filas,0,100)), 0];
            }
            if (str_starts_with($sql, 'SELECT xml_respuesta FROM fc_timbrado_intento')) {
                return [isset($this->intentos[$valores[0]]) ? [[$this->intentos[$valores[0]]['xml_respuesta'] ?? null]] : [], 0];
            }
            if (str_starts_with($sql, "UPDATE fc_timbrado_intento SET estado='preparando',codigo='REINICIO_MANUAL'")) {
                [$id,$intento] = $valores; $f = $this->intentos[$id] ?? [];
                if (($f['intento']??'') !== $intento || ($f['estado']??'') !== 'revision_requerida' || ($f['uuid']??'') !== '' || ($f['xml_respuesta']??null) !== null) { return [[],0]; }
                $this->intentos[$id]['estado'] = 'preparando'; $this->intentos[$id]['codigo'] = 'REINICIO_MANUAL';
                $this->intentos[$id]['mensaje'] = 'Se autorizó preparar un nuevo intento manual; no se envió al PAC.'; return [[],1];
            }
            if (str_starts_with($sql, 'INSERT INTO fc_timbrado_intento')) {
                $this->intentos[$valores[0]] = ['intento' => $valores[1], 'estado' => 'preparando', 'uuid' => '',
                    'codigo' => 'PREPARANDO', 'mensaje' => 'Se está preparando el comprobante.', 'xml_respuesta' => null];
                return [[], 1];
            }
            if (str_starts_with($sql, "UPDATE fc_timbrado_intento SET estado = 'enviado'")) {
                if ($this->fallar_envio) { throw new PDOException('SQL ficticio con dato privado que no debe salir'); }
                [$id, $intento] = $valores;
                if (($this->intentos[$id]['intento'] ?? '') !== $intento || $this->intentos[$id]['estado'] !== 'preparando') {
                    return [[], 0];
                }
                $this->intentos[$id]['estado'] = 'enviado';
                return [[], 1];
            }
            if (str_starts_with($sql, 'UPDATE fc_timbrado_intento SET estado=?')) {
                $id = $valores[count($valores) - 2]; $intento = $valores[count($valores) - 1];
                if (($this->intentos[$id]['intento'] ?? '') !== $intento) { return [[], 0]; }
                foreach (['estado', 'uuid', 'codigo', 'mensaje'] as $i => $campo) { $this->intentos[$id][$campo] = $valores[$i]; }
                if (str_contains($sql, ',xml_respuesta=?')) { $this->intentos[$id]['xml_respuesta'] = $valores[4]; }
                return [[], 1];
            }
            throw new RuntimeException('Consulta inesperada en doble de prueba.');
        }
    }

    final class Sentencia extends PDOStatement
    {
        private array $filas = [];
        private int $afectadas = 0;
        private int $posicion = 0;
        public function __construct(private readonly Conexion $conexion, private readonly string $sql) {}
        public function execute(?array $params = null): bool
        {
            [$this->filas, $this->afectadas] = $this->conexion->ejecutar($this->sql, $params ?? []);
            $this->posicion = 0; return true;
        }
        public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
        {
            return $this->filas[$this->posicion++] ?? false;
        }
        public function fetchColumn(int $column = 0): mixed
        {
            $fila = $this->fetch(); return $fila === false ? false : (array_values($fila)[$column] ?? false);
        }
        public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
        {
            return $mode === PDO::FETCH_COLUMN ? array_map(static fn ($r): mixed => array_values($r)[0], $this->filas) : $this->filas;
        }
        public function rowCount(): int { return $this->afectadas; }
    }
}
