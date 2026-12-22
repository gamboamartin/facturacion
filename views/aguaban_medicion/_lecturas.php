<?php
$am_lecturas = $am['lecturas']['registros'] ?? [];
$am_siguiente_lectura = $am['lecturas']['siguiente'] ?? null;
$am_seleccion_lectura = max(0, (int)($am['seleccion_lectura'] ?? 0));
$am_estados_lectura = [
    'valida' => ['Validada', 'ok'],
    'observada' => ['Por revisar', 'alerta'],
    'rechazada' => ['Rechazada', 'error'],
];
?>
<div class="am-panel am-historial" id="am-historial">
    <div class="am-panel-cabecera">
        <h3>Historial de lecturas</h3>
        <span class="am-tenue"><?= $am_e($am_fecha($am_desde)) ?> al <?= $am_e($am_fecha($am_hasta)) ?></span>
    </div>
    <?php if ($am_lecturas === []): ?>
        <div class="am-vacio"><strong>Sin lecturas en estas fechas</strong><p>Cambia el periodo o captura la primera lectura.</p></div>
    <?php else: ?>
        <div class="am-tabla" role="region" aria-label="Historial de lecturas" tabindex="0">
            <table role="table">
                <thead role="rowgroup"><tr role="row"><th scope="col" role="columnheader">Fecha y turno</th><th scope="col" role="columnheader">Equipo</th><th scope="col" role="columnheader" class="am-numero"><?= $am_es_cisterna ? 'Altura (m)' : 'Acumulado (m³)' ?></th><th scope="col" role="columnheader">Estado</th><th scope="col" role="columnheader">Acción</th></tr></thead>
                <tbody role="rowgroup">
                <?php foreach ($am_lecturas as $am_fila): ?>
                    <?php
                    $am_lectura_id = (int)$am_fila['id'];
                    $am_estado = $am_estados_lectura[$am_fila['status_proceso'] ?? ''] ?? ['Sin clasificar', 'neutro'];
                    $am_hora_lectura = substr($am_texto($am_fila['fecha_lectura_campo'] ?? ''), 11, 5);
                    ?>
                    <tr role="row"<?= $am_lectura_id === $am_seleccion_lectura ? ' class="am-fila-activa"' : '' ?>>
                        <th scope="row" role="rowheader"><?= $am_e($am_fecha($am_fila['fecha_programada'] ?? '')) ?><small><?= $am_e(match ($am_fila['turno'] ?? '') {
                            'manana', 'mañana' => 'Mañana', 'tarde' => 'Tarde', default => 'Turno sin clasificar',
                        }) ?><?= $am_hora_lectura !== '' ? ' · ' . $am_e($am_hora_lectura) : '' ?></small></th>
                        <td role="cell"><span class="am-etiqueta-movil" aria-hidden="true">Equipo</span><?= $am_e(($am_fila['medidor_id'] ?? null) !== null ? $am_rol($am_fila['propietario'] ?? '') : 'Sin medidor') ?>
                            <?php if (!empty($am_fila['numero_serie'])): ?><small>Serie <?= $am_e($am_fila['numero_serie']) ?></small><?php endif; ?>
                        </td>
                        <td role="cell" class="am-numero"><span class="am-etiqueta-movil" aria-hidden="true"><?= $am_es_cisterna ? 'Altura (m)' : 'Acumulado (m³)' ?></span><?= $am_e($am_decimal($am_fila['lectura_actual'] ?? null)) ?></td>
                        <td role="cell"><span class="am-etiqueta-movil" aria-hidden="true">Estado</span><span class="am-estado am-estado-<?= $am_e($am_estado[1]) ?>"><?= $am_e($am_estado[0]) ?></span></td>
                        <td role="cell" class="am-celda-accion">
                            <a class="am-enlace" href="<?= $am_e($am_url('consulta', $am_id, $am_contexto + ['lectura_id' => $am_lectura_id])) ?>#am-evidencias"
                               aria-label="Detalle y evidencias de la lectura <?= $am_lectura_id ?>">Abrir lectura <span aria-hidden="true">→</span></a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
    <?php if ($am_lecturas_offset > 0 || $am_siguiente_lectura !== null): ?>
        <nav class="am-paginas" aria-label="Páginas de lecturas">
            <?php if ($am_lecturas_offset > 0): ?><a class="am-boton am-secundario" rel="prev" href="<?= $am_e($am_url('consulta', $am_id, array_replace($am_contexto, ['lecturas_offset' => max(0, $am_lecturas_offset - 25)]))) ?>#am-historial">Anterior</a><?php endif; ?>
            <?php if ($am_siguiente_lectura !== null): ?><a class="am-boton am-secundario" rel="next" href="<?= $am_e($am_url('consulta', $am_id, array_replace($am_contexto, ['lecturas_offset' => (int)$am_siguiente_lectura]))) ?>#am-historial">Más lecturas</a><?php endif; ?>
        </nav>
    <?php endif; ?>
</div>
<?php if ($am_seleccion_lectura > 0): ?><?php require __DIR__ . '/_evidencias.php'; ?><?php endif; ?>
