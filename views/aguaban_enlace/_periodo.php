<?php
$estado = $fila['estado'];
$puedeElegirFecha = empty($fila['razon']) || !empty($fila['hay_regla_emision']);
$accionable = $estado === 'por_vincular' && $puedeElegirFecha && !empty($fila['cierre_id']);
$revision = $fila['revision_estado'] ?? '';
$anulada = ($fila['prefactura_estado'] ?? '') === 'anulada';
?>
<article class="ae-panel ae-periodo">
    <div class="ae-fila">
        <div>
            <h2><?= $ae_e($fila['servicio'] ?: $fila['descripcion']) ?></h2>
            <p><?= $ae_e($fila['codigo']) ?><?= $fila['servicio'] ? ' · '.$ae_e($fila['descripcion']) : '' ?></p>
        </div>
        <span class="ae-estado <?= $estado === 'con_factura' ? 'ae-activo' : '' ?>"><?= $ae_e($estados[$estado] ?? 'Por revisar') ?></span>
    </div>
    <dl class="ae-resumen">
        <div><dt>Receptor</dt><dd><?= $ae_e($fila['receptor'] ?: 'Sin asignar') ?></dd></div>
        <div><dt>Periodo</dt><dd><?= $fila['desde'] ? $ae_fecha($fila['desde']).' al '.$ae_fecha($fila['hasta']) : '—' ?></dd></div>
        <div><dt>Volumen conciliado</dt><dd><?= $ae_volumen($fila['volumen_m3']) ?></dd></div>
        <?php if (isset($fila['precio_m3'])): ?>
            <div><dt>Precio por m³ · <?= $ae_iva($fila) ?></dt><dd><?= $ae_e($fila['precio_m3']) ?></dd></div>
        <?php endif; ?>
        <?php if (isset($fila['importe_servicio'])): ?>
            <div><dt>Importe sin IVA</dt><dd><?= $ae_e($fila['importe_servicio']) ?></dd></div>
            <div><dt>Fecha de la tarifa</dt><dd><?= $ae_fecha($fila['fecha_tarifa']) ?></dd></div>
        <?php endif; ?>
        <?php foreach (['prefactura' => 'Prefactura', 'factura' => 'Factura'] as $tipo => $etiqueta): ?>
            <?php
            $id = (int)($fila[$tipo.'_id'] ?? 0);
            $folio = $fila[$tipo === 'prefactura' ? 'prefactura_codigo' : 'factura_folio'] ?? '#'.$id;
            $url = $ae['documentos']['fc_'.$tipo] ?? '';
            ?>
            <?php if ($id > 0): ?>
                <div><dt><?= $etiqueta ?></dt><dd>
                    <?php if ($url !== ''): ?>
                        <a href="<?= $ae_e($url.'&registro_id='.$id) ?>"><?= $ae_e($folio) ?></a>
                    <?php else: ?>
                        <?= $ae_e($folio) ?>
                    <?php endif; ?>
                </dd></div>
            <?php endif; ?>
        <?php endforeach; ?>
        <?php if (!empty($fila['prefactura_id'])): ?>
            <div><dt>Revisión</dt><dd><?= $anulada ? 'Prefactura anulada' : $ae_e($revisiones[$revision] ?? 'Sin solicitud') ?></dd></div>
        <?php endif; ?>
    </dl>
    <?php if (!empty($fila['razon'])): ?>
        <p class="ae-aviso ae-pendiente"><?= $ae_e($fila['razon']) ?></p>
    <?php endif; ?>
    <?php if ($accionable && $ae_puede('previsualizar')): ?>
        <form class="ae-acciones" method="get" action="index.php">
            <?php $ae_destino = $ae_url('previsualizar', (int)$fila['cierre_id']); require __DIR__.'/_ruta.php'; ?>
            <label>Fecha de emisión
                <input type="date" name="fecha" required value="<?= $ae_e($ae['fecha']) ?>">
            </label>
            <button class="ae-boton" type="submit">Previsualizar prefactura</button>
        </form>
    <?php endif; ?>
</article>
