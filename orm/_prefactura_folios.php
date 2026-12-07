<?php
declare(strict_types=1);
namespace gamboamartin\facturacion\models;

use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

/** Numeración comercial por interfaz. La reserva participa en la transacción de la prefactura. */
final class _prefactura_folios
{
    public const MAXIMO = 999999999;
    private readonly _prefactura_acceso $acceso;
    public function __construct(private readonly PDO $link, private readonly int $usuarioId)
    {
        $this->acceso = new _prefactura_acceso($link, $usuarioId);
    }

    public static function prefijo(mixed $valor): string
    {
        if (!is_string($valor)) { throw new InvalidArgumentException('Escribe un prefijo de hasta 12 letras, números, guiones o guiones bajos.'); }
        $prefijo = strtoupper(trim($valor));
        if (preg_match('/^[A-Z0-9][A-Z0-9_-]{0,11}$/D', $prefijo) !== 1) {
            throw new InvalidArgumentException('El prefijo debe comenzar con una letra o número y usar hasta 12 caracteres, sin espacios.');
        }
        return $prefijo;
    }

    public static function numero(mixed $valor): int
    {
        if ((!is_int($valor) && !is_string($valor)) || preg_match('/^[0-9]{1,9}$/D', (string)$valor) !== 1
            || (int)$valor < 1 || (int)$valor > self::MAXIMO) {
            throw new InvalidArgumentException('El número inicial debe estar entre 1 y 999999999.');
        }
        return (int)$valor;
    }

    public static function formatear(mixed $prefijo, mixed $numero): string
    {
        return self::prefijo($prefijo).str_pad((string)self::numero($numero), 6, '0', STR_PAD_LEFT);
    }

    public function estado(): array
    {
        $this->acceso->exigir('configurar_folios');
        return $this->fila(false);
    }

    public function reservar(): string
    {
        $this->acceso->exigir('alta_bd');
        if (!$this->link->inTransaction()) { throw new RuntimeException('La reserva del folio requiere la transacción de la prefactura.'); }
        $this->motor();
        $r = $this->fila(true);
        if ($r['siguiente'] > self::MAXIMO) { throw new RuntimeException('La numeración de prefacturas se agotó. Configura un nuevo prefijo.'); }
        $codigo = self::formatear($r['prefijo'], $r['siguiente']);
        $q = $this->link->prepare('UPDATE fc_prefactura_folio_config SET siguiente=siguiente+1,revision=revision+1,usuario_update_id=? WHERE id=1');
        $q->execute([$this->usuarioId]);
        return $codigo;
    }

    public function configurar(mixed $prefijo, mixed $inicial, mixed $revision): array
    {
        $this->acceso->exigir('configurar_folios');
        $prefijo = self::prefijo($prefijo);$inicial = self::numero($inicial);
        $rev = filter_var($revision, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        if ($rev === false) { throw new InvalidArgumentException('Actualiza la configuración antes de guardar.'); }
        if ($this->link->inTransaction()) { throw new RuntimeException('La configuración requiere una transacción propia.'); }
        $this->motor();$this->link->beginTransaction();
        try {
            $this->acceso->exigir('configurar_folios');$actual=$this->fila(true);
            if ($actual['revision'] !== $rev) { throw new RuntimeException('La numeración cambió mientras la editabas. Actualiza la pantalla y revisa el siguiente número.',409); }
            $q=$this->link->prepare("SELECT MAX(CAST(SUBSTRING(codigo,?) AS UNSIGNED)) FROM fc_prefactura WHERE LEFT(codigo,?)=? AND SUBSTRING(codigo,?) REGEXP '^[0-9]{1,9}$'");
            $largo=strlen($prefijo);$q->execute([$largo+1,$largo,$prefijo,$largo+1]);$maximo=$q->fetchColumn();
            if ($maximo !== false && $maximo !== null && $inicial <= (int)$maximo) {
                throw new InvalidArgumentException('Ese número ya se utilizó con el prefijo. Usa un inicial mayor que '.(int)$maximo.'; las prefacturas anteriores se conservan.');
            }
            $q=$this->link->prepare('UPDATE fc_prefactura_folio_config SET prefijo=?,siguiente=?,revision=revision+1,usuario_update_id=? WHERE id=1');
            $q->execute([$prefijo,$inicial,$this->usuarioId]);$nuevo=$this->fila(false);$this->link->commit();return $nuevo;
        } catch (Throwable $error) { if($this->link->inTransaction())$this->link->rollBack();throw $error; }
    }

    private function motor(): void
    {
        $q=$this->link->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='fc_prefactura_folio_config'");
        if (strcasecmp((string)$q->fetchColumn(),'InnoDB')!==0) {
            throw new RuntimeException('Activa la configuración de folios de prefactura antes de continuar.');
        }
    }
    private function fila(bool $bloquear): array
    {
        $q=$this->link->query('SELECT prefijo,siguiente,revision FROM fc_prefactura_folio_config WHERE id=1'.($bloquear?' FOR UPDATE':''));
        $r=$q->fetch(PDO::FETCH_ASSOC);
        if (!$r || !is_numeric($r['siguiente']) || (int)$r['siguiente']<1 || (int)$r['siguiente']>self::MAXIMO+1
            || filter_var($r['revision'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])===false) {
            throw new RuntimeException('La configuración de folios no está disponible. Solicita su revisión.');
        }
        return ['prefijo'=>self::prefijo($r['prefijo']),'siguiente'=>(int)$r['siguiente'],'revision'=>(int)$r['revision']];
    }
}
