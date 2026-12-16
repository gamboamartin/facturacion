<?php
/** Campos compartidos por el envío de una prefactura o una factura vinculada. */
if (empty($ev_etapas)) {
    return;
}
$ev_escape = static fn(string|int $valor): string => htmlspecialchars((string)$valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$ev_campo_modo = 'carga_'.$ev_tipo;
$ev_max_archivos = (int)($ev_carga['archivos_por_envio'] ?? 20);
$ev_max_archivo = (int)($ev_carga['archivo_bytes'] ?? 20971520);
$ev_max_lote = (int)($ev_carga['lote_bytes'] ?? 52428800);
$ev_disponible = ($ev_carga['almacen_disponible'] ?? true) && min($ev_max_archivos, $ev_max_archivo, $ev_max_lote) > 0;
$ev_tamano = static fn(int $bytes): string => $bytes >= 1048576
    ? number_format(floor($bytes / 104857.6) / 10, 1, '.', '').' MB'
    : number_format(floor($bytes / 102.4) / 10, 1, '.', '').' KB';
$ev_aceptados = '.jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx,.eml,.msg';
?>
<fieldset class="ev-submit-files" data-ev-submit-files data-ev-max-files="<?= $ev_max_archivos ?>"
          data-ev-max-file="<?= $ev_max_archivo ?>" data-ev-max-batch="<?= $ev_max_lote ?>">
    <legend>Adjuntos de la solicitud</legend>
    <?php if ($ev_disponible): ?>
    <p>Los archivos seleccionados se guardan al enviar a revisión.</p>
    <small>Fotos, PDF, Word, Excel y correos. Hasta <?= $ev_max_archivos ?> archivos por envío,
        <?= $ev_tamano($ev_max_archivo) ?> por archivo y <?= $ev_tamano($ev_max_lote) ?> en total.</small>
    <?php else: ?>
    <p role="status">La carga de archivos no está disponible en este momento.</p>
    <?php endif; ?>
    <?php foreach ($ev_etapas as $ev_etapa):
        $ev_regla = $ev_etapa['evidencia'];
        $ev_obligatorio_al_enviar = ($ev_regla[$ev_campo_modo] ?? 'revision') === 'solicitante';
        $ev_documentos = $ev_regla['documentos'] ?? [];
        $ev_minimo = $ev_obligatorio_al_enviar && !$ev_documentos ? (int)$ev_regla['minimo'] : 0;
        $ev_prefijo = 'evidencias['.$ev_etapa['codigo'].']';
        $ev_faltantes_al_enviar = $ev_minimo > 0 || ($ev_obligatorio_al_enviar && in_array(true, array_column($ev_documentos, 'obligatorio'), true));
    ?>
    <fieldset class="ev-submit-stage" <?= !$ev_disponible && $ev_faltantes_al_enviar ? 'data-ev-submit-blocked' : '' ?>>
        <legend><?= $ev_escape($ev_etapa['nombre']) ?></legend>
        <?php if (!empty($ev_regla['instrucciones'])): ?><p class="ev-submit-instructions"><?= $ev_escape($ev_regla['instrucciones']) ?></p><?php endif; ?>
        <?php if (!$ev_obligatorio_al_enviar): ?><p>El revisor puede completar los documentos que falten antes de aprobar.</p><?php endif; ?>
        <?php if (!$ev_disponible && $ev_faltantes_al_enviar): ?><p>Esta etapa pide adjuntos para enviar la solicitud. Vuelve a intentarlo cuando esté disponible la carga.</p><?php endif; ?>
        <?php if ($ev_disponible && $ev_documentos): ?>
        <div class="ev-submit-grid">
            <?php foreach ($ev_documentos as $ev_documento):
                $ev_requerido = $ev_obligatorio_al_enviar && $ev_documento['obligatorio'];
                $ev_requisito = $ev_requerido ? 'Obligatorio al enviar' : ($ev_documento['obligatorio'] ? 'Obligatorio para aprobar' : 'Opcional');
            ?>
            <label><span><?= $ev_escape($ev_documento['nombre']) ?> <small><?= $ev_requisito ?></small></span>
                <input type="file" name="<?= $ev_escape($ev_prefijo.'['.$ev_documento['codigo'].'][]') ?>"
                       accept="<?= $ev_aceptados ?>" multiple <?= $ev_requerido ? 'required' : '' ?> data-ev-submit-input>
            </label>
            <?php endforeach; ?>
        </div>
        <?php elseif ($ev_disponible): ?>
        <label><span>Archivos de respaldo
            <?php if ($ev_minimo > 0): ?><small>Al menos <?= $ev_minimo ?> al enviar</small>
            <?php elseif (!empty($ev_regla['minimo'])): ?><small>Al menos <?= (int)$ev_regla['minimo'] ?> para aprobar</small>
            <?php else: ?><small>Opcional</small><?php endif; ?>
            </span>
            <input type="file" name="<?= $ev_escape($ev_prefijo.'[_general][]') ?>" accept="<?= $ev_aceptados ?>"
                   multiple <?= $ev_minimo > 0 ? 'required' : '' ?> data-ev-submit-input data-ev-min="<?= $ev_minimo ?>">
        </label>
        <?php endif; ?>
    </fieldset>
    <?php endforeach; ?>
    <p class="ev-submit-error" role="alert" data-ev-submit-error hidden></p>
</fieldset>
