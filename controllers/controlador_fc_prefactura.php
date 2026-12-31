<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\controllers;

use base\controller\controler;
use Dompdf\Dompdf;
use Dompdf\Options;
use gamboamartin\administrador\models\adm_menu;
use gamboamartin\administrador\models\adm_seccion;
use gamboamartin\errores\errores;
use gamboamartin\facturacion\models\_factura_correccion;
use gamboamartin\facturacion\models\_prefactura_acceso;
use gamboamartin\facturacion\models\_prefactura_evidencia_http;
use gamboamartin\facturacion\models\_prefactura_pedido_excel;
use gamboamartin\facturacion\models\fc_prefactura;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use stdClass;
use Throwable;

/** Flujo comercial opcional. No hereda métodos de emisión, cancelación ni timbrado. */
require_once __DIR__.'/_revision_factura.php';

final class controlador_fc_prefactura extends controler
{
    public array $prefactura_config = [];
    public array $revision_factura_config = [];
    public array $menu_permitido = [];
    public int $adm_menu_id = -1;
    public string $menu_header = '';
    private fc_prefactura $prefacturas;
    private ?array $retornoEvidencia = null;

    public function __construct(PDO $link, stdClass $paths_conf = new stdClass())
    {
        $accion = is_string($_GET['accion'] ?? null) ? $_GET['accion'] : '';
        $usuario = _prefactura_acceso::usuario_sesion();
        try {
            (new _prefactura_acceso($link, $usuario))->exigir($accion);
        } catch (Throwable) {
            http_response_code(403);
            header('Content-Type: text/plain; charset=utf-8');
            exit('No tienes permiso para acceder a prefacturas.');
        }
        $this->prefacturas = new fc_prefactura($link, $usuario);
        parent::__construct($link);
        $this->paths_conf = $paths_conf;
        $this->tabla = 'fc_prefactura';
        $this->seccion = 'fc_prefactura';
        $this->accion = $accion;
        $this->registro_id = $this->id_seguro();
        $this->accion_titulo = 'Prefacturas';
        $this->seccion_titulo = 'Prefacturas';
        $this->titulo_lista = 'Prefacturas';
        $this->prefactura_config = $this->configuracion();
        $this->navegacion();
    }

    public function url_prefactura(string $accion, ?int $id = null, array $extra = []): string
    {
        if (!in_array($accion, _prefactura_acceso::ACCIONES, true) || ($id !== null && $id <= 0)) {
            throw new InvalidArgumentException('La dirección de prefacturas no es válida.');
        }
        $query = ['seccion' => 'fc_prefactura', 'accion' => $accion];
        $sesion = isset($this->session_id) ? $this->session_id : ($_GET['session_id'] ?? '');
        if (is_string($sesion) && $sesion !== '') {
            $query['session_id'] = $sesion;
        }
        if ($this->adm_menu_id > 0) {
            $query['adm_menu_id'] = $this->adm_menu_id;
        }
        if ($id !== null) {
            $query['registro_id'] = $id;
        }
        foreach (['q', 'estado', 'desde', 'hasta', 'pagina', 'limite', 'factura_q', 'evidencia_id', 'factura_id', 'vista_previa', 'correccion_fiscal'] as $key) {
            if (isset($extra[$key]) && is_scalar($extra[$key])) {
                $query[$key] = (string)$extra[$key];
            }
        }
        return 'index.php?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    public function url_factura_vinculada(int $id): string
    {
        if ($id <= 0) { return ''; }
        try {
            (new _prefactura_acceso($this->link, _prefactura_acceso::usuario_sesion()))->exigir_factura('modifica');
            $seccion = (new adm_seccion($this->link))->seccion_by_descripcion('fc_factura');
            if (errores::$error || !is_object($seccion) || (int)($seccion->adm_menu_id ?? 0) <= 0) { return ''; }
            return 'index.php?'.http_build_query(['seccion'=>'fc_factura','accion'=>'modifica','registro_id'=>$id,
                'session_id'=>$this->session_id,'adm_menu_id'=>(int)$seccion->adm_menu_id], '', '&', PHP_QUERY_RFC3986);
        } catch (Throwable) {
            return '';
        }
    }

    private function validaciones(): \gamboamartin\facturacion\models\_prefactura_validacion
    {
        return new \gamboamartin\facturacion\models\_prefactura_validacion(
            $this->link, _prefactura_acceso::usuario_sesion(),
            fn(string $_): \gamboamartin\facturacion\models\_prefactura_evidencia_archivo =>
                new \gamboamartin\facturacion\models\_prefactura_evidencia_archivo($this->directorio_evidencias()));
    }

    public function procesos_validacion(bool $header = true, bool $ws = false): array
    {
        $captura = false;
        $retornoReasignacion = '';
        try {
            $this->exigir('procesos_validacion');
            $servicio = $this->validaciones();
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
                $this->validacion_post('procesos_validacion');
                $captura = true;
                $op = $_POST['op'] ?? '';
                $mensaje = 'Configuración guardada. Los cambios no alteran solicitudes anteriores.';
                if ($op === 'guardar_proceso') {
                    $datos = $_POST['proceso'] ?? null;
                    if (!is_array($datos) || strlen(json_encode($datos, JSON_THROW_ON_ERROR)) > 1048576 || ($_POST['pv_completo'] ?? '') !== '1') {
                        throw new InvalidArgumentException('La configuración no llegó completa. Recarga y vuelve a intentarlo.');
                    }
                    $etapas = $datos['config']['etapas'] ?? [];
                    if (!is_array($etapas) || count($etapas) !== (int)($_POST['pv_etapas'] ?? -1)) {
                        throw new InvalidArgumentException('Faltan etapas en la configuración enviada.');
                    }
                    $datos['activo'] = ($datos['activo'] ?? '') === '1';
                    $datos['version_base'] = $this->validacion_no_negativo($datos['version_base'] ?? '0');
                    $prioridad = $datos['prioridad'] ?? '0';
                    if ((!is_string($prioridad) && !is_int($prioridad)) || !preg_match('/^-?(?:0|[1-9][0-9]{0,5})$/D', (string)$prioridad) || (int)$prioridad < -100000 || (int)$prioridad > 100000) { throw new InvalidArgumentException('La prioridad debe estar entre -100000 y 100000.'); }
                    $datos['prioridad'] = (int)$prioridad;
                    $datos['config']['permitir_autovalidacion'] = ($datos['config']['permitir_autovalidacion'] ?? '') === '1';
                    $avisos = $datos['config']['avisos'] ?? [];
                    if (!is_array($avisos)) { throw new InvalidArgumentException('Revisa la configuración de los avisos.'); }
                    $datos['config']['avisos'] = $avisos;
                    foreach (['empresa_id','importe_min','importe_max'] as $campo) {
                        if (($datos['config'][$campo] ?? '') === '') { $datos['config'][$campo] = null; }
                    }
                    foreach ($etapas as &$etapa) {
                        if (!is_array($etapa) || !is_array($etapa['dependencias'] ?? []) || !is_array($etapa['responsables'] ?? [])) { throw new InvalidArgumentException('Revisa los responsables y dependencias de cada etapa.'); }
                        foreach ($etapa['dependencias'] ?? [] as $dependencia) { if (!is_string($dependencia)) { throw new InvalidArgumentException('Una dependencia no es válida.'); } }
                        $etapa['responsables'] = array_map(fn($id): int => $this->entero($id, 'El responsable'), $etapa['responsables'] ?? []);
                        $etapa['obligatoria'] = ($etapa['obligatoria'] ?? '') === '1';
                        $etapa['dependencias'] = array_values($etapa['dependencias'] ?? []);
                        $etapa['responsables'] = array_values($etapa['responsables'] ?? []);
                    }
                    unset($etapa);
                    $datos['config']['etapas'] = array_values($etapas);
                    $servicio->guardar_proceso($datos);
                } elseif ($op === 'cambiar_estado') {
                    $servicio->cambiar_estado_proceso($this->entero($_POST['proceso_id'] ?? null, 'El proceso'),
                        ($_POST['activo'] ?? '') === '1', $this->entero($_POST['revision'] ?? null, 'La revisión'));
                } elseif ($op === 'guardar_politica') {
                    $servicio->guardar_politica(['exigir_prefactura'=>($_POST['exigir_prefactura'] ?? '') === '1',
                        'permitir_excepciones'=>($_POST['permitir_excepciones'] ?? '') === '1',
                        'revision'=>$this->entero($_POST['revision'] ?? null, 'La revisión')]);
                } elseif ($op === 'guardar_revision_factura') {
                    (new \gamboamartin\facturacion\models\_factura_revision($this->link,_prefactura_acceso::usuario_sesion()))->guardar_configuracion([
                        'politica_origen'=>$_POST['politica_origen'] ?? '',
                        'revisar_cambios'=>($_POST['revisar_cambios'] ?? '')==='1',
                        'permitir_reenvio_original'=>($_POST['permitir_reenvio_original'] ?? '')==='1',
                        'revision'=>$this->entero($_POST['revision_configuracion'] ?? null,'La revisión de la configuración')]);
                    $mensaje='Política de cambios de factura guardada. No se otorgaron aprobaciones.';
                } elseif ($op === 'habilitar_revisor') {
                    $habilitacion = $servicio->habilitar_revisor($this->entero($_POST['usuario_id'] ?? null, 'El usuario'));
                    $mensaje = 'Perfil revisado. Los accesos se aplican al perfil; cada usuario ve únicamente sus asignaciones.';
                    if (!empty($habilitacion['revocados_preservados'])) { $mensaje .= ' Se conservaron permisos revocados: '.implode(', ', $habilitacion['revocados_preservados']).'. Revisa la seguridad del perfil antes de asignarlo.'; }
                } elseif ($op === 'reasignar_solicitud') {
                    $solicitud = $this->entero($_POST['solicitud_id'] ?? null, 'La solicitud');
                    $retornoReasignacion = ($this->prefactura_config['permisos']['consulta_validacion'] ?? false)
                        ? $this->url_prefactura('consulta_validacion', $solicitud)
                        : $this->url_prefactura('procesos_validacion').'#pv-config-revisores';
                    $revision = $this->entero($_POST['revision_solicitud'] ?? null, 'La revisión');
                    $etapa = $_POST['etapa'] ?? null;
                    $motivo = $_POST['motivo'] ?? null;
                    $responsables = $_POST['responsables'] ?? null;
                    if (!is_string($etapa) || !is_string($motivo) || !is_array($responsables) || !array_is_list($responsables) || count($responsables) > 100) {
                        throw new InvalidArgumentException('Selecciona los revisores y explica el motivo de la reasignación.');
                    }
                    $ids = array_map(fn($id): int => $this->entero($id, 'El revisor'), $responsables);
                    $resultado = $servicio->reasignar_responsables($solicitud, $etapa, $ids, $revision, $motivo);
                    $_SESSION['fc_prefactura_exito'] = empty($resultado['correccion_fiscal'])
                        ? 'Revisores reasignados. La propuesta sigue pendiente de aprobación.'
                        : 'Revisores reasignados. La corrección fiscal sigue pendiente de aprobación.';
                    header('Location: '.$retornoReasignacion, true, 303); exit;
                } else { throw new InvalidArgumentException('La operación no es válida.'); }
                $_SESSION['fc_prefactura_exito'] = $mensaje;
                header('Location: '.$this->url_prefactura('procesos_validacion'), true, 303); exit;
            }
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') { throw new RuntimeException('Usa el formulario para esta operación.',405); }
            $this->prefactura_config['validacion_admin'] = $servicio->administracion();
            $this->prefactura_config['revision_factura_politica'] = (new \gamboamartin\facturacion\models\_factura_revision($this->link,_prefactura_acceso::usuario_sesion()))->configuracion();
        } catch (Throwable $e) {
            $this->error($e);
            if ($retornoReasignacion !== '') {
                $_SESSION['fc_prefactura_error'] = $this->prefactura_config['error'];
                header('Location: '.$retornoReasignacion, true, 303); exit;
            }
            // Nunca recuperar datos enviados sin POST y CSRF válidos.
            try { $this->prefactura_config['validacion_admin'] = $this->validaciones()->administracion(); } catch (Throwable) {}
            if ($captura && is_array($_POST['proceso'] ?? null) && strlen(json_encode($_POST['proceso'])) <= 1048576) {
                $this->prefactura_config['proceso_captura'] = $_POST['proceso'];
            }
        }
        return $this->prefactura_config;
    }

    public function mis_validaciones(bool $header = true, bool $ws = false): array
    {
        return $this->leer('mis_validaciones', function (): void {
            $estado = $_GET['estado'] ?? 'en_revision';
            if (!is_string($estado)) { throw new InvalidArgumentException('Selecciona un estado válido.'); }
            $this->prefactura_config['validacion_bandeja'] = $this->validaciones()->pendientes(['estado'=>$estado]);
        });
    }

    public function consulta_validacion(bool $header = true, bool $ws = false): array
    {
        if (isset($_GET['evidencia_id'])) {
            $this->exigir('consulta_validacion');
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') { throw new RuntimeException('Usa el enlace de descarga.',405); }
            $this->descargar_evidencia();
        }
        return $this->leer('consulta_validacion', function (): void {
            // El identificador corresponde a una solicitud; no se consulta la prefactura original.
            $id = $this->entero($_GET['registro_id'] ?? null, 'La solicitud');
            $detalle = $this->validaciones()->detalle($id);
            $etapas = $detalle['etapas'] ?? [];
            $this->prefactura_config['validacion_detalle'] = $detalle;
            $this->prefactura_config['evidencia_carga'] = $this->configuracion_carga_evidencia($etapas);
            $retorno = $this->retornoEvidencia;
            if (($retorno['solicitud_id'] ?? null) === $id && in_array($retorno['etapa'] ?? null, array_column($etapas, 'codigo'), true)) {
                $this->prefactura_config['evidencia_retorno'] = $retorno['etapa'];
            }
            $fid=(int)($detalle['solicitud']['factura_id'] ?? 0);
            $revisionFactura=new \gamboamartin\facturacion\models\_factura_revision($this->link,_prefactura_acceso::usuario_sesion());
            if ($fid>0 && empty($detalle['correccion_fiscal']) && \gamboamartin\facturacion\models\_factura_revision::disponible($this->link)) {
                try {
                    $resumen=$revisionFactura->resumen($fid);
                    $historica=(bool)($resumen['verificacion_origen_pendiente'] ?? false);
                    $this->prefactura_config['factura_revision_estado']=[
                        'estado'=>$resumen['estado'],'cambio_cobro'=>(bool)($resumen['cambio_cobro'] ?? false),
                        'requiere_revision'=>$resumen['estado']==='requiere_revision'
                            || (($resumen['cambio_cobro'] ?? false) && $resumen['estado']==='en_revision'),
                        'mensaje'=>$historica?'Esta revisión histórica necesita verificarse de nuevo para confirmar la factura actual.'
                            :'La factura cambió después de esta captura. Solicita una nueva revisión antes de aprobar.'];
                    if ($resumen['puede_ver_expediente'] ?? false) {
                        $expediente=$revisionFactura->expediente($fid);
                        $this->prefactura_config['factura_expediente']=['factura_id'=>$fid,
                            'evidencias'=>_revision_factura_presentacion::archivos($expediente['archivos'] ?? [],$fid,(string)$this->session_id)];
                    }
                } catch (RuntimeException $error) {
                    // El responsable de una solicitud histórica conserva su consulta original,
                    // pero no hereda acceso al expediente de los nuevos responsables.
                    if ((int)$error->getCode()!==403) { throw $error; }
                }
            }
        });
    }

    public function enviar_validacion(bool $header = true, bool $ws = false): array
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
            return $this->leer('enviar_validacion', function (): void {
                $fid = $this->entero($_GET['factura_id'] ?? null, 'La factura');
                $servicio = new \gamboamartin\facturacion\models\_factura_revision($this->link, _prefactura_acceso::usuario_sesion());
                if (!\gamboamartin\facturacion\models\_factura_revision::disponible($this->link)) {
                    throw new RuntimeException('La revisión de facturas no está habilitada. Usa la revisión de la prefactura.');
                }
                $resumen = $servicio->resumen($fid);
                if ((int)($resumen['prefactura']['id'] ?? 0) !== $this->id()) {
                    throw new RuntimeException('La factura no corresponde a esta prefactura.', 409);
                }
                if (($_GET['correccion_fiscal'] ?? '') === '1') {
                    $correccion = new _factura_correccion($this->link, _prefactura_acceso::usuario_sesion());
                    if (!$resumen['puede_cancelar'] || !$correccion->requiere_revision($fid)) {
                        throw new RuntimeException('Esta factura no admite el envío a revisión de corrección fiscal.', 403);
                    }
                    $this->prefactura_config['correccion_fiscal'] = [
                        'factura_id'=>$fid, 'prefactura'=>$resumen['prefactura'],
                        'estado'=>$correccion->estado($fid), 'motivos'=>$correccion->motivos(),
                    ];
                    return;
                }
                $expediente = !empty($resumen['puede_ver_expediente']) ? $servicio->expediente($fid) : ['archivos'=>[]];
                $this->revision_factura_config = _revision_factura_presentacion::panel(
                    $resumen, $this->prefactura_config['permisos'], (string)$this->session_id,
                    $this->prefactura_config['csrf'], $expediente['archivos'] ?? []);
                $this->revision_factura_config['avisos'] = _revision_factura_presentacion::avisos_usuario(
                    $this->link, (string)$this->session_id, $fid);
                $this->prefactura_config['solicitud_factura'] = true;
            });
        }
        if (($_POST['op'] ?? '') === 'previsualizar_adjuntos') {
            $this->previsualizar_adjuntos();
        }
        return $this->escribir_validacion('enviar_validacion');
    }

    private function previsualizar_adjuntos(): never
    {
        try {
            $this->validacion_post('enviar_validacion');
            $fid = $this->entero($_POST['factura_id'] ?? null, 'La factura');
            $revision = $this->entero($_POST['revision_prefactura'] ?? null, 'La versión de la prefactura');
            $motivo = $_POST['motivo'] ?? null;
            $huella = $_POST['huella_cobro'] ?? null;
            $partidas = $_POST['partidas'] ?? null;
            if (!is_string($motivo) || !is_string($huella) || !is_array($partidas)) {
                throw new InvalidArgumentException('Completa los valores de la propuesta de ajuste.', 422);
            }
            $servicio = new \gamboamartin\facturacion\models\_factura_revision($this->link, _prefactura_acceso::usuario_sesion());
            if ((int)($servicio->resumen($fid)['prefactura']['id'] ?? 0) !== $this->id()) {
                throw new RuntimeException('La factura no corresponde a esta prefactura.', 409);
            }
            $ev_tipo = 'factura';
            $ev_etapas = $servicio->etapas_carga_propuesta($fid, $revision, $motivo, $huella, $partidas);
            $ev_carga = _revision_factura_presentacion::carga_adjuntos($ev_etapas);
            header('Content-Type: text/html; charset=utf-8');
            header('Cache-Control: no-store');
            require __DIR__.'/../templates/documentos/evidencia_envio.php';
        } catch (Throwable $error) {
            $resultado = $this->error($error);
            header('Content-Type: text/plain; charset=utf-8');
            echo $resultado['mensaje'];
        }
        exit;
    }
    public function validar_prefactura(bool $header = true, bool $ws = false): array
    { return $this->escribir_validacion('validar_prefactura'); }
    public function validacion_excepcion(bool $header = true, bool $ws = false): array
    { return $this->escribir_validacion('validacion_excepcion'); }

    private function validacion_no_negativo(mixed $valor): int
    {
        if ((!is_string($valor) && !is_int($valor)) || !preg_match('/^(?:0|[1-9][0-9]{0,8})$/D', (string)$valor)) {
            throw new InvalidArgumentException('La versión o prioridad no es válida.');
        }
        return (int)$valor;
    }

    private function validacion_post(string $accion): void
    {
        $this->exigir($accion);
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { throw new RuntimeException('Esta operación requiere confirmar el formulario.',405); }
        $token = $_POST['csrf'] ?? null;
        $limite = ini_parse_quantity((string)ini_get('post_max_size'));
        if ($token === null && $limite > 0 && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > $limite) {
            throw new InvalidArgumentException('El envío supera el tamaño permitido. Selecciona archivos más pequeños.', 413);
        }
        if (!is_string($token) || !hash_equals((string)($_SESSION['fc_prefactura_csrf'] ?? ''), $token) || $token === '') {
            throw new RuntimeException('Tu sesión cambió. Recarga la página antes de continuar.',403);
        }
    }

    private function carga_de_envio(): array
    {
        $cantidad = $_POST['evidencias_esperadas'] ?? null;
        $archivos = _prefactura_evidencia_http::archivos_envio($_FILES ?? [],
            $cantidad === null || $cantidad === '' ? null : $this->validacion_no_negativo($cantidad));
        return $archivos === [] ? [] : ['evidencias'=>$archivos, 'storageRoot'=>$this->directorio_evidencias()];
    }

    private function escribir_validacion(string $accion): array
    {
        $id = null;
        $etapaRetorno = null;
        $urlReenvio = '';
        $mensajeExito = 'Operación registrada. Revisa el estado actualizado y su historial.';
        try {
            $this->validacion_post($accion);
            if ($accion === 'enviar_validacion') {
                if (isset($_POST['factura_id'])) {
                    $fid=$this->entero($_POST['factura_id'],'La factura');
                    $motivo=$_POST['motivo'] ?? '';
                    if (!is_string($motivo)) { throw new InvalidArgumentException('Explica el motivo de la revisión.'); }
                    $revisionFactura=new \gamboamartin\facturacion\models\_factura_revision($this->link,_prefactura_acceso::usuario_sesion());
                    $revisionPf=$this->entero($_POST['revision_prefactura'] ?? null,'La versión de la prefactura');
                    $contexto=$revisionFactura->resumen($fid);
                    if ((int)($contexto['prefactura']['id'] ?? 0)!==$this->entero($_GET['registro_id'] ?? null,'La prefactura')) {
                        throw new RuntimeException('La factura no corresponde a esta prefactura.',409);
                    }
                    $op=$_POST['op'] ?? 'enviar';
                    $urlReenvio = $this->url_prefactura('enviar_validacion', (int)$contexto['prefactura']['id'], ['factura_id'=>$fid]);
                    if ($op === 'enviar_correccion') {
                        $pfId = (int)$contexto['prefactura']['id'];
                        $urlReenvio = $this->url_prefactura('enviar_validacion', $pfId, ['factura_id'=>$fid,'correccion_fiscal'=>1]);
                        $motivoId = $this->entero($_POST['motivo_cancelacion_id'] ?? null, 'El motivo de cancelación');
                        $uuid = $_POST['uuid_sustitucion'] ?? '';
                        if (!is_string($uuid) || strlen($uuid) > 36) {
                            throw new InvalidArgumentException('Ingresa un UUID sustituto válido.');
                        }
                        $this->validaciones()->enviar_correccion($pfId, $fid, $revisionPf, $motivoId, $uuid, $motivo);
                        $_SESSION['fc_prefactura_exito'] = 'Corrección enviada a revisión documental. La cancelación queda bloqueada hasta aprobarla.';
                        header('Location: '.$urlReenvio, true, 303); exit;
                    }
                    if ($op==='adenda') {
                        $revisionFactura->autorizar_adenda($fid,$revisionPf,$motivo);
                        $_SESSION['fc_prefactura_exito']='Rectificación registrada con evidencia. Aún se necesita solicitar y aprobar la revisión de esta factura.';
                        header('Location: '.($this->url_factura_vinculada($fid) ?: $this->url_prefactura('mis_validaciones')),true,303); exit;
                    }
                    if ($op==='proponer_ajuste') {
                        $huella=$_POST['huella_cobro']??null;
                        $partidas=$_POST['partidas']??null;
                        if (!is_string($huella)||!is_array($partidas)) {
                            throw new InvalidArgumentException('Completa los valores de la propuesta de ajuste.');
                        }
                        $revisionFactura->proponer($fid,$revisionPf,$motivo,$huella,$partidas,...$this->carga_de_envio());
                        $_SESSION['fc_prefactura_exito']='Propuesta enviada a revisión.';
                        header('Location: '.($this->url_factura_vinculada($fid) ?: $this->url_prefactura('mis_validaciones')),true,303); exit;
                    }
                    if ($op === 'reenviar_original') {
                        $huella = $_POST['huella_cobro'] ?? null;
                        if (!is_string($huella)) { throw new InvalidArgumentException('Recarga la factura antes de reenviar sus valores.'); }
                        $devuelta = $this->entero($_POST['solicitud_devuelta_id'] ?? null, 'La solicitud devuelta');
                        $revisionFactura->reenviar_original($fid, $revisionPf, $devuelta, $motivo, $huella, ...$this->carga_de_envio());
                        $_SESSION['fc_prefactura_exito'] = 'Valores aprobados enviados a una nueva revisión. El timbrado sigue bloqueado.';
                        header('Location: '.$urlReenvio, true, 303); exit;
                    }
                    if ($op!=='enviar') { throw new InvalidArgumentException('Selecciona una operación válida.'); }
                    $resultado=$revisionFactura->enviar($fid,$revisionPf,$motivo,...$this->carga_de_envio());
                } else {
                    $pfId = $this->entero($_GET['registro_id'] ?? $_POST['registro_id'] ?? null, 'La prefactura');
                    $permisos = $this->prefactura_config['permisos'] ?? [];
                    if (!empty($permisos['consulta']) || !empty($permisos['modifica'])) {
                        $urlReenvio = $this->url_prefactura(!empty($permisos['consulta']) ? 'consulta' : 'modifica', $pfId);
                    }
                    $resultado = $this->validaciones()->enviar($pfId, $this->revision(), ...$this->carga_de_envio());
                }
                $id = (int)($resultado['solicitud']['id'] ?? 0);
                if (!empty($resultado['permisos']['consultar']) && !empty($this->prefactura_config['permisos']['consulta_validacion'])) {
                    $urlReenvio = '';
                }
            } else {
                $id = $this->entero($_POST['solicitud_id'] ?? null, 'La solicitud');
                $revision = $this->entero($_POST['revision_solicitud'] ?? null, 'La revisión');
                if ($accion === 'validar_prefactura') {
                    $op = $_POST['op'] ?? 'resolver';
                    $etapa = $_POST['etapa'] ?? null;
                    if (in_array($op, ['adjuntar_evidencias', 'retirar_evidencia'], true)
                        && is_string($etapa) && preg_match('/^[A-Z0-9][A-Z0-9_-]{0,31}$/D', $etapa) === 1) {
                        $etapaRetorno = $etapa;
                    }
                    if ($op === 'adjuntar_evidencias') {
                        if (!is_string($etapa)) { throw new InvalidArgumentException('Selecciona la etapa de la evidencia.'); }
                        $archivos = _prefactura_evidencia_http::archivos($_FILES);
                        $documento = $_POST['documento_codigo'] ?? null;
                        if ($documento !== null && !is_string($documento)) { throw new InvalidArgumentException('Selecciona un tipo de documento válido.'); }
                        $this->validaciones()->adjuntar_evidencias($id,$etapa,$archivos,$revision,$this->directorio_evidencias(),$documento);
                        $cantidad = count($archivos);
                        $mensajeExito = $cantidad === 1 ? 'Se adjuntó 1 archivo a la etapa.' : "Se adjuntaron $cantidad archivos a la etapa.";
                    } elseif ($op === 'retirar_evidencia') {
                        $this->validaciones()->retirar_evidencia($id,$this->entero($_POST['evidencia_id'] ?? null,'El adjunto'),$revision,$this->directorio_evidencias());
                        $mensajeExito = 'Se retiró el archivo de la evidencia activa de la etapa.';
                    } elseif ($op === 'resolver') {
                        $decision = $_POST['decision'] ?? null; $observaciones = $_POST['observaciones'] ?? '';
                        if (!is_string($etapa) || !is_string($observaciones) || !in_array($decision,['aprobar','devolver'],true)) { throw new InvalidArgumentException('Revisa la decisión y las observaciones.'); }
                        $this->validaciones()->resolver($id,$etapa,$decision,$observaciones,$revision);
                    } else { throw new InvalidArgumentException('La operación sobre la evidencia no es válida.'); }
                } else {
                    $motivo = $_POST['motivo'] ?? null;
                    if (!is_string($motivo)) { throw new InvalidArgumentException('Indica el motivo de la excepción.'); }
                    $this->validaciones()->exceptuar($id,$motivo,$revision);
                }
            }
            $_SESSION['fc_prefactura_exito'] = $mensajeExito;
        } catch (Throwable $e) {
            $this->error($e);
            $_SESSION['fc_prefactura_error'] = $this->prefactura_config['error'];
        }
        if ($urlReenvio !== '') {
            header('Location: '.$urlReenvio, true, 303); exit;
        }
        if ($id && ($this->prefactura_config['permisos']['consulta_validacion'] ?? false)) {
            $anclaEvidencia = '';
            if ($etapaRetorno !== null) {
                $_SESSION['fc_prefactura_retorno_evidencia'] = ['solicitud_id'=>$id, 'etapa'=>$etapaRetorno];
                $anclaEvidencia = '#pv-evidencia-'.$etapaRetorno;
            }
            header('Location: '.$this->url_prefactura('consulta_validacion',$id).$anclaEvidencia,true,303); exit;
        }
        if ($this->prefactura_config['permisos']['mis_validaciones'] ?? false) {
            header('Location: '.$this->url_prefactura('mis_validaciones'),true,303); exit;
        }
        return $this->prefactura_config;
    }

    private function configuracion_carga_evidencia(array $etapas): array
    {
        $archivosPhp = filter_var(ini_get('file_uploads'), FILTER_VALIDATE_BOOLEAN) ? (int)ini_get('max_file_uploads') : 0;
        $limites = _prefactura_evidencia_http::limites_carga(ini_parse_quantity((string)ini_get('upload_max_filesize')),
            ini_parse_quantity((string)ini_get('post_max_size')), $archivosPhp);
        $disponible = false;
        if (array_filter($etapas, static fn(array $etapa): bool => ($etapa['evidencia']['disponible'] ?? false) === true)) {
            try {
                $disponible = is_writable($this->directorio_evidencias());
            } catch (RuntimeException) {
                // La consulta de la revisión sigue disponible aunque no se puedan cargar archivos.
            }
        }
        return $limites + ['almacen_disponible'=>$disponible];
    }

    private function directorio_evidencias(): string
    {
        $config = new \config\generales();
        return _prefactura_evidencia_http::directorio(
            (string)$config->path_base, $config->path_evidencias_prefactura ?? null);
    }

    /** Descarga autorizada: los archivos privados nunca reciben una URL pública. */
    private function descargar_evidencia(): never
    {
        try {
            $sid=$this->entero($_GET['registro_id'] ?? null,'La solicitud');
            $eid=$this->entero($_GET['evidencia_id'] ?? null,'El adjunto');
            $archivo=isset($_GET['factura_id'])
                ?(new \gamboamartin\facturacion\models\_factura_revision($this->link,_prefactura_acceso::usuario_sesion()))->descargar(
                    $this->entero($_GET['factura_id'],'La factura'),$sid,$eid,$this->directorio_evidencias())
                :$this->validaciones()->descargar_evidencia($sid,$eid,$this->directorio_evidencias());
            $respuesta=\gamboamartin\facturacion\models\_prefactura_evidencia_http::respuesta($archivo,($_GET['vista_previa'] ?? '')==='1');
            $stream = fopen($archivo['ruta'],'rb');
            if ($stream === false) { throw new RuntimeException('El archivo no está disponible.',404); }
            while (ob_get_level() > 0) { ob_end_clean(); }
            header('Content-Type: '.$respuesta['content_type']);
            header('Content-Disposition: '.$respuesta['content_disposition']);
            header('Content-Length: '.(string)$archivo['tamano']);
            header('Cache-Control: private, no-store');
            header('X-Content-Type-Options: nosniff');
            header("Content-Security-Policy: sandbox; default-src 'none'; frame-ancestors 'self'");
            header('Referrer-Policy: no-referrer');
            header('X-Frame-Options: SAMEORIGIN');
            fpassthru($stream);fclose($stream);exit;
        } catch (Throwable $error) {
            $code=(int)$error->getCode();while (ob_get_level() > 0) { ob_end_clean(); }http_response_code(in_array($code,[403,404,409,422],true)?$code:500);
            header('Content-Type: text/plain; charset=utf-8');
            header('Cache-Control: private, no-store');
            header('X-Content-Type-Options: nosniff');
            exit($code===403?'No tienes acceso a este adjunto.':'No se pudo descargar la evidencia. Vuelve a abrir la revisión.');
        }
    }

    public function lista(bool $header = true, bool $ws = false): array|stdClass
    {
        return $this->leer('lista', function (): void {
            $filtros = array_intersect_key($_GET, array_flip(['q', 'estado', 'desde', 'hasta']));
            $this->prefactura_config['filtros'] = $filtros;
            $this->prefactura_config['resultado'] = $this->prefacturas->listar($filtros,
                $this->entero($_GET['pagina'] ?? '1', 'La página'),
                $this->entero($_GET['limite'] ?? '20', 'El tamaño de página'));
        });
    }

    public function alta(bool $header = true, bool $ws = false): array|stdClass
    {
        return $this->leer('alta', function (): void {
            $this->preparar_alta();
            $this->recuperar_captura('alta');
        });
    }

    private function preparar_alta(): void
    {
        $this->prefactura_config['catalogos'] = $this->prefacturas->catalogos();
        $this->prefactura_config['registro'] = ['estado' => 'borrador', 'revision' => 0,
            'cabecera' => ['fecha' => date('Y-m-d'), 'exportacion' => '01'],
            'partidas' => [], 'correos' => [], 'relaciones' => [], 'totales' => []];
    }

    /** La plantilla y el lector comparten la misma definición de columnas. */
    public function plantilla_pedido(bool $header = true, bool $ws = false): never
    {
        try {
            $this->exigir('plantilla_pedido');
            $this->exigir('alta');
            if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
                throw new RuntimeException('Descarga la plantilla desde Nueva prefactura.', 405);
            }
            $contenido = _prefactura_pedido_excel::plantilla();
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="plantilla-pedido.xlsx"');
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: private, no-store');
            header('Content-Length: '.strlen($contenido));
            exit($contenido);
        } catch (Throwable $error) {
            $resultado = $this->error($error);
            header('Content-Type: text/plain; charset=utf-8');
            exit($resultado['mensaje']);
        }
    }

    /** Precarga el editor. El alta definitiva conserva sus validaciones y permisos. */
    public function importar_pedido(bool $header = true, bool $ws = false): array
    {
        return $this->leer('importar_pedido', function (): void {
            $this->exigir('alta');
            $this->validar_post();
            $this->preparar_alta();
            $productos = $this->prefactura_config['catalogos']['com_producto'];
            $partidas = _prefactura_pedido_excel::leer($this->archivo_pedido(), $productos);
            $porId = array_column($productos, null, 'id');
            $campos = array_flip(['cat_sat_obj_imp_id', 'cat_sat_conf_imps_id', 'unidad', 'clave_sat']);
            foreach ($partidas as &$partida) {
                $partida += array_intersect_key($porId[$partida['com_producto_id']], $campos);
            }
            unset($partida);
            $this->prefactura_config['registro']['partidas'] = $partidas;
            $this->prefactura_config['pedido_importado'] = true;
        });
    }

    private function archivo_pedido(): string
    {
        $archivo = $_FILES['pedido'] ?? null;
        if (array_keys($_FILES) !== ['pedido'] || array_keys($_POST) !== ['csrf']
            || !is_array($archivo) || ($archivo['error'] ?? null) !== UPLOAD_ERR_OK
            || !is_string($archivo['tmp_name'] ?? null) || !is_uploaded_file($archivo['tmp_name'])) {
            throw new InvalidArgumentException('Selecciona un archivo de pedido en formato XLSX.');
        }
        if (!is_string($archivo['name'] ?? null) || !str_ends_with(strtolower($archivo['name']), '.xlsx')) {
            throw new InvalidArgumentException('Usa la plantilla de pedido en formato XLSX.');
        }
        return $archivo['tmp_name'];
    }

    public function modifica(bool $header = true, bool $ws = false): array|stdClass
    {
        return $this->leer_registro('modifica', true);
    }

    public function consulta(bool $header = true, bool $ws = false): array|stdClass
    {
        return $this->leer_registro('consulta', true);
    }

    public function alta_bd(bool $header = true, bool $ws = false): array|stdClass
    {
        return $this->escribir('alta_bd', fn(): array => $this->prefacturas->crear($this->datos()),
            'La prefactura se guardó. Puedes revisar su contenido antes de crear la factura.', $header, $ws);
    }

    public function modifica_bd(bool $header = true, bool $ws = false): array|stdClass
    {
        return $this->escribir('modifica_bd', fn(): array => $this->prefacturas->actualizar(
            $this->id(), $this->revision(), $this->datos()), 'Los cambios de la prefactura se guardaron.', $header, $ws);
    }

    public function anular(bool $header = true, bool $ws = false): array|stdClass
    {
        return $this->escribir('anular', fn(): array => $this->prefacturas->anular($this->id(), $this->revision()),
            'La prefactura quedó anulada; se conserva para consulta.', $header, $ws);
    }

    public function crear_factura(bool $header = true, bool $ws = false): array|stdClass
    {
        return $this->escribir('crear_factura', function (): array {
            $fecha = $_POST['fecha_factura'] ?? null;
            if (!is_string($fecha)) {
                throw new InvalidArgumentException('Revisa la fecha de la nueva factura.');
            }
            return $this->prefacturas->crear_factura($this->id(), $this->revision(), $fecha);
        }, 'La factura quedó creada y vinculada. Debes revisarla y timbrarla desde Factura.', $header, $ws);
    }

    public function vincular_factura(bool $header = true, bool $ws = false): array|stdClass
    {
        return $this->escribir('vincular_factura', fn(): array => $this->prefacturas->vincular_factura(
            $this->id(), $this->revision(), $this->entero($_POST['fc_factura_id'] ?? null, 'La factura')),
            'La factura existente quedó vinculada a esta prefactura.', $header, $ws);
    }

    public function configurar_folios(bool $header = true, bool $ws = false): array|stdClass
    {
        $servicio = new \gamboamartin\facturacion\models\_prefactura_folios($this->link, _prefactura_acceso::usuario_sesion());
        try {
            $this->exigir('configurar_folios');
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
                $csrf = $_POST['csrf'] ?? null;
                if (!is_string($csrf) || !hash_equals($this->prefactura_config['csrf'], $csrf)) {
                    throw new RuntimeException('La sesión del formulario cambió. Actualiza la pantalla antes de guardar.',403);
                }
                $this->prefactura_config['folios'] = $servicio->configurar($_POST['prefijo'] ?? null,
                    $_POST['inicial'] ?? null, $_POST['revision'] ?? null);
                if ($header && !$ws) {
                    $_SESSION['fc_prefactura_exito'] = 'La numeración quedó configurada para las nuevas prefacturas.';
                    header('Location: '.$this->url_prefactura('configurar_folios'),true,303);exit;
                }
                return ['ok'=>true];
            }
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') { throw new RuntimeException('Método no permitido.',405); }
            $this->prefactura_config['folios'] = $servicio->estado();
            return ['ok'=>true];
        } catch (Throwable $error) {
            try {$this->prefactura_config['folios'] = $servicio->estado();}catch(Throwable){}
            if ($error instanceof InvalidArgumentException && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
                foreach (['prefijo','inicial'] as $campo) {
                    if (is_string($_POST[$campo] ?? null)) { $this->prefactura_config['folios'][$campo] = $_POST[$campo]; }
                }
            }
            return $this->error($error);
        }
    }

    /** Solo renderiza el documento comercial guardado. No crea XML ni archivos fiscales. */
    public function genera_pdf(bool $header = true, bool $ws = false): array|stdClass
    {
        try {
            $this->exigir('genera_pdf');
            $registro = $this->prefacturas->obtener($this->id(), 'genera_pdf');
            ob_start();
            try {
                require __DIR__.'/../views/fc_prefactura/pdf.php';
                $html = (string)ob_get_contents();
            } finally {
                ob_end_clean();
            }
            $options = new Options();
            $options->setIsRemoteEnabled(false);
            $options->setIsPhpEnabled(false);
            $options->setIsJavascriptEnabled(false);
            $options->setChroot(realpath(__DIR__.'/../views/fc_prefactura'));
            $dompdf = new Dompdf($options);
            $dompdf->loadHtml($html, 'UTF-8');
            $dompdf->setPaper('letter');
            $dompdf->render();
            $pdf = $dompdf->output();
            if ($header && !$ws) {
                header('Content-Type: application/pdf');
                header('Content-Disposition: inline; filename="prefactura-'.$this->id().'.pdf"');
                header('Cache-Control: private, no-store');
                header('X-Content-Type-Options: nosniff');
                echo $pdf;
                exit;
            }
            return ['ok' => true, 'contenido_pdf' => $pdf];
        } catch (Throwable $error) {
            $resultado = $this->error($error);
            if ($header && !$ws) {
                if (($this->prefactura_config['permisos']['consulta'] ?? false) && $this->id_seguro() > 0) {
                    $_SESSION['fc_prefactura_error'] = $resultado['mensaje'];
                    header('Location: '.$this->url_prefactura('consulta', $this->id_seguro()), true, 303);
                    exit;
                }
                header('Content-Type: text/plain; charset=utf-8');
                exit($resultado['mensaje']);
            }
            return $resultado;
        }
    }

    private function configuracion(): array
    {
        if (!is_string($_SESSION['fc_prefactura_csrf'] ?? null)
            || !preg_match('/^[a-f0-9]{64}$/D', $_SESSION['fc_prefactura_csrf'])) {
            $_SESSION['fc_prefactura_csrf'] = bin2hex(random_bytes(32));
        }
        $exito = $_SESSION['fc_prefactura_exito'] ?? '';
        $error = $_SESSION['fc_prefactura_error'] ?? '';
        $retornoEvidencia = $_SESSION['fc_prefactura_retorno_evidencia'] ?? null;
        $this->retornoEvidencia = is_array($retornoEvidencia) ? $retornoEvidencia : null;
        unset($_SESSION['fc_prefactura_exito'], $_SESSION['fc_prefactura_error'], $_SESSION['fc_prefactura_retorno_evidencia']);
        $permisos = $this->prefacturas->permisos();
        $mostrarAvisos = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET'
            && !isset($_GET['evidencia_id']) && !in_array($this->accion, ['genera_pdf','enviar_validacion'], true)
            && (!empty($permisos['enviar_validacion']) || !empty($permisos['mis_validaciones']));
        $avisos = $mostrarAvisos ? _revision_factura_presentacion::avisos_usuario($this->link, (string)$this->session_id) : [];
        return ['csrf' => $_SESSION['fc_prefactura_csrf'], 'permisos' => $permisos, 'avisos' => $avisos,
            'urls' => [], 'registro' => [], 'catalogos' => [], 'filtros' => [], 'factura_q' => '',
            'permisos_factura' => (new _prefactura_acceso($this->link, _prefactura_acceso::usuario_sesion()))->permisos_factura(),
            'resultado' => ['registros' => [], 'total' => 0, 'pagina' => 1, 'paginas' => 1, 'limite' => 20],
            'error' => is_string($error) ? $error : '', 'exito' => is_string($exito) ? $exito : ''];
    }

    private function navegacion(): void
    {
        $secciones = new adm_seccion($this->link);
        $seccion = $secciones->seccion_by_descripcion('fc_prefactura');
        if (errores::$error || !is_object($seccion) || (int)($seccion->adm_menu_id ?? 0) <= 0) {
            throw new RuntimeException('No se pudo identificar el menú de prefacturas.');
        }
        $this->adm_menu_id = (int)$seccion->adm_menu_id;
        $menus = (new adm_menu($this->link))->menus_visibles_permitidos_full();
        $permitidas = $secciones->secciones_permitidas(adm_menu_id: $this->adm_menu_id);
        if (errores::$error || !is_array($menus) || !is_array($permitidas)) {
            throw new RuntimeException('No se pudo cargar la navegación permitida.');
        }
        $this->menu_permitido = $menus;
        $this->secciones_permitidas = $permitidas;
        foreach ($menus as $menu) {
            $menuId = (int)($menu['adm_menu_id'] ?? 0);
            if ($menuId <= 0 || !is_string($menu['adm_menu_titulo'] ?? null)) {
                throw new RuntimeException('La navegación contiene un menú inválido.');
            }
            $url = 'index.php?'.http_build_query(['seccion' => 'adm_session', 'accion' => 'inicio',
                'session_id' => $this->session_id, 'adm_menu_id' => $menuId], '', '&', PHP_QUERY_RFC3986);
            $this->menu_header .= '<li><a href="'.htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'">'
                .htmlspecialchars($menu['adm_menu_titulo'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</a></li>';
        }
        foreach (_prefactura_acceso::ACCIONES as $accion) {
            $this->prefactura_config['urls'][$accion] = $this->url_prefactura($accion);
        }
    }

    private function leer_registro(string $accion, bool $catalogos): array
    {
        return $this->leer($accion, function () use ($accion, $catalogos): void {
            $busqueda = $_GET['factura_q'] ?? '';
            if (!is_string($busqueda) || mb_strlen($busqueda) > 150) {
                throw new InvalidArgumentException('La búsqueda de facturas debe ser texto de hasta 150 caracteres.');
            }
            $this->prefactura_config['factura_q'] = $busqueda;
            $this->prefactura_config['registro'] = $this->prefacturas->obtener($this->id(), $accion);
            $this->prefactura_config['validacion_resumen'] = $this->validaciones()->resumen($this->id());
            if (($this->prefactura_config['registro']['estado'] ?? '') === 'borrador'
                && !empty($this->prefactura_config['validacion_resumen']['control_revision']['conocido'])
                && !empty($this->prefactura_config['permisos']['enviar_validacion'])) {
                $etapasCarga = $this->validaciones()->etapas_carga_prefactura($this->id());
                $this->prefactura_config['etapas_carga'] = $etapasCarga;
                $this->prefactura_config['evidencia_carga'] = _revision_factura_presentacion::carga_adjuntos($etapasCarga);
            }
            $this->prefactura_config['validacion_resumen']['orientacion'] = _revision_factura_presentacion::orientacion_prefactura(
                $this->prefactura_config['validacion_resumen'], $this->prefactura_config['registro'], $this->prefactura_config['permisos']);
            $this->prefactura_config['revision_factura_habilitada'] =
                \gamboamartin\facturacion\models\_factura_revision::disponible($this->link);
            if ($catalogos) {
                $this->prefactura_config['catalogos'] = $this->prefacturas->catalogos($busqueda);
            }
            if ($accion === 'modifica' && ($this->prefactura_config['registro']['estado'] ?? '') === 'borrador') {
                $this->recuperar_captura('modifica');
            } elseif ($accion === 'modifica') {
                unset($_SESSION['fc_prefactura_captura']);
            }
        });
    }

    private function leer(string $accion, callable $leer): array
    {
        try {
            $this->exigir($accion);
            $leer();
            return ['ok' => true];
        } catch (Throwable $error) {
            return $this->error($error);
        }
    }

    private function escribir(string $accion, callable $escribir, string $mensaje, bool $header, bool $ws): array
    {
        $capturaAutorizada = false;
        $capturaConservada = false;
        try {
            $this->exigir($accion);
            $this->validar_post();
            $capturaAutorizada = true;
            $registro = $escribir();
            $this->prefactura_config['registro'] = $registro;
            $this->prefactura_config['exito'] = $mensaje;
            if ($header && !$ws) {
                $_SESSION['fc_prefactura_exito'] = $mensaje;
                $destino = ($this->prefactura_config['permisos']['consulta'] ?? false) ? 'consulta' : 'lista';
                $id = $destino === 'consulta' ? (int)($registro['id'] ?? $this->id_seguro()) : null;
                header('Location: '.$this->url_prefactura($destino, $id), true, 303);
                exit;
            }
            return ['ok' => true, 'registro' => $registro, 'mensaje' => $mensaje];
        } catch (Throwable $error) {
            if ($capturaAutorizada && in_array($accion, ['alta_bd', 'modifica_bd'], true)
                && ($this->prefactura_config['permisos'][$accion] ?? false)) {
                try {
                    $datos = $this->datos();
                    $captura = $datos + ['id' => $this->id_seguro(),
                        'revision' => $_POST['revision'] ?? 0, 'estado' => 'borrador', 'totales' => []];
                    if (strlen(json_encode($captura, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE)) <= 2*1024*1024) {
                        $this->prefactura_config['registro'] = $captura;
                        $this->prefactura_config['catalogos'] = $this->prefacturas->catalogos();
                        $capturaConservada = true;
                    }
                } catch (Throwable) {
                    $this->prefactura_config['registro'] = [];
                }
            }
            if (!in_array($accion, ['alta_bd', 'modifica_bd'], true) && $this->id_seguro() > 0) {
                try {
                    $this->prefactura_config['registro'] = $this->prefacturas->obtener($this->id_seguro(), $accion);
                    $this->prefactura_config['catalogos'] = $this->prefacturas->catalogos();
                } catch (Throwable) {
                    $this->prefactura_config['registro'] = [];
                }
            }
            $resultado = $this->error($error);
            if ($header && !$ws) {
                $destino = match ($accion) {
                    'alta_bd' => 'alta', 'modifica_bd' => 'modifica', default => 'consulta',
                };
                if ($destino !== 'alta' && $this->id_seguro() <= 0) {
                    $destino = 'lista';
                }
                if (($this->prefactura_config['permisos'][$destino] ?? false) === true) {
                    $_SESSION['fc_prefactura_error'] = $resultado['mensaje'];
                    if ($capturaAutorizada && $capturaConservada && in_array($destino, ['alta', 'modifica'], true)) {
                        $_SESSION['fc_prefactura_captura'] = ['accion' => $destino, 'id' => $this->id_seguro(),
                            'registro' => $this->prefactura_config['registro'], 'expira' => time()+600];
                    }
                    header('Location: '.$this->url_prefactura($destino, $destino === 'alta' ? null : $this->id_seguro()), true, 303);
                    exit;
                }
                header('Content-Type: text/plain; charset=utf-8');
                exit($resultado['mensaje']);
            }
            return $resultado;
        }
    }

    private function validar_post(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            throw new RuntimeException('Esta operación requiere enviar el formulario.', 405);
        }
        $csrf = $_POST['csrf'] ?? null;
        if (!is_string($csrf) || !is_string($_SESSION['fc_prefactura_csrf'] ?? null)
            || !hash_equals($_SESSION['fc_prefactura_csrf'], $csrf)) {
            throw new RuntimeException('La sesión del formulario venció. Actualiza la pantalla.', 403);
        }
    }

    private function datos(): array
    {
        $esperadas = $_POST['pf_partidas_esperadas'] ?? null;
        if (($_POST['pf_form_completo'] ?? null) !== '1'
            || (!is_string($esperadas) && !is_int($esperadas))
            || !preg_match('/^(?:0|[1-9][0-9]{0,2})$/D', (string)$esperadas)
            || !is_array($_POST['partidas'] ?? []) || (int)$esperadas !== count($_POST['partidas'] ?? [])) {
            throw new InvalidArgumentException('La captura llegó incompleta. No se guardó ningún cambio. Revisa el tamaño del formulario antes de volver a enviarlo.');
        }
        $datos = [];
        foreach (['cabecera', 'partidas', 'correos', 'relaciones'] as $campo) {
            $valor = $_POST[$campo] ?? [];
            if (!is_array($valor)) {
                throw new InvalidArgumentException('Revisa la captura de '.$campo.'.');
            }
            $maximo = match ($campo) { 'partidas' => 500, 'correos' => 30, 'relaciones' => 100, default => 30 };
            if (count($valor) > $maximo) {
                throw new InvalidArgumentException('La captura de '.$campo.' excede el tamaño permitido.');
            }
            $datos[$campo] = $valor;
        }
        foreach ($datos['partidas'] as &$partida) {
            if (!is_array($partida)) {
                throw new InvalidArgumentException('Revisa los conceptos de la prefactura.');
            }
            foreach (['traslados', 'retenciones'] as $clase) {
                $marcador = '_manual_'.$clase;
                if (array_key_exists($marcador, $partida)) {
                    if ($partida[$marcador] !== '1') {
                        throw new InvalidArgumentException('Revisa la selección de impuestos.');
                    }
                    $partida[$clase] ??= [];
                    unset($partida[$marcador]);
                }
            }
        }
        unset($partida);
        return $datos;
    }

    private function recuperar_captura(string $accion): void
    {
        $captura = $_SESSION['fc_prefactura_captura'] ?? null;
        unset($_SESSION['fc_prefactura_captura']);
        if (is_array($captura) && ($captura['accion'] ?? '') === $accion
            && (int)($captura['id'] ?? -1) === $this->id_seguro()
            && (int)($captura['expira'] ?? 0) >= time() && is_array($captura['registro'] ?? null)) {
            if ($accion === 'modifica' && (int)($this->prefactura_config['registro']['revision'] ?? -1)
                !== (int)($captura['registro']['revision'] ?? -2)) {
                return;
            }
            $this->prefactura_config['registro'] = $captura['registro'];
        }
    }

    private function exigir(string $accion): void
    {
        (new _prefactura_acceso($this->link, _prefactura_acceso::usuario_sesion()))->exigir($accion);
        $this->prefactura_config['permisos'] = $this->prefacturas->permisos();
    }

    private function id(): int
    {
        return $this->entero($_GET['registro_id'] ?? null, 'El identificador de prefactura');
    }

    private function id_seguro(): int
    {
        try {
            return $this->id();
        } catch (Throwable) {
            return 0;
        }
    }

    private function revision(): int
    {
        return $this->entero($_POST['revision'] ?? null, 'La revisión de prefactura');
    }

    private function entero(mixed $valor, string $nombre): int
    {
        if ((!is_int($valor) && !is_string($valor)) || !preg_match('/^[1-9][0-9]*$/D', (string)$valor)
            || filter_var($valor, FILTER_VALIDATE_INT) === false) {
            throw new InvalidArgumentException($nombre.' debe ser un entero positivo.');
        }
        return (int)$valor;
    }

    private function error(Throwable $error): array
    {
        $conocido = ($error instanceof InvalidArgumentException || $error instanceof RuntimeException)
            && !$error instanceof \PDOException;
        $mensaje = $conocido ? $error->getMessage() : 'No se pudo completar la operación de prefactura.';
        $codigo = in_array($error->getCode(), [403,404,405,409,413], true) ? $error->getCode() : ($conocido ? 422 : 500);
        http_response_code($codigo);
        $this->prefactura_config['error'] = $mensaje;
        return ['ok' => false, 'mensaje' => $mensaje];
    }
}
