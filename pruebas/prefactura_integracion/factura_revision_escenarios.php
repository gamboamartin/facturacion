<?php
declare(strict_types=1);
use gamboamartin\facturacion\models\_factura_revision;
use gamboamartin\facturacion\models\_factura_revision_reglas;
use gamboamartin\facturacion\models as factura_modelos;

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

function devolver_propuesta_qa(array $solicitud,int $usuario=2): array
{
    return validacion_evidencia_qa($usuario)->resolver(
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


function nuevo_revisor_asignacion_qa(): int
{
    $id=(int)q_pf('SELECT MAX(id)+1 FROM adm_usuario')->fetchColumn();
    clonar_validacion_pf('adm_usuario',2,$id,['user'=>'qa_asignacion_'.$id]);
    return $id;
}

function proceso_asignacion_qa(array $responsables,string $regla='uno',int $minimo=0,bool $autovalidacion=false):array
{
    static $numero=0;
    $proceso=proceso_validacion_pf(['modo'=>'bloquear_timbrado','permitir_autovalidacion'=>$autovalidacion]);
    $proceso['codigo']='FRASIG'.(++$numero);
    $proceso['prioridad']=100000;
    $proceso['config']['etapas'][0]['responsables']=$responsables;
    $proceso['config']['etapas'][0]['regla']=$regla;
    $proceso['config']['etapas'][0]['evidencia']=['minimo'=>$minimo,'instrucciones'=>'Soporte para revisión'];
    return validacion_pf()->guardar_proceso($proceso);
}

function estado_revisor_asignacion_qa(int $id, bool $activo):void
{
    q_pf('UPDATE adm_usuario SET status=? WHERE id=?',[$activo?'activo':'inactivo',$id]);
}

function solicitud_en_bandeja_asignacion_qa(int $sid,int $usuario):bool
{
    foreach (validacion_pf($usuario)->pendientes()['registros'] as $dto) {
        if ($dto['solicitud']['id']===$sid) {
            return true;
        }
    }
    return false;
}

function solicitud_en_cola_asignacion_qa(int $sid):bool
{
    foreach (validacion_pf()->administracion()['pendientes_asignacion'] as $pendiente) {
        if ((int)$pendiente['id']===$sid) {
            return true;
        }
    }
    return false;
}

function reasignar_factura_qa(array $dto,array $ids,int $usuario=1,?int $revision=null):array
{
    $s=$dto['solicitud'];
    return validacion_pf($usuario)->reasignar_responsables(
        $s['id'],'REV',$ids,$revision??$s['revision'],'Sustitución justificada por falta de revisor habilitado.'
    );
}

caso_pf('factura_propuesta_sin_revisor_se_guarda_y_permite_reasignar',function(){
    configurar_revision_qa();
    $f=nueva_factura_revision_qa(1,'bloquear_timbrado');
    $fid=$f['factura_id'];
    $inactivo=nuevo_revisor_asignacion_qa();
    $suplente=nuevo_revisor_asignacion_qa();
    $proceso=proceso_asignacion_qa([$inactivo],minimo:1);
    $configuracion=q_pf('SELECT configuracion FROM fc_prefactura_validacion_proceso WHERE id=?',[$proceso['id']])->fetchColumn();
    configurar_revision_qa('propuesta');
    $antes=captura_propuesta_qa($fid);
    $fiscal=fiscal_pf();
    estado_revisor_asignacion_qa($inactivo,false);
    try {
        $s=enviar_propuesta_qa($f);
        $sid=$s['solicitud']['id'];
        $etapa=$s['etapas'][0];
        check_pf($s['solicitud']['estado']==='en_revision' && $etapa['sin_revisor'] && !$etapa['puede_aprobar']
            && solicitud_en_cola_asignacion_qa($sid),'La propuesta sin revisor no se guardó para reasignar');
        check_pf($etapa['reasignacion']['cantidad_requerida']===1
            && in_array($suplente,array_column($etapa['reasignacion']['candidatos'],'id'),true)
            && !in_array($inactivo,array_column($etapa['reasignacion']['candidatos'],'id'),true),
            'La reasignación no distinguió candidatos habilitados');
        check_pf(captura_propuesta_qa($fid)===$antes,'Guardar propuesta sin revisor cambió la factura');
        rechaza_pf(fn()=>guardia_validacion_pf($fid),'La propuesta sin revisor permitió emitir');
        rechaza_pf(fn()=>validacion_pf($suplente)->detalle($sid),'Un suplente sin asignación recibió el expediente');
        rechaza_pf(fn()=>reasignar_factura_qa($s,[$suplente],2),'Un revisor sin administración reasignó el expediente');
        rechaza_pf(fn()=>reasignar_factura_qa($s,[$suplente],revision:$s['solicitud']['revision']+1),'Aceptó una versión desactualizada');
        rechaza_pf(fn()=>reasignar_factura_qa($s,[$inactivo]),'Aceptó un nuevo responsable inactivo');
        rechaza_pf(fn()=>reasignar_factura_qa($s,[1]),'Aceptó al solicitante como revisor');

        $reasignada=reasignar_factura_qa($s,[$suplente]);
        estado_revisor_asignacion_qa($inactivo,true);
        check_pf($reasignada['solicitud']['id']===$sid && $reasignada['solicitud']['estado']==='en_revision'
            && $reasignada['solicitud']['revision']===$s['solicitud']['revision']+1
            && !$reasignada['etapas'][0]['sin_revisor'] && !solicitud_en_cola_asignacion_qa($sid),
            'La reasignación sustituyó el expediente, lo aprobó o lo dejó pendiente de responsable');
        check_pf(solicitud_en_bandeja_asignacion_qa($sid,$suplente) && !solicitud_en_bandeja_asignacion_qa($sid,$inactivo)
            && revision_qa($suplente)->resumen($fid)['puede_ver_expediente'],
            'La reasignación no trasladó la bandeja y el expediente de factura al nuevo revisor');
        rechaza_pf(fn()=>validacion_pf($inactivo)->detalle($sid),'El responsable sustituido conservó acceso al expediente');
        rechaza_pf(fn()=>aprobar_evidencia_qa($reasignada,$inactivo),'El responsable sustituido pudo votar');
        rechaza_pf(fn()=>guardia_validacion_pf($fid),'La reasignación desbloqueó la emisión');
        rechaza_pf(fn()=>aprobar_evidencia_qa($reasignada,$suplente),'El suplente aprobó sin evidencia');

        $eventos=array_values(array_filter($reasignada['historial'],static fn(array $evento):bool=>$evento['tipo']==='responsables_reasignados'));
        check_pf(count($eventos)===1 && $eventos[0]['datos']['anteriores']===[$inactivo]
            && $eventos[0]['datos']['actuales']===[$suplente] && $eventos[0]['datos']['motivo']!=='',
            'La bitácora no guardó responsables anteriores, nuevos y motivo');
        check_pf($reasignada['solicitud']['proceso']['config']['etapas'][0]['responsables']===[$inactivo],
            'La reasignación sobrescribió los responsables de la captura original');
        rechaza_pf(fn()=>reasignar_factura_qa($reasignada,[$inactivo]),'Reasignó de nuevo una etapa que ya tiene revisor');
        $s=subir_evidencia_qa($reasignada,[archivo_evidencia_qa('Respaldo del suplente.pdf')],$suplente);
        rechaza_pf(fn()=>guardia_validacion_pf($fid),'La evidencia y la reasignación aprobaron sin decisión');
        $fin=aprobar_evidencia_qa($s,$suplente);
        check_pf($fin['solicitud']['estado']==='aprobada' && guardia_validacion_pf($fid)
            && (float)captura_propuesta_qa($fid)['factura']['total']===240.0,
            'La aprobación con evidencia del suplente no aplicó el cambio autorizado');
        check_pf(q_pf('SELECT configuracion FROM fc_prefactura_validacion_proceso WHERE id=?',[$proceso['id']])->fetchColumn()===$configuracion,
            'La reasignación modificó el proceso general');
        $despues=fiscal_pf();
        check_pf($despues['fc_cfdi_sellado']===$fiscal['fc_cfdi_sellado']
            && $despues['fc_factura_etapa']===$fiscal['fc_factura_etapa'] && $despues['fc_csd']===$fiscal['fc_csd']
            && captura_propuesta_qa($fid)['factura']['folio_fiscal']===$antes['factura']['folio_fiscal'],
            'La reasignación o su aprobación alteraron el estado fiscal');
    } finally {
        estado_revisor_asignacion_qa($inactivo,true);
        configurar_revision_qa();
    }
});

caso_pf('factura_propuesta_requiere_revisor_distinto_y_envio_ordinario_sigue_estricto',function(){
    configurar_revision_qa();
    $f=nueva_factura_revision_qa(0,'bloquear_timbrado');
    $proceso=proceso_asignacion_qa([1],autovalidacion:true);
    configurar_revision_qa('propuesta');
    $s=enviar_propuesta_qa($f);
    check_pf($s['solicitud']['estado']==='en_revision' && $s['etapas'][0]['sin_revisor'] && !$s['etapas'][0]['puede_resolver']
        && !$s['solicitud']['proceso']['config']['permitir_autovalidacion'],
        'La propuesta con el único responsable igual al solicitante no se guardó sin elegibles o permitió autovalidación');
    rechaza_pf(fn()=>aprobar_evidencia_qa($s,1),'El solicitante único aprobó su propia propuesta');
    rechaza_pf(fn()=>guardia_validacion_pf($f['factura_id']),'El solicitante único dejó emitir sin aprobación');
    $s=reasignar_factura_qa($s,[2]);
    check_pf(aprobar_evidencia_qa($s)['solicitud']['estado']==='aprobada','No cerró la propuesta con un revisor independiente');
    check_pf((bool)json_decode(q_pf('SELECT configuracion FROM fc_prefactura_validacion_proceso WHERE id=?',
        [$proceso['id']])->fetchColumn(),true)['permitir_autovalidacion'],'La propuesta reconfiguró el proceso de prefacturas');
    configurar_revision_qa();

    $inactivo=nuevo_revisor_asignacion_qa();
    proceso_asignacion_qa([$inactivo]);
    estado_revisor_asignacion_qa($inactivo,false);
    try {
        $pf=nuevo_pf()->crear(datos_validacion_pf());
        rechaza_pf(fn()=>validacion_pf()->enviar($pf['id'],$pf['revision']),'Cambió el contrato del envío ordinario sin responsables activos');
        check_pf((int)q_pf('SELECT COUNT(*) FROM fc_prefactura_validacion_solicitud WHERE prefactura_id=?',[$pf['id']])->fetchColumn()===0,
            'El envío ordinario rechazado dejó un expediente');
    } finally {
        estado_revisor_asignacion_qa($inactivo,true);
    }
});

caso_pf('factura_reasignacion_todos_preserva_evidencia_y_voto_sin_reducir_cupos',function(){
    configurar_revision_qa();
    $f=nueva_factura_revision_qa(1,'bloquear_timbrado');
    $fid=$f['factura_id'];
    $quienFalta=nuevo_revisor_asignacion_qa();
    $quienSigue=nuevo_revisor_asignacion_qa();
    $suplente=nuevo_revisor_asignacion_qa();
    $suplenteExtra=nuevo_revisor_asignacion_qa();
    proceso_asignacion_qa([2,$quienFalta,$quienSigue],'todos',1);
    configurar_revision_qa('propuesta');
    $s=subir_evidencia_qa(enviar_propuesta_qa($f),[archivo_evidencia_qa('Respaldo aprobado por el primer revisor.pdf')]);
    $s=aprobar_evidencia_qa($s);
    $sid=$s['solicitud']['id'];
    $respaldo=$s['etapas'][0]['evidencia']['archivos'][0]['id'];
    check_pf($s['solicitud']['estado']==='en_revision' && !$s['etapas'][0]['sin_revisor'],'La etapa Todos no esperó los votos restantes');
    estado_revisor_asignacion_qa($quienFalta,false);
    try {
        $s=validacion_pf()->detalle($sid);
        check_pf($s['etapas'][0]['sin_revisor'] && $s['etapas'][0]['reasignacion']['cantidad_requerida']===1
            && solicitud_en_cola_asignacion_qa($sid),'No detectó el cupo vacío tras el primer voto');
        rechaza_pf(fn()=>reasignar_factura_qa($s,[$suplente,$suplenteExtra]),'Cambió el número de votos requeridos');
        rechaza_pf(fn()=>reasignar_factura_qa($s,[$quienSigue]),'Permitió llenar un cupo con un responsable vigente');
        $s=reasignar_factura_qa($s,[$suplente]);
        $e=$s['etapas'][0];
        check_pf($s['solicitud']['estado']==='en_revision' && !$e['sin_revisor']
            && array_column($e['decisiones'],'usuario_id')===[2]
            && $e['evidencia']['archivos'][0]['id']===$respaldo,'La reasignación perdió el voto o la evidencia anterior');
        check_pf(count($e['responsables'])===3 && in_array($quienSigue,$e['responsables'],true)
            && in_array($suplente,$e['responsables'],true),'La reasignación perdió a un responsable vigente o redujo el cupo');
        $s=aprobar_evidencia_qa($s,$suplente);
        check_pf($s['solicitud']['estado']==='en_revision','El suplente finalizó antes del voto vigente pendiente');
        rechaza_pf(fn()=>guardia_validacion_pf($fid),'Los votos parciales tras reasignación habilitaron emisión');
        $s=aprobar_evidencia_qa($s,$quienSigue);
        check_pf($s['solicitud']['estado']==='aprobada' && guardia_validacion_pf($fid),'Todos los votos no completaron la etapa');
    } finally {
        estado_revisor_asignacion_qa($quienFalta,true);
        configurar_revision_qa();
    }
});

caso_pf('factura_reenvio_original_reasignable_al_perder_revisor',function(){
    configurar_revision_qa();
    $f=nueva_factura_revision_qa(0,'bloquear_timbrado');
    $fid=$f['factura_id'];
    $suplente=nuevo_revisor_asignacion_qa();
    configurar_reenvio_original_qa(true);
    $devuelta=devolver_propuesta_qa(enviar_propuesta_qa($f));
    $original=$devuelta['solicitud']['id'];
    $antes=captura_propuesta_qa($fid);
    $s=reenviar_original_qa($f,$original);
    $sid=$s['solicitud']['id'];
    check_pf(!$s['etapas'][0]['sin_revisor'] && solicitud_en_bandeja_asignacion_qa($sid,2),'El reenvío inicial no quedó asignado');
    estado_revisor_asignacion_qa(2,false);
    try {
        $s=validacion_pf()->detalle($sid);
        check_pf($s['etapas'][0]['sin_revisor'] && solicitud_en_cola_asignacion_qa($sid),'No se detectó disponibilidad perdida después del reenvío');
        rechaza_pf(fn()=>guardia_validacion_pf($fid),'La desactivación del revisor levantó el bloqueo');
        $s=reasignar_factura_qa($s,[$suplente]);
        check_pf($s['propuesta']['reenvio_de']===$original && captura_propuesta_qa($fid)===$antes,
            'Reasignar el reenvío modificó su origen o los importes');
        rechaza_pf(fn()=>guardia_validacion_pf($fid),'La reasignación del reenvío levantó el bloqueo');
        $s=aprobar_evidencia_qa($s,$suplente);
        check_pf($s['solicitud']['estado']==='aprobada' && guardia_validacion_pf($fid) && captura_propuesta_qa($fid)===$antes,
            'El reenvío aprobado no conservó los valores o el permiso para emitir');
    } finally {
        estado_revisor_asignacion_qa(2,true);
        configurar_revision_qa();
    }
});

function proceso_avisos_qa(string $codigo,?array $avisos=null,int $version=0,?array $etapas=null):array
{
    $d=proceso_validacion_pf(['modo'=>'bloquear_timbrado']);
    $d['codigo']=$codigo;
    $d['prioridad']=100000;
    $d['version_base']=$version;
    if($avisos!==null)$d['config']['avisos']=$avisos;
    if($etapas!==null)$d['config']['etapas']=$etapas;
    return validacion_pf()->guardar_proceso($d);
}

function eventos_avisos_qa(int $sid):array
{
    $datos=q_pf("SELECT datos FROM fc_prefactura_validacion_evento WHERE solicitud_id=? AND tipo='propuesta_aviso' ORDER BY id",[$sid])->fetchAll(PDO::FETCH_COLUMN);
    return array_map(static fn(string $json):array=>json_decode($json,true,64,JSON_THROW_ON_ERROR),$datos);
}

caso_pf('factura_avisos_configuracion_independiente_por_version',function(){
    configurar_revision_qa();
    $sinAvisos=nueva_factura_revision_qa(0,'bloquear_timbrado');
    $primera=nueva_factura_revision_qa(0,'bloquear_timbrado');
    $segunda=nueva_factura_revision_qa(0,'bloquear_timbrado');
    $tercera=nueva_factura_revision_qa(0,'bloquear_timbrado');
    $suplente=nuevo_revisor_asignacion_qa();
    configurar_revision_qa('propuesta');
    try {
        $codigo='FRAVISOVER';
        $proceso=proceso_avisos_qa($codigo);
        check_pf($proceso['config']['avisos']==['asignacion'=>false,'reasignacion'=>false,'devolucion'=>false],
            'Crear un proceso sin preferencias activó algún aviso o no persistió sus valores por omisión');
        $anterior=enviar_propuesta_qa($sinAvisos);
        $sidAnterior=$anterior['solicitud']['id'];
        $snapshot=json_decode(q_pf('SELECT snapshot FROM fc_prefactura_validacion_solicitud WHERE id=?',[$sidAnterior])
            ->fetchColumn(),true,64,JSON_THROW_ON_ERROR);
        unset($snapshot['proceso']['config']['avisos']); // Representa una propuesta guardada antes de la entrega.
        q_pf('UPDATE fc_prefactura_validacion_solicitud SET snapshot=? WHERE id=?',[json_encode($snapshot,JSON_THROW_ON_ERROR),$sidAnterior]);

        $v1=proceso_avisos_qa($codigo,['asignacion'=>true],$proceso['version']);
        $s1=enviar_propuesta_qa($primera);
        $v2=proceso_avisos_qa($codigo,['devolucion'=>true],$v1['version']);
        $s2=enviar_propuesta_qa($segunda);
        $v3=proceso_avisos_qa($codigo,['reasignacion'=>true],$v2['version']);
        $s3=enviar_propuesta_qa($tercera);
        check_pf($v1['config']['avisos']==['asignacion'=>true,'reasignacion'=>false,'devolucion'=>false]
            && $v2['config']['avisos']==['asignacion'=>false,'reasignacion'=>false,'devolucion'=>true]
            && $v3['config']['avisos']==['asignacion'=>false,'reasignacion'=>true,'devolucion'=>false],
            'Cambiar un interruptor arrastró los avisos de otra versión');
        devolver_propuesta_qa($anterior);
        devolver_propuesta_qa($s2);
        estado_revisor_asignacion_qa(2,false);
        try {
            $s1=reasignar_factura_qa($s1,[$suplente]);
            $s3=reasignar_factura_qa($s3,[$suplente]);
        } finally {
            estado_revisor_asignacion_qa(2,true);
        }
        devolver_propuesta_qa($s1,$suplente);
        devolver_propuesta_qa($s3,$suplente);
        check_pf(eventos_avisos_qa($sidAnterior)===[]
            && array_column(eventos_avisos_qa($s1['solicitud']['id']),'evento')===['asignacion']
            && array_column(eventos_avisos_qa($s2['solicitud']['id']),'evento')===['devolucion']
            && array_column(eventos_avisos_qa($s3['solicitud']['id']),'evento')===['reasignacion'],
            'Los avisos no conservaron los interruptores del expediente original, incluida una captura antigua');
    } finally {
        configurar_revision_qa();
    }
});

caso_pf('factura_avisos_destinatarios_y_acceso_vigente',function(){
    configurar_revision_qa();
    $f=nueva_factura_revision_qa(0,'bloquear_timbrado');
    $fid=$f['factura_id'];
    $previo=nuevo_revisor_asignacion_qa();
    $otro=nuevo_revisor_asignacion_qa();
    $suplente=nuevo_revisor_asignacion_qa();
    $sinAsignacion=nuevo_revisor_asignacion_qa();
    $etapas=[
        ['codigo'=>'REV','nombre'=>'Revisión','dependencias'=>[],'responsables'=>[$previo],'regla'=>'uno','obligatoria'=>true],
        ['codigo'=>'REV2','nombre'=>'Segunda revisión','dependencias'=>['REV'],'responsables'=>[$otro,1],'regla'=>'uno','obligatoria'=>true],
        ['codigo'=>'REV3','nombre'=>'Tercera revisión','dependencias'=>['REV2'],'responsables'=>[$otro],'regla'=>'uno','obligatoria'=>true],
    ];
    proceso_avisos_qa('FRAVISOACL',['asignacion'=>true,'reasignacion'=>true,'devolucion'=>true],etapas:$etapas);
    configurar_revision_qa('propuesta');
    try {
        $fiscal=fiscal_pf();
        $s=enviar_propuesta_qa($f);
        $sid=$s['solicitud']['id'];
        $aviso=validacion_pf($previo)->avisos($fid);
        check_pf(count($aviso)===1 && $aviso[0]['id']>0 && $aviso[0]['evento']==='asignacion'
            && $aviso[0]['solicitud_id']===$sid && $aviso[0]['factura_id']===$fid
            && $aviso[0]['prefactura_id']===$f['prefactura']['id'] && $aviso[0]['folio']!=='' && $aviso[0]['fecha']!=='',
            'El aviso del revisor perdió los datos del expediente');
        check_pf(array_column(validacion_pf($otro)->avisos($fid),'evento')===['asignacion']
            && validacion_pf()->avisos($fid)===[] && validacion_pf($sinAsignacion)->avisos($fid)===[]
            && validacion_pf($previo)->avisos(PHP_INT_MAX)===[],
            'Duplicó avisos por etapas o los mostró al solicitante, a otro revisor o para otra factura');
        check_pf(in_array($aviso[0],validacion_pf($previo)->avisos(),true),'La bandeja general omitió un aviso visible por factura');

        q_pf("UPDATE adm_accion_grupo g JOIN adm_accion a ON a.id=g.adm_accion_id SET g.status='inactivo' WHERE g.adm_grupo_id=2 AND a.descripcion='mis_validaciones'");
        try {
            check_pf(validacion_pf($previo)->avisos($fid)===[],'El revisor siguió leyendo avisos con acceso a bandeja revocado');
        } finally {
            q_pf("UPDATE adm_accion_grupo g JOIN adm_accion a ON a.id=g.adm_accion_id SET g.status='activo' WHERE g.adm_grupo_id=2 AND a.descripcion='mis_validaciones'");
        }

        estado_revisor_asignacion_qa($previo,false);
        check_pf(validacion_pf($previo)->avisos($fid)===[],'El revisor desactivado siguió recibiendo su aviso');
        $reasignada=reasignar_factura_qa($s,[$suplente]);
        estado_revisor_asignacion_qa($previo,true);
        check_pf(validacion_pf($previo)->avisos($fid)===[]
            && array_column(validacion_pf($suplente)->avisos($fid),'evento')===['reasignacion']
            && array_column(validacion_pf($otro)->avisos($fid),'evento')===['asignacion'],
            'La reasignación filtró mal el acceso anterior o avisó a personas que no fueron reasignadas');
        rechaza_pf(fn()=>reasignar_factura_qa($s,[$suplente]),'La reasignación repetida creó otro aviso');
        rechaza_pf(fn()=>guardia_validacion_pf($fid),'Reasignar y avisar habilitó el timbrado');
        $devuelta=devolver_propuesta_qa($reasignada,$suplente);
        rechaza_pf(fn()=>devolver_propuesta_qa($reasignada,$suplente),'La devolución obsoleta creó otro aviso');
        check_pf(array_column(validacion_pf()->avisos($fid),'evento')===['devolucion']
            && !in_array('devolucion',array_column(validacion_pf($suplente)->avisos($fid),'evento'),true)
            && !in_array('devolucion',array_column(validacion_pf($otro)->avisos($fid),'evento'),true)
            && validacion_pf($sinAsignacion)->avisos($fid)===[],
            'La devolución se duplicó, no llegó a su solicitante o fue visible por otro usuario');
        check_pf(array_column(eventos_avisos_qa($sid),'evento')===['asignacion','reasignacion','devolucion'],
            'Las operaciones reintentadas duplicaron un evento');
        check_pf(!in_array('propuesta_aviso',array_column(validacion_pf()->detalle($sid)['historial'],'tipo'),true)
            && !in_array('propuesta_aviso',array_column(revision_qa()->expediente($fid)['historial'],'tipo'),true),
            'Los historiales del expediente expusieron los destinatarios de los avisos');
        rechaza_pf(fn()=>guardia_validacion_pf($fid),'El aviso de devolución levantó el bloqueo del timbrado');
        configurar_reenvio_original_qa(true);
        $reenvio=reenviar_original_qa($f,$devuelta['solicitud']['id']);
        $nuevoSid=$reenvio['solicitud']['id'];
        check_pf($nuevoSid!==$sid && array_column(eventos_avisos_qa($nuevoSid),'evento')===['asignacion']
            && in_array($nuevoSid,array_column(validacion_pf($previo)->avisos($fid),'solicitud_id'),true),
            'Reenviar los valores originales no avisó al responsable efectivo del expediente nuevo');
        check_pf(fiscal_pf()===$fiscal,'Los avisos modificaron factura, partidas o sellado');
    } finally {
        estado_revisor_asignacion_qa($previo,true);
        configurar_revision_qa();
    }
});

caso_pf('factura_avisos_sin_destinatario_y_flujo_ordinario',function(){
    configurar_revision_qa();
    $f=nueva_factura_revision_qa(0,'bloquear_timbrado');
    $fid=$f['factura_id'];
    proceso_avisos_qa('FRAVISOSINVAL',['asignacion'=>true,'reasignacion'=>true,'devolucion'=>true]);
    $ordinaria=nuevo_pf()->crear(datos_validacion_pf());
    $s=validacion_pf()->enviar($ordinaria['id'],$ordinaria['revision']);
    $sidOrdinaria=$s['solicitud']['id'];
    check_pf(devolver_propuesta_qa($s)['solicitud']['estado']==='devuelta' && eventos_avisos_qa($sidOrdinaria)===[],
        'Habilitar avisos RF-04 cambió el envío o devolución ordinaria de prefacturas');
    configurar_revision_qa('propuesta');
    estado_revisor_asignacion_qa(2,false);
    try {
        $s=enviar_propuesta_qa($f);
        check_pf($s['solicitud']['estado']==='en_revision' && $s['sin_revisor']
            && eventos_avisos_qa($s['solicitud']['id'])===[] && validacion_pf()->avisos($fid)===[],
            'La propuesta sin revisor habilitado no quedó pendiente o produjo un aviso sin destinatario');
        rechaza_pf(fn()=>guardia_validacion_pf($fid),'Una propuesta sin destinatario habilitó el timbrado');
    } finally {
        estado_revisor_asignacion_qa(2,true);
        configurar_revision_qa();
    }
});

caso_pf('factura_avisos_atomicidad_con_evento_de_revision',function()use($p){
    configurar_revision_qa();
    $f=nueva_factura_revision_qa(0,'bloquear_timbrado');
    $fid=$f['factura_id'];
    $suplente=nuevo_revisor_asignacion_qa();
    proceso_avisos_qa('FRAVISOTX',['asignacion'=>true,'reasignacion'=>true,'devolucion'=>true]);
    configurar_revision_qa('propuesta');
    $solicitudes=static fn()=>q_pf('SELECT * FROM fc_prefactura_validacion_solicitud ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    $eventos=static fn()=>q_pf('SELECT * FROM fc_prefactura_validacion_evento ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    $decisiones=static fn()=>q_pf('SELECT * FROM fc_prefactura_validacion_decision ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    $fiscal=fiscal_pf();
    $p->exec("CREATE TRIGGER qa_fallo_aviso BEFORE INSERT ON fc_prefactura_validacion_evento FOR EACH ROW
        BEGIN IF NEW.tipo='propuesta_aviso' AND @qa_fallar_aviso=1 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Fallo sintético del aviso RF04'; END IF; END");
    $probarRollback=static function(callable $accion)use($p,$solicitudes,$eventos,$decisiones,$fiscal):void {
        $antes=[$solicitudes(),$eventos(),$decisiones()];
        $p->exec('SET @qa_fallar_aviso=1');
        try {
            $falloEsperado=false;
            try {$accion();} catch(PDOException $e) {$falloEsperado=(string)$e->getCode()==='45000';}
            check_pf($falloEsperado && !$p->inTransaction(), 'El fallo del aviso no abortó y cerró la transacción');
            check_pf([$solicitudes(),$eventos(),$decisiones()]===$antes && fiscal_pf()===$fiscal,
                'El fallo del aviso dejó solicitudes, historial o decisiones huérfanas o modificó la factura');
        } finally {
            $p->exec('SET @qa_fallar_aviso=0');
        }
    };
    try {
        $probarRollback(fn()=>enviar_propuesta_qa($f));
        $s=enviar_propuesta_qa($f);
        estado_revisor_asignacion_qa(2,false);
        $probarRollback(fn()=>reasignar_factura_qa($s,[$suplente]));
        $s=reasignar_factura_qa($s,[$suplente]);
        $probarRollback(fn()=>devolver_propuesta_qa($s,$suplente));
        check_pf(validacion_pf()->avisos($fid)===[] && solicitud_en_bandeja_asignacion_qa($s['solicitud']['id'],$suplente),
            'El solicitante recibió una devolución revertida o se perdió la bandeja del suplente');
        devolver_propuesta_qa($s,$suplente);
        check_pf(array_column(eventos_avisos_qa($s['solicitud']['id']),'evento')===['asignacion','reasignacion','devolucion'],
            'Al reintentar tras los fallos no se registró exactamente un aviso por operación confirmada');
    } finally {
        $p->exec('DROP TRIGGER qa_fallo_aviso');
        estado_revisor_asignacion_qa(2,true);
        configurar_revision_qa();
    }
});

caso_pf('factura_con_uuid_orienta_correccion_y_bloquea_revision',function()use($p,$insert){
    configurar_revision_qa();
    $f=nueva_factura_revision_qa(0,'bloquear_timbrado');
    $fid=$f['factura_id'];
    $revisionPF=$f['prefactura']['revision'];
    configurar_reenvio_original_qa(true);
    $sid=devolver_propuesta_qa(enviar_propuesta_qa($f))['solicitud']['id'];
    $servicio=revision_qa();
    q_pf("UPDATE fc_factura SET etapa='ALTA',folio_fiscal='SIN UUID',fecha_update=fecha_update WHERE id=?",[$fid]);
    $borrador=$servicio->resumen($fid);
    check_pf($borrador['pos_timbrado']===false&&$borrador['puede_cancelar']===false
        &&$borrador['puede_proponer']&&$borrador['puede_reenviar_original'],
        'Un borrador sin UUID perdió el flujo RF-04 de propuesta y reenvío');

    $folio='00000000-0000-4000-8000-000000010027';
    $acciones=['cancela'=>null,'cancela_bd'=>null];
    $selloId=(int)q_pf('SELECT MAX(id)+1 FROM fc_cfdi_sellado')->fetchColumn();
    $fiscalBorrador=fiscal_pf();
    $estadoFiscal=static fn()=>[
        fiscal_pf(),
        q_pf('SELECT * FROM fc_timbrado_intento ORDER BY factura_id')->fetchAll(PDO::FETCH_ASSOC),
    ];
    $revisionGuardada=static fn()=>[
        q_pf('SELECT * FROM fc_prefactura_validacion_solicitud ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),
        q_pf('SELECT * FROM fc_prefactura_validacion_evento ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),
        q_pf('SELECT * FROM fc_factura_revision_adenda ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),
    ];
    $verificaResumen=static function(bool $puedeCancelar)use($fid,$servicio):void {
        $r=$servicio->resumen($fid);
        check_pf($r['pos_timbrado']===true&&$r['puede_cancelar']===$puedeCancelar,
            'La orientación posterior al timbrado desconoce el estado fiscal o los permisos');
        check_pf(!$r['puede_proponer']&&!$r['puede_reenviar_original']&&!$r['puede_enviar']&&!$r['puede_adenda']
            &&$r['partidas_propuesta']===[]&&$r['solicitud_devuelta_id']===null&&$r['puede_ver_expediente'],
            'El resumen ofrece acciones RF-04 o retira la consulta del expediente de la factura con UUID');
    };
    try {
        q_pf('UPDATE fc_factura SET folio_fiscal=?,fecha_update=fecha_update WHERE id=?',[$folio,$fid]);
        $verificaResumen(false);
        foreach(array_keys($acciones) as $accion){
            $id=(int)q_pf('SELECT MAX(id)+1 FROM adm_accion')->fetchColumn();
            $codigo='QA-FR-'.$accion;
            clonar_validacion_pf('adm_accion',3,$id,['descripcion'=>$accion,'codigo'=>$codigo,'codigo_bis'=>$codigo,
                'alias'=>$codigo,'descripcion_select'=>$codigo]);
            $acciones[$accion]=$id;
            q_pf('INSERT INTO adm_accion_grupo(adm_accion_id,adm_grupo_id,codigo,descripcion) VALUES(?,1,?,?)',[$id,$codigo,$accion]);
            $verificaResumen($accion==='cancela_bd');
        }
        $sinPermiso=revision_qa(2)->resumen($fid);
        check_pf($sinPermiso['pos_timbrado']===true&&!$sinPermiso['puede_cancelar']&&$sinPermiso['puede_ver_expediente'],
            'El revisor sin permiso de cancelar perdió el expediente o recibió una acción fiscal');

        q_pf("UPDATE fc_factura SET etapa='TIMBRADO',fecha_update=fecha_update WHERE id=?",[$fid]);
        $verificaResumen(true);
        q_pf("UPDATE adm_accion_grupo SET status='inactivo' WHERE adm_accion_id=?",[$acciones['cancela_bd']]);
        $verificaResumen(false);
        q_pf("UPDATE adm_accion_grupo SET status='activo' WHERE adm_accion_id=?",[$acciones['cancela_bd']]);
        q_pf("UPDATE fc_factura SET folio_fiscal='SIN UUID',fecha_update=fecha_update WHERE id=?",[$fid]);
        $verificaResumen(false);
        q_pf("UPDATE fc_factura SET etapa='CANCELADO',folio_fiscal=?,fecha_update=fecha_update WHERE id=?",[$folio,$fid]);
        $verificaResumen(false);

        q_pf("UPDATE fc_factura SET etapa='ALTA',fecha_update=fecha_update WHERE id=?",[$fid]);
        $antesFiscal=$estadoFiscal();
        $antesRevision=$revisionGuardada();
        rechaza_pf(fn()=>enviar_propuesta_qa($f),'El servidor admitió una propuesta para una factura con UUID');
        rechaza_pf(fn()=>reenviar_original_qa($f,$sid),'El servidor admitió un reenvío para una factura con UUID');
        rechaza_pf(fn()=>$servicio->enviar($fid,$revisionPF),'El servidor admitió una revisión ordinaria para una factura con UUID');
        check_pf($estadoFiscal()===$antesFiscal&&$revisionGuardada()===$antesRevision&&!$p->inTransaction(),
            'Los rechazos escribieron en la factura, su expediente o sus registros fiscales');

        configurar_revision_qa('adenda');
        $antesRevision=$revisionGuardada();
        $verificaResumen(true);
        rechaza_pf(fn()=>$servicio->autorizar_adenda($fid,$revisionPF,'Rectificación documentada de prueba sin emisión fiscal.'),
            'El servidor admitió una adenda para una factura con UUID');
        check_pf($estadoFiscal()===$antesFiscal&&$revisionGuardada()===$antesRevision&&!$p->inTransaction(),
            'La adenda rechazada escribió en la factura, su expediente o sus registros fiscales');

        configurar_reenvio_original_qa(true);
        q_pf("UPDATE fc_factura SET folio_fiscal='SIN UUID',fecha_update=fecha_update WHERE id=?",[$fid]);
        $insert('fc_cfdi_sellado',['id'=>$selloId,'fc_factura_id'=>$fid,'uuid'=>$folio]);
        $antesFiscal=$estadoFiscal();
        $antesRevision=$revisionGuardada();
        $verificaResumen(false);
        rechaza_pf(fn()=>enviar_propuesta_qa($f),'El servidor admitió una propuesta con UUID sólo en el registro de sellado');
        check_pf($estadoFiscal()===$antesFiscal&&$revisionGuardada()===$antesRevision&&!$p->inTransaction(),
            'La inconsistencia de sellado o el rechazo alteraron los datos de la factura o su expediente');
    } finally {
        q_pf("UPDATE fc_factura SET etapa='ALTA',folio_fiscal='SIN UUID',fecha_update=fecha_update WHERE id=?",[$fid]);
        q_pf('DELETE FROM fc_cfdi_sellado WHERE id=?',[$selloId]);
        foreach(array_filter($acciones) as $id){
            q_pf('DELETE FROM adm_accion_grupo WHERE adm_accion_id=?',[$id]);
            q_pf('DELETE FROM adm_accion WHERE id=?',[$id]);
        }
        configurar_revision_qa();
    }
    check_pf(fiscal_pf()===$fiscalBorrador,'El UUID ficticio alteró los registros fiscales del borrador original');
});

caso_pf('factura_bloqueada_conserva_folio_y_motivo_exacto_antes_del_pac',function()use($p,$schema){
    $p->exec(file_get_contents('/var/www/html/facturacion/tools/migrations/sql/fc_timbrado_historial.sql'));
    $p->exec(str_replace('fc_complemento_pago','fc_factura',$schema['fc_complemento_pago_documento']['ddl']));
    // El controlador carga los modelos documentales aun cuando la guardia rechaza el timbrado.
    unset($_SESSION['entidades_bd']);
    configurar_revision_qa();
    $f=nueva_factura_revision_qa(0,'bloquear_timbrado');
    $fid=$f['factura_id'];
    $folio='QA-RF04-001';
    $modelo=new class($p) extends factura_modelos\fc_factura {
        public int $llegadasAlPac=0;

        protected function antes_timbrar_pac(int $registro_id):void
        {
            ++$this->llegadasAlPac;
            throw new LogicException('El escenario de bloqueo no debe alcanzar la etapa de envío.');
        }
    };
    $controlador=(new ReflectionClass(\gamboamartin\facturacion\controllers\controlador_fc_factura::class))
        ->newInstanceWithoutConstructor();
    $controlador->link=$p;
    $controlador->registro_id=$fid;
    $controlador->modelo=$modelo;
    $controlador->session_id='QA';
    $comprobar=static function(string $motivo,callable $intentar)use($p,$fid,$folio,$modelo):array {
        $fiscal=fiscal_pf();
        $respuesta=$intentar();
        check_pf(is_array($respuesta)&&!empty($respuesta['error'])&&\gamboamartin\errores\errores::$error,
            'Un bloqueo comercial se presentó como timbrado exitoso');
        $diagnostico=$respuesta['bloqueo_revision']??[];
        check_pf(($diagnostico['folio']??null)===$folio&&($diagnostico['motivo']??null)===$motivo,
            'El bloqueo no conservó el folio comercial y su motivo exacto');
        check_pf($modelo->llegadasAlPac===0&&fiscal_pf()===$fiscal&&!$p->inTransaction()
            &&(int)q_pf('SELECT COUNT(*) FROM fc_factura_documento WHERE fc_factura_id=?',[$fid])->fetchColumn()===0,
            'El bloqueo atravesó la etapa de emisión, alteró el comprobante o dejó una transacción abierta');
        check_pf((int)q_pf("SELECT COUNT(*) FROM fc_timbrado_historial WHERE factura_id=? AND evento IN ('envio_preparado','respuesta_pac')",[$fid])->fetchColumn()===0,
            'El bloqueo local dejó un registro de envío o respuesta fiscal');
        \gamboamartin\errores\errores::$error=false;
        \gamboamartin\errores\errores::$out=[];
        unset($_SESSION['error_resultado']);
        return $respuesta;
    };
    try {
        configurar_revision_qa('propuesta');
        $propuesta=enviar_propuesta_qa($f);
        q_pf('UPDATE fc_factura SET folio=?,serie=? WHERE id=?',[$folio,'QA',$fid]);
        $motivoPendiente='La propuesta de ajuste requiere aprobación antes de timbrar.';
        $respuesta=$comprobar($motivoPendiente,fn()=>$controlador->timbra_xml(header:false));
        check_pf(($respuesta['mensaje_limpio']??'')==='Timbrado bloqueado. Factura '.$folio.'. '.$motivoPendiente,
            'El controlador individual sustituyó el folio y motivo por un error genérico');
        $aprobada=aprobar_evidencia_qa($propuesta);
        check_pf($aprobada['solicitud']['estado']==='aprobada','No se pudo preparar la segunda causa de bloqueo');
        q_pf('UPDATE fc_factura SET folio=? WHERE id=?',['RF04-001',$fid]);
        importe_factura_revision_qa($fid,'190.00');
        $motivoCambio='La factura cambió después de enviar esta captura. Solicita una nueva revisión antes de decidir.';
        $respuesta=$comprobar($motivoCambio,fn()=>$controlador->timbra_xml(header:false));
        check_pf(($respuesta['mensaje_limpio']??'')==='Timbrado bloqueado. Factura '.$folio.'. '.$motivoCambio,
            'El controlador individual perdió el motivo alternativo o no añadió la serie al folio');
    } finally {
        configurar_revision_qa();
    }
});

caso_pf('documentos_por_etapa_migran_y_solo_bloquean_obligatorios',function() use ($p): void {
    require_once '/var/www/html/facturacion/tools/migrations/_prefactura_evidencia.php';
    $plan = PrefacturaEvidenciaMigracion::preparar($p, clasificar_documentos:true);
    check_pf($plan['agregar_documento_codigo'] && $plan['estado'] === 'PLAN_SOLO_LECTURA', 'El plan no detectó la clasificación pendiente');
    $aplicada = PrefacturaEvidenciaMigracion::preparar($p, true, static function(array $diario): void {}, true);
    check_pf($aplicada['documento_codigo_agregado'] && !PrefacturaEvidenciaMigracion::preparar($p, clasificar_documentos:true)['agregar_documento_codigo'],
        'La clasificación no se instaló idempotentemente');
    $config = proceso_validacion_pf(['modo'=>'informativa']);
    $config['codigo'] = 'RF04DCT';
    $config['prioridad'] = 100000;
    $config['config']['etapas'][0]['evidencia'] = ['minimo'=>5,'documentos'=>[
        ['codigo'=>'RESPALDO','nombre'=>'Respaldo revisado','obligatorio'=>true],
        ['codigo'=>'EXTRA','nombre'=>'Anexo opcional','obligatorio'=>false],
    ]];
    $proceso = validacion_pf()->guardar_proceso($config);
    $pf = nuevo_pf()->crear(datos_validacion_pf());
    $solicitud = validacion_pf()->enviar($pf['id'], $pf['revision']);
    $sid = $solicitud['solicitud']['id'];
    try {
        $subir = static fn(array $s, ?string $tipo):array => validacion_evidencia_qa(2)->adjuntar_evidencias(
            $sid, 'REV', [archivo_evidencia_qa()], $s['solicitud']['revision'], evidencia_root_qa(), $tipo);
        rechaza_pf(fn()=>$subir($solicitud, 'OTRO'), 'Permitió un tipo ajeno al proceso');
        rechaza_pf(fn()=>$subir($solicitud, null), 'Permitió adjuntar sin clasificar');
        $opcional = $subir($solicitud, 'EXTRA');
        check_pf($opcional['etapas'][0]['evidencia']['faltantes'] === 1, 'El opcional sustituyó al requerido');
        rechaza_pf(fn()=>aprobar_evidencia_qa($opcional), 'Aprobó sin el respaldo obligatorio');
        $completo = $subir($opcional, 'RESPALDO');
        $sinOpcional = validacion_evidencia_qa(2)->retirar_evidencia($sid,
            $opcional['etapas'][0]['evidencia']['archivos'][0]['id'], $completo['solicitud']['revision'], evidencia_root_qa());
        check_pf($sinOpcional['etapas'][0]['evidencia']['archivos'][0]['documento_codigo'] === 'RESPALDO'
            && aprobar_evidencia_qa($sinOpcional)['solicitud']['estado'] === 'aprobada', 'La ausencia opcional bloqueó la aprobación');
    } finally {
        validacion_pf()->cambiar_estado_proceso($proceso['id'], false, $proceso['revision']);
    }
});

caso_pf('correccion_fiscal_con_uuid_necesita_aprobacion_propia_e_inmutable',function() use ($p,$insert): void {
    $csd = (int)q_pf('SELECT COALESCE(MAX(id),0)+1 FROM fc_csd')->fetchColumn();
    clonar_validacion_pf('fc_csd', 2, $csd, ['serie'=>'RF04F','codigo'=>'RF04F-CSD','codigo_bis'=>'RF04F-CSD',
        'descripcion_select'=>'RF04F-CSD','alias'=>'RF04F-CSD']);
    $datos = datos_validacion_pf();
    $datos['cabecera']['fc_csd_id'] = $csd;
    $original = nueva_factura_revision_qa(datos:$datos);
    $sustituta = nueva_factura_revision_qa(datos:$datos);
    $fid = $original['factura_id'];
    $fidSustituta = $sustituta['factura_id'];
    $pf = $original['prefactura'];
    $uuidOriginal = '9A000001-0000-0000-0000-000000000001';
    $uuidSustituto = '9A000001-0000-0000-0000-000000000002';
    foreach ([$fid=>$uuidOriginal,$fidSustituta=>$uuidSustituto] as $id=>$uuid) {
        q_pf("UPDATE fc_factura SET etapa='TIMBRADO',folio_fiscal=? WHERE id=?", [$uuid,$id]);
        $selloId = (int)q_pf('SELECT COALESCE(MAX(id),0)+1 FROM fc_cfdi_sellado')->fetchColumn();
        $insert('fc_cfdi_sellado', ['id'=>$selloId,'fc_factura_id'=>$id,'uuid'=>$uuid]);
    }
    $p->exec("CREATE TABLE IF NOT EXISTS cat_sat_motivo_cancelacion(
        id BIGINT PRIMARY KEY, codigo VARCHAR(2) NOT NULL, descripcion VARCHAR(255) NOT NULL, status VARCHAR(10) NOT NULL) ENGINE=InnoDB");
    q_pf("INSERT INTO cat_sat_motivo_cancelacion(id,codigo,descripcion,status) VALUES
        (1,'01','Con relación','activo'),(2,'02','Sin relación','activo')");
    foreach (['cancela','cancela_bd'] as $accion) {
        $aid = (int)q_pf('SELECT MAX(id)+1 FROM adm_accion')->fetchColumn();
        $codigo = 'RF04-FIS-'.$accion;
        $insert('adm_accion', ['id'=>$aid,'adm_seccion_id'=>1,'descripcion'=>$accion,'codigo'=>$codigo,
            'codigo_bis'=>$codigo,'alias'=>$codigo,'descripcion_select'=>$codigo,'seguridad'=>'activo']);
        q_pf("INSERT INTO adm_accion_grupo(adm_accion_id,adm_grupo_id,codigo,descripcion) VALUES(?,1,?,?)", [$aid,$codigo,$accion]);
    }
    $tipo = (int)q_pf("SELECT id FROM cat_sat_tipo_relacion WHERE codigo='04' LIMIT 1")->fetchColumn();
    $relacion = (int)q_pf('SELECT COALESCE(MAX(id),0)+1 FROM fc_relacion')->fetchColumn();
    $relacionada = (int)q_pf('SELECT COALESCE(MAX(id),0)+1 FROM fc_factura_relacionada')->fetchColumn();

    $servicio = new factura_modelos\_factura_correccion($p, 1);
    check_pf(!$servicio->requiere_revision($fid), 'Activó la corrección con la configuración apagada');
    $servicio->exigir_cancelacion($fid, 2, null);
    $config = proceso_validacion_pf(['modo'=>'informativa','validar_correccion_fiscal'=>true,'permitir_autovalidacion'=>true]);
    $config['codigo'] = 'RF04FIS';
    $config['prioridad'] = 100000;
    $config['config']['etapas'][0]['evidencia'] = ['minimo'=>1];
    $proceso = validacion_pf()->guardar_proceso($config);
    try {
        $fiscal = fiscal_pf();
        check_pf($servicio->requiere_revision($fid), 'La opción activa no protegió la factura');
        rechaza_pf(fn()=>$servicio->exigir_cancelacion($fid, 2, null), 'La aprobación de prefactura abrió la cancelación');
        $enviar = static fn(int $motivo, ?string $uuid):array => validacion_pf()->enviar_correccion(
            $pf['id'], $fid, $pf['revision'], $motivo, $uuid, 'Justificación ficticia de corrección');
        rechaza_pf(fn()=>$enviar(1, null), 'Aceptó motivo 01 sin UUID');
        rechaza_pf(fn()=>$enviar(1, $uuidOriginal), 'Aceptó sustituir un CFDI por sí mismo');
        rechaza_pf(fn()=>$enviar(1, $uuidSustituto), 'Aceptó una sustituta sin relación 04');
        q_pf("INSERT INTO fc_relacion(id,codigo,status,usuario_alta_id,usuario_update_id,descripcion_select,alias,codigo_bis,descripcion,cat_sat_tipo_relacion_id,fc_factura_id)
            VALUES(?,'RF04-R','activo',1,1,'RF04-R','RF04-R','RF04-R','RF04-R',?,?)", [$relacion,$tipo,$fidSustituta]);
        q_pf("INSERT INTO fc_factura_relacionada(id,codigo,status,usuario_alta_id,usuario_update_id,descripcion_select,alias,codigo_bis,descripcion,fc_relacion_id,fc_factura_id)
            VALUES(?,'RF04-FR','activo',1,1,'RF04-FR','RF04-FR','RF04-FR','RF04-FR',?,?)", [$relacionada,$relacion,$fid]);
        $solicitud = $enviar(1, strtolower($uuidSustituto));
        $sid = $solicitud['solicitud']['id'];
        check_pf($solicitud['correccion_fiscal']['uuid_sustitucion'] === $uuidSustituto
            && validacion_pf()->resumen($pf['id'])['solicitud']['solicitud']['id'] === $original['solicitud']['solicitud']['id'],
            'La corrección sustituyó la revisión comercial o cambió el UUID');
        rechaza_pf(fn()=>$servicio->exigir_cancelacion($fid, 1, $uuidSustituto), 'Permitió cancelar con la revisión pendiente');
        rechaza_pf(fn()=>aprobar_evidencia_qa($solicitud), 'Aprobó sin evidencia');
        $respaldada = subir_evidencia_qa($solicitud, [archivo_evidencia_qa()]);
        $devuelta = validacion_pf(2)->resolver($sid, 'REV', 'devolver', 'Falta conformidad del área', $respaldada['solicitud']['revision']);
        check_pf($devuelta['solicitud']['estado'] === 'devuelta'
            && $servicio->estado($fid)['observacion_devolucion'] === 'Falta conformidad del área',
            'La corrección no quedó devuelta con un motivo visible');
        rechaza_pf(fn()=>$servicio->exigir_cancelacion($fid, 1, $uuidSustituto), 'Permitió cancelar con revisión devuelta');
        $nueva = $enviar(1, $uuidSustituto);
        check_pf($nueva['etapas'][0]['evidencia']['actuales'] === 0, 'Reutilizó evidencia de una revisión devuelta');
        $suplente = (int)q_pf('SELECT MAX(id)+1 FROM adm_usuario')->fetchColumn();
        clonar_validacion_pf('adm_usuario', 2, $suplente, ['user'=>'rf04_fiscal_suplente']);
        q_pf("UPDATE adm_usuario SET status='inactivo' WHERE id=2");
        try {
            $nuevaId = $nueva['solicitud']['id'];
            $detalle = validacion_pf()->detalle($nuevaId);
            check_pf($detalle['etapas'][0]['sin_revisor'], 'La corrección fiscal quedó sin vía de reasignación');
            $reasignada = validacion_pf()->reasignar_responsables($nuevaId, 'REV', [$suplente], $nueva['solicitud']['revision'], 'Revisor fiscal suplente');
            rechaza_pf(fn()=>$servicio->exigir_cancelacion($fid, 1, $uuidSustituto), 'Reasignar permitió cancelar antes de aprobar');
            $aprobada = aprobar_evidencia_qa(subir_evidencia_qa($reasignada, [archivo_evidencia_qa()], $suplente), $suplente);
        } finally {
            q_pf("UPDATE adm_usuario SET status='activo' WHERE id=2");
        }
        check_pf($aprobada['solicitud']['estado'] === 'aprobada', 'La corrección no quedó aprobada');
        $servicio->exigir_cancelacion($fid, 1, $uuidSustituto, $uuidOriginal);
        rechaza_pf(fn()=>$servicio->exigir_cancelacion($fid, 1, $uuidSustituto, $uuidSustituto), 'Permitió enviar al PAC un UUID original distinto del revisado');
        rechaza_pf(fn()=>$servicio->exigir_cancelacion($fid, 2, null), 'La aprobación autorizó un motivo distinto');
        check_pf(fiscal_pf() === $fiscal, 'La revisión cambió los comprobantes fiscales');
    } finally {
        validacion_pf()->cambiar_estado_proceso($proceso['id'], false, $proceso['revision']);
    }
    check_pf($servicio->requiere_revision($fid), 'Desactivar la regla omitió una corrección ya iniciada');
});

caso_pf('prefactura_carga_solicitante_exige_respaldo_y_lo_entrega_al_revisor', function (): void {
    $config = proceso_validacion_pf();
    $config['codigo'] = 'RF04-CARGA-PF';
    $config['prioridad'] = 100000;
    $config['config']['etapas'][0]['evidencia'] = [
        'carga_prefactura' => 'solicitante',
        'documentos' => [
            ['codigo'=>'RESPALDO','nombre'=>'Respaldo','obligatorio'=>true],
            ['codigo'=>'ANEXO','nombre'=>'Anexo','obligatorio'=>false],
        ],
    ];
    $proceso = validacion_pf()->guardar_proceso($config);
    try {
        $prefactura = nuevo_pf()->crear(datos_validacion_pf());
        $id = $prefactura['id'];
        $revision = $prefactura['revision'];
        $servicio = validacion_evidencia_qa(1);
        $enviar = static fn (array $adjuntos = []): array => $servicio->enviar(
            $id, $revision, evidencias:$adjuntos, storageRoot:evidencia_root_qa());
        $anexo = ['etapa'=>'REV','documento_codigo'=>'ANEXO','archivo'=>archivo_evidencia_qa('Anexo.pdf')];
        $respaldo = ['etapa'=>'REV','documento_codigo'=>'RESPALDO','archivo'=>archivo_evidencia_qa('Respaldo.pdf')];
        $rutas = rutas_evidencias_qa();

        check_pf(array_column($servicio->etapas_carga_prefactura($id), 'codigo') === ['REV'],
            'No expuso la etapa de carga desde la prefactura');
        rechaza_pf(fn () => $enviar(), 'Envió la prefactura sin respaldo');
        rechaza_pf(fn () => $enviar([$anexo]), 'Un anexo opcional cubrió el respaldo requerido');
        check_pf((int)q_pf('SELECT COUNT(*) FROM fc_prefactura_validacion_solicitud WHERE prefactura_id=?', [$id])->fetchColumn() === 0
            && rutas_evidencias_qa() === $rutas, 'El envío rechazado dejó una solicitud o archivos');
        $solicitud = $enviar([$respaldo]);
        $sid = $solicitud['solicitud']['id'];
        $detalle = validacion_evidencia_qa()->detalle($sid);
        $evidencia = $detalle['etapas'][0]['evidencia'];
        check_pf($evidencia['faltantes'] === 0 && $evidencia['puede_adjuntar'] === false
            && $detalle['etapas'][0]['puede_aprobar'] === true, 'El solicitante no entregó el respaldo utilizable por el revisor');
        check_pf($evidencia['archivos'][0]['documento_codigo'] === 'RESPALDO'
            && $evidencia['archivos'][0]['usuario_id'] === 1, 'Se perdió el tipo o la autoría del archivo');
        rechaza_pf(fn () => validacion_evidencia_qa()->adjuntar_evidencias(
            $sid, 'REV', [archivo_evidencia_qa()], $detalle['solicitud']['revision'], evidencia_root_qa(), 'ANEXO'),
            'El revisor pudo cargar en una etapa exclusiva del solicitante');
        rechaza_pf(fn () => convertir_pf($id, $revision, '2026-12-07'), 'El respaldo sustituyó la aprobación de la prefactura');
        check_pf(aprobar_evidencia_qa($detalle)['solicitud']['estado'] === 'aprobada', 'No aprobó usando el respaldo existente');
    } finally {
        validacion_pf()->cambiar_estado_proceso($proceso['id'], false, $proceso['revision']);
    }
});

caso_pf('factura_carga_mixta_previsualiza_umbrales_y_mantiene_bloqueo_hasta_aprobar', function (): void {
    configurar_revision_qa('propuesta');
    $csd = (int)q_pf('SELECT COALESCE(MAX(id),0)+1 FROM fc_csd')->fetchColumn();
    clonar_validacion_pf('fc_csd', 2, $csd, ['serie'=>'RF04C','codigo'=>'RF04C-CSD','codigo_bis'=>'RF04C-CSD',
        'descripcion_select'=>'RF04C-CSD','alias'=>'RF04C-CSD']);
    $datos = datos_validacion_pf();
    $datos['cabecera']['fc_csd_id'] = $csd;
    $f = nueva_factura_revision_qa(datos:$datos);
    $fid = $f['factura_id'];
    $pf = $f['prefactura'];
    $config = proceso_validacion_pf(['importe_min'=>'200.00']);
    $config['codigo'] = 'RF04-CARGA-FC';
    $config['prioridad'] = 100000;
    $config['config']['etapas'][0]['evidencia'] = [
        'carga_factura' => 'ambos',
        'documentos' => [
            ['codigo'=>'RESPALDO','nombre'=>'Respaldo','obligatorio'=>true],
            ['codigo'=>'ANEXO','nombre'=>'Anexo','obligatorio'=>false],
        ],
    ];
    $proceso = validacion_pf()->guardar_proceso($config);
    try {
        $motivo = 'Se ajustan los conceptos respaldados por el servicio entregado.';
        $antes = captura_propuesta_qa($fid);
        $huella = revision_qa()->resumen($fid)['huella_cobro'];
        $partidaId = (int)$antes['partidas'][0]['id'];
        $propuesta = partida_propuesta_qa($partidaId);
        $menor = [$partidaId=>['cantidad'=>'1','valor_unitario'=>'110','descuento'=>'0']];
        $solicitudes = (int)q_pf('SELECT COUNT(*) FROM fc_prefactura_validacion_solicitud WHERE factura_id=?', [$fid])->fetchColumn();
        check_pf(revision_qa()->etapas_carga_propuesta($fid, $pf['revision'], $motivo, $huella, $menor) === [],
            'La vista previa mostró un proceso cuyo importe mínimo no se alcanza');
        $etapas = revision_qa()->etapas_carga_propuesta($fid, $pf['revision'], $motivo, $huella, $propuesta);
        check_pf(($etapas[0]['evidencia']['carga_factura'] ?? null) === 'ambos',
            'La vista previa no aplicó la regla sobre el importe propuesto');
        check_pf(captura_propuesta_qa($fid) === $antes
            && (int)q_pf('SELECT COUNT(*) FROM fc_prefactura_validacion_solicitud WHERE factura_id=?', [$fid])->fetchColumn() === $solicitudes,
            'La vista previa alteró el documento o la solicitud');

        $anexo = ['etapa'=>'REV','documento_codigo'=>'ANEXO','archivo'=>archivo_evidencia_qa('Anexo.pdf')];
        $ajuste = ['factura_id'=>$fid,'huella_cobro'=>$huella,'partidas'=>$propuesta];
        $solicitud = validacion_evidencia_qa(1)->enviar($pf['id'], $pf['revision'], $motivo, $ajuste,
            [$anexo], evidencia_root_qa());
        $sid = $solicitud['solicitud']['id'];
        check_pf($solicitud['solicitud']['tipo_documento'] === 'factura' && $solicitud['etapas'][0]['evidencia']['faltantes'] === 1
            && $solicitud['etapas'][0]['evidencia']['archivos'][0]['documento_codigo'] === 'ANEXO',
            'La carga opcional se perdió o satisfizo el tipo obligatorio');
        rechaza_pf(fn () => aprobar_evidencia_qa($solicitud), 'Aprobó el ajuste con un respaldo pendiente');
        rechaza_pf(fn () => guardia_validacion_pf($fid), 'Liberó la factura antes de completar la revisión');
        $respaldada = validacion_evidencia_qa()->adjuntar_evidencias(
            $sid, 'REV', [archivo_evidencia_qa('Respaldo.pdf')], $solicitud['solicitud']['revision'],
            evidencia_root_qa(), 'RESPALDO');
        check_pf($respaldada['etapas'][0]['evidencia']['faltantes'] === 0
            && array_column($respaldada['etapas'][0]['evidencia']['archivos'], 'usuario_id') === [1,2],
            'El revisor no pudo completar el expediente del solicitante');
        check_pf(captura_propuesta_qa($fid) === $antes, 'Cambió los importes durante la revisión');
        rechaza_pf(fn () => guardia_validacion_pf($fid), 'La evidencia sustituyó la aprobación');
        check_pf(aprobar_evidencia_qa($respaldada)['solicitud']['estado'] === 'aprobada'
            && guardia_validacion_pf($fid), 'El ajuste aprobado no liberó la guardia local');
    } finally {
        validacion_pf()->cambiar_estado_proceso($proceso['id'], false, $proceso['revision']);
    }
});

$clases=$baseline['clases_reales'];
foreach([_factura_revision::class,_factura_revision_reglas::class,\gamboamartin\facturacion\models\_factura_propuesta::class]as$clase){$f=(new ReflectionClass($clase))->getFileName();check_pf(is_string($f)&&str_starts_with($f,'/var/www/html/facturacion/'),'Clase nueva fuera de aplicación real');$clases[$clase]=['archivo'=>$f,'sha256'=>hash_file('sha256',$f)];}
echo json_encode(['estado'=>'PASS_PREFACTURA_SQL_CASOS','suite'=>'factura_revision_integracion','baseline_casos'=>count($baseline['casos']),'casos'=>$casos,'aserciones'=>$aserciones,'pac_real'=>false,'clases_reales'=>$clases],JSON_THROW_ON_ERROR);
