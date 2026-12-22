<?php
$am_cierres = $am['cierres']['registros'] ?? [];
$am_siguiente_cierre = $am['cierres']['siguiente'] ?? null;
$am_cierre_seleccionado = $am['cierre'] ?? [];
if ($am_cierre_seleccionado === []) {
    foreach ($am_cierres as $am_candidate) {
        if (isset($am_candidate['envio']) || (int)($am['cierre_id'] ?? 0) === (int)$am_candidate['id']) {
            $am_cierre_seleccionado = $am_candidate;
            break;
        }
    }
}
$am_hay_total = ($am_concentrado['total_m3'] ?? null) !== null && $am_consumos !== [];
$am_se_puede_cerrar = $am_modo === 'mensual' && $am_hay_total && $am_pendientes === 0;
?>
<section id="am-cierres" class="am-seccion" aria-labelledby="am-cierres-titulo" tabindex="-1">
    <div class="am-seccion-titulo">
        <div><h2 id="am-cierres-titulo">Cierres y prefacturas</h2><p>Autoriza el volumen conciliado y vincúlalo a un borrador de prefactura.</p></div>
    </div>

    <?php if ($am_permite('cerrar_periodo')): ?>
        <div class="am-panel am-panel-acento">
            <h3>Cerrar periodo</h3>
            <?php if ($am_se_puede_cerrar): ?>
                <p>Se guardará un cierre de <strong><?= $am_e($am_decimal($am_concentrado['total_m3'])) ?> m³</strong> para el periodo del <?= $am_e($am_fecha($am_desde)) ?> al <?= $am_e($am_fecha($am_hasta)) ?>.</p>
                <form action="<?= $am_e($am_url('cerrar_periodo', $am_id, $am_contexto)) ?>" method="post" class="am-carga">
                    <input type="hidden" name="csrf" value="<?= $am_csrf ?>">
                    <input type="hidden" name="desde" value="<?= $am_e($am_desde) ?>">
                    <input type="hidden" name="hasta" value="<?= $am_e($am_hasta) ?>">
                    <div class="am-campo"><label for="am-observacion-cierre">Observaciones <small class="am-opcional">Opcional</small></label><textarea id="am-observacion-cierre" name="observaciones" rows="2" maxlength="500"></textarea></div>
                    <button type="submit" class="am-boton am-primario">Confirmar cierre</button>
                </form>
            <?php elseif ($am_modo !== 'mensual'): ?>
                <p>Consulta el concentrado mensual con las fechas que vas a cerrar.</p>
                <a class="am-boton am-secundario" href="<?= $am_e($am_url('consulta', $am_id, array_replace($am_filtros, ['modo' => 'mensual']))) ?>#am-consumo">Abrir concentrado mensual</a>
            <?php else: ?>
                <p class="am-aviso am-aviso-neutro">Completa las lecturas y aclara los intervalos pendientes antes de confirmar el cierre.</p>
                <a href="#am-consumo" class="am-enlace">Revisar el concentrado</a>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="am-panel">
        <h3>Cierres guardados</h3>
        <?php if ($am_cierres === []): ?>
            <div class="am-vacio"><strong>Aún no hay cierres para este punto.</strong></div>
        <?php else: ?>
            <div class="am-tabla" role="region" aria-label="Cierres guardados" tabindex="0">
                <table role="table">
                    <thead role="rowgroup"><tr role="row"><th scope="col" role="columnheader">Periodo</th><th scope="col" role="columnheader" class="am-numero">Volumen (m³)</th><th scope="col" role="columnheader">Prefactura</th><th scope="col" role="columnheader">Acción</th></tr></thead>
                    <tbody role="rowgroup">
                    <?php foreach ($am_cierres as $am_cierre): ?>
                        <?php $am_cierre_id = (int)$am_cierre['id']; ?>
                        <tr role="row"<?= $am_cierre_id === (int)($am_cierre_seleccionado['id'] ?? 0) ? ' class="am-fila-activa"' : '' ?>>
                            <th scope="row" role="rowheader"><?= $am_e($am_fecha($am_cierre['desde'] ?? '')) ?> al <?= $am_e($am_fecha($am_cierre['hasta'] ?? '')) ?></th>
                            <td role="cell" class="am-numero"><span class="am-etiqueta-movil" aria-hidden="true">Volumen (m³)</span><?= $am_e($am_decimal($am_cierre['volumen_m3'] ?? null)) ?></td>
                            <td role="cell"><span class="am-etiqueta-movil" aria-hidden="true">Prefactura</span><?= !empty($am_cierre['prefactura_id']) ? $am_e($am_cierre['prefactura_codigo'] ?? ('#' . (int)$am_cierre['prefactura_id'])) : 'Por vincular' ?></td>
                            <td role="cell" class="am-celda-accion"><a class="am-enlace" href="<?= $am_e($am_url('consulta', $am_id, $am_contexto + ['cierre_id' => $am_cierre_id])) ?>#am-prefactura" aria-label="Consultar cierre <?= $am_cierre_id ?>">Abrir cierre <span aria-hidden="true">→</span></a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
        <?php if ($am_cierres_offset > 0 || $am_siguiente_cierre !== null): ?>
            <nav class="am-paginas" aria-label="Páginas de cierres">
                <?php if ($am_cierres_offset > 0): ?><a class="am-boton am-secundario" rel="prev" href="<?= $am_e($am_url('consulta', $am_id, array_replace($am_contexto, ['cierres_offset' => max(0, $am_cierres_offset - 25)]))) ?>#am-cierres">Anterior</a><?php endif; ?>
                <?php if ($am_siguiente_cierre !== null): ?><a class="am-boton am-secundario" rel="next" href="<?= $am_e($am_url('consulta', $am_id, array_replace($am_contexto, ['cierres_offset' => (int)$am_siguiente_cierre]))) ?>#am-cierres">Más cierres</a><?php endif; ?>
            </nav>
        <?php endif; ?>
    </div>

    <?php if ($am_cierre_seleccionado !== []): ?>
        <?php require __DIR__ . '/_prefactura.php'; ?>
    <?php endif; ?>
</section>
