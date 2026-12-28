<?php
declare(strict_types=1);

/** Instala el catálogo de reglas y los permisos iniciales sin reactivar concesiones revocadas. */
final class AguabanEnlaceMigracion
{
    private const SECCION = 'aguaban_enlace';
    private const TITULO = 'Enlace de medición y prefacturas';
    private const ACCIONES = [
        'lista' => self::TITULO,
        'configurar' => 'Configurar servicios',
        'guardar_regla' => 'Guardar regla',
        'previsualizar' => 'Vista previa',
        'generar' => 'Generar prefactura',
    ];
    private const TABLAS = ['aguaban_enlace_regla', 'aguaban_enlace_origen'];

    public function __construct(private readonly PDO $db)
    {
    }

    public function ejecutar(string $base, bool $aplicar = false): array
    {
        if ($this->db->inTransaction() || $this->db->query('SELECT DATABASE()')->fetchColumn() !== $base) {
            throw new RuntimeException('Comprueba la base y utiliza una conexión exclusiva sin transacción.');
        }
        $llave = 'aguaban_enlace:'.sha1($base);
        if ($aplicar && (int)$this->consulta('SELECT GET_LOCK(?, 5)', [$llave])->fetchColumn() !== 1) {
            throw new RuntimeException('Ya se está instalando el enlace.');
        }
        try {
            $acl = $this->plantillas();
            $plan = $this->plan();
            if ($aplicar) {
                $this->instalar($plan, $acl);
                $plan = $this->plan();
            }
            return ['base' => $base, 'aplicada' => $aplicar, ...$plan];
        } finally {
            if ($aplicar) {
                $this->consulta('SELECT RELEASE_LOCK(?)', [$llave]);
            }
        }
    }

    private function plan(): array
    {
        $tablas = $this->db->query('SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES
            WHERE TABLE_SCHEMA=DATABASE()')->fetchAll(PDO::FETCH_KEY_PAIR);
        $requeridas = ['aguaban_punto_medicion', 'aguaban_medicion_cierre', 'aguaban_medicion_prefactura',
            'fc_prefactura', 'fc_prefactura_factura', 'com_cliente', 'com_producto', 'adm_usuario',
            'adm_seccion', 'adm_seccion_pertenece', 'adm_accion', 'adm_accion_grupo'];
        foreach ($requeridas as $tabla) {
            if (($tablas[$tabla] ?? null) !== 'InnoDB') {
                throw new RuntimeException('Falta la tabla transaccional '.$tabla.'.');
            }
        }
        $faltantes = array_values(array_diff(self::TABLAS, array_keys($tablas)));
        $agregarIva = false;
        foreach (array_diff(self::TABLAS, $faltantes) as $tabla) {
            $agregarIva = $this->verificar_tabla($tabla, $tablas[$tabla]) || $agregarIva;
        }
        $seccion = $this->consulta('SELECT id FROM adm_seccion WHERE descripcion=? OR codigo=?',
            [self::SECCION, self::SECCION])->fetchAll(PDO::FETCH_COLUMN);
        if (count($seccion) > 1) {
            throw new RuntimeException('Hay secciones duplicadas para el enlace.');
        }
        return ['tablas_pendientes' => $faltantes, 'agregar_iva_incluido' => $agregarIva, 'registrar_seccion' => $seccion === [],
            'acciones' => array_keys(self::ACCIONES)];
    }

    private function verificar_tabla(string $tabla, string $motor): bool
    {
        $columnas = $this->consulta('SELECT COLUMN_NAME FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION', [$tabla])->fetchAll(PDO::FETCH_COLUMN);
        $esperadas = $tabla === 'aguaban_enlace_regla'
            ? ['id','servicio','punto_id','com_cliente_id','com_producto_id','precio_m3','cabecera','vigente_desde',
                'vigente_hasta','fecha_tarifa','estado','usuario_id','fecha_alta']
            : ['cierre_id','regla_id','huella','precio_m3','volumen_m3','importe_servicio','fecha_tarifa','fecha_alta'];
        $agregarIva = $tabla === 'aguaban_enlace_regla' && $columnas === $esperadas;
        if ($tabla === 'aguaban_enlace_regla' && !$agregarIva) {
            $esperadas[] = 'iva_incluido';
        }
        if ($motor !== 'InnoDB' || $columnas !== $esperadas) {
            throw new RuntimeException('Esquema incompatible en '.$tabla.'.');
        }
        $referencias = $this->consulta("SELECT COLUMN_NAME,REFERENCED_TABLE_NAME FROM information_schema.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND REFERENCED_TABLE_SCHEMA=DATABASE()
            AND REFERENCED_COLUMN_NAME IN ('id','cierre_id')", [$tabla])->fetchAll(PDO::FETCH_KEY_PAIR);
        $esperadas = $tabla === 'aguaban_enlace_regla'
            ? ['punto_id'=>'aguaban_punto_medicion', 'com_cliente_id'=>'com_cliente',
                'com_producto_id'=>'com_producto', 'usuario_id'=>'adm_usuario']
            : ['cierre_id'=>'aguaban_medicion_prefactura', 'regla_id'=>'aguaban_enlace_regla'];
        if ($referencias != $esperadas) {
            throw new RuntimeException('Verifica las relaciones de '.$tabla.'.');
        }
        return $agregarIva;
    }

    private function plantillas(): array
    {
        $grupo = $this->unico("SELECT id FROM adm_grupo WHERE codigo='PA'
            AND descripcion='Administrador Sistema' AND status='activo'");
        $seccion = $this->unico("SELECT s.* FROM adm_seccion s JOIN adm_menu m ON m.id=s.adm_menu_id
            WHERE s.descripcion='aguaban_medicion' AND s.status='activo' AND m.codigo='aguaban' AND m.status='activo'");
        $pertenencia = $this->unico("SELECT p.* FROM adm_seccion_pertenece p JOIN adm_sistema s ON s.id=p.adm_sistema_id
            WHERE p.adm_seccion_id=? AND s.codigo='facturacion' AND s.status='activo' AND p.status='activo'", [$seccion['id']]);
        $accion = $this->unico("SELECT * FROM adm_accion WHERE adm_seccion_id=? AND descripcion='lista'
            AND status='activo' AND seguridad='activo'", [$seccion['id']]);
        return compact('grupo', 'seccion', 'pertenencia', 'accion');
    }

    private function instalar(array $plan, array $acl): void
    {
        if ($plan['agregar_iva_incluido']) {
            $this->db->exec('ALTER TABLE aguaban_enlace_regla ADD COLUMN iva_incluido TINYINT NOT NULL DEFAULT 0,
                ADD CHECK (iva_incluido IN (0,1))');
        }
        if ($plan['tablas_pendientes']) {
            $sql = file_get_contents(__DIR__.'/sql/aguaban_enlace.sql');
            if ($sql === false) {
                throw new RuntimeException('Falta el esquema versionado del enlace.');
            }
            foreach (array_filter(array_map(trim(...), explode(';', $sql))) as $sentencia) {
                $this->db->exec($sentencia);
            }
            $this->plan();
        }
        if (!$plan['registrar_seccion']) {
            return;
        }
        $this->db->beginTransaction();
        try {
            $this->crear_seccion($acl);
            $this->db->commit();
        } finally {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
        }
    }

    private function crear_seccion(array $acl): void
    {
        $nombre = self::SECCION;
        $titulo = self::TITULO;
        $id = $this->insertar('adm_seccion', $acl['seccion'], [
            'codigo'=>$nombre, 'codigo_bis'=>$nombre, 'alias'=>$nombre, 'descripcion'=>$nombre,
            'etiqueta_label'=>$titulo, 'descripcion_select'=>$titulo, 'icono'=>'bi bi-link-45deg',
        ], $acl['seccion']);
        $this->insertar('adm_seccion_pertenece', $acl['pertenencia'], [
            'adm_seccion_id'=>$id, 'codigo'=>$nombre.'.facturacion', 'codigo_bis'=>$nombre.'.facturacion',
            'alias'=>$nombre, 'descripcion'=>$titulo, 'descripcion_select'=>$titulo,
        ], $acl['seccion']);
        foreach (self::ACCIONES as $accion=>$etiqueta) {
            $codigo = $nombre.'.'.$accion;
            $accionId = $this->insertar('adm_accion', $acl['accion'], [
                'adm_seccion_id'=>$id, 'codigo'=>$codigo, 'codigo_bis'=>$codigo, 'descripcion'=>$accion,
                'alias'=>$accion, 'titulo'=>$etiqueta, 'descripcion_select'=>$etiqueta, 'etiqueta_label'=>$etiqueta,
                'visible'=>$accion === 'lista' ? 'activo' : 'inactivo',
            ], $acl['seccion']);
            $grupo = $acl['grupo']['id'];
            $this->insertar('adm_accion_grupo', [], [
                'adm_accion_id'=>$accionId, 'adm_grupo_id'=>$grupo, 'codigo'=>"$codigo.$grupo",
                'codigo_bis'=>"$codigo.$grupo", 'descripcion'=>$etiqueta, 'descripcion_select'=>$etiqueta,
                'status'=>'activo', 'predeterminado'=>'inactivo',
            ], $acl['seccion']);
        }
    }

    private function insertar(string $tabla, array $plantilla, array $cambios, array $origen): int
    {
        unset($plantilla['id'], $plantilla['fecha_alta'], $plantilla['fecha_update']);
        $datos = array_replace($plantilla, $cambios, ['usuario_alta_id'=>$origen['usuario_alta_id'], 'usuario_update_id'=>$origen['usuario_update_id']]);
        $columnas = implode(',', array_map(static fn(string $c): string => '`'.str_replace('`','``',$c).'`', array_keys($datos)));
        $marcas = implode(',', array_fill(0, count($datos), '?'));
        $this->consulta("INSERT INTO $tabla ($columnas) VALUES ($marcas)", array_values($datos));
        return (int)$this->db->lastInsertId();
    }

    private function unico(string $sql, array $datos = []): array
    {
        $filas = $this->consulta($sql, $datos)->fetchAll(PDO::FETCH_ASSOC);
        if (count($filas) !== 1) {
            throw new RuntimeException('Comprueba el grupo Administrador Sistema y las plantillas activas de Medición.');
        }
        return $filas[0];
    }

    private function consulta(string $sql, array $datos = []): PDOStatement
    {
        $q = $this->db->prepare($sql);
        $q->execute($datos);
        return $q;
    }
}
