<?php
declare(strict_types=1);
use gamboamartin\calculo\calculo;
use gamboamartin\errores\errores;
set_error_handler(static function(int $n,string $m,string $f,int $l):never{throw new ErrorException($m,0,$n,$f,$l);});
if($argc!==2||!is_dir($argv[1]))throw new RuntimeException('Vendor QA explícito requerido.');
date_default_timezone_set('UTC');
$vendor=realpath($argv[1]);$registro=json_decode(file_get_contents(__DIR__.'/registro.json'),true,512,JSON_THROW_ON_ERROR);
$fuentes=['gamboamartin\\calculo\\calculo'=>'gamboa.martin/calculo/src/calculo.php','gamboamartin\\validacion\\validacion'=>'gamboa.martin/validacion/src/validacion.php','gamboamartin\\validacion\\_codigos'=>'gamboa.martin/validacion/src/_codigos.php','gamboamartin\\errores\\errores'=>'gamboa.martin/errores/src/errores.php'];
require $vendor.'/composer/ClassLoader.php';$map=require $vendor.'/composer/autoload_psr4.php';$loader=new Composer\Autoload\ClassLoader();
foreach(['gamboamartin\\calculo\\','gamboamartin\\validacion\\','gamboamartin\\errores\\']as$p){if(!isset($map[$p]))throw new RuntimeException('Namespace ausente.');$loader->addPsr4($p,$map[$p]);}
spl_autoload_register(static function(string $c)use($fuentes,$loader,$vendor):void{if(!isset($fuentes[$c]))throw new RuntimeException('Clase fuera de aislamiento: '.$c);$p=$loader->findFile($c);if(!$p||realpath($p)!==realpath($vendor.'/'.$fuentes[$c]))throw new RuntimeException('Fuente inesperada.');require $p;});
$n=0;$casos=[];
function exigir(bool $ok,string $m='Contrato no satisfecho'):void{global$n;$n++;if(!$ok)throw new RuntimeException($m);}
function caso(string $id,callable $fn):void{global$n,$casos;errores::$error=false;errores::$out=[];$_SESSION=[];$antes=$n;$fn();$casos[]=$id;echo 'PASS: '.$id.' ('.($n-$antes)." assertions)\n";}
function errorActual(mixed $r,string $mensaje):void{exigir(is_array($r)&&($r['error']??null)===1);exigir(($r['mensaje_limpio']??null)===$mensaje);exigir(errores::$error);exigir(count($_SESSION['error_resultado']??[])>0);}
function causa(array $r):array{while(is_array($r['data']??null)&&($r['data']['error']??null)===1)$r=$r['data'];return$r;}
caso('superficie_publica_y_tipos',static function()use($registro){$r=new ReflectionClass(calculo::class);$m=array_map(static fn($x)=>$x->name,$r->getMethods(ReflectionMethod::IS_PUBLIC));sort($m);exigir($m===$registro['superficie_publica']);exigir((string)$r->getMethod('edad_hoy')->getReturnType()==='array|int');exigir($r->getMethod('edad_hoy')->isFinal());exigir((string)$r->getMethod('microtime_float')->getReturnType()==='int');});
caso('constructor_dependencias_reales_formatos',static function(){$c=new calculo();exigir($c->validaciones instanceof gamboamartin\validacion\validacion);exigir($c->error instanceof errores);exigir($c->formats_fecha===['fecha'=>'Y-m-d','fecha_hora_min_sec_esp'=>'Y-m-d H:i:s','fecha_hora_min_sec_t'=>'Y-m-dTH:i:s']);});
caso('resta_cero_identidad',static function(){exigir((new calculo())->obten_fecha_resta('2026-12-08',0)==='2026-12-08');});
caso('resta_cruce_anio',static function(){exigir((new calculo())->obten_fecha_resta('2026-01-01',1)==='2025-12-31');});
caso('resta_bisiesto',static function(){exigir((new calculo())->obten_fecha_resta('2024-03-01',1)==='2024-02-29');});
caso('resta_fecha_hora_preserva_hora',static function(){exigir((new calculo())->obten_fecha_resta('2026-01-01 23:01:22',1,'fecha_hora_min_sec_esp')==='2025-12-31 23:01:22');});
caso('resta_formato_t_zona_historica',static function(){exigir((new calculo())->obten_fecha_resta('2026-01-01T23:01:22',1,'fecha_hora_min_sec_t')==='2025-12-31UTC23:01:22');});
caso('resta_fecha_vacia_error',static function(){errorActual((new calculo())->obten_fecha_resta('',0),'Error al validar fecha');});
caso('resta_dias_negativos_error',static function(){errorActual((new calculo())->obten_fecha_resta('2026-01-01',-1),'Error $n_dias debe ser mayor o igual a 0');});
caso('resta_tipo_invalido_error',static function(){errorActual((new calculo())->obten_fecha_resta('2026-01-01',0,'inexistente'),'Error al validar fecha');});
caso('resta_hora_invalida_error',static function(){errorActual((new calculo())->obten_fecha_resta('2026-01-01 56:01:22',0,'fecha_hora_min_sec_esp'),'Error al validar fecha');});
caso('resta_con_error_previo_no_limpia',static function(){$c=new calculo();errores::$error=true;errorActual($c->obten_fecha_resta('2026-01-01',0),'Error al validar fecha');});
caso('meses_doce_en_espaniol',static function(){$c=new calculo();foreach(['enero','febrero','marzo','abril','mayo','junio','julio','agosto','septiembre','octubre','noviembre','diciembre']as$i=>$m)exigir($c->obten_mes_espaniol(sprintf('2026-%02d-01',$i+1))===$m);});
caso('mes_fecha_invalida_error',static function(){errorActual((new calculo())->obten_mes_espaniol(''),'Error al validar fecha');});
caso('mes_fecha_regex_normaliza_calendario',static function(){exigir((new calculo())->obten_mes_espaniol('2026-02-31')==='marzo');});
caso('rangos_fecha_relativos_hoy',static function(){$r=(new calculo())->rangos_fechas(3,1,'fecha');exigir($r instanceof stdClass);exigir($r->hoy===date('Y-m-d'));exigir($r->fecha_1===date('Y-m-d',strtotime($r->hoy.'- 3 days')));exigir($r->fecha_2===date('Y-m-d',strtotime($r->hoy.'- 1 days')));});
caso('rangos_tipo_con_espacios',static function(){exigir((new calculo())->rangos_fechas(0,0,' fecha ')->hoy===date('Y-m-d'));});
caso('rangos_tipo_vacio_error',static function(){$r=(new calculo())->rangos_fechas(0,0,' ');errorActual($r,'Error al validar tipo_val');exigir(causa($r)['mensaje_limpio']==='Error $tipo_val esta vacio');});
caso('rangos_tipo_desconocido_error',static function(){$r=(new calculo())->rangos_fechas(0,0,'x');errorActual($r,'Error al validar tipo_val');exigir(causa($r)['mensaje_limpio']==='Error $tipo_val invalido');});
caso('rangos_primer_dia_negativo_error',static function(){errorActual((new calculo())->rangos_fechas(-1,0,'fecha'),'Error al obtener dias');});
caso('rangos_segundo_dia_negativo_error',static function(){errorActual((new calculo())->rangos_fechas(0,-1,'fecha'),'Error al obtener dias');});
caso('rangos_t_error_formato_historico',static function(){errorActual((new calculo())->rangos_fechas(0,0,'fecha_hora_min_sec_t'),'Error al obtener dias');});
caso('dias_iguales_incluye_ambos',static function(){exigir((new calculo())->n_dias_entre_fechas('2026-01-01','2026-01-01')===1);});
caso('dias_bisiesto_inclusivo',static function(){exigir((new calculo())->n_dias_entre_fechas('2024-02-28','2024-03-01')===3);});
caso('dias_orden_inverso_absoluto',static function(){exigir((new calculo())->n_dias_entre_fechas('2024-03-01','2024-02-28')===3);});
caso('dias_inicio_invalido_error',static function(){errorActual((new calculo())->n_dias_entre_fechas('x','2026-01-01'),'$fecha_inicio invalida x');});
caso('dias_fin_invalido_error',static function(){errorActual((new calculo())->n_dias_entre_fechas('2026-01-01','x'),'$fecha_fin invalida x');});
caso('edad_hoy_cero',static function(){exigir((new calculo())->edad_hoy(date('Y-m-d'))===0);});
caso('edad_pasada_y_futura_absoluta',static function(){$c=new calculo();exigir($c->edad_hoy(date('Y-m-d',strtotime('-10 years')))===10);exigir($c->edad_hoy(date('Y-m-d',strtotime('+10 years')))===10);});
caso('edad_fecha_invalida_error',static function(){errorActual((new calculo())->edad_hoy('esto no es fecha'),'Error al obtener ahora');});
caso('edad_normaliza_calendario',static function(){$expected=(new DateTime(date('Y-m-d')))->diff(new DateTime('2026-02-31'))->format('%y');exigir((new calculo())->edad_hoy('2026-02-31')===(int)$expected);});
caso('edad_exito_conserva_error_previo',static function(){$c=new calculo();errores::$error=true;exigir($c->edad_hoy(date('Y-m-d'))===0);exigir(errores::$error);});
caso('microtime_entero_segundos',static function(){$c=new calculo();$a=time();$r=$c->microtime_float();$b=time();exigir(is_int($r)&&$r>=$a&&$r<=$b);exigir(!errores::$error);});
caso('fuentes_reales_sin_configuracion',static function()use($fuentes,$vendor){foreach($fuentes as$c=>$p){exigir(class_exists($c));exigir(realpath((new ReflectionClass($c))->getFileName())===realpath($vendor.'/'.$p));}exigir(!class_exists('config\\generales',false)&&!class_exists('config\\database',false));exigir(session_status()===PHP_SESSION_NONE);exigir(!extension_loaded('pdo')&&!extension_loaded('mysqli'));$permitidos=[realpath(__FILE__),realpath($vendor.'/composer/ClassLoader.php'),realpath($vendor.'/composer/autoload_psr4.php')];foreach($fuentes as$p)$permitidos[]=realpath($vendor.'/'.$p);exigir(array_diff(array_map('realpath',get_included_files()),$permitidos)===[]);});
exigir($casos===$registro['casos']);exigir(count($casos)===$registro['casos_previstos']);echo 'PASS calculo_satis: '.count($casos).' casos, '.$n." assertions.\n";
