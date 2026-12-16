<?php
declare(strict_types=1);
namespace gamboamartin\facturacion\controllers;

use gamboamartin\facturacion\models\_factura_revision;
use gamboamartin\facturacion\models\_prefactura_acceso;
use gamboamartin\facturacion\models\_prefactura_evidencia_http;
use gamboamartin\facturacion\models\_prefactura_validacion;
use PDO;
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
            $permisos = (new _prefactura_acceso($this->link, _prefactura_acceso::usuario_sesion()))->permisos();
            if (!is_string($_SESSION['fc_prefactura_csrf'] ?? null)
                || !preg_match('/^[a-f0-9]{64}$/D', $_SESSION['fc_prefactura_csrf'])) {
                $_SESSION['fc_prefactura_csrf'] = bin2hex(random_bytes(32));
            }
            $puedeVer = (bool)($r['puede_ver_expediente'] ?? false);
            $expediente = $puedeVer ? $servicio->expediente((int)$this->registro_id) : ['archivos'=>[]];
            $this->revision_factura_config = _revision_factura_presentacion::panel(
                $r, $permisos, (string)$this->session_id, $_SESSION['fc_prefactura_csrf'], $expediente['archivos'] ?? []);
            if ($permisos['enviar_validacion'] || $permisos['mis_validaciones']) {
                $this->revision_factura_config['avisos'] = _revision_factura_presentacion::avisos_usuario(
                    $this->link, (string)$this->session_id, (int)$this->registro_id);
            }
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
    public static function carga_adjuntos(array $etapas): array
    {
        if ($etapas === []) {
            return [];
        }
        $archivos = filter_var(ini_get('file_uploads'), FILTER_VALIDATE_BOOLEAN) ? (int)ini_get('max_file_uploads') : 0;
        $limites = _prefactura_evidencia_http::limites_carga(ini_parse_quantity((string)ini_get('upload_max_filesize')),
            ini_parse_quantity((string)ini_get('post_max_size')), $archivos);
        try {
            $config = new \config\generales();
            $ruta = _prefactura_evidencia_http::directorio((string)$config->path_base, $config->path_evidencias_prefactura ?? null);
            $disponible = is_writable($ruta);
        } catch (\RuntimeException) {
            $disponible = false;
        }
        return $limites + ['almacen_disponible'=>$disponible];
    }

    /** DTO común; sólo presenta datos consultados, nunca ejecuta guardas de emisión. */
    public static function panel(array $r, array $permisos, string $sesion, string $csrf, array $archivos=[]): array
    {
        $pf = (int)$r['prefactura']['id'];
        $detalle = $r['solicitud'] ?? [];
        $solicitud = $detalle['solicitud'] ?? [];
        $sid = (int)($solicitud['id'] ?? 0);
        $sinRevisor = (bool)($r['sin_revisor'] ?? $detalle['sin_revisor'] ?? false);
        $url = fn(string $accion, ?int $id=null, array $extra=[]): string =>
            _revision_factura_presentacion::url($accion,$id,$sesion,$extra);
        $puedeVer = (bool)($r['puede_ver_expediente'] ?? false);
        $posTimbrado=(bool)($r['pos_timbrado'] ?? false);
        $cancelada=(bool)($r['cancelada'] ?? false);
        $orientacion=self::orientacion($r + ['puede_configurar'=>(bool)($permisos['procesos_validacion'] ?? false)]);
        $puedeSolicitar=!$posTimbrado && (bool)($r['puede_enviar'] ?? false)
            && (!in_array($r['estado'],['aprobada','en_revision','exceptuada'],true) || ($r['cambio_cobro'] ?? false));
        $mensajes = [
            'sin_revision'=>'Todavía no hay una solicitud de revisión para esta factura. Consulta la configuración y el siguiente paso.',
            'en_revision'=>!empty($r['cambio_cobro'])
                ? 'La factura tiene cambios posteriores a la copia enviada. Esa copia no autoriza los datos nuevos.'
                : 'La factura está en revisión. Los responsables revisan la versión registrada.',
            'aprobada'=>!empty($r['cambio_cobro'])
                ? 'La aprobación corresponde a una copia anterior. Consulta los cambios y los requisitos de emisión.'
                : 'Hay una aprobación registrada para la copia consultada.',
            'exceptuada'=>!empty($r['cambio_cobro'])
                ? 'La autorización por excepción corresponde a una copia anterior. Consulta su motivo y los requisitos de emisión.'
                : 'Hay una autorización por excepción registrada. Consulta su motivo y los requisitos de emisión.',
            'devuelta'=>'Se solicitaron correcciones. Revisa el historial antes de reenviar.',
            'requiere_revision'=>'La copia revisada no corresponde a los datos de cobro actuales. Consulta el siguiente paso.'
        ];
        $mensaje=match (true) {
            $posTimbrado=>$orientacion['mensaje'],
            !empty($r['verificacion_origen_pendiente'])=>'Esta revisión histórica necesita verificarse de nuevo para confirmar la factura actual.',
            $sinRevisor=>'La propuesta espera un revisor habilitado. El timbrado sigue bloqueado.',
            default=>$mensajes[$r['estado']] ?? 'Consulta el estado de la revisión.',
        };
        $etapasCarga = $posTimbrado ? [] : ($r['etapas_carga'] ?? []);
        return [
            'orientacion'=>$orientacion,'habilitado'=>true,'pos_timbrado'=>$posTimbrado,'cancelada'=>$cancelada,'factura_id'=>(int)$r['factura_id'],'prefactura_id'=>$pf,
            'revision_prefactura'=>(int)$r['prefactura']['revision'],
            'revision_configuracion'=>(int)($r['politica']['revision'] ?? 0),
            'estado'=>$r['estado'],'mensaje'=>$mensaje,
            'politica_origen'=>$r['politica']['politica_origen'] ?? 'conservar',
            'solicitud'=>$solicitud,'cambios'=>$r['cambios'] ?? [],'adenda'=>$r['adenda'] ?? null,
            'sin_revisor'=>$sinRevisor,
            'puede_proponer'=>(bool)($r['puede_proponer'] ?? false),
            'puede_reenviar_original'=>(bool)($r['puede_reenviar_original'] ?? false),
            'solicitud_devuelta_id'=>$r['solicitud_devuelta_id'] ?? null,
            'partidas_propuesta'=>$r['partidas_propuesta'] ?? [],'propuesta'=>$r['propuesta'] ?? null,
            'huella_cobro'=>$r['huella_cobro'] ?? '',
            'etapas_carga'=>$etapasCarga,'evidencia_carga'=>self::carga_adjuntos($etapasCarga),
            'previsualizar_adjuntos'=>!$posTimbrado && !empty($r['previsualizar_adjuntos']),
            'edicion_partidas_bloqueada'=>(bool)($r['edicion_partidas_bloqueada'] ?? false),
            'evidencias'=>_revision_factura_presentacion::archivos($archivos,(int)$r['factura_id'],$sesion),
            'csrf'=>$csrf,'puede_solicitar'=>$puedeSolicitar,'puede_ver_evidencias'=>$puedeVer,
            'puede_adenda'=>(bool)($r['puede_adenda'] ?? false),'puede_configurar'=>$permisos['procesos_validacion'],
            'enlaces'=>[
                'revisar'=>$sid&&$puedeVer&&$permisos['consulta_validacion']?$url('consulta_validacion',$sid):'',
                'solicitar'=>$posTimbrado?'':$url('enviar_validacion',$pf),
                'correccion'=>$posTimbrado&&!$cancelada&&!empty($r['puede_cancelar'])
                    ?self::url_cancelacion((int)$r['factura_id'],$sesion):'',
                'expediente'=>$sid&&$puedeVer&&$permisos['consulta_validacion']?$url('consulta_validacion',$sid):'',
                'configurar'=>$permisos['procesos_validacion']?$url('procesos_validacion').'#pv-config-politica':''
            ]
        ];
    }

    public static function orientacion(array $r): array
    {
        if (!empty($r['pos_timbrado'])) {
            if (!empty($r['cancelada'])) {
                return ['mensaje'=>'La factura ya está cancelada.',
                    'detalle'=>'Consulta su expediente y el comprobante sustituto, si corresponde.'];
            }
            return ['mensaje'=>'La factura requiere el flujo de corrección posterior al timbrado.',
                'detalle'=>!empty($r['puede_cancelar'])
                    ?'Abre el formulario de cancelación para revisar el comprobante y seleccionar el motivo que corresponda.'
                    :'Solicita a una persona autorizada que revise el comprobante y gestione la corrección.'];
        }
        if (!isset($r['control_revision'])) {
            return ['mensaje'=>'Consulta la política aplicable y el estado de la revisión antes de continuar.',
                'detalle'=>'La emisión vuelve a comprobar los permisos y los requisitos fiscales.'];
        }
        $control = $r['control_revision'];
        $politica = $r['politica']['politica_origen'] ?? 'conservar';
        $solicitud = $r['solicitud']['solicitud'] ?? [];
        $estado = $solicitud['estado'] ?? 'sin_revision';
        $requiere = !empty($control['exigir_prefactura'])
            || in_array($control['modo_proceso'] ?? '', ['bloquear_creacion','bloquear_timbrado'], true)
            || !empty($control['proteccion_cambios']);
        $detalle = 'La emisión vuelve a comprobar la revisión, los permisos y los demás requisitos fiscales.';
        if (!empty($r['propuesta']) && $estado === 'en_revision') {
            return ['mensaje'=>'Los responsables deben aprobar la propuesta. La factura conserva sus valores aprobados durante la revisión.', 'detalle'=>$detalle];
        }
        if (!empty($r['puede_proponer'])) {
            return ['mensaje'=>'Prepara una propuesta para ajustar los importes de las partidas y envíala a revisión.', 'detalle'=>$detalle];
        }
        if ($politica === 'coincidir' && empty($r['origen_compatible'])) {
            return ['mensaje'=>'Corrige los datos de cobro para que coincidan con la prefactura antes de solicitar revisión.', 'detalle'=>$detalle];
        }
        if ($politica === 'adenda' && empty($r['origen_compatible'])) {
            $requiere = true;
            if (empty($r['adenda_vigente'])) {
                return ['mensaje'=>!empty($r['puede_adenda'])
                    ? 'Registra la rectificación de estos cambios y después solicita una nueva revisión.'
                    : 'Solicita a un administrador la rectificación de estos cambios; después se necesita una nueva revisión.', 'detalle'=>$detalle];
            }
        }
        if (!$requiere) {
            return ['mensaje'=>($control['modo_proceso'] ?? '') === 'informativa'
                ? 'Este proceso registra una revisión informativa; por sí solo no exige aprobación para emitir.'
                : 'La configuración consultada no exige una aprobación de revisión para emitir esta factura.', 'detalle'=>$detalle];
        }
        $autorizada = $estado === 'aprobada' || ($estado === 'exceptuada' && !empty($control['permitir_excepciones']));
        $cambiada = !empty($r['cambio_cobro']) || !empty($r['verificacion_origen_pendiente'])
            || ($politica === 'adenda' && empty($r['origen_compatible']) && empty($r['adenda_revisada']));
        if ($autorizada && !$cambiada) {
            return ['mensaje'=>$estado === 'exceptuada'
                ? 'Hay una autorización por excepción registrada; consulta su motivo y los requisitos de emisión.'
                : 'Hay una aprobación registrada para la versión consultada; continúa con las comprobaciones de emisión.', 'detalle'=>$detalle];
        }
        if (empty($control['modo_proceso']) && $estado === 'sin_revision') {
            return ['mensaje'=>!empty($r['puede_configurar'])
                ? 'Configura y activa un proceso aplicable para poder solicitar la revisión exigida.'
                : 'Pide a un administrador que configure y active un proceso aplicable; la política exige una revisión antes de emitir.', 'detalle'=>$detalle];
        }
        if ($estado === 'en_revision' && !$cambiada) {
            return ['mensaje'=>'Espera las decisiones de los responsables: esta configuración exige una revisión aprobada antes de emitir.', 'detalle'=>$detalle];
        }
        return ['mensaje'=>!empty($r['puede_enviar'])
            ? ($estado === 'devuelta' ? 'Consulta el motivo de devolución, guarda las correcciones y solicita una nueva revisión.' : 'Guarda los datos y solicita una nueva revisión: la configuración exige una aprobación vigente antes de emitir.')
            : 'La configuración exige una revisión vigente. Pide a una persona con permiso para modificar la factura y enviar revisiones que complete este paso.', 'detalle'=>$detalle];
    }

    public static function orientacion_prefactura(array $resumen, array $registro, array $permisos): array
    {
        $politica = $resumen['politica'] ?? [];
        $modo = $resumen['control_revision']['modo_proceso'] ?? null;
        $detalle = 'Guardar una configuración no aprueba documentos. La creación y la emisión comprueban sus requisitos al ejecutarse.';
        if (($registro['estado'] ?? '') === 'anulada') {
            return ['mensaje'=>'Esta prefactura está anulada y no admite envío a revisión.', 'detalle'=>$detalle];
        }
        if (($registro['estado'] ?? '') === 'facturada') {
            return ['mensaje'=>'La prefactura se conserva como antecedente. Consulta los cambios y solicita la revisión desde la factura vinculada.', 'detalle'=>$detalle];
        }
        if (($resumen['control_revision']['conocido'] ?? true) === false) {
            return ['mensaje'=>'No se pudo comprobar qué proceso corresponde a esta prefactura. Revisa los datos del emisor, cliente y certificado antes de enviarla.', 'detalle'=>'La consulta permanece disponible. Este aviso no concede aprobación ni elimina los controles de creación o emisión.'];
        }
        $obligacion = $modo === 'bloquear_creacion' ? 'antes de crear la factura'
            : ((!empty($politica['exigir_prefactura']) || $modo === 'bloquear_timbrado') ? 'antes de timbrar la factura' : null);
        if ($obligacion === null) {
            return ['mensaje'=>$modo === 'informativa'
                ? 'Este proceso registra una revisión informativa; por sí solo no exige aprobación para crear o emitir la factura.'
                : 'La configuración consultada no exige una aprobación de revisión para crear o emitir la factura.', 'detalle'=>$detalle];
        }
        $solicitud = $resumen['solicitud']['solicitud'] ?? [];
        $estado = $solicitud['estado'] ?? 'sin_revision';
        $vigente = !empty($resumen['captura_vigente']);
        if ($vigente && ($estado === 'aprobada' || ($estado === 'exceptuada' && !empty($politica['permitir_excepciones'])))) {
            return ['mensaje'=>$estado === 'exceptuada'
                ? 'Hay una autorización por excepción para la versión guardada. Consulta su motivo antes de continuar.'
                : 'Hay una aprobación registrada para la versión guardada. Continúa con las comprobaciones del documento.', 'detalle'=>$detalle];
        }
        if ($vigente && $estado === 'en_revision') {
            $faltantes = 0;
            foreach ($resumen['solicitud']['etapas'] ?? [] as $etapa) {
                if ($etapa['puede_resolver'] ?? false) { $faltantes += (int)($etapa['evidencia']['faltantes'] ?? 0); }
            }
            return ['mensaje'=>'Se necesita aprobación '.$obligacion.'. La solicitud está con sus responsables.',
                'detalle'=>$faltantes > 0 ? 'En tus etapas disponibles faltan '.$faltantes.' archivo(s) de evidencia antes de aprobar. '.$detalle : $detalle];
        }
        if ($modo === null) {
            return ['mensaje'=>!empty($permisos['procesos_validacion'])
                ? 'Configura y activa un proceso aplicable: la política exige revisión '.$obligacion.'.'
                : 'Pide a un administrador que configure un proceso aplicable: la política exige revisión '.$obligacion.'.', 'detalle'=>$detalle];
        }
        return ['mensaje'=>!empty($permisos['enviar_validacion'])
            ? ($estado === 'devuelta' ? 'Revisa el motivo de devolución, guarda las correcciones y envía una nueva revisión '.$obligacion.'.' : 'Guarda los datos y envía la prefactura a revisión '.$obligacion.'.')
            : 'Se necesita aprobación '.$obligacion.'. Solicita el envío a una persona con permiso para enviar revisiones.', 'detalle'=>$detalle];
    }

    private static function url_cancelacion(int $id,string $sesion): string
    {
        $q=['seccion'=>'fc_factura','accion'=>'cancela','registro_id'=>$id];
        if ($sesion!=='') { $q['session_id']=$sesion; }
        return 'index.php?'.http_build_query($q,'','&',PHP_QUERY_RFC3986);
    }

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

    public static function avisos_usuario(PDO $link, string $sesion, ?int $facturaId = null): array
    {
        try {
            $avisos = (new _prefactura_validacion($link, _prefactura_acceso::usuario_sesion()))->avisos($facturaId);
            foreach ($avisos as &$aviso) {
                $aviso['enlace'] = $aviso['evento'] === 'devolucion'
                    ? self::url('enviar_validacion', $aviso['prefactura_id'], $sesion, ['factura_id'=>$aviso['factura_id']])
                    : self::url('consulta_validacion', $aviso['solicitud_id'], $sesion);
            }
            unset($aviso);
            return $avisos;
        } catch (Throwable) {
            error_log('No se pudieron consultar los avisos de propuestas.');
            return [];
        }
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
