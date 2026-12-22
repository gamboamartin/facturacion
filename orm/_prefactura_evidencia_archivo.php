<?php
declare(strict_types=1);
namespace gamboamartin\facturacion\models;
use Closure;
use InvalidArgumentException;
use RuntimeException;
use ZipArchive;

/** Archivos opacos fuera del directorio web; nunca interpreta documentos ni extrae contenedores. */
final class _prefactura_evidencia_archivo
{
    public const MAX_ARCHIVOS = 20;
    public const MAX_BYTES = 20971520;
    public const MAX_BYTES_LOTE = 52428800;
    public const EXTENSIONES = ['jpg','jpeg','png','webp','pdf','doc','docx','xls','xlsx','eml','msg'];
    private readonly string $root;
    public function __construct(string $root, private readonly ?Closure $comprobarUpload = null, private readonly ?Closure $moverUpload = null,
        private readonly bool $aceptaVideoPrivado = false)
    {
        $real=realpath($root);
        if($real===false || !is_dir($real) || is_link($root) || $real!==rtrim($root,'/') || !is_writable($real)) {
            throw new RuntimeException('El almacén privado de evidencias no está disponible. Contacta al administrador.');
        }
        $this->root=$real;
    }
    public static function nombre(mixed $nombre): string
    {
        if(!is_string($nombre)||!mb_check_encoding($nombre,'UTF-8')||mb_strlen($nombre)>200||trim($nombre)===''||preg_match('/[\p{Cc}\p{Cf}\/\\\\]/u',$nombre)||$nombre!==basename($nombre)) {
            throw new InvalidArgumentException('El nombre del archivo no es válido.',422);
        }
        $nombre=trim($nombre);
        if(in_array($nombre,['.','..'],true))throw new InvalidArgumentException('El nombre del archivo no es válido.',422);
        return $nombre;
    }
    public function validar(array $archivo): array
    {
        if(($archivo['error']??null)!==UPLOAD_ERR_OK)throw new InvalidArgumentException('No se recibió el archivo completo. Vuelve a seleccionarlo.',422);
        $nombre=self::nombre($archivo['name']??null);$ruta=$archivo['tmp_name']??null;
        if(!is_string($ruta)||!(($this->comprobarUpload??is_uploaded_file(...))($ruta))||!is_file($ruta)||is_link($ruta))throw new InvalidArgumentException('Selecciona un archivo recibido por el formulario.',422);
        $tamano=filesize($ruta);
        if($tamano===false||$tamano<1||$tamano>self::MAX_BYTES||(int)($archivo['size']??-1)!==$tamano)throw new InvalidArgumentException('Cada evidencia debe pesar entre 1 byte y 20 MB.',422);
        $ext=strtolower(pathinfo($nombre,PATHINFO_EXTENSION));
        if ($ext === 'mp4' && $this->aceptaVideoPrivado && $this->comprobarUpload !== null && $this->moverUpload !== null) {
            return $this->validar_video_privado($ruta, $nombre, $tamano);
        }
        if(!in_array($ext,self::EXTENSIONES,true))throw new InvalidArgumentException('Usa fotos JPG, PNG o WebP, PDF, Word, Excel o correos EML/MSG.',422);
        $mime=(new \finfo(FILEINFO_MIME_TYPE))->file($ruta);
        $head=file_get_contents($ruta,false,null,0,32);
        $valido=false;$tipo='application/octet-stream';
        if(in_array($ext,['jpg','jpeg','png','webp'],true)){
            $foto=@getimagesize($ruta);$tipos=['jpg'=>IMAGETYPE_JPEG,'jpeg'=>IMAGETYPE_JPEG,'png'=>IMAGETYPE_PNG,'webp'=>IMAGETYPE_WEBP];
            $valido=is_array($foto)&&($foto[2]??null)===$tipos[$ext]&&in_array($mime,['image/jpeg','image/png','image/webp'],true);
            $tipo=['jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp'][$ext];
        }elseif($ext==='pdf'){
            $valido=str_starts_with((string)$head,'%PDF-')&&$mime==='application/pdf';$tipo='application/pdf';
        }elseif(in_array($ext,['docx','xlsx'],true)){
            $this->office($ruta,$ext);$valido=in_array($mime,['application/zip','application/octet-stream','application/vnd.openxmlformats-officedocument.wordprocessingml.document','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],true);
            $tipo=$ext==='docx'?'application/vnd.openxmlformats-officedocument.wordprocessingml.document':'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
        }elseif(in_array($ext,['doc','xls','msg'],true)){
            $contenido=file_get_contents($ruta);
            $marcas=['doc'=>['WordDocument'],'xls'=>['Workbook','Book'],'msg'=>['__properties_version1.0']];
            $valido=str_starts_with((string)$head,"\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1")&&in_array($mime,['application/msword','application/vnd.ms-excel','application/vnd.ms-outlook','application/x-ole-storage','application/CDFV2','application/octet-stream'],true);
            $encontrada=false;foreach($marcas[$ext]as$marca)if(str_contains($contenido,mb_convert_encoding($marca,'UTF-16LE','UTF-8')))$encontrada=true;
            if(stripos($contenido,'VBA')!==false||stripos($contenido,mb_convert_encoding('VBA','UTF-16LE','UTF-8'))!==false)throw new InvalidArgumentException('Guarda el documento sin macros antes de adjuntarlo.',422);
            $valido=$valido&&$encontrada;$tipo=['doc'=>'application/msword','xls'=>'application/vnd.ms-excel','msg'=>'application/vnd.ms-outlook'][$ext];
        }elseif($ext==='eml'){
            $contenido=file_get_contents($ruta);$cabecera=preg_split('/\r?\n\r?\n/',$contenido,2)[0];
            $valido=mb_check_encoding($cabecera,'UTF-8')&&!str_contains($contenido,"\0")&&in_array($mime,['message/rfc822','text/plain','application/octet-stream'],true)
                &&preg_match('/^(?:From|To|Date|Subject|Message-ID):[^\r\n]+/mi',$cabecera)===1&&preg_match_all('/^(?:From|To|Date|Subject|Message-ID):[^\r\n]+/mi',$cabecera)>=2;
            $tipo='message/rfc822';
        }
        if(!$valido)throw new InvalidArgumentException('El contenido del archivo no corresponde a su extensión. Revisa el documento.',422);
        return ['nombre_original'=>$nombre,'extension'=>$ext,'mime'=>$tipo,'tamano'=>$tamano,'sha256'=>hash_file('sha256',$ruta),'tmp_name'=>$ruta];
    }
    private function validar_video_privado(string $ruta, string $nombre, int $tamano): array
    {
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($ruta);
        $cabecera = file_get_contents($ruta, false, null, 0, 12);
        if ($mime !== 'video/mp4' || !is_string($cabecera) || substr($cabecera, 4, 4) !== 'ftyp') {
            throw new InvalidArgumentException('El respaldo de Medición no contiene un video MP4 válido.', 422);
        }
        return ['nombre_original' => $nombre, 'extension' => 'mp4', 'mime' => $mime,
            'tamano' => $tamano, 'sha256' => hash_file('sha256', $ruta), 'tmp_name' => $ruta];
    }
    private function office(string $ruta,string $ext): void
    {
        if(!class_exists(ZipArchive::class))throw new RuntimeException('El servidor necesita soporte ZIP para recibir Word y Excel.');
        $zip=new ZipArchive();if($zip->open($ruta,ZipArchive::RDONLY)!==true)throw new InvalidArgumentException('El documento de Office no es válido.',422);
        try{
            if($zip->numFiles>2000)throw new InvalidArgumentException('El documento contiene demasiados elementos.',422);
            $total=0;$names=[];
            for($i=0;$i<$zip->numFiles;$i++){
                $s=$zip->statIndex($i);if(!$s)throw new InvalidArgumentException('No se pudo revisar el documento.',422);
                $name=$s['name'];$names[$name]=true;$total+=(int)$s['size'];
                if($total>104857600||(int)$s['size']>52428800||($s['encryption_method']??0)!==0||str_contains($name,'..')||str_starts_with($name,'/')||str_contains($name,'\\')||preg_match('/(?:vbaProject|\.exe$|\.js$|\.vbs$|embeddings\/|activeX\/)/i',$name))throw new InvalidArgumentException('Usa un documento de Office sin macros, ejecutables, cifrado ni objetos incrustados.',422);
            }
            $main=$ext==='docx'?'word/document.xml':'xl/workbook.xml';
            if(!isset($names['[Content_Types].xml'],$names['_rels/.rels'],$names[$main]))throw new InvalidArgumentException('El archivo no corresponde al tipo de Office seleccionado.',422);
            $stat=$zip->statName('[Content_Types].xml');
            if(!$stat||(int)$stat['size']>262144)throw new InvalidArgumentException('La definición del documento de Office es demasiado grande.',422);
            $types=$zip->getFromName('[Content_Types].xml',262144);
            if(!is_string($types)||preg_match('/macroEnabled|vbaProject|activeX/i',$types))throw new InvalidArgumentException('Usa un documento de Office sin macros.',422);
        }finally{$zip->close();}
    }
    public function guardar(array $validado): string
    {
        $clave=bin2hex(random_bytes(32));$destino=$this->ruta($clave,false);
        $mover=$this->moverUpload??move_uploaded_file(...);
        if(!$mover($validado['tmp_name'],$destino))throw new RuntimeException('No se pudo guardar la evidencia. Vuelve a intentarlo.');
        try{
            if(!chmod($destino,0600)||filesize($destino)!==$validado['tamano']||!hash_equals($validado['sha256'],(string)hash_file('sha256',$destino)))throw new RuntimeException('No se confirmó la integridad de la evidencia.');
            $handle=fopen($destino,'r+b');if($handle===false)throw new RuntimeException('No se pudo confirmar el archivo privado.');
            try{if(!fsync($handle))throw new RuntimeException('No se pudo sincronizar el archivo privado.');}finally{fclose($handle);}
        }catch(\Throwable$e){if(is_file($destino)&&!is_link($destino))unlink($destino);throw$e;}
        return $clave;
    }
    public function ruta(string $clave,bool $existe=true): string
    {
        if(!preg_match('/^[a-f0-9]{64}$/D',$clave))throw new RuntimeException('La evidencia no está disponible.');
        $ruta=$this->root.'/'.$clave;
        if(is_link($ruta)||($existe&&(!is_file($ruta)||realpath($ruta)!==$ruta))||(!$existe&&file_exists($ruta)))throw new RuntimeException('La evidencia no está disponible.');
        return $ruta;
    }
    /** Sólo para compensar altas fallidas; retirar una evidencia conserva el original para auditoría. */
    public function compensar(string $clave): void
    {
        $ruta=$this->ruta($clave);if(!unlink($ruta))throw new RuntimeException('No se pudo retirar un archivo de una operación fallida.');
    }
}
