<?php
$ae_titulo = 'Seguimiento por periodo';
require __DIR__.'/_inicio.php';
$filtros = $ae['filtros'] ?? [];
$resultado = $ae['resultado'] ?? [];
$filas = $resultado['registros'] ?? [];
$estados = ['sin_cierre' => 'Sin cierre', 'por_vincular' => 'Por vincular',
    'con_prefactura' => 'Con prefactura', 'con_factura' => 'Con factura'];
$revisiones = ['en_revision' => 'En revisión', 'aprobada' => 'Aprobada',
    'devuelta' => 'Devuelta', 'invalidada' => 'Revisión desactualizada', 'exceptuada' => 'Exceptuada'];
$ae_destino = $ae_url('lista');
?>
    <form class="ae-panel ae-campos" method="get" action="index.php" role="search" aria-label="Filtrar servicios y periodos">
        <?php require __DIR__.'/_ruta.php'; ?>
        <label>Servicio, punto o receptor
            <input type="search" name="q" maxlength="120" value="<?= $ae_e($filtros['q'] ?? '') ?>" placeholder="Código o nombre">
        </label>
        <?php foreach (['desde' => 'Desde', 'hasta' => 'Hasta'] as $campo => $etiqueta): ?>
            <label><?= $etiqueta ?><input type="date" name="<?= $campo ?>" value="<?= $ae_e($filtros[$campo] ?? '') ?>"></label>
        <?php endforeach; ?>
        <label>Estado del vínculo
            <select name="estado">
                <option value="">Todos</option>
                <?php foreach ($estados as $clave => $etiqueta): ?>
                    <option value="<?= $clave ?>" <?= ($filtros['estado'] ?? '') === $clave ? 'selected' : '' ?>><?= $etiqueta ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <div class="ae-acciones">
            <button type="submit" class="ae-boton">Consultar</button>
            <a href="<?= $ae_e($ae_url('lista')) ?>" class="ae-boton ae-secundario">Limpiar</a>
        </div>
    </form>
    <?php if ($filas === [] && empty($ae['error'])): ?>
        <div class="ae-panel">
            <h2><?= $filtros === [] ? 'Sin puntos disponibles' : 'Sin coincidencias' ?></h2>
            <p><?= $filtros === [] ? 'Verifica los puntos de medición y tu acceso a las rutas.' : 'Revisa el periodo, el estado o el término de búsqueda.' ?></p>
        </div>
    <?php endif; ?>
    <?php foreach ($filas as $fila): ?>
        <?php require __DIR__.'/_periodo.php'; ?>
    <?php endforeach; ?>
    <?php if (($filtros['offset'] ?? 0) > 0 || isset($resultado['siguiente'])): ?>
        <nav class="ae-acciones" aria-label="Páginas de seguimiento">
            <?php if (($filtros['offset'] ?? 0) > 0): ?>
                <?php $anterior = max(0, (int)$filtros['offset'] - (int)($filtros['limite'] ?? 25)); ?>
                <a class="ae-boton ae-secundario" href="<?= $ae_e($ae_url('lista', null, ['offset' => $anterior] + $filtros)) ?>">Anterior</a>
            <?php endif; ?>
            <?php if (isset($resultado['siguiente'])): ?>
                <a class="ae-boton ae-secundario" href="<?= $ae_e($ae_url('lista', null, ['offset' => (int)$resultado['siguiente']] + $filtros)) ?>">Siguiente</a>
            <?php endif; ?>
        </nav>
    <?php endif; ?>
</section>
