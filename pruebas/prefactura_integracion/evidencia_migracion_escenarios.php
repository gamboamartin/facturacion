<?php
declare(strict_types=1);
// Solo el laboratorio SQL efímero incluye este archivo; no abre conexiones productivas.
require_once '/var/www/html/facturacion/tools/migrations/_prefactura_evidencia.php';
$evidenciaDiarios = [];
$evidenciaAclAntes = q_pf('SELECT * FROM adm_accion_grupo ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$evidenciaFiscalAntes = fiscal_pf();
$evidenciaConfigAntes = q_pf('SELECT * FROM fc_prefactura_validacion_proceso ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
caso_pf('evidencia_migracion_plan_y_diario_previo_sin_ddl', function () use ($p) {
    $r = PrefacturaEvidenciaMigracion::preparar($p);
    check_pf($r['estado'] === 'PLAN_SOLO_LECTURA' && $r['crear_tabla'], 'Plan de evidencias incorrecto');
    check_pf((int)q_pf("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='fc_prefactura_validacion_evidencia'")->fetchColumn() === 0, 'El plan creó tabla');
    rechaza_pf(fn()=>PrefacturaEvidenciaMigracion::preparar($p, true), 'Aplicó sin diario');
    rechaza_pf(fn()=>PrefacturaEvidenciaMigracion::preparar($p, true, static function (array $j): void { throw new RuntimeException('Fallo sintético antes del DDL'); }), 'Creó tabla sin diario durable');
    check_pf((int)q_pf("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='fc_prefactura_validacion_evidencia'")->fetchColumn() === 0, 'El fallo del diario permitió DDL');
});
caso_pf('evidencia_migracion_aplica_con_intencion_y_resultado_durable', function () use ($p, &$evidenciaDiarios, $evidenciaAclAntes, $evidenciaFiscalAntes, $evidenciaConfigAntes) {
    $r = PrefacturaEvidenciaMigracion::preparar($p, true, static function (array $j) use (&$evidenciaDiarios): void { $evidenciaDiarios[] = $j; });
    check_pf(array_column($evidenciaDiarios, 'estado') === ['PREPARADO','APLICADO'] && $r['tabla_creada'], 'No registró intención y resultado');
    PrefacturaEvidenciaMigracion::validarEsquema($p);
    check_pf(q_pf('SELECT * FROM adm_accion_grupo ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) === $evidenciaAclAntes, 'La instalación alteró permisos');
    check_pf(fiscal_pf() === $evidenciaFiscalAntes, 'La instalación alteró factura');
    check_pf(q_pf('SELECT * FROM fc_prefactura_validacion_proceso ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) === $evidenciaConfigAntes, 'La instalación alteró procesos');
});
caso_pf('evidencia_migracion_idempotente_conserva_adjuntos', function () use ($p) {
    $solicitud = (int)q_pf('SELECT id FROM fc_prefactura_validacion_solicitud ORDER BY id LIMIT 1')->fetchColumn();
    check_pf($solicitud > 0, 'Incluye los escenarios de migración después de los escenarios funcionales de validación');
    q_pf("INSERT INTO fc_prefactura_validacion_evidencia(solicitud_id,etapa,usuario_id,nombre_original,extension,mime,tamano,sha256,clave) VALUES(?,'MIGRACION_QA',1,'evidencia-migracion-QA.pdf','pdf','application/pdf',1,?,?)", [$solicitud,str_repeat('0',64),str_repeat('b',64)]);
    $id = (int)$p->lastInsertId();
    try {
        $antes = q_pf('SELECT * FROM fc_prefactura_validacion_evidencia ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        $r = PrefacturaEvidenciaMigracion::preparar($p, true, static fn(array $j)=>null);
        check_pf($r['estado'] === 'APLICADO' && !$r['crear_tabla'] && !$r['tabla_creada'], 'La repetición intentó recrear tabla');
        check_pf(q_pf('SELECT * FROM fc_prefactura_validacion_evidencia ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) === $antes, 'La repetición alteró adjuntos');
    } finally { q_pf('DELETE FROM fc_prefactura_validacion_evidencia WHERE id=?', [$id]); }
});
caso_pf('evidencia_migracion_rechaza_tipo_homonimo', function () use ($p) {
    $p->exec('ALTER TABLE fc_prefactura_validacion_evidencia MODIFY nombre_original VARCHAR(199) NOT NULL');
    try { rechaza_pf(fn()=>PrefacturaEvidenciaMigracion::preparar($p, true, static fn(array $j)=>null), 'Aceptó columna homónima incompatible'); }
    finally { $p->exec('ALTER TABLE fc_prefactura_validacion_evidencia MODIFY nombre_original VARCHAR(200) NOT NULL'); }
});
caso_pf('evidencia_migracion_rechaza_indice_incompleto', function () use ($p) {
    // La FK conserva su índice auxiliar propio al retirar el compuesto; la migración exige el compuesto exacto.
    $p->exec('ALTER TABLE fc_prefactura_validacion_evidencia ADD INDEX qa_fk(solicitud_id)');
    $p->exec('ALTER TABLE fc_prefactura_validacion_evidencia DROP INDEX idx_pf_evidencia_etapa');
    try { rechaza_pf(fn()=>PrefacturaEvidenciaMigracion::preparar($p), 'Aceptó índice incompleto'); }
    finally { $p->exec('ALTER TABLE fc_prefactura_validacion_evidencia ADD INDEX idx_pf_evidencia_etapa(solicitud_id,etapa,status,id)');$p->exec('ALTER TABLE fc_prefactura_validacion_evidencia DROP INDEX qa_fk'); }
});
caso_pf('evidencia_migracion_rechaza_fk_ausente', function () use ($p) {
    $p->exec('ALTER TABLE fc_prefactura_validacion_evidencia DROP FOREIGN KEY fk_pf_evidencia_solicitud');
    try { rechaza_pf(fn()=>PrefacturaEvidenciaMigracion::preparar($p), 'Aceptó evidencia sin integridad de solicitud'); }
    finally { $p->exec('ALTER TABLE fc_prefactura_validacion_evidencia ADD CONSTRAINT fk_pf_evidencia_solicitud FOREIGN KEY(solicitud_id) REFERENCES fc_prefactura_validacion_solicitud(id) ON DELETE RESTRICT'); }
});
caso_pf('evidencia_migracion_preserva_transaccion_ajena', function () use ($p) {
    $p->beginTransaction();
    try { rechaza_pf(fn()=>PrefacturaEvidenciaMigracion::preparar($p, true, static fn(array $j)=>null), 'Aceptó transacción ajena');check_pf($p->inTransaction(), 'Confirmó o revirtió una transacción ajena'); }
    finally { $p->rollBack(); }
});
caso_pf('evidencia_migracion_serializa_instaladores', function () use ($p) {
    $b = conexion_pf();$lock = 'pf_validacion_'.substr(hash('sha256', (string)$p->query('SELECT DATABASE()')->fetchColumn()), 0, 40);
    $q = $b->prepare('SELECT GET_LOCK(?,0)');$q->execute([$lock]);check_pf((int)$q->fetchColumn() === 1, 'No tomó lock sintético');
    try { rechaza_pf(fn()=>PrefacturaEvidenciaMigracion::preparar($p), 'Aceptó instalación concurrente'); }
    finally { $q = $b->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$lock]);check_pf((int)$q->fetchColumn() === 1, 'No liberó lock sintético'); }
});
caso_pf('evidencia_migracion_rechaza_trigger_no_previsto', function () use ($p) {
    $p->exec("CREATE TRIGGER qa_evidencia_trigger BEFORE INSERT ON fc_prefactura_validacion_evidencia FOR EACH ROW SET NEW.status='activo'");
    try { rechaza_pf(fn()=>PrefacturaEvidenciaMigracion::preparar($p), 'Aceptó disparador ajeno'); }
    finally { $p->exec('DROP TRIGGER qa_evidencia_trigger'); }
});
caso_pf('evidencia_migracion_fallo_diario_posterior_no_borra_tabla', function () use ($p) {
    check_pf((int)q_pf('SELECT COUNT(*) FROM fc_prefactura_validacion_evidencia')->fetchColumn() === 0, 'Requiere tabla vacía sintética');
    $p->exec('DROP TABLE fc_prefactura_validacion_evidencia');$registrado = null;
    rechaza_pf(function () use ($p, &$registrado): void {
        PrefacturaEvidenciaMigracion::preparar($p, true, static function (array $j) use (&$registrado): void {
            if ($j['estado'] === 'APLICADO') { throw new RuntimeException('Fallo sintético del segundo fsync'); }
            $registrado = $j;
        });
    }, 'Ocultó fallo del diario posterior');
    check_pf($registrado['estado'] === 'PREPARADO', 'No conservó intención durable');
    PrefacturaEvidenciaMigracion::validarEsquema($p);
    $r = PrefacturaEvidenciaMigracion::preparar($p, true, static fn(array $j)=>null);
    check_pf(!$r['tabla_creada'], 'La recuperación reemplazó la tabla creada');
});
