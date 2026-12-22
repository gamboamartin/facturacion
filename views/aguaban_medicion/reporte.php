<?php
require __DIR__ . '/_inicio.php';
$am_reporte = $am['reporte'] ?? [];
$am_periodo = array_intersect_key($am, array_flip(['desde', 'hasta', 'modo', 'q']));
$am_formulario_url = $am_url('reporte');
$am_modos = ['diurno' => 'Mañana a tarde', 'diario' => 'Entre cierres diarios', 'mensual' => 'Periodo mensual'];
$am_offset = (int)($am['offset'] ?? 0);
?>
    <header class="am-hero">
        <div>
            <p class="am-ruta">Aguabán / Medición</p>
            <h1 id="am-titulo">Concentrado de puntos</h1>
            <p class="am-hero-texto">Consulta los volúmenes del medidor de Aguabán y abre los puntos que requieren aclaración.</p>
        </div>
        <a class="am-boton am-secundario" href="<?= $am_e($am_url('lista')) ?>">Volver a puntos</a>
    </header>
    <section class="am-panel" aria-labelledby="am-concentrado">
        <h2 id="am-concentrado">Volumen por punto</h2>
        <form method="get" action="index.php" class="am-busqueda" aria-label="Filtrar concentrado">
            <?php require __DIR__ . '/_filtros_ocultos.php'; ?>
            <div class="am-campo"><label for="am-r-desde">Desde</label>
                <input id="am-r-desde" name="desde" type="date" required value="<?= $am_e($am['desde'] ?? '') ?>">
            </div>
            <div class="am-campo"><label for="am-r-hasta">Hasta</label>
                <input id="am-r-hasta" name="hasta" type="date" required value="<?= $am_e($am['hasta'] ?? '') ?>">
            </div>
            <div class="am-campo"><label for="am-r-modo">Corte</label>
                <select id="am-r-modo" name="modo"><?php foreach ($am_modos as $am_clave => $am_nombre): ?>
                    <option value="<?= $am_e($am_clave) ?>" <?= ($am['modo'] ?? '') === $am_clave ? 'selected' : '' ?>><?= $am_e($am_nombre) ?></option>
                <?php endforeach; ?></select>
            </div>
            <div class="am-campo"><label for="am-r-punto">Punto o serie</label>
                <input id="am-r-punto" name="q" type="search" maxlength="100" value="<?= $am_e($am['q'] ?? '') ?>">
            </div>
            <button type="submit" class="am-boton am-primario">Consultar</button>
        </form>
        <?php if (!empty($am_reporte['registros'])): ?>
            <p class="am-aviso">Volumen de esta página: <strong><?= $am_e($am_decimal($am_reporte['total_pagina_m3'] ?? null)) ?> m³</strong>.
                Intervalos pendientes: <strong><?= (int)($am_reporte['pendientes_pagina'] ?? 0) ?></strong>.</p>
            <ul class="am-puntos">
                <?php foreach ($am_reporte['registros'] as $am_fila): ?>
                    <li><a class="am-punto" href="<?= $am_e($am_url('consulta', (int)$am_fila['punto_id'], array_diff_key($am_periodo, ['q' => true]))) ?>#am-consumo">
                        <span class="am-punto-identidad"><strong><?= $am_e($am_fila['descripcion']) ?></strong><span><?= $am_e($am_fila['codigo']) ?></span></span>
                        <span class="am-punto-accion">
                            <?php if (!empty($am_fila['no_aplica'])): ?>Registro de altura
                            <?php else: ?><?= $am_e($am_decimal($am_fila['total_m3'])) ?> m³
                                <?= !empty($am_fila['total_parcial']) ? ' · Volumen parcial' : '' ?>
                            <?php endif; ?>
                        </span>
                    </a></li>
                <?php endforeach; ?>
            </ul>
        <?php elseif ($am_error === []): ?>
            <div class="am-vacio"><strong>No hay puntos disponibles para este concentrado.</strong></div>
        <?php endif; ?>
        <?php if ($am_offset > 0 || isset($am_reporte['siguiente'])): ?>
            <nav class="am-paginas" aria-label="Páginas del concentrado">
                <?php if ($am_offset > 0): ?><a class="am-boton am-secundario" rel="prev" href="<?= $am_e($am_url('reporte', null, $am_periodo + ['offset' => max(0, $am_offset - 25)])) ?>">Anterior</a><?php endif; ?>
                <?php if (isset($am_reporte['siguiente'])): ?><a class="am-boton am-secundario" rel="next" href="<?= $am_e($am_url('reporte', null, $am_periodo + ['offset' => $am_reporte['siguiente']])) ?>">Siguiente</a><?php endif; ?>
            </nav>
        <?php endif; ?>
    </section>
</section>
