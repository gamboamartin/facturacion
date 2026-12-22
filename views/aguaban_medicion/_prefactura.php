<?php
$am_cierre_id = (int)$am_cierre_seleccionado['id'];
$am_prefactura_id = (int)($am_cierre_seleccionado['prefactura_id'] ?? 0);
$am_solicitud_id = (int)($am_cierre_seleccionado['solicitud_id'] ?? 0);
$am_url_prefacturas = $am['url_prefacturas'] ?? '';
$am_envio = $am_cierre_seleccionado['envio'] ?? $am['opciones_envio'] ?? [];
$am_url_prefactura = $am_cierre_seleccionado['url_prefactura'] ?? $am['url_prefactura'] ?? $am_envio['url_prefactura'] ?? '';
$am_estado_solicitud = $am_envio['solicitud_estado'] ?? '';
$am_reenviar = in_array($am_estado_solicitud, ['devuelta', 'invalidada'], true);
$am_envio_etapas = $am_envio['etapas'] ?? [];
$am_envio_archivos = $am_envio['evidencias'] ?? [];
$am_borradores = $am['borradores']['registros'] ?? $am['borradores'] ?? [];
$am_cierre_contexto = $am_contexto + ['cierre_id' => $am_cierre_id];
?>
<section id="am-prefactura" class="am-panel am-panel-acento" aria-labelledby="am-prefactura-titulo" tabindex="-1">
    <div class="am-panel-cabecera">
        <div>
            <h3 id="am-prefactura-titulo">Prefactura del cierre</h3>
            <p class="am-tenue"><?= $am_e($am_fecha($am_cierre_seleccionado['desde'] ?? '')) ?> al <?= $am_e($am_fecha($am_cierre_seleccionado['hasta'] ?? '')) ?> <span aria-hidden="true">·</span> <?= $am_e($am_decimal($am_cierre_seleccionado['volumen_m3'] ?? null)) ?> m³</p>
        </div>
        <?php if ($am_url_prefactura !== ''): ?><a class="am-boton am-secundario" href="<?= $am_e($am_url_prefactura) ?>">Abrir prefactura</a><?php endif; ?>
    </div>
    <?php if ($am_prefactura_id === 0 && $am_permite('preparar_prefactura')): ?>
        <p>Asocia un borrador del receptor y la partida cuya cantidad coincida con el volumen del cierre.</p>
        <?php if ($am_url_prefacturas !== ''): ?><a class="am-enlace" href="<?= $am_e($am_url_prefacturas) ?>">Ir a Prefacturas</a><?php endif; ?>
        <?php if ($am_borradores !== []): ?>
            <form method="post" action="<?= $am_e($am_url('preparar_prefactura', $am_id, $am_cierre_contexto)) ?>" class="am-formulario am-enlace-prefactura" data-am-asociar>
                <input type="hidden" name="csrf" value="<?= $am_csrf ?>">
                <input type="hidden" name="cierre_id" value="<?= $am_cierre_id ?>">
                <div class="am-campo"><label for="am-prefactura-id">Borrador del receptor</label>
                    <select id="am-prefactura-id" name="prefactura_id" required data-am-borrador>
                        <option value="">Selecciona una prefactura</option>
                        <?php foreach ($am_borradores as $am_borrador): ?>
                            <option value="<?= (int)$am_borrador['id'] ?>"><?= $am_e(($am_borrador['codigo'] ?? '') . ' · ' . $am_fecha($am_borrador['fecha'] ?? '')) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="am-campo"><label for="am-partida">Partida de consumo</label>
                    <select id="am-partida" name="partida" required data-am-partida>
                        <option value="">Selecciona el concepto</option>
                        <?php foreach ($am_borradores as $am_borrador): ?>
                            <?php if (!empty($am_borrador['partidas'])): ?>
                                <optgroup label="<?= $am_e($am_borrador['codigo'] ?? '') ?>" data-am-grupo="<?= (int)$am_borrador['id'] ?>">
                                    <?php foreach ($am_borrador['partidas'] as $am_partida): ?>
                                        <option value="<?= (int)$am_partida['posicion'] ?>"><?= $am_e($am_partida['posicion'] . '. ' . $am_partida['descripcion'] . ' · Cantidad: ' . $am_decimal($am_partida['cantidad'])) ?></option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="am-acciones am-campo-ancho"><button class="am-boton am-primario" type="submit">Asociar borrador</button></div>
            </form>
        <?php else: ?>
            <div class="am-vacio am-enlace-prefactura"><strong>No hay borradores disponibles para el receptor del punto.</strong><p>Guarda un borrador en Prefacturas y vuelve a abrir el cierre.</p></div>
        <?php endif; ?>
        <details class="am-detalles">
            <summary>Asociar por identificador</summary>
            <form method="post" action="<?= $am_e($am_url('preparar_prefactura', $am_id, $am_cierre_contexto)) ?>" class="am-formulario">
                <input type="hidden" name="csrf" value="<?= $am_csrf ?>">
                <input type="hidden" name="cierre_id" value="<?= $am_cierre_id ?>">
                <div class="am-campo"><label for="am-prefactura-id-manual">ID del borrador</label><input type="text" id="am-prefactura-id-manual" name="prefactura_id" inputmode="numeric" pattern="[1-9][0-9]*" required></div>
                <div class="am-campo"><label for="am-partida-manual">Núm. de partida en el borrador</label><input id="am-partida-manual" type="number" name="partida" min="1" step="1" required></div>
                <div class="am-acciones am-campo-ancho"><button class="am-boton am-secundario" type="submit">Asociar por ID</button></div>
            </form>
        </details>
    <?php elseif ($am_prefactura_id > 0): ?>
        <p class="am-nota">Borrador vinculado <?= $am_e($am_cierre_seleccionado['prefactura_codigo'] ?? ('#' . $am_prefactura_id)) ?>.</p>
        <?php if ($am_solicitud_id > 0 && !$am_reenviar): ?>
            <p class="am-aviso am-aviso-exito" role="status"><?= $am_e(match ($am_estado_solicitud) {
                'aprobada' => 'La prefactura ya fue aprobada.',
                'exceptuada' => 'La prefactura se registró como exceptuada del proceso de revisión.',
                'en_revision' => 'La prefactura está en revisión.',
                default => 'La solicitud de revisión se generó para este cierre.',
            }) ?> Solicitud <?= $am_solicitud_id ?>.</p>
        <?php elseif ($am_permite('enviar_prefactura') && $am_envio !== []): ?>
            <?php if ($am_reenviar): ?>
                <p class="am-aviso am-aviso-neutro"><?= $am_estado_solicitud === 'devuelta'
                    ? 'La prefactura fue devuelta. Consulta el motivo en la prefactura y verifica los respaldos antes de reenviar.'
                    : 'La versión anterior ya no está vigente. Verifica los respaldos antes de reenviar.' ?></p>
            <?php endif; ?>
            <form action="<?= $am_e($am_url('enviar_prefactura', $am_id, $am_cierre_contexto)) ?>" method="post" class="am-envio-rf">
                <input type="hidden" name="csrf" value="<?= $am_csrf ?>">
                <input type="hidden" name="cierre_id" value="<?= $am_cierre_id ?>">
                <?php if ($am_envio_etapas !== [] && $am_envio_archivos !== []): ?>
                    <p>Selecciona la etapa y el tipo de documento para los archivos que respaldan la prefactura.</p>
                    <?php foreach ($am_envio_archivos as $am_envio_archivo): ?>
                        <?php $am_envio_archivo_id = (int)$am_envio_archivo['id']; ?>
                        <fieldset class="am-formulario am-clasificar" data-am-clasificar>
                            <legend><?= $am_e($am_envio_archivo['nombre'] ?? ('Evidencia ' . $am_envio_archivo_id)) ?></legend>
                            <div class="am-campo">
                                <label for="am-etapa-<?= $am_envio_archivo_id ?>">Etapa</label>
                                <select id="am-etapa-<?= $am_envio_archivo_id ?>" name="asignaciones[<?= $am_envio_archivo_id ?>][etapa]" data-am-etapa>
                                    <option value="">No adjuntar este archivo</option>
                                    <?php foreach ($am_envio_etapas as $am_envio_etapa): ?>
                                        <option value="<?= $am_e($am_envio_etapa['codigo'] ?? '') ?>"><?= $am_e($am_envio_etapa['nombre'] ?? '') ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="am-campo">
                                <label for="am-documento-<?= $am_envio_archivo_id ?>">Tipo de documento</label>
                                <select id="am-documento-<?= $am_envio_archivo_id ?>" name="asignaciones[<?= $am_envio_archivo_id ?>][documento_codigo]" data-am-documento>
                                    <option value="">Sin clasificación</option>
                                    <?php foreach ($am_envio_etapas as $am_envio_etapa): ?>
                                        <?php if (!empty($am_envio_etapa['documentos'])): ?>
                                            <optgroup label="<?= $am_e($am_envio_etapa['nombre'] ?? '') ?>" data-am-grupo="<?= $am_e($am_envio_etapa['codigo'] ?? '') ?>">
                                                <?php foreach ($am_envio_etapa['documentos'] as $am_envio_doc): ?>
                                                    <option value="<?= $am_e($am_envio_doc['codigo'] ?? '') ?>"><?= $am_e($am_envio_doc['nombre'] ?? '') ?><?= !empty($am_envio_doc['obligatorio']) ? ' (obligatorio)' : '' ?></option>
                                                <?php endforeach; ?>
                                            </optgroup>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </fieldset>
                    <?php endforeach; ?>
                <?php elseif ($am_envio_archivos === []): ?>
                    <p class="am-aviso am-aviso-neutro">Este cierre no tiene archivos para adjuntar. La configuración de revisión determina si se pueden entregar después.</p>
                <?php endif; ?>
                <div class="am-acciones"><button class="am-boton am-primario" type="submit"><?= $am_reenviar ? 'Reenviar a revisión RF-04' : 'Enviar a revisión RF-04' ?></button></div>
            </form>
        <?php endif; ?>
    <?php else: ?>
        <p class="am-tenue">Este cierre aún no está vinculado a una prefactura.</p>
    <?php endif; ?>
</section>
