<?php
$pf_titulo = 'Tus prefacturas';
$pf_subtitulo = 'Identifica qué falta revisar y abre cada documento con una sola acción.';
require __DIR__.'/_inicio.php';
$pf_filtros = is_array($pf_config['filtros'] ?? null) ? $pf_config['filtros'] : [];
$pf_resultado = is_array($pf_config['resultado'] ?? null) ? $pf_config['resultado'] : [];
$pf_filas = is_array($pf_resultado['registros'] ?? null) ? $pf_resultado['registros'] : [];
$pf_pagina = max(1, (int)($pf_resultado['pagina'] ?? 1));
$pf_paginas = max(1, (int)($pf_resultado['paginas'] ?? 1));
parse_str((string)parse_url($pf_url('lista'), PHP_URL_QUERY), $pf_query);
?>
<form method="get" action="index.php" class="pf-card pf-filters" aria-label="Buscar prefacturas">
    <?php foreach (['seccion','accion','session_id','adm_menu_id'] as $pf_key): ?><?php if (isset($pf_query[$pf_key])): ?><input type="hidden" name="<?= $pf_escape($pf_key) ?>" value="<?= $pf_escape($pf_query[$pf_key]) ?>"><?php endif; ?><?php endforeach; ?>
    <div class="pf-field pf-search"><label for="pf-buscar">Buscar documento o cliente</label><input id="pf-buscar" type="search" name="q" value="<?= $pf_escape($pf_filtros['q'] ?? '') ?>" maxlength="150" placeholder="Folio de prefactura, RFC o razón social"></div>
    <div class="pf-field"><label for="pf-estado">Estado</label><select id="pf-estado" name="estado"><option value="">Todos los estados</option><?php foreach ($pf_estados as $pf_value=>$pf_label): ?><option value="<?= $pf_value ?>" <?= ($pf_filtros['estado'] ?? '') === $pf_value ? 'selected' : '' ?>><?= $pf_label ?></option><?php endforeach; ?></select></div>
    <div class="pf-field"><label for="pf-desde">Desde</label><input id="pf-desde" type="date" name="desde" value="<?= $pf_escape($pf_filtros['desde'] ?? '') ?>"></div>
    <div class="pf-field"><label for="pf-hasta">Hasta</label><input id="pf-hasta" type="date" name="hasta" value="<?= $pf_escape($pf_filtros['hasta'] ?? '') ?>"></div>
    <div class="pf-actions pf-filter-actions"><button class="pf-button pf-primary" type="submit">Buscar</button><a class="pf-button pf-secondary" href="<?= $pf_escape($pf_url('lista')) ?>">Limpiar</a></div>
</form>
<section class="pf-card" aria-labelledby="pf-resultados-titulo">
    <div class="pf-section-heading"><div><h2 id="pf-resultados-titulo">Documentos preparados</h2><p>Las prefacturas vinculadas se conservan para consulta.</p></div><span class="pf-count"><?= (int)($pf_resultado['total'] ?? 0) ?> resultados</span></div>
    <?php if (!$pf_filas): ?><div class="pf-empty"><span aria-hidden="true">▤</span><h3>No hay prefacturas para mostrar</h3><p>Prueba otros filtros o crea una prefactura para comenzar.</p></div><?php else: ?>
    <div class="pf-table-wrap" tabindex="0" role="region" aria-label="Resultados de prefacturas"><table class="pf-table"><caption>Prefacturas y acciones disponibles</caption><thead><tr><th scope="col">Prefactura</th><th scope="col">Cliente</th><th scope="col">Fecha</th><th scope="col" class="pf-number">Total</th><th scope="col">Estado</th><th scope="col">Acciones</th></tr></thead><tbody>
    <?php foreach ($pf_filas as $pf_fila): $pf_fila_id=(int)($pf_fila['id'] ?? 0); $pf_fila_estado=$pf_texto($pf_fila['estado'] ?? ''); ?>
        <tr><td><strong><?= $pf_escape($pf_fila['codigo'] ?? '') ?></strong><small><?= $pf_escape($pf_fila['emisor_nombre'] ?? $pf_fila['emisor'] ?? '') ?></small></td>
            <td><?= $pf_escape($pf_fila['receptor_nombre'] ?? $pf_fila['cliente'] ?? $pf_fila['receptor'] ?? '') ?><small><?= $pf_escape($pf_fila['receptor_rfc'] ?? $pf_fila['rfc'] ?? '') ?></small></td>
            <td><?= $pf_escape($pf_fila['fecha'] ?? $pf_fila['fecha_alta'] ?? '') ?></td><td class="pf-number"><strong><?= $pf_escape($pf_importe($pf_fila['total'] ?? $pf_fila['totales']['total'] ?? null)) ?></strong></td>
            <td><span class="pf-state pf-state-<?= $pf_escape($pf_fila_estado) ?>"><?= $pf_escape($pf_estado_visible($pf_fila_estado, $pf_fila['validacion_estado'] ?? null)) ?></span></td>
            <td><div class="pf-actions pf-row-actions"><?php if ($pf_permite('consulta')): ?><a class="pf-button pf-primary" href="<?= $pf_escape($pf_url('consulta', $pf_fila_id)) ?>" aria-label="Revisar <?= $pf_escape($pf_fila['codigo'] ?? '') ?>">Revisar</a><?php endif; ?>
                <?php if ($pf_fila_estado === 'borrador' && $pf_permite('modifica')): ?><a class="pf-button pf-secondary" href="<?= $pf_escape($pf_url('modifica', $pf_fila_id)) ?>">Editar</a><?php endif; ?>
                <?php if ($pf_permite('genera_pdf')): ?><a class="pf-button pf-secondary" href="<?= $pf_escape($pf_url('genera_pdf', $pf_fila_id)) ?>" target="_blank" rel="noopener" aria-label="Abrir PDF de <?= $pf_escape($pf_fila['codigo'] ?? '') ?>">PDF <span class="pf-sr-only">(abre otra pestaña)</span></a><?php endif; ?></div></td></tr>
    <?php endforeach; ?></tbody></table></div><?php endif; ?>
    <nav class="pf-pagination" aria-label="Páginas de prefacturas"><?php if ($pf_pagina > 1): ?><a class="pf-button pf-secondary" href="<?= $pf_escape($pf_url('lista', null, $pf_filtros+['pagina'=>$pf_pagina-1])) ?>" rel="prev">← Anterior</a><?php endif; ?><span>Página <?= $pf_pagina ?> de <?= $pf_paginas ?></span><?php if ($pf_pagina < $pf_paginas): ?><a class="pf-button pf-secondary" href="<?= $pf_escape($pf_url('lista', null, $pf_filtros+['pagina'=>$pf_pagina+1])) ?>" rel="next">Siguiente →</a><?php endif; ?></nav>
</section>
</section>

<script src="js/fc_prefactura/prefactura.js?v=3" defer></script>
