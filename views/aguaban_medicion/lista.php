<?php
require __DIR__ . '/_inicio.php';
$am_puntos = $am['puntos']['registros'] ?? [];
$am_busqueda = $am_texto($am['q'] ?? '');
$am_offset = max(0, (int)($am['offset'] ?? 0));
$am_siguiente = $am['puntos']['siguiente'] ?? null;
$am_limite = max(1, (int)($am['limite'] ?? 25));
$am_formulario_url = $am_url('lista');
$am_tipos = ['toma' => 'Toma', 'pozo' => 'Pozo', 'cisterna' => 'Cisterna'];
?>
    <header class="am-hero">
        <div>
            <p class="am-ruta">Aguabán / Medición</p>
            <h1 id="am-titulo">Operación de medición</h1>
            <p class="am-hero-texto">Abre un punto para capturar lecturas, consultar evidencias y preparar su cierre.</p>
        </div>
        <?php if ($am_permite('reporte')): ?>
            <a class="am-boton am-secundario" href="<?= $am_e($am_url('reporte')) ?>">Concentrado de puntos</a>
        <?php endif; ?>
    </header>

    <section class="am-panel" aria-labelledby="am-puntos-titulo">
        <div class="am-panel-cabecera">
            <div><h2 id="am-puntos-titulo">Puntos de medición</h2></div>
            <form method="get" action="index.php" class="am-busqueda" role="search" aria-label="Buscar puntos de medición">
                <?php require __DIR__ . '/_filtros_ocultos.php'; ?>
                <div class="am-campo"><label for="am-buscar">Código, nombre o serie</label>
                    <input type="search" id="am-buscar" name="q" value="<?= $am_e($am_busqueda) ?>" maxlength="100" placeholder="Ej. TOMA-001">
                </div>
                <button type="submit" class="am-boton am-primario">Buscar</button>
                <?php if ($am_busqueda !== ''): ?><a class="am-boton am-secundario" href="<?= $am_e($am_url('lista')) ?>">Limpiar</a><?php endif; ?>
            </form>
        </div>
        <?php if ($am_puntos === []): ?>
            <div class="am-vacio">
                <strong><?= $am_busqueda !== '' ? 'No hay puntos que coincidan con la búsqueda.' : 'Aún no hay puntos disponibles.' ?></strong>
                <p><?= $am_busqueda !== '' ? 'Comprueba el código, el nombre o la serie del medidor.' : 'Cuando haya puntos habilitados para tu usuario, podrás abrirlos aquí.' ?></p>
            </div>
        <?php else: ?>
            <ul class="am-puntos">
                <?php foreach ($am_puntos as $am_punto_lista): ?>
                    <li>
                        <a href="<?= $am_e($am_url('consulta', (int)$am_punto_lista['id'])) ?>" class="am-punto">
                            <span class="am-punto-marca" aria-hidden="true"></span>
                            <span class="am-punto-identidad"><strong><?= $am_e($am_punto_lista['descripcion'] ?? '') ?></strong><span><?= $am_e($am_punto_lista['codigo'] ?? '') ?> <span aria-hidden="true">·</span> <?= $am_e($am_tipos[$am_punto_lista['tipo_punto'] ?? ''] ?? 'Punto') ?></span></span>
                            <span class="am-punto-accion">Abrir punto <span aria-hidden="true">→</span></span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <?php if ($am_offset > 0 || $am_siguiente !== null): ?>
            <nav class="am-paginas" aria-label="Páginas de puntos">
                <?php if ($am_offset > 0): ?><a class="am-boton am-secundario" rel="prev" href="<?= $am_e($am_url('lista', null, ['q' => $am_busqueda, 'offset' => max(0, $am_offset - $am_limite)])) ?>">Anterior</a><?php endif; ?>
                <?php if ($am_siguiente !== null): ?><a class="am-boton am-secundario" rel="next" href="<?= $am_e($am_url('lista', null, ['q' => $am_busqueda, 'offset' => (int)$am_siguiente])) ?>">Más puntos</a><?php endif; ?>
            </nav>
        <?php endif; ?>
    </section>
</section>
