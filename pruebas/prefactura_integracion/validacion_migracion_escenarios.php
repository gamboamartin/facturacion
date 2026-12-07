<?php
declare(strict_types=1);
// Incluido únicamente por el escenario de laboratorio efímero y sus helpers sintéticos.
require_once '/var/www/html/facturacion/tools/migrations/_prefactura_validacion.php';
$validacionDiario=null;
$validacionAclAnterior=q_pf('SELECT * FROM adm_accion_grupo ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$validacionFiscalAnterior=fiscal_pf();
caso_pf('validacion_migracion_plan_sin_escrituras',function()use($p){
 $antes=q_pf('SELECT * FROM adm_accion ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
 $r=PrefacturaValidacionMigracion::preparar($p,[1]);
 check_pf($r['estado']==='PLAN_SOLO_LECTURA'&&count($r['tablas_pendientes'])===5&&count($r['acciones_pendientes'])===6,'Plan de validación incompleto');
 check_pf(q_pf('SELECT * FROM adm_accion ORDER BY id')->fetchAll(PDO::FETCH_ASSOC)===$antes,'Plan escribió acciones');
 check_pf((int)q_pf("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME LIKE 'fc_prefactura_validacion_%'")->fetchColumn()===0,'Plan creó tablas');
 rechaza_pf(fn()=>PrefacturaValidacionMigracion::preparar($p,[1],true,fn($j)=>null),'Aceptó crear acciones sin autorización explícita');
 check_pf((int)q_pf("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME LIKE 'fc_prefactura_validacion_%'")->fetchColumn()===0,'Rechazo creó tablas');
});
caso_pf('validacion_migracion_aplica_solo_perfiles_explicitos_sin_excepcion',function()use($p,&$validacionDiario,$validacionFiscalAnterior){
 $r=PrefacturaValidacionMigracion::preparar($p,[1],true,function($j)use(&$validacionDiario){$validacionDiario=$j;},true);
 check_pf($r['estado']==='APLICADO'&&is_array($validacionDiario),'Aplicación sin diario');
 check_pf(count($validacionDiario['filas_nuevas']['adm_accion'])===6&&count($validacionDiario['filas_nuevas']['adm_accion_grupo'])===5,'Concesión inicial incorrecta');
 $c=q_pf('SELECT * FROM fc_prefactura_validacion_config')->fetchAll(PDO::FETCH_ASSOC);
 check_pf(count($c)===1&&(int)$c[0]['id']===1&&(int)$c[0]['exigir_prefactura']===0&&(int)$c[0]['permitir_excepciones']===0,'Activó una política restrictiva por defecto');
 check_pf((int)q_pf('SELECT COUNT(*) FROM fc_prefactura_validacion_proceso')->fetchColumn()===0,'Instaló un proceso activo');
 check_pf((int)q_pf("SELECT COUNT(*) FROM adm_accion_grupo g INNER JOIN adm_accion a ON a.id=g.adm_accion_id INNER JOIN adm_seccion s ON s.id=a.adm_seccion_id WHERE s.descripcion='fc_prefactura' AND a.descripcion='validacion_excepcion'")->fetchColumn()===0,'Otorgó excepción por defecto');
 check_pf(q_pf("SELECT a.visible FROM adm_accion a INNER JOIN adm_seccion s ON s.id=a.adm_seccion_id WHERE s.descripcion='fc_prefactura' AND a.descripcion='mis_validaciones'")->fetchColumn()==='activo','La bandeja del revisor no es descubrible');
 check_pf((int)q_pf("SELECT COUNT(*) FROM adm_accion a INNER JOIN adm_seccion s ON s.id=a.adm_seccion_id WHERE s.descripcion='fc_prefactura' AND a.descripcion IN ('procesos_validacion','enviar_validacion','consulta_validacion','validar_prefactura','validacion_excepcion') AND a.visible='activo'")->fetchColumn()===0,'Hizo visibles acciones auxiliares');
 check_pf(fiscal_pf()===$validacionFiscalAnterior,'Migración modificó factura');
});
caso_pf('validacion_migracion_idempotencia_preserva_politica',function()use($p){
 q_pf('UPDATE fc_prefactura_validacion_config SET exigir_prefactura=1,permitir_excepciones=1,revision=revision+1 WHERE id=1');
 $antes=q_pf('SELECT * FROM fc_prefactura_validacion_config')->fetchAll(PDO::FETCH_ASSOC);
 $r=PrefacturaValidacionMigracion::preparar($p,[1],true,fn($j)=>null);
 check_pf($r['filas_nuevas']===[],'Idempotencia duplicó acciones o permisos');
 check_pf(q_pf('SELECT * FROM fc_prefactura_validacion_config')->fetchAll(PDO::FETCH_ASSOC)===$antes,'Idempotencia reescribió política');
});
caso_pf('validacion_migracion_rechaza_accion_y_permiso_revocados',function()use($p){
 $id=(int)q_pf("SELECT a.id FROM adm_accion a INNER JOIN adm_seccion s ON s.id=a.adm_seccion_id WHERE s.descripcion='fc_prefactura' AND a.descripcion='validar_prefactura'")->fetchColumn();
 q_pf("UPDATE adm_accion SET status='inactivo' WHERE id=?",[$id]);
 try{rechaza_pf(fn()=>PrefacturaValidacionMigracion::preparar($p,[1],true,fn($j)=>null,true),'Reactivó acción revocada');check_pf(q_pf('SELECT status FROM adm_accion WHERE id=?',[$id])->fetchColumn()==='inactivo','Alteró acción revocada');}
 finally{q_pf("UPDATE adm_accion SET status='activo' WHERE id=?",[$id]);}
 q_pf("UPDATE adm_accion_grupo SET status='inactivo' WHERE adm_accion_id=? AND adm_grupo_id=1",[$id]);
 try{rechaza_pf(fn()=>PrefacturaValidacionMigracion::preparar($p,[1],true,fn($j)=>null,true),'Reactivó permiso revocado');check_pf(q_pf('SELECT status FROM adm_accion_grupo WHERE adm_accion_id=? AND adm_grupo_id=1',[$id])->fetchColumn()==='inactivo','Alteró permiso revocado');}
 finally{q_pf("UPDATE adm_accion_grupo SET status='activo' WHERE adm_accion_id=? AND adm_grupo_id=1",[$id]);}
});
// Los ejercicios de revocación cambian fecha_update: un diario debe reflejar el catálogo intacto
// de una instalación nueva, nunca ignorar cambios reales para forzar una reversa.
caso_pf('validacion_migracion_reversa_rechaza_ediciones_posteriores',function()use($p,&$validacionDiario){
 $id=(int)array_key_first($validacionDiario['filas_nuevas']['adm_accion']);
 q_pf('UPDATE adm_accion SET titulo=? WHERE id=?',['Cambio posterior de QA',$id]);
 rechaza_pf(fn()=>PrefacturaValidacionMigracion::revertir($p,$validacionDiario),'Revirtió una acción editada posteriormente');
 check_pf(q_pf('SELECT titulo FROM adm_accion WHERE id=?',[$id])->fetchColumn()==='Cambio posterior de QA','Reversa alteró cambio posterior');
 // Restauración exacta del fixture sintético, incluyendo auditoría, para probar otra ruta de reversa.
 foreach(['adm_accion','adm_accion_grupo']as$t)foreach($validacionDiario['filas_nuevas'][$t]as$rid=>$fila){
  $cols=array_keys($fila);$q=$p->prepare('UPDATE '.$t.' SET '.implode(',',array_map(fn($c)=>'`'.$c.'`=?',$cols)).' WHERE id=?');$q->execute([...array_values($fila),$rid]);
 }
});
caso_pf('validacion_migracion_reversa_conserva_configuracion_y_otros_permisos',function()use($p,&$validacionDiario,$validacionAclAnterior,$validacionFiscalAnterior){
 $config=q_pf('SELECT * FROM fc_prefactura_validacion_config')->fetchAll(PDO::FETCH_ASSOC);
 $r=PrefacturaValidacionMigracion::revertir($p,$validacionDiario);
 check_pf($r['estado']==='CATALOGO_REVERTIDO','Reversa de catálogo falló');
 check_pf(q_pf('SELECT * FROM fc_prefactura_validacion_config')->fetchAll(PDO::FETCH_ASSOC)===$config,'Reversa perdió configuración');
 check_pf(q_pf('SELECT * FROM adm_accion_grupo ORDER BY id')->fetchAll(PDO::FETCH_ASSOC)===$validacionAclAnterior,'Reversa alteró otros permisos');
 check_pf(fiscal_pf()===$validacionFiscalAnterior,'Reversa alteró factura');
 check_pf((int)q_pf("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME LIKE 'fc_prefactura_validacion_%'")->fetchColumn()===5,'Reversa eliminó tablas operativas');
});
caso_pf('validacion_migracion_diario_fallido_revierte_catalogo',function()use($p){
 $antes=q_pf('SELECT * FROM adm_accion ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
 rechaza_pf(fn()=>PrefacturaValidacionMigracion::preparar($p,[1],true,static function($j){throw new RuntimeException('Fallo ficticio de diario');},true),'Confirmó catálogo sin diario durable');
 check_pf(q_pf('SELECT * FROM adm_accion ORDER BY id')->fetchAll(PDO::FETCH_ASSOC)===$antes,'Fallo del diario dejó acciones');
});
caso_pf('validacion_migracion_reinstala_para_escenarios_funcionales',function()use($p,&$validacionDiario){
 q_pf('UPDATE fc_prefactura_validacion_config SET exigir_prefactura=0,permitir_excepciones=0,revision=revision+1 WHERE id=1');
 PrefacturaValidacionMigracion::preparar($p,[1],true,function($j)use(&$validacionDiario){$validacionDiario=$j;},true);
 check_pf((int)q_pf("SELECT COUNT(*) FROM adm_accion a INNER JOIN adm_seccion s ON s.id=a.adm_seccion_id WHERE s.descripcion='fc_prefactura' AND a.descripcion IN ('procesos_validacion','enviar_validacion','mis_validaciones','consulta_validacion','validar_prefactura','validacion_excepcion')")->fetchColumn()===6,'Reinstalación incompleta');
});
