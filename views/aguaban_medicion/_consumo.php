<?php
$am_concentrado = $am['concentrado'] ?? [];
$am_consumos = $am_concentrado['registros'] ?? [];
$am_pendientes = $am_concentrado['pendientes'] ?? 0;
$am_pendientes = is_array($am_pendientes) ? count($am_pendientes) : max(0, (int)$am_pendientes);
$am_estados_consumo = [
    'completo' => ['Completo', 'ok'],
    'conciliado' => ['Conciliado', 'ok'],
    'valido' => ['Validado', 'ok'],
    'aclarado' => ['Aclarado', 'ok'],
    'faltante' => ['Falta lectura', 'alerta'],
    'pendiente' => ['Por revisar', 'alerta'],
    'contraste_pendiente' => ['Contraste por revisar', 'alerta'],
    'observado' => ['Por revisar', 'alerta'],
    'diferencia' => ['Diferencia por revisar', 'alerta'],
    'negativo' => ['Acumulado descendente', 'error'],
    'sustitucion' => ['Cambio de equipo', 'neutro'],
];
$am_tolerancia = $am['tolerancia_m3'] ?? $am_concentrado['tolerancia_m3'] ?? null;
$am_muestra_caudal = $am_modo === 'diario';
$am_explicacion = match ($am_modo) {
    'mensual' => 'Concilia los acumulados de un periodo y revisa los cortes pendientes antes de cerrar.',
    'diario' => 'Compara los cierres de tarde de días consecutivos. Un corte ausente queda pendiente.',
    default => 'Compara la mañana y la tarde del mismo equipo. El medidor del cliente sirve como contraste.',
};
?>
<section id="am-consumo" class="am-seccion" aria-labelledby="am-consumo-titulo" tabindex="-1">
    <div class="am-seccion-titulo">
        <div><h2 id="am-consumo-titulo">Consumo y revisión</h2><p><?= $am_e($am_explicacion) ?></p></div>
        <a href="#am-filtros" class="am-enlace">Cambiar fechas o tipo de consumo</a>
    </div>
    <div class="am-balance">
        <dl class="am-metrica am-metrica-control">
            <dt>Consumo de control calculado</dt><dd><?= $am_e($am_decimal($am_concentrado['total_m3'] ?? null)) ?> <span>m³</span></dd>
            <?php if ($am_concentrado['total_parcial'] ?? ($am_pendientes > 0)): ?><dd class="am-metrica-ayuda">Total preliminar. Aún hay intervalos por revisar.</dd><?php endif; ?>
        </dl>
        <dl class="am-metrica">
            <dt>Intervalos pendientes</dt><dd><?= $am_pendientes ?></dd>
            <dd class="am-metrica-ayuda"><?= $am_pendientes === 0 ? 'No se detectaron pendientes en la consulta.' : 'Revísalos antes de cerrar el periodo.' ?></dd>
        </dl>
        <dl class="am-metrica">
            <dt>Tolerancia de contraste</dt><dd><?= $am_e($am_decimal($am_tolerancia)) ?> <span>m³</span></dd>
            <dd class="am-metrica-ayuda">Diferencia permitida entre equipos.</dd>
        </dl>
    </div>
    <div class="am-panel">
        <h3>Detalle por fecha</h3>
        <?php if ($am_consumos === []): ?>
            <div class="am-vacio"><strong>Sin intervalos calculados</strong><p>Selecciona otro periodo o completa las lecturas de control.</p></div>
        <?php else: ?>
            <div class="am-tabla" role="region" aria-label="Concentrado de consumo" tabindex="0">
                <table role="table">
                    <thead role="rowgroup"><tr role="row"><th scope="col" role="columnheader">Fecha</th><th scope="col" role="columnheader" class="am-numero">Control (m³)</th><th scope="col" role="columnheader" class="am-numero">Cliente (m³)</th><th scope="col" role="columnheader" class="am-numero">Diferencia (m³)</th><?php if ($am_muestra_caudal): ?><th scope="col" role="columnheader" class="am-numero">Caudal (L/s)</th><?php endif; ?><th scope="col" role="columnheader">Resultado</th></tr></thead>
                    <tbody role="rowgroup">
                    <?php foreach ($am_consumos as $am_consumo): ?>
                        <?php
                        $am_detalles = $am_consumo['detalle'] ?? '';
                        $am_detalles = is_array($am_detalles) ? array_values(array_filter(array_map($am_texto, $am_detalles))) : [$am_texto($am_detalles)];
                        $am_estado_crudo = $am_texto($am_consumo['estado'] ?? '');
                        $am_estado = $am_estados_consumo[$am_estado_crudo] ?? [ucfirst(str_replace('_', ' ', $am_estado_crudo)) ?: 'Sin clasificar', 'neutro'];
                        ?>
                        <tr role="row">
                            <th scope="row" role="rowheader"><?= $am_e($am_fecha($am_consumo['fecha'] ?? '')) ?></th>
                            <?php foreach (['control_m3' => 'Control (m³)', 'cliente_m3' => 'Cliente (m³)', 'diferencia_m3' => 'Diferencia (m³)'] as $am_volumen => $am_etiqueta_volumen): ?>
                                <td role="cell" class="am-numero"><span class="am-etiqueta-movil" aria-hidden="true"><?= $am_e($am_etiqueta_volumen) ?></span><?= $am_e($am_decimal($am_consumo[$am_volumen] ?? null)) ?></td>
                            <?php endforeach; ?>
                            <?php if ($am_muestra_caudal): ?><td role="cell" class="am-numero"><span class="am-etiqueta-movil" aria-hidden="true">Caudal (L/s)</span><?= $am_e($am_decimal($am_consumo['caudal_lps'] ?? null)) ?></td><?php endif; ?>
                            <td role="cell" class="am-celda-accion">
                                <span class="am-estado am-estado-<?= $am_e($am_estado[1]) ?>"><?= $am_e($am_estado[0]) ?></span>
                                <?php foreach ($am_detalles as $am_detalle): ?><?php if ($am_detalle !== ''): ?><small><?= $am_e($am_detalle) ?></small><?php endif; ?><?php endforeach; ?>
                                <?php if (!empty($am_consumo['motivo_revision'])): ?><small>Aclaración: <?= $am_e($am_consumo['motivo_revision']) ?></small><?php endif; ?>
                                <?php if ($am_permite('resolver_intervalo') && $am_estado_crudo === 'contraste_pendiente' && !empty($am_consumo['huella'])): ?>
                                    <details class="am-detalles am-aclaracion">
                                        <summary>Aclarar diferencia</summary>
                                        <form method="post" action="<?= $am_e($am_url('resolver_intervalo', $am_id, $am_contexto)) ?>">
                                            <input type="hidden" name="csrf" value="<?= $am_csrf ?>">
                                            <input type="hidden" name="fecha" value="<?= $am_e($am_consumo['fecha'] ?? '') ?>">
                                            <input type="hidden" name="modo" value="<?= $am_e($am_modo) ?>">
                                            <input type="hidden" name="huella" value="<?= $am_e($am_consumo['huella']) ?>">
                                            <div class="am-campo"><label for="am-aclarar-<?= $am_e($am_consumo['fecha'] ?? '') ?>">Motivo de la aclaración</label><textarea id="am-aclarar-<?= $am_e($am_consumo['fecha'] ?? '') ?>" name="motivo" rows="2" maxlength="500" required></textarea></div>
                                            <button class="am-boton am-secundario" type="submit">Guardar aclaración</button>
                                        </form>
                                    </details>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <p class="am-nota">El cero indica consumo medido de 0 m³. El guion indica que no existe un valor calculado.</p>
        <?php endif; ?>
    </div>

    <?php if ($am_permite('registrar_sustitucion') || $am_permite('configurar_medicion')): ?>
        <div class="am-panel am-tareas-revision">
            <h3>Acciones de revisión</h3>
            <?php if ($am_permite('registrar_sustitucion')): ?>
                <details class="am-detalles">
                    <summary>Registrar sustitución de medidor</summary>
                    <form class="am-formulario" method="post" action="<?= $am_e($am_url('registrar_sustitucion', $am_id, $am_contexto)) ?>">
                        <input type="hidden" name="csrf" value="<?= $am_csrf ?>">
                        <p class="am-nota am-campo-ancho">Usa los identificadores del detalle de las lecturas. El retiro y la instalación corresponden a equipos distintos.</p>
                        <div class="am-campo"><label for="am-retiro">Lectura de retiro</label><input id="am-retiro" type="text" name="lectura_retiro_id" list="am-lecturas-sustitucion" inputmode="numeric" pattern="[1-9][0-9]*" required></div>
                        <div class="am-campo"><label for="am-instalacion">Lectura de instalación</label><input id="am-instalacion" type="text" name="lectura_instalacion_id" list="am-lecturas-sustitucion" inputmode="numeric" pattern="[1-9][0-9]*" required></div>
                        <datalist id="am-lecturas-sustitucion">
                            <?php foreach ($am_lecturas as $am_fila): ?>
                                <option value="<?= (int)$am_fila['id'] ?>" label="<?= $am_e($am_fecha($am_fila['fecha_programada'] ?? '') . ' · ' . $am_rol($am_fila['propietario'] ?? '') . ' · ' . ($am_fila['numero_serie'] ?? '') . ' · ' . $am_decimal($am_fila['lectura_actual'] ?? null)) ?>"></option>
                            <?php endforeach; ?>
                        </datalist>
                        <div class="am-campo am-campo-ancho"><label for="am-sustitucion-motivo">Motivo del reemplazo</label><textarea id="am-sustitucion-motivo" name="motivo" maxlength="500" rows="2" required></textarea></div>
                        <div class="am-acciones am-campo-ancho"><button class="am-boton am-secundario" type="submit">Registrar sustitución</button></div>
                    </form>
                </details>
            <?php endif; ?>
            <?php if ($am_permite('configurar_medicion')): ?>
                <details class="am-detalles">
                    <summary>Configurar tolerancia de contraste</summary>
                    <form class="am-formulario" method="post" action="<?= $am_e($am_url('configurar_medicion', $am_id, $am_contexto)) ?>">
                        <input type="hidden" name="csrf" value="<?= $am_csrf ?>">
                        <div class="am-campo"><label for="am-tolerancia">Tolerancia (m³)</label><input id="am-tolerancia" type="text" name="tolerancia_m3" inputmode="decimal" value="<?= $am_e($am_tolerancia ?? '') ?>" maxlength="13" pattern="[0-9]+([.,][0-9]{1,3})?" required></div>
                        <div class="am-acciones"><button class="am-boton am-secundario" type="submit">Guardar tolerancia</button></div>
                    </form>
                </details>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</section>
