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
    public function agregar(int $solicitudId,string $etapa,int $usuarioId,array $archivo,string $clave): int
    {
        $this->sql('INSERT INTO fc_prefactura_validacion_evidencia(solicitud_id,etapa,usuario_id,nombre_original,extension,mime,tamano,sha256,clave) VALUES(?,?,?,?,?,?,?,?,?)',[$solicitudId,$etapa,$usuarioId,$archivo['nombre_original'],$archivo['extension'],$archivo['mime'],$archivo['tamano'],$archivo['sha256'],$clave]);
        return (int)$this->link->lastInsertId();
    }
    public function retirar(int $solicitudId,int $id): void
    {
        $q=$this->sql("UPDATE fc_prefactura_validacion_evidencia SET status='retirada',fecha_retiro=CURRENT_TIMESTAMP WHERE solicitud_id=? AND id=? AND status='activo'",[$solicitudId,$id]);
        if($q->rowCount()!==1)throw new RuntimeException('La evidencia cambió. Vuelve a cargar la revisión.');
    }
    public static function resumen(array $config,array $filas,bool $editable,bool $disponible): array
    {
        $regla=_prefactura_validacion_reglas::evidencia($config);$archivos=[];
        foreach($filas as$r)$archivos[]=['id'=>(int)$r['id'],'nombre'=>$r['nombre_original'],'tamano'=>(int)$r['tamano'],'mime'=>$r['mime'],'usuario_id'=>(int)$r['usuario_id'],'fecha_alta'=>$r['fecha_alta'],'puede_retirar'=>$editable&&$disponible];
        return $regla+['actuales'=>count($archivos),'faltantes'=>max(0,$regla['minimo']-count($archivos)),'archivos'=>$archivos,'puede_adjuntar'=>$editable&&$disponible&&count($archivos)<_prefactura_evidencia_archivo::MAX_ARCHIVOS,'disponible'=>$disponible];
    }
}
