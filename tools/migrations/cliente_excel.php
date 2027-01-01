<?php
declare(strict_types=1);

// Opt-in por destino. Este archivo jamás se incluye desde el módulo web.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
ini_set('display_errors','0');
$opciones=getopt('',['database:','groups:','apply','journal:','rollback-journal:']);
require dirname(__DIR__,2).'/config/database.php';
require __DIR__.'/_cliente_excel.php';
$archivo=null;
try {
    $db=new \config\database();
    if(($opciones['database']??null)!==$db->db_name)throw new RuntimeException('Indica --database con el nombre exacto de la base configurada.');
    $pdo=new PDO('mysql:host='.$db->db_host.';dbname='.$db->db_name.';charset=utf8mb4',$db->db_user,$db->db_password,
        [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
    if(isset($opciones['rollback-journal'])) {
        if(isset($opciones['apply'])||isset($opciones['journal'])||isset($opciones['groups']))throw new RuntimeException('La reversa debe ejecutarse separada de una instalación.');
        $ruta=$opciones['rollback-journal'];
        if(!is_string($ruta)||!is_file($ruta)||is_link($ruta)||(fileperms($ruta)&0077)!==0)throw new RuntimeException('El diario de reversa debe ser un archivo privado.');
        $diario=json_decode(file_get_contents($ruta),true,512,JSON_THROW_ON_ERROR);
        (new ClienteExcelMigracion($pdo))->revertir($diario);
        echo 'CATALOGO_REVERTIDO',PHP_EOL;
        exit;
    }
    $grupos=[];
    if(isset($opciones['groups'])) {
        if(!is_string($opciones['groups'])||preg_match('/^[1-9][0-9]*(?:,[1-9][0-9]*)*$/D',$opciones['groups'])!==1)throw new RuntimeException('Usa --groups=ID,ID con perfiles explícitos.');
        foreach(explode(',',$opciones['groups'])as$id) {
            $v=filter_var($id,FILTER_VALIDATE_INT);if(!is_int($v)||$v<=0)throw new RuntimeException('Identificador de perfil fuera de rango.');$grupos[]=$v;
        }
    }
    if (count($grupos) !== 1 || (isset($opciones['journal']) && !isset($opciones['apply']))) {
        throw new RuntimeException('Indica un grupo y usa diario solo con --apply.');
    }
    $guardar=null;
    if(isset($opciones['apply'])) {
        $ruta=$opciones['journal']??null;
        $padre=is_string($ruta)?realpath(dirname($ruta)):false;
        $raiz=realpath(dirname(__DIR__,2));
        if(!is_string($ruta)||!str_starts_with($ruta,'/')||!$padre||!is_dir($padre)
            ||($padre===$raiz||str_starts_with($padre,$raiz.'/'))
            ||(fileperms($padre)&0077)!==0||is_link($ruta)||file_exists($ruta)) {
            throw new RuntimeException('Usa --journal=/directorio-privado/diario-nuevo.json fuera de la aplicación, con directorio 0700.');
        }
        $archivo=fopen($ruta,'x');
        if($archivo===false)throw new RuntimeException('No se pudo reservar el diario privado.');
        chmod($ruta,0600);
        $guardar=static function(array $diario)use($archivo):void {
            $json=json_encode($diario,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;
            if(fwrite($archivo,$json)!==strlen($json)||!fflush($archivo)||!fsync($archivo))throw new RuntimeException('No se pudo conservar el diario; se revierte el catálogo.');
        };
    }
    $resultado=(new ClienteExcelMigracion($pdo))->preparar($grupos,isset($opciones['apply']),$guardar);
    unset($resultado['filas_nuevas']);
    echo json_encode($resultado,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),PHP_EOL;
}catch(Throwable $error) {
    fwrite(STDERR,'No se pudo preparar el importador de clientes: '.($error instanceof PDOException?'revisa compatibilidad y permisos de la base.':$error->getMessage()).PHP_EOL);
    exit(1);
}finally {if(is_resource($archivo))fclose($archivo);}
