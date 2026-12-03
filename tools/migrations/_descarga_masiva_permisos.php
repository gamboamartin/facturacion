<?php
declare(strict_types=1);

/** Alta explícita del permiso de lote; nunca amplía los formatos individuales permitidos. */
final class DescargaMasivaPermisos
{
    public const VERSION='descarga_masiva_v1';
    public const SECCIONES=['fc_factura','fc_nota_credito','fc_complemento_pago'];

    public static function preparar(PDO $pdo,array $grupos,bool $aplicar=false,?callable $guardar=null):array
    {
        $grupos=array_values(array_unique($grupos));
        if (!$grupos || array_filter($grupos,fn($id)=>!is_int($id)||$id<1)
            || $pdo->inTransaction() || ($aplicar && $guardar===null)) throw new RuntimeException('Indica perfiles explícitos y un diario recuperable.');
        $pdo->beginTransaction();
        try {
            $r=['version'=>self::VERSION,'base'=>$pdo->query('SELECT DATABASE()')->fetchColumn(),
                'grupos'=>$grupos,'acciones_creadas'=>[],'permisos_creados'=>[],'filas_nuevas'=>[],'pendientes'=>[]];
            foreach ($grupos as $id) self::uno($pdo,"SELECT id FROM adm_grupo WHERE id=? AND status='activo'",[$id]);
            foreach (self::SECCIONES as $seccion) {
                $s=self::uno($pdo,"SELECT id FROM adm_seccion WHERE descripcion=? AND status='activo' FOR UPDATE",[$seccion]);
                $lista=self::uno($pdo,"SELECT * FROM adm_accion WHERE adm_seccion_id=? AND descripcion='lista' AND status='activo' AND seguridad='activo'",[$s['id']]);
                $formatos=[];
                foreach (['descarga_xml','genera_pdf'] as $nombre) {
                    $a=self::opcional($pdo,"SELECT * FROM adm_accion WHERE adm_seccion_id=? AND descripcion=? AND status='activo' AND seguridad='activo'",[$s['id'],$nombre]);
                    if ($a!==null) $formatos[]=$a;
                }
                if (!$formatos) throw new RuntimeException('Faltan acciones individuales de referencia.');
                foreach ($grupos as $id) {
                    self::uno($pdo,"SELECT id FROM adm_accion_grupo WHERE adm_accion_id=? AND adm_grupo_id=? AND status='activo'",[$lista['id'],$id]);
                    $tiene=false;
                    foreach ($formatos as $a) $tiene=$tiene || self::opcional($pdo,"SELECT id FROM adm_accion_grupo WHERE adm_accion_id=? AND adm_grupo_id=? AND status='activo'",[$a['id'],$id])!==null;
                    if (!$tiene) throw new RuntimeException('El perfil debe conservar acceso a una descarga individual.');
                }
                $accion=self::opcional($pdo,"SELECT * FROM adm_accion WHERE adm_seccion_id=? AND descripcion='descarga_masiva' FOR UPDATE",[$s['id']]);
                if ($accion===null) {
                    $r['pendientes'][]=$seccion.':accion';
                    if ($aplicar) {
                        $datos=$formatos[0]; unset($datos['id'],$datos['fecha_alta'],$datos['fecha_update']);
                        $datos=array_replace($datos,['descripcion'=>'descarga_masiva','codigo'=>$seccion.'.descarga_masiva',
                            'codigo_bis'=>$seccion.'.descarga_masiva','alias'=>$seccion.'.descarga_masiva',
                            'etiqueta_label'=>'Descarga masiva','descripcion_select'=>'Descarga masiva','titulo'=>'Descarga masiva',
                            'icono'=>'bi bi-download','es_view'=>'inactivo','es_lista'=>'inactivo','visible'=>'inactivo',
                            'inicio'=>'inactivo','lista'=>'inactivo','es_modal'=>'inactivo']);
                        $id=self::insertar($pdo,'adm_accion',$datos);
                        $accion=self::uno($pdo,'SELECT * FROM adm_accion WHERE id=?',[$id]);
                        $r['acciones_creadas'][]=$id; $r['filas_nuevas']['adm_accion'][$id]=$accion;
                    }
                }
                if ($accion!==null && ($accion['status']!=='activo'||$accion['seguridad']!=='activo'||$accion['es_view']!=='inactivo')) {
                    throw new RuntimeException('La acción existente fue revocada o es incompatible; no se modifica.');
                }
                foreach ($grupos as $grupo) {
                    $permiso=$accion===null?null:self::opcional($pdo,'SELECT * FROM adm_accion_grupo WHERE adm_accion_id=? AND adm_grupo_id=? FOR UPDATE',[$accion['id'],$grupo]);
                    if ($permiso!==null && $permiso['status']!=='activo') throw new RuntimeException('Hay un permiso revocado; no se reactiva.');
                    if ($permiso!==null) continue;
                    $r['pendientes'][]=$seccion.':perfil:'.$grupo;
                    if ($aplicar) {
                        $id=self::insertar($pdo,'adm_accion_grupo',['adm_accion_id'=>$accion['id'],'adm_grupo_id'=>$grupo,
                            'codigo'=>$accion['id'].'.'.$grupo,'descripcion'=>'Descarga masiva','status'=>'activo',
                            'predeterminado'=>'inactivo','usuario_alta_id'=>$accion['usuario_alta_id'],'usuario_update_id'=>$accion['usuario_update_id']]);
                        $r['permisos_creados'][]=$id;
                        $r['filas_nuevas']['adm_accion_grupo'][$id]=self::uno($pdo,'SELECT * FROM adm_accion_grupo WHERE id=?',[$id]);
                    }
                }
            }
            if ($aplicar) { $guardar($r); $pdo->commit(); } else $pdo->rollBack();
            return $r;
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }

    public static function revertir(PDO $pdo,array $diario):array
    {
        if ($pdo->inTransaction()||($diario['version']??'')!==self::VERSION||($diario['base']??'')!==$pdo->query('SELECT DATABASE()')->fetchColumn()) throw new RuntimeException('El diario no corresponde a la base.');
        $pdo->beginTransaction();
        try {
            foreach (['adm_accion_grupo','adm_accion'] as $tabla) {
                foreach ($diario['filas_nuevas'][$tabla]??[] as $id=>$fila) {
                    $actual=self::uno($pdo,'SELECT * FROM '.$tabla.' WHERE id=? FOR UPDATE',[$id]);
                    if ($actual!==$fila) throw new RuntimeException('Una fila cambió; no se revierte automáticamente.');
                    $q=$pdo->prepare('DELETE FROM '.$tabla.' WHERE id=?');$q->execute([$id]);
                }
            }
            $pdo->commit(); return ['revertido'=>true];
        } catch (Throwable $e) {if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    private static function opcional(PDO $pdo,string $sql,array $parametros=[]):?array
    {
        $q=$pdo->prepare($sql);$q->execute($parametros);$r=$q->fetch(PDO::FETCH_ASSOC);
        if($q->fetch(PDO::FETCH_ASSOC))throw new RuntimeException('El catálogo tiene registros duplicados.');
        return $r?:null;
    }
    private static function uno(PDO $pdo,string $sql,array $parametros=[]):array
    {return self::opcional($pdo,$sql,$parametros)??throw new RuntimeException('Falta un catálogo o permiso de referencia.');}
    private static function insertar(PDO $pdo,string $tabla,array $datos):int
    {
        $campos=implode(',',array_map(fn($c)=>'`'.str_replace('`','``',$c).'`',array_keys($datos)));
        $q=$pdo->prepare('INSERT INTO '.$tabla.' ('.$campos.') VALUES ('.implode(',',array_fill(0,count($datos),'?')).')');
        $q->execute(array_values($datos));return(int)$pdo->lastInsertId();
    }
}
