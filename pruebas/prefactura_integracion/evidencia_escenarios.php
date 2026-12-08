<?php
declare(strict_types=1);
use gamboamartin\facturacion\models\_prefactura_validacion as ValidacionEvidenciaQA;
use gamboamartin\facturacion\models\_prefactura_evidencia_archivo as ArchivoEvidenciaQA;
// Todos los archivos y SQL viven dentro del namespace efímero sin red del laboratorio.
$evidenciaRoot='/tmp/qa-evidencia-'.getmypid();mkdir($evidenciaRoot,0700);mkdir($evidenciaRoot.'/almacen',0700);mkdir($evidenciaRoot.'/entradas',0700);
function evidencia_root_qa():string{return $GLOBALS['evidenciaRoot'].'/almacen';}
function validacion_evidencia_qa(int $usuario=2,bool $uploadSintetico=true):ValidacionEvidenciaQA
{
    global$p;
    $factory=$uploadSintetico?static fn(string $root)=>new ArchivoEvidenciaQA($root,static fn($f)=>is_file($f)&&str_starts_with($f,$GLOBALS['evidenciaRoot'].'/entradas/'),static fn($a,$b)=>rename($a,$b)):null;
    return new ValidacionEvidenciaQA($p,$usuario,$factory);
}
function archivo_evidencia_qa(string $nombre='Evidencia.pdf',?string $contenido=null,int $tamano=0):array
{
    $contenido??="%PDF-1.4\n% Evidencia sintética ".bin2hex(random_bytes(8))."\n%%EOF";$path=$GLOBALS['evidenciaRoot'].'/entradas/'.bin2hex(random_bytes(8));file_put_contents($path,$contenido);
    if($tamano>strlen($contenido)){$h=fopen($path,'r+b');ftruncate($h,$tamano);fclose($h);}
    return ['name'=>$nombre,'tmp_name'=>$path,'size'=>filesize($path),'error'=>UPLOAD_ERR_OK];
}
function caso_solicitud_evidencia_qa(int $minimo=0,bool $todos=false,int $segundoRevisor=0):array
{
    static $n=0;$n++;
    $d=proceso_validacion_pf();$d['codigo']='EVQA'.$n;$d['prioridad']=100000;$d['config']['etapas'][0]['evidencia']=['minimo'=>$minimo,'instrucciones'=>'Comprobante de laboratorio'];
    if($todos){check_pf($segundoRevisor>0,'Falta el revisor propio de este escenario');$d['config']['etapas'][0]['regla']='todos';$d['config']['etapas'][0]['responsables']=[2,$segundoRevisor];}
    validacion_pf()->guardar_proceso($d);$pf=nuevo_pf()->crear(datos_validacion_pf());return validacion_pf()->enviar($pf['id'],$pf['revision']);
}
function subir_evidencia_qa(array $s,array $files,int $usuario=2):array{return validacion_evidencia_qa($usuario)->adjuntar_evidencias($s['solicitud']['id'],'REV',$files,$s['solicitud']['revision'],evidencia_root_qa());}
function aprobar_evidencia_qa(array $s,int $usuario=2):array{return validacion_evidencia_qa($usuario)->resolver($s['solicitud']['id'],'REV','aprobar','',$s['solicitud']['revision'],evidencia_root_qa());}
function contar_evidencias_qa(int $sol):int{return(int)q_pf("SELECT COUNT(*) FROM fc_prefactura_validacion_evidencia WHERE solicitud_id=? AND status='activo'",[$sol])->fetchColumn();}
function rutas_evidencias_qa():array{$r=glob(evidencia_root_qa().'/*');sort($r);return$r;}
caso_pf('evidencia_historica_opcional_sin_tabla_no_bloquea',function()use($p){
    $s=caso_solicitud_evidencia_qa();$id=$s['solicitud']['id'];$snapshot=json_decode(q_pf('SELECT snapshot FROM fc_prefactura_validacion_solicitud WHERE id=?',[$id])->fetchColumn(),true);unset($snapshot['proceso']['config']['etapas'][0]['evidencia']);q_pf('UPDATE fc_prefactura_validacion_solicitud SET snapshot=? WHERE id=?',[json_encode($snapshot),$id]);
    $p->exec('RENAME TABLE fc_prefactura_validacion_evidencia TO qa_evidencia_temporal');
    try{$r=aprobar_evidencia_qa($s);check_pf($r['solicitud']['estado']==='aprobada'&&$r['etapas'][0]['evidencia']['minimo']===0&&!$r['etapas'][0]['evidencia']['disponible'],'La solicitud histórica opcional quedó bloqueada');}finally{$p->exec('RENAME TABLE qa_evidencia_temporal TO fc_prefactura_validacion_evidencia');}
});
caso_pf('evidencia_minimo_dos_bloquea_sin_decisiones_y_aprueba_al_completar',function(){
    $s=caso_solicitud_evidencia_qa(2);$id=$s['solicitud']['id'];rechaza_pf(fn()=>aprobar_evidencia_qa($s),'Aprobó sin evidencias');check_pf((int)q_pf('SELECT COUNT(*) FROM fc_prefactura_validacion_decision WHERE solicitud_id=?',[$id])->fetchColumn()===0,'El rechazo dejó decisión');
    $s=subir_evidencia_qa($s,[archivo_evidencia_qa()]);check_pf($s['etapas'][0]['evidencia']['faltantes']===1&&!$s['etapas'][0]['puede_aprobar'],'No informó la evidencia faltante');rechaza_pf(fn()=>aprobar_evidencia_qa($s),'Aprobó con mínimo incompleto');
    $s=subir_evidencia_qa($s,[archivo_evidencia_qa()]);check_pf($s['etapas'][0]['evidencia']['faltantes']===0&&$s['etapas'][0]['puede_aprobar'],'No habilitó aprobación');$s=aprobar_evidencia_qa($s);check_pf($s['solicitud']['estado']==='aprobada','No aprobó expediente completo');
});
caso_pf('evidencia_obligatoria_sin_tabla_falla_cerrada_permite_devolver',function()use($p){
    $s=caso_solicitud_evidencia_qa(1);$p->exec('RENAME TABLE fc_prefactura_validacion_evidencia TO qa_evidencia_temporal');
    try{rechaza_pf(fn()=>aprobar_evidencia_qa($s),'Aprobó sin módulo de evidencias');$r=validacion_evidencia_qa()->resolver($s['solicitud']['id'],'REV','devolver','Falta comprobante',$s['solicitud']['revision']);check_pf($r['solicitud']['estado']==='devuelta','Bloqueó devolución por ausencia de evidencia');}finally{$p->exec('RENAME TABLE qa_evidencia_temporal TO fc_prefactura_validacion_evidencia');}
});
caso_pf('evidencia_upload_exige_origen_http_sin_adaptador_de_laboratorio',function(){
    $s=caso_solicitud_evidencia_qa();$id=$s['solicitud']['id'];$f=archivo_evidencia_qa();rechaza_pf(fn()=>validacion_evidencia_qa(2,false)->adjuntar_evidencias($id,'REV',[$f],$s['solicitud']['revision'],evidencia_root_qa()),'Aceptó ruta del servidor como upload');check_pf(contar_evidencias_qa($id)===0&&is_file($f['tmp_name']),'El rechazo alteró archivos o metadatos');
});
caso_pf('evidencia_revision_obsoleta_y_sin_permiso_no_escriben',function(){
    $s=caso_solicitud_evidencia_qa();$id=$s['solicitud']['id'];$antes=rutas_evidencias_qa();$f=archivo_evidencia_qa();
    rechaza_pf(fn()=>validacion_evidencia_qa(999)->adjuntar_evidencias($id,'REV',[$f],$s['solicitud']['revision'],evidencia_root_qa()),'Adjuntó usuario ajeno');
    rechaza_pf(fn()=>validacion_evidencia_qa()->adjuntar_evidencias($id,'REV',[$f],$s['solicitud']['revision']+1,evidencia_root_qa()),'Aceptó revisión obsoleta');
    check_pf(contar_evidencias_qa($id)===0&&rutas_evidencias_qa()===$antes,'Permisos/revisión dejaron escrituras');
});
caso_pf('evidencia_duplicada_no_cuenta_dos_veces_ni_deja_archivos',function(){
    $s=caso_solicitud_evidencia_qa(2);$bytes="%PDF-1.4\nContenido repetido\n%%EOF";$s=subir_evidencia_qa($s,[archivo_evidencia_qa('Primera.pdf',$bytes)]);$antes=rutas_evidencias_qa();
    rechaza_pf(fn()=>subir_evidencia_qa($s,[archivo_evidencia_qa('Otro nombre.pdf',$bytes)]),'Duplicó evidencia por distinto nombre');check_pf(contar_evidencias_qa($s['solicitud']['id'])===1&&rutas_evidencias_qa()===$antes,'Duplicado alteró contador o archivos');
});
caso_pf('evidencia_descarga_autorizada_idor_y_dto_privado',function(){
    $s=subir_evidencia_qa(caso_solicitud_evidencia_qa(),[archivo_evidencia_qa()]);$id=$s['solicitud']['id'];$eid=$s['etapas'][0]['evidencia']['archivos'][0]['id'];$d=validacion_evidencia_qa()->descargar_evidencia($id,$eid,evidencia_root_qa());
    check_pf(is_file($d['ruta'])&&hash_file('sha256',$d['ruta'])===$d['sha256']&&$d['mime']==='application/pdf','Descarga no entrega archivo íntegro');
    foreach(['ruta','clave','sha256']as$campo)check_pf(!array_key_exists($campo,$s['etapas'][0]['evidencia']['archivos'][0]),'DTO expone ruta privada');
    $otra=caso_solicitud_evidencia_qa();rechaza_pf(fn()=>validacion_evidencia_qa()->descargar_evidencia($otra['solicitud']['id'],$eid,evidencia_root_qa()),'IDOR entre solicitudes');rechaza_pf(fn()=>validacion_evidencia_qa(999)->descargar_evidencia($id,$eid,evidencia_root_qa()),'Usuario ajeno descargó');
});
caso_pf('evidencia_retirar_reduce_contador_conserva_original_y_auditoria',function(){
    $s=subir_evidencia_qa(caso_solicitud_evidencia_qa(1),[archivo_evidencia_qa()]);$id=$s['solicitud']['id'];$eid=$s['etapas'][0]['evidencia']['archivos'][0]['id'];$f=validacion_evidencia_qa()->descargar_evidencia($id,$eid,evidencia_root_qa());
    $s=validacion_evidencia_qa()->retirar_evidencia($id,$eid,$s['solicitud']['revision'],evidencia_root_qa());check_pf($s['etapas'][0]['evidencia']['actuales']===0&&$s['etapas'][0]['evidencia']['faltantes']===1&&is_file($f['ruta']),'Retirar borró original o no actualizó mínimo');
    check_pf(q_pf('SELECT status FROM fc_prefactura_validacion_evidencia WHERE id=?',[$eid])->fetchColumn()==='retirada'&&end($s['historial'])['tipo']==='evidencia_retirada','Retirar perdió auditoría');rechaza_pf(fn()=>validacion_evidencia_qa()->descargar_evidencia($id,$eid,evidencia_root_qa()),'Descargó evidencia retirada');
});
caso_pf('evidencia_regla_todos_congela_adjuntos_tras_primera_decision',function(){
    $segundoRevisor=(int)q_pf('SELECT COALESCE(MAX(id),0)+1 FROM adm_usuario')->fetchColumn();clonar_validacion_pf('adm_usuario',2,$segundoRevisor,['user'=>'qa_evidencia_'.$segundoRevisor]);$s=subir_evidencia_qa(caso_solicitud_evidencia_qa(1,true,$segundoRevisor),[archivo_evidencia_qa()]);$id=$s['solicitud']['id'];$eid=$s['etapas'][0]['evidencia']['archivos'][0]['id'];$s=aprobar_evidencia_qa($s);
    check_pf($s['solicitud']['estado']==='en_revision','Regla todos se aprobó prematuramente');$d=validacion_evidencia_qa($segundoRevisor)->detalle($id);check_pf($d['etapas'][0]['puede_resolver']&&!$d['etapas'][0]['evidencia']['puede_adjuntar'],'No congeló expediente compartido');
    rechaza_pf(fn()=>subir_evidencia_qa($d,[archivo_evidencia_qa()],$segundoRevisor),'Alteró evidencias después del primer voto');rechaza_pf(fn()=>validacion_evidencia_qa($segundoRevisor)->retirar_evidencia($id,$eid,$d['solicitud']['revision'],evidencia_root_qa()),'Retiró archivo revisado');$d=aprobar_evidencia_qa($d,$segundoRevisor);check_pf($d['solicitud']['estado']==='aprobada','Bloqueó segunda aprobación del mismo expediente');
});
caso_pf('evidencia_limites_veinte_archivos_y_cincuenta_mb_por_envio',function(){
    $s=caso_solicitud_evidencia_qa();$files=[];for($i=0;$i<20;$i++)$files[]=archivo_evidencia_qa('Archivo'.$i.'.pdf');$s=subir_evidencia_qa($s,$files);check_pf($s['etapas'][0]['evidencia']['actuales']===20&&!$s['etapas'][0]['evidencia']['puede_adjuntar'],'No aplicó máximo veinte');rechaza_pf(fn()=>subir_evidencia_qa($s,[archivo_evidencia_qa()]),'Aceptó evidencia21');
    $s=caso_solicitud_evidencia_qa();$before=rutas_evidencias_qa();$files=[];for($i=0;$i<3;$i++)$files[]=archivo_evidencia_qa('Grande'.$i.'.pdf',null,18*1024*1024);rechaza_pf(fn()=>subir_evidencia_qa($s,$files),'Aceptó lote mayor a50MB');check_pf(contar_evidencias_qa($s['solicitud']['id'])===0&&rutas_evidencias_qa()===$before,'Límite de lote dejó cambios');
    foreach($files as$f)unlink($f['tmp_name']);
});
caso_pf('evidencia_fallo_auditoria_compensa_sql_y_archivos',function()use($p){
    $s=caso_solicitud_evidencia_qa();$id=$s['solicitud']['id'];$before=rutas_evidencias_qa();$snapshot=q_pf('SELECT * FROM fc_prefactura_validacion_solicitud WHERE id=?',[$id])->fetch(PDO::FETCH_ASSOC);
    $p->exec("CREATE TRIGGER qa_evidencia_auditoria_falla BEFORE INSERT ON fc_prefactura_validacion_evento FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Auditoria sintética interrumpida'");
    try{rechaza_pf(fn()=>subir_evidencia_qa($s,[archivo_evidencia_qa(),archivo_evidencia_qa()]),'Confirmó evidencia sin auditoría');}finally{$p->exec('DROP TRIGGER qa_evidencia_auditoria_falla');}
    check_pf(contar_evidencias_qa($id)===0&&rutas_evidencias_qa()===$before&&q_pf('SELECT * FROM fc_prefactura_validacion_solicitud WHERE id=?',[$id])->fetch(PDO::FETCH_ASSOC)===$snapshot,'El rollback dejó evidencia, archivo o revisión');
});
caso_pf('evidencia_archivo_perdido_o_modificado_impide_aprobar_y_descargar',function(){
    foreach(['modificado','ausente']as$modo){$s=subir_evidencia_qa(caso_solicitud_evidencia_qa(1),[archivo_evidencia_qa()]);$id=$s['solicitud']['id'];$eid=$s['etapas'][0]['evidencia']['archivos'][0]['id'];$f=validacion_evidencia_qa()->descargar_evidencia($id,$eid,evidencia_root_qa());if($modo==='modificado')file_put_contents($f['ruta'],'Archivo modificado');else unlink($f['ruta']);
        rechaza_pf(fn()=>aprobar_evidencia_qa($s),'Aprobó evidencia sin integridad');rechaza_pf(fn()=>validacion_evidencia_qa()->descargar_evidencia($id,$eid,evidencia_root_qa()),'Descargó evidencia sin integridad');check_pf((int)q_pf('SELECT COUNT(*) FROM fc_prefactura_validacion_decision WHERE solicitud_id=?',[$id])->fetchColumn()===0,'Integridad fallida dejó voto');}
});
caso_pf('evidencia_commit_incierto_conserva_bytes_antes_y_despues_confirmacion',function(){
    foreach([false,true]as$durable){
        $s=caso_solicitud_evidencia_qa();$id=$s['solicitud']['id'];$antes=rutas_evidencias_qa();
        $otra=new class($durable)extends PDO{
            public function __construct(private readonly bool $durable){parent::__construct('mysql:unix_socket=/run/mysqld/mysqld.sock;dbname=qa_csd_integral;charset=utf8mb4','qa_csd_integral','QA-EFIMERA-SIN-VALIDEZ',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);}
            public function commit():bool{if($this->durable)parent::commit();throw new RuntimeException('Respuesta sintética de COMMIT interrumpida');}
        };
        $factory=static fn(string $root)=>new ArchivoEvidenciaQA($root,static fn($p)=>is_file($p)&&str_starts_with($p,$GLOBALS['evidenciaRoot'].'/entradas/'),static fn($a,$b)=>rename($a,$b));
        $servicio=new ValidacionEvidenciaQA($otra,2,$factory);$log=$GLOBALS['evidenciaRoot'].'/commit-incierto.log';$anterior=ini_get('error_log');ini_set('error_log',$log);
        try{rechaza_pf(fn()=>$servicio->adjuntar_evidencias($id,'REV',[archivo_evidencia_qa()],$s['solicitud']['revision'],evidencia_root_qa()),'No informó incertidumbre de confirmación');}finally{ini_set('error_log',$anterior);}
        $nuevos=array_values(array_diff(rutas_evidencias_qa(),$antes));check_pf(count($nuevos)===1&&contar_evidencias_qa($id)===($durable?1:0),'Borró bytes ante confirmación incierta');
        check_pf(str_contains(file_get_contents($log),'archivos privados conservados para conciliación'),'No registró necesidad de conciliación');
        if($durable){$e=(int)q_pf('SELECT id FROM fc_prefactura_validacion_evidencia WHERE solicitud_id=?',[$id])->fetchColumn();$d=validacion_evidencia_qa()->descargar_evidencia($id,$e,evidencia_root_qa());check_pf($d['ruta']===$nuevos[0]&&is_file($d['ruta']),'Confirmación durable perdió archivo');}
        else unlink($nuevos[0]); // Sólo el huérfano sintético confirmado sin metadatos; nunca datos productivos.
    }
});
