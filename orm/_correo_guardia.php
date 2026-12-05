<?php

declare (strict_types=1);
namespace gamboamartin\facturacion\models;

use gamboamartin\errores\errores;
use PDO;
use RuntimeException;
use Throwable;
use WeakMap;
final class _correo_fallo extends RuntimeException
{
}
/** Exclusión por comprobante y evidencia durable por destinatario. */
final class _correo_guardia
{
    private static ?WeakMap $activos = null;
    private bool $validado = false;
    public function __construct(private readonly PDO $pdo)
    {
    }
    public function ejecutar(string $entidad, int $id, callable $operacion): mixed
    {
        $this->contexto($entidad, $id);
        if ($this->pdo->inTransaction()) {
            throw new _correo_fallo('No se envió correo: cierre la operación de base de datos anterior antes de enviar.');
        }
        $this->esquema();
        self::$activos ??= new WeakMap();
        $activos = self::$activos[$this->pdo] ?? [];
        $clave = $entidad . ':' . $id;
        if (isset($activos[$clave])) {
            return $operacion();
        }
        $base = $this->q('SELECT DATABASE()')->fetchColumn();
        if (!is_string($base) || $base === '') {
            throw new _correo_fallo('No se identificó la base del envío.');
        }
        $lock = 'fc_correo_' . substr(hash('sha256', $base . ':' . $clave), 0, 50);
        if ((int) $this->q('SELECT GET_LOCK(?,0)', [$lock])->fetchColumn() !== 1) {
            throw new _correo_fallo('Este comprobante se está enviando. Consulte su resultado antes de repetir.');
        }
        $activos[$clave] = true;
        self::$activos[$this->pdo] = $activos;
        $fallo = null;
        try {
            $this->sin_revision($entidad, $id);
            return $operacion();
        } catch (Throwable $e) {
            $fallo = $e;
            throw $e;
        } finally {
            $activos = self::$activos[$this->pdo] ?? [];
            unset($activos[$clave]);
            self::$activos[$this->pdo] = $activos;
            try {
                if ((int) $this->q('SELECT RELEASE_LOCK(?)', [$lock])->fetchColumn() !== 1) {
                    throw new _correo_fallo();
                }
            } catch (Throwable) {
                if ($fallo === null) {
                    throw new _correo_fallo('No se confirmó el cierre del envío. Consulte su resultado antes de repetir.');
                }
            }
        }
    }
    /** Preparación pura: respeta transacciones ajenas y retiene el rowlock hasta su commit. */
    public function preparar(string $entidad, int $id, callable $operacion): mixed
    {
        $this->contexto($entidad, $id);
        $this->esquema();
        $externa = $this->pdo->inTransaction();
        $save = 'correo_' . bin2hex(random_bytes(6));
        if ($externa) {
            $this->pdo->exec('SAVEPOINT ' . $save);
        } else {
            $this->pdo->beginTransaction();
        }
        try {
            if (!$this->q('SELECT id FROM ' . $entidad . ' WHERE id=? FOR UPDATE', [$id])->fetchColumn()) {
                throw new _correo_fallo('No existe el comprobante del correo.');
            }
            $this->sin_revision($entidad, $id, true);
            $r = $operacion();
            if (errores::$error || is_array($r) && !empty($r['error'])) {
                if ($externa) {
                    $this->pdo->exec('ROLLBACK TO SAVEPOINT ' . $save);
                    $this->pdo->exec('RELEASE SAVEPOINT ' . $save);
                } else {
                    $this->pdo->rollBack();
                }
            } elseif ($externa) {
                $this->pdo->exec('RELEASE SAVEPOINT ' . $save);
            } else {
                $this->pdo->commit();
            }
            return $r;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                if ($externa) {
                    $this->pdo->exec('ROLLBACK TO SAVEPOINT ' . $save);
                    $this->pdo->exec('RELEASE SAVEPOINT ' . $save);
                } else {
                    $this->pdo->rollBack();
                }
            }
            throw $e;
        }
    }
    public function sin_revision(string $entidad, int $id, bool $bloquear = false): void
    {
        $q = $this->q("SELECT estado FROM fc_correo_intento WHERE entidad=? AND registro_id=? AND estado IN ('enviando','revision_requerida')" . ($bloquear ? ' FOR UPDATE' : ''), [$entidad, $id]);
        if ($q->fetchColumn() !== false) {
            throw new _correo_fallo('Existe un envío de correo pendiente de revisión. No se reenviará automáticamente.');
        }
    }
    public function estado(int $receptor): ?array
    {
        $this->esquema();
        $r = $this->q('SELECT * FROM fc_correo_intento WHERE receptor_id=?', [$receptor])->fetch(PDO::FETCH_ASSOC);
        return $r === false ? null : $r;
    }
    /** Solo una preparación nueva dentro de su transacción acredita ausencia de SMTP. */
    public function preparado(string $entidad, int $id, int $mensaje, int $receptor): void
    {
        $this->contexto($entidad, $id);
        $this->esquema();
        if (!$this->pdo->inTransaction()) {
            throw new _correo_fallo('La preparación del correo necesita su transacción.');
        }
        $intento = bin2hex(random_bytes(16));
        $usuario = max(0, (int) ($_SESSION['usuario_id'] ?? 0));
        $this->q("INSERT INTO fc_correo_intento(receptor_id,mensaje_id,entidad,registro_id,intento,estado,codigo,usuario_id) VALUES(?,?,?,?,?,'preparado','PREPARACION_NUEVA',?)", [$receptor, $mensaje, $entidad, $id, $intento, $usuario]);
        $this->evento($receptor, $intento, 'preparado', 'PREPARACION_NUEVA', '', $usuario);
    }
    public function iniciar(string $entidad, int $id, int $mensaje, int $receptor): void
    {
        if ($this->pdo->inTransaction()) {
            throw new _correo_fallo('El inicio de SMTP requiere evidencia fuera de una transacción ajena.');
        }
        $this->contexto($entidad, $id);
        $this->esquema();
        if (empty((self::$activos[$this->pdo] ?? [])[$entidad . ':' . $id])) {
            throw new _correo_fallo('Falta el bloqueo del comprobante antes de SMTP.');
        }
        $actual = $this->q('SELECT not_mensaje_id FROM not_rel_mensaje WHERE id=?', [$receptor])->fetchColumn();
        if ((int) $actual !== $mensaje || $mensaje < 1) {
            throw new _correo_fallo('El destinatario no corresponde al mensaje del comprobante.');
        }
        $intento = bin2hex(random_bytes(16));
        $usuario = max(0, (int) ($_SESSION['usuario_id'] ?? 0));
        $this->pdo->beginTransaction();
        try {
            $previo = $this->q('SELECT * FROM fc_correo_intento WHERE receptor_id=? FOR UPDATE', [$receptor])->fetch(PDO::FETCH_ASSOC);
            if (!$previo || !in_array($previo['estado'], ['preparado', 'no_enviado'], true) || $previo['entidad'] !== $entidad || (int) $previo['registro_id'] !== $id || (int) $previo['mensaje_id'] !== $mensaje) {
                throw new _correo_fallo('El envío pendiente requiere revisión de su origen.');
            }
            $this->q("UPDATE fc_correo_intento SET intento=?,estado='enviando',codigo='SMTP_INICIADO',codigo_smtp='',usuario_id=? WHERE receptor_id=? AND estado IN ('preparado','no_enviado')", [$intento, $usuario, $receptor]);
            $this->evento($receptor, $intento, 'enviando', 'SMTP_INICIADO', '', $usuario);
            $this->pdo->commit();
        } catch (Throwable) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw new _correo_fallo('No se inició SMTP: no se pudo conservar el intento de envío.');
        }
    }
    public function marcar(int $receptor, string $estado, string $codigo, string $smtp = ''): void
    {
        if ($this->pdo->inTransaction()) {
            throw new _correo_fallo('La evidencia de SMTP no puede quedar dentro de una transacción ajena.');
        }
        $transiciones = ['aceptado' => ['enviando'], 'completo' => ['aceptado'], 'revision_requerida' => ['enviando'], 'no_enviado' => ['enviando']];
        if (!isset($transiciones[$estado]) || !preg_match('/^[A-Z_]{1,48}$/D', $codigo) || $smtp !== '' && !preg_match('/^[2-5][0-9]{2}$/D', $smtp)) {
            throw new _correo_fallo('Transición de correo inválida.');
        }
        $this->pdo->beginTransaction();
        try {
            $r = $this->q('SELECT * FROM fc_correo_intento WHERE receptor_id=? FOR UPDATE', [$receptor])->fetch(PDO::FETCH_ASSOC);
            if (!$r || empty((self::$activos[$this->pdo] ?? [])[$r['entidad'] . ':' . $r['registro_id']]) || !in_array($r['estado'], $transiciones[$estado], true)) {
                throw new _correo_fallo();
            }
            $this->q('UPDATE fc_correo_intento SET estado=?,codigo=?,codigo_smtp=?,fecha_update=CURRENT_TIMESTAMP WHERE receptor_id=?', [$estado, $codigo, $smtp, $receptor]);
            $this->evento($receptor, $r['intento'], $estado, $codigo, $smtp, (int) $r['usuario_id']);
            $this->pdo->commit();
        } catch (Throwable) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw new _correo_fallo('No se confirmó el registro del correo. Revise el intento antes de repetir.');
        }
    }
    private function evento(int $r, string $i, string $e, string $c, string $s, int $u): void
    {
        $this->q('INSERT INTO fc_correo_evento(receptor_id,intento,estado,codigo,codigo_smtp,usuario_id) VALUES(?,?,?,?,?,?)', [$r, $i, $e, $c, $s, $u]);
    }
    private function contexto(string $t, int $id): void
    {
        if (!in_array($t, ['fc_factura', 'fc_nota_credito', 'fc_complemento_pago'], true) || $id < 1) {
            throw new _correo_fallo('Comprobante de correo inválido.');
        }
    }
    private function esquema(): void
    {
        if (!$this->validado) {
            require_once dirname(__DIR__) . '/tools/migrations/_esquema_correo_seguro.php';
            try {
                \EsquemaCorreoSeguro::validar($this->pdo);
            } catch (Throwable) {
                throw new _correo_fallo('Falta instalar o verificar el esquema de correo seguro.');
            }
            $this->validado = true;
        }
    }
    private function q(string $sql, array $args = []): \PDOStatement
    {
        $q = $this->pdo->prepare($sql);
        $q->execute($args);
        return $q;
    }
}
