<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models {
    use PDO;

    /** Doble del catálogo. La persistencia, las carreras de versión y la ACL del integrador usan MySQL. */
    final class _telegram_usuarios_api
    {
        public function __construct(private readonly PDO $db, private readonly int $integrador, private readonly string $interfaz)
        {
        }

        public function permisos(int $usuario, bool $bloquea = false): array
        {
            $q = $this->db->prepare("SELECT u.id,u.nombre,u.adm_grupo_id,g.descripcion FROM adm_usuario u
                JOIN fc_telegram_alcance a ON a.usuario_id=u.id AND a.integrador_id=? AND a.activo=1
                JOIN adm_grupo g ON g.id=u.adm_grupo_id AND g.status='activo'
                WHERE u.id=? AND u.status='activo'" . ($bloquea ? ' FOR UPDATE' : ''));
            $q->execute([$this->integrador,$usuario]);
            $u = $q->fetch(PDO::FETCH_ASSOC);
            if (!$u) {
                throw new _cliente_error_api('Usuario fuera del ámbito.',404,'USUARIO_NO_ENCONTRADO');
            }
            return [
                'interfaz'=>$this->interfaz, 'usuario'=>['id'=>(string)$u['id'],'nombre'=>$u['nombre'],'activo'=>true],
                'grupo'=>['id'=>(string)$u['adm_grupo_id'],'nombre'=>$u['descripcion']],
                'revision_permisos'=>'r' . $u['adm_grupo_id'], 'permisos'=>['facturas.consultar'],
            ];
        }
    }
}

namespace {
    use gamboamartin\facturacion\models\_cliente_error_api;
    use gamboamartin\facturacion\models\_telegram_vinculos_api;

    foreach (['_cliente_error_api','_telegram_sesion_api','_telegram_vinculos_api'] as $clase) {
        require dirname(__DIR__,2) . "/orm/$clase.php";
    }

    function comprueba(bool $condicion, string $mensaje): void
    {
        if (!$condicion) {
            throw new RuntimeException($mensaje);
        }
    }

    function rechaza(string $codigo, int $estado, Closure $operacion): void
    {
        try {
            $operacion();
        } catch (_cliente_error_api $e) {
            comprueba($e->codigo === $codigo && $e->getCode() === $estado, 'Estado o código inesperado: ' . $e->codigo);
            return;
        }
        throw new RuntimeException('La operación debió fallar con ' . $codigo);
    }

    $socket = $argv[1] ?? '';
    if (!preg_match('#\A/tmp/telegram-vinculos-[A-Za-z0-9_\-]+/mysql\.sock\z#D',$socket)) {
        throw new RuntimeException('Se requiere el socket del laboratorio efímero.');
    }
    $db = new PDO("mysql:unix_socket=$socket;dbname=telegram_ficticia;charset=utf8mb4", 'root', '',
        [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
    $db->exec("INSERT INTO fc_telegram_config (id,interfaz) VALUES (1,'ivitec')");
    $db->exec("INSERT INTO fc_telegram_alcance (integrador_id,usuario_id) VALUES (8,42),(8,43),(9,43)");
    $a = new _telegram_vinculos_api($db,8,'ivitec');
    $b = new _telegram_vinculos_api($db,9,'ivitec');
    $telegram = '9007199254740999';
    $alta = ['alta_id'=>'125','usuario_id'=>'42','revision_permisos'=>'r2'];
    rechaza('VINCULO_NO_ENCONTRADO',404,fn() => $a->consulta($telegram));
    rechaza('VINCULO_PRECONDICION_REQUERIDA',412,fn() => $a->put($telegram,$alta,null,null,'sin-etag'));
    rechaza('USUARIO_NO_ENCONTRADO',404,fn() => $b->put($telegram,$alta,null,'*','ajeno'));
    rechaza('ID_INVALIDO',400,fn() => $a->put($telegram,['alta_id'=>'18446744073709551616'] + $alta,null,'*','invalida'));
    $primera = $a->put($telegram,$alta,null,'*','alta-125');
    comprueba($primera['telegram_id'] === $telegram && $primera['revision'] === 1 && $primera['usuario']['id'] === '42',
        'El titular o el alta inicial no se conservaron.');
    comprueba($a->put($telegram,$alta,null,'*','alta-125') == $primera, 'El reintento alteró el resultado.');
    $cambio = ['alta_id'=>'125','usuario_id'=>'43','revision_permisos'=>'r4'];
    rechaza('IDEMPOTENCIA_CONFLICTO',409,fn() => $a->put($telegram,$cambio,$primera['etag'],null,'alta-125'));
    rechaza('VINCULO_REVISION_OBSOLETA',412,fn() => $a->put($telegram,$cambio,null,'*','nuevo-choque'));
    $db->exec("UPDATE adm_usuario SET adm_grupo_id=4 WHERE id=42");
    comprueba($a->consulta($telegram)['grupo']['id'] === '4','GET debe devolver el grupo vigente.');
    rechaza('REVISION_PERMISOS_OBSOLETA',412,fn() => $a->put($telegram,$alta,$primera['etag'],null,'rev-antigua'));

    $sql = $db->prepare("INSERT INTO fc_telegram_sesion (token_hash,vinculo_id,revision,expira_en,integrador_id,interfaz)
        VALUES (?,?,?,UTC_TIMESTAMP(6)+INTERVAL 5 MINUTE,8,'ivitec')");
    $sql->execute([str_repeat('a',64),$primera['vinculo_id'],1]);
    $segunda = $a->put($telegram,$cambio,$primera['etag'],null,'cambio-125');
    comprueba($segunda['vinculo_id'] === $primera['vinculo_id'] && $segunda['revision'] === 2
        && $segunda['usuario']['id'] === '43','El cambio no conservó el vínculo ni incrementó su versión.');
    comprueba((int)$db->query('SELECT COUNT(*) FROM fc_telegram_sesion')->fetchColumn() === 0,'La sesión anterior sobrevivió al cambio.');
    rechaza('VINCULO_REVISION_OBSOLETA',412,fn() => $a->delete($telegram,$primera['etag'],'baja-desfasada'));
    rechaza('VINCULO_NO_ENCONTRADO',404,fn() => $b->consulta($telegram));
    $sql->execute([str_repeat('b',64),$segunda['vinculo_id'],2]);

    $terna = $a->put($telegram,['alta_id'=>'126'] + $cambio,$segunda['etag'],null,'alta-126');
    comprueba($terna['vinculo_id'] !== $segunda['vinculo_id'] && $terna['revision'] === 1 && $terna['alta_id'] === '126',
        'Una alta nueva heredó el identificador o la revisión anteriores.');
    rechaza('ALTA_HISTORICA',409,fn() => $a->put($telegram,$cambio,$terna['etag'],null,'recuperar-alta-anterior'));
    comprueba((int)$db->query('SELECT COUNT(*) FROM fc_telegram_sesion')->fetchColumn() === 0,'Sobrevivieron sesiones de un alta anterior.');
    $db->exec("UPDATE fc_telegram_alcance SET activo=0 WHERE integrador_id=8 AND usuario_id=43");
    comprueba($a->consulta($telegram)['estado'] === 'no_disponible' && $a->consulta($telegram)['usuario'] === null,
        'Se expuso el usuario que salió del ámbito.');
    $baja = $a->delete($telegram,$terna['etag'],'revoca-126');
    comprueba($baja['estado'] === 'revocado' && $baja['revision'] === 2,'El integrador no pudo revocar un destino fuera del ámbito.');
    comprueba($a->delete($telegram,$terna['etag'],'revoca-126') == $baja,'La baja repetida cambió el resultado.');
    comprueba((int)$db->query('SELECT COUNT(*) FROM fc_telegram_vinculo')->fetchColumn() === 2
        && (int)$db->query('SELECT COUNT(*) FROM fc_telegram_operacion')->fetchColumn() === 4,
        'Se perdió historial o las repeticiones duplicaron auditoría.');
    $db->exec("UPDATE adm_accion_grupo SET status='inactivo' WHERE adm_grupo_id=1");
    rechaza('INTEGRADOR_SIN_PERMISO',403,fn() => $a->delete($telegram,$terna['etag'],'revoca-126'));
    echo "PASS_TELEGRAM_VINCULOS aislamiento, revisión, idempotencia, alta nueva y revocación\n";
}
