<?php
declare(strict_types=1);
namespace gamboamartin\facturacion\models;
use PDO;
use RuntimeException;

/** Metadatos de adjuntos del expediente; los archivos nunca tienen URL pública. */
final class _prefactura_evidencia
{
    public function __construct(private readonly PDO $link) {}
    public function disponible(): bool
    {
        $q=$this->link->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='fc_prefactura_validacion_evidencia'");
        if(!$q)throw new RuntimeException('No se pudo comprobar el almacén de evidencias.');
        $engine=$q->fetchColumn();if($engine===false)return false;
        if(strcasecmp((string)$engine,'InnoDB')!==0)throw new RuntimeException('Las evidencias requieren almacenamiento transaccional.');
        return true;
    }
    public static function clasificacion_disponible(PDO $link): bool
    {
        $consulta = $link->query("SELECT COLUMN_TYPE,IS_NULLABLE FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='fc_prefactura_validacion_evidencia' AND COLUMN_NAME='documento_codigo'");
        if (!$consulta) {
            throw new RuntimeException('No se pudo comprobar la clasificación de evidencias.');
        }
        $columna = $consulta->fetch(PDO::FETCH_ASSOC);
        return $columna !== false && strtolower($columna['COLUMN_TYPE']) === 'varchar(32)' && $columna['IS_NULLABLE'] === 'YES';
    }
    private function sql(string $sql,array $params=[]): \PDOStatement
    {
        $q=$this->link->prepare($sql);if(!$q||!$q->execute($params))throw new RuntimeException('No se pudo completar la operación de evidencias.');return $q;
    }
    public function activos(int $solicitudId): array
    {
        return $this->sql("SELECT * FROM fc_prefactura_validacion_evidencia WHERE solicitud_id=? AND status='activo' ORDER BY id",[$solicitudId])->fetchAll(PDO::FETCH_ASSOC);
    }
    public function obtener(int $solicitudId,int $id): array
    {
        $r=$this->sql("SELECT * FROM fc_prefactura_validacion_evidencia WHERE solicitud_id=? AND id=? AND status='activo'",[$solicitudId,$id])->fetch(PDO::FETCH_ASSOC);
        if(!$r)throw new RuntimeException('La evidencia no existe o fue retirada.',404);return $r;
    }
    public function agregar(int $solicitudId,string $etapa,int $usuarioId,array $archivo,string $clave,?string $documento_codigo = null): int
    {
        $columnas = 'solicitud_id,etapa,usuario_id,nombre_original,extension,mime,tamano,sha256,clave';
        $parametros = [$solicitudId, $etapa, $usuarioId, $archivo['nombre_original'], $archivo['extension'],
            $archivo['mime'], $archivo['tamano'], $archivo['sha256'], $clave];
        if ($documento_codigo !== null) {
            $columnas .= ',documento_codigo';
            $parametros[] = _prefactura_validacion_reglas::codigo($documento_codigo);
        }
        $marcas = implode(',', array_fill(0, count($parametros), '?'));
        $this->sql('INSERT INTO fc_prefactura_validacion_evidencia('.$columnas.') VALUES('.$marcas.')', $parametros);
        return (int)$this->link->lastInsertId();
    }
    public function retirar(int $solicitudId,int $id): void
    {
        $q=$this->sql("UPDATE fc_prefactura_validacion_evidencia SET status='retirada',fecha_retiro=CURRENT_TIMESTAMP WHERE solicitud_id=? AND id=? AND status='activo'",[$solicitudId,$id]);
        if($q->rowCount()!==1)throw new RuntimeException('La evidencia cambió. Vuelve a cargar la revisión.');
    }
    public static function resumen(array $config,array $filas,bool $editable,bool $disponible): array
    {
        $regla = _prefactura_validacion_reglas::evidencia($config);
        $archivos = [];
        $actualesPorCodigo = [];
        foreach ($filas as $fila) {
            $codigo = $fila['documento_codigo'] ?? null;
            if ($codigo !== null) {
                $actualesPorCodigo[$codigo] = ($actualesPorCodigo[$codigo] ?? 0) + 1;
            }
            $archivos[] = ['id' => (int)$fila['id'], 'nombre' => $fila['nombre_original'], 'tamano' => (int)$fila['tamano'],
                'mime' => $fila['mime'], 'usuario_id' => (int)$fila['usuario_id'], 'fecha_alta' => $fila['fecha_alta'],
                'documento_codigo' => $codigo, 'puede_retirar' => $editable && $disponible];
        }
        $documentos = $regla['documentos'] ?? [];
        $actuales = count($archivos);
        $faltantes = $documentos === [] ? max(0, $regla['minimo'] - $actuales) : 0;
        foreach ($documentos as &$documento) {
            $documento['actuales'] = $actualesPorCodigo[$documento['codigo']] ?? 0;
            $documento['faltante'] = $documento['obligatorio'] && $documento['actuales'] === 0;
            if ($documento['faltante']) {
                $faltantes++;
            }
        }
        unset($documento);
        $regla['documentos'] = $documentos;
        return $regla + ['actuales' => $actuales, 'faltantes' => $faltantes, 'archivos' => $archivos,
            'puede_adjuntar' => $editable && $disponible && $actuales < _prefactura_evidencia_archivo::MAX_ARCHIVOS,
            'disponible' => $disponible];
    }
}
