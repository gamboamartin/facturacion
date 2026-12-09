<?php
declare(strict_types=1);
use gamboamartin\errores\errores;
use gamboamartin\where\where;
set_error_handler(static function(int $n,string $m,string $f,int $l):never{throw new ErrorException($m,0,$n,$f,$l);});
if($argc!==2||!is_dir($argv[1]))throw new RuntimeException('Vendor QA explícito requerido.');
$vendor=realpath($argv[1]);$registro=json_decode(file_get_contents(__DIR__.'/registro.json'),true,512,JSON_THROW_ON_ERROR);
$fuentes=['gamboamartin\\where\\where'=>'gamboa.martin/where/src/where.php','gamboamartin\\errores\\errores'=>'gamboa.martin/errores/src/errores.php','gamboamartin\\validacion\\validacion'=>'gamboa.martin/validacion/src/validacion.php','gamboamartin\\validacion\\_codigos'=>'gamboa.martin/validacion/src/_codigos.php','gamboamartin\\src\\validaciones'=>'gamboa.martin/validaciones/src/validaciones.php','gamboamartin\\src\\sql'=>'gamboa.martin/sql/src/sql.php','base\\orm\\where'=>'gamboa.martin/administrador/base/orm/where.php','base\\orm\\sql'=>'gamboa.martin/administrador/base/orm/sql.php','gamboamartin\\administrador\\modelado\\validaciones'=>'gamboa.martin/administrador/modelado/validaciones.php'];
require $vendor.'/composer/ClassLoader.php';$map=require $vendor.'/composer/autoload_psr4.php';$loader=new Composer\Autoload\ClassLoader();foreach(['gamboamartin\\where\\','gamboamartin\\errores\\','gamboamartin\\validacion\\','gamboamartin\\src\\','base\\','gamboamartin\\administrador\\modelado\\']as$p){if(!isset($map[$p]))throw new RuntimeException('Namespace ausente.');$loader->addPsr4($p,$map[$p]);}
spl_autoload_register(static function(string $c)use($fuentes,$loader,$vendor):void{if(!isset($fuentes[$c]))throw new RuntimeException('Clase fuera de aislamiento: '.$c);$f=$loader->findFile($c);if(!$f||realpath($f)!==realpath($vendor.'/'.$fuentes[$c]))throw new RuntimeException('Fuente inesperada.');require $f;});
$n=0;$casos=[];
function exigir(bool $ok,string $m='Contrato no satisfecho'):void{global$n;$n++;if(!$ok)throw new RuntimeException($m);}
function caso(string $id,callable $fn):void{global$n,$casos;errores::$error=false;errores::$out=[];$_SESSION=[];$antes=$n;$fn();$casos[]=$id;echo 'PASS: '.$id.' ('.($n-$antes)." assertions)\n";}
function sqlExacto(mixed $r,string $esperado):void{exigir($r===$esperado,'SQL diferente del contrato');exigir(!errores::$error);}
function errorActual(mixed $r,string $m):void{exigir(is_array($r)&&($r['error']??null)===1);exigir(($r['mensaje_limpio']??null)===$m);exigir(errores::$error);exigir(count($_SESSION['error_resultado']??[])>0);}
function causa(array $r):array{while(is_array($r['data']??null)&&($r['data']['error']??null)===1)$r=$r['data'];return$r;}
caso('superficie_publica_y_finales',static function()use($registro){$r=new ReflectionClass(where::class);$m=array_map(static fn($x)=>$x->name,$r->getMethods(ReflectionMethod::IS_PUBLIC));sort($m);exigir($m===$registro['superficie_publica']);foreach($m as$nombre)if($nombre!=='__construct')exigir($r->getMethod($nombre)->isFinal());});
caso('constructor_dependencias_reales',static function(){$w=new where();exigir($w instanceof where);exigir(!errores::$error);});
caso('and_vacio_y_espacios',static function(){$w=new where();sqlExacto($w->and_filtro_fecha(''),'');sqlExacto($w->and_filtro_fecha(' '),' AND ');});
caso('dto_asigna_nueve_componentes',static function(){$r=(new where())->asigna_data_filtro('d','e','x','f','r','i','n','s','extra');exigir((array)$r===['sentencia'=>'s','filtro_especial'=>'e','filtro_rango'=>'r','filtro_extra'=>'x','in'=>'i','not_in'=>'n','diferente_de'=>'d','sql_extra'=>'extra','filtro_fecha'=>'f']);});
caso('campo_directo_trim',static function(){sqlExacto((new where())->campo_filtro_especial(' f.id ',[]),'f.id');});
caso('campo_subquery_literal',static function(){sqlExacto((new where())->campo_filtro_especial('total',['total'=>'(SELECT 1)']),'(SELECT 1)');});
caso('campo_vacio_error',static function(){errorActual((new where())->campo_filtro_especial(' ',[]),'Error campo esta vacio');});
caso('data_in_conserva_cero_y_entrada',static function(){$a=['llave'=>'f.id','values'=>[0,'01']];$r=(new where())->data_in($a);exigir((array)$r===$a);exigir($a===['llave'=>'f.id','values'=>[0,'01']]);});
caso('data_in_sin_clave_error',static function(){errorActual((new where())->data_in(['llave'=>'f.id']),'Error al validar not_in');});
caso('data_in_values_no_array_error',static function(){errorActual((new where())->data_in(['llave'=>'f.id','values'=>'1,2']),'Error values debe ser un array');});
caso('values_in_escape_y_orden',static function(){sqlExacto((new where())->values_sql_in([' 0 '," O'Neil ",'Ruta\\Archivo']),"'0' ,'O\\'Neil' ,'Ruta\\\\Archivo'");});
caso('values_in_vacio_devuelve_cadena',static function(){sqlExacto((new where())->values_sql_in([]),'');});
caso('values_in_elemento_vacio_error',static function(){errorActual((new where())->values_sql_in([' ']),'Error value esta vacio');});
caso('in_cero_y_numeros',static function(){sqlExacto((new where())->genera_in(['llave'=>' f.id ','values'=>[0,10]]),"f.id IN ('0' ,'10')");});
caso('in_lista_vacia_error',static function(){errorActual((new where())->genera_in(['llave'=>'f.id','values'=>[]]),'Error al generar sql');});
caso('not_in_valores_escape',static function(){sqlExacto((new where())->genera_not_in_sql(['llave'=>'f.id','values'=>['0','2']]),"f.id NOT IN ('0' ,'2')");});
caso('not_in_vacio_opcional',static function(){sqlExacto((new where())->genera_not_in_sql([]),'');});
caso('and_scalar_y_escape',static function(){sqlExacto((new where())->genera_and([],['f.nombre'=>"O'Neil"]),"f.nombre = 'O\\'Neil'");});
caso('and_array_comparacion_operador',static function(){sqlExacto((new where())->genera_and([],['f.a'=>['value'=>'1','comparacion'=>'>='],'f.b'=>['value'=>'2','operador'=>'OR']]),"f.a >= '1' OR f.b = '2'");});
caso('and_subquery',static function(){sqlExacto((new where())->genera_and(['total'=>'(SELECT 1)'],['total'=>'0']),"(SELECT 1) = '0'");});
caso('and_clave_numerica_error',static function(){errorActual((new where())->genera_and([],['dato']),'Los key deben de ser campos asociativos con referencia a tabla.campo');});
caso('and_operador_invalido_error',static function(){errorActual((new where())->genera_and([],['f.a'=>['value'=>'1','operador'=>'XOR']]),'El operador debe ser AND u OR');});
caso('sentencia_textos_like',static function(){sqlExacto((new where())->genera_sentencia_base([],['f.nombre'=>'QA'],'textos'),"f.nombre LIKE '%QA%'");});
caso('tipo_vacio_verifica_pero_no_genera',static function(){$w=new where();exigir($w->verifica_tipo_filtro('')===true);sqlExacto($w->genera_sentencia_base([],['f.a'=>'1'],''),'');});
caso('tipo_invalido_error',static function(){errorActual((new where())->genera_sentencia_base([],[],'fecha'),'Error al validar tipo_filtro');});
caso('data_sql_cero_literal',static function(){sqlExacto((new where())->data_sql('f.total','total',['total'=>['operador'=>'>=','valor'=>0]])," f.total >= '0' ");});
caso('data_sql_valor_campo_historico',static function(){sqlExacto((new where())->data_sql('f.total','total',['total'=>['operador'=>'=','valor'=>'f.otro','valor_es_campo'=>true]]),"'f.total'=f.otro");});
caso('data_sql_falta_operador_error',static function(){errorActual((new where())->data_sql('f.a','a',['a'=>['valor'=>'1']]),'Error al validar datos');});
caso('especial_cero_preserva_espacios',static function(){sqlExacto((new where())->filtro_especial_sql([],[['f.total'=>['operador'=>'>=','valor'=>0]]])," f.total >= '0' ");});
caso('especial_sin_valor_causa_original',static function(){$r=(new where())->filtro_especial_sql([],[['f.id'=>['operador'=>'=']]]);errorActual($r,'Error filtro');exigir(causa($r)['mensaje_limpio']==='Error valor no existe en el registro');});
caso('extra_comparaciones_y_escape',static function(){sqlExacto((new where())->filtro_extra_sql([['f.nombre'=>['operador'=>'=','valor'=>"O'Neil",'comparacion'=>'AND']],['f.a'=>['operador'=>'>','valor'=>0,'comparacion'=>'OR']]]),"f.nombre = 'O\\'Neil' OR f.a > '0'");});
caso('extra_no_array_error',static function(){errorActual((new where())->filtro_extra_sql(['dato']),'Error $data_filtro debe ser un array');});
caso('rango_cero_y_limites',static function(){sqlExacto((new where())->filtro_rango_sql(['f.id'=>['valor1'=>0,'valor2'=>10]]),"f.id BETWEEN '0' AND '10'");});
caso('rango_valor_campo',static function(){sqlExacto((new where())->filtro_rango_sql(['2026-12-08'=>['valor1'=>'f.inicio','valor2'=>'f.fin','valor_campo'=>true]]),"'2026-12-08' BETWEEN f.inicio AND f.fin");});
caso('rango_falta_limite_error',static function(){errorActual((new where())->filtro_rango_sql(['f.id'=>['valor1'=>1]]),'Error $filtro[valor2] debe existir');});
caso('fecha_entre_columnas',static function(){sqlExacto((new where())->filtro_fecha([['campo_1'=>'f.inicio','campo_2'=>'f.fin','fecha'=>'2026-12-08']]),"(('2026-12-08' >= f.inicio AND '2026-12-08' <= f.fin))");});
caso('fecha_invalida_error',static function(){errorActual((new where())->filtro_fecha([['campo_1'=>'f.inicio','campo_2'=>'f.fin','fecha'=>'x']]),'Error al obtener sql');});
caso('sentencias_vacias',static function(){$w=new where();foreach([$w->filtro_especial_sql([],[]),$w->filtro_extra_sql([]),$w->filtro_rango_sql([]),$w->filtro_fecha([]),$w->genera_and([],[])]as$r)sqlExacto($r,'');});
caso('error_previo_no_se_limpia',static function(){$w=new where();errores::$error=true;exigir($w->and_filtro_fecha('x')===' AND ');exigir(errores::$error);});
caso('administrador_in_consumidor_real',static function(){sqlExacto((new base\orm\where())->in_sql(' f.id ',[0,10]),"f.id IN ('0' ,'10')");});
caso('fuentes_reales_aislamiento',static function()use($fuentes,$vendor){foreach($fuentes as$c=>$p){exigir(class_exists($c));exigir(realpath((new ReflectionClass($c))->getFileName())===realpath($vendor.'/'.$p));}exigir(!class_exists('config\\generales',false)&&!class_exists('config\\database',false));exigir(session_status()===PHP_SESSION_NONE);exigir(!extension_loaded('pdo')&&!extension_loaded('mysqli'));$allowed=[realpath(__FILE__),realpath($vendor.'/composer/ClassLoader.php'),realpath($vendor.'/composer/autoload_psr4.php')];foreach($fuentes as$p)$allowed[]=realpath($vendor.'/'.$p);exigir(array_diff(array_map('realpath',get_included_files()),$allowed)===[]);});
exigir($casos===$registro['casos']);exigir(count($casos)===$registro['casos_previstos']);echo 'PASS where_satis: '.count($casos).' casos, '.$n." assertions.\n";
