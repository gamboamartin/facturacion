<?php
declare(strict_types=1);
namespace gamboamartin\facturacion\models;
use PDO;
use RuntimeException;
use Throwable;

/** Revisión de la factura vigente sin reescribir su prefactura ni los expedientes aprobados. */
final class _factura_revision
{
    private const POLITICA_PROPUESTA_REENVIO = 'propuesta_reenvio';
    private readonly int $usuario;
    public function __construct(private readonly PDO $link,int $usuarioId=0)
    {$this->usuario=$usuarioId>0?$usuarioId:_prefactura_acceso::usuario_sesion();}
    private function sql(string $sql,array $v=[]):\PDOStatement
    {$q=$this->link->prepare($sql);if(!$q||!$q->execute($v))throw new RuntimeException('No se pudo consultar la revisión de factura.');return$q;}
    private function exigir(bool $ok,string $mensaje,int $codigo=409):void{if(!$ok)throw new RuntimeException($mensaje,$codigo);}
    private function acceso():_prefactura_acceso{return new _prefactura_acceso($this->link,$this->usuario);}
    public static function disponible(PDO $link):bool
    {
        $q=$link->query("SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('fc_factura_revision_config','fc_factura_revision_adenda')");
        if(!$q)throw new RuntimeException('No se pudo comprobar el módulo de revisión de facturas.');$rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if(!$rows)return false;if(count($rows)!==2)throw new RuntimeException('La instalación de revisión de facturas está incompleta.');
        foreach($rows as$r)if(strcasecmp($r['ENGINE'],'InnoDB')!==0)throw new RuntimeException('La revisión de facturas requiere tablas transaccionales.');return true;
    }
    public function configuracion(bool $lock=false):array
    {
        if(!self::disponible($this->link))return['habilitado'=>false,'politica_origen'=>'conservar','revisar_cambios'=>false,'permitir_reenvio_original'=>false,'revision'=>0];
        $r=$this->sql('SELECT * FROM fc_factura_revision_config WHERE id=1'.($lock?' FOR UPDATE':''))->fetch(PDO::FETCH_ASSOC);
        $this->exigir((bool)$r&&(int)$r['revision']>0&&in_array((string)$r['revisar_cambios'],['0','1'],true),'La política de revisión de facturas no es válida.');
        $reenvio=$r['politica_origen']===self::POLITICA_PROPUESTA_REENVIO;
        return['habilitado'=>true,'politica_origen'=>_factura_revision_reglas::politica($reenvio?'propuesta':$r['politica_origen']),
            'revisar_cambios'=>(bool)$r['revisar_cambios'],'permitir_reenvio_original'=>$reenvio,'revision'=>(int)$r['revision']];
    }
    private function tx(callable $f):mixed
    {
        $this->exigir(self::disponible($this->link),'La revisión de facturas no está habilitada.');$this->exigir(!$this->link->inTransaction(),'La revisión necesita una transacción propia.');
        $this->link->beginTransaction();try{(new _prefactura_validacion($this->link,$this->usuario))->bloquear_operacion_documento();$r=$f();$this->exigir($this->link->commit(),'No se confirmó guardar la revisión.');return$r;}catch(Throwable$e){if($this->link->inTransaction())$this->link->rollBack();throw$e;}
    }
    private function evento(?int $sid,string $tipo,array $datos):void
    {$this->sql('INSERT INTO fc_prefactura_validacion_evento(solicitud_id,usuario_id,tipo,datos) VALUES(?,?,?,?)',[$sid,$this->usuario,$tipo,json_encode($datos,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);}
    public function guardar_configuracion(array $d):array
    {
        $modo=_factura_revision_reglas::politica($d['politica_origen']??null);$vigilar=_prefactura_validacion_reglas::booleano($d['revisar_cambios']??true);$revision=_prefactura_validacion_reglas::entero($d['revision']??0);
        $reenvio=isset($d['permitir_reenvio_original'])?_prefactura_validacion_reglas::booleano($d['permitir_reenvio_original']):null;
        return$this->tx(function()use($modo,$vigilar,$revision,$reenvio){$this->acceso()->exigir('procesos_validacion');$antes=$this->configuracion(true);$this->exigir($antes['revision']===$revision,'La política cambió. Actualiza antes de guardar.');
            $almacenado=$modo==='propuesta'&&($reenvio??$antes['permitir_reenvio_original'])?self::POLITICA_PROPUESTA_REENVIO:$modo;
            $this->sql('UPDATE fc_factura_revision_config SET politica_origen=?,revisar_cambios=?,revision=revision+1,usuario_update_id=? WHERE id=1 AND revision=?',[$almacenado,(int)$vigilar,$this->usuario,$revision]);
            $despues=$this->configuracion();$this->evento(null,'factura_politica_actualizada',['anterior'=>$antes,'actual'=>$despues]);return$despues;});
    }
    /** El orden de bloqueo coincide con la validación existente: política, PF, solicitud y factura. */
    private function contexto(int $fid,bool $lock=false):array
    {
        $this->exigir($fid>0,'Selecciona una factura.',422);
        $v=$this->sql('SELECT prefactura_id FROM fc_prefactura_factura WHERE factura_id=?'.($lock?' FOR UPDATE':''),[$fid])->fetchColumn();
        $this->exigir((bool)$v,'La factura no está vinculada con una prefactura.',404);
        $pf=(new _prefactura_validacion_documento($this->link))->prefactura((int)$v,$lock);
        $r=$this->sql('SELECT * FROM fc_prefactura_validacion_solicitud WHERE prefactura_id=? AND '._factura_correccion::ES_OPERATIVA.' ORDER BY id DESC LIMIT 1'.($lock?' FOR UPDATE':''),[$v])->fetch(PDO::FETCH_ASSOC);
        $fc=(new _prefactura_validacion_documento($this->link))->factura($fid,$lock);
        return['prefactura'=>$pf,'solicitud'=>$r?:null,'factura'=>$fc];
    }
    private function puede_expediente(?array $r):bool
    {
        $p=$this->acceso()->permisos();if($p['procesos_validacion'])return true;if(!$r||!$p['consulta_validacion'])return false;
        $s=json_decode($r['snapshot'],true,64,JSON_THROW_ON_ERROR);
        return _prefactura_validacion_reglas::asignado($s,$this->usuario);
    }
    private function autorizar_consulta(array $ctx):void
    {
        $fp=$this->acceso()->permisos_factura();$p=$this->acceso()->permisos();
        $this->exigir($fp['consulta']||$fp['modifica']||$p['procesos_validacion']||$this->puede_expediente($ctx['solicitud']),'No tienes acceso a esta factura.',403);
    }
    private function estado_fiscal(int $facturaId, bool $lock=false): array
    {
        $r=$this->sql('SELECT f.etapa,f.status,f.folio_fiscal,
            EXISTS(SELECT 1 FROM fc_cfdi_sellado s WHERE s.fc_factura_id=f.id) AS tiene_sello
            FROM fc_factura f WHERE f.id=?'.($lock?' FOR UPDATE':''),[$facturaId])->fetch(PDO::FETCH_ASSOC);
        $this->exigir((bool)$r,'No existe la factura.',404);
        $etapa=strtoupper(trim((string)$r['etapa']));
        $folio=trim((string)$r['folio_fiscal']);
        $tieneFolio=$folio!=='' && strcasecmp($folio,'SIN UUID')!==0;
        $activo=$r['status']==='activo';
        $posTimbrado=$tieneFolio || (bool)$r['tiene_sello'] || in_array($etapa,['TIMBRADO','CANCELADO'],true);
        return [
            'borrador'=>$activo && $etapa==='ALTA' && !$posTimbrado,
            'pos_timbrado'=>$posTimbrado,
            'cancelada'=>$etapa==='CANCELADO',
            'admite_cancelacion'=>$activo && $etapa!=='CANCELADO'
                && preg_match('/\A[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}\z/i',$folio)===1,
        ];
    }
    private function mutable(array $fc):void
    {
        $estado=$this->estado_fiscal((int)$fc['documento']['id'],true);
        $this->exigir($estado['borrador'],'Sólo puede revisarse un borrador activo, sin timbrar.');
    }
    private function adenda(array $ctx):?array
    {
        $r=$this->sql('SELECT * FROM fc_factura_revision_adenda WHERE factura_id=? AND prefactura_id=? ORDER BY id DESC LIMIT 1',[$ctx['factura']['documento']['id'],$ctx['prefactura']['registro']['id']])->fetch(PDO::FETCH_ASSOC);
        if(!$r)return null;return$r;
    }
    private function aprobacion_previa(int $pfId):bool
    {
        $rows=$this->sql("SELECT e.tipo,e.datos FROM fc_prefactura_validacion_evento e JOIN fc_prefactura_validacion_solicitud s ON s.id=e.solicitud_id WHERE s.prefactura_id=? AND "._factura_correccion::ES_OPERATIVA." AND e.tipo IN ('decision','exceptuada','vinculo_aprobado') ORDER BY e.id",[$pfId])->fetchAll(PDO::FETCH_ASSOC);
        foreach($rows as$r){$d=json_decode($r['datos'],true,64,JSON_THROW_ON_ERROR);if($r['tipo']!=='decision'||($d['estado']??'')==='aprobada')return true;}
        return(bool)$this->sql("SELECT id FROM fc_prefactura_validacion_solicitud WHERE prefactura_id=? AND "._factura_correccion::ES_OPERATIVA." AND estado IN ('aprobada','exceptuada') LIMIT 1",[$pfId])->fetchColumn();
    }
    public function resumen(int $fid):array
    {
        if(!self::disponible($this->link))return['habilitado'=>false,'puede_ver_expediente'=>false];
        $c=$this->contexto($fid);$this->autorizar_consulta($c);$p=$c['prefactura'];$r=$c['solicitud'];$politica=$this->configuracion();$doc=$c['factura']['documento'];$hash=_factura_revision_reglas::huella($doc);
        $snapshot=$r?json_decode($r['snapshot'],true,64,JSON_THROW_ON_ERROR):null;$base=$snapshot['documento']??null;
        $propuesta=$snapshot['propuesta']??null;
        $cambio=$r&&($r['tipo_documento']==='factura'? !hash_equals(_factura_revision_reglas::huella($base),$hash):_factura_revision_reglas::comparable($base,true)!==_factura_revision_reglas::comparable($doc));
        if ($propuesta && $r['estado']!=='aprobada') {
            $cambio=!hash_equals($propuesta['huella_anterior'],$hash);
        }
        $verificacionOrigen=$r&&$r['tipo_documento']==='prefactura'&&((int)$r['factura_id']!==$fid||!is_string($r['huella_factura'])||!hash_equals($r['huella_factura'],$c['factura']['huella']));
        $politicaGeneral=$this->sql('SELECT exigir_prefactura,permitir_excepciones FROM fc_prefactura_validacion_config WHERE id=1')->fetch(PDO::FETCH_ASSOC);
        $modoProceso=$snapshot['proceso']['config']['modo']??null;
        if($snapshot===null){
            $identidad=(new _prefactura_validacion_documento($this->link))->identidad($p['captura']['cabecera'],false);
            $modoProceso=(new _prefactura_validacion($this->link,$this->usuario))->modalidad_consultada($p['captura'],$identidad);
        }
        $restriccionAnterior=(bool)$politicaGeneral['exigir_prefactura']||in_array($modoProceso,['bloquear_creacion','bloquear_timbrado'],true);
        $modoPropuesta=$politica['politica_origen']==='propuesta';
        $aprobada=($modoPropuesta||$politica['revisar_cambios'])&&$this->aprobacion_previa((int)$p['registro']['id']);
        $proteccionCambios=$propuesta!==null||$aprobada;
        $requiere=($cambio||$verificacionOrigen)&&($restriccionAnterior||$proteccionCambios);
        $puede=$this->puede_expediente($r);$dto=null;
        if($r){$permisos=$this->acceso()->permisos();
            if($puede)$dto=(new _prefactura_validacion($this->link,$this->usuario))->detalle((int)$r['id']);
            elseif($permisos['consulta']||$permisos['modifica'])$dto=(new _prefactura_validacion($this->link,$this->usuario))->resumen((int)$p['registro']['id'])['solicitud'];
            else$dto=['solicitud'=>['id'=>(int)$r['id'],'estado'=>$r['estado'],'tipo_documento'=>$r['tipo_documento'],'factura_id'=>$r['factura_id']===null?null:(int)$r['factura_id']],'etapas'=>[]];
        }
        $adenda=$this->adenda($c);$acceso=$this->acceso();$permisos=$acceso->permisos();$fp=$acceso->permisos_factura();
        $fiscal=$this->estado_fiscal($fid);
        $editable=$fiscal['borrador'];$origenCompatible=_factura_revision_reglas::comparable($p['captura'],true)===_factura_revision_reglas::comparable($doc);
        $puedeEnviar=$editable&&$permisos['enviar_validacion']&&$fp['modifica'];
        $aprobacionVigente=$modoPropuesta&&$this->aprobacion_vigente($p,$c['factura']);
        $puedeProponer=$puedeEnviar&&$aprobacionVigente&&($r['estado']??null)!=='en_revision';
        $puedeReenviar=$politica['permitir_reenvio_original']&&$puedeProponer
            &&self::es_propuesta_devuelta($r,$propuesta,$p['registro'],(int)$doc['id'],$hash);
        $propuestaPendiente=self::propuesta_impide_edicion($r,$snapshot??[]);
        $puedeRevisar=$puedeEnviar&&!$aprobacionVigente&&!$propuestaPendiente;
        $validacion=new _prefactura_validacion($this->link,$this->usuario);
        $identidad=$c['factura']['identidad'];
        $etapasCarga=$puedeRevisar || $puedeProponer ? $validacion->etapas_carga_documento($doc,$identidad,'factura') : [];
        return['habilitado'=>true,'factura_id'=>$fid,'prefactura'=>['id'=>(int)$p['registro']['id'],'codigo'=>$p['registro']['codigo'],'revision'=>(int)$p['registro']['revision']],
            'control_revision'=>['exigir_prefactura'=>(bool)$politicaGeneral['exigir_prefactura'],'permitir_excepciones'=>(bool)$politicaGeneral['permitir_excepciones'],'modo_proceso'=>$modoProceso,'proteccion_cambios'=>$proteccionCambios],
            'politica'=>$politica,'estado'=>$requiere?'requiere_revision':($r['estado']??'sin_revision'),'cambio_cobro'=>(bool)$cambio,'verificacion_origen_pendiente'=>(bool)$verificacionOrigen,'huella_cobro'=>$hash,'solicitud'=>$dto,
            'puede_enviar'=>$puedeRevisar,'etapas_carga'=>$etapasCarga,
            'previsualizar_adjuntos'=>$puedeProponer && $validacion->previsualizar_adjuntos_factura((int)$identidad['emisor']['id']),
            'puede_proponer'=>$puedeProponer,'propuesta'=>$propuesta,
            'pos_timbrado'=>$fiscal['pos_timbrado'],'cancelada'=>$fiscal['cancelada'],
            'puede_cancelar'=>$fiscal['admite_cancelacion']&&$acceso->puede_cancelar_factura(),
            'sin_revisor'=>$dto['sin_revisor']??($r&&(new _prefactura_validacion($this->link,$this->usuario))->sin_revisor($r)),
            'puede_reenviar_original'=>$puedeReenviar,'solicitud_devuelta_id'=>$puedeReenviar?(int)$r['id']:null,
            'edicion_partidas_bloqueada'=>($modoPropuesta&&$aprobada)||$propuestaPendiente,
            'partidas_propuesta'=>$puedeProponer?array_values(_factura_propuesta::filas($doc)):[],'puede_adenda'=>$editable&&!$origenCompatible&&$permisos['procesos_validacion']&&$politica['politica_origen']==='adenda','puede_ver_expediente'=>$puede,
            'cambios'=>$base&&($propuesta===null||$r['estado']==='aprobada')?($r['tipo_documento']==='factura'?_factura_revision_reglas::diferencias($base,$doc):($cambio?[['campo'=>'origen','titulo'=>'Datos distintos de la prefactura original','anterior'=>null,'actual'=>null]]:[])):[],
            'adenda'=>$adenda?array_intersect_key($adenda,array_flip(['id','motivo','usuario_id','fecha','huella_cobro'])):null,
            'adenda_revisada'=>$adenda&&($snapshot['revision_factura']['adenda_id']??null)===(int)$adenda['id'],
            'adenda_vigente'=>$adenda&&hash_equals($adenda['huella_cobro'],$hash)&&hash_equals($adenda['huella_prefactura'],$p['registro']['huella'])&&(int)$adenda['revision_prefactura']===(int)$p['registro']['revision'],
            'origen_compatible'=>$origenCompatible,'historial'=>$dto['historial']??[]];
    }
    public function enviar(int $fid,int $revisionPF,string $motivo='',array $evidencias=[],string $storageRoot=''):array
    {
        $prefacturaId=$this->prefactura_editable($fid);
        return (new _prefactura_validacion($this->link,$this->usuario))->enviar(
            $prefacturaId,$revisionPF,$motivo,evidencias:$evidencias,storageRoot:$storageRoot
        );
    }
    public function proponer(int $fid,int $revisionPF,string $motivo,string $huellaCobro,array $partidas,array $evidencias=[],string $storageRoot=''):array
    {
        return $this->enviar_ajuste($fid,$revisionPF,$motivo,['huella_cobro'=>$huellaCobro,'partidas'=>$partidas],$evidencias,$storageRoot);
    }

    public function reenviar_original(int $fid,int $revisionPF,int $solicitudDevueltaId,string $motivo,string $huellaCobro,array $evidencias=[],string $storageRoot=''):array
    {
        return $this->enviar_ajuste($fid,$revisionPF,$motivo,['huella_cobro'=>$huellaCobro,'reenvio_de'=>$solicitudDevueltaId],$evidencias,$storageRoot);
    }

    public function etapas_carga_propuesta(int $fid,int $revisionPF,string $motivo,string $huellaCobro,array $partidas):array
    {
        $prefacturaId=$this->prefactura_editable($fid);
        return (new _prefactura_validacion($this->link,$this->usuario))->etapas_carga_propuesta($prefacturaId,$revisionPF,$motivo,
            ['factura_id'=>$fid,'huella_cobro'=>$huellaCobro,'partidas'=>$partidas]);
    }

    private function prefactura_editable(int $fid):int
    {
        $this->acceso()->exigir_factura('modifica');
        $v=$this->sql('SELECT prefactura_id FROM fc_prefactura_factura WHERE factura_id=?',[$fid])->fetchColumn();
        $this->exigir((bool)$v,'La factura no tiene prefactura vinculada.');
        return (int)$v;
    }
    private function enviar_ajuste(int $fid,int $revisionPF,string $motivo,array $datos,array $evidencias,string $storageRoot):array
    {
        $prefacturaId=$this->prefactura_editable($fid);
        return (new _prefactura_validacion($this->link,$this->usuario))->enviar(
            $prefacturaId,$revisionPF,$motivo,['factura_id'=>$fid]+$datos,$evidencias,$storageRoot
        );
    }

    private function aprobacion_vigente(array $p, array $fc): bool
    {
        $r=$this->sql("SELECT * FROM fc_prefactura_validacion_solicitud WHERE prefactura_id=? AND "._factura_correccion::ES_OPERATIVA." AND estado='aprobada' ORDER BY id DESC LIMIT 1".($this->link->inTransaction()?' FOR UPDATE':''),
            [$p['registro']['id']])->fetch(PDO::FETCH_ASSOC);
        if (!$r || (int)$r['factura_id']!==(int)$fc['documento']['id'] || !hash_equals($r['huella_prefactura'],$p['registro']['huella'])) {
            return false;
        }
        $revision=$r['tipo_documento']==='prefactura'?(int)$p['vinculo']['revision_prefactura']:(int)$p['registro']['revision'];
        if ((int)$r['revision_prefactura']!==$revision) {
            return false;
        }
        if ($r['tipo_documento']==='prefactura') {
            return is_string($r['huella_factura'])&&hash_equals($r['huella_factura'],$fc['huella']);
        }
        $s=json_decode($r['snapshot'],true,64,JSON_THROW_ON_ERROR);
        return hash_equals(_factura_revision_reglas::huella($s['documento']),_factura_revision_reglas::huella($fc['documento']));
    }

    private static function es_propuesta_devuelta(?array $solicitud,?array $propuesta,array $prefactura,int $facturaId,string $huella): bool
    {
        return ($solicitud['estado']??null)==='devuelta'
            && $solicitud['tipo_documento']==='factura'
            && (int)$solicitud['factura_id']===$facturaId
            && (int)$solicitud['revision_prefactura']===(int)$prefactura['revision']
            && hash_equals($solicitud['huella_prefactura'],$prefactura['huella'])
            && isset($propuesta['huella_anterior']) && hash_equals($propuesta['huella_anterior'],$huella);
    }

    public function preparar_propuesta(array $p, array $fc, array $datos, string $motivo, ?array $anterior=null): array
    {
        $this->exigir($this->link->inTransaction(),'La propuesta necesita la transacción del documento.');
        $this->acceso()->exigir_factura('modifica');
        $politica=$this->configuracion(true);
        $this->exigir($politica['politica_origen']==='propuesta','La política actual no admite propuestas.');
        $this->mutable($fc);
        $facturaId=(int)$fc['documento']['id'];
        $huella=_factura_revision_reglas::huella($fc['documento']);
        (new _timbrado_guardia($this->link))->exigir_ajuste_disponible($facturaId);
        $this->exigir($facturaId===$datos['factura_id'] && hash_equals($huella,$datos['huella_cobro']),
            'La factura cambió. Actualiza antes de preparar el ajuste.');
        $this->exigir($this->aprobacion_vigente($p,$fc),'La factura necesita una aprobación vigente para preparar un ajuste.');
        $motivo=_factura_revision_reglas::motivo($motivo);
        if (isset($datos['reenvio_de'])) {
            $this->exigir($politica['permitir_reenvio_original'],'La política actual no permite reenviar los valores aprobados.');
            $snapshot=$anterior?json_decode($anterior['snapshot'],true,64,JSON_THROW_ON_ERROR):[];
            $this->exigir((int)($anterior['id']??0)===$datos['reenvio_de']
                && self::es_propuesta_devuelta($anterior,$snapshot['propuesta']??null,$p['registro'],$facturaId,$huella),
                'El reenvío requiere la última propuesta devuelta y sus valores originales vigentes.');
            return _factura_propuesta::reenviar_original($fc,$datos['reenvio_de'],$motivo);
        }
        return (new _factura_propuesta($this->link))->proyectar($fc,$datos['partidas'],$motivo);
    }

    public function aplicar_propuesta(array $r, array $snapshot): void
    {
        $this->exigir_captura_vigente($r);
        $documento=new _prefactura_validacion_documento($this->link);
        $actual=$documento->factura((int)$r['factura_id']);
        $this->mutable($actual);
        (new _timbrado_guardia($this->link))->exigir_ajuste_disponible((int)$r['factura_id']);
        if (isset($snapshot['propuesta']['reenvio_de'])) {
            $this->exigir(hash_equals(_factura_revision_reglas::huella($snapshot['documento']),_factura_revision_reglas::huella($actual['documento'])),
                'Los valores de la factura ya no coinciden con los que se reenviaron.');
            return;
        }
        (new _factura_propuesta($this->link))->aplicar($r,$snapshot);
    }

    public function protege_edicion(int $fid): bool
    {
        if (!self::disponible($this->link)) {
            return false;
        }
        // Serializa las ediciones normales con el cambio de política y la validación.
        $lock=$this->link->inTransaction()?' FOR UPDATE':'';
        $modo=$this->configuracion($lock!=='')['politica_origen'];
        $pf=$this->sql('SELECT prefactura_id FROM fc_prefactura_factura WHERE factura_id=?'.$lock,[$fid])->fetchColumn();
        if (!$pf) {
            return false;
        }
        $r=$this->sql('SELECT estado,snapshot FROM fc_prefactura_validacion_solicitud WHERE prefactura_id=? AND '._factura_correccion::ES_OPERATIVA.' ORDER BY id DESC LIMIT 1'.$lock,[$pf])->fetch(PDO::FETCH_ASSOC);
        $snapshot=$r?json_decode($r['snapshot'],true,64,JSON_THROW_ON_ERROR):[];
        return self::propuesta_impide_edicion($r?:null,$snapshot)||($modo==='propuesta'&&$this->aprobacion_previa((int)$pf));
    }

    private static function propuesta_impide_edicion(?array $r, array $snapshot): bool
    {
        return isset($snapshot['propuesta']) && ($r['estado']??null)==='en_revision';
    }

    /** Se invoca dentro de la transacción canónica, antes de sustituir una solicitud anterior. */
    public function preparar_envio(array $p,array $fc,string $motivo,bool $esPropuesta=false):array
    {
        $this->exigir($this->link->inTransaction(),'La captura de revisión necesita la transacción del documento.');$politica=$this->configuracion(true);$this->mutable($fc);$doc=$fc['documento'];$hash=_factura_revision_reglas::huella($doc);
        $igual=_factura_revision_reglas::comparable($p['captura'],true)===_factura_revision_reglas::comparable($doc);$adenda=null;
        if($politica['politica_origen']==='coincidir')$this->exigir($igual,'La política exige corregir la factura para que coincida con su prefactura original. No se modificó el origen.');
        if($politica['politica_origen']==='adenda'&&!$igual){$adenda=$this->adenda(['prefactura'=>$p,'factura'=>$fc]);$this->exigir($adenda&&hash_equals($adenda['huella_cobro'],$hash)&&hash_equals($adenda['huella_prefactura'],$p['registro']['huella'])&&(int)$adenda['revision_prefactura']===(int)$p['registro']['revision'],'Un administrador debe registrar la adenda de estos cambios antes de enviarlos a revisión.');}
        $prev=$this->sql('SELECT * FROM fc_prefactura_validacion_solicitud WHERE prefactura_id=? AND '._factura_correccion::ES_OPERATIVA.' ORDER BY id DESC LIMIT 1 FOR UPDATE',[$p['registro']['id']])->fetch(PDO::FETCH_ASSOC);
        $snapshotAnterior=$prev?json_decode($prev['snapshot'],true,64,JSON_THROW_ON_ERROR):[];
        $anterior=$snapshotAnterior['documento']??null;
        $aprobada=$this->aprobacion_previa((int)$p['registro']['id']);
        if (!$esPropuesta) {
            $this->exigir(!($politica['politica_origen']==='propuesta'&&$this->aprobacion_vigente($p,$fc))
                &&!self::propuesta_impide_edicion($prev?:null,$snapshotAnterior),
                'Envía un ajuste mediante una propuesta desde la factura.');
        }
        $cambio=$anterior&&($prev['tipo_documento']==='factura'?!hash_equals(_factura_revision_reglas::huella($anterior),$hash):((int)$prev['factura_id']!==(int)$doc['id']||!is_string($prev['huella_factura'])||!hash_equals($prev['huella_factura'],$fc['huella'])));
        if(($cambio&&$aprobada)||$esPropuesta)$motivo=_factura_revision_reglas::motivo($motivo);
        elseif($motivo!=='')$motivo=_prefactura_validacion_reglas::texto($motivo,500,true);
        return['factura_id'=>(int)$doc['id'],'huella_cobro'=>$hash,'politica_origen'=>$politica['politica_origen'],'adenda_id'=>$adenda?(int)$adenda['id']:null,'motivo'=>$motivo,'requiere_revision'=>$aprobada,
            'cambios'=>$anterior&&$prev['tipo_documento']==='factura'?_factura_revision_reglas::diferencias($anterior,$doc):[]];
    }
    public function autorizar_adenda(int $fid,int $revisionPF,string $motivo):array
    {
        $motivo=_factura_revision_reglas::motivo($motivo);
        $this->tx(function()use($fid,$revisionPF,$motivo){$this->acceso()->exigir('procesos_validacion');$pol=$this->configuracion(true);$this->exigir($pol['politica_origen']==='adenda','La política actual no permite adendas.');$c=$this->contexto($fid,true);$p=$c['prefactura'];$this->mutable($c['factura']);$this->exigir((int)$p['registro']['revision']===$revisionPF,'La prefactura cambió. Actualiza la pantalla.');
            $doc=$c['factura']['documento'];$hash=_factura_revision_reglas::huella($doc);$this->exigir(_factura_revision_reglas::comparable($p['captura'],true)!==_factura_revision_reglas::comparable($doc),'La factura ya coincide con su origen; no necesita una adenda.');
            $anterior=$this->adenda($c);$this->exigir(!$anterior||!hash_equals($anterior['huella_cobro'],$hash)||!hash_equals($anterior['huella_prefactura'],$p['registro']['huella']),'Ya existe una adenda de esta captura. Envía la factura a revisión.');
            $snap=['prefactura_original'=>$p['captura'],'factura'=>$doc,'cambios'=>_factura_revision_reglas::diferencias($p['captura'],$doc)];
            $this->sql('INSERT INTO fc_factura_revision_adenda(prefactura_id,factura_id,revision_prefactura,huella_prefactura,huella_cobro,snapshot,motivo,usuario_id) VALUES(?,?,?,?,?,?,?,?)',[$p['registro']['id'],$fid,$revisionPF,$p['registro']['huella'],$hash,json_encode($snap,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$motivo,$this->usuario]);
            $this->evento($c['solicitud']?(int)$c['solicitud']['id']:null,'factura_adenda_registrada',['factura_id'=>$fid,'prefactura_id'=>(int)$p['registro']['id'],'adenda_id'=>(int)$this->link->lastInsertId(),'huella_cobro'=>$hash,'motivo'=>$motivo,'aprobacion_automatica'=>false]);});
        return$this->resumen($fid);
    }
    public function expediente(int $fid):array
    {
        $c=$this->contexto($fid);$this->exigir($this->puede_expediente($c['solicitud']),'No tienes acceso al expediente de esta factura.',403);$pfId=(int)$c['prefactura']['registro']['id'];$sid=$c['solicitud']?(int)$c['solicitud']['id']:null;
        $rows=$this->sql("SELECT e.*,s.tipo_documento,s.factura_id FROM fc_prefactura_validacion_evidencia e JOIN fc_prefactura_validacion_solicitud s ON s.id=e.solicitud_id WHERE s.prefactura_id=? AND (s.factura_id IS NULL OR s.factura_id=?) AND "._factura_correccion::ES_OPERATIVA." AND e.status='activo' ORDER BY s.id DESC,e.etapa,e.id",[$pfId,$fid])->fetchAll(PDO::FETCH_ASSOC);
        $archivos=[];foreach($rows as$r)$archivos[]=['solicitud_id'=>(int)$r['solicitud_id'],'id'=>(int)$r['id'],'etapa'=>$r['etapa'],'nombre'=>$r['nombre_original'],'mime'=>$r['mime'],'tamano'=>(int)$r['tamano'],'fecha_alta'=>$r['fecha_alta'],'origen'=>$r['tipo_documento'],'heredada'=>(int)$r['solicitud_id']!==$sid];
        $hist=$this->sql('SELECT e.tipo,e.usuario_id,u.descripcion AS usuario_nombre,e.datos,e.fecha FROM fc_prefactura_validacion_evento e JOIN fc_prefactura_validacion_solicitud s ON s.id=e.solicitud_id LEFT JOIN adm_usuario u ON u.id=e.usuario_id WHERE s.prefactura_id=? AND (s.factura_id IS NULL OR s.factura_id=?) AND '._factura_correccion::ES_OPERATIVA.' AND e.tipo<>? ORDER BY e.id',[$pfId,$fid,_prefactura_validacion::EVENTO_AVISO])->fetchAll(PDO::FETCH_ASSOC);
        foreach($hist as&$r)$r['datos']=json_decode($r['datos'],true,64,JSON_THROW_ON_ERROR);unset($r);
        return['factura_id'=>$fid,'prefactura'=>['id'=>$pfId,'codigo'=>$c['prefactura']['registro']['codigo']],'solicitud_id'=>$sid,'archivos'=>$archivos,'historial'=>$hist];
    }
    public function descargar(int $fid,int $sid,int $eid,string $storage):array
    {
        return$this->tx(function()use($fid,$sid,$eid,$storage){$this->configuracion(true);$c=$this->contexto($fid,true);$this->exigir($this->puede_expediente($c['solicitud']),'No tienes acceso al expediente de esta factura.',403);
            $r=$this->sql('SELECT prefactura_id,factura_id FROM fc_prefactura_validacion_solicitud WHERE id=? AND '._factura_correccion::ES_OPERATIVA.' FOR UPDATE',[$sid])->fetch(PDO::FETCH_ASSOC);
            $this->exigir($r&&(int)$r['prefactura_id']===(int)$c['prefactura']['registro']['id']&&($r['factura_id']===null||(int)$r['factura_id']===$fid),'La evidencia no pertenece a esta factura.',404);
            $a=(new _prefactura_evidencia($this->link))->obtener($sid,$eid);$almacen=new _prefactura_evidencia_archivo($storage);$ruta=$almacen->ruta($a['clave']);$this->exigir(filesize($ruta)===(int)$a['tamano']&&hash_equals($a['sha256'],(string)hash_file('sha256',$ruta)),'No se confirmó la integridad de la evidencia.');
            $this->evento($sid,'factura_evidencia_consultada',['factura_id'=>$fid,'evidencia_id'=>$eid,'sha256'=>$a['sha256']]);return['ruta'=>$ruta,'nombre'=>$a['nombre_original'],'mime'=>$a['mime'],'tamano'=>(int)$a['tamano'],'sha256'=>$a['sha256']];});
    }
    /** Usado antes de una decisión o de modificar adjuntos: nunca aprobar una captura obsoleta. */
    public function exigir_captura_vigente(array $r):void
    {
        if(!in_array($r['tipo_documento'], ['factura',_factura_correccion::TIPO], true)||!$r['factura_id'])return;
        $s=json_decode($r['snapshot'],true,64,JSON_THROW_ON_ERROR);$actual=(new _prefactura_validacion_documento($this->link))->factura((int)$r['factura_id']);
        $huella=isset($s['propuesta'])&&$r['estado']!=='aprobada'
            ?$s['propuesta']['huella_anterior']:_factura_revision_reglas::huella($s['documento']);
        _bloqueo_revision_emision::exigir(hash_equals($huella,_factura_revision_reglas::huella($actual['documento'])),'La factura cambió después de enviar esta captura. Solicita una nueva revisión antes de decidir.');
    }
    /** Extiende, nunca reduce, la política histórica. El llamador conserva los locks hasta preparar XML. */
    public function exigir_emision(array $p,?array $r,array $fc,array $politicaAnterior):bool
    {
        $s=$r?json_decode($r['snapshot'],true,64,JSON_THROW_ON_ERROR):[];
        $politica=$this->configuracion(true);$adendaNecesaria=false;$igual=_factura_revision_reglas::comparable($p['captura'],true)===_factura_revision_reglas::comparable($fc['documento']);
        if($politica['politica_origen']==='coincidir')_bloqueo_revision_emision::exigir($igual,'La política exige que la factura coincida con su prefactura original antes de timbrar.');
        if($politica['politica_origen']==='adenda'&&!$igual){
            $adendaNecesaria=true;$adenda=$this->adenda(['prefactura'=>$p,'factura'=>$fc]);
            _bloqueo_revision_emision::exigir($adenda&&hash_equals($adenda['huella_cobro'],_factura_revision_reglas::huella($fc['documento']))&&hash_equals($adenda['huella_prefactura'],$p['registro']['huella'])&&(int)$adenda['revision_prefactura']===(int)$p['registro']['revision']&&($s['revision_factura']['adenda_id']??null)===(int)$adenda['id'],'Falta una revisión posterior a la adenda vigente antes de timbrar.');
        }
        if (isset($s['propuesta'])) {
            _bloqueo_revision_emision::exigir($r['estado']==='aprobada','La propuesta de ajuste requiere aprobación antes de timbrar.');
        }
        $proteger=$adendaNecesaria||isset($s['propuesta'])
            ||(($politica['revisar_cambios']||$politica['politica_origen']==='propuesta')&&$this->aprobacion_previa((int)$p['registro']['id']));
        if(!$proteger)return false;
        _bloqueo_revision_emision::exigir($r!==null&&($r['estado']==='aprobada'||($r['estado']==='exceptuada'&&$politicaAnterior['permitir_excepciones'])),'La factura requiere una nueva revisión aprobada antes de timbrar.');
        _bloqueo_revision_emision::exigir(hash_equals($r['huella_prefactura'],$p['registro']['huella']),'La prefactura de origen cambió después de aprobar. Revisa nuevamente.');
        $revision=(int)$p['registro']['revision'];if($p['vinculo']&&$r['tipo_documento']==='prefactura')$revision=(int)$p['vinculo']['revision_prefactura'];
        _bloqueo_revision_emision::exigir($revision===(int)$r['revision_prefactura'],'La revisión no corresponde a la prefactura vigente.');
        if($r['tipo_documento']==='factura')$this->exigir_captura_vigente($r);
        else _bloqueo_revision_emision::exigir((int)$r['factura_id']===(int)$fc['documento']['id']&&is_string($r['huella_factura'])&&hash_equals($r['huella_factura'],$fc['huella']),'Esta revisión histórica necesita verificarse de nuevo para confirmar la factura actual. Envía una revisión de la factura.');
        return true;
    }
}
