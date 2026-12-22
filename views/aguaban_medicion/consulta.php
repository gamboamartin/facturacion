<?php
require __DIR__ . '/_inicio.php';
$am_punto = $am['punto'] ?? [];
$am_id = (int)($am_punto['id'] ?? 0);
$am_tipo = $am_punto['tipo_punto'] ?? '';
$am_es_cisterna = $am_tipo === 'cisterna';
$am_medidores = $am_punto['medidores'] ?? [];
$am_encabezados = ['toma' => 'Toma', 'cisterna' => 'Cisterna', 'pozo' => 'Pozo'];
$am_desde = $am_texto($am['desde'] ?? '');
$am_hasta = $am_texto($am['hasta'] ?? '');
$am_modo = $am_texto($am['modo'] ?? 'diurno');
$am_filtros = ['desde' => $am_desde, 'hasta' => $am_hasta, 'modo' => $am_modo];
$am_lecturas_offset = max(0, (int)($am['lecturas_offset'] ?? 0));
$am_cierres_offset = max(0, (int)($am['cierres_offset'] ?? 0));
$am_contexto = $am_filtros + ['lecturas_offset' => $am_lecturas_offset, 'cierres_offset' => $am_cierres_offset];
$am_csrf = $am_e($am['csrf'] ?? '');
$am_hoy = DateTimeImmutable::createFromFormat('!Y-m-d', substr($am_texto($am['fecha_local'] ?? ''), 0, 10));
$am_rol = static fn(mixed $propietario): string => match ($propietario) {
    'aguaban' => 'Control Aguabán',
    'cliente' => 'Contraste con cliente',
    default => 'Sin rol asignado',
};
?>
    <nav aria-label="Ruta de navegación" class="am-migas"><a href="<?= $am_e($am_url('lista')) ?>"><span aria-hidden="true">←</span> Puntos de medición</a></nav>
    <?php if ($am_id <= 0): ?>
        <h1 id="am-titulo">No se encontró el punto</h1>
        <p>Regresa a la lista de puntos de medición para continuar.</p>
    <?php else: ?>
        <header class="am-hero am-hero-punto">
            <div>
                <p class="am-ruta"><?= $am_e($am_encabezados[$am_tipo] ?? 'Punto') ?> <span aria-hidden="true">/</span> <?= $am_e($am_punto['codigo'] ?? '') ?></p>
                <h1 id="am-titulo"><?= $am_e($am_punto['descripcion'] ?? '') ?></h1>
                <p class="am-hero-texto"><?= $am_es_cisterna ? 'Consulta y registra las alturas de la cisterna.' : 'Registra el acumulado de cada equipo en su propio turno.' ?></p>
            </div>
            <?php if ($am_permite('registrar_lectura') && ($am_medidores !== [] || $am_es_cisterna)): ?>
                <a class="am-boton am-accion-hero" href="#am-captura">Capturar lectura</a>
            <?php endif; ?>
        </header>

        <nav class="am-nav" aria-label="Flujo del punto">
            <a href="#am-lecturas">Lecturas y evidencias</a>
            <?php if (!$am_es_cisterna): ?>
                <a href="#am-consumo">Consumo</a>
                <a href="#am-cierres">Cierres y prefacturas</a>
            <?php endif; ?>
            <?php if (!empty($am['url_configuracion_punto'])): ?>
                <a href="<?= $am_e($am['url_configuracion_punto']) ?>">Configurar cliente y equipos</a>
            <?php endif; ?>
        </nav>

        <section id="am-lecturas" aria-labelledby="am-lecturas-titulo" class="am-seccion" tabindex="-1">
            <div class="am-seccion-titulo">
                <div><h2 id="am-lecturas-titulo">Lecturas y evidencias</h2><p>Captura y consulta cada turno del punto.</p></div>
            </div>
            <?php require __DIR__ . '/_captura.php'; ?>

            <?php $am_formulario_url = $am_url('consulta', $am_id); ?>
            <form id="am-filtros" class="am-panel am-filtros" method="get" action="index.php" aria-label="Filtrar lecturas y consumo">
                <?php require __DIR__ . '/_filtros_ocultos.php'; ?>
                <div class="am-campo"><label for="am-desde">Desde</label><input type="date" id="am-desde" name="desde" value="<?= $am_e($am_desde) ?>" required data-am-desde></div>
                <div class="am-campo"><label for="am-hasta">Hasta</label><input type="date" id="am-hasta" name="hasta" value="<?= $am_e($am_hasta) ?>" required data-am-hasta></div>
                <?php if (!$am_es_cisterna): ?>
                    <div class="am-campo"><label for="am-modo">Consumo a comparar</label>
                        <select id="am-modo" name="modo">
                            <?php foreach (['diurno' => 'Diurno · mañana a tarde', 'diario' => 'Entre cierres · de un día al siguiente', 'mensual' => 'Mensual · por periodo'] as $am_opcion => $am_etiqueta): ?>
                                <option value="<?= $am_e($am_opcion) ?>" <?= $am_opcion === $am_modo ? 'selected' : '' ?>><?= $am_e($am_etiqueta) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>
                <button type="submit" class="am-boton am-secundario">Consultar fechas</button>
                <?php if ($am_hoy !== false): ?>
                    <?php $am_periodos = [
                        'Hoy' => [$am_hoy, 'diurno'],
                        'Últimos 7 días' => [$am_hoy->modify('-6 days'), 'diario'],
                        'Mes a la fecha' => [$am_hoy->modify('first day of this month'), 'mensual'],
                    ]; ?>
                    <nav class="am-periodos am-campo-ancho" aria-label="Fechas rápidas">
                        <?php foreach ($am_periodos as $am_periodo => [$am_inicio, $am_periodo_modo]): ?>
                            <?php $am_rapido = ['desde' => $am_inicio->format('Y-m-d'), 'hasta' => $am_hoy->format('Y-m-d'), 'modo' => $am_periodo_modo]; ?>
                            <a class="am-enlace" href="<?= $am_e($am_url('consulta', $am_id, $am_rapido)) ?>#am-historial"><?= $am_e($am_periodo) ?></a>
                        <?php endforeach; ?>
                    </nav>
                <?php endif; ?>
            </form>

            <?php require __DIR__ . '/_lecturas.php'; ?>
        </section>
        <?php if (!$am_es_cisterna): ?>
            <?php require __DIR__ . '/_consumo.php'; ?>
            <?php require __DIR__ . '/_cierres.php'; ?>
        <?php else: ?>
            <p class="am-aviso am-aviso-neutro">Las alturas quedan en el historial de la cisterna. La conciliación en metros cúbicos requiere medidores de consumo.</p>
        <?php endif; ?>
    <?php endif; ?>
</section>
