<?php
$pf_titulo='Procesos de revisión'; $pf_subtitulo='Define quién revisa, en qué orden y qué debe aprobarse antes de continuar.';
require __DIR__.'/_inicio.php';
$pv_admin=$pf_config['validacion_admin'] ?? [];
$pv_procesos=$pv_admin['procesos'] ?? []; $pv_usuarios=$pv_admin['usuarios'] ?? [];
$pv_pendientes_asignacion=$pv_admin['pendientes_asignacion'] ?? [];
$pv_editar=$pf_config['proceso_captura'] ?? null;
foreach ($pv_procesos as $pv_p) { if (!$pv_editar && (string)($pv_p['id'] ?? '') === (string)($_GET['registro_id'] ?? '')) { $pv_editar=$pv_p; } }
$pv_editar=$pv_editar ?? ['codigo'=>'','version_base'=>0,'activo'=>false,'prioridad'=>100,'config'=>['nombre'=>'','modo'=>'informativa','etapas'=>[]]];
$pv_cfg=$pv_editar['config']; $pv_politica=$pv_admin['politica'] ?? [];
$pv_avisos = [
    'asignacion' => ['Asignación', 'Avisa a los revisores habilitados al recibir una propuesta.'],
    'reasignacion' => ['Reasignación', 'Avisa a los nuevos revisores suplentes.'],
    'devolucion' => ['Devolución', 'Avisa a quien envió la propuesta cuando se devuelve para corregir.'],
];
$pv_edicion=isset($_GET['registro_id']) || isset($pf_config['proceso_captura']);
$pv_panel_inicial=match ($_POST['op'] ?? '') {
    'guardar_proceso'=>'pv-config-editor',
    'guardar_politica','guardar_revision_factura'=>'pv-config-politica',
    'habilitar_revisor','reasignar_solicitud'=>'pv-config-revisores',
    default=>$pv_edicion?'pv-config-editor':'pv-config-catalogo'
};
$pv_modos=['informativa'=>'Revisión informativa','bloquear_timbrado'=>'Aprobación antes de timbrar','bloquear_creacion'=>'Aprobación antes de crear factura'];
$pv_ultimas=[];
foreach ($pv_procesos as $pv_proceso) {
    $pv_codigo=(string)($pv_proceso['codigo'] ?? '');
    $pv_ultimas[$pv_codigo]=max($pv_ultimas[$pv_codigo] ?? 0,(int)($pv_proceso['version'] ?? 0));
}

$pv_documento=function(array $documento, string $nombre_campo='') use($pf_escape): void {
    $obligatorio=!empty($documento['obligatorio']);
    ?>
    <div class="pv-document-row" data-pv-document-row>
        <label>Nombre del documento
            <input <?= $nombre_campo!==''?'name="'.$pf_escape($nombre_campo.'[nombre]').'"':'' ?>
                   value="<?= $pf_escape($documento['nombre'] ?? '') ?>" maxlength="120"
                   placeholder="Confirmación del cliente" required data-pv-document-field="nombre">
        </label>
        <label>Código
            <input <?= $nombre_campo!==''?'name="'.$pf_escape($nombre_campo.'[codigo]').'"':'' ?>
                   value="<?= $pf_escape($documento['codigo'] ?? '') ?>" maxlength="32"
                   pattern="[A-Za-z0-9][A-Za-z0-9_\-]{0,31}" placeholder="CONFIRMACION"
                   required data-pv-document-field="codigo">
        </label>
        <label>Requisito
            <select <?= $nombre_campo!==''?'name="'.$pf_escape($nombre_campo.'[obligatorio]').'"':'' ?>
                    data-pv-document-field="obligatorio">
                <option value="0" <?= !$obligatorio?'selected':'' ?>>Opcional</option>
                <option value="1" <?= $obligatorio?'selected':'' ?>>Obligatorio</option>
            </select>
        </label>
        <button type="button" class="pf-button pf-secondary" data-pv-document-remove hidden>Quitar</button>
    </div>
    <?php
};

$pv_stage=function(array $e, string $i) use($pf_escape,$pv_usuarios,$pv_documento): void {
    $name='proceso[config][etapas]['.$i.']';
    $minimo=$e['evidencia']['minimo'] ?? 0;
    $evidenciaOpcional=$minimo===0 || $minimo==='0';
    $instrucciones=$e['evidencia']['instrucciones'] ?? '';
    $documentos=$e['evidencia']['documentos'] ?? [];
    $documentos=is_array($documentos)?array_values(array_filter($documentos,'is_array')):[];
    ?>
<fieldset class="pv-stage pv-stage-editor" data-pv-stage><legend><span class="pv-step-number" data-pv-number></span> Etapa de revisión</legend><div class="pv-stage-toolbar" data-pv-stage-toolbar hidden><p data-pv-stage-summary></p><button type="button" class="pf-button pf-secondary" data-pv-toggle-stage aria-expanded="true">Resumir etapa</button></div><div data-pv-stage-fields><div class="pv-grid"><label>Código<input name="<?= $name ?>[codigo]" value="<?= $pf_escape($e['codigo'] ?? '') ?>" required maxlength="32" pattern="[A-Za-z0-9_-]+" data-pv-code placeholder="REVISION"></label><label>Nombre<input name="<?= $name ?>[nombre]" value="<?= $pf_escape($e['nombre'] ?? '') ?>" required maxlength="120" placeholder="Revisión comercial"></label></div>
<label>Responsables <small>Marca a las personas que pueden revisar esta etapa.</small><select data-pv-picker="responsables" name="<?= $name ?>[responsables][]" multiple size="4" required><?php foreach ($pv_usuarios as $u): ?><option value="<?= $pf_escape($u['id']) ?>" data-pv-reviewer-enabled="<?= ($u['puede_revisar'] ?? false)?'1':'0' ?>" <?= in_array((string)$u['id'],array_map('strval',$e['responsables'] ?? []),true)?'selected':'' ?>><?= $pf_escape($u['nombre'].' · '.$u['grupo'].(($u['puede_revisar'] ?? false)?'':' (habilitar perfil)')) ?></option><?php endforeach; ?></select></label>
<div class="pv-grid"><label>Regla de aprobación<select name="<?= $name ?>[regla]"><option value="uno">Aprueba uno de los responsables</option><option value="todos" <?= ($e['regla'] ?? '')==='todos'?'selected':'' ?>>Deben aprobar todos</option></select></label><div><label class="pv-check"><input type="checkbox" name="<?= $name ?>[obligatoria]" value="1" <?= ($e['obligatoria'] ?? true)?'checked':'' ?>> Obligatoria</label></div></div>
<label>Etapas que deben terminar antes<select name="<?= $name ?>[dependencias][]" multiple size="3" data-pv-picker="dependencias" data-pv-deps><?php foreach ($e['dependencias'] ?? [] as $d): ?><option selected value="<?= $pf_escape($d) ?>"><?= $pf_escape($d) ?></option><?php endforeach; ?></select><small>Sin selección: esta etapa puede comenzar sin esperar a otra. El número de etapa es una referencia visual; solo las dependencias controlan la espera.</small></label><div class="pv-evidence-config" data-pv-evidence-config>
<div class="pv-heading">
    <div><h4>Evidencia de esta etapa</h4><p>Define los documentos y quién puede cargarlos.</p></div>
    <span class="pv-badge" data-pv-evidence-summary hidden><?= $evidenciaOpcional?'Opcional':'Obligatoria' ?></span>
</div>
<div class="pv-grid">
    <?php
    $modos_carga = [
        'revision' => 'Revisor durante la revisión',
        'solicitante' => 'Solicitante al enviar',
        'ambos' => 'Solicitante al enviar o revisor durante la revisión',
    ];
    foreach (['prefactura' => 'Carga para prefacturas', 'factura' => 'Carga para facturas vinculadas'] as $tipo_carga => $etiqueta_carga):
        $campo_carga = 'carga_'.$tipo_carga;
        $modo_carga = $e['evidencia'][$campo_carga] ?? 'revision';
    ?>
    <label><?= $pf_escape($etiqueta_carga) ?>
        <select name="<?= $name ?>[evidencia][<?= $campo_carga ?>]">
            <?php foreach ($modos_carga as $valor_carga => $texto_carga): ?>
            <option value="<?= $valor_carga ?>" <?= $modo_carga === $valor_carga ? 'selected' : '' ?>><?= $pf_escape($texto_carga) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <?php endforeach; ?>
</div>
<p class="pv-setting-hint">Si solo carga el solicitante, debe entregar los adjuntos obligatorios al enviar. Si pueden cargar ambos, el revisor puede completar lo que falte antes de aprobar.</p>
<div class="pv-evidence-fields" data-pv-evidence-fields <?= $documentos?'hidden':'' ?>>
    <div data-pv-evidence-mode-field hidden>
        <label>Requisito de evidencia
            <select data-pv-evidence-mode>
                <option value="opcional" <?= $evidenciaOpcional?'selected':'' ?>>Opcional</option>
                <option value="obligatoria" <?= !$evidenciaOpcional?'selected':'' ?>>Obligatoria</option>
            </select>
        </label>
    </div>
    <div data-pv-evidence-min-field>
        <label>Mínimo de archivos
            <input type="number" name="<?= $name ?>[evidencia][minimo]" value="<?= $pf_escape($minimo) ?>" min="0" max="20" step="1" inputmode="numeric" required data-pv-evidence-min>
        </label>
        <p class="pv-setting-hint" data-pv-evidence-min-help>Usa 0 para evidencia opcional o indica un mínimo de 1 a 20.</p>
    </div>
</div>
<section class="pv-document-settings">
    <h5>Documentos por tipo</h5>
    <p>Al agregar tipos, cada documento obligatorio requiere su propio adjunto. Puedes adjuntar documentos opcionales como respaldo.</p>
    <div data-pv-document-list>
        <?php foreach ($documentos as $di=>$documento) {
            $pv_documento($documento,$name.'[evidencia][documentos]['.$di.']');
        } ?>
    </div>
    <button type="button" class="pf-button pf-secondary" data-pv-document-add hidden>Agregar tipo de documento</button>
</section>
<label>Instrucciones de evidencia <span class="pv-muted">(opcional)</span>
    <textarea name="<?= $name ?>[evidencia][instrucciones]" maxlength="500" rows="3" data-pv-evidence-instructions placeholder="Por ejemplo, adjunta una foto legible del soporte de la operación."><?= $pf_escape($instrucciones) ?></textarea>
</label>
<div class="pv-evidence-preview" data-pv-evidence-preview hidden>
    <strong class="pv-evidence-preview-title">Resumen de la evidencia</strong>
    <p class="pv-evidence-preview-rule" data-pv-evidence-preview-rule></p>
    <p class="pv-evidence-preview-instructions" data-pv-evidence-preview-instructions hidden></p>
</div>
</div><button type="button" class="pf-button pf-danger" data-pv-remove>Quitar etapa</button></div></fieldset>
<?php }; ?>
<section class="pv-intro" aria-label="Cómo configurar las revisiones"><div><span class="pf-eyebrow">CONTROL CLARO, PASO A PASO</span><h2>Define el recorrido de aprobación</h2><p>Diseña las etapas, asigna personas y elige cuándo la aprobación será necesaria. Cada revisión conserva la configuración con la que inició.</p></div><ol class="pv-journey"><li><span>1</span>Diseña el proceso</li><li><span>2</span>Revisa responsables y evidencia</li><li><span>3</span>Guarda y activa</li></ol></section>
<div data-pv-workspace data-pv-default="<?= $pv_panel_inicial ?>" data-pv-posted="<?= !empty($_POST)?'1':'0' ?>">
<nav class="pv-workspace-nav" aria-label="Configurar revisiones"><a href="#pv-config-catalogo" data-pv-workspace-link><strong>Procesos</strong><small>Consultar y activar</small></a><a href="#pv-config-editor" data-pv-workspace-link><strong>Diseñar proceso</strong><small>Etapas y evidencias</small></a><a href="#pv-config-politica" data-pv-workspace-link><strong>Política de emisión</strong><small>Reglas generales</small></a><a href="#pv-config-revisores" data-pv-workspace-link><strong>Revisores</strong><small><?= $pv_pendientes_asignacion ? count($pv_pendientes_asignacion).' por asignar' : 'Acceso y asignación' ?></small></a></nav>
<section class="pf-card pv-panel" id="pv-config-catalogo" data-pv-workspace-panel><div class="pv-heading"><div><span class="pf-eyebrow">TU CONFIGURACIÓN</span><h2>Procesos configurados</h2></div><span class="pv-badge"><?= count($pv_procesos) ?> versiones</span></div><p>Cada cambio crea una versión. Las solicitudes abiertas conservan la versión con la que comenzaron.</p><div class="pv-grid pv-process-catalog">
<?php if (!$pv_procesos): ?><div class="pv-empty"><h3>Comienza con tu primer proceso</h3><p>Define quién revisa y qué necesita comprobar. Puedes guardarlo inactivo antes de ponerlo en uso.</p><a class="pf-button pf-primary" href="#pv-config-editor" data-pv-open-workspace>Diseñar mi primer proceso</a></div><?php endif; ?>
<?php foreach ($pv_procesos as $pv_p): ?><article class="pv-stage pv-process-card"><div class="pv-heading"><span class="pv-state <?= ($pv_p['activo'] ?? false)?'pv-state-approved':'' ?>"><?= ($pv_p['activo'] ?? false)?'Activo':'Inactivo' ?></span><span class="pv-muted">Versión <?= $pf_escape($pv_p['version']) ?></span></div><h3><?= $pf_escape($pv_p['config']['nombre'] ?? $pv_p['codigo']) ?></h3><p><?= $pf_escape($pv_modos[$pv_p['config']['modo'] ?? ''] ?? 'Revisión configurada') ?> · <?= count($pv_p['config']['etapas'] ?? []) ?> etapas</p><p><?= $pf_escape($pv_p['codigo']) ?> · Versión <?= $pf_escape($pv_p['version']) ?> · <?= ($pv_p['activo'] ?? false)?'Activo':'Inactivo' ?></p><a class="pf-button pf-secondary" href="<?= $pf_escape($pf_url('procesos_validacion',(int)$pv_p['id'])) ?>">Editar nueva versión</a><?php if (($pv_p['activo'] ?? false) || (int)($pv_p['version'] ?? 0)===($pv_ultimas[(string)($pv_p['codigo'] ?? '')] ?? 0)): ?><form method="post" action="<?= $pf_escape($pf_url('procesos_validacion')) ?>" data-pv-submit data-pv-confirm="¿Cambiar el estado para nuevas solicitudes? Las revisiones abiertas se conservan."><input type="hidden" name="csrf" value="<?= $pf_csrf ?>"><input type="hidden" name="op" value="cambiar_estado"><input type="hidden" name="proceso_id" value="<?= $pf_escape($pv_p['id']) ?>"><input type="hidden" name="revision" value="<?= $pf_escape($pv_p['revision']) ?>"><input type="hidden" name="activo" value="<?= ($pv_p['activo'] ?? false)?'0':'1' ?>"><button class="pf-button pf-secondary"><?= ($pv_p['activo'] ?? false)?'Desactivar':'Activar' ?></button></form><?php else: ?><p class="pv-muted">Versión histórica · crea una nueva versión para volver a usar este diseño.</p><?php endif; ?></article><?php endforeach; ?>
</div><a href="<?= $pf_escape($pf_url('procesos_validacion')) ?>#pv-config-editor" class="pf-button pf-primary">＋ Crear otro proceso</a></section>
<section class="pf-card pv-panel" id="pv-config-editor" data-pv-workspace-panel><span class="pf-eyebrow">01 · DEFINIR EL PROCESO</span><div class="pv-heading"><h2><?= empty($pv_editar['codigo'])?'Nuevo proceso':'Nueva versión del proceso' ?></h2><span class="pv-badge">Borrador de configuración</span></div><p>Completa los datos principales y agrega las etapas. Nada cambia en las solicitudes abiertas.</p>
<form method="post" action="<?= $pf_escape($pf_url('procesos_validacion')) ?>" data-pv-editor data-pv-submit>
<input type="hidden" name="csrf" value="<?= $pf_csrf ?>"><input type="hidden" name="op" value="guardar_proceso"><input type="hidden" name="proceso[version_base]" value="<?= $pf_escape($pv_editar['version_base'] ?? $pv_editar['version'] ?? 0) ?>"><input type="hidden" name="pv_etapas" value="<?= count($pv_cfg['etapas'] ?? []) ?>" data-pv-count>
<div class="pv-designer-overview" data-pv-designer-overview aria-live="polite"><strong>Tu recorrido de revisión</strong><p data-pv-designer-status>Configura las etapas para ver un resumen.</p><span data-pv-mode-description></span></div><div class="pv-grid"><label>Código del proceso<input name="proceso[codigo]" required pattern="[A-Za-z0-9_-]+" maxlength="32" value="<?= $pf_escape($pv_editar['codigo']) ?>" <?= !empty($pv_editar['version'])?'readonly':'' ?>></label><label>Nombre<input name="proceso[config][nombre]" required maxlength="150" value="<?= $pf_escape($pv_cfg['nombre'] ?? '') ?>"></label><label>Prioridad<input name="proceso[prioridad]" type="number" min="-100000" max="100000" value="<?= $pf_escape($pv_editar['prioridad'] ?? 100) ?>"><small>Si coinciden varios procesos, se usa el número más alto. En empate, el más reciente. Ejemplo: 200 tiene preferencia sobre 100.</small></label><label>Modalidad<select name="proceso[config][modo]" data-pv-mode><?php foreach (['informativa'=>'Informativa: registra revisión sin bloquear','bloquear_timbrado'=>'Requerir aprobación antes del timbrado','bloquear_creacion'=>'Requerir aprobación antes de crear la factura'] as $k=>$v): ?><option value="<?= $k ?>" <?= ($pv_cfg['modo'] ?? '')===$k?'selected':'' ?>><?= $v ?></option><?php endforeach; ?></select></label></div>
<label class="pv-check"><input type="checkbox" name="proceso[activo]" value="1" <?= ($pv_editar['activo'] ?? false)?'checked':'' ?>> Activo para nuevas solicitudes</label><label class="pv-check"><input type="checkbox" name="proceso[config][permitir_autovalidacion]" value="1" <?= ($pv_cfg['permitir_autovalidacion'] ?? false)?'checked':'' ?>> Permitir que el solicitante valide su propio documento</label>
<label class="pv-check">
    <input type="checkbox" name="proceso[config][validar_correccion_fiscal]" value="1"
           <?= !empty($pv_cfg['validar_correccion_fiscal'])?'checked':'' ?>>
    <span><strong>Exigir revisión antes de cancelar una factura timbrada</strong>
        <small>Configura al menos una etapa obligatoria que exija evidencia de la corrección fiscal.</small>
    </span>
</label>
<details class="pv-advanced"><summary>¿A qué documentos se aplica? <small>Empresa e intervalo de importes · opcional</small></summary><div class="pv-grid"><label>Empresa<select name="proceso[config][empresa_id]"><option value="">Todas las empresas</option><?php foreach ($pv_admin['empresas'] ?? [] as $empresa): ?><option value="<?= $pf_escape($empresa['id']) ?>" <?= (string)($pv_cfg['empresa_id'] ?? '')===(string)$empresa['id']?'selected':'' ?>><?= $pf_escape($empresa['nombre']) ?></option><?php endforeach; ?></select></label><label>Importe mínimo (opcional)<input name="proceso[config][importe_min]" inputmode="decimal" pattern="[0-9]+([.][0-9]{1,2})?" value="<?= $pf_escape($pv_cfg['importe_min'] ?? '') ?>"></label><label>Importe máximo (opcional)<input name="proceso[config][importe_max]" inputmode="decimal" pattern="[0-9]+([.][0-9]{1,2})?" value="<?= $pf_escape($pv_cfg['importe_max'] ?? '') ?>"></label></div></details>
<fieldset class="pv-notice-settings" aria-describedby="pv-avisos-ayuda">
    <legend>Avisos internos de propuestas</legend>
    <p id="pv-avisos-ayuda">Elige qué eventos generan un aviso dentro de Facturación.</p>
    <div class="pv-notice-options">
        <?php foreach ($pv_avisos as $evento => [$titulo, $destinatario]): ?>
            <label class="pv-check">
                <input type="checkbox" name="proceso[config][avisos][<?= $evento ?>]" value="1"
                       aria-describedby="pv-aviso-<?= $evento ?>" <?= !empty($pv_cfg['avisos'][$evento]) ? 'checked' : '' ?>>
                <span><strong><?= $pf_escape($titulo) ?></strong><small id="pv-aviso-<?= $evento ?>"><?= $pf_escape($destinatario) ?></small></span>
            </label>
        <?php endforeach; ?>
    </div>
</fieldset>
<p class="pf-notice pv-version-notice">La configuración se aplica a nuevas solicitudes. Las revisiones iniciadas conservan las etapas, los responsables, los requisitos de evidencia y los avisos de su versión.</p><noscript><p class="pf-notice pf-error">Activa JavaScript para agregar y ordenar etapas. El servidor valida siempre los cambios antes de guardarlos.</p></noscript><div id="pv-config-etapas" class="pv-editor-section"><span class="pf-eyebrow">02 · QUIÉN REVISA Y QUÉ NECESITA</span><h3>Etapas de revisión</h3></div><p class="pv-access-tip">Si una persona aparece con «habilitar perfil», guarda el proceso inactivo y habilita su acceso en <a href="#pv-config-revisores" data-pv-open-workspace>Revisores</a> antes de activarlo. Cambiar de área conserva lo que estás escribiendo en esta página.</p><p>Configura quién revisa y la evidencia que necesita. Si una etapa debe esperar, selecciona su dependencia; la posición por sí sola no la bloquea. No se permiten ciclos: una etapa no puede esperar a sí misma ni a otra que dependa de ella.</p><div class="pv-stage-view-controls" data-pv-stage-view-controls hidden><button type="button" class="pf-button pf-secondary" data-pv-toggle-all aria-expanded="true">Resumir etapas</button><small>Puedes editar una etapa a la vez. Sus datos se conservan al resumirla.</small></div><div data-pv-stages><?php foreach ($pv_cfg['etapas'] ?? [] as $i=>$e) { $pv_stage($e,(string)$i); } ?></div><button type="button" class="pf-button pf-secondary" data-pv-add>＋ Agregar etapa</button><div class="pf-notice" data-pv-preview role="status" aria-live="polite">Agrega las etapas para visualizar el orden de revisión.</div><section class="pv-config-checklist" data-pv-checklist aria-labelledby="pv-checklist-title">
<h3 id="pv-checklist-title">Antes de guardar</h3>
<ul aria-live="polite">
<li data-pv-check="datos"><span data-pv-check-message>Revisa el código, nombre y modalidad del proceso.</span></li>
<li data-pv-check="responsables"><span data-pv-check-message>Revisa que cada etapa tenga responsables con acceso habilitado.</span></li>
<li data-pv-check="dependencias"><span data-pv-check-message>Revisa códigos únicos y dependencias sin ciclos.</span></li>
<li data-pv-check="evidencia"><span data-pv-check-message>Revisa los requisitos de evidencia por etapa.</span></li>
<li data-pv-check="alcance"><span data-pv-check-message>Revisa empresa, intervalo de importes y estado activo para nuevas solicitudes.</span></li>
</ul>
<p>Comprobación orientativa: el servidor valida al guardar. Esta lista no activa el proceso.</p>
</section><div class="pv-editor-save"><p>Revisa el orden y la evidencia solicitada antes de guardar.</p><button class="pf-button pf-primary" data-pv-save>Guardar versión del proceso</button></div><input type="hidden" name="pv_completo" value="1"></form>
<template id="pv-stage-template"><?php $pv_stage(['obligatoria'=>true],'__INDEX__'); ?></template>
<template id="pv-document-template"><?php $pv_documento([]); ?></template></section>
<section class="pf-card pv-panel" id="pv-config-politica" data-pv-workspace-panel><span class="pf-eyebrow">REGLAS DE TODA LA INTERFAZ</span><h2>Política de emisión</h2><p>Estas opciones afectan a la emisión de facturas. Los administradores también deben cumplir la política; no hay aprobación automática.</p><form method="post" action="<?= $pf_escape($pf_url('procesos_validacion')) ?>" data-pv-submit data-pv-confirm="¿Guardar la política de emisión? Revisa su impacto antes de confirmar."><input type="hidden" name="csrf" value="<?= $pf_csrf ?>"><input type="hidden" name="op" value="guardar_politica"><input type="hidden" name="revision" value="<?= $pf_escape($pv_politica['revision'] ?? 1) ?>"><label class="pv-check"><input type="checkbox" name="exigir_prefactura" value="1" <?= ($pv_politica['exigir_prefactura'] ?? false)?'checked':'' ?>> Exigir prefactura para toda emisión</label><p class="pv-setting-hint">Activada: para timbrar se necesita una prefactura vinculada y la revisión exigida. Desactivada: no añade esta obligación general; se conservan las restricciones de cada proceso.</p><label class="pv-check"><input type="checkbox" name="permitir_excepciones" value="1" <?= ($pv_politica['permitir_excepciones'] ?? false)?'checked':'' ?>> Permitir excepciones justificadas y auditadas</label><p class="pv-setting-hint">Permite registrar una autorización especial con motivo e historial. No equivale a la aprobación de los revisores.</p><button class="pf-button pf-primary">Guardar política</button></form><?php require __DIR__.'/_revision_factura_politica.php'; ?></section>
<section class="pf-card pv-panel" id="pv-config-revisores" data-pv-workspace-panel>
    <h2>Revisores</h2>
    <?php if ($pf_permite('consulta_validacion') && array_key_exists('pendientes_asignacion',$pv_admin)): ?>
    <?php $pv_hay_correcciones = in_array(true, array_column($pv_pendientes_asignacion, 'correccion_fiscal'), true); ?>
    <section class="pv-stage" aria-labelledby="pv-propuestas-sin-revisor">
        <div class="pv-heading">
            <h3 id="pv-propuestas-sin-revisor"><?= $pv_hay_correcciones ? 'Solicitudes pendientes de asignación' : 'Propuestas pendientes de asignación' ?></h3>
            <span class="pv-badge"><?= count($pv_pendientes_asignacion) ?></span>
        </div>
        <?php if (!$pv_pendientes_asignacion): ?>
            <p>Todas las propuestas tienen revisores disponibles.</p>
        <?php else: ?>
            <p>Abre el expediente para asignar revisores. <?= $pv_hay_correcciones
                ? 'Cada operación permanece bloqueada hasta completar su aprobación.'
                : 'El timbrado permanece bloqueado hasta completar la aprobación.' ?></p>
            <ul class="pv-history">
                <?php foreach ($pv_pendientes_asignacion as $pv_pendiente): ?>
                <li>
                    <strong><?= $pf_escape($pv_pendiente['folio']) ?></strong>
                    <p><?= !empty($pv_pendiente['correccion_fiscal']) ? 'Corrección fiscal' : 'Solicitud' ?> <?= $pf_escape($pv_pendiente['id']) ?> · <?= $pf_escape(implode(', ',$pv_pendiente['etapas'])) ?></p>
                    <a class="pf-button pf-secondary" href="<?= $pf_escape($pf_url('consulta_validacion',(int)$pv_pendiente['id'])) ?>#pv-review-stages">
                        Abrir solicitud <?= $pf_escape($pv_pendiente['id']) ?>
                    </a>
                </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
    <?php endif; ?>
    <h3>Habilitar acceso por perfil</h3>
    <p>Habilita la consulta y las decisiones de revisión para el perfil elegido. Cada persona verá únicamente sus documentos asignados.</p>
    <form method="post" action="<?= $pf_escape($pf_url('procesos_validacion')) ?>" data-pv-submit data-pv-confirm="¿Habilitar las acciones de revisión para el perfil del usuario seleccionado? Cada usuario verá solo sus asignaciones.">
        <input type="hidden" name="csrf" value="<?= $pf_csrf ?>">
        <input type="hidden" name="op" value="habilitar_revisor">
        <label>Usuario y perfil<select name="usuario_id" required><option value="">Selecciona al revisor</option><?php foreach ($pv_usuarios as $u): ?><option value="<?= $pf_escape($u['id']) ?>"><?= $pf_escape($u['nombre'].' · '.$u['grupo'].(($u['puede_revisar'] ?? false)?' · Habilitado':'')) ?></option><?php endforeach; ?></select></label>
        <button class="pf-button pf-secondary">Habilitar perfil para revisión</button>
    </form>
</section></div></section>
