<?php
$am_entrada = $am['entrada'] ?? [];
$am_fecha_base = str_replace(' ', 'T', $am_texto($am['fecha_local'] ?? ''));
$am_fecha_operacion = $am_entrada['fecha_programada'] ?? substr($am_fecha_base, 0, 10);
$am_hora_operacion = str_replace(' ', 'T', $am_texto($am_entrada['fecha_lectura_campo'] ?? $am_fecha_base));
$am_turno = $am_entrada['turno'] ?? '';
$am_medidor_elegido = (int)($am_entrada['medidor_id'] ?? (count($am_medidores) === 1 ? $am_medidores[0]['id'] : 0));
?>
<div class="am-rejilla-captura">
    <aside class="am-panel am-equipos" aria-labelledby="am-equipos-titulo">
        <h3 id="am-equipos-titulo">Equipos del punto</h3>
        <?php if ($am_medidores === []): ?>
            <p class="am-tenue"><?= $am_es_cisterna ? 'La altura se puede capturar sin medidor vinculado.' : 'No hay medidores activos para capturar lecturas.' ?></p>
        <?php else: ?>
            <ul class="am-lista-equipos">
                <?php foreach ($am_medidores as $am_medidor): ?>
                    <li>
                        <span class="am-indicador-equipo<?= ($am_medidor['propietario'] ?? '') === 'aguaban' ? ' am-indicador-control' : '' ?>" aria-hidden="true"></span>
                        <span><strong><?= $am_e($am_rol($am_medidor['propietario'] ?? '')) ?></strong><small>Serie <?= $am_e($am_medidor['numero_serie'] ?? '—') ?></small></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </aside>
    <?php if ($am_permite('registrar_lectura') && ($am_medidores !== [] || $am_es_cisterna)): ?>
        <div id="am-captura" class="am-panel am-panel-acento" tabindex="-1" aria-labelledby="am-captura-titulo">
            <h3 id="am-captura-titulo">Capturar lectura</h3>
            <form method="post" action="<?= $am_e($am_url('registrar_lectura', $am_id, $am_contexto)) ?>" class="am-formulario" data-am-captura>
                <input type="hidden" name="csrf" value="<?= $am_csrf ?>">
                <input type="hidden" name="uuid" value="<?= $am_e($am_entrada['uuid'] ?? $am['uuid_captura'] ?? '') ?>">
                <div class="am-campo am-campo-ancho">
                    <label for="am-medidor">Equipo de la lectura</label>
                    <select id="am-medidor" name="medidor_id" <?= !$am_es_cisterna ? 'required' : '' ?>>
                        <option value=""><?= $am_es_cisterna ? 'Sin medidor vinculado' : 'Selecciona un equipo' ?></option>
                        <?php foreach ($am_medidores as $am_medidor): ?>
                            <option value="<?= (int)$am_medidor['id'] ?>" <?= $am_medidor_elegido === (int)$am_medidor['id'] ? 'selected' : '' ?>><?= $am_e($am_rol($am_medidor['propietario'] ?? '') . ' · ' . ($am_medidor['numero_serie'] ?? '')) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <fieldset class="am-turno am-campo-ancho">
                    <legend>Turno</legend>
                    <div class="am-opciones">
                        <label><input type="radio" name="turno" value="manana" required <?= $am_turno === 'manana' ? 'checked' : '' ?>> Mañana</label>
                        <label><input type="radio" name="turno" value="tarde" required <?= $am_turno === 'tarde' ? 'checked' : '' ?>> Tarde</label>
                    </div>
                </fieldset>
                <div class="am-campo"><label for="am-dia-operacion">Fecha de operación</label><input type="date" id="am-dia-operacion" name="fecha_programada" value="<?= $am_e($am_fecha_operacion) ?>" required data-am-dia></div>
                <div class="am-campo"><label for="am-hora-operacion">Fecha y hora de captura</label><input type="datetime-local" id="am-hora-operacion" name="fecha_lectura_campo" step="1" value="<?= $am_e($am_hora_operacion) ?>" required data-am-hora></div>
                <div class="am-campo">
                    <label for="am-valor"><?= $am_es_cisterna ? 'Altura registrada (m)' : 'Lectura acumulada (m³)' ?></label>
                    <input id="am-valor" name="lectura_actual" type="text" inputmode="decimal" value="<?= $am_e($am_entrada['lectura_actual'] ?? '') ?>" maxlength="13" pattern="[0-9]+([.,][0-9]{1,3})?" aria-describedby="am-valor-ayuda" placeholder="1234.500" required>
                    <small id="am-valor-ayuda">Hasta tres decimales, sin separador de miles.</small>
                </div>
                <div class="am-campo"><label for="am-nota">Observaciones <small class="am-opcional">Opcional</small></label><textarea id="am-nota" name="observaciones" maxlength="500" rows="2"><?= $am_e($am_entrada['observaciones'] ?? '') ?></textarea></div>
                <div class="am-acciones am-campo-ancho"><button class="am-boton am-primario" type="submit">Guardar lectura</button><small>Podrás adjuntar fotos o video a la lectura guardada.</small></div>
            </form>
        </div>
    <?php endif; ?>
</div>
