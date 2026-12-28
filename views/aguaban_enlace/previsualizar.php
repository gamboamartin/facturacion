<?php
$ae_titulo = 'Revisar antes de crear la prefactura';
require __DIR__.'/_inicio.php';
$vista = $ae['vista'] ?? [];
$cierre = $vista['cierre'] ?? [];
$regla = $vista['regla'] ?? [];
$captura = $vista['captura'] ?? [];
$partida = $captura['partidas'][0] ?? [];
$totales = $captura['totales'] ?? [];
$snapshot = $captura['snapshot'] ?? [];
$archivos = $cierre['snapshot']['evidencias'] ?? [];
?>
    <?php if ($vista !== []): ?>
        <div class="ae-panel">
            <h2><?= $ae_e($regla['servicio'] ?? 'Servicio') ?></h2>
            <dl class="ae-resumen">
                <div><dt>Periodo medido</dt><dd><?= $ae_fecha($cierre['desde']) ?> al <?= $ae_fecha($cierre['hasta']) ?></dd></div>
                <div><dt>Cierre de origen</dt><dd>#<?= (int)$cierre['id'] ?></dd></div>
                <div><dt>Receptor</dt><dd><?= $ae_e($snapshot['receptor']['nombre'] ?? '') ?></dd></div>
                <div><dt>Emisor</dt><dd><?= $ae_e($snapshot['emisor']['nombre'] ?? '') ?></dd></div>
                <div><dt>Tarifa de referencia</dt><dd><?= $ae_fecha($vista['fecha_tarifa']) ?> · <?= $regla['fecha_tarifa'] === 'fin_periodo' ? 'Fin del periodo' : 'Emisión' ?></dd></div>
                <div><dt>Fecha de emisión</dt><dd><?= $ae_fecha($ae['fecha']) ?></dd></div>
            </dl>
            <details>
                <summary>Evidencias del cierre (<?= count($archivos) ?>)</summary>
                <?php if ($archivos === []): ?>
                    <p>El cierre no contiene archivos. Revisa los requisitos de evidencia antes de enviar a validación.</p>
                <?php else: ?>
                    <ul>
                        <?php foreach ($archivos as $archivo): ?>
                            <li>Archivo #<?= (int)$archivo['id'] ?> · Lectura #<?= (int)$archivo['lectura_id'] ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </details>
        </div>
        <div class="ae-panel">
            <h2>Concepto e importe previsto</h2>
            <p><?= $ae_e($partida['descripcion'] ?? '') ?></p>
            <dl class="ae-resumen">
                <div><dt>Consumo conciliado</dt><dd><?= $ae_volumen($cierre['volumen_m3']) ?></dd></div>
                <div><dt>Precio por m³ · <?= $ae_iva($regla) ?></dt><dd><?= $ae_e($regla['precio_m3']) ?></dd></div>
                <div><dt>Importe sin IVA</dt><dd><?= $ae_e($vista['importe_servicio']) ?></dd></div>
                <div><dt>Cantidad</dt><dd><?= (int)$partida['cantidad'] ?> servicio (E48)</dd></div>
                <div><dt>Moneda</dt><dd><?= $ae_e($snapshot['moneda']['codigo'] ?? '') ?></dd></div>
            </dl>
            <dl class="ae-totales">
                <?php $traslados = !empty($regla['iva_incluido']) ? 'IVA' : 'Impuestos trasladados'; ?>
                <?php foreach (['subtotal' => 'Subtotal', 'descuento' => 'Descuento', 'traslados' => $traslados, 'retenciones' => 'Retenciones', 'total' => 'Total'] as $campo => $etiqueta): ?>
                    <div><dt><?= $ae_e($etiqueta) ?></dt><dd><?= $ae_e($totales[$campo] ?? '') ?></dd></div>
                <?php endforeach; ?>
            </dl>
            <?php if ($ae_puede('generar')): ?>
                <form method="post" action="<?= $ae_e($ae_url('generar', (int)$cierre['id'])) ?>">
                    <input type="hidden" name="csrf" value="<?= $ae_csrf ?>">
                    <input type="hidden" name="fecha" value="<?= $ae_e($ae['fecha']) ?>">
                    <input type="hidden" name="huella" value="<?= $ae_e($vista['huella']) ?>">
                    <p>Al confirmar se guarda el borrador. El envío a revisión se realiza por separado.</p>
                    <button class="ae-boton" type="submit">Confirmar y crear prefactura</button>
                </form>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</section>
