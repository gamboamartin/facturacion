<?php
declare(strict_types=1);
namespace gamboamartin\facturacion\models;

use RuntimeException;

/** Diario privado durable. PREPARADO se conserva si la confirmación SQL queda incierta. */
final class _seguridad_auditoria
{
    private readonly string $root;
    public function __construct(string $root)
    {
        $real=realpath($root);
        if($real===false||!is_dir($real)||is_link($root)||$real!==rtrim($root,'/')||!is_writable($real)||(fileperms($real)&0077)!==0)throw new RuntimeException('La auditoría privada de seguridad no está disponible. Contacta al administrador.');
        $this->root=$real;
    }
    public static function directorio(object $config):string
    {
        $base=realpath((string)($config->path_base??''));if($base===false)throw new RuntimeException('No se pudo identificar la interfaz de seguridad.');
        $ruta=$config->path_auditoria_seguridad??('/var/lib/facturacion/'.substr(hash('sha256',$base),0,16).'/seguridad');
        if(!is_string($ruta)||!str_starts_with($ruta,'/')||str_contains($ruta,"\0"))throw new RuntimeException('La ruta de auditoría debe ser privada y absoluta.');
        $real=realpath($ruta);if($real===false||$real===$base||str_starts_with($real,$base.'/'))throw new RuntimeException('La auditoría debe estar fuera de la interfaz pública.');return $real;
    }
    public function guardar(array $registro):void
    {
        $op=$registro['operacion']??null;$estado=$registro['estado']??null;
        if(!is_string($op)||!preg_match('/^[a-f0-9]{32}$/D',$op)||!in_array($estado,['PREPARADO','APLICADO','REVERTIDO'],true))throw new RuntimeException('El registro de auditoría no es válido.');
        $ruta=$this->root.'/'.$op.'.json';
        if(is_link($ruta))throw new RuntimeException('No se pudo verificar el diario de seguridad.');
        if($estado==='PREPARADO'&&file_exists($ruta))throw new RuntimeException('El diario de seguridad ya existe.');
        if($estado!=='PREPARADO'){
            if(!is_file($ruta))throw new RuntimeException('No existe el diario previo de seguridad.');
            $prev=json_decode((string)file_get_contents($ruta),true,512,JSON_THROW_ON_ERROR);
            if(($prev['operacion']??null)!==$op||($prev['estado']??null)!=='PREPARADO')throw new RuntimeException('La confirmación del diario no corresponde a su preparación.');
            $a=$prev;$b=$registro;unset($a['estado'],$b['estado']);if($a!==$b)throw new RuntimeException('El contenido del diario de seguridad cambió.');
        }
        $temporal=$this->root.'/.seguridad-'.bin2hex(random_bytes(16)).'.tmp';$f=fopen($temporal,'x+b');if(!$f)throw new RuntimeException('No se pudo preparar la auditoría.');
        try{
            if(!chmod($temporal,0600))throw new RuntimeException('No se pudo proteger la auditoría privada.');$json=json_encode($registro,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)."\n";
            if(strlen($json)>16777216||fwrite($f,$json)!==strlen($json)||!fflush($f)||!fsync($f))throw new RuntimeException('No se pudo conservar la auditoría de seguridad.');
            fclose($f);$f=null;if(!rename($temporal,$ruta))throw new RuntimeException('No se pudo confirmar la auditoría.');
            $d=fopen($this->root,'r');if(!$d)throw new RuntimeException('No se pudo sincronizar la auditoría.');try{if(!fsync($d))throw new RuntimeException('No se pudo sincronizar la auditoría.');}finally{fclose($d);}
        }finally{if(is_resource($f))fclose($f);if(is_file($temporal))unlink($temporal);}
    }
}
