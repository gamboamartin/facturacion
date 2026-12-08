<?php
declare(strict_types=1);

use gamboamartin\errores\errores;
use gamboamartin\src\validaciones;
use gamboamartin\validacion\validacion;
use gamboamartin\validacion\_codigos;
use gamboamartin\where\where;

set_error_handler(static function (int $nivel, string $mensaje, string $archivo, int $linea): never {
    throw new ErrorException($mensaje, 0, $nivel, $archivo, $linea);
});
if ($argc !== 2 || !is_dir($argv[1])) { throw new RuntimeException('Se requiere vendor de una copia QA.'); }
$vendor = realpath($argv[1]);
$fuentes = [
    'gamboamartin\\errores\\errores' => 'gamboa.martin/errores/src/errores.php',
    'gamboamartin\\validacion\\validacion' => 'gamboa.martin/validacion/src/validacion.php',
    'gamboamartin\\validacion\\_codigos' => 'gamboa.martin/validacion/src/_codigos.php',
    'gamboamartin\\src\\validaciones' => 'gamboa.martin/validaciones/src/validaciones.php',
    'gamboamartin\\src\\sql' => 'gamboa.martin/sql/src/sql.php',
    'gamboamartin\\where\\where' => 'gamboa.martin/where/src/where.php',
    'base\\orm\\where' => 'gamboa.martin/administrador/base/orm/where.php',
    'gamboamartin\\administrador\\modelado\\validaciones' => 'gamboa.martin/administrador/modelado/validaciones.php',
];
require $vendor.'/composer/ClassLoader.php';
$mapa = require $vendor.'/composer/autoload_psr4.php';
$cargador = new \Composer\Autoload\ClassLoader();
foreach (['gamboamartin\\src\\', 'gamboamartin\\where\\', 'gamboamartin\\validacion\\',
    'gamboamartin\\errores\\', 'base\\', 'gamboamartin\\administrador\\modelado\\'] as $prefijo) {
    if (!isset($mapa[$prefijo])) { throw new RuntimeException('Falta un namespace requerido: '.$prefijo); }
    $cargador->addPsr4($prefijo, $mapa[$prefijo]);
}
spl_autoload_register(static function (string $clase) use ($cargador, $fuentes, $vendor): void {
    if (!isset($fuentes[$clase])) {
        throw new RuntimeException('La prueba prohíbe cargar esta clase/configuración: '.$clase);
    }
    $archivo = $cargador->findFile($clase);
    if ($archivo === false || realpath($archivo) !== realpath($vendor.'/'.$fuentes[$clase])) {
        throw new RuntimeException('Composer resolvió una fuente distinta de la esperada: '.$clase);
    }
    require $archivo;
});

$aserciones = 0;
$ejecutados = [];
function exigir(bool $condicion, string $mensaje): void {
    global $aserciones;
    $aserciones++;
    if (!$condicion) { throw new RuntimeException('No pasó: '.$mensaje); }
}
function caso(string $nombre, callable $prueba): void {
    global $aserciones, $ejecutados;
    errores::$error = false;
    errores::$out = [];
    $_SESSION = [];
    $antes = $aserciones;
    $prueba();
    $ejecutados[] = $nombre;
    echo 'PASS: '.$nombre.' ('.($aserciones - $antes)." assertions)\n";
}
function exito(mixed $respuesta): void {
    exigir($respuesta === true, 'retorna true para la entrada válida');
    exigir(!errores::$error, 'la validación exitosa no genera error');
}
function error_esperado(mixed $respuesta, string $mensaje): void {
    exigir(is_array($respuesta) && ($respuesta['error'] ?? null) === 1, 'contrato real de errores');
    exigir($respuesta['mensaje_limpio'] === $mensaje, 'mensaje exacto de la operación');
    exigir(errores::$error, 'estado global activo');
    exigir(count($_SESSION['error_resultado'] ?? []) > 0 && count(errores::$out) > 0, 'error registrado solo en memoria');
}
function causa(array $respuesta): array {
    while (isset($respuesta['data']) && is_array($respuesta['data']) && ($respuesta['data']['error'] ?? null) === 1) {
        $respuesta = $respuesta['data'];
    }
    return $respuesta;
}
function sql_esperado(mixed $respuesta, string $sql): void {
    exigir($respuesta === $sql, 'fragmento completo esperado');
    exigir(!errores::$error, 'el consumidor no generó error');
}

// Expectativas de caracterización de validacion SINGULAR 5.43.0; no impone validaciones ideales nuevas.
caso('superficie_publica_singular_y_tipos_originales', static function (): void {
    $registro = json_decode(file_get_contents(__DIR__.'/registro.json'), true, 512, JSON_THROW_ON_ERROR);
    $r = new ReflectionClass(validacion::class);
    $metodos = array_map(static fn(ReflectionMethod $m): string => $m->getName(), $r->getMethods(ReflectionMethod::IS_PUBLIC));
    sort($metodos);
    exigir($metodos === $registro['superficie_publica'], 'superficie pública completa del tag 5.43.0');
    exigir((string)$r->getMethod('valida_existencia_keys')->getReturnType() === 'array|true', 'claves devuelve array o true');
    exigir((string)$r->getMethod('valida_ids')->getReturnType() === 'array', 'IDs múltiples conservan respuesta array');
    exigir($r->getMethod('valida_ids')->isFinal(), 'el contrato heredado de IDs no se sobrescribe');
});
caso('id_positivo_entero_y_texto', static function (): void {
    $v = new validacion();
    exigir($v->id(1) && $v->id('23'), 'acepta identificadores positivos');
    exigir(!errores::$error, 'predicado no activa errores');
});
caso('id_cero_negativo_decimales_y_cero_inicial', static function (): void {
    $v = new validacion();
    foreach ([0, '0', '-1', '1.5', '01', 'abc', ''] as $entrada) {
        exigir($v->id($entrada) === false, 'ID inválido devuelve false sin convertirlo');
    }
    exigir(!errores::$error, 'predicado de formato no registra error');
});
caso('id_array_typeerror_sin_coercion', static function (): void {
    try { (new validacion())->id([]); }
    catch (TypeError) { exigir(!errores::$error, 'PHP rechaza el tipo antes del cuerpo'); return; }
    throw new RuntimeException('El tipo array se aceptó como ID.');
});
caso('claves_array_preserva_cero_false_y_argumento', static function (): void {
    $r = ['importe'=>0, 'activo'=>false]; $antes=$r;
    exito((new validacion())->valida_existencia_keys(['importe','activo'], $r));
    exigir($r === $antes, 'no muta el registro');
});
caso('claves_stdclass_sin_mutacion', static function (): void {
    $r = (object)['id'=>1, 'nombre'=>'Ejemplo']; $antes=clone $r;
    exito((new validacion())->valida_existencia_keys(['id','nombre'], $r));
    exigir($r == $antes && $r instanceof stdClass, 'mantiene propiedades y tipo');
});
caso('clave_ausente_conserva_error_y_dato', static function (): void {
    $r=(new validacion())->valida_existencia_keys(['folio'], ['id'=>1]);
    error_esperado($r, 'Error folio no existe en el registro');
    exigir($r['data'] === ['id'=>1], 'mantiene dato sintético rechazado');
});
caso('clave_null_no_equivale_a_cero', static function (): void {
    error_esperado((new validacion())->valida_existencia_keys(['importe'], ['importe'=>null]),
        'Error importe no existe en el registro');
});
caso('clave_vacia_rechaza', static function (): void {
    error_esperado((new validacion())->valida_existencia_keys([''], []), 'Error  no puede venir vacio');
});
caso('contenido_vacio_rechaza_por_defecto', static function (): void {
    error_esperado((new validacion())->valida_existencia_keys(['nombre'], ['nombre'=>'']),
        'Error nombre esta vacio en el registro');
});
caso('contenido_vacio_permitido_explicito', static function (): void {
    exito((new validacion())->valida_existencia_keys(['nombre'], ['nombre'=>''], false));
});
caso('ids_array_exito_conserva_forma_de_respuesta', static function (): void {
    $r=['empresa_id'=>1,'cliente_id'=>'2']; $k=['empresa_id','cliente_id'];
    exigir((new validacion())->valida_ids($k,$r) === ['mensaje'=>'ids validos',$r,$k], 'respuesta estructurada exacta');
    exigir(!errores::$error, 'sin error en IDs válidos');
});
caso('ids_objeto_exito_no_muta', static function (): void {
    $r=(object)['empresa_id'=>1];
    exigir((new validacion())->valida_ids(['empresa_id'],$r) === ['mensaje'=>'ids validos',['empresa_id'=>1],['empresa_id']], 'convierte copia a array');
    exigir($r instanceof stdClass && $r->empresa_id === 1, 'no modifica objeto externo');
});
caso('ids_registro_texto_rechaza', static function (): void {
    error_esperado((new validacion())->valida_ids(['id'],'texto'), "Error: 'registro' debe ser un array u objeto, no un string");
});
caso('ids_keys_vacios_rechaza', static function (): void {
    error_esperado((new validacion())->valida_ids([],['id'=>1]), "Error: 'keys' está vacío");
});
caso('ids_key_ausente_rechaza', static function (): void {
    error_esperado((new validacion())->valida_ids(['empresa_id'],[]), 'Error: no existe empresa_id');
});
caso('booleano_real_false_aceptado', static function (): void { exito((new validacion())->valida_bool(false)); });
caso('booleano_texto_rechazado', static function (): void {
    error_esperado((new validacion())->valida_bool('false'), 'Error el valor no es un booleano');
});
caso('numero_decimal_y_cero_aceptados', static function (): void {
    $v=new validacion(); exito($v->valida_numeric('12.50')); exito($v->valida_numeric(0));
});
caso('numero_texto_rechazado', static function (): void {
    error_esperado((new validacion())->valida_numeric('doce'), 'Error el valor no es un numero');
});
caso('importe_positivo_decimal_y_cero_rechazado', static function (): void {
    $v=new validacion();exito($v->valida_double_mayor_0('12.50'));
    error_esperado($v->valida_double_mayor_0('0'), 'Error el 0 debe ser mayor a 0');
});
caso('importe_no_negativo_cero_aceptado', static function (): void { exito((new validacion())->valida_double_mayor_igual_0('0')); });
caso('fecha_iso_con_espacios_y_tipo_datetime', static function (): void {
    $v=new validacion();exito($v->valida_fecha(' 2026-12-07 '));
    exito($v->valida_fecha('2026-12-07T12:34:56','fecha_hora_min_sec_t'));
});
caso('fecha_array_rechaza_sin_cast', static function (): void {
    error_esperado((new validacion())->valida_fecha([]), 'Error la fecha debe ser un texto');
});
caso('fecha_null_rechaza', static function (): void {
    error_esperado((new validacion())->valida_fecha(null), 'Error la fecha debe ser un texto');
});
caso('fecha_mes_fuera_de_formato_rechaza', static function (): void {
    error_esperado((new validacion())->valida_fecha('2026-13-07'), 'Error fecha invalida');
});
caso('fecha_semantica_regex_original_no_calendario', static function (): void {
    // Caracteriza el contrato existente: el paquete comprueba forma, no validez del calendario.
    exito((new validacion())->valida_fecha('2026-02-31'));
});
caso('rango_invertido_rechaza', static function (): void {
    error_esperado((new validacion())->valida_rango_fecha(['fecha_inicial'=>'2026-12-08','fecha_final'=>'2026-12-07']),
        'Error la fecha inicial no puede ser mayor a la final');
});
caso('rfc_formato_moral_y_fisica', static function (): void {
    $v=new validacion();exigir($v->rfc('AAA010101AAA') && $v->rfc('AAAA010101AAA'), 'formatos sintéticos moral y física');
    exigir(!$v->rfc('invalido'), 'rechaza formato incorrecto');
});
caso('correo_sintetico_valido_y_rechazo', static function (): void {
    $v=new validacion();exito($v->valida_correo('qa@example.invalid'));
    error_esperado($v->valida_correo('sin-arroba'), 'Error el correo es invalido');
});
caso('codigo_longitud_dinamica_preserva_ceros', static function (): void {
    $v=new validacion();exigir($v->cod_int_0_n_numbers(4,'0012') === true, 'ceros de código no se pierden');
    exigir($v->cod_int_0_n_numbers(4,'012') === false, 'longitud exacta requerida');
});
caso('codigo_longitud_cero_rechaza_con_error', static function (): void {
    error_esperado((new validacion())->cod_int_0_n_numbers(0,'1'), 'Error longitud debe ser mayor a 0');
});
caso('helper_codigos_patron_y_no_mutacion_externa', static function (): void {
    $p=[];exigir((new _codigos())->init_cod_int_0_n_numbers(4,$p) === '/^[0-9]{4}$/', 'patrón público del helper');
    exigir($p===[], 'argumento se recibe por valor');
});
caso('helper_codigos_longitud_invalida', static function (): void {
    error_esperado((new _codigos())->init_cod_int_0_n_numbers(-1,[]), 'Error: la longitud debe ser mayor a 0');
});
caso('campo_obligatorio_cero_devuelve_lista_original', static function (): void {
    exigir((new validacion())->valida_campo_obligatorio(['importe'],['importe'=>0],'factura')===['importe'], 'cero es dato y éxito devuelve claves');
});
caso('error_previo_no_se_borra_en_validacion_exitosa', static function (): void {
    $validador = new validacion();
    errores::$error=true;exigir($validador->valida_existencia_keys(['id'],['id'=>1])===true,'resultado actual válido');
    exigir(errores::$error,'mantiene señal de error anterior para el consumidor');
});
caso('plural_y_modelado_heredan_singular_real', static function (): void {
    foreach ([new validaciones(),new \gamboamartin\administrador\modelado\validaciones()] as $v) {
        exigir($v instanceof validacion,'consumidor hereda clase singular');
        exigir((new ReflectionMethod($v,'valida_ids'))->getDeclaringClass()->getName()===validacion::class,'método heredado proviene del singular');
        exito($v->valida_existencia_keys(['total'],['total'=>0]));
    }
});
caso('plural_real_propaga_clave_faltante_singular', static function (): void {
    error_esperado((new validaciones())->valida_existencia_keys(['folio'],[]),'Error folio no existe en el registro');
    exigir(str_contains($_SESSION['error_resultado'][0]['class'],validacion::class),'origen del error singular acreditado');
});
caso('where_y_administrador_consumidores_reales_cero', static function (): void {
    foreach ([new where(),new \base\orm\where()] as $w) {
        sql_esperado($w->filtro_especial_sql([], [['t.total'=>['operador'=>'>=','valor'=>0]]]), " t.total >= '0' ");
    }
});
caso('where_y_administrador_propagan_clave_ausente', static function (): void {
    foreach ([new where(),new \base\orm\where()] as $w) {
        errores::$error=false;errores::$out=[];$_SESSION=[];
        $r=$w->filtro_especial_sql([], [['t.id'=>['operador'=>'=']]]);
        error_esperado($r,'Error filtro');
        exigir(causa($r)['mensaje_limpio']==='Error valor no existe en el registro','causa original del validador heredado');
    }
});
caso('fuentes_reales_y_aislamiento_sin_config', static function () use ($vendor,$fuentes): void {
    foreach ($fuentes as $clase=>$archivo) {
        exigir(class_exists($clase),'fuente real cargable');
        exigir(realpath((new ReflectionClass($clase))->getFileName())===realpath($vendor.'/'.$archivo),'archivo Composer exacto');
    }
    exigir(!class_exists('config\\database',false)&&!class_exists('config\\generales',false),'sin configuración privada');
    exigir(!class_exists('gamboamartin\\test\\test',false),'sin test que abre conexión');
    exigir(session_status()===PHP_SESSION_NONE,'sin sesión PHP persistida');
    $permitidos=[realpath(__FILE__),realpath($vendor.'/composer/ClassLoader.php'),realpath($vendor.'/composer/autoload_psr4.php')];
    foreach ($fuentes as $archivo) {$permitidos[]=realpath($vendor.'/'.$archivo);}
    exigir(array_diff(array_map('realpath',get_included_files()),$permitidos)===[],'solo fuentes declaradas');
});
$registro=json_decode(file_get_contents(__DIR__.'/registro.json'),true,512,JSON_THROW_ON_ERROR);
exigir($ejecutados===$registro['casos'],'identidad y orden registrados');
exigir(count($ejecutados)===$registro['casos_previstos'],'total completo registrado');
$hashes=[];foreach($fuentes as$archivo){$hashes[$archivo]=hash_file('sha256',$vendor.'/'.$archivo);}
echo 'PASS validacion_satis: '.count($ejecutados).' casos, '.$aserciones." assertions.\n";
echo json_encode(['php'=>PHP_VERSION,'sha256'=>$hashes],JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
