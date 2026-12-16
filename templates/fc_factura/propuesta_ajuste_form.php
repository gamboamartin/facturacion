<?php
$fcr_campos_ajuste = [
    'cantidad' => 'Cantidad',
    'valor_unitario' => 'Precio unitario',
    'descuento' => 'Descuento'
];
?>
<details id="fcr-proponer-ajuste" class="fcr-request fcr-proposal" data-fcr-request>
    <summary>Capturar una propuesta de ajuste</summary>
    <form method="post" action="<?= $fcr_escape($fcr_enlaces['solicitar']) ?>" <?= $ev_etapas ? 'enctype="multipart/form-data"' : '' ?> data-fcr-submit data-fcr-proposal>
        <input type="hidden" name="csrf" value="<?= $fcr_escape($fcr['csrf'] ?? '') ?>">
        <input type="hidden" name="op" value="proponer_ajuste">
        <input type="hidden" name="factura_id" value="<?= (int)($fcr['factura_id'] ?? 0) ?>">
        <input type="hidden" name="revision_prefactura" value="<?= (int)($fcr['revision_prefactura'] ?? 0) ?>">
        <input type="hidden" name="huella_cobro" value="<?= $fcr_escape($fcr['huella_cobro'] ?? '') ?>">
        <p>Usa hasta cuatro decimales para cantidad y precio unitario, y hasta dos para descuento. Los revisores verán el desglose con impuestos en la solicitud.</p>
        <?php foreach ($fcr_partidas_propuesta as $fcr_partida): $fcr_partida_id=(int)$fcr_partida['id']; ?>
        <fieldset class="fcr-proposal-line" data-fcr-proposal-line>
            <legend><?= $fcr_escape($fcr_partida['descripcion']) ?> · Partida <?= $fcr_partida_id ?></legend>
            <label class="fcr-proposal-select" hidden><input type="checkbox" data-fcr-proposal-select> Ajustar esta partida</label>
            <div class="fcr-proposal-inputs">
                <?php foreach ($fcr_campos_ajuste as $fcr_campo=>$fcr_label): ?>
                <label><?= $fcr_label ?> <span class="sr-only">propuesto para la partida <?= $fcr_partida_id ?></span>
                    <input type="text" inputmode="decimal" pattern="[0-9]+([.][0-9]+)?" required
                        name="partidas[<?= $fcr_partida_id ?>][<?= $fcr_campo ?>]"
                        value="<?= $fcr_escape($fcr_partida[$fcr_campo]) ?>"
                        data-fcr-proposal-value="<?= $fcr_campo ?>">
                    <small>Valor actual <?= $fcr_escape($fcr_partida[$fcr_campo]) ?></small>
                </label>
                <?php endforeach; ?>
                <p>Importe actual con impuestos <strong><?= $fcr_escape($fcr_partida['total']) ?></strong></p>
                <p data-fcr-proposal-estimate hidden>Diferencia estimada antes de impuestos <output></output></p>
            </div>
        </fieldset>
        <?php endforeach; ?>
        <label>Motivo del ajuste
            <textarea name="motivo" minlength="20" maxlength="500" required rows="3" placeholder="Explica el motivo y el respaldo del cambio…"></textarea>
        </label>
        <?php if ($fcr_previsualizar_adjuntos): ?>
        <p>Consulta los requisitos cuando cambies las partidas. La evidencia depende del importe propuesto.</p>
        <button type="button" class="fcr-button" data-fcr-preview-files hidden>Consultar adjuntos requeridos</button>
        <p role="status" data-fcr-preview-status></p>
        <?php endif; ?>
        <div data-fcr-preview-fields><?php require __DIR__.'/../documentos/evidencia_envio.php'; ?></div>
        <p>Los importes de la factura se actualizarán cuando se complete la aprobación de esta propuesta.</p>
        <button type="submit" class="fcr-button fcr-primary">Enviar propuesta a revisión</button>
        <p role="status" data-fcr-submit-status></p>
    </form>
</details>
