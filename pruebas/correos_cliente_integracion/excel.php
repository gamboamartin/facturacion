<?php
declare(strict_types=1);

use gamboamartin\facturacion\models\_cliente_excel as Formato;
use gamboamartin\facturacion\models\_cliente_excel_importador as Importador;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx as Escritor;

function catalogos_excel(PDO $p, Closure $insert): void
{
    require_once '/var/www/html/facturacion/tools/migrations/_cliente_excel.php';
    $p->exec(file_get_contents('/var/www/html/facturacion/tools/migrations/sql/com_cliente_operacion_api.sql'));
    $p->exec("CREATE TABLE doc_acl_tipo_documento(id INT PRIMARY KEY, adm_grupo_id INT);
        ALTER TABLE adm_grupo ADD solo_mi_info VARCHAR(20) DEFAULT 'inactivo';
        UPDATE adm_grupo SET codigo='PA',root='activo' WHERE id=2;
        UPDATE adm_usuario SET adm_grupo_id=2 WHERE id=1;
        UPDATE dp_cp SET descripcion='01234';
        UPDATE dp_municipio SET descripcion='Municipio QA';
        UPDATE dp_colonia SET descripcion='Centro';
        UPDATE dp_calle SET descripcion='Calle QA';
        UPDATE cat_sat_tipo_persona SET codigo='PM';
        UPDATE cat_sat_uso_cfdi SET codigo='G03';
        UPDATE cat_sat_tipo_de_comprobante SET codigo='I';
        UPDATE cat_sat_metodo_pago SET codigo='PUE';
        UPDATE com_tipo_cliente SET codigo='QA',descripcion='Distribuidor',predeterminado='activo';");
    $_SESSION['grupo_id'] = 2;
    foreach (['lista','alta','alta_bd','descarga_layout','importa_previo_muestra','importa_result'] as $i=>$accion) {
        $id = 30 + $i;
        $insert('adm_accion', ['id'=>$id,'descripcion'=>$accion,'codigo'=>'QA-EX-'.$id,
            'codigo_bis'=>'QA-EX-'.$id,'seguridad'=>'activo','status'=>'activo','es_view'=>'activo']);
        $p->prepare("INSERT INTO adm_accion_grupo(codigo,descripcion,adm_grupo_id,adm_accion_id,status,
            predeterminado,usuario_alta_id,usuario_update_id) VALUES (?, ?,2,?,'activo','inactivo',1,1)")
            ->execute(['QA-EX-'.$id,$accion,$id]);
    }
    $migracion = new ClienteExcelMigracion($p);
    $plan = $migracion->preparar([2], false);
    check($plan['acciones']===['importar_excel'], 'Plan de permisos');
    $diario = [];
    $migracion->preparar([2], true, static function(array $datos) use (&$diario): void { $diario=$datos; });
    check($migracion->preparar([2],false)['permisos']===[], 'Migración repetida');
    $migracion->revertir($diario);
    check($migracion->preparar([2],false)['acciones']===['importar_excel'], 'Reversión incompleta');
    $migracion->preparar([2], true, static fn(array $diario)=>null);
}

function fila_excel(int $n): array
{
    return ['rfc'=>sprintf('QAQ010101%03d',$n),'razon_social'=>"D'Prueba Ñ $n",'tipo_persona'=>'Moral',
        'telefono'=>'5512345678','cp'=>'01234','municipio'=>'Municipio QA','colonia'=>'Centro',
        'calle'=>'Calle QA','numero_exterior'=>'24 A','numero_interior'=>'','correo'=>"qa$n@example.invalid",
        'tipo_cliente'=>'Distribuidor','regimen_fiscal'=>'601','moneda'=>'MXN','forma_pago'=>'03',
        'metodo_pago'=>'PUE','uso_cfdi'=>'G03','tipo_comprobante'=>'I'];
}

function libro_excel(array $filas): string
{
    $ruta = tempnam('/tmp','qa-excel-');
    file_put_contents($ruta, Formato::plantilla(1000));
    $libro = (new Xlsx())->load($ruta);
    $hoja = $libro->getSheet(0);
    foreach ($filas as $n=>$fila) {
        foreach (array_keys(Formato::COLUMNAS) as $i=>$campo) {
            $hoja->setCellValueExplicit(chr(65+$i).$n, $fila[$campo], DataType::TYPE_STRING);
        }
    }
    (new Escritor($libro))->save($ruta);
    $libro->disconnectWorksheets();
    return $ruta;
}

catalogos_excel($p,$insert);
$servicio = new Importador($p,1,2,'https://qa.invalid/');
run_case('excel_alta_real_y_reintento', function() use ($p,$servicio) {
    $ruta = libro_excel([2=>fila_excel(1), 4=>['razon_social'=>'D’Prueba Á']+fila_excel(2)]);
    $vista = $servicio->revisar($ruta);
    check($vista['listas']===2, json_encode($vista,JSON_UNESCAPED_UNICODE));
    $resultado = $servicio->confirmar($ruta,$vista);
    check($resultado['altas']===2 && $resultado['correos']===2,'Alta real');
    check($servicio->confirmar($ruta,$vista)['repetida'], 'Repetición no recuperada');
    $datos = $p->query("SELECT c.razon_social, c.cp, f.codigo, s.cp, s.dp_calle_pertenece_id FROM com_cliente c
        JOIN com_sucursal s ON s.com_cliente_id=c.id JOIN cat_sat_forma_pago f ON f.id=c.cat_sat_forma_pago_id
        WHERE c.rfc IN ('QAQ010101001','QAQ010101002') ORDER BY c.rfc")->fetchAll(PDO::FETCH_NUM);
    check(array_column($datos,0)===["D'Prueba Ñ 1",'D’Prueba Á'], 'No se conservaron apóstrofos y acentos');
    foreach ($datos as $fila) {
        check(array_slice($fila,1,3)===['01234','03','01234'] && (int)$fila[4]===1, 'CP, pago o calle alterados');
    }
    check(array_column($vista['detalle'],'fila')===[2,4], 'Se perdieron las filas originales');
    $auditoria = $p->query("SELECT usuario_id,grupo_id,operacion,respuesta,campos FROM com_cliente_operacion_api")->fetch();
    check((int)$auditoria['usuario_id']===1 && (int)$auditoria['grupo_id']===2
        && $auditoria['operacion']==='IMPORTAR_EXCEL' && !str_contains($auditoria['respuesta'],'Prueba')
        && !str_contains($auditoria['campos'],'@'), 'Auditoría incompleta o con datos personales');
    unlink($ruta);
});

function medir_excel(PDO $p, callable $operacion): array
{
    $consultas = static fn()=> (int)$p->query("SHOW SESSION STATUS LIKE 'Questions'")->fetch(PDO::FETCH_NUM)[1];
    $antes = $consultas();
    memory_reset_peak_usage();
    $inicio = hrtime(true);
    $datos = $operacion();
    return [$datos, ['segundos'=>round((hrtime(true)-$inicio)/1e9,3),
        'pico_MiB'=>round(memory_get_peak_usage(true)/1048576,2), 'consultas'=>$consultas()-$antes-1]];
}

function conteos_excel(PDO $p): array
{
    $tablas = ['com_cliente','com_sucursal','com_email_cte','fc_receptor_email','not_receptor','com_cliente_operacion_api'];
    return array_map(static fn($tabla)=>(int)$p->query("SELECT COUNT(*) FROM $tabla")->fetchColumn(),$tablas);
}

function rechazar_excel(callable $operacion): void
{
    try {
        $operacion();
    } catch (InvalidArgumentException|DomainException $error) {
        check($error->getMessage() !== '', 'Falta explicación');
        return;
    }
    throw new RuntimeException('Se aceptó una operación inválida');
}

run_case('excel_validacion_sin_altas_y_diagnostico', function() use ($p,$servicio) {
    $antes = conteos_excel($p);
    $filas = [
        2=>fila_excel(10), 3=>fila_excel(10),
        4=>['rfc'=>'QAQ010101001']+fila_excel(11),
        5=>['rfc'=>'RFC inválido']+fila_excel(12),
        6=>['municipio'=>'Otro municipio']+fila_excel(13),
        7=>['correo'=>'correo inválido']+fila_excel(14),
        8=>['tipo_cliente'=>'','correo'=>'']+fila_excel(15),
        9=>['forma_pago'=>'00']+fila_excel(16),
        10=>['razon_social'=>"D'Prueba Ñ 1"]+fila_excel(25),
    ];
    $ruta = libro_excel($filas);
    $vista = $servicio->revisar($ruta);
    check($vista['duplicadas']===4 && $vista['errores']===4 && $vista['listas']===1,'Diagnósticos inválidos');
    check(isset($vista['detalle'][6]['defectos']['Tipo de cliente']),'No se mostró el valor predeterminado');
    $csv = \gamboamartin\facturacion\controllers\_cliente_excel_http::reporte($vista);
    check(!str_contains($csv,'D’Prueba') && !str_contains($csv,'@example.invalid') && str_contains($csv,'Corrección'),
        'Reporte con datos personales o incompleto');
    rechazar_excel(fn()=>$servicio->confirmar($ruta,$vista));
    check(conteos_excel($p)===$antes, 'La revisión de conflictos escribió');
    unlink($ruta);
});

run_case('excel_archivo_inseguro_y_estructura', function() use ($servicio) {
    foreach (['encabezado','formula','vacio'] as $caso) {
        $ruta = libro_excel($caso==='vacio'?[]:[2=>fila_excel(17)]);
        if ($caso !== 'vacio') {
            $libro = (new Xlsx())->load($ruta);
            $libro->getSheet(0)->setCellValue($caso==='formula'?'B2':'A1',$caso==='formula'?'=1+2':'');
            (new Escritor($libro))->save($ruta);
            $libro->disconnectWorksheets();
        }
        rechazar_excel(fn()=>$servicio->revisar($ruta));
        unlink($ruta);
    }
});

run_case('excel_vinculo_y_revocacion', function() use ($p,$servicio) {
    $ruta = libro_excel([2=>fila_excel(18)]);
    $otro = libro_excel([2=>fila_excel(19)]);
    $antes = conteos_excel($p);
    $vista = $servicio->revisar($ruta);
    rechazar_excel(fn()=>$servicio->confirmar($otro,$vista));
    rechazar_excel(fn()=>$servicio->confirmar($ruta,['vence'=>time()-1]+$vista));
    $p->exec("UPDATE org_empresa SET razon_social='Otro destino' WHERE id=1");
    rechazar_excel(fn()=>$servicio->confirmar($ruta,$vista));
    $p->exec("UPDATE org_empresa SET razon_social='EMISOR FICTICIO SIN VALIDEZ' WHERE id=1");
    $p->exec("UPDATE adm_accion SET status='inactivo' WHERE descripcion='importar_excel'");
    rechazar_excel(fn()=>$servicio->confirmar($ruta,$vista));
    rechazar_excel(fn()=>$servicio->revisar($ruta));
    $p->exec("UPDATE adm_accion SET status='activo' WHERE descripcion='importar_excel'");
    check(conteos_excel($p)===$antes,'Se guardó una operación sin autorización');
    unlink($ruta);
    unlink($otro);
});

function verifica_fallo_excel(PDO $p, array $antes, int $filas): void
{
    $antes[5]++;
    check(!$p->inTransaction() && conteos_excel($p)===$antes, 'Quedaron altas parciales o falta auditoría');
    $audit = $p->query('SELECT operacion,clave,respuesta,campos FROM com_cliente_operacion_api ORDER BY id DESC LIMIT 1')
        ->fetch(PDO::FETCH_ASSOC);
    $datos = json_decode($audit['respuesta'],true,8,JSON_THROW_ON_ERROR);
    check($audit['operacion']==='IMPORTAR_EXCEL_FALLO' && $audit['clave']===null && $audit['campos']==='[]'
        && $datos===['empresa'=>1,'filas'=>$filas,'altas'=>0,'correos'=>0], 'Auditoría del rechazo inválida');
}

run_case('excel_ambiguedad_y_revalidacion', function() use ($p,$servicio,$insert) {
    $ruta = libro_excel([2=>fila_excel(20)]);
    $vista = $servicio->revisar($ruta);
    $insert('dp_calle',['id'=>2,'codigo'=>'QA-VIA-2','codigo_bis'=>'QA-VIA-2','descripcion'=>'Calle QA']);
    $insert('dp_calle_pertenece',['id'=>2,'dp_calle_id'=>2,'codigo'=>'QA-CALLE-2','codigo_bis'=>'QA-CALLE-2','descripcion'=>'Referencia QA 2']);
    $cambio = $servicio->revisar($ruta);
    check($cambio['errores']===1 && str_contains($cambio['detalle'][0]['mensajes'][0]['causa'],'referencia'),
        'Referencia ambigua seleccionada');
    rechazar_excel(fn()=>$servicio->confirmar($ruta,$vista));
    $p->exec("UPDATE dp_calle_pertenece SET status='inactivo' WHERE id=2");
    $otro = libro_excel([2=>['razon_social'=>'Cliente concurrente']+fila_excel(20)]);
    $servicio->confirmar($otro,$servicio->revisar($otro));
    $antes = conteos_excel($p);
    rechazar_excel(fn()=>$servicio->confirmar($ruta,$vista));
    verifica_fallo_excel($p,$antes,1);
    unlink($ruta);
    unlink($otro);
});

run_case('excel_fallo_correo_y_reintento', function() use ($p,$servicio) {
    $ruta = libro_excel([2=>fila_excel(21),3=>fila_excel(22)]);
    $vista = $servicio->revisar($ruta);
    $antes = conteos_excel($p);
    $p->exec("CREATE TRIGGER fallo_excel BEFORE INSERT ON com_email_cte FOR EACH ROW
        BEGIN IF NEW.descripcion='qa22@example.invalid' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Fallo QA'; END IF; END");
    rechazar_excel(fn()=>$servicio->confirmar($ruta,$vista));
    verifica_fallo_excel($p,$antes,2);
    $p->exec('DROP TRIGGER fallo_excel');
    check($servicio->confirmar($ruta,$vista)['altas']===2, 'No se pudo reintentar tras rollback');
    check($servicio->confirmar($ruta,$vista)['repetida'], 'Reintento duplicado');
    unlink($ruta);
});

function confirmar_paralelo_excel(string $ruta, array $vista): int
{
    $pid = pcntl_fork();
    if ($pid < 0) throw new RuntimeException('No se pudo crear el segundo proceso');
    if ($pid > 0) return $pid;
    // El proceso hijo utiliza su propia conexión y no cierra el socket heredado del padre.
    $db = new PDO('mysql:unix_socket=/run/mysqld/mysqld.sock;dbname=qa_csd_integral;charset=utf8mb4','root','',
        [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
    $db->exec("SET SESSION sql_mode=''");
    $resultado = (new Importador($db,1,2,'https://qa.invalid/'))->confirmar($ruta,$vista);
    file_put_contents($ruta.'.json',json_encode($resultado, JSON_THROW_ON_ERROR));
    pcntl_exec('/usr/bin/true');
    throw new RuntimeException('No se pudo finalizar el proceso secundario');
}

foreach ([100,900] as $cantidad) {
    run_case('excel_lote_'.$cantidad, function() use ($p,$servicio,$cantidad,&$mediciones) {
        $filas = [];
        for ($i=0; $i<$cantidad; $i++) {
            $filas[$i+2] = ['rfc'=>sprintf('QAC010101%03d',$i+($cantidad===100?900:0))]+fila_excel($i+($cantidad===100?1003:103));
        }
        $ruta = libro_excel($filas);
        $antes = conteos_excel($p);
        [$vista, $mediciones[$cantidad]['revision']] = medir_excel($p,fn()=>$servicio->revisar($ruta));
        check($vista['listas']===$cantidad && $vista['filas']===$cantidad, 'Filas incorrectas');
        check(conteos_excel($p)===$antes, 'La vista previa escribió');
        $segundo = $cantidad===900 ? confirmar_paralelo_excel($ruta,$vista) : null;
        [$resultado,$mediciones[$cantidad]['confirmacion']] = medir_excel($p,fn()=>$servicio->confirmar($ruta,$vista));
        if ($segundo !== null) {
            check(pcntl_waitpid($segundo,$estado)===$segundo && pcntl_wifexited($estado) && pcntl_wexitstatus($estado)===0,
                'La solicitud simultánea no terminó correctamente');
            $otro = json_decode(file_get_contents($ruta.'.json'),true,8,JSON_THROW_ON_ERROR);
            unlink($ruta.'.json');
            check($otro['altas']===$cantidad && $otro['correos']===$cantidad && $otro['repetida']!==$resultado['repetida'],
                'Las dos confirmaciones no recuperaron el mismo resultado');
        }
        check($resultado['altas']===$cantidad && $resultado['correos']===$cantidad,'Conteos de alta');
        $altas = conteos_excel($p);
        check($altas[0]-$antes[0]===$cantidad && $altas[1]-$antes[1]===$cantidad && $altas[2]-$antes[2]===$cantidad,
            'No se guardaron clientes, sucursales y correos completos');
        check($servicio->confirmar($ruta,$vista)['repetida'] && conteos_excel($p)===$altas, 'Reintento duplicó altas');
        unlink($ruta);
    });
}
