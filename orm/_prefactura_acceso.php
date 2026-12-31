<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use PDO;
use RuntimeException;

/** La prefactura es opcional y cada operación usa permisos vigentes, nunca el nombre del perfil. */
final class _prefactura_acceso
{
    public const ACCIONES = ['lista', 'alta', 'alta_bd', 'modifica', 'modifica_bd', 'consulta',
        'genera_pdf', 'crear_factura', 'vincular_factura', 'anular', 'configurar_folios', 'procesos_validacion', 'enviar_validacion',
        'mis_validaciones', 'consulta_validacion', 'validar_prefactura', 'validacion_excepcion',
        'plantilla_pedido', 'importar_pedido'];

    public function __construct(private readonly PDO $link, private readonly int $usuarioId)
    {
    }

    public static function usuario_sesion(): int
    {
        $id = $_SESSION['usuario_id'] ?? null;
        if ((!is_int($id) && !is_string($id)) || preg_match('/^[1-9][0-9]*$/D', (string)$id) !== 1) {
            return 0;
        }
        $id = filter_var($id, FILTER_VALIDATE_INT);
        return is_int($id) && $id > 0 ? $id : 0;
    }

    public function permisos(): array
    {
        $permisos = array_fill_keys(self::ACCIONES, false);
        foreach ($this->acciones('fc_prefactura') as $accion) {
            if (array_key_exists($accion, $permisos)) {
                $permisos[$accion] = true;
            }
        }
        return $permisos;
    }

    public function exigir(string $accion): void
    {
        if (!in_array($accion, self::ACCIONES, true) || !$this->permisos()[$accion]) {
            throw new RuntimeException('No tienes permiso para realizar esta operación de prefactura.', 403);
        }
    }

    public function permisos_factura(): array
    {
        $acciones = $this->acciones('fc_factura');
        $out = [];
        foreach (['lista', 'consulta', 'modifica', 'alta_bd'] as $accion) {
            $out[$accion] = in_array($accion, $acciones, true);
        }
        return $out;
    }

    /** El acceso a revisión no concede los permisos del flujo fiscal. */
    public function puede_cancelar_factura(): bool
    {
        $acciones=$this->acciones('fc_factura');
        return in_array('cancela',$acciones,true) && in_array('cancela_bd',$acciones,true);
    }

    /** Convertir o ligar una prefactura no concede acceso adicional a facturas. */
    public function exigir_factura(string $accion = 'alta_bd'): void
    {
        if (!in_array($accion, ['lista', 'consulta', 'modifica', 'alta_bd'], true)
            || !in_array($accion, $this->acciones('fc_factura'), true)) {
            throw new RuntimeException('No tienes el permiso requerido sobre facturas.', 403);
        }
    }

    private function acciones(string $seccion): array
    {
        if ($this->usuarioId <= 0) {
            return [];
        }
        $q = $this->link->prepare("SELECT DISTINCT a.descripcion
            FROM adm_usuario u INNER JOIN adm_grupo g ON g.id=u.adm_grupo_id
            INNER JOIN adm_accion_grupo ag ON ag.adm_grupo_id=g.id
            INNER JOIN adm_accion a ON a.id=ag.adm_accion_id
            INNER JOIN adm_seccion s ON s.id=a.adm_seccion_id
            INNER JOIN adm_menu m ON m.id=s.adm_menu_id
            WHERE u.id=? AND u.status='activo' AND g.status='activo'
              AND ag.status='activo' AND a.status='activo' AND a.seguridad='activo'
              AND s.status='activo' AND m.status='activo' AND s.descripcion=?"
            .($this->link->inTransaction() ? ' LOCK IN SHARE MODE' : ''));
        if (!$q || !$q->execute([$this->usuarioId, $seccion])) {
            throw new RuntimeException('No se pudieron verificar los permisos de prefactura.');
        }
        return $q->fetchAll(PDO::FETCH_COLUMN);
    }
}
