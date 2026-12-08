<?php
declare(strict_types=1);
use gamboamartin\encripta\encriptador;
use gamboamartin\errores\errores;
set_error_handler(static function(int $n,string $m,string $f,int $l):never{throw new ErrorException($m,0,$n,$f,$l);});
if($argc!==2||!is_dir($argv[1]))throw new RuntimeException('Vendor QA explícito requerido.');
$vendor=realpath($argv[1]);require __DIR__.'/cargar.php';$fuentes=cargar_encripta($vendor);$registro=json_decode(file_get_contents(__DIR__.'/registro.json'),true,512,JSON_THROW_ON_ERROR);$n=0;$casos=[];
function exigir(bool $ok,string $m='Contrato no satisfecho'):void{global$n;$n++;if(!$ok)throw new RuntimeException($m);}
function caso(string $id,callable $fn):void{global$n,$casos;errores::$error=false;errores::$out=[];$_SESSION=[];config\generales::$escenario='normal';$antes=$n;$fn();$casos[]=$id;echo 'PASS: '.$id.' ('.($n-$antes)." assertions)\n";}
function errorActual(mixed $r,string $m):void{exigir(is_array($r)&&($r['error']??null)===1);exigir(($r['mensaje_limpio']??null)===$m);exigir(errores::$error);exigir(count($_SESSION['error_resultado']??[])>0);}
caso('superficie_publica_y_tipos',static function()use($registro){$r=new ReflectionClass(encriptador::class);$m=array_map(static fn($x)=>$x->name,$r->getMethods(ReflectionMethod::IS_PUBLIC));sort($m);exigir($m===$registro['superficie_publica']);foreach(['encripta','desencripta','encripta_md5']as$m)exigir($r->getMethod($m)->isFinal());exigir((string)$r->getMethod('encripta')->getReturnType()==='array|string');});
caso('constructor_default_sintetico',static function(){$e=new encriptador();exigir($e instanceof encriptador);exigir(!errores::$error);});
caso('vector_vacio_aes256cbc',static function(){$e=new encriptador();exigir($e->encripta('')==='OK6Do+3SKnHs8pZTnd9zIA==');exigir($e->desencripta('OK6Do+3SKnHs8pZTnd9zIA==')==='');});
caso('vector_texto_aes256cbc',static function(){$e=new encriptador();exigir($e->encripta('Texto QA sintetico')==='uW21nm4lj8V2jTBqplcKQJ+oMKDcTb8EsiT09AbuROI=');exigir($e->desencripta('uW21nm4lj8V2jTBqplcKQJ+oMKDcTb8EsiT09AbuROI=')==='Texto QA sintetico');});
caso('roundtrip_unicode',static function(){$e=new encriptador();$v='Texto ficticio: áéíóú ñ 東京';exigir($e->desencripta($e->encripta($v))===$v);});
caso('roundtrip_binario',static function(){$e=new encriptador();$v="\0\xff\x01QA\0";exigir($e->desencripta($e->encripta($v))===$v);});
caso('roundtrip_bloques_y_espacios',static function(){$e=new encriptador();foreach([str_repeat('a',16),str_repeat('b',17),'  QA  ']as$v)exigir($e->desencripta($e->encripta($v))===$v);});
caso('constructor_parametros_prevalecen',static function(){$k=str_repeat('Q',32);$iv=str_repeat('Z',16);$e=new encriptador($k,$iv,'AES-256-CBC');$v='QA';exigir($e->encripta($v)===openssl_encrypt($v,'AES-256-CBC',$k,0,$iv));exigir($e->encripta($v)!==(new encriptador())->encripta($v));});
caso('constructor_fallback_parcial',static function(){$k=str_repeat('R',32);$e=new encriptador($k);exigir($e->encripta('QA')===openssl_encrypt('QA','AES-256-CBC',$k,0,'0123456789abcdef'));});
caso('deshabilitado_conserva_valor',static function(){config\generales::$escenario='deshabilitado';$e=new encriptador();exigir($e->encripta('dato sin cifrar')==='dato sin cifrar');exigir($e->desencripta('dato sin cifrar')==='dato sin cifrar');});
caso('deshabilitado_vacio',static function(){config\generales::$escenario='deshabilitado';$e=new encriptador();exigir($e->encripta('')===''&&$e->desencripta('')==='');});
caso('md5_texto_original',static function(){exigir((new encriptador())->encripta_md5('QA')==='0ab687c6a13802a6674d5327e3d4177e');});
caso('md5_vacio_original',static function(){exigir((new encriptador())->encripta_md5('')==='d41d8cd98f00b204e9800998ecf8427e');});
caso('md5_unicode_original',static function(){exigir((new encriptador())->encripta_md5('áñ')===md5('áñ'));});
caso('descifrar_texto_vacio_error',static function(){errorActual((new encriptador())->desencripta(''),'Error al desencriptar');});
caso('descifrar_no_base64_error',static function(){errorActual((new encriptador())->desencripta('!@#'),'Error al desencriptar');});
caso('descifrar_bloque_truncado_error',static function(){errorActual((new encriptador())->desencripta(base64_encode('truncado')),'Error al desencriptar');});
caso('cifrado_determinista_iv_fijo',static function(){$a=new encriptador();$b=new encriptador();exigir($a->encripta('QA')===$b->encripta('QA'));});
caso('entrada_no_muta',static function(){$e=new encriptador();$v='  QA  ';$c=$e->encripta($v);$anterior=$c;$e->desencripta($c);exigir($v==='  QA  '&&$c===$anterior);});
caso('cifrar_error_previo_propaga',static function(){$e=new encriptador();errores::$error=true;errorActual($e->encripta('QA'),'Error al verificar datos');});
caso('descifrar_error_previo_propaga',static function(){$e=new encriptador();$c=$e->encripta('QA');errores::$error=true;errorActual($e->desencripta($c),'Error al verificar datos');});
caso('md5_no_borra_error_previo',static function(){$e=new encriptador();errores::$error=true;exigir($e->encripta_md5('QA')===md5('QA'));exigir(errores::$error);});
caso('deshabilitado_no_borra_error_previo',static function(){config\generales::$escenario='deshabilitado';$e=new encriptador();errores::$error=true;exigir($e->encripta('QA')==='QA');exigir(errores::$error);});
caso('dependencias_reales',static function()use($fuentes,$vendor){foreach($fuentes as$c=>$p){exigir(class_exists($c));exigir(realpath((new ReflectionClass($c))->getFileName())===realpath($vendor.'/'.$p));}});
caso('aislamiento_configuracion_sintetica',static function()use($fuentes,$vendor){exigir(realpath((new ReflectionClass(config\generales::class))->getFileName())===realpath(__DIR__.'/config_sintetica.php'));exigir(!class_exists('config\\database',false));exigir(session_status()===PHP_SESSION_NONE);exigir(!extension_loaded('pdo')&&!extension_loaded('mysqli'));$allowed=[realpath(__FILE__),realpath(__DIR__.'/cargar.php'),realpath(__DIR__.'/config_sintetica.php'),realpath($vendor.'/composer/ClassLoader.php'),realpath($vendor.'/composer/autoload_psr4.php')];foreach($fuentes as$p)$allowed[]=realpath($vendor.'/'.$p);exigir(array_diff(array_map('realpath',get_included_files()),$allowed)===[]);});
exigir($casos===$registro['casos']);exigir(count($casos)===$registro['casos_previstos']);echo 'PASS encripta_satis: '.count($casos).' casos, '.$n." assertions.\n";
