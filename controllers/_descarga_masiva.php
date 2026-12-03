<?php
declare(strict_types=1);
namespace gamboamartin\facturacion\controllers;

use gamboamartin\errores\errores;
use gamboamartin\facturacion\models\{_descarga_documentos,_descarga_lote,_transacciones_fc};
use InvalidArgumentException;
use PDO;
use RuntimeException;
use stdClass;
use Throwable;

/** Una sola acción y política para los tres controladores fiscales. */
trait _descarga_masiva
{
    public array $descarga_masiva_config = [];
    private ?array $descarga_permisos = null;
    private array $descarga_pdf_modelos = [];

    private function permisos_descarga(): array
    {
        if ($this->descarga_permisos !== null) return $this->descarga_permisos;
        $usuario = filter_var($_SESSION['usuario_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$usuario || $usuario < 1) return $this->descarga_permisos=[];
        $q = $this->link->prepare("SELECT a.descripcion FROM adm_usuario u
            JOIN adm_grupo g ON g.id=u.adm_grupo_id JOIN adm_accion_grupo p ON p.adm_grupo_id=g.id
            JOIN adm_accion a ON a.id=p.adm_accion_id JOIN adm_seccion s ON s.id=a.adm_seccion_id
            WHERE u.id=? AND s.descripcion=? AND u.status='activo' AND g.status='activo'
            AND p.status='activo' AND a.status='activo' AND s.status='activo' AND a.seguridad='activo'
            AND a.descripcion IN ('lista','descarga_masiva','descarga_xml','genera_pdf')");
        $q->execute([$usuario,$this->tabla]);
        return $this->descarga_permisos=array_fill_keys($q->fetchAll(PDO::FETCH_COLUMN), true);
    }

    private function puede_descarga(string $seccion, string $modo): bool
    {
        if ($seccion !== $this->tabla) return false;
        $p = $this->permisos_descarga();
        return isset($p['lista'],$p['descarga_masiva']) && match ($modo) {
            'xml'=>isset($p['descarga_xml']), 'pdf'=>isset($p['genera_pdf']),
            'ambos'=>isset($p['descarga_xml'],$p['genera_pdf']), default=>false,
        };
    }

    private function inicializa_descarga_masiva(): void
    {
        if (($this->accion ?? '') !== 'lista' || !in_array($this->tabla,
            ['fc_factura','fc_nota_credito','fc_complemento_pago'], true)) return;
        try {
            $formatos = array_values(array_filter(['xml','pdf','ambos'], fn($modo)=>$this->puede_descarga($this->tabla,$modo)));
            if (!$formatos) return;
            if (empty($_SESSION['descarga_masiva_csrf']) || !is_string($_SESSION['descarga_masiva_csrf'])) {
                $_SESSION['descarga_masiva_csrf']=bin2hex(random_bytes(32));
            }
            $parametros=['seccion'=>$this->tabla,'accion'=>'descarga_masiva','header'=>0,'ws'=>1];
            foreach (['session_id','adm_menu_id'] as $key) {
                if (is_scalar($_GET[$key] ?? null)) $parametros[$key]=(string)$_GET[$key];
            }
            $this->descarga_masiva_config=['url'=>'index.php?'.http_build_query($parametros),
                'csrf'=>$_SESSION['descarga_masiva_csrf'],'formatos'=>$formatos,'limite'=>_descarga_lote::MAXIMO];
        } catch (Throwable) { $this->descarga_masiva_config=[]; }
    }

    /** Inicializa únicamente los modelos que requiere la representación actual del PDF. */
    private function modelos_pdf_descarga(): void
    {
        if ($this->descarga_pdf_modelos) return;
        $sufijo=match($this->tabla) {'fc_factura'=>'','fc_nota_credito'=>'_nc','fc_complemento_pago'=>'_cp',
            default=>throw new InvalidArgumentException('El módulo no admite descargas.')};
        $nombres=['modelo_partida'=>'fc_partida'.$sufijo,'modelo_predial'=>'fc_cuenta_predial'.$sufijo,
            'modelo_relacion'=>'fc_relacion'.$sufijo,'modelo_relacionada'=>$this->tabla.'_relacionada',
            'modelo_retencion'=>'fc_retenido'.$sufijo,'modelo_sello'=>'fc_cfdi_sellado'.$sufijo,
            'modelo_traslado'=>'fc_traslado'.$sufijo,'modelo_uuid_ext'=>$sufijo===''?'fc_uuid_fc':'fc_uuid'.$sufijo];
        foreach ($nombres as $key=>$nombre) {
            $clase='gamboamartin\\facturacion\\models\\'.$nombre;
            $this->descarga_pdf_modelos[$key]=new $clase($this->link);
        }
    }

    private function pdf_descarga(int $id, $documentos, ?string $directorio): mixed
    {
        $this->modelos_pdf_descarga();
        if ($directorio===null || !is_dir($directorio)) throw new RuntimeException('No se pudo preparar el PDF.');
        $render=(new _doctos())->renderizador_pdf($this->tabla)->con_salida_temporal(
            static function(string $contenido)use($directorio):string {
                $ruta=$directorio.'/.render-'.bin2hex(random_bytes(16)).'.pdf';
                $f=fopen($ruta,'x+b'); if ($f===false) throw new RuntimeException('No se pudo reservar el PDF.');
                try {
                    chmod($ruta,0600);
                    for ($offset=0,$total=strlen($contenido);$offset<$total;$offset+=$n) {
                        $n=fwrite($f,substr($contenido,$offset,1048576));
                        if ($n===false || $n===0) throw new RuntimeException('No se pudo guardar el PDF completo.');
                    }
                    if (!fflush($f)) throw new RuntimeException('No se pudo guardar el PDF completo.');
                } catch (Throwable $e) { fclose($f); unlink($ruta); throw $e; }
                fclose($f); return $ruta;
            });
        $modelos=$this->descarga_pdf_modelos;
        $modelos['modelo_sellado']=$modelos['modelo_sello']; unset($modelos['modelo_sello']);
        $argumentos=['descarga'=>false,'guarda'=>false,'link'=>$this->link,'modelo_documento'=>$documentos,
            'modelo_entidad'=>$this->modelo,'registro_id'=>$id]+$modelos;
        return $render->pdf(...$argumentos);
    }

    private function datos_peticion_descarga(): array
    {
        $tipo=$_SERVER['CONTENT_TYPE'] ?? '';
        if (str_starts_with(strtolower($tipo),'application/json')) {
            $f=fopen('php://input','rb');
            try { $cuerpo=stream_get_contents($f,65537); } finally { fclose($f); }
            if (!is_string($cuerpo) || strlen($cuerpo)>65536) throw new InvalidArgumentException('La solicitud es demasiado grande.');
            try { $datos=json_decode($cuerpo,true,16,JSON_THROW_ON_ERROR); }
            catch (Throwable) { throw new InvalidArgumentException('La solicitud no es válida.'); }
            if (!is_array($datos) || array_is_list($datos)) throw new InvalidArgumentException('La solicitud no es válida.');
            return $datos;
        }
        return $_POST;
    }

    private function zip_descarga(array $archivo, int $nivel): never
    {
        if (!isset($archivo['ruta'],$archivo['nombre'])) throw new RuntimeException('La descarga está ocupada. Inténtalo nuevamente.');
        $f=@fopen($archivo['ruta'],'rb');
        if ($f===false) throw new RuntimeException('La descarga ya no está disponible.');
        try {
            while (ob_get_level()>$nivel) ob_end_clean();
            header('Content-Type: application/zip');
            header('Content-Disposition: attachment; filename="'.$archivo['nombre'].'"');
            header('Content-Length: '.fstat($f)['size']);
            header('Cache-Control: no-store, private'); header('X-Content-Type-Options: nosniff');
            header('Referrer-Policy: no-referrer');
            while (!feof($f)) { $trozo=fread($f,1048576); if ($trozo===false) break; echo $trozo; }
        } finally { fclose($f); }
        exit;
    }

    public function descarga_masiva(bool $header, bool $ws=false): array|stdClass
    {
        $nivel=ob_get_level(); ob_start();
        $codigo=200;
        try {
            if (!$this->modelo instanceof _transacciones_fc || !in_array($this->tabla,
                ['fc_factura','fc_nota_credito','fc_complemento_pago'],true)) throw new InvalidArgumentException('El módulo no admite descargas.');
            $p=$this->permisos_descarga();
            if (!isset($p['lista'],$p['descarga_masiva'])) {
                $codigo=403; throw new RuntimeException('No tienes permiso para la descarga masiva.');
            }
            $metodo=$_SERVER['REQUEST_METHOD'] ?? 'GET';
            if (!in_array($metodo,['GET','POST'],true)) { $codigo=405; throw new RuntimeException('Método no permitido.'); }
            $datos=$metodo==='POST'?$this->datos_peticion_descarga():$_GET;
            $op=$datos['op'] ?? '';
            if (!is_string($op) || !in_array($op,$metodo==='POST'?['iniciar','procesar','cancelar']:['estado','descargar'],true)) {
                $codigo=405; throw new InvalidArgumentException('La operación no está permitida con este método.');
            }
            if ($op==='procesar') {
                // El bootstrap histórico usa límites ilimitados; cada unidad del lote sí está acotada.
                set_time_limit(45);
                ini_set('memory_limit','512M');
            }
            if ($metodo==='POST' && (!is_string($datos['csrf'] ?? null)
                || !is_string($_SESSION['descarga_masiva_csrf'] ?? null) || $_SESSION['descarga_masiva_csrf']===''
                || !hash_equals($_SESSION['descarga_masiva_csrf'],$datos['csrf']))) {
                $codigo=403; throw new RuntimeException('Tu sesión cambió. Recarga la lista antes de continuar.');
            }
            $general=new \config\generales();
            $base=realpath($general->path_base);
            if ($base===false) throw new RuntimeException('No se pudo preparar la descarga.');
            $clase='gamboamartin\\facturacion\\models\\'.$this->tabla.'_documento';
            $documentos=new $clase($this->link);
            $adaptador=new _descarga_documentos($this->modelo,$documentos,
                fn(int $id,?string $dir=null)=>$this->pdf_descarga($id,$documentos,$dir), $base.'/archivos', $this->datatable['filtro'] ?? []);
            $usuario=(int)$_SESSION['usuario_id'];
            if (isset($_GET['session_id']) && !is_string($_GET['session_id']) && !is_int($_GET['session_id'])) {
                throw new InvalidArgumentException('El identificador de sesión no es válido.');
            }
            $huella=session_id().'|'.(string)($_GET['session_id'] ?? '');
            $motor=new _descarga_lote(sys_get_temp_dir().'/ivitec-descargas-'.substr(hash('sha256',$base),0,20),
                $usuario,$this->tabla,function($s,$m)use(&$codigo):bool {
                    $permiso=$this->puede_descarga($s,$m); if (!$permiso) $codigo=403; return $permiso;
                },
                fn($id,$modo,$dir=null)=>$adaptador->resolver($id,$modo,$dir),[$base.'/archivos'],$huella);
            $token=$datos['token'] ?? '';
            if (!is_string($token)) throw new InvalidArgumentException('El identificador de descarga no es válido.');
            if ($op==='iniciar') {
                $modo=$datos['modo'] ?? '';
                if (!is_string($modo) || !$this->puede_descarga($this->tabla,$modo)) {
                    $codigo=403; throw new RuntimeException('No tienes permiso para el formato solicitado.');
                }
                $seleccion=$datos['seleccion'] ?? '';
                if ($seleccion==='filtrados' && is_array($datos['filtros'] ?? null)) $ids=$adaptador->seleccionar($datos['filtros']);
                elseif ($seleccion==='manual' && is_array($datos['ids'] ?? null)) $ids=$adaptador->validar_seleccion($datos['ids']);
                else throw new InvalidArgumentException('Selecciona los comprobantes que necesitas descargar.');
                $trabajo=$motor->iniciar($ids,$modo);
            } else {
                // Calentar metadatos antes de liberar la sesión: las peticiones largas no bloquean otras pantallas.
                if ($op==='procesar') {
                    $estado=$motor->estado($token);
                    if (isset($estado['modo']) && $estado['modo']!=='xml'
                        && in_array($estado['estado'],['pendiente','procesando'],true)) $this->modelos_pdf_descarga();
                }
                if (in_array($op,['procesar','descargar'],true) && session_status()===PHP_SESSION_ACTIVE) session_write_close();
                if ($op==='descargar') $this->zip_descarga($motor->descargar($token),$nivel);
                $trabajo=match($op) {'estado'=>$motor->estado($token),'procesar'=>$motor->procesar($token),
                    'cancelar'=>$motor->cancelar($token)};
            }
            $respuesta=['ok'=>true,'trabajo'=>$trabajo];
        } catch (InvalidArgumentException $e) {
            $codigo=$codigo===200?422:$codigo;
            $respuesta=['ok'=>false,'error'=>$e->getMessage(),'codigo'=>'DATOS_NO_VALIDOS'];
        } catch (Throwable $e) {
            if ($codigo===200) $codigo=409;
            $respuesta=['ok'=>false,'error'=>$codigo===403?$e->getMessage():
                'No se pudo completar esta operación. Consulta el progreso o vuelve a intentarlo.',
                'codigo'=>$codigo===403?'SIN_PERMISO':'DESCARGA_NO_DISPONIBLE'];
        } finally {
            errores::$error=false;
            while (ob_get_level()>$nivel) ob_end_clean();
        }
        if (!$header && !$ws) { http_response_code($codigo); return $respuesta; }
        http_response_code($codigo); header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store, private');
        echo json_encode($respuesta,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE); exit;
    }
}
