<?php
declare(strict_types=1);

use gamboamartin\errores\errores;
use gamboamartin\facturacion\models\{aguaban_ruta,_aguaban_ruta_acceso};
use gamboamartin\facturacion\controllers\controlador_aguaban_ruta;

require '/qa/bootstrap.php';
require __DIR__.'/fixture.php';
require '/var/www/html/facturacion/tools/migrations/_aguaban_ruta.php';
$pdo = new PDO('mysql:unix_socket=/run/mysqld/mysqld.sock;dbname=qa_csd_integral;charset=utf8mb4', 'qa_csd_integral', 'QA-EFIMERA-SIN-VALIDEZ',
    [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES=>false]);
$pdo->exec("SET SESSION sql_mode='STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
$casos=[]; $aserciones=0; $fuentes=[]; $fallo=null; $limpieza=false; $codigo=1;
function exigir_ruta(bool $ok, string $mensaje): void { global $aserciones; $aserciones++; if (!$ok) throw new RuntimeException($mensaje); }
function caso_ruta(string $nombre, Closure $prueba): void { global $casos; $prueba(); $casos[]=$nombre; }
function rechazo_ruta(Closure $prueba, string $clase=InvalidArgumentException::class, ?int $codigo=null): Throwable {
    try { $prueba(); } catch (Throwable $e) { exigir_ruta($e instanceof $clase, 'tipo_rechazo_'.$clase.'_recibido_'.get_class($e)); if ($codigo!==null) exigir_ruta($e->getCode()===$codigo,'codigo_rechazo_'.$codigo); return $e; }
    throw new RuntimeException('Se aceptó una operación que debía rechazarse.');
}
function tablas_ruta(PDO $pdo): array { $out=[]; foreach($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) $out[$t]=$pdo->query('SELECT * FROM `'.$t.'` ORDER BY id')->fetchAll(PDO::FETCH_ASSOC); return $out; }
function entrada_ruta(string $codigo, array $extra=[]): array { return array_replace(['codigo'=>$codigo,'descripcion'=>'Ruta ficticia de medición','sector'=>null,'adm_usuario_id'=>null,'status'=>'activo'],$extra); }
function accion_ruta(PDO $pdo,string $accion): int { $q=$pdo->prepare("SELECT a.id FROM adm_accion a JOIN adm_seccion s ON s.id=a.adm_seccion_id WHERE s.descripcion='aguaban_ruta' AND a.descripcion=?");$q->execute([$accion]);return (int)$q->fetchColumn(); }
ob_start();
try {
    fixture_rutas($pdo);
    caso_ruta('plan_sin_escrituras', function()use($pdo){$a=tablas_ruta($pdo);$r=AguabanRutaMigracion::preparar($pdo);exigir_ruta($r['estado']==='PLAN_SOLO_LECTURA'&&$r['crear_tabla']===true,'plan');exigir_ruta(tablas_ruta($pdo)===$a,'plan_sin_cambios');});
    caso_ruta('migracion_nueve_acciones_solo_admin_sin_ids_fijos',function()use($pdo){$r=AguabanRutaMigracion::preparar($pdo,true);exigir_ruta($r['grupo_administrador_id']===7,'grupo_no_hardcode');$q=$pdo->query("SELECT a.descripcion,a.seguridad,a.es_view,ag.adm_grupo_id,ag.status FROM adm_accion a JOIN adm_seccion s ON s.id=a.adm_seccion_id JOIN adm_accion_grupo ag ON ag.adm_accion_id=a.id WHERE s.descripcion='aguaban_ruta' ORDER BY a.descripcion")->fetchAll(PDO::FETCH_ASSOC);exigir_ruta(count($q)===9,'nueve_acciones');foreach($q as$x)exigir_ruta((int)$x['adm_grupo_id']===7&&$x['status']==='activo'&&$x['seguridad']==='activo'&&$x['es_view']==='activo','permiso_admin_exclusivo');});
    caso_ruta('esquema_once_columnas_indices_y_fk_reales',function()use($pdo){$c=$pdo->query('SHOW COLUMNS FROM aguaban_ruta')->fetchAll(PDO::FETCH_ASSOC);exigir_ruta(array_column($c,'Field')===['id','codigo','descripcion','sector','hash_version','adm_usuario_id','status','usuario_alta_id','usuario_update_id','fecha_alta','fecha_update'],'columnas_exactas');$ddl=$pdo->query('SHOW CREATE TABLE aguaban_ruta')->fetch(PDO::FETCH_NUM)[1];foreach(['utf8mb4_unicode_ci','uq_aguaban_ruta_codigo','idx_aguaban_ruta_adm_usuario','idx_aguaban_ruta_status','fk_aguaban_ruta_adm_usuario']as$s)exigir_ruta(str_contains($ddl,$s),'ddl_'.$s);exigir_ruta((int)$pdo->query('SELECT @@foreign_key_checks')->fetchColumn()===1,'fk_activas');});
    caso_ruta('migracion_idempotente_no_altera_catalogos',function()use($pdo){$a=tablas_ruta($pdo);AguabanRutaMigracion::preparar($pdo,true);exigir_ruta(tablas_ruta($pdo)===$a,'segunda_aplicacion_sin_cambios');});
    caso_ruta('migracion_no_reactiva_permiso_revocado',function()use($pdo){$id=accion_ruta($pdo,'alta_bd');$pdo->exec("UPDATE adm_accion_grupo SET status='inactivo' WHERE adm_accion_id=$id AND adm_grupo_id=7");$a=tablas_ruta($pdo);AguabanRutaMigracion::preparar($pdo,true);exigir_ruta(tablas_ruta($pdo)===$a,'grant_revocado_preservado');$pdo->exec("UPDATE adm_accion_grupo SET status='activo' WHERE adm_accion_id=$id AND adm_grupo_id=7");});
    caso_ruta('migracion_no_repone_permiso_eliminado',function()use($pdo){$id=accion_ruta($pdo,'consulta');$row=$pdo->query("SELECT * FROM adm_accion_grupo WHERE adm_accion_id=$id AND adm_grupo_id=7")->fetch(PDO::FETCH_ASSOC);$pdo->exec("DELETE FROM adm_accion_grupo WHERE id=".(int)$row['id']);$a=tablas_ruta($pdo);AguabanRutaMigracion::preparar($pdo,true);exigir_ruta(tablas_ruta($pdo)===$a,'grant_ausente_preservado');$q=$pdo->prepare('INSERT INTO adm_accion_grupo (`'.implode('`,`',array_keys($row)).'`) VALUES ('.implode(',',array_fill(0,count($row),'?')).')');$q->execute(array_values($row));});
    caso_ruta('migracion_rechaza_permiso_preexistente_no_admin',function()use($pdo){$id=accion_ruta($pdo,'lista');$q=$pdo->prepare("INSERT INTO adm_accion_grupo(adm_accion_id,adm_grupo_id,status,usuario_alta_id,usuario_update_id,codigo,codigo_bis,descripcion,descripcion_select) VALUES (?,11,'activo',23,23,'QA-INVALIDO','QA-INVALIDO','QA','QA')");$q->execute([$id]);$grant=(int)$pdo->lastInsertId();$a=tablas_ruta($pdo);rechazo_ruta(fn()=>AguabanRutaMigracion::preparar($pdo,true),RuntimeException::class);exigir_ruta(tablas_ruta($pdo)===$a,'sin_reparacion_destructiva_acl');$pdo->exec('DELETE FROM adm_accion_grupo WHERE id='.$grant);});
    caso_ruta('migracion_rechaza_esquema_incompatible_sin_alterar_datos',function()use($pdo){$pdo->exec('ALTER TABLE aguaban_ruta MODIFY sector VARCHAR(99) COLLATE utf8mb4_unicode_ci DEFAULT NULL');$a=tablas_ruta($pdo);rechazo_ruta(fn()=>AguabanRutaMigracion::preparar($pdo,true),RuntimeException::class);exigir_ruta(tablas_ruta($pdo)===$a,'sin_modificar_datos');exigir_ruta(str_contains($pdo->query('SHOW CREATE TABLE aguaban_ruta')->fetch(PDO::FETCH_NUM)[1],'varchar(99)'),'sin_alterar_esquema');$pdo->exec('ALTER TABLE aguaban_ruta MODIFY sector VARCHAR(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL');});
    caso_ruta('migracion_preserva_revocacion_pertenencia_y_valida_sistema',function()use($pdo){
        $row=$pdo->query("SELECT p.* FROM adm_seccion_pertenece p JOIN adm_seccion s ON s.id=p.adm_seccion_id WHERE s.descripcion='aguaban_ruta'")->fetch(PDO::FETCH_ASSOC);
        exigir_ruta(is_array($row)&&(int)$row['adm_sistema_id']===13,'pertenencia_sistema_creada');
        $pdo->exec('DELETE FROM adm_seccion_pertenece WHERE id='.(int)$row['id']);$a=tablas_ruta($pdo);
        rechazo_ruta(fn()=>AguabanRutaMigracion::preparar($pdo,true),RuntimeException::class);exigir_ruta(tablas_ruta($pdo)===$a,'sin_restaurar_pertenencia_revocada');
        $q=$pdo->prepare('INSERT INTO adm_seccion_pertenece (`'.implode('`,`',array_keys($row)).'`) VALUES ('.implode(',',array_fill(0,count($row),'?')).')');$q->execute(array_values($row));
        $pdo->exec("UPDATE adm_sistema SET codigo='OTRO' WHERE id=13");try{rechazo_ruta(fn()=>AguabanRutaMigracion::preparar($pdo,true),RuntimeException::class);}finally{$pdo->exec("UPDATE adm_sistema SET codigo='facturacion' WHERE id=13");}
    });
    $admin = new aguaban_ruta($pdo,23); $adminDos=new aguaban_ruta($pdo,24); $servicio=new aguaban_ruta($pdo,45);
    foreach([aguaban_ruta::class,_aguaban_ruta_acceso::class,controlador_aguaban_ruta::class,AguabanRutaMigracion::class,\base\controller\controler::class,\base\controller\init::class,\base\controller\salida_data::class,\base\controller\custom::class]as$c){$f=(new ReflectionClass($c))->getFileName();$fuentes[$c]=['archivo'=>$f,'sha256'=>hash_file('sha256',$f)];}
    caso_ruta('alta_real_opcionales_null_auditoria_hash_interno',function()use($admin){$r=$admin->crear_ruta(entrada_ruta('RUTA-CENTRO-01'));exigir_ruta($r['sector']===null&&$r['adm_usuario_id']===null,'opcionales_null');exigir_ruta((int)$r['usuario_alta_id']===23&&(int)$r['usuario_update_id']===23,'auditoria_servidor');exigir_ruta((bool)preg_match('/^[0-9a-f]{64}$/D',$r['hash_version']),'hash_64');exigir_ruta($r['fecha_alta']!==''&&$r['fecha_update']!=='','fechas_bd');});
    $id=(int)$pdo->query("SELECT id FROM aguaban_ruta WHERE codigo='RUTA-CENTRO-01'")->fetchColumn();
    caso_ruta('consulta_real_sin_mutacion',function()use($admin,$id,$pdo){$a=tablas_ruta($pdo);$r=$admin->obtener_ruta($id);exigir_ruta($r['codigo']==='RUTA-CENTRO-01','registro_cargado');exigir_ruta(tablas_ruta($pdo)===$a,'lectura_sin_escritura');});
    caso_ruta('modificacion_real_operador_unicode_auditoria_hash',function()use($adminDos,$admin,$id){$a=$admin->obtener_ruta($id);$r=$adminDos->actualizar_ruta($id,entrada_ruta('RUTA-CENTRO-01',['descripcion'=>'Medición cañería 💧','sector'=>'Sector río','adm_usuario_id'=>'41']));exigir_ruta($r['descripcion']==='Medición cañería 💧'&&$r['sector']==='Sector río','unicode_roundtrip');exigir_ruta((int)$r['adm_usuario_id']===41,'operador_asignado');exigir_ruta((int)$r['usuario_alta_id']===23&&(int)$r['usuario_update_id']===24,'auditoria_update');exigir_ruta($r['hash_version']!==$a['hash_version'],'version_nueva');});
    caso_ruta('limites_unicode_exactos',function()use($admin){$r=$admin->crear_ruta(entrada_ruta(str_repeat('Ñ',32),['descripcion'=>str_repeat('á',150),'sector'=>str_repeat('💧',100)]));exigir_ruta(mb_strlen($r['codigo'])===32&&mb_strlen($r['descripcion'])===150&&mb_strlen($r['sector'])===100,'limites_caracteres_no_bytes');});
    caso_ruta('obligatorios_longitudes_tipos_y_controles_rechazados',function()use($admin,$pdo){$a=tablas_ruta($pdo);foreach([['codigo'=>''],['descripcion'=>'  '],['codigo'=>str_repeat('A',33)],['descripcion'=>str_repeat('á',151)],['sector'=>str_repeat('S',101)],['codigo'=>[]],['descripcion'=>null],['sector'=>[1]],['codigo'=>"X\nY"],['codigo'=>"\xFF"]]as$x)rechazo_ruta(fn()=>$admin->crear_ruta(entrada_ruta('NO-CREAR',$x)));exigir_ruta(tablas_ruta($pdo)===$a,'rechazos_sin_writes');});
    caso_ruta('campos_internos_no_asignables',function()use($admin,$id,$pdo){$a=tablas_ruta($pdo);foreach(['id'=>99,'hash_version'=>'fabricado','usuario_alta_id'=>45,'usuario_update_id'=>45,'fecha_alta'=>'2000-01-01','fecha_update'=>'2000-01-01','codigo_bis'=>'extra']as$k=>$v)rechazo_ruta(fn()=>$admin->actualizar_ruta($id,entrada_ruta('RUTA-CENTRO-01',[$k=>$v])));exigir_ruta(tablas_ruta($pdo)===$a,'auditoria_inalterada');});
    caso_ruta('codigo_duplicado_colacion_sin_error_sql_expuesto',function()use($admin,$pdo){$a=tablas_ruta($pdo);$e=rechazo_ruta(fn()=>$admin->crear_ruta(entrada_ruta('ruta-centro-01')));exigir_ruta(str_contains($e->getMessage(),'código')&&!str_contains($e->getMessage(),'SQLSTATE'),'mensaje_codigo_claro');exigir_ruta(tablas_ruta($pdo)===$a,'duplicado_sin_writes');});
    caso_ruta('operador_inexistente_y_id_invalido_rechazados',function()use($admin,$pdo){$a=tablas_ruta($pdo);foreach([999999,0,-1,'1 OR 1=1',[],true,'9223372036854775808']as$v)rechazo_ruta(fn()=>$admin->crear_ruta(entrada_ruta('NO-OPERADOR',['adm_usuario_id'=>$v])));exigir_ruta(tablas_ruta($pdo)===$a,'operadores_invalidos_sin_writes');});
    caso_ruta('desasignacion_operador_y_sector_vacios_a_null',function()use($admin,$id){$r=$admin->actualizar_ruta($id,entrada_ruta('RUTA-CENTRO-01',['sector'=>'  ','adm_usuario_id'=>'']));exigir_ruta($r['sector']===null&&$r['adm_usuario_id']===null,'limpieza_null');});
    caso_ruta('estado_real_y_estado_invalido',function()use($admin,$id,$pdo){$a=$admin->obtener_ruta($id);$r=$admin->estado_ruta($id,'inactivo');exigir_ruta($r['status']==='inactivo'&&$r['hash_version']!==$a['hash_version'],'cambio_estado');$snapshot=tablas_ruta($pdo);rechazo_ruta(fn()=>$admin->estado_ruta($id,'borrado'));exigir_ruta(tablas_ruta($pdo)===$snapshot,'estado_invalido_sin_write');$admin->estado_ruta($id,'activo');});
    caso_ruta('filtros_relevantes_y_busqueda_literal_segura',function()use($admin){$admin->crear_ruta(entrada_ruta('RUTA_%_LITERAL',['sector'=>'Sector azul','adm_usuario_id'=>41]));$admin->crear_ruta(entrada_ruta('RUTA-OTRA',['status'=>'inactivo']));$r=$admin->listar_rutas(['codigo'=>'_%_']);exigir_ruta($r['total']===1&&$r['registros'][0]['codigo']==='RUTA_%_LITERAL','comodines_literales');$r=$admin->listar_rutas(['sector'=>'azul','adm_usuario_id'=>'41','status'=>'activo']);exigir_ruta($r['total']===1,'filtros_combinados');$r=$admin->listar_rutas(['descripcion'=>"' OR 1=1 --"]);exigir_ruta($r['total']===0,'sql_parametrizado');});
    caso_ruta('paginacion_real_ordenada_sin_repeticiones',function()use($admin){foreach(range(1,22)as$n)$admin->crear_ruta(entrada_ruta('PAG-'.sprintf('%02d',$n)));$a=$admin->listar_rutas(['codigo'=>'PAG-'],1,20);$b=$admin->listar_rutas(['codigo'=>'PAG-'],2,20);exigir_ruta($a['total']===22&&count($a['registros'])===20&&count($b['registros'])===2,'paginacion_20_2');exigir_ruta(array_intersect(array_column($a['registros'],'id'),array_column($b['registros'],'id'))===[],'sin_filas_repetidas');$c=$admin->listar_rutas(['codigo'=>'PAG-'],999,20);exigir_ruta($c['pagina']===2,'pagina_final_acotada');});
    caso_ruta('filtros_y_paginacion_invalidos_rechazados',function()use($admin){foreach([['orden'=>'id'],['status'=>'todos'],['adm_usuario_id'=>'1 OR 1'],['codigo'=>[]]]as$f)rechazo_ruta(fn()=>$admin->listar_rutas($f));rechazo_ruta(fn()=>$admin->listar_rutas([],0));rechazo_ruta(fn()=>$admin->listar_rutas([],1,999));});
    caso_ruta('id_invalido_y_ausente_rechazados',function()use($admin){rechazo_ruta(fn()=>$admin->obtener_ruta(0));rechazo_ruta(fn()=>$admin->obtener_ruta(999999),RuntimeException::class,404);rechazo_ruta(fn()=>$admin->obtener_ruta(1,'get_data'));});
    caso_ruta('no_admin_no_puede_ningun_crud_ni_operadores',function()use($servicio,$id,$pdo){$a=tablas_ruta($pdo);foreach([fn()=>$servicio->listar_rutas(),fn()=>$servicio->obtener_ruta($id),fn()=>$servicio->crear_ruta(entrada_ruta('NO-ADMIN')),fn()=>$servicio->actualizar_ruta($id,entrada_ruta('NO-ADMIN')),fn()=>$servicio->estado_ruta($id,'inactivo'),fn()=>$servicio->eliminar_ruta($id),fn()=>$servicio->operadores_ruta()]as$f)rechazo_ruta($f,RuntimeException::class,403);exigir_ruta(!in_array(true,$servicio->permisos_ruta(),true),'todos_permisos_false');exigir_ruta(tablas_ruta($pdo)===$a,'no_admin_sin_writes');});
    caso_ruta('sesion_grupo_falsificada_y_grant_otro_grupo_no_autorizan',function()use($pdo,$id){$_SESSION=['usuario_id'=>45,'grupo_id'=>7];$m=new aguaban_ruta($pdo);rechazo_ruta(fn()=>$m->obtener_ruta($id),RuntimeException::class,403);$idAccion=accion_ruta($pdo,'consulta');$q=$pdo->prepare("INSERT INTO adm_accion_grupo(adm_accion_id,adm_grupo_id,status,usuario_alta_id,usuario_update_id,codigo,codigo_bis,descripcion,descripcion_select) VALUES (?,11,'activo',23,23,'QA-MAL','QA-MAL','QA','QA')");$q->execute([$idAccion]);$grant=(int)$pdo->lastInsertId();rechazo_ruta(fn()=>$m->obtener_ruta($id),RuntimeException::class,403);$pdo->exec('DELETE FROM adm_accion_grupo WHERE id='.$grant);$_SESSION=['usuario_id'=>23,'grupo_id'=>7];});
    caso_ruta('usuario_grupo_accion_y_seccion_inactivos_denegados',function()use($pdo,$admin,$id){foreach([['adm_usuario','id=23'],['adm_grupo','id=7'],['adm_accion','id='.accion_ruta($pdo,'consulta')],['adm_seccion',"descripcion='aguaban_ruta'"]]as[$t,$w]){$pdo->exec("UPDATE $t SET status='inactivo' WHERE $w");try{rechazo_ruta(fn()=>$admin->obtener_ruta($id),RuntimeException::class,403);}finally{$pdo->exec("UPDATE $t SET status='activo' WHERE $w");}}});
    caso_ruta('revocacion_vigente_detectada_por_modelo_existente',function()use($pdo,$admin,$id){$a=accion_ruta($pdo,'modifica_bd');$pdo->exec("UPDATE adm_accion_grupo SET status='inactivo' WHERE adm_accion_id=$a AND adm_grupo_id=7");try{rechazo_ruta(fn()=>$admin->actualizar_ruta($id,entrada_ruta('NO-REVOCADO')),RuntimeException::class,403);}finally{$pdo->exec("UPDATE adm_accion_grupo SET status='activo' WHERE adm_accion_id=$a AND adm_grupo_id=7");}});
    caso_ruta('anonimo_y_usuario_inexistente_denegados',function()use($pdo,$id){foreach([0,999999]as$u){$_SESSION=[];$m=new aguaban_ruta($pdo,$u);rechazo_ruta(fn()=>$m->obtener_ruta($id),RuntimeException::class,403);}$_SESSION=['usuario_id'=>23,'grupo_id'=>7];});
    caso_ruta('eliminacion_bloqueada_por_fk_con_error_claro',function()use($admin,$pdo,$id){$pdo->exec('CREATE TABLE qa_ruta_hija (id BIGINT PRIMARY KEY, aguaban_ruta_id BIGINT NOT NULL, FOREIGN KEY (aguaban_ruta_id) REFERENCES aguaban_ruta(id)) ENGINE=InnoDB');$pdo->exec('INSERT INTO qa_ruta_hija VALUES (1,'.$id.')');try{$e=rechazo_ruta(fn()=>$admin->eliminar_ruta($id),RuntimeException::class,409);exigir_ruta(str_contains($e->getMessage(),'relacionados')&&!str_contains($e->getMessage(),'SQLSTATE'),'error_dependencias_claro');exigir_ruta($admin->obtener_ruta($id)['codigo']==='RUTA-CENTRO-01','ruta_conservada');}finally{$pdo->exec('DROP TABLE qa_ruta_hija');}});
    caso_ruta('eliminacion_real_sin_dependencias',function()use($admin,$id){$r=$admin->eliminar_ruta($id);exigir_ruta($r['id']===$id&&$r['codigo']==='RUTA-CENTRO-01','resultado_eliminar');rechazo_ruta(fn()=>$admin->obtener_ruta($id),RuntimeException::class,404);});
    caso_ruta('modelo_independiente_sin_crud_heredado_inseguro',function(){exigir_ruta(!is_subclass_of(aguaban_ruta::class,\base\orm\modelo::class),'sin_herencia_crud');exigir_ruta(!method_exists(aguaban_ruta::class,'modifica_bd_base'),'sin_metodo_final_legacy');});
    caso_ruta('editar_no_permite_cambiar_status_con_permiso_revocado',function()use($pdo,$admin){$r=$admin->crear_ruta(entrada_ruta('RUTA-STATUS-ACL'));$id=(int)$r['id'];$a=accion_ruta($pdo,'status');$pdo->exec("UPDATE adm_accion_grupo SET status='inactivo' WHERE adm_accion_id=$a AND adm_grupo_id=7");try{$antes=$admin->obtener_ruta($id);rechazo_ruta(fn()=>$admin->actualizar_ruta($id,entrada_ruta('RUTA-STATUS-ACL',['status'=>'inactivo'])),RuntimeException::class,403);exigir_ruta($admin->obtener_ruta($id)===$antes,'estado_auditoria_hash_sin_cambios');$r=$admin->actualizar_ruta($id,entrada_ruta('RUTA-STATUS-ACL',['descripcion'=>'Edición permitida sin cambio de estado']));exigir_ruta($r['status']==='activo'&&$r['descripcion']==='Edición permitida sin cambio de estado','otros_campos_permitidos');}finally{$pdo->exec("UPDATE adm_accion_grupo SET status='activo' WHERE adm_accion_id=$a AND adm_grupo_id=7");}});
    require __DIR__.'/probar_controlador.php';
    fixture_ruta_legada($pdo);
    caso_ruta('adaptacion_legado_conserva_vinculos_y_acl', function() use ($pdo) {
        $antes = tablas_ruta($pdo);
        $ddl = $pdo->query('SHOW CREATE TABLE aguaban_ruta')->fetch(PDO::FETCH_NUM)[1];
        $plan = AguabanRutaMigracion::preparar($pdo);
        exigir_ruta($plan['adaptar_legado'] && !$plan['crear_tabla'], 'plan_heredado');
        exigir_ruta($antes === tablas_ruta($pdo) && $ddl === $pdo->query('SHOW CREATE TABLE aguaban_ruta')->fetch(PDO::FETCH_NUM)[1], 'plan_sin_ddl');
        AguabanRutaMigracion::preparar($pdo, true);
        $esperado = $antes;
        $esperado['aguaban_ruta'][0] = array_slice($antes['aguaban_ruta'][0], 0, 3) + ['sector' => null] + array_slice($antes['aguaban_ruta'][0], 3);
        exigir_ruta($esperado === tablas_ruta($pdo), 'relaciones_datos_acl_preservados');
        exigir_ruta(!AguabanRutaMigracion::preparar($pdo, true)['adaptar_legado'], 'idempotencia_legado');
        rechazo_ruta(fn() => $pdo->exec('DELETE FROM dp_colonia_postal WHERE id=10'), PDOException::class);
        rechazo_ruta(fn() => $pdo->exec('DELETE FROM aguaban_ruta WHERE id=1'), PDOException::class);
    });
    caso_ruta('reversion_legado_solo_sin_perdida_de_datos', function() use ($pdo, $admin) {
        $antes = tablas_ruta($pdo);
        AguabanRutaMigracion::revertirAdaptacion($pdo);
        exigir_ruta(AguabanRutaMigracion::preparar($pdo)['adaptar_legado'], 'reversion_efectiva');
        AguabanRutaMigracion::preparar($pdo, true);
        exigir_ruta($antes === tablas_ruta($pdo), 'reversion_preserva_vinculos');
        $admin->actualizar_ruta(1, entrada_ruta('LEGADA', ['sector' => 'Norte']));
        rechazo_ruta(fn() => AguabanRutaMigracion::revertirAdaptacion($pdo), RuntimeException::class);
        exigir_ruta($admin->obtener_ruta(1)['sector'] === 'Norte', 'sector_preservado');
    });
    caso_ruta('crud_y_filtro_sector_en_esquema_adaptado', function() use ($pdo, $admin) {
        $r = $admin->crear_ruta(entrada_ruta('NUEVA', ['sector' => 'Sur']));
        exigir_ruta($r['dp_colonia_postal_id'] === null, 'colonia_opcional');
        $id = (int)$r['id'];
        $admin->actualizar_ruta($id, entrada_ruta('NUEVA', ['sector' => 'Norte']));
        exigir_ruta($admin->listar_rutas(['sector' => 'Norte'])['total'] === 2, 'filtro_sector');
        exigir_ruta((int)$admin->obtener_ruta(1)['dp_colonia_postal_id'] === 10, 'colonia_original');
        $admin->actualizar_ruta(1, entrada_ruta('LEGADA'));
        $admin->actualizar_ruta($id, entrada_ruta('NUEVA'));
        rechazo_ruta(fn() => AguabanRutaMigracion::revertirAdaptacion($pdo), RuntimeException::class);
        exigir_ruta($admin->obtener_ruta($id)['dp_colonia_postal_id'] === null, 'sin_colonia_inventada');
        $admin->eliminar_ruta($id);
        rechazo_ruta(fn() => $admin->eliminar_ruta(1), RuntimeException::class, 409);
    });
    $codigo=0;
} catch(Throwable $e) { $fallo=['tipo'=>get_class($e),'mensaje'=>$e->getMessage()]; }
finally {
    if($pdo->inTransaction())$pdo->rollBack();
    $pdo->exec('SET FOREIGN_KEY_CHECKS=0'); foreach($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as$t)$pdo->exec('DROP TABLE `'.$t.'`');$pdo->exec('SET FOREIGN_KEY_CHECKS=1');
    $limpieza=$pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN)===[]; $salida=ob_get_clean();
}
echo json_encode(['estado'=>$codigo===0?'PASS_AGUABAN_RUTA_BD':'BLOQUEADO','casos'=>$casos,'casos_ejecutados'=>count($casos),'aserciones'=>$aserciones,'fuentes'=>$fuentes,'fallo'=>$fallo,'limpieza_confirmada'=>$limpieza,'salida_interna_presente'=>$salida!=='','sql_estricto'=>true,'alcance'=>'CRUD, catálogo ACL, controlador y vistas reales en MariaDB efímera aislada; solo datos ficticios, sin sesiones reales ni PAC.'],JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),"\n";
exit($codigo);
