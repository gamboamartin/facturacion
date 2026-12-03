<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
umask(0077);
require dirname(__DIR__, 2).'/vendor/autoload.php';
require_once __DIR__.'/_esquema_precios_producto.php';
$opts = getopt('', ['database:','interface:','grupo-administracion-codigo:','apply','journal:']);
try {
    $db = new \config\database();
    $host = parse_url((new \config\views())->url, PHP_URL_HOST);
    if (($opts['database'] ?? '') !== $db->db_name || ($opts['interface'] ?? '') !== $host
        || !is_string($opts['grupo-administracion-codigo'] ?? null)) {
        throw new RuntimeException('Confirma base, interfaz y código del perfil de administración.');
    }
    $p = new PDO('mysql:host='.$db->db_host.';dbname='.$db->db_name.';charset=utf8mb4', $db->db_user, $db->db_password,
        [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES=>false]);
    $q = $p->prepare("SELECT * FROM adm_grupo WHERE codigo=? AND status='activo'");
    $q->execute([$opts['grupo-administracion-codigo']]);$named=$q->fetchAll(PDO::FETCH_ASSOC);
    if (count($named)!==1) throw new RuntimeException('Perfil de administración ambiguo o inactivo.');
    $groups = $p->query("SELECT id FROM adm_grupo WHERE root='activo' AND status='activo'")->fetchAll(PDO::FETCH_COLUMN);
    $groups[]=$named[0]['id'];$groups=array_values(array_unique(array_map('intval',$groups)));sort($groups);
    if (!$groups) throw new RuntimeException('No hay administradores activos.');
    $actor = $p->query("SELECT u.id FROM adm_usuario u JOIN adm_grupo g ON g.id=u.adm_grupo_id WHERE u.user='admin' AND u.status='activo' AND g.root='activo' AND g.status='activo'")->fetchAll(PDO::FETCH_COLUMN);
    if(count($actor)!==1)throw new RuntimeException('Administrador general no identificado.');
    $section=$p->query("SELECT id FROM adm_seccion WHERE descripcion='com_producto' AND status='activo'")->fetchAll(PDO::FETCH_COLUMN);
    if(count($section)!==1)throw new RuntimeException('Sección de productos no identificada.');
    $actions=['aplicar_precio'=>'modifica','aplicar_precio_bd'=>'modifica_bd','desactivar_precio_bd'=>'modifica_bd'];
    $exists=(bool)$p->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='com_precio_producto_vigencia'")->fetchColumn();
    $report=['estado'=>'PLAN','base'=>$db->db_name,'interfaz'=>$host,'grupos'=>$groups,'crear_tabla'=>!$exists,'acciones'=>array_keys($actions),'acciones_creadas'=>[],'permisos_creados'=>[]];
    // La misma comprobación se ejecuta en PLAN y antes de crear permisos en APPLY.
    EsquemaPreciosProducto::validarPadres($p);
    if ($exists) EsquemaPreciosProducto::validar($p);
    $validarAccion = static function (array $row, ?array $referencia = null): void {
        if (($row['status'] ?? '') !== 'activo' || ($row['seguridad'] ?? '') !== 'activo') {
            throw new RuntimeException('La acción de referencia o existente está revocada o no es segura.');
        }
        foreach (['inicio', 'lista', 'visible'] as $flag) {
            if (!isset($row[$flag]) || !in_array($row[$flag], ['activo', 'inactivo'], true)) throw new RuntimeException('Indicadores de acción incompatibles.');
        }
        if ($referencia !== null) {
            foreach (['inicio', 'lista', 'visible', 'es_view', 'es_ajax', 'es_modal', 'es_registro', 'muestra_icono_btn', 'muestra_titulo_btn'] as $flag) {
                if (array_key_exists($flag, $referencia) && (!array_key_exists($flag, $row) || $row[$flag] !== $referencia[$flag])) {
                    throw new RuntimeException('La acción existente no coincide con los indicadores de su referencia.');
                }
            }
        }
    };
    $validarPermisos = static function (int $id) use ($p, $groups): void {
        $q = $p->prepare('SELECT adm_grupo_id,status FROM adm_accion_grupo WHERE adm_accion_id=?'.($p->inTransaction() ? ' FOR UPDATE' : ''));
        $q->execute([$id]); $vistos = [];
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $grant) {
            $grupo = (int)$grant['adm_grupo_id'];
            if (isset($vistos[$grupo])) throw new RuntimeException('Permisos duplicados para una acción de precios.');
            $vistos[$grupo] = true;
            if (!in_array($grupo, $groups, true) && $grant['status'] === 'activo') throw new RuntimeException('La acción ya tiene otros perfiles autorizados.');
            if (in_array($grupo, $groups, true) && $grant['status'] !== 'activo') throw new RuntimeException('No se reactiva un permiso revocado.');
        }
    };
    foreach ($actions as $name => $source) {
        $q = $p->prepare('SELECT * FROM adm_accion WHERE adm_seccion_id=? AND descripcion=?');
        $q->execute([$section[0], $source]); $referencias = $q->fetchAll(PDO::FETCH_ASSOC);
        if (count($referencias) !== 1) throw new RuntimeException('Acción de referencia ausente o ambigua.');
        $validarAccion($referencias[0]);
        $q->execute([$section[0], $name]); $rows = $q->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows) > 1) throw new RuntimeException('Acción ambigua.');
        if ($rows) { $validarAccion($rows[0], $referencias[0]); $validarPermisos((int)$rows[0]['id']); }
    }
    if(!isset($opts['apply'])){echo json_encode($report,JSON_PRETTY_PRINT),PHP_EOL;exit;}
    $journal=$opts['journal']??'';$parent=realpath(dirname($journal));$app=realpath(dirname(__DIR__,2));
    if(!str_starts_with($journal,'/')||!$parent||file_exists($journal)||is_link($journal)
        ||str_starts_with($parent.'/', $app.'/')||(fileperms($parent)&0077)!==0)throw new RuntimeException('Diario nuevo en directorio privado fuera de la aplicación requerido.');
    $save=static function(array$r)use($journal){$bytes=file_put_contents($journal,json_encode($r,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n",LOCK_EX);if($bytes===false)throw new RuntimeException('No se pudo escribir el diario.');};
    $before=[];foreach(['adm_accion','adm_accion_grupo']as$t)$before[$t]=$p->query('SELECT * FROM '.$t.' ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    $save($report+['antes'=>$before]);
    if(!$exists)$p->exec(file_get_contents(__DIR__.'/sql/precios_producto_vigencia.sql'));
    EsquemaPreciosProducto::validar($p);
    $insert=static function(string$t,array$r)use($p){$s=$p->prepare('INSERT INTO `'.$t.'` (`'.implode('`,`',array_keys($r)).'`) VALUES ('.implode(',',array_fill(0,count($r),'?')).')');$s->execute(array_values($r));return(int)$p->lastInsertId();};
    $p->beginTransaction();
    foreach($actions as$name=>$source){
        $q = $p->prepare('SELECT * FROM adm_accion WHERE adm_seccion_id=? AND descripcion=? FOR UPDATE');
        $q->execute([$section[0], $source]); $referencias = $q->fetchAll(PDO::FETCH_ASSOC);
        if (count($referencias) !== 1) throw new RuntimeException('Acción de referencia ausente o ambigua.');
        $referencia = $referencias[0]; $validarAccion($referencia);
        $q->execute([$section[0], $name]); $actuales = $q->fetchAll(PDO::FETCH_ASSOC);
        if (count($actuales) > 1) throw new RuntimeException('Acción ambigua.');
        if (!$actuales) {
            $row = $referencia;
            unset($row['id'], $row['fecha_alta'], $row['fecha_update']);
            $row['descripcion'] = $name;
            $row['codigo'] = $row['codigo_bis'] = $row['alias'] = $name.'com_producto';
            $row['etiqueta_label'] = $name === 'aplicar_precio' ? 'Aplicar precio' : ($name === 'aplicar_precio_bd' ? 'Guardar precio' : 'Desactivar precio');
            $row['titulo'] = $row['descripcion_select'] = $row['etiqueta_label'];
            $row['usuario_alta_id'] = $row['usuario_update_id'] = $actor[0];
            $id = $insert('adm_accion', $row); $report['acciones_creadas'][] = $id;
        } else {
            $validarAccion($actuales[0], $referencia);
            $id = (int)$actuales[0]['id']; $validarPermisos($id);
        }
        foreach($groups as$group){$q=$p->prepare('SELECT id,status FROM adm_accion_grupo WHERE adm_accion_id=? AND adm_grupo_id=? FOR UPDATE');$q->execute([$id,$group]);$grant=$q->fetch(PDO::FETCH_ASSOC);if($grant){if($grant['status']!=='activo')throw new RuntimeException('No se reactiva un permiso revocado.');continue;}$report['permisos_creados'][]=$insert('adm_accion_grupo',['adm_accion_id'=>$id,'adm_grupo_id'=>$group,'status'=>'activo','usuario_alta_id'=>$actor[0],'usuario_update_id'=>$actor[0],'codigo'=>'PRECIOS_'.$id.'_'.$group,'descripcion'=>'Precio por producto: '.$name,'predeterminado'=>'inactivo']);}
    }
    foreach($before as$t=>$rows){$q=$p->prepare('SELECT * FROM '.$t.' WHERE id=?');foreach($rows as$row){$q->execute([$row['id']]);if($q->fetch(PDO::FETCH_ASSOC)!==$row)throw new RuntimeException('Un permiso o acción previa cambió.');}}
    $report['estado']='PENDIENTE_COMMIT';$save($report+['antes'=>$before]);$p->commit();$report['estado']='APLICADO';$save($report+['antes'=>$before]);echo json_encode($report,JSON_PRETTY_PRINT),PHP_EOL;
} catch (Throwable $e) {
    if(isset($p)&&$p->inTransaction())$p->rollBack();fwrite(STDERR,$e instanceof PDOException?'Error de esquema o permisos de base de datos.':$e->getMessage());exit(1);
}
