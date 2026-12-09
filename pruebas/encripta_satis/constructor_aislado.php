<?php
declare(strict_types=1);
use gamboamartin\encripta\encriptador;
use gamboamartin\errores\errores;
set_error_handler(static function(int $n,string $m,string $f,int $l):never{throw new ErrorException($m,0,$n,$f,$l);});
if($argc!==3||!is_dir($argv[1])||!in_array($argv[2],['limpio','previo','faltante','deshabilitado'],true))throw new RuntimeException('Vendor y escenario QA explícitos requeridos.');
$vendor=realpath($argv[1]);$modo=$argv[2];require __DIR__.'/cargar.php';$fuentes=cargar_encripta($vendor);
foreach($fuentes as$c=>$p)if(!class_exists($c))throw new RuntimeException('Fuente real ausente.');
config\generales::$escenario=$modo;errores::$error=$modo==='previo';errores::$out=[];$_SESSION=[];$despues=false;$instancia=false;$nivel=ob_get_level();
register_shutdown_function(static function()use(&$despues,&$instancia,$nivel,$vendor,$fuentes):void{
    $dump=ob_get_level()>$nivel?(string)ob_get_clean():'';$allowed=[realpath(__FILE__),realpath(__DIR__.'/cargar.php'),realpath(__DIR__.'/config_sintetica.php'),realpath($vendor.'/composer/ClassLoader.php'),realpath($vendor.'/composer/autoload_psr4.php')];$hashes=[];
    foreach($fuentes as$p){$allowed[]=realpath($vendor.'/'.$p);$hashes[$p]=hash_file('sha256',$vendor.'/'.$p);}
    preg_match('/^    \[mensaje_limpio\] => ([^\r\n]*)$/m',$dump,$mensaje);
    $out=['despues'=>$despues,'instancia_valida'=>$instancia,'estado_error'=>errores::$error,'mensaje_legacy'=>$mensaje[1]??null,'salida_legacy_sha256'=>hash('sha256',$dump),'fuentes_sha256'=>$hashes,'solo_fuentes_permitidas'=>array_diff(array_map('realpath',get_included_files()),$allowed)===[],'config_solo_fixture'=>realpath((new ReflectionClass(config\generales::class))->getFileName())===realpath(__DIR__.'/config_sintetica.php'),'sin_database'=>!class_exists('config\\database',false),'sin_sesion_php'=>session_status()===PHP_SESSION_NONE,'sin_extensiones_bd'=>!extension_loaded('pdo')&&!extension_loaded('mysqli'),'ultimo_error_php'=>error_get_last()];
    echo $dump;echo 'OBSERVADOR='.json_encode($out,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
});
echo "ANTES\n";ob_start();$e=new encriptador();$dump=(string)ob_get_clean();$instancia=$e instanceof encriptador;$despues=true;echo "DESPUES\n";echo $dump;
