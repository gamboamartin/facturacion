<?php
declare(strict_types=1);

require_once __DIR__ . '/_aguaban_punto_medicion_esquema.php';

/** Traslada la identidad de la toma al punto sin desarmar el historial legado. */
final class AguabanPuntoMedicionMigracion
{
    private readonly AguabanPuntoMedicionEsquema $esquema;

    private function __construct(private readonly PDO $pdo)
    {
        $this->esquema = new AguabanPuntoMedicionEsquema($pdo);
    }

    public static function ejecutar(PDO $pdo, string $base, bool $aplicar = false): array
    {
        if ($base === '' || $base !== $pdo->query('SELECT DATABASE()')->fetchColumn() || $pdo->inTransaction()) {
            throw new RuntimeException('Usa la base indicada y una conexión sin transacción abierta.');
        }

        $migracion = new self($pdo);
        if (!$aplicar) {
            return $migracion->plan($base);
        }

        $bloqueo = 'aguaban_punto_' . substr(hash('sha256', $base), 0, 40);
        $consulta = $pdo->prepare('SELECT GET_LOCK(?, 0)');
        $consulta->execute([$bloqueo]);
        if ((int)$consulta->fetchColumn() !== 1) {
            throw new RuntimeException('Ya hay una migración de puntos en ejecución.');
        }

        try {
            return $migracion->aplicar($base);
        } finally {
            $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$bloqueo]);
        }
    }

    private function plan(string $base): array
    {
        $columnas = $this->esquema->columnas();
        $this->validaPadron();
        $this->validaLecturas($columnas);
        $this->validaDestinos($columnas);

        return [
            'estado' => 'PLAN_SOLO_LECTURA',
            'base' => $base,
            'tomas_pendientes' => $this->tomasPendientes($columnas),
            'medidores_pendientes' => $this->medidoresPendientes($columnas),
            'lecturas_pendientes' => $this->lecturasPendientes($columnas),
            'cambios_esquema' => $this->esquema->cambios($columnas),
        ];
    }

    private function aplicar(string $base): array
    {
        $anterior = $this->plan($base);
        // MySQL confirma DDL implícitamente. El plan se comprueba completo antes de cada intento.
        foreach ($anterior['cambios_esquema'] as $sql) {
            $this->pdo->exec($sql);
        }

        $this->pdo->beginTransaction();
        try {
            $this->plan($base);
            $copiadas = $this->trasladaTomas();
            $medidores = $this->asociaMedidores();
            $lecturas = $this->asociaLecturas();
            $posterior = $this->plan($base);
            self::exigeMigracionCompleta($posterior);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return array_replace($posterior, [
            'estado' => 'MIGRACION_APLICADA',
            'tomas_migradas' => $copiadas,
            'medidores_asociados' => $medidores,
            'lecturas_asociadas' => $lecturas,
            'cambios_esquema_aplicados' => count($anterior['cambios_esquema']),
        ]);
    }

    private static function exigeMigracionCompleta(array $resultado): void
    {
        $pendientes = $resultado['tomas_pendientes'] + $resultado['medidores_pendientes'] + $resultado['lecturas_pendientes'];
        if ($pendientes !== 0 || $resultado['cambios_esquema'] !== []) {
            throw new RuntimeException('La verificación dejó registros o cambios de esquema pendientes.');
        }
    }

    private function validaPadron(): void
    {
        $this->exigeAusencia("SELECT 1
            FROM aguaban_toma t
            LEFT JOIN com_cliente c ON c.id=t.com_cliente_id
            LEFT JOIN aguaban_ruta r ON r.id=t.aguaban_ruta_id
            WHERE c.id IS NULL OR r.id IS NULL
               OR t.codigo_toma IS NULL OR TRIM(t.codigo_toma)='' OR TRIM(t.codigo_toma) IN ('SIN_PUNTO', 'POR_DEFINIR')
               OR t.tipo_punto IS NULL OR t.tipo_punto NOT IN ('toma', 'cisterna', 'pozo')
               OR t.status_servicio IS NULL OR t.status IS NULL
               OR t.latitud NOT BETWEEN -90 AND 90 OR t.longitud NOT BETWEEN -180 AND 180
            LIMIT 1", 'Hay tomas con código, tipo, ubicación, estado, cliente o ruta incompatibles.');
        $this->exigeAusencia('SELECT 1 FROM aguaban_toma t
            LEFT JOIN aguaban_medidor m ON m.id=t.aguaban_medidor_id
            WHERE t.aguaban_medidor_id IS NOT NULL AND m.id IS NULL
            LIMIT 1', 'Hay tomas que apuntan a un medidor inexistente.');
        $this->exigeAusencia('SELECT 1 FROM aguaban_toma
            WHERE aguaban_medidor_id IS NOT NULL GROUP BY aguaban_medidor_id HAVING COUNT(*) > 1
            LIMIT 1', 'Un medidor está asociado a más de una toma. Confirma su ubicación antes de migrar.');
    }

    private function validaLecturas(array $columnas): void
    {
        $this->exigeAusencia('SELECT 1 FROM aguaban_lectura l
            LEFT JOIN aguaban_toma t ON t.id=l.aguaban_toma_id
            WHERE l.aguaban_toma_id IS NOT NULL AND t.id IS NULL LIMIT 1',
            'Hay una lectura con una toma histórica inexistente.');
        if (!isset($columnas['aguaban_lectura']['aguaban_punto_medicion_id'])) {
            $this->exigeAusencia('SELECT 1 FROM aguaban_lectura WHERE aguaban_toma_id IS NULL LIMIT 1',
                'Hay una lectura sin toma ni punto de medición.');
        }
        if (isset($columnas['aguaban_lectura']['aguaban_medidor_id'])) {
            $this->exigeAusencia('SELECT 1 FROM aguaban_lectura l
                LEFT JOIN aguaban_medidor m ON m.id=l.aguaban_medidor_id
                WHERE l.aguaban_medidor_id IS NOT NULL AND m.id IS NULL LIMIT 1',
                'Hay una lectura con un medidor inexistente.');
        }
        $this->exigeAusencia('SELECT 1 FROM aguaban_lectura_evidencia e
            LEFT JOIN aguaban_lectura l ON l.id=e.aguaban_lectura_id
            WHERE l.id IS NULL OR NOT (e.aguaban_lectura_uuid <=> l.uuid) LIMIT 1',
            'Hay una evidencia sin su lectura o con un UUID incompatible.');
    }

    private function validaDestinos(array $columnas): void
    {
        if (!isset($columnas['aguaban_punto_medicion'])) {
            $this->validaSinPuntos($columnas);
            return;
        }

        $this->exigeAusencia('SELECT 1 FROM aguaban_toma t
            LEFT JOIN aguaban_punto_medicion origen ON origen.aguaban_toma_origen_id=t.id
            JOIN aguaban_punto_medicion codigo ON codigo.codigo=t.codigo_toma
            WHERE origen.id IS NULL LIMIT 1', 'Ya existe un punto con el código de una toma sin correspondencia histórica.');

        if (isset($columnas['aguaban_medidor']['aguaban_punto_medicion_id'])) {
            $this->validaPuntosMedidor();
        }
        if (isset($columnas['aguaban_lectura']['aguaban_punto_medicion_id'])) {
            $this->validaPuntosLectura();
        }
    }

    private function validaSinPuntos(array $columnas): void
    {
        foreach (['aguaban_lectura', 'aguaban_medidor'] as $tabla) {
            if (isset($columnas[$tabla]['aguaban_punto_medicion_id'])) {
                $this->exigeAusencia("SELECT 1 FROM $tabla WHERE aguaban_punto_medicion_id IS NOT NULL LIMIT 1",
                    'Existen referencias a puntos de medición sin el catálogo de destino.');
            }
        }
        $this->exigeAusencia('SELECT 1 FROM aguaban_lectura WHERE aguaban_toma_id IS NULL LIMIT 1',
            'Hay una lectura sin toma histórica y el catálogo de puntos aún no existe.');
    }

    private function validaPuntosMedidor(): void
    {
        $this->exigeAusencia('SELECT 1 FROM aguaban_medidor m
            LEFT JOIN aguaban_punto_medicion p ON p.id=m.aguaban_punto_medicion_id
            LEFT JOIN aguaban_toma t ON t.aguaban_medidor_id=m.id
            WHERE m.aguaban_punto_medicion_id IS NOT NULL
              AND (p.id IS NULL OR (t.id IS NOT NULL AND NOT (p.aguaban_toma_origen_id <=> t.id)))
            LIMIT 1', 'Existe una asignación de medidor incompatible con su toma de origen.');
    }

    private function validaPuntosLectura(): void
    {
        $this->exigeAusencia('SELECT 1 FROM aguaban_lectura l
            LEFT JOIN aguaban_punto_medicion p ON p.id=l.aguaban_punto_medicion_id
            WHERE (l.aguaban_toma_id IS NULL AND p.id IS NULL)
               OR (l.aguaban_punto_medicion_id IS NOT NULL AND p.id IS NULL)
               OR (l.aguaban_toma_id IS NOT NULL AND p.id IS NOT NULL
                   AND NOT (p.aguaban_toma_origen_id <=> l.aguaban_toma_id))
            LIMIT 1', 'Existe una lectura con un punto incompatible con su toma de origen.');
    }

    private function tomasPendientes(array $columnas): int
    {
        if (!isset($columnas['aguaban_punto_medicion'])) {
            return $this->cuenta('SELECT COUNT(*) FROM aguaban_toma');
        }

        return $this->cuenta('SELECT COUNT(*) FROM aguaban_toma t
            LEFT JOIN aguaban_punto_medicion p ON p.aguaban_toma_origen_id=t.id
            WHERE p.id IS NULL');
    }

    private function medidoresPendientes(array $columnas): int
    {
        if (!isset($columnas['aguaban_medidor']['aguaban_punto_medicion_id'])) {
            return $this->cuenta('SELECT COUNT(*) FROM aguaban_toma WHERE aguaban_medidor_id IS NOT NULL');
        }

        return $this->cuenta('SELECT COUNT(*) FROM aguaban_toma t
            JOIN aguaban_medidor m ON m.id=t.aguaban_medidor_id
            WHERE m.aguaban_punto_medicion_id IS NULL');
    }

    private function lecturasPendientes(array $columnas): int
    {
        if (!isset($columnas['aguaban_lectura']['aguaban_punto_medicion_id'])) {
            return $this->cuenta('SELECT COUNT(*) FROM aguaban_lectura');
        }

        return $this->cuenta('SELECT COUNT(*) FROM aguaban_lectura WHERE aguaban_punto_medicion_id IS NULL');
    }

    private function trasladaTomas(): int
    {
        return $this->pdo->exec("INSERT INTO aguaban_punto_medicion (
            aguaban_toma_origen_id, codigo, descripcion, tipo_punto, com_cliente_id, aguaban_ruta_id,
            secuencia_ruta, direccion_servicio, referencia_ubicacion, latitud, longitud, status_servicio, status,
            usuario_alta_id, usuario_update_id, fecha_alta, fecha_update
        )
        SELECT t.id, t.codigo_toma, LEFT(COALESCE(NULLIF(TRIM(t.direccion_servicio), ''), t.codigo_toma), 150),
          t.tipo_punto, t.com_cliente_id, t.aguaban_ruta_id, t.secuencia_ruta,
          t.direccion_servicio, t.referencia_ubicacion, t.latitud, t.longitud, t.status_servicio,
          CASE WHEN t.status='activo' AND t.status_servicio<>'activo' THEN 'inactivo' ELSE t.status END,
          t.usuario_alta_id, t.usuario_update_id, t.fecha_alta, t.fecha_update
        FROM aguaban_toma t LEFT JOIN aguaban_punto_medicion p ON p.aguaban_toma_origen_id=t.id
        WHERE p.id IS NULL");
    }

    private function asociaMedidores(): int
    {
        return $this->pdo->exec('UPDATE aguaban_medidor m
            JOIN aguaban_toma t ON t.aguaban_medidor_id=m.id
            JOIN aguaban_punto_medicion p ON p.aguaban_toma_origen_id=t.id
            SET m.aguaban_punto_medicion_id=p.id, m.fecha_update=m.fecha_update
            WHERE m.aguaban_punto_medicion_id IS NULL');
    }

    private function asociaLecturas(): int
    {
        return $this->pdo->exec('UPDATE aguaban_lectura l
            JOIN aguaban_punto_medicion p ON p.aguaban_toma_origen_id=l.aguaban_toma_id
            SET l.aguaban_punto_medicion_id=p.id, l.fecha_update=l.fecha_update
            WHERE l.aguaban_punto_medicion_id IS NULL');
    }

    private function exigeAusencia(string $sql, string $mensaje): void
    {
        if ($this->pdo->query($sql)->fetchColumn() !== false) {
            throw new RuntimeException($mensaje);
        }
    }

    private function cuenta(string $sql): int
    {
        return (int)$this->pdo->query($sql)->fetchColumn();
    }
}
