<?php
declare(strict_types=1);
namespace gamboamartin\facturacion\models;

use InvalidArgumentException;
use RuntimeException;

/** Traduce exclusivamente configuración local y multipart; las reglas viven en el servicio. */
final class _prefactura_evidencia_http
{
    private const MARGEN_MULTIPART = 65536;

    public static function limites_carga(int $archivoPhp, int $postPhp, int $archivosPhp): array
    {
        $archivos = max(0, min(_prefactura_evidencia_archivo::MAX_ARCHIVOS, $archivosPhp));
        $archivo = $archivoPhp > 0 ? min(_prefactura_evidencia_archivo::MAX_BYTES, $archivoPhp)
            : _prefactura_evidencia_archivo::MAX_BYTES;
        $lotePhp = $postPhp > 0 ? max(0, $postPhp - self::MARGEN_MULTIPART)
            : _prefactura_evidencia_archivo::MAX_BYTES_LOTE;
        $lote = min(_prefactura_evidencia_archivo::MAX_BYTES_LOTE, $lotePhp, $archivos * $archivo);

        return ['archivo_bytes'=>min($archivo, $lote), 'lote_bytes'=>$lote,
            'archivos_por_envio'=>$lote > 0 ? $archivos : 0];
    }

    public static function archivos(array $files): array
    {
        $file=$files['evidencias']??null;
        if(!is_array($file)||array_diff(['name','type','tmp_name','error','size'],array_keys($file))) {
            throw new InvalidArgumentException('Selecciona al menos un archivo para adjuntar.',422);
        }
        $names=$file['name'];
        if(!is_array($names)||!array_is_list($names)||count($names)<1||count($names)>20) {
            throw new InvalidArgumentException('Puedes enviar entre uno y veinte archivos a la vez.',422);
        }
        foreach(['type','tmp_name','error','size']as$key) {
            if(!is_array($file[$key])||array_keys($file[$key])!==array_keys($names)) {
                throw new InvalidArgumentException('La carga no llegó completa. Selecciona los archivos de nuevo.',422);
            }
        }
        $out=[];
        foreach($names as$i=>$name) {
            if(!is_string($name)||!is_string($file['tmp_name'][$i])||!is_string($file['type'][$i])
                ||!is_int($file['error'][$i])||!is_int($file['size'][$i])) {
                throw new InvalidArgumentException('Uno de los archivos no tiene un formato válido.',422);
            }
            if($file['error'][$i]!==UPLOAD_ERR_OK) {
                $message=in_array($file['error'][$i],[UPLOAD_ERR_INI_SIZE,UPLOAD_ERR_FORM_SIZE],true)
                    ?'El archivo supera el tamaño permitido. Selecciona uno más pequeño.'
                    :'No se completó la carga. Selecciona los archivos de nuevo.';
                throw new InvalidArgumentException($message,422);
            }
            $out[]=['name'=>$name,'type'=>$file['type'][$i],'tmp_name'=>$file['tmp_name'][$i],
                'error'=>$file['error'][$i],'size'=>$file['size'][$i]];
        }
        return $out;
    }

    /** Archivos del envío comercial, agrupados por etapa y tipo de documento. */
    public static function archivos_envio(array $files, ?int $esperados = null): array
    {
        $file = $files['evidencias'] ?? null;
        $out = [];
        if ($file !== null) {
            self::exigir_envio(is_array($file) && array_diff(array_keys($file),
                ['name','type','tmp_name','error','size','full_path']) === []);
            unset($file['full_path']);
            self::exigir_envio(count($file) === 5);
            $columnas = $file;
            self::validar_grupos($columnas);
            foreach ($columnas['name'] as $etapa => $tipos) {
                self::exigir_envio(preg_match('/^[A-Z0-9][A-Z0-9_-]{0,31}$/D', (string)$etapa) === 1);
                $datosEtapa = array_map(static fn(array $columna) => $columna[$etapa], $columnas);
                self::validar_grupos($datosEtapa);
                foreach ($tipos as $codigo => $nombres) {
                    self::exigir_envio($codigo === '_general' || preg_match('/^[A-Z0-9][A-Z0-9_-]{0,31}$/D', (string)$codigo) === 1);
                    $datosTipo = array_map(static fn(array $columna) => $columna[$codigo], $datosEtapa);
                    self::validar_grupos($datosTipo);
                    self::exigir_envio(array_is_list($nombres));
                    $indices = array_keys(array_filter($datosTipo['error'], static fn($error) => $error !== UPLOAD_ERR_NO_FILE));
                    if ($indices === []) {
                        continue;
                    }
                    $lote = array_map(static fn(array $columna): array =>
                        array_values(array_intersect_key($columna, array_flip($indices))), $datosTipo);
                    foreach (self::archivos(['evidencias'=>$lote]) as $archivo) {
                        $out[] = ['etapa'=>(string)$etapa, 'documento_codigo'=>$codigo === '_general' ? null : (string)$codigo, 'archivo'=>$archivo];
                    }
                }
            }
        }
        if (count($out) > _prefactura_evidencia_archivo::MAX_ARCHIVOS) {
            throw new InvalidArgumentException('Puedes enviar hasta veinte archivos a la vez.', 422);
        }
        self::exigir_envio($esperados === null || $esperados === count($out));
        return $out;
    }

    private static function validar_grupos(array $columnas): void
    {
        $nombres = $columnas['name'];
        foreach ($columnas as $columna) {
            self::exigir_envio(is_array($nombres) && is_array($columna) && array_keys($columna) === array_keys($nombres));
        }
    }

    private static function exigir_envio(bool $completo): void
    {
        if (!$completo) {
            throw new InvalidArgumentException('La carga no llegó completa. Selecciona los archivos de nuevo.', 422);
        }
    }

    public static function directorio(string $pathBase,mixed $configurado=null):string
    {
        $base=realpath($pathBase);
        if($base===false||!is_dir($base))throw new RuntimeException('No se pudo identificar la interfaz.');
        $ruta=$configurado??('/var/lib/facturacion/'.substr(hash('sha256',$base),0,16).'/evidencias');
        if(!is_string($ruta)||!str_starts_with($ruta,'/')||str_contains($ruta,"\0")) {
            throw new RuntimeException('El directorio de evidencias debe ser una ruta privada absoluta.');
        }
        $real=realpath($ruta);
        if($real===false||!is_dir($real)||$real===$base||str_starts_with($real,$base.'/')) {
            throw new RuntimeException('El almacenamiento privado de evidencias no está disponible. Contacta al administrador.');
        }
        return $real;
    }

    /** Solo formatos pasivos conocidos pueden abrirse dentro del visor privado. */
    public static function respuesta(array $archivo,bool $solicitarVista):array
    {
        $mime=$archivo['mime']??'';
        $vista=$solicitarVista&&in_array($mime,['application/pdf','image/jpeg','image/png','image/webp'],true);
        $disposicion=self::disposicion((string)($archivo['nombre']??'evidencia'));
        return ['vista_previa'=>$vista,'content_type'=>$vista?$mime:'application/octet-stream',
            'content_disposition'=>$vista?'inline'.substr($disposicion,strlen('attachment')):$disposicion];
    }

    public static function disposicion(string $nombre):string
    {
        $nombre=str_replace(["\r","\n","\0"],'',$nombre);
        $ascii=preg_replace('/[^a-zA-Z0-9._ -]/','_',basename($nombre));
        return 'attachment; filename="'.($ascii?:'evidencia').'"; filename*=UTF-8\'\''.rawurlencode($nombre);
    }
}
