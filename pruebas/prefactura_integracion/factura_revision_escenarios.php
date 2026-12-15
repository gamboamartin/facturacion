<?php
declare(strict_types=1);
use gamboamartin\facturacion\models\_factura_revision;
use gamboamartin\facturacion\models\_factura_revision_reglas;

// Se ejecuta primero la batería anterior completa: ninguna expectativa histórica se sustituye.
ob_start();
try { require '/tests/escenario.php'; $baseline=json_decode((string)ob_get_contents(),true,512,JSON_THROW_ON_ERROR); }
finally { ob_end_clean(); }
$registroAnterior=json_decode(file_get_contents('/tests/registro.json'),true,512,JSON_THROW_ON_ERROR);
if(($baseline['estado']??'')!=='PASS_PREFACTURA_SQL_CASOS'||$baseline['casos']!==$registroAnterior['casos'])throw new RuntimeException('El baseline SQL anterior no fue completado exactamente.');
$casos=[];$aserciones=0;
function revision_qa(int $usuario=1):_factura_revision{return new _factura_revision($GLOBALS['p'],$usuario);}
function configurar_revision_qa(string $politica='conservar',bool $revisar=true):array
{
    $c=revision_qa()->configuracion();
    return revision_qa()->guardar_configuracion(['revision'=>$c['revision'],'politica_origen'=>$politica,'revisar_cambios'=>$revisar]);
}
function nueva_factura_revision_qa(int $minimo=0,string $modo='informativa',?int $segundoRevisor=null,?array $datos=null):array
{
    static $n=0;$n++;
    $d=proceso_validacion_pf(['modo'=>$modo]);$d['codigo']='FRQA'.$n;$d['prioridad']=100000;
    $d['config']['etapas'][0]['evidencia']=['minimo'=>$minimo,'instrucciones'=>'Documento de soporte del cobro'];
    if($segundoRevisor!==null){
        $d['config']['etapas'][0]['regla']='todos';
        $d['config']['etapas'][0]['responsables']=[2,$segundoRevisor];
    }
    validacion_pf()->guardar_proceso($d);
    $pf=nuevo_pf()->crear($datos??datos_validacion_pf());$s=validacion_pf()->enviar($pf['id'],$pf['revision']);
    if($minimo){$files=[];for($i=0;$i<$minimo;$i++)$files[]=archivo_evidencia_qa('Soporte'.$i.'.pdf');$s=subir_evidencia_qa($s,$files);}
    $s=aprobar_evidencia_qa($s);
    if($segundoRevisor!==null)$s=aprobar_evidencia_qa($s,$segundoRevisor);
    $f=convertir_pf($pf['id'],$pf['revision'],'2026-12-07');$pf=nuevo_pf()->obtener($pf['id']);
    return ['prefactura'=>$pf,'factura_id'=>$f['fc_factura_id'],'solicitud'=>$s];
}
function importe_factura_revision_qa(int $id,string $importe):void
{
    $p=$GLOBALS['p'];$p->beginTransaction();
    try {
        q_pf('UPDATE fc_partida SET valor_unitario=?,sub_total_base=?,sub_total=?,total=? WHERE fc_factura_id=?',[$importe,$importe,$importe,$importe,$id]);
        q_pf('UPDATE fc_factura SET sub_total_base=?,sub_total=?,total=?,saldo=? WHERE id=?',[$importe,$importe,$importe,$importe,$id]);
        $p->commit();
    }catch(Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
}

caso_pf('factura_revision_ausente_conserva_instalacion_anterior',function()use($p){
    check_pf(!_factura_revision::disponible($p),'Activó la revisión sin migración');
    check_pf(revision_qa()->configuracion()['habilitado']===false,'La configuración ausente simula activación');
});
caso_pf('factura_revision_instalacion_aditiva_y_default_seguro',function()use($p){
    require_once '/var/www/html/facturacion/tools/migrations/_factura_revision.php';
    $antes=fiscal_pf();$acl=q_pf('SELECT * FROM adm_accion_grupo ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    $plan=FacturaRevisionMigracion::preparar($p);check_pf($plan['estado']==='PLAN_SOLO_LECTURA'&&count($plan['tablas_por_crear'])===2,'El plan escribió o no detectó las tablas nuevas');
    $journal=[];$instalado=FacturaRevisionMigracion::preparar($p,true,static function(array $j)use(&$journal):void{$journal[]=$j;});
    check_pf($instalado['estado']==='APLICADO'&&count($instalado['tablas_creadas'])===2&&count($journal)>=3,'La instalación no verificó sus DDL e intención');
    $otra=FacturaRevisionMigracion::preparar($p,true,static function(array $j):void{});check_pf($otra['tablas_creadas']===[],'La repetición duplicó tablas');
    check_pf(q_pf('SELECT * FROM adm_accion_grupo ORDER BY id')->fetchAll(PDO::FETCH_ASSOC)===$acl,'La instalación modificó permisos');
    $c=revision_qa()->configuracion();check_pf($c['habilitado']&&$c['politica_origen']==='conservar'&&$c['revisar_cambios']&&$c['revision']===1,'Configuración inicial incorrecta');
    check_pf(fiscal_pf()===$antes,'La instalación cambió documentos fiscales');
    $politica=validacion_pf()->administracion()['politica'];validacion_pf()->guardar_politica(['revision'=>$politica['revision'],'exigir_prefactura'=>false,'permitir_excepciones'=>false]);
});
caso_pf('factura_revision_config_solo_administrador_y_optimista',function(){
    $c=revision_qa()->configuracion();rechaza_pf(fn()=>revision_qa(2)->guardar_configuracion(['revision'=>$c['revision'],'politica_origen'=>'adenda','revisar_cambios'=>true]),'Un revisor cambió la política');
    configurar_revision_qa();rechaza_pf(fn()=>revision_qa()->guardar_configuracion(['revision'=>$c['revision'],'politica_origen'=>'adenda','revisar_cambios'=>true]),'La revisión obsoleta sobrescribió configuración');
    check_pf(revision_qa()->configuracion()['politica_origen']==='conservar','El rechazo cambió la política');
});
// La acción de editar factura se concede sólo al actor sintético de esta nueva suite.
$idAccion=(int)q_pf('SELECT MAX(id)+1 FROM adm_accion')->fetchColumn();
$insert('adm_accion',['id'=>$idAccion,'adm_seccion_id'=>1,'descripcion'=>'modifica','codigo'=>'QA-FR-MOD','codigo_bis'=>'QA-FR-MOD','alias'=>'QA-FR-MOD','descripcion_select'=>'QA-FR-MOD','seguridad'=>'activo']);
q_pf("INSERT INTO adm_accion_grupo(adm_accion_id,adm_grupo_id,codigo,descripcion) VALUES(?,1,'QA-FR-MOD','Editar factura sintética')",[$idAccion]);
$revisionFixtures=[];
caso_pf('factura_revision_aprobacion_informativa_protege_conversion',function()use(&$revisionFixtures){
    $f=nueva_factura_revision_qa();$revisionFixtures['base']=$f;
    $actual=(new \gamboamartin\facturacion\models\_prefactura_validacion_documento($GLOBALS['p']))->factura($f['factura_id'],false);
    $a=_factura_revision_reglas::comparable($f['prefactura'],true);$b=_factura_revision_reglas::comparable($actual['documento']);$diff=[];
    foreach(array_keys($a)as$campo)if($a[$campo]!==$b[$campo])$diff[$campo]=['prefactura'=>$a[$campo],'factura'=>$b[$campo]];
    check_pf($a===$b,'La conversión idéntica no compara igual: '.json_encode($diff,JSON_UNESCAPED_UNICODE));
    check_pf(guardia_validacion_pf($f['factura_id'])===true,'La aprobación informativa no protege la factura vinculada');
    $r=revision_qa(2)->resumen($f['factura_id']);check_pf($r['puede_ver_expediente']&&!$r['puede_enviar'],'El revisor necesita permisos de edición de factura');
    check_pf(!$r['cambio_cobro'],'Una conversión idéntica requiere revisión nueva');
});
caso_pf('factura_revision_cambio_importe_bloquea_y_no_toca_prefactura',function()use(&$revisionFixtures){
    $f=$revisionFixtures['base'];$antes=q_pf('SELECT * FROM fc_prefactura WHERE id=?',[$f['prefactura']['id']])->fetch(PDO::FETCH_ASSOC);
    importe_factura_revision_qa($f['factura_id'],'120.00');rechaza_pf(fn()=>guardia_validacion_pf($f['factura_id']),'Permitió cobrar un importe no aprobado');
    $r=revision_qa(2)->resumen($f['factura_id']);check_pf($r['estado']==='requiere_revision'&&$r['cambio_cobro'],'El resumen conserva una aprobación obsoleta');
    check_pf(q_pf('SELECT * FROM fc_prefactura WHERE id=?',[$f['prefactura']['id']])->fetch(PDO::FETCH_ASSOC)===$antes,'El cambio reescribió la prefactura');
});
caso_pf('factura_revision_motivo_obligatorio_y_aprobar_nueva_captura',function()use(&$revisionFixtures){
    $f=$revisionFixtures['base'];$revision=$f['prefactura']['revision'];
    rechaza_pf(fn()=>revision_qa()->enviar($f['factura_id'],$revision,'Breve'),'Reenvió sin un motivo suficiente');
    $s=revision_qa()->enviar($f['factura_id'],$revision,'El importe cambió y necesita una nueva revisión de cobro.');
    check_pf($s['solicitud']['tipo_documento']==='factura'&&$s['solicitud']['factura_id']===$f['factura_id'],'La revisión no corresponde a la factura');
    rechaza_pf(fn()=>guardia_validacion_pf($f['factura_id']),'Timbró mientras espera una nueva aprobación');
    $s=aprobar_evidencia_qa($s);check_pf(guardia_validacion_pf($f['factura_id'])===true,'La factura aprobada no puede continuar');$revisionFixtures['base']['solicitud']=$s;
});
caso_pf('factura_revision_cambios_administrativos_no_invalidan_cobro',function()use(&$revisionFixtures){
    $f=$revisionFixtures['base'];$antes=q_pf('SELECT folio,serie FROM fc_factura WHERE id=?',[$f['factura_id']])->fetch(PDO::FETCH_ASSOC);
    q_pf("UPDATE fc_factura SET observaciones='Una nota administrativa distinta',folio='QA-FOLIO-VISIBLE',serie='QA' WHERE id=?",[$f['factura_id']]);
    try{check_pf(guardia_validacion_pf($f['factura_id'])===true,'Un dato administrativo invalidó el cobro aprobado');
        check_pf(!revision_qa(2)->resumen($f['factura_id'])['cambio_cobro'],'El resumen informa un cambio económico inexistente');}
    finally{q_pf('UPDATE fc_factura SET folio=?,serie=? WHERE id=?',[$antes['folio'],$antes['serie'],$f['factura_id']]);}
});
function correo_factura_revision_qa(int $fid,string $email):void
{
    $insert=$GLOBALS['insert'];$id=(int)q_pf('SELECT COALESCE(MAX(id),0)+1 FROM com_email_cte')->fetchColumn();
    $insert('com_email_cte',['id'=>$id,'com_cliente_id'=>1,'descripcion'=>$email,'codigo'=>'QA-FR-MAIL'.$id,'codigo_bis'=>'QA-FR-MAIL'.$id,'alias'=>'QA-FR-MAIL'.$id,'descripcion_select'=>$email]);
    $enlace=(int)q_pf('SELECT COALESCE(MAX(id),0)+1 FROM fc_email')->fetchColumn();
    // fc_email es la tabla FC derivada del esquema CP en escenario.php, fuera del mapa del insert genérico.
    $codigo='QA-FR-LINK'.$enlace;
    q_pf("INSERT INTO fc_email(id,codigo,status,usuario_alta_id,usuario_update_id,descripcion_select,alias,codigo_bis,descripcion,com_email_cte_id,fc_factura_id) VALUES(?,?,'activo',1,1,?,?,?,?,?,?)",[$enlace,$codigo,$codigo,$codigo,$codigo,$email,$id,$fid]);
}
caso_pf('factura_revision_origen_sin_huella_economica_exige_cotejo_unico',function(){
    $f=nueva_factura_revision_qa();correo_factura_revision_qa($f['factura_id'],'primero@example.invalid');
    rechaza_pf(fn()=>guardia_validacion_pf($f['factura_id']),'El origen sin firma económica aprobó silenciosamente una captura distinta');
    $r=revision_qa(2)->resumen($f['factura_id']);check_pf($r['estado']==='requiere_revision'&&!$r['cambio_cobro']&&$r['verificacion_origen_pendiente'],'La verificación histórica simula un cambio de cobro');
    $s=revision_qa()->enviar($f['factura_id'],$f['prefactura']['revision'],'Se coteja la factura actual para establecer una firma de cobro verificable.');$s=aprobar_evidencia_qa($s);
    check_pf(guardia_validacion_pf($f['factura_id'])===true,'No confirmó la factura cotejada');
    correo_factura_revision_qa($f['factura_id'],'segundo@example.invalid');check_pf(guardia_validacion_pf($f['factura_id'])===true,'La firma económica nueva bloqueó cambiar únicamente un correo');
    check_pf(!revision_qa(2)->resumen($f['factura_id'])['cambio_cobro'],'Un correo posterior se presenta como nuevo cobro');
});
caso_pf('factura_revision_importe_calculado_partida_no_elude_firma',function()use(&$revisionFixtures){
    $fid=$revisionFixtures['base']['factura_id'];$fila=q_pf('SELECT id,sub_total_base FROM fc_partida WHERE fc_factura_id=? ORDER BY id LIMIT 1',[$fid])->fetch(PDO::FETCH_ASSOC);
    q_pf('UPDATE fc_partida SET sub_total_base=sub_total_base+1 WHERE id=?',[$fila['id']]);
    try{rechaza_pf(fn()=>guardia_validacion_pf($fid),'Un importe de partida alterado eludió la firma sin cambiar cantidad/precio/total de cabecera');
        $r=revision_qa(2)->resumen($fid);check_pf($r['cambio_cobro']&&$r['cambios']!==[],'No informó el importe calculado de partida que cambió');}
    finally{q_pf('UPDATE fc_partida SET sub_total_base=? WHERE id=?',[$fila['sub_total_base'],$fila['id']]);}
});
caso_pf('factura_revision_datos_fiscales_y_cambio_efectivo_bloquean',function()use(&$revisionFixtures){
    $fid=$revisionFixtures['base']['factura_id'];$original=q_pf('SELECT monto FROM com_tipo_cambio WHERE id=(SELECT com_tipo_cambio_id FROM fc_factura WHERE id=?)',[$fid])->fetchColumn();
    q_pf('UPDATE com_tipo_cambio SET monto=2 WHERE id=(SELECT com_tipo_cambio_id FROM fc_factura WHERE id=?)',[$fid]);
    try{rechaza_pf(fn()=>guardia_validacion_pf($fid),'El cambio de tipo de cambio efectivo no invalidó la aprobación');}
    finally{q_pf('UPDATE com_tipo_cambio SET monto=? WHERE id=(SELECT com_tipo_cambio_id FROM fc_factura WHERE id=?)',[$original,$fid]);}
});
caso_pf('factura_revision_captura_obsoleta_no_admite_decision',function(){
    $f=nueva_factura_revision_qa();importe_factura_revision_qa($f['factura_id'],'130.00');
    $s=revision_qa()->enviar($f['factura_id'],$f['prefactura']['revision'],'Nuevo importe comprobado antes de solicitar la revisión.');
    importe_factura_revision_qa($f['factura_id'],'140.00');
    rechaza_pf(fn()=>aprobar_evidencia_qa($s),'El revisor aprobó una captura distinta de la factura actual');
    check_pf((int)q_pf('SELECT COUNT(*) FROM fc_prefactura_validacion_decision WHERE solicitud_id=?',[$s['solicitud']['id']])->fetchColumn()===0,'La decisión rechazada dejó una aprobación');
});
caso_pf('factura_revision_origen_coincidir_no_acepta_adenda_ni_diferencias',function(){
    configurar_revision_qa('coincidir');$f=nueva_factura_revision_qa();importe_factura_revision_qa($f['factura_id'],'150.00');
    $antes=q_pf('SELECT * FROM fc_prefactura WHERE id=?',[$f['prefactura']['id']])->fetch(PDO::FETCH_ASSOC);
    rechaza_pf(fn()=>revision_qa()->enviar($f['factura_id'],$f['prefactura']['revision'],'El importe difiere del documento comercial de origen.'),'Permitió ignorar la coincidencia obligatoria');
    rechaza_pf(fn()=>revision_qa()->autorizar_adenda($f['factura_id'],$f['prefactura']['revision'],'No puede utilizarse una adenda para omitir esta política.'),'La adenda eludió la coincidencia obligatoria');
    check_pf(q_pf('SELECT * FROM fc_prefactura WHERE id=?',[$f['prefactura']['id']])->fetch(PDO::FETCH_ASSOC)===$antes,'El rechazo alteró la prefactura');
    importe_factura_revision_qa($f['factura_id'],'100.00');check_pf(guardia_validacion_pf($f['factura_id'])===true,'Corregir la factura al origen no recupera la aprobación original');
    configurar_revision_qa('conservar');
});
caso_pf('factura_revision_adenda_auditada_no_equivale_aprobacion',function()use(&$revisionFixtures){
    configurar_revision_qa('adenda');$f=nueva_factura_revision_qa();importe_factura_revision_qa($f['factura_id'],'160.00');$revisionFixtures['adenda']=$f;
    rechaza_pf(fn()=>revision_qa(2)->autorizar_adenda($f['factura_id'],$f['prefactura']['revision'],'Cambio documentado con autorización explícita del administrador.'),'Un revisor registró una adenda administrativa');
    rechaza_pf(fn()=>revision_qa()->enviar($f['factura_id'],$f['prefactura']['revision'],'El importe cambió antes de registrar la adenda obligatoria.'),'Se omitió la adenda requerida');
    $before=q_pf('SELECT * FROM fc_prefactura WHERE id=?',[$f['prefactura']['id']])->fetch(PDO::FETCH_ASSOC);
    revision_qa()->autorizar_adenda($f['factura_id'],$f['prefactura']['revision'],'El nuevo importe se respalda con una rectificación documentada.');
    check_pf((int)q_pf('SELECT COUNT(*) FROM fc_factura_revision_adenda WHERE factura_id=?',[$f['factura_id']])->fetchColumn()===1,'No registró la adenda');
    check_pf(q_pf('SELECT * FROM fc_prefactura WHERE id=?',[$f['prefactura']['id']])->fetch(PDO::FETCH_ASSOC)===$before,'La adenda reescribió el origen');
    rechaza_pf(fn()=>guardia_validacion_pf($f['factura_id']),'La adenda aprobó automáticamente el nuevo cobro');
    $s=revision_qa()->enviar($f['factura_id'],$f['prefactura']['revision'],'Solicito validar el importe respaldado por la adenda registrada.');$s=aprobar_evidencia_qa($s);
    check_pf(guardia_validacion_pf($f['factura_id'])===true,'La nueva factura aprobada con adenda no puede continuar');
    configurar_revision_qa('conservar');
});
caso_pf('factura_revision_evidencia_origen_no_satisface_minimo_nuevo',function()use(&$revisionFixtures){
    $f=nueva_factura_revision_qa(1);importe_factura_revision_qa($f['factura_id'],'170.00');
    $s=revision_qa()->enviar($f['factura_id'],$f['prefactura']['revision'],'El cobro cambió y se necesita evidencia de la nueva versión.');
    $e=revision_qa(2)->expediente($f['factura_id']);check_pf(count($e['archivos'])===1&&$e['archivos'][0]['heredada'],'No presentó la evidencia heredada del origen');
    check_pf($s['etapas'][0]['evidencia']['actuales']===0&&$s['etapas'][0]['evidencia']['faltantes']===1,'La evidencia heredada completó el mínimo de otra versión');
    rechaza_pf(fn()=>aprobar_evidencia_qa($s),'Aprobó con evidencia exclusiva de la versión anterior');
    $s=subir_evidencia_qa($s,[archivo_evidencia_qa('Nueva versión.pdf')]);$s=aprobar_evidencia_qa($s);check_pf(guardia_validacion_pf($f['factura_id'])===true,'No aprobó al completar evidencia nueva');
    $revisionFixtures['evidencia']=['factura'=>$f,'expediente'=>revision_qa(2)->expediente($f['factura_id'])];
});
caso_pf('factura_revision_expediente_revisor_sin_edicion_e_idor_denegado',function()use(&$revisionFixtures){
    $f=$revisionFixtures['evidencia']['factura'];$e=revision_qa(2)->expediente($f['factura_id']);$a=$e['archivos'][0];
    $d=revision_qa(2)->descargar($f['factura_id'],$a['solicitud_id'],$a['id'],evidencia_root_qa());check_pf(is_file($d['ruta'])&&hash_file('sha256',$d['ruta'])===$d['sha256'],'El revisor asignado no puede abrir evidencia íntegra');
    rechaza_pf(fn()=>revision_qa(999)->expediente($f['factura_id']),'Un usuario ajeno abrió el expediente');
    $otra=nueva_factura_revision_qa();rechaza_pf(fn()=>revision_qa(2)->descargar($otra['factura_id'],$a['solicitud_id'],$a['id'],evidencia_root_qa()),'IDOR entre facturas con el mismo revisor');
    foreach($e['archivos']as$archivo)foreach(['ruta','clave','sha256']as$privado)check_pf(!array_key_exists($privado,$archivo),'El expediente publicó metadatos privados');
    check_pf((int)q_pf("SELECT COUNT(*) FROM fc_prefactura_validacion_evento WHERE solicitud_id=? AND tipo='factura_evidencia_consultada'",[$a['solicitud_id']])->fetchColumn()===1,'No conservó evidencia auditada de la consulta');
});
caso_pf('factura_revision_integridad_archivo_sigue_exigida',function()use(&$revisionFixtures){
    $f=$revisionFixtures['evidencia']['factura'];$e=revision_qa(2)->expediente($f['factura_id']);$a=$e['archivos'][0];$d=revision_qa(2)->descargar($f['factura_id'],$a['solicitud_id'],$a['id'],evidencia_root_qa());$bytes=file_get_contents($d['ruta']);
    try{file_put_contents($d['ruta'],'Documento modificado');rechaza_pf(fn()=>revision_qa(2)->descargar($f['factura_id'],$a['solicitud_id'],$a['id'],evidencia_root_qa()),'Abrió evidencia alterada');}
    finally{file_put_contents($d['ruta'],$bytes);}
});
caso_pf('factura_revision_locks_hasta_preparar_xml',function()use(&$revisionFixtures,$p){
    $f=$revisionFixtures['base'];$b=conexion_pf();$b->exec('SET SESSION innodb_lock_wait_timeout=1');$p->beginTransaction();
    try{check_pf(validacion_pf()->exigir_emision($f['factura_id'])===true,'No retuvo la protección');$bloqueada=false;
        try{$q=$b->prepare('UPDATE fc_partida SET descripcion=descripcion WHERE fc_factura_id=?');$q->execute([$f['factura_id']]);}
        catch(PDOException$e){$bloqueada=(int)($e->errorInfo[1]??0)===1205;}
        check_pf($bloqueada,'Una partida cambió durante la generación protegida');
    }finally{if($p->inTransaction())$p->rollBack();}
});
caso_pf('factura_revision_guardia_revalida_y_revierte_antes_del_pac',function()use($p){
    $f=nueva_factura_revision_qa();$fid=$f['factura_id'];$g=new \gamboamartin\facturacion\models\_prefactura_validacion_guardia($p,1);
    $otra=conexion_pf();$otra->exec('SET SESSION innodb_lock_wait_timeout=1');$g->iniciar($fid);
    try{check_pf($p->inTransaction(),'La guardia liberó antes de preparar el XML');$bloqueada=false;
        try{$q=$otra->prepare('UPDATE fc_partida SET descripcion=descripcion WHERE fc_factura_id=?');$q->execute([$fid]);}
        catch(PDOException$e){$bloqueada=(int)($e->errorInfo[1]??0)===1205;}
        check_pf($bloqueada,'Una segunda conexión cambió el documento durante la preparación');
        q_pf('UPDATE fc_factura SET total=999 WHERE id=?',[$fid]);rechaza_pf(fn()=>$g->confirmar($fid),'No revalidó los datos inmediatamente antes del PAC');
    }finally{$g->cancelar();}
    check_pf(!$p->inTransaction()&&(float)q_pf('SELECT total FROM fc_factura WHERE id=?',[$fid])->fetchColumn()===100.0,'La guardia dejó un cambio fallido o transacción activa');
    $g->iniciar($fid);$g->confirmar($fid);check_pf(!$p->inTransaction(),'La confirmación válida mantiene una transacción durante la red');
});
caso_pf('factura_revision_politica_nueva_no_relaja_restriccion_anterior',function(){
    configurar_revision_qa('conservar',false);$f=nueva_factura_revision_qa(0,'bloquear_timbrado');
    check_pf(guardia_validacion_pf($f['factura_id'])===true,'La revisión histórica no conserva su restricción');
    importe_factura_revision_qa($f['factura_id'],'190.00');rechaza_pf(fn()=>guardia_validacion_pf($f['factura_id']),'Desactivar vigilancia adicional eludió una restricción vigente');
    configurar_revision_qa('conservar',true);
});
caso_pf('factura_revision_instalacion_parcial_falla_cerrada',function()use($p,&$revisionFixtures){
    $p->exec('RENAME TABLE fc_factura_revision_adenda TO qa_adenda_temporal');
    try{rechaza_pf(fn()=>guardia_validacion_pf($revisionFixtures['base']['factura_id']),'La instalación parcial permitió timbrar');}
    finally{$p->exec('RENAME TABLE qa_adenda_temporal TO fc_factura_revision_adenda');}
});
caso_pf('prefactura_orientacion_sin_solicitud_csd_inactivo_conserva_consulta',function()use($p){
    $pf=nuevo_pf()->crear(datos_validacion_pf());$csd=(int)$pf['cabecera']['fc_csd_id'];
    $antes=q_pf('SELECT status FROM fc_csd WHERE id=?',[$csd])->fetchColumn();
    $eventos=(int)q_pf('SELECT COUNT(*) FROM fc_prefactura_validacion_evento')->fetchColumn();
    q_pf("UPDATE fc_csd SET status='inactivo' WHERE id=?",[$csd]);
    try{
        $resumen=validacion_pf()->resumen($pf['id']);
        check_pf($resumen['habilitado']&&$resumen['solicitud']===null,'La orientación impidió consultar una prefactura sin revisión');
        check_pf($resumen['control_revision']['conocido']===false,'La orientación afirmó conocer un proceso con certificado inactivo');
        check_pf((int)q_pf('SELECT COUNT(*) FROM fc_prefactura_validacion_evento')->fetchColumn()===$eventos&&!$p->inTransaction(),'La orientación escribió eventos o dejó transacción activa');
        rechaza_pf(fn()=>validacion_pf()->enviar($pf['id'],$pf['revision']),'La orientación relajó el envío de documentos con certificado inactivo');
    }finally{q_pf('UPDATE fc_csd SET status=? WHERE id=?',[$antes,$csd]);}
});

function captura_propuesta_qa(int $facturaId):array
{
    return [
        'factura'=>q_pf('SELECT * FROM fc_factura WHERE id=?',[$facturaId])->fetch(PDO::FETCH_ASSOC),
        'partidas'=>q_pf('SELECT * FROM fc_partida WHERE fc_factura_id=? ORDER BY id',[$facturaId])->fetchAll(PDO::FETCH_ASSOC),
    ];
}

function partida_propuesta_qa(int $id):array
{
    return [$id=>['cantidad'=>'2','valor_unitario'=>'125.00','descuento'=>'10.00']];
}

function enviar_propuesta_qa(array $f,?string $huella=null,int $usuario=1,?array $partidas=null):array
{
    $id=$f['factura_id'];
    $huella??=revision_qa()->resumen($id)['huella_cobro'];
    $partidas??=partida_propuesta_qa((int)captura_propuesta_qa($id)['partidas'][0]['id']);
    return revision_qa($usuario)->proponer($id,$f['prefactura']['revision'],
        'Ajuste de cantidad y precio respaldado por el servicio entregado.',$huella,$partidas);
}

caso_pf('factura_propuesta_conserva_original_hasta_aprobacion_final',function()use($p){
    configurar_revision_qa();
    $revisor=(int)q_pf('SELECT MAX(id)+1 FROM adm_usuario')->fetchColumn();
    clonar_validacion_pf('adm_usuario',2,$revisor,['user'=>'qa_propuesta_'.$revisor]);
    $f=nueva_factura_revision_qa(1,'bloquear_timbrado',$revisor);
    $id=$f['factura_id'];
    $antes=captura_propuesta_qa($id);
    $origen=q_pf('SELECT * FROM fc_prefactura WHERE id=?',[$f['prefactura']['id']])->fetch(PDO::FETCH_ASSOC);
    $idOrigen=$f['solicitud']['solicitud']['id'];
    $solicitudOrigen=q_pf('SELECT * FROM fc_prefactura_validacion_solicitud WHERE id=?',[$idOrigen])->fetch(PDO::FETCH_ASSOC);
    $sellados=q_pf('SELECT COUNT(*) FROM fc_cfdi_sellado')->fetchColumn();
    $config=configurar_revision_qa('propuesta');
    check_pf($config['politica_origen']==='propuesta','La política no se activó desde la configuración');
    check_pf(FacturaRevisionMigracion::preparar($p)['estado']==='PLAN_SOLO_LECTURA','No se puede verificar la instalación con la política de propuestas activa');
    check_pf(guardia_validacion_pf($id)===true,'Activar la política invalidó una factura íntegra antes de la propuesta');

    $s=enviar_propuesta_qa($f);
    $sid=$s['solicitud']['id'];
    check_pf($s['solicitud']['estado']==='en_revision'&&$s['solicitud']['factura_id']===$id,'No generó revisión separada de la factura');
    $detalle=validacion_evidencia_qa()->detalle($sid);
    $propuesta=$detalle['propuesta'];
    $ids=array_column($propuesta['partidas'],'id');
    check_pf($ids===[(int)$antes['partidas'][0]['id']],'La propuesta perdió la asociación a la partida original');
    $partida=$propuesta['partidas'][0];
    check_pf((float)$partida['anterior']['cantidad']===1.0&&(float)$partida['propuesto']['cantidad']===2.0&&
        (float)$partida['diferencia']['cantidad']===1.0&&(float)$partida['diferencia']['valor_unitario']===25.0&&
        (float)$partida['diferencia']['descuento']===10.0,'El detalle no presentó valores y diferencias correctos');
    check_pf((float)$propuesta['totales']['anterior']['total']===100.0&&(float)$propuesta['totales']['propuesto']['total']===240.0&&
        (float)$propuesta['totales']['diferencia']['total']===140.0,'La proyección no calculó el importe neto anterior, nuevo y su diferencia');
    check_pf(revision_qa(2)->resumen($id)['propuesta']['partidas']===$propuesta['partidas'],'El expediente y el resumen muestran propuestas distintas');
    check_pf(captura_propuesta_qa($id)===$antes,'Enviar la propuesta modificó la factura o sus partidas');
    rechaza_pf(fn()=>guardia_validacion_pf($id),'La guardia permitió timbrar una factura con propuesta pendiente');
    rechaza_pf(fn()=>enviar_propuesta_qa($f),'Una segunda propuesta sustituyó la que estaba en revisión');
    rechaza_pf(fn()=>aprobar_evidencia_qa($s),'El origen suplió la evidencia que corresponde a la propuesta');
    configurar_revision_qa('conservar',false);
    rechaza_pf(fn()=>guardia_validacion_pf($id),'Cambiar la política permitió emitir mientras una propuesta seguía en revisión');

    $s=subir_evidencia_qa($s,[archivo_evidencia_qa('Ajuste propuesto.pdf')]);
    $s=aprobar_evidencia_qa($s);
    check_pf($s['solicitud']['estado']==='en_revision'&&captura_propuesta_qa($id)===$antes,'Una aprobación parcial aplicó el ajuste');
    rechaza_pf(fn()=>guardia_validacion_pf($id),'Una aprobación parcial permitió timbrar');

    $s=aprobar_evidencia_qa($s,$revisor);
    $final=captura_propuesta_qa($id);
    check_pf($s['solicitud']['estado']==='aprobada','El último revisor no cerró la solicitud');
    check_pf((float)$final['factura']['total']===240.0&&(float)$final['partidas'][0]['cantidad']===2.0&&
        (float)$final['partidas'][0]['valor_unitario']===125.0&&(float)$final['partidas'][0]['descuento']===10.0,'La factura no adoptó los valores aprobados');
    check_pf(guardia_validacion_pf($id)===true,'El ajuste aprobado quedó bloqueado para timbrado');
    check_pf(q_pf('SELECT * FROM fc_prefactura WHERE id=?',[$f['prefactura']['id']])->fetch(PDO::FETCH_ASSOC)===$origen&&
        q_pf('SELECT * FROM fc_prefactura_validacion_solicitud WHERE id=?',[$idOrigen])->fetch(PDO::FETCH_ASSOC)===$solicitudOrigen,
        'La propuesta alteró la prefactura o su captura aprobada anterior');
    check_pf(q_pf('SELECT COUNT(*) FROM fc_cfdi_sellado')->fetchColumn()===$sellados&&$final['factura']['folio_fiscal']===$antes['factura']['folio_fiscal'],
        'La propuesta generó un timbre o modificó su folio fiscal');
    importe_factura_revision_qa($id,'245.00');
    check_pf(revision_qa()->resumen($id)['puede_enviar'],'Desactivar propuestas dejó sin vía de revisión un nuevo cambio');
});

caso_pf('factura_propuesta_valida_politica_permiso_y_captura_base',function(){
    configurar_revision_qa();
    $f=nueva_factura_revision_qa();
    $otra=nueva_factura_revision_qa();
    $id=$f['factura_id'];
    $antes=captura_propuesta_qa($id);
    $huella=revision_qa()->resumen($id)['huella_cobro'];
    rechaza_pf(fn()=>enviar_propuesta_qa($f,$huella),'Envió propuesta con la política de conservar');
    configurar_revision_qa('propuesta');
    rechaza_pf(fn()=>enviar_propuesta_qa($f,$huella,2),'Un revisor sin permiso de edición propuso un ajuste');
    $ajena=(int)captura_propuesta_qa($otra['factura_id'])['partidas'][0]['id'];
    rechaza_pf(fn()=>enviar_propuesta_qa($f,$huella,1,partida_propuesta_qa($ajena)),'Aceptó una partida de otra factura');
    $partida=(int)$antes['partidas'][0]['id'];
    rechaza_pf(fn()=>enviar_propuesta_qa($f,$huella,1,[$partida=>['cantidad'=>'1','valor_unitario'=>'100','descuento'=>'0']]),
        'Creó una propuesta que no cambia la factura');
    check_pf(captura_propuesta_qa($id)===$antes,'Una propuesta inválida alteró la factura actual');
    importe_factura_revision_qa($id,'101.00');
    rechaza_pf(fn()=>enviar_propuesta_qa($f,$huella),'Aceptó una pantalla obsoleta después de cambiar la factura');
    check_pf((int)q_pf('SELECT COUNT(*) FROM fc_prefactura_validacion_solicitud WHERE prefactura_id=?',[$f['prefactura']['id']])->fetchColumn()===1,
        'Una propuesta no autorizada creó una solicitud');
});

caso_pf('factura_propuesta_obsoleta_y_fallo_de_auditoria_no_aplican',function()use($p){
    configurar_revision_qa();
    $f=nueva_factura_revision_qa();
    configurar_revision_qa('propuesta');
    $id=$f['factura_id'];
    $s=enviar_propuesta_qa($f);
    $sid=$s['solicitud']['id'];
    importe_factura_revision_qa($id,'101.00');
    rechaza_pf(fn()=>aprobar_evidencia_qa($s),'Aprobó una propuesta con captura base obsoleta');
    check_pf((float)captura_propuesta_qa($id)['factura']['total']===101.0,'La aprobación obsoleta modificó la factura');
    $devuelta=validacion_evidencia_qa()->resolver($sid,'REV','devolver','La factura cambió y debe revisarse otra vez.',$s['solicitud']['revision']);
    check_pf($devuelta['solicitud']['estado']==='devuelta'&&(float)captura_propuesta_qa($id)['factura']['total']===101.0,
        'La propuesta obsoleta no se pudo devolver sin modificar la factura');
    importe_factura_revision_qa($id,'100.00');
    $s=enviar_propuesta_qa($f);
    $sid=$s['solicitud']['id'];
    $antes=captura_propuesta_qa($id);

    $p->exec("CREATE TRIGGER qa_propuesta_auditoria_falla BEFORE INSERT ON fc_prefactura_validacion_evento FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Auditoría sintética interrumpida'");
    try{
        rechaza_pf(fn()=>aprobar_evidencia_qa($s),'Una propuesta se aplicó sin guardar su auditoría');
    }finally{
        $p->exec('DROP TRIGGER qa_propuesta_auditoria_falla');
    }
    check_pf(captura_propuesta_qa($id)===$antes,'El fallo de auditoría dejó una parte del ajuste aplicada');
    check_pf((int)q_pf('SELECT COUNT(*) FROM fc_prefactura_validacion_decision WHERE solicitud_id=?',[$sid])->fetchColumn()===0&&
        q_pf('SELECT estado FROM fc_prefactura_validacion_solicitud WHERE id=?',[$sid])->fetchColumn()==='en_revision',
        'Una aprobación fallida dejó una decisión o cambió el estado');
    $s=validacion_evidencia_qa()->resolver($sid,'REV','devolver','La propuesta requiere otra justificación.',$s['solicitud']['revision']);
    check_pf($s['solicitud']['estado']==='devuelta'&&captura_propuesta_qa($id)===$antes,'La devolución aplicó una propuesta sin aprobar');
    $s=enviar_propuesta_qa($f);
    check_pf($s['solicitud']['id']!==$sid&&$s['solicitud']['estado']==='en_revision'&&captura_propuesta_qa($id)===$antes,
        'La devolución impidió enviar una nueva propuesta');
});

caso_pf('factura_propuesta_recalcula_impuestos_y_conserva_partida_inalterada',function(){
    configurar_revision_qa();
    $datos=datos_validacion_pf();
    $datos['partidas'][0]['cat_sat_obj_imp_id']=2;
    $datos['partidas'][0]['traslados']=[['cat_sat_tipo_factor_id'=>1,'cat_sat_factor_id'=>1,'cat_sat_tipo_impuesto_id'=>1]];
    $datos['partidas'][1]=datos_validacion_pf()['partidas'][0];
    $datos['partidas'][1]['descripcion']='Partida fuera del ajuste';
    $datos['partidas'][1]['valor_unitario']='50.00';
    $f=nueva_factura_revision_qa(datos:$datos);
    $id=$f['factura_id'];
    $antes=captura_propuesta_qa($id);
    $partida=(int)$antes['partidas'][0]['id'];
    $traslados=q_pf('SELECT * FROM fc_traslado WHERE fc_partida_id=?',[$partida])->fetchAll(PDO::FETCH_ASSOC);
    configurar_revision_qa('propuesta');
    $s=enviar_propuesta_qa($f);
    $totales=$s['propuesta']['totales'];
    check_pf((float)$totales['anterior']['traslados']===16.0&&(float)$totales['propuesto']['traslados']===38.4&&
        (float)$totales['propuesto']['total']===328.4,'La proyección difiere del cálculo de impuestos o del importe acumulado');
    check_pf(q_pf('SELECT * FROM fc_traslado WHERE fc_partida_id=?',[$partida])->fetchAll(PDO::FETCH_ASSOC)===$traslados&&
        captura_propuesta_qa($id)===$antes,'Proyectar cambió impuestos o partidas vigentes');
    aprobar_evidencia_qa($s);
    $despues=captura_propuesta_qa($id);
    check_pf((float)$despues['factura']['total']===328.4&&(float)$despues['partidas'][0]['total_traslados']===38.4&&
        $despues['partidas'][1]===$antes['partidas'][1],'El ajuste no recalculó el impuesto o cambió una partida fuera de la propuesta');
});

caso_pf('factura_propuesta_impide_editar_directamente_la_partida_aprobada',function()use($p){
    configurar_revision_qa();
    $f=nueva_factura_revision_qa();
    configurar_revision_qa('propuesta');
    $id=$f['factura_id'];
    $antes=captura_propuesta_qa($id);
    $partida=(int)$antes['partidas'][0]['id'];
    $modelo=new \gamboamartin\facturacion\models\fc_partida($p);
    $directo=$modelo->modifica_bd(['cantidad'=>'2'],$partida);
    check_pf(\gamboamartin\errores\errores::$error&&is_array($directo)&&captura_propuesta_qa($id)===$antes,
        'La edición ordinaria cambió una partida de la factura aprobada');
});

caso_pf('factura_propuesta_respeta_timbrado_en_curso_o_incierto',function()use($p){
    configurar_revision_qa();
    $f=nueva_factura_revision_qa();
    configurar_revision_qa('propuesta');
    $id=$f['factura_id'];
    $antes=captura_propuesta_qa($id);
    $base=q_pf('SELECT DATABASE()')->fetchColumn();
    $cerrojo='fc_timbra_'.substr(hash('sha256',$base.':'.$id),0,52);
    $otro=conexion_pf();
    $tomar=$otro->prepare('SELECT GET_LOCK(?,0)');
    $liberar=$otro->prepare('SELECT RELEASE_LOCK(?)');
    $tomar->execute([$cerrojo]);
    check_pf((int)$tomar->fetchColumn()===1,'No se pudo simular la exclusión concurrente del timbrado');
    try{
        rechaza_pf(fn()=>enviar_propuesta_qa($f),'Permitió enviar una propuesta durante el timbrado');
    }finally{
        $liberar->execute([$cerrojo]);
        $liberar->closeCursor();
    }

    $s=enviar_propuesta_qa($f);
    $p->exec(file_get_contents('/var/www/html/facturacion/tools/migrations/sql/fc_timbrado_masivo.sql'));
    q_pf("INSERT INTO fc_timbrado_intento(factura_id,intento,estado) VALUES(?,?,'enviado')",[$id,str_repeat('0',32)]);
    rechaza_pf(fn()=>aprobar_evidencia_qa($s),'Aplicó la propuesta con un intento de timbrado sin resolver');
    check_pf(captura_propuesta_qa($id)===$antes&&
        q_pf('SELECT estado FROM fc_prefactura_validacion_solicitud WHERE id=?',[$s['solicitud']['id']])->fetchColumn()==='en_revision'&&
        q_pf('SELECT estado FROM fc_timbrado_intento WHERE factura_id=?',[$id])->fetchColumn()==='enviado',
        'La decisión fallida alteró la factura, la solicitud o el intento de timbrado');
});

function configurar_reenvio_original_qa(bool $permitir): array
{
    $servicio=revision_qa();
    return $servicio->guardar_configuracion([
        'revision'=>$servicio->configuracion()['revision'],
        'politica_origen'=>'propuesta',
        'revisar_cambios'=>true,
        'permitir_reenvio_original'=>$permitir,
    ]);
}

function reenviar_original_qa(array $factura,int $devuelta,?string $huella=null,int $usuario=1,?int $revision=null): array
{
    $id=$factura['factura_id'];
    return revision_qa($usuario)->reenviar_original(
        $id,
        $revision??$factura['prefactura']['revision'],
        $devuelta,
        'Conservar los importes aprobados con una nueva revisión de los respaldos.',
        $huella??revision_qa()->resumen($id)['huella_cobro']
    );
}

function devolver_propuesta_qa(array $solicitud): array
{
    return validacion_evidencia_qa()->resolver(
        $solicitud['solicitud']['id'],'REV','devolver','Se requiere comprobar el respaldo original.',
        $solicitud['solicitud']['revision']
    );
}

caso_pf('factura_reenvio_original_configurable_y_restringido_a_la_ultima_devolucion',function()use($p){
    configurar_revision_qa('conservar');
    $f=nueva_factura_revision_qa(0,'bloquear_timbrado');
    $otra=nueva_factura_revision_qa(0,'bloquear_timbrado');
    $id=$f['factura_id'];
    $config=configurar_revision_qa('propuesta');
    check_pf($config['permitir_reenvio_original']===false,'Una política propuesta preexistente activó el reenvío automáticamente');
    $devuelta=devolver_propuesta_qa(enviar_propuesta_qa($f));
    $sid=$devuelta['solicitud']['id'];
    $ajena=devolver_propuesta_qa(enviar_propuesta_qa($otra))['solicitud']['id'];
    check_pf(revision_qa()->resumen($id)['puede_reenviar_original']===false,'El panel ofreció reenvío deshabilitado');
    rechaza_pf(fn()=>reenviar_original_qa($f,$sid),'El servidor permitió reenviar con el ajuste deshabilitado');

    $config=configurar_reenvio_original_qa(true);
    check_pf($config['politica_origen']==='propuesta'&&$config['permitir_reenvio_original']===true,
        'No se conservó el modo propuesta como política pública al activar reenvío');
    check_pf(FacturaRevisionMigracion::preparar($p)['tablas_por_crear']===[],
        'Una instalación existente con el reenvío activo requirió migrar o recrear sus tablas');
    $resumen=revision_qa()->resumen($id);
    check_pf($resumen['puede_reenviar_original']===true&&$resumen['solicitud_devuelta_id']===$sid&&$resumen['puede_proponer'],
        'El panel no distingue reenvío de originales y propuesta de nuevos valores');
    check_pf(revision_qa(2)->resumen($id)['puede_reenviar_original']===false,'Un revisor sin edición recibió la acción de reenvío');
    rechaza_pf(fn()=>reenviar_original_qa($f,$sid,usuario:2),'Un revisor sin edición reenvió originales');
    rechaza_pf(fn()=>reenviar_original_qa($f,$ajena),'Un expediente devuelto ajeno autorizó el reenvío');
    rechaza_pf(fn()=>reenviar_original_qa($f,$sid,revision:$f['prefactura']['revision']+1),'El reenvío omitió la revisión vigente de la prefactura');
    rechaza_pf(fn()=>reenviar_original_qa($f,$sid,str_repeat('0',64)),'El reenvío omitió la huella vigente');
    rechaza_pf(fn()=>revision_qa()->reenviar_original($id,$f['prefactura']['revision'],$sid,'Breve',$resumen['huella_cobro']),
        'El reenvío omitió el motivo de la revisión');
    $uuidAnterior=q_pf('SELECT folio_fiscal FROM fc_factura WHERE id=?',[$id])->fetchColumn();
    q_pf('UPDATE fc_factura SET folio_fiscal=? WHERE id=?',['00000000-0000-4000-8000-000000000001',$id]);
    try {
        check_pf(revision_qa()->resumen($id)['puede_reenviar_original']===false,'Un borrador con UUID ofrece reenvío');
        rechaza_pf(fn()=>reenviar_original_qa($f,$sid),'El servidor admitió un reenvío para una factura con UUID');
    } finally {
        q_pf('UPDATE fc_factura SET folio_fiscal=? WHERE id=?',[$uuidAnterior,$id]);
    }
    importe_factura_revision_qa($id,'101.00');
    check_pf(revision_qa()->resumen($id)['puede_reenviar_original']===false,'La factura alterada sigue ofreciendo reenvío de originales');
    rechaza_pf(fn()=>reenviar_original_qa($f,$sid),'El reenvío permitió validar como originales los importes alterados');

    check_pf((int)q_pf('SELECT COUNT(*) FROM fc_prefactura_validacion_solicitud WHERE prefactura_id=?',[$f['prefactura']['id']])->fetchColumn()===2
        && q_pf('SELECT estado FROM fc_prefactura_validacion_solicitud WHERE id=?',[$sid])->fetchColumn()==='devuelta',
        'Un reenvío inválido creó o sustituyó un expediente');
    configurar_revision_qa();
});

caso_pf('factura_reenvio_original_exige_evidencia_y_aprobacion_sin_reescribir_importes',function()use($p){
    configurar_revision_qa('conservar');
    $segundo=(int)q_pf('SELECT MAX(id)+1 FROM adm_usuario')->fetchColumn();
    clonar_validacion_pf('adm_usuario',2,$segundo,['user'=>'qa_reenvio_'.$segundo]);
    $f=nueva_factura_revision_qa(1,'bloquear_timbrado',$segundo);
    $id=$f['factura_id'];
    configurar_reenvio_original_qa(true);
    $s=enviar_propuesta_qa($f);
    $s=subir_evidencia_qa($s,[archivo_evidencia_qa('Respaldo de la propuesta devuelta.pdf')]);
    $devuelta=devolver_propuesta_qa($s);
    $sid=$devuelta['solicitud']['id'];
    $previa=q_pf('SELECT * FROM fc_prefactura_validacion_solicitud WHERE id=?',[$sid])->fetch(PDO::FETCH_ASSOC);
    $fiscal=fiscal_pf();
    $antes=captura_propuesta_qa($id);
    rechaza_pf(fn()=>guardia_validacion_pf($id),'La devolución dejó habilitada la emisión');

    $p->exec("CREATE TRIGGER qa_reenvio_sin_escritura_factura BEFORE UPDATE ON fc_factura FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='El reenvío no puede escribir la factura'");
    try {
        $p->exec("CREATE TRIGGER qa_reenvio_sin_escritura_partida BEFORE UPDATE ON fc_partida FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='El reenvío no puede escribir la partida'");
        $s=reenviar_original_qa($f,$sid);
        $nuevo=$s['solicitud']['id'];
        check_pf($nuevo!==$sid&&$s['solicitud']['estado']==='en_revision'&&$s['propuesta']['reenvio_de']===$sid
            && $s['propuesta']['partidas']===[],'El reenvío no conserva su origen, agrega cambios o autoriza al enviar');
        check_pf($s['etapas'][0]['evidencia']['actuales']===0&&$s['etapas'][0]['evidencia']['faltantes']===1,
            'Se contó la evidencia de la propuesta devuelta como evidencia propia');
        check_pf(in_array('factura_reenvio_original_enviado',array_column($s['historial'],'tipo'),true),
            'El historial no diferencia el envío de valores originales');
        check_pf(captura_propuesta_qa($id)===$antes,'Enviar originales modificó la factura');
        rechaza_pf(fn()=>reenviar_original_qa($f,$sid),'Se duplicó un reenvío mientras seguía abierto');
        rechaza_pf(fn()=>guardia_validacion_pf($id),'El reenvío pendiente permitió emitir');
        rechaza_pf(fn()=>aprobar_evidencia_qa($s),'Se aprobó sin el respaldo propio del reenvío');

        $politica=validacion_pf()->administracion()['politica'];
        validacion_pf()->guardar_politica(['revision'=>$politica['revision'],'exigir_prefactura'=>false,'permitir_excepciones'=>true]);
        try {
            $acceso=new \gamboamartin\facturacion\models\_prefactura_acceso($p,1);
            check_pf($acceso->permisos()['validacion_excepcion']&&!validacion_pf()->detalle($nuevo)['permisos']['exceptuar'],
                'El reenvío ofrece la excepción pese a tener que pasar siempre por aprobación');
            $rechazo=null;
            try {
                validacion_pf()->exceptuar($nuevo,'La propuesta de prueba no se puede autorizar por excepción.',$s['solicitud']['revision']);
            } catch (RuntimeException $e) {
                $rechazo=$e;
            }
            check_pf($rechazo?->getCode()===403&&str_contains($rechazo->getMessage(),'propuestas de ajuste'),
                'La excepción no fue rechazada por la revisión de propuesta');
        } finally {
            $politica=validacion_pf()->administracion()['politica'];
            validacion_pf()->guardar_politica(['revision'=>$politica['revision'],'exigir_prefactura'=>false,'permitir_excepciones'=>false]);
        }

        configurar_reenvio_original_qa(false);
        rechaza_pf(fn()=>guardia_validacion_pf($id),'Desactivar el reenvío desbloqueó una solicitud pendiente');
        configurar_revision_qa('conservar',false);
        rechaza_pf(fn()=>guardia_validacion_pf($id),'Cambiar la política eliminó el bloqueo de un reenvío pendiente');
        $s=subir_evidencia_qa($s,[archivo_evidencia_qa('Soporte propio de la nueva revisión.pdf')]);
        $s=aprobar_evidencia_qa($s);
        check_pf($s['solicitud']['estado']==='en_revision','La primera decisión omitió la segunda aprobación obligatoria');
        rechaza_pf(fn()=>guardia_validacion_pf($id),'Un voto parcial desbloqueó la emisión');
        $s=aprobar_evidencia_qa($s,$segundo);
        check_pf($s['solicitud']['estado']==='aprobada'&&guardia_validacion_pf($id)===true,
            'El último voto y su evidencia no confirmaron la aprobación vigente');
        check_pf(in_array('factura_reenvio_original_aprobado',array_column($s['historial'],'tipo'),true),
            'El historial no diferencia la aprobación de valores originales');
    } finally {
        $p->exec('DROP TRIGGER IF EXISTS qa_reenvio_sin_escritura_partida');
        $p->exec('DROP TRIGGER IF EXISTS qa_reenvio_sin_escritura_factura');
    }
    check_pf(fiscal_pf()===$fiscal&&captura_propuesta_qa($id)===$antes,'El reenvío aprobado cambió importes o generó registros fiscales');
    check_pf(q_pf('SELECT * FROM fc_prefactura_validacion_solicitud WHERE id=?',[$sid])->fetch(PDO::FETCH_ASSOC)===$previa,
        'El reenvío alteró el expediente devuelto');
    configurar_revision_qa();
});

caso_pf('factura_reenvio_original_repetido_exige_nueva_revision_independiente',function(){
    configurar_revision_qa('conservar');
    $f=nueva_factura_revision_qa(0,'bloquear_timbrado');
    $id=$f['factura_id'];
    configurar_reenvio_original_qa(true);
    $devuelta=devolver_propuesta_qa(enviar_propuesta_qa($f));
    $primera=$devuelta['solicitud']['id'];
    $datos=proceso_validacion_pf(['modo'=>'bloquear_timbrado','permitir_autovalidacion'=>true]);
    $datos['codigo']='FRREENVIO';
    $datos['prioridad']=100000;
    $datos['config']['etapas'][0]['responsables']=[1,2];
    validacion_pf()->guardar_proceso($datos);

    $s=reenviar_original_qa($f,$primera);
    check_pf($s['solicitud']['proceso']['codigo']==='FRREENVIO'&&!$s['solicitud']['proceso']['config']['permitir_autovalidacion'],
        'El reenvío heredó autovalidación del proceso');
    rechaza_pf(fn()=>aprobar_evidencia_qa($s,1),'El solicitante aprobó sus propios valores');
    $devuelta=devolver_propuesta_qa($s);
    $segunda=$devuelta['solicitud']['id'];
    rechaza_pf(fn()=>guardia_validacion_pf($id),'Devolver un reenvío desbloqueó la emisión');
    rechaza_pf(fn()=>reenviar_original_qa($f,$primera),'Se reutilizó una devolución sobrepasada por otra solicitud');
    $s=reenviar_original_qa($f,$segunda);
    check_pf($s['propuesta']['reenvio_de']===$segunda&&$s['solicitud']['estado']==='en_revision',
        'El reenvío sucesivo no utilizó la última devolución');
    aprobar_evidencia_qa($s);
    rechaza_pf(fn()=>reenviar_original_qa($f,$segunda),'Se reutilizó una devolución después de la aprobación final');
    check_pf(revision_qa()->resumen($id)['puede_reenviar_original']===false&&guardia_validacion_pf($id)===true,
        'El panel conservó un reenvío sin devolución vigente o la aprobación no quedó vigente');
    configurar_revision_qa();
});

$clases=$baseline['clases_reales'];
foreach([_factura_revision::class,_factura_revision_reglas::class,\gamboamartin\facturacion\models\_factura_propuesta::class]as$clase){$f=(new ReflectionClass($clase))->getFileName();check_pf(is_string($f)&&str_starts_with($f,'/var/www/html/facturacion/'),'Clase nueva fuera de aplicación real');$clases[$clase]=['archivo'=>$f,'sha256'=>hash_file('sha256',$f)];}
echo json_encode(['estado'=>'PASS_PREFACTURA_SQL_CASOS','suite'=>'factura_revision_integracion','baseline_casos'=>count($baseline['casos']),'casos'=>$casos,'aserciones'=>$aserciones,'pac_real'=>false,'clases_reales'=>$clases],JSON_THROW_ON_ERROR);
