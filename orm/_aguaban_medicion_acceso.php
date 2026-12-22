<?php
declare(strict_types=1);

namespace gamboamartin\facturacion\models;

use InvalidArgumentException;
use PDO;
use RuntimeException;

final class _aguaban_medicion_acceso
{
    public const SECCION = 'aguaban_medicion';
    public const ACCIONES = [
        'lista', 'consulta', 'reporte', 'registrar_lectura', 'adjuntar_evidencia', 'descargar_evidencia',
        'revisar_lectura', 'configurar_medicion', 'resolver_intervalo', 'registrar_sustitucion',
        'cerrar_periodo', 'preparar_prefactura', 'enviar_prefactura', 'todas_rutas',
    ];

    public function __construct(private readonly PDO $link, private readonly int $usuarioId)
    {
    }

    public function permisos(): array
    {
        $permisos = array_fill_keys(self::ACCIONES, false);
        $acciones = self::acciones_activas($this->link, $this->usuarioId, self::SECCION, $this->link->inTransaction());
        foreach ($acciones as $accion) {
            if (isset($permisos[$accion])) {
                $permisos[$accion] = true;
            }
        }
        return $permisos;
    }

    /** Consulta los permisos activos de una sección mediante la ACL de usuarios y grupos. */
    public static function acciones_activas(PDO $link, int $usuario, string $seccion, bool $bloquear = false): array
    {
        $bloqueo = $bloquear ? ' FOR SHARE' : '';
        $consulta = $link->prepare("SELECT a.descripcion
            FROM adm_usuario u
            JOIN adm_grupo g ON g.id = u.adm_grupo_id AND g.status = 'activo'
            JOIN adm_accion_grupo ag ON ag.adm_grupo_id = g.id AND ag.status = 'activo'
            JOIN adm_accion a ON a.id = ag.adm_accion_id AND a.status = 'activo' AND a.seguridad = 'activo'
            JOIN adm_seccion s ON s.id = a.adm_seccion_id AND s.status = 'activo'
            WHERE u.id = ? AND u.status = 'activo' AND s.descripcion = ?$bloqueo");
        $consulta->execute([$usuario, $seccion]);
        return $consulta->fetchAll(PDO::FETCH_COLUMN);
    }

    public function puede(string $accion): bool
    {
        return in_array($accion, self::ACCIONES, true) && $this->permisos()[$accion];
    }

    public function exigir(string $accion): void
    {
        if (!$this->puede($accion)) {
            throw new RuntimeException('Tu perfil no tiene permiso para esta operación de Medición.', 403);
        }
    }

    /** Condición parametrizada para el catálogo de puntos visible al actor. */
    public function alcance(string $alias = 'p'): array
    {
        if (!in_array($alias, ['p', 'aguaban_punto_medicion'], true)) {
            throw new InvalidArgumentException('El alias del catálogo no es válido.');
        }
        if ($this->puede('todas_rutas')) {
            return ['1 = 1', []];
        }
        return ["EXISTS (SELECT 1 FROM aguaban_ruta r WHERE r.id = $alias.aguaban_ruta_id
                  AND r.status = 'activo' AND r.adm_usuario_id = ?)", [$this->usuarioId]];
    }

    public function punto(int $id, string $accion, bool $bloquear = false): array
    {
        $this->exigir($accion);
        if ($bloquear && !$this->link->inTransaction()) {
            throw new RuntimeException('La operación requiere una transacción de Medición.');
        }
        [$filtro, $parametros] = $this->alcance();
        $bloqueo = $bloquear ? ' FOR UPDATE' : '';
        $consulta = $this->link->prepare("SELECT p.id, p.codigo, p.descripcion, p.tipo_punto,
                    p.com_cliente_id, p.aguaban_ruta_id, p.status
            FROM aguaban_punto_medicion p WHERE p.id = ? AND ($filtro)$bloqueo");
        $consulta->execute([$id, ...$parametros]);
        $punto = $consulta->fetch(PDO::FETCH_ASSOC);
        if (!$punto) {
            throw new RuntimeException('El punto no existe o está fuera de tu alcance.', 404);
        }
        return $punto;
    }
}
