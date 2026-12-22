<?php
$am_archivos = $am['evidencias'] ?? [];
$am_lectura_contexto = $am_contexto + ['lectura_id' => $am_seleccion_lectura];
$am_datos_lectura = $am['lectura_seleccionada'] ?? null;
if (!is_array($am_datos_lectura)) {
    $am_datos_lectura = array_column($am_lecturas, null, 'id')[$am_seleccion_lectura] ?? [];
}
$am_peso_maximo = max(1, (int)($am['max_evidencia_bytes'] ?? 20 * 1024 * 1024));
$am_tamano_archivo = static fn(int $tamano): string => $tamano >= 1024 * 1024
    ? number_format($tamano / (1024 * 1024), 1) . ' MiB'
    : number_format($tamano / 1024, 0) . ' KiB';
$am_lectura_cerrada = ($am_datos_lectura['periodo_cerrado'] ?? false) === true;
$am_revision = $am_permite('revisar_lectura') && !$am_lectura_cerrada;
?>
<section id="am-evidencias" class="am-panel am-panel-acento am-evidencia" aria-labelledby="am-evidencia-titulo" tabindex="-1">
    <div class="am-panel-cabecera">
        <div>
            <h3 id="am-evidencia-titulo">Evidencia de la lectura</h3>
            <p class="am-tenue">Lectura <?= $am_seleccion_lectura ?><?= isset($am_datos_lectura['fecha_programada']) ? ' · ' . $am_e($am_fecha($am_datos_lectura['fecha_programada'])) : '' ?></p>
        </div>
        <a class="am-boton am-secundario" href="<?= $am_e($am_url('consulta', $am_id, $am_contexto)) ?>#am-historial">Volver al historial</a>
    </div>
    <?php if ($am_texto($am_datos_lectura['observaciones'] ?? '') !== ''): ?>
        <p class="am-nota"><strong>Observaciones:</strong> <?= $am_e($am_datos_lectura['observaciones']) ?></p>
    <?php endif; ?>
    <?php if ($am_archivos === []): ?>
        <div class="am-vacio"><strong>Esta lectura no tiene archivos adjuntos.</strong></div>
    <?php else: ?>
        <ul class="am-archivos" aria-label="Archivos de evidencia">
            <?php foreach ($am_archivos as $am_archivo): ?>
                <?php
                $am_archivo_id = (int)$am_archivo['id'];
                $am_archivo_contexto = $am_lectura_contexto + ['evidencia_id' => $am_archivo_id];
                $am_mime = $am_archivo['mimetype'] ?? '';
                $am_descargable = ($am_archivo['disponible'] ?? false) === true && $am_permite('descargar_evidencia');
                $am_es_foto = in_array($am_mime, ['image/jpeg', 'image/png', 'image/webp'], true);
                $am_es_video = $am_mime === 'video/mp4';
                $am_nombre_archivo = $am_archivo['nombre'] ?? 'Archivo de evidencia';
                ?>
                <li>
                    <?php if ($am_descargable && $am_es_foto): ?>
                        <img class="am-vista-evidencia" src="<?= $am_e($am_url('descargar_evidencia', $am_id, $am_archivo_contexto + ['ver' => 1])) ?>" alt="<?= $am_e($am_nombre_archivo) ?>" loading="lazy">
                    <?php endif; ?>
                    <div class="am-dato-archivo">
                        <strong><?= $am_e($am_nombre_archivo) ?></strong>
                        <small><?= $am_es_video ? 'Video' : ($am_es_foto ? 'Foto' : 'Archivo') ?><?= !empty($am_archivo['tamano_bytes']) ? ' · ' . $am_e($am_tamano_archivo((int)$am_archivo['tamano_bytes'])) : '' ?></small>
                        <?php if (!($am_archivo['disponible'] ?? false)): ?><span class="am-estado am-estado-alerta">Archivo no disponible</span><?php endif; ?>
                        <?php if ($am_descargable): ?>
                            <div class="am-acciones">
                                <?php if ($am_es_foto || $am_es_video): ?><a class="am-enlace" target="_blank" rel="noopener" href="<?= $am_e($am_url('descargar_evidencia', $am_id, $am_archivo_contexto + ['ver' => 1])) ?>" aria-label="<?= $am_e('Abrir ' . $am_nombre_archivo . ' en otra pestaña') ?>">Ver archivo <span aria-hidden="true">↗</span></a><?php endif; ?>
                                <a class="am-enlace" href="<?= $am_e($am_url('descargar_evidencia', $am_id, $am_archivo_contexto)) ?>" aria-label="<?= $am_e('Descargar ' . $am_nombre_archivo) ?>">Descargar</a>
                            </div>
                        <?php endif; ?>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
    <?php if ($am_lectura_cerrada): ?>
        <p class="am-aviso am-aviso-neutro">Periodo cerrado. Los archivos se conservan para consulta.</p>
    <?php endif; ?>
    <?php if ($am_permite('adjuntar_evidencia') && !$am_lectura_cerrada): ?>
        <form method="post" enctype="multipart/form-data" action="<?= $am_e($am_url('adjuntar_evidencia', $am_id, $am_contexto)) ?>" class="am-carga" data-am-carga>
            <input type="hidden" name="csrf" value="<?= $am_csrf ?>">
            <input type="hidden" name="lectura_id" value="<?= $am_seleccion_lectura ?>">
            <div class="am-campo">
                <label for="am-archivo">Adjuntar foto o video</label>
                <input id="am-archivo" type="file" name="archivo" accept="image/jpeg,image/png,image/webp,video/mp4" aria-describedby="am-archivo-ayuda am-archivo-estado" data-am-max="<?= $am_peso_maximo ?>" required>
                <small id="am-archivo-ayuda">JPG, PNG, WebP o MP4, hasta <?= $am_e($am_tamano_archivo($am_peso_maximo)) ?> por archivo.</small>
                <small id="am-archivo-estado" role="status" data-am-archivo-estado></small>
            </div>
            <button type="submit" class="am-boton am-primario">Adjuntar archivo</button>
        </form>
    <?php endif; ?>
    <?php if ($am_revision): ?>
        <details class="am-detalles">
            <summary>Revisar o corregir lectura</summary>
            <form method="post" action="<?= $am_e($am_url('revisar_lectura', $am_id, $am_contexto)) ?>" class="am-formulario" data-am-revision>
                <input type="hidden" name="csrf" value="<?= $am_csrf ?>">
                <input type="hidden" name="lectura_id" value="<?= $am_seleccion_lectura ?>">
                <div class="am-campo"><label for="am-decision">Decisión</label><select id="am-decision" name="accion_revision" data-am-decision required>
                    <option value="">Selecciona una decisión</option>
                    <option value="validar">Validar lectura</option>
                    <option value="corregir">Corregir acumulado</option>
                    <option value="rechazar">Rechazar lectura</option>
                </select></div>
                <div class="am-campo" data-am-correccion><label for="am-valor-corregido">Lectura corregida</label><input id="am-valor-corregido" type="text" name="lectura_actual" inputmode="decimal" maxlength="13" pattern="[0-9]+([.,][0-9]{1,3})?" aria-describedby="am-correccion-ayuda"><small id="am-correccion-ayuda">Completa este valor si elegiste corregir.</small></div>
                <div class="am-campo am-campo-ancho"><label for="am-motivo-revision">Motivo de la revisión</label><textarea id="am-motivo-revision" name="motivo" maxlength="500" rows="2" required></textarea></div>
                <div class="am-acciones am-campo-ancho"><button type="submit" class="am-boton am-secundario">Guardar decisión</button></div>
            </form>
        </details>
    <?php endif; ?>
</section>
