<?php
declare(strict_types=1);

use Ivitec\Demo\{Entorno, Guarda, Recorrido};

require dirname(__DIR__, 3).'/vendor/autoload.php';
require __DIR__.'/Entorno.php';
require __DIR__.'/Recorrido.php';
require __DIR__.'/Guarda.php';

function exige(bool $correcto): void
{
    if (!$correcto) {
        throw new RuntimeException('Falló la comprobación de documentación.');
    }
}

function rechaza(callable $operacion, int $codigo): void
{
    try {
        $operacion();
    } catch (RuntimeException $error) {
        exige(!$error instanceof PDOException && $error->getCode() === $codigo);
        return;
    }
    throw new RuntimeException('La solicitud debió ser rechazada.');
}

/** Datos de prueba exclusivos de la instancia efímera. */
function laboratorio(string $socket): PDO
{
    exige(str_starts_with(basename(dirname($socket)), 'aguaban-punto-qa-')
        && filetype($socket) === 'socket' && is_file(dirname($socket).'/mysql.pid'));
    $db = new PDO('mysql:unix_socket='.$socket.';charset=utf8mb4', 'root', '',
        [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES=>false]);
    exige((int)$db->query('SELECT @@skip_networking')->fetchColumn() === 1);
    $db->exec("CREATE DATABASE demo_qa_docs; USE demo_qa_docs;
        CREATE TABLE adm_usuario(id BIGINT, user VARCHAR(50), adm_grupo_id BIGINT, status VARCHAR(20));
        CREATE TABLE adm_grupo(id BIGINT, codigo VARCHAR(50), root VARCHAR(20), status VARCHAR(20));
        CREATE TABLE adm_menu(id BIGINT, status VARCHAR(20));
        CREATE TABLE adm_seccion(id BIGINT, adm_menu_id BIGINT, descripcion VARCHAR(50), status VARCHAR(20));
        CREATE TABLE adm_accion(id BIGINT, adm_seccion_id BIGINT, descripcion VARCHAR(50), status VARCHAR(20), seguridad VARCHAR(20));
        CREATE TABLE adm_accion_grupo(adm_grupo_id BIGINT, adm_accion_id BIGINT, status VARCHAR(20));
        CREATE TABLE adm_session(id BIGINT, name VARCHAR(50), adm_usuario_id BIGINT, status VARCHAR(20));
        CREATE TABLE fc_prefactura(id BIGINT PRIMARY KEY, usuario_alta_id BIGINT, estado VARCHAR(20));
        INSERT INTO adm_usuario VALUES (7,'documentacion',4,'activo');
        INSERT INTO adm_grupo VALUES (4,'DOC','inactivo','activo');
        INSERT INTO adm_menu VALUES (1,'activo');
        INSERT INTO adm_seccion VALUES (1,1,'fc_prefactura','activo');
        INSERT INTO adm_accion VALUES (1,1,'consulta','activo','activo'),(2,1,'modifica','activo','activo'),
            (3,1,'modifica_bd','activo','activo'),(4,1,'alta','activo','activo'),
            (5,1,'plantilla_pedido','activo','activo'),(6,1,'importar_pedido','activo','activo');
        INSERT INTO adm_accion_grupo VALUES (4,1,'activo'),(4,2,'activo'),(4,3,'activo'),
            (4,4,'activo'),(4,5,'activo'),(4,6,'activo');
        INSERT INTO adm_session VALUES (1,'1234567890',7,'activo'),(2,'1234567891',7,'activo'),
            (3,'1234567892',7,'activo');
        INSERT INTO fc_prefactura VALUES (100,7,'borrador')");
    $db->exec(file_get_contents(__DIR__.'/schema.sql'));
    return $db;
}

function configuracion(): array
{
    $config = ['usuario'=>'documentacion', 'grupo'=>'DOC', 'base'=>'demo_qa_docs', 'host'=>'demo.invalid',
        'ruta'=>'/demo-qa/documentacion/', 'vigencia'=>1200, 'version'=>'qa', 'escenarios'=>Entorno::ESCENARIOS];
    Entorno::validar($config);
    foreach ([['base'=>'ivitec'], ['host'=>'facturacion3.konsulta.invalid'], ['ruta'=>'/'], ['vigencia'=>1201]] as $cambio) {
        rechaza(fn() => Entorno::validar($cambio + $config), 0);
    }
    return $config;
}

function comprobar_rutas(Guarda $guardia, array $config, string $cookie): void
{
    $_SERVER = ['HTTP_HOST'=>$config['host'], 'HTTPS'=>'on', 'REQUEST_METHOD'=>'GET',
        'REQUEST_URI'=>$config['ruta'].'index.php'];
    $_GET = ['seccion'=>'fc_prefactura','accion'=>'consulta','registro_id'=>'101','session_id'=>'1234567890'];
    $_COOKIE = [Recorrido::COOKIE=>$cookie];
    $guardia->aplicar();
    $_GET['registro_id'] = '100';
    rechaza(fn() => $guardia->aplicar(), 403);
    $_GET['registro_id'] = '101';
    $_GET['seccion'] = 'adm_usuario';
    rechaza(fn() => $guardia->aplicar(), 403);
    $_GET['seccion'] = 'fc_prefactura';
    $_GET['accion'] = 'modifica_bd';
    rechaza(fn() => $guardia->aplicar(), 403);
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $guardia->aplicar();
    rechaza(fn() => $guardia->validarAccion('modifica_bd','prefactura-consulta'), 403);
    $_SERVER['REQUEST_URI'] = '/index.php';
    rechaza(fn() => $guardia->aplicar(), 403);
}

function comprobar(PDO $db, array $config): void
{
    $r = new Recorrido($db, $config);
    $cookie = str_repeat('a', 64);
    $usuario = $r->autorizar('prefactura-envio', 'floreria');
    rechaza(fn() => $r->autorizar('timbrar', 'floreria'), 403);
    rechaza(fn() => $r->autorizar('prefactura-envio', 'otro'), 403);
    $r->reservar($usuario, '1234567890', $cookie, 'prefactura-envio', 'floreria');
    $fila = $r->validar('1234567890', $cookie);
    rechaza(fn() => $r->validar('1234567891', $cookie), 401);
    rechaza(fn() => $r->validar('1234567890', str_repeat('b', 64)), 401);
    $semilla = static function (PDO $db, int $id, string $caso): int {
        exige($db->inTransaction() && $id === 7 && $caso === 'floreria');
        $db->exec("INSERT INTO fc_prefactura VALUES (101,7,'borrador')");
        return 101;
    };
    exige($r->preparar($fila, $semilla) === 101);
    exige($r->preparar($r->activo(), $semilla) === 101);
    comprobar_rutas(new Guarda($r, $config), $config, $cookie);
    $db->exec("UPDATE adm_accion_grupo SET status='inactivo' WHERE adm_accion_id=3");
    rechaza(fn() => $r->validar('1234567890', $cookie), 403);
    $r->depurar();
    exige($r->activo() === null && (int)$db->query('SELECT id FROM fc_prefactura')->fetchColumn() === 100);
    exige((int)$db->query('SELECT id FROM adm_session')->fetchColumn() === 2);
    $r->reservar($usuario, '1234567891', $cookie, 'listar', 'papeleria');
    exige($r->preparar($r->activo(), $semilla) === 0);
    $db->exec('UPDATE demo_recorrido SET vence=0');
    rechaza(fn() => $r->validar('1234567891', $cookie), 401);
    $r->depurar();
    exige($r->activo() === null);
    comprobar_pedido($db, $config, $r, $cookie);
}

function comprobar_pedido(PDO $db, array $config, Recorrido $r, string $cookie): void
{
    $usuario = $r->autorizar('pedido-excel', 'pedido-demo');
    rechaza(fn() => $r->autorizar('pedido-excel', 'papeleria'), 403);
    $r->reservar($usuario, '1234567892', $cookie, 'pedido-excel', 'pedido-demo');
    exige($r->preparar($r->activo(), fn() => throw new RuntimeException()) === 0);
    $guardia = new Guarda($r, $config);
    $_SERVER = ['HTTP_HOST'=>$config['host'], 'HTTPS'=>'on', 'REQUEST_METHOD'=>'GET',
        'REQUEST_URI'=>$config['ruta'].'index.php'];
    $_GET = ['seccion'=>'fc_prefactura', 'accion'=>'alta', 'session_id'=>'1234567892'];
    $_COOKIE = [Recorrido::COOKIE=>$cookie];
    $guardia->aplicar();
    $_GET['accion'] = 'plantilla_pedido';
    $guardia->aplicar();
    $_GET['accion'] = 'importar_pedido';
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_POST = ['csrf'=>str_repeat('a', 64)];
    $_FILES = ['pedido'=>['name'=>'pedido-demo.xlsx']];
    $guardia->aplicar();
    $_GET['accion'] = 'alta_bd';
    rechaza(fn() => $guardia->aplicar(), 403);
    $db->exec("UPDATE adm_accion_grupo SET status='inactivo' WHERE adm_accion_id=6");
    rechaza(fn() => $r->autorizar('pedido-excel', 'pedido-demo'), 403);
    $r->depurar();
    exige($r->activo() === null && (int)$db->query('SELECT COUNT(*) FROM fc_prefactura')->fetchColumn() === 1);
}

comprobar(laboratorio($argv[1]), configuracion());
echo "PASS_DEMO_DOCUMENTACION\n";
