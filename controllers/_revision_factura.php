<?php
declare(strict_types=1);
namespace gamboamartin\facturacion\controllers;

use gamboamartin\facturacion\models\_factura_revision;
use gamboamartin\facturacion\models\_prefactura_acceso;
use Throwable;

/** Presentación opcional: la autorización y el bloqueo fiscal pertenecen al servicio. */
trait _revision_factura
{
    public array $revision_factura_config = ['habilitado'=>false];

    public function configuracion_revision_factura(): array
    {
        $this->preparar_revision_factura();
        return $this->revision_factura_config;
    }

    private function preparar_revision_factura(): void
    {
        try {
            $servicio = new _factura_revision($this->link, _prefactura_acceso::usuario_sesion());
            if (!_factura_revision::disponible($this->link)) { return; }
            $r = $servicio->resumen((int)$this->registro_id);
            if (empty($r['habilitado']) || empty($r['prefactura']['id'])) { return; }
            $pf = (int)$r['prefactura']['id'];
            $permisos = (new _prefactura_acceso($this->link, _prefactura_acceso::usuario_sesion()))->permisos();
            if (!is_string($_SESSION['fc_prefactura_csrf'] ?? null)
                || !preg_match('/^[a-f0-9]{64}$/D', $_SESSION['fc_prefactura_csrf'])) {
                $_SESSION['fc_prefactura_csrf'] = bin2hex(random_bytes(32));
            }
            $detalle = $r['solicitud'] ?? [];
            $solicitud = $detalle['solicitud'] ?? [];
            $sid = (int)($solicitud['id'] ?? 0);
            $url = fn(string $accion, ?int $id=null, array $extra=[]): string =>
                _revision_factura_presentacion::url($accion,$id,(string)$this->session_id,$extra);
            $puedeVer = (bool)($r['puede_ver_expediente'] ?? false);
            $expediente = $puedeVer ? $servicio->expediente((int)$this->registro_id) : ['archivos'=>[]];
            if (($r['cambio_cobro'] ?? false) && $r['estado']==='en_revision') {
                $r['estado']='requiere_revision';
            }
            $puedeSolicitar=(bool)($r['puede_enviar'] ?? false)
                && (!in_array($r['estado'],['aprobada','en_revision','exceptuada'],true) || ($r['cambio_cobro'] ?? false));
            $mensajes = [
                'sin_revision'=>'Envía esta factura a revisión para que los responsables comprueben sus datos y evidencias.',
                'en_revision'=>'La factura está en revisión. Los responsables revisan la versión registrada.',
                'aprobada'=>'La revisión corresponde a esta versión de la factura.',
                'devuelta'=>'Se solicitaron correcciones. Revisa el historial antes de reenviar.',
                'requiere_revision'=>'Cambió un dato que afecta al cobro. Solicita una nueva revisión antes de timbrar.'
            ];
            $this->revision_factura_config = [
                'habilitado'=>true,'factura_id'=>(int)$this->registro_id,'prefactura_id'=>$pf,
                'revision_prefactura'=>(int)$r['prefactura']['revision'],
                'revision_configuracion'=>(int)($r['politica']['revision'] ?? 0),
                'estado'=>$r['estado'],'mensaje'=>($r['verificacion_origen_pendiente'] ?? false)
                    ?'Esta revisión histórica necesita verificarse de nuevo para confirmar la factura actual.'
                    :($mensajes[$r['estado']] ?? 'Consulta el estado de la revisión.'),
                'politica_origen'=>$r['politica']['politica_origen'] ?? 'conservar',
                'solicitud'=>$solicitud,'cambios'=>$r['cambios'] ?? [],'adenda'=>$r['adenda'] ?? null,
                'evidencias'=>_revision_factura_presentacion::archivos($expediente['archivos'] ?? [],(int)$this->registro_id,(string)$this->session_id),
                'csrf'=>$_SESSION['fc_prefactura_csrf'],'puede_solicitar'=>$puedeSolicitar,'puede_ver_evidencias'=>$puedeVer,
                'puede_adenda'=>(bool)($r['puede_adenda'] ?? false),'puede_configurar'=>$permisos['procesos_validacion'],
                'enlaces'=>[
                    'revisar'=>$sid&&$puedeVer&&$permisos['consulta_validacion']?$url('consulta_validacion',$sid):'',
                    'solicitar'=>$url('enviar_validacion',$pf),
                    'expediente'=>$sid&&$puedeVer&&$permisos['consulta_validacion']?$url('consulta_validacion',$sid):'',
                    'configurar'=>$permisos['procesos_validacion']?$url('procesos_validacion').'#pv-config-politica':''
                ]
            ];
        } catch (Throwable $error) {
            if (in_array((int)$error->getCode(),[403,404],true)) { return; }
            // Un fallo de la tarjeta jamás concede aprobación ni evita la guardia antes del PAC.
            error_log('No se pudo preparar la revisión documental de la factura.');
            $this->revision_factura_config = ['habilitado'=>true,'estado'=>'no_disponible',
                'mensaje'=>'No se pudo consultar la revisión. Recarga antes de continuar.','evidencias'=>[],
                'puede_solicitar'=>false,'puede_configurar'=>false,'enlaces'=>[]];
        }
    }
}

/** Rutas de adjuntos autorizados: nunca contiene ubicaciones físicas o URL externas. */
final class _revision_factura_presentacion
{
    public static function url(string $accion, ?int $id, string $sesion, array $extra=[]): string
    {
        if (!in_array($accion,_prefactura_acceso::ACCIONES,true) || ($id!==null&&$id<1)) {
            throw new \InvalidArgumentException('La dirección de revisión no es válida.');
        }
        $q=['seccion'=>'fc_prefactura','accion'=>$accion];
        if ($sesion!=='') { $q['session_id']=$sesion; }
        if ($id!==null) { $q['registro_id']=$id; }
        foreach (['factura_id','evidencia_id','vista_previa'] as $key) {
            if (isset($extra[$key]) && is_int($extra[$key]) && $extra[$key]>0) { $q[$key]=$extra[$key]; }
        }
        return 'index.php?'.http_build_query($q,'','&',PHP_QUERY_RFC3986);
    }

    public static function archivos(array $filas, int $facturaId, string $sesion): array
    {
        $out=[];
        foreach ($filas as $f) {
            $sid=(int)($f['solicitud_id'] ?? 0); $id=(int)($f['id'] ?? 0);
            if ($sid<1 || $id<1 || $facturaId<1) { continue; }
            $extra=['factura_id'=>$facturaId,'evidencia_id'=>$id];
            $mime=(string)($f['mime'] ?? 'application/octet-stream');
            $out[]=array_merge($f,[
                'url_descarga'=>self::url('consulta_validacion',$sid,$sesion,$extra),
                'url_vista'=>in_array($mime,['application/pdf','image/jpeg','image/png','image/webp'],true)
                    ?self::url('consulta_validacion',$sid,$sesion,$extra+['vista_previa'=>1]):''
            ]);
        }
        return $out;
    }
}
