<?php
declare(strict_types=1);

use gamboamartin\facturacion\models\_aguaban_medicion_acceso;

require_once dirname(__DIR__, 2).'/orm/_aguaban_medicion_acceso.php';

/** Instala el esquema y registra las acciones nativas del espacio de Medición. */
final class AguabanOperacionMedicionMigracion
{
    private const NUEVAS_TABLAS = [
        'aguaban_medicion_cierre', 'aguaban_medicion_lectura_revision', 'aguaban_medicion_config',
        'aguaban_medicion_intervalo_revision', 'aguaban_medicion_sustitucion', 'aguaban_medicion_prefactura',
    ];

    public function __construct(private readonly PDO $link)
    {
    }

    public function ejecutar(string $base, bool $aplicar): array
    {
        if ($this->link->inTransaction() || $this->link->query('SELECT DATABASE()')->fetchColumn() !== $base) {
            throw new RuntimeException('Conecta a la base objetivo sin una transacción activa.');
        }
        $bloqueo = 'aguaban_medicion:'.substr(hash('sha256', $base), 0, 36);
        if ($aplicar && (int)$this->sql('SELECT GET_LOCK(?, 0)', [$bloqueo])->fetchColumn() !== 1) {
            throw new RuntimeException('Ya existe otra instalación de Medición.');
        }
        try {
            $baseAcl = $this->plantillas_acl();
            $existente = $this->sql('SELECT id FROM adm_seccion WHERE descripcion = ?', [_aguaban_medicion_acceso::SECCION])->fetchColumn();
            $faltantes = $this->esquema_pendiente();
            if ($aplicar) {
                $this->aplicar($baseAcl, $existente, $faltantes);
            }
            return ['base' => $base, 'aplicada' => $aplicar, 'tablas_pendientes' => $this->esquema_pendiente(),
                'registrar_seccion' => !$aplicar && $existente === false,
                'acciones' => _aguaban_medicion_acceso::ACCIONES];
        } finally {
            if ($aplicar) {
                $this->sql('SELECT RELEASE_LOCK(?)', [$bloqueo]);
            }
        }
    }

    private function esquema_pendiente(): array
    {
        $tablas = $this->sql('SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()')
            ->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach (['aguaban_punto_medicion', 'aguaban_medidor', 'aguaban_lectura', 'aguaban_lectura_evidencia',
            'fc_prefactura', 'fc_prefactura_validacion_solicitud'] as $tabla) {
            if (strtolower((string)($tablas[$tabla] ?? '')) !== 'innodb') {
                throw new RuntimeException('El esquema previo de Medición o Prefacturas requiere revisión.');
            }
        }
        foreach (array_intersect_key($tablas, array_flip(self::NUEVAS_TABLAS)) as $motor) {
            if (strtolower((string)$motor) !== 'innodb') {
                throw new RuntimeException('Las tablas de operación de Medición requieren InnoDB.');
            }
        }
        return array_values(array_diff(self::NUEVAS_TABLAS, array_keys($tablas)));
    }

    private function plantillas_acl(): array
    {
        $seccion = $this->unico("SELECT s.* FROM adm_seccion s
            JOIN adm_menu m ON m.id = s.adm_menu_id AND m.status='activo' AND m.codigo='aguaban'
            WHERE s.descripcion='aguaban_ruta' AND s.status='activo'");
        $pertenencia = $this->unico("SELECT p.* FROM adm_seccion_pertenece p
            JOIN adm_sistema s ON s.id=p.adm_sistema_id AND s.status='activo' AND s.codigo='facturacion'
            WHERE p.adm_seccion_id=? AND p.status='activo'", [$seccion['id']]);
        $accion = $this->unico("SELECT * FROM adm_accion
            WHERE adm_seccion_id=? AND descripcion='lista' AND status='activo' AND seguridad='activo'", [$seccion['id']]);
        $grupo = $this->unico("SELECT id FROM adm_grupo WHERE codigo='PA' AND descripcion='Administrador Sistema' AND status='activo'");
        return compact('seccion', 'pertenencia', 'accion', 'grupo');
    }

    private function aplicar(array $acl, int|string|false $existente, array $faltantes): void
    {
        if ($faltantes !== []) {
            foreach (['aguaban_operacion_medicion.sql', 'aguaban_medicion_prefactura.sql'] as $archivo) {
                $contenido = file_get_contents(__DIR__.'/sql/'.$archivo);
                if (!is_string($contenido)) {
                    throw new RuntimeException('No se pudo leer el esquema versionado de Medición.');
                }
                foreach (array_filter(array_map(trim(...), explode(';', $contenido))) as $sentencia) {
                    $this->link->exec($sentencia);
                }
            }
        }
        if ($existente !== false) {
            // Las asignaciones existentes pueden contener revocaciones deliberadas.
            return;
        }
        $this->link->beginTransaction();
        try {
            $this->crear_seccion($acl);
            $this->link->commit();
        } finally {
            if ($this->link->inTransaction()) {
                $this->link->rollBack();
            }
        }
    }

    private function crear_seccion(array $acl): void
    {
        $seccion = _aguaban_medicion_acceso::SECCION;
        $titulo = 'Operación de medición';
        $id = $this->insertar('adm_seccion', $acl['seccion'], [
            'codigo' => $seccion, 'codigo_bis' => $seccion, 'alias' => $seccion, 'descripcion' => $seccion,
            'etiqueta_label' => $titulo, 'descripcion_select' => $titulo, 'icono' => 'bi bi-speedometer2',
        ]);
        $this->insertar('adm_seccion_pertenece', $acl['pertenencia'], [
            'adm_seccion_id' => $id, 'codigo' => $seccion.'.facturacion', 'codigo_bis' => $seccion.'.facturacion',
            'alias' => $seccion, 'descripcion' => $titulo, 'descripcion_select' => $titulo,
        ]);
        foreach (_aguaban_medicion_acceso::ACCIONES as $accion) {
            $this->crear_accion($acl, $id, $accion);
        }
    }

    private function crear_accion(array $acl, int $seccion, string $accion): void
    {
        $etiqueta = $accion === 'lista' ? 'Operación de medición' : ucfirst(str_replace('_', ' ', $accion));
        $codigo = _aguaban_medicion_acceso::SECCION.'.'.$accion;
        $id = $this->insertar('adm_accion', $acl['accion'], [
            'adm_seccion_id' => $seccion, 'codigo' => $codigo, 'codigo_bis' => $codigo, 'descripcion' => $accion,
            'alias' => $accion, 'titulo' => $etiqueta, 'descripcion_select' => $etiqueta, 'etiqueta_label' => $etiqueta,
            'status' => 'activo', 'seguridad' => 'activo', 'es_view' => 'activo',
            'visible' => $accion === 'lista' ? 'activo' : 'inactivo',
        ]);
        $grupo = (int)$acl['grupo']['id'];
        $this->insertar('adm_accion_grupo', [], [
            'adm_accion_id' => $id, 'adm_grupo_id' => $grupo, 'codigo' => "$codigo.$grupo", 'codigo_bis' => "$codigo.$grupo",
            'descripcion' => $etiqueta, 'descripcion_select' => $etiqueta, 'status' => 'activo', 'predeterminado' => 'inactivo',
            'usuario_alta_id' => $acl['seccion']['usuario_alta_id'], 'usuario_update_id' => $acl['seccion']['usuario_update_id'],
        ]);
    }

    private function insertar(string $tabla, array $plantilla, array $cambios): int
    {
        unset($plantilla['id'], $plantilla['fecha_alta'], $plantilla['fecha_update']);
        $datos = array_replace($plantilla, $cambios);
        $columnas = implode(',', array_map(static fn(string $columna): string => '`'.str_replace('`', '``', $columna).'`', array_keys($datos)));
        $marcas = implode(',', array_fill(0, count($datos), '?'));
        $this->sql("INSERT INTO $tabla ($columnas) VALUES ($marcas)", array_values($datos));
        return (int)$this->link->lastInsertId();
    }

    private function unico(string $sql, array $valores = []): array
    {
        $filas = $this->sql($sql, $valores)->fetchAll(PDO::FETCH_ASSOC);
        if (count($filas) !== 1) {
            throw new RuntimeException('Falta una plantilla única y activa de menús o permisos de Aguabán.');
        }
        return $filas[0];
    }

    private function sql(string $sql, array $valores = []): PDOStatement
    {
        $consulta = $this->link->prepare($sql);
        $consulta->execute($valores);
        return $consulta;
    }
}
