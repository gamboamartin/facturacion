<?php
$fcp_reenvio_de = (int)($fcp_propuesta['reenvio_de'] ?? 0);
if ($fcp_reenvio_de > 0): ?>
<p>La solicitud <?= $fcp_reenvio_de ?> fue devuelta. Esta revisión conserva las partidas y los importes aprobados.</p>
<?php if (!empty($fcp_propuesta['motivo'])): ?>
<p><strong>Motivo del reenvío</strong> <?= $fcp_escape($fcp_propuesta['motivo']) ?></p>
<?php endif; ?>
<?php
    return;
endif;

$fcp_columnas = ['anterior'=>'Anterior','propuesto'=>'Propuesto','diferencia'=>'Diferencia'];
$fcp_campos = ['cantidad'=>'Cantidad','valor_unitario'=>'Precio unitario','descuento'=>'Descuento','total'=>'Total con impuestos'];
$fcp_totales = ['sub_total'=>'Subtotal','descuento'=>'Descuento','traslados'=>'Impuestos trasladados','retenciones'=>'Impuestos retenidos','total'=>'Total con impuestos'];
$fcp_decimal = static function (string $valor, bool $monetario): string {
    if (!str_contains($valor, '.')) {
        return $valor;
    }
    [$entera, $fraccion] = explode('.', $valor, 2);
    $fraccion = str_pad(rtrim($fraccion, '0'), $monetario ? 2 : 0, '0');
    return $entera.($fraccion === '' ? '' : '.'.$fraccion);
};
?>
<?php if (!empty($fcp_propuesta['motivo'])): ?>
<p><strong>Motivo del ajuste</strong> <?= $fcp_escape($fcp_propuesta['motivo']) ?></p>
<?php endif; ?>
<div class="pv-table fcr-proposal-table" tabindex="0" role="region" aria-label="Comparación por partida">
    <table>
        <caption>Cambios propuestos por partida</caption>
        <thead><tr>
            <th scope="col">Partida</th>
            <th scope="col">Dato</th>
            <?php foreach ($fcp_columnas as $fcp_label): ?><th scope="col"><?= $fcp_label ?></th><?php endforeach; ?>
        </tr></thead>
        <?php foreach ($fcp_propuesta['partidas'] as $fcp_partida): ?>
        <tbody>
            <?php $fcp_mostrar_partida=true; foreach ($fcp_campos as $fcp_campo=>$fcp_label): ?>
            <tr>
                <?php if ($fcp_mostrar_partida): ?>
                <th scope="rowgroup" rowspan="<?= count($fcp_campos) ?>">
                    <?= $fcp_escape($fcp_partida['descripcion']) ?> <small>Partida <?= (int)$fcp_partida['id'] ?></small>
                </th>
                <?php $fcp_mostrar_partida=false; endif; ?>
                <th scope="row"><?= $fcp_label ?></th>
                <?php foreach ($fcp_columnas as $fcp_columna=>$fcp_etiqueta): ?>
                <td><?= $fcp_escape($fcp_decimal((string)($fcp_partida[$fcp_columna][$fcp_campo] ?? '—'), $fcp_campo !== 'cantidad')) ?></td>
                <?php endforeach; ?>
            </tr>
            <?php endforeach; ?>
        </tbody>
        <?php endforeach; ?>
    </table>
</div>
<div class="pv-table fcr-proposal-table" tabindex="0" role="region" aria-label="Comparación de totales">
    <table>
        <caption>Importes de la factura</caption>
        <thead><tr>
            <th scope="col">Dato</th>
            <?php foreach ($fcp_columnas as $fcp_label): ?><th scope="col"><?= $fcp_label ?></th><?php endforeach; ?>
        </tr></thead>
        <tbody>
        <?php foreach ($fcp_totales as $fcp_campo=>$fcp_label): ?>
            <tr>
                <th scope="row"><?= $fcp_label ?></th>
                <?php foreach ($fcp_columnas as $fcp_columna=>$fcp_etiqueta): ?>
                <td><?= $fcp_escape($fcp_decimal((string)($fcp_propuesta['totales'][$fcp_columna][$fcp_campo] ?? '—'), true)) ?></td>
                <?php endforeach; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
