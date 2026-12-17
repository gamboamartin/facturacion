<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use config\database;
use DomainException;
use PDO;
use PDOException;
use RuntimeException;

final class _guardia_timbrado_documento
{
    public static function existe(PDO $link): bool
    {
        try {
            $q = $link->query('SELECT 1 FROM fc_timbrado_documento_api LIMIT 0');
            if (!$q) {
                if (($link->errorInfo()[1] ?? null) === 1146) return false;
                throw new RuntimeException('No se pudo comprobar la protección de timbrado');
            }
            return true;
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? null) === 1146) return false;
            throw $e;
        }
    }

    public static function ejecutar(PDO $link, _tipo_cfdi_api $tipo, int $id, callable $timbrado): mixed
    {
        $base = $link->query('SELECT DATABASE()')->fetchColumn();
        $nombre = 'fc_t_' . substr(hash('sha256', $base . ':' . $tipo->value . ':' . $id),0,55);
        $q = $link->prepare('SELECT GET_LOCK(?,0)');
        $q->execute([$nombre]);
        if ((int)$q->fetchColumn() !== 1) throw new DomainException('Hay un timbrado en curso para este documento',409);
        try {
            $q = $link->prepare('SELECT 1 FROM fc_timbrado_documento_api WHERE seccion=? AND documento_id=?');
            $q->execute([$tipo->value,$id]);
            if ($q->fetchColumn()) {
                throw new DomainException('Ya se inició un envío al PAC. Verifique el timbre antes de volver a solicitarlo',409);
            }
            return $timbrado();
        } finally {
            $q = $link->prepare('SELECT RELEASE_LOCK(?)');
            $q->execute([$nombre]);
            $q->fetchColumn();
        }
    }

    /** El aviso permanece incluso si el PAC contesta tarde o la transacción fiscal local se revierte. */
    public static function reserva(_tipo_cfdi_api $tipo,int $id): void
    {
        $c = new database();
        $durable = new PDO("mysql:host={$c->db_host};dbname={$c->db_name};charset=utf8mb4",
            $c->db_user,$c->db_password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
        $q = $durable->prepare('INSERT INTO fc_timbrado_documento_api (seccion,documento_id,adm_usuario_id) VALUES (?,?,?)');
        $q->execute([$tipo->value,$id,(int)($_SESSION['usuario_id'] ?? 0)]);
    }
}
