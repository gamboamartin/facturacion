<?php if (!empty($pf_config['pedido_importado'])): ?>
    <div class="pf-notice pf-success" role="status" data-pf-pedido-listo>
        <strong>Pedido cargado.</strong> Revisa las cantidades, los precios y el subtotal.
        Completa los datos del emisor y del cliente antes de guardar la prefactura.
    </div>
<?php else: ?>
    <section class="pf-card" aria-labelledby="pf-pedido-titulo">
        <div class="pf-section-heading">
            <div>
                <h2 id="pf-pedido-titulo">Importar pedido de Excel</h2>
                <p>Usa los códigos de productos activos y conserva los encabezados de la plantilla.</p>
            </div>
            <a class="pf-button pf-secondary" href="<?= $pf_escape($pf_url('plantilla_pedido')) ?>" data-pf-plantilla>
                Descargar plantilla
            </a>
        </div>
        <form class="pf-repeat-row" method="post" enctype="multipart/form-data"
              action="<?= $pf_escape($pf_url('importar_pedido')) ?>"
              data-pf-confirm="El pedido sustituirá los datos que hayas capturado en esta pantalla. ¿Quieres continuar?">
            <input type="hidden" name="csrf" value="<?= $pf_csrf ?>">
            <div class="pf-field">
                <label for="pf-pedido">Archivo del pedido</label>
                <input id="pf-pedido" name="pedido" type="file" required
                       accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                       aria-describedby="pf-pedido-ayuda" data-pf-pedido>
            </div>
            <button class="pf-button pf-primary" type="submit" data-pf-importar>Importar pedido</button>
        </form>
        <small id="pf-pedido-ayuda">Solo archivos .xlsx de hasta 2 MB y 100 conceptos. Al importar se reemplaza la captura actual.</small>
    </section>
<?php endif; ?>
