<?php
$ae_cabecera = is_array($entrada['cabecera'] ?? null) ? $entrada['cabecera'] : [];
$ae_etiqueta = static fn(array $fila): string => trim(($fila['codigo'] ?? '').' '.($fila['descripcion'] ?? ''));
$ae_select = static function (string $tabla, string $etiqueta, string $nombre, mixed $valor) use ($ae_e, $ae_texto, $catalogos, $ae_etiqueta): void {
    $filas = $catalogos[$tabla] ?? [];
    ?>
    <label for="ae-<?= $ae_e($tabla) ?>"><?= $ae_e($etiqueta) ?>
        <select id="ae-<?= $ae_e($tabla) ?>" name="<?= $ae_e($nombre) ?>" required>
            <option value=""><?= $filas === [] ? 'Sin opciones disponibles' : 'Selecciona una opción' ?></option>
            <?php foreach ($filas as $fila): ?>
                <?php $cliente = $fila['com_cliente_id'] ?? $fila['cliente_id'] ?? null; ?>
                <option value="<?= (int)$fila['id'] ?>"
                    <?php if ($cliente !== null): ?>
                        data-cliente="<?= (int)$cliente ?>"
                    <?php endif; ?>
                    <?php foreach (['dp_calle_pertenece_id', 'cat_sat_regimen_fiscal_id', 'cat_sat_moneda_id'] as $clave): ?>
                        <?php if (isset($fila[$clave])): ?>data-<?= $ae_e($clave) ?>="<?= (int)$fila[$clave] ?>"<?php endif; ?>
                    <?php endforeach; ?>
                    <?= (string)$fila['id'] === $ae_texto($valor) ? 'selected' : '' ?>>
                    <?= $ae_e($ae_etiqueta($fila)) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </label>
    <?php
};
$ae_faltantes = [];
foreach (['puntos' => 'un punto con cliente asignado', 'com_producto' => 'un producto activo con unidad de servicio (E48)',
    'com_sucursal' => 'una sucursal del receptor', 'fc_csd' => 'un emisor activo'] as $tabla => $requisito) {
    if (empty($catalogos[$tabla])) {
        $ae_faltantes[] = $requisito;
    }
}
?>
<section class="ae-panel" id="ae-nueva" aria-labelledby="ae-nueva-titulo">
    <h2 id="ae-nueva-titulo">Nueva regla</h2>
    <?php if ($ae_faltantes !== []): ?>
        <p class="ae-aviso ae-pendiente" role="status">Para configurar el servicio necesitas <?= $ae_e(implode(', ', $ae_faltantes)) ?>.</p>
    <?php endif; ?>
    <form method="post" action="<?= $ae_e($ae_url('guardar_regla')) ?>" id="ae-formulario">
        <input type="hidden" name="csrf" value="<?= $ae_csrf ?>">
        <fieldset>
            <legend>Servicio y vigencia</legend>
            <p>Indica el precio por m³ en la moneda elegida. Si es el precio final, selecciona «IVA incluido» para desglosar el impuesto en la prefactura.</p>
            <div class="ae-campos">
                <label>Nombre del servicio
                    <input name="servicio" required maxlength="120" value="<?= $ae_e($entrada['servicio'] ?? '') ?>" placeholder="Ej. Suministro Costa Norte">
                </label>
                <?php $ae_select('puntos', 'Punto de medición', 'punto_id', $entrada['punto_id'] ?? ''); ?>
                <?php $abiertas = array_filter($reglas, static fn(array $r): bool =>
                    $r['estado'] === 'activo' && $r['vigente_hasta'] === null); ?>
                <?php if ($abiertas): ?>
                    <label id="ae-sustitucion">Sustituir una tarifa abierta
                        <select name="sustituye_regla_id" id="ae-anterior">
                            <option value="">Conservar las vigencias actuales</option>
                            <?php foreach ($abiertas as $anterior): ?>
                                <option value="<?= (int)$anterior['id'] ?>" data-punto="<?= (int)$anterior['punto_id'] ?>"
                                    data-criterio="<?= $ae_e($anterior['fecha_tarifa']) ?>"
                                    <?= (string)$anterior['id'] === $ae_texto($entrada['sustituye_regla_id'] ?? '') ? 'selected' : '' ?>>
                                    <?= $ae_e($puntos[$anterior['punto_id']]['codigo'] ?? '#'.$anterior['punto_id']) ?>
                                    · <?= $ae_e($anterior['precio_m3']) ?> / m³ · <?= $ae_iva($anterior) ?> desde <?= $ae_fecha($anterior['vigente_desde']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <small>La tarifa anterior terminará el día previo al inicio de la nueva. Se conservarán los importes ya vinculados.</small>
                    </label>
                <?php endif; ?>
                <label>Precio por m³
                    <input name="precio_m3" inputmode="decimal" required
                        pattern="(?=.*[1-9])[0-9]+(\.[0-9]{1,6})?" title="Usa un precio mayor que cero con hasta seis decimales."
                        placeholder="Ej. 12.50" value="<?= $ae_e($entrada['precio_m3'] ?? '') ?>">
                </label>
                <label>IVA en la tarifa
                    <select name="iva_incluido" required>
                        <option value="0">Sin IVA</option>
                        <option value="1" <?= $ae_texto($entrada['iva_incluido'] ?? '') === '1' ? 'selected' : '' ?>>IVA incluido</option>
                    </select>
                </label>
                <label>Vigente desde
                    <input type="date" name="vigente_desde" required value="<?= $ae_e($entrada['vigente_desde'] ?? $ae['fecha']) ?>">
                </label>
                <label>Vigente hasta (opcional)
                    <input type="date" name="vigente_hasta" value="<?= $ae_e($entrada['vigente_hasta'] ?? '') ?>">
                </label>
                <label>Fecha para determinar la tarifa
                    <select name="fecha_tarifa">
                        <option value="fin_periodo">Fin del periodo medido</option>
                        <option value="emision" <?= ($entrada['fecha_tarifa'] ?? '') === 'emision' ? 'selected' : '' ?>>Fecha de emisión</option>
                    </select>
                </label>
                <label>Estado inicial
                    <select name="estado">
                        <option value="activo">Activa</option>
                        <option value="inactivo" <?= ($entrada['estado'] ?? '') === 'inactivo' ? 'selected' : '' ?>>Inactiva</option>
                    </select>
                </label>
            </div>
        </fieldset>
        <fieldset>
            <legend>Concepto y receptor</legend>
            <p>Selecciona la sucursal del cliente asignado al punto. La prefactura tendrá una partida por una unidad de servicio (E48).</p>
            <div class="ae-campos">
                <?php $ae_select('com_producto', 'Producto de servicio (E48)', 'com_producto_id', $entrada['com_producto_id'] ?? ''); ?>
                <?php $ae_select('com_sucursal', 'Cliente y sucursal', 'cabecera[com_sucursal_id]', $ae_cabecera['com_sucursal_id'] ?? ''); ?>
            </div>
        </fieldset>
        <fieldset>
            <legend>Emisión y pago</legend>
            <div class="ae-campos">
                <?php foreach (['fc_csd' => 'Emisor', 'dp_calle_pertenece' => 'Domicilio de expedición',
                    'cat_sat_regimen_fiscal' => 'Régimen del emisor', 'cat_sat_tipo_de_comprobante' => 'Tipo de comprobante',
                    'cat_sat_uso_cfdi' => 'Uso de CFDI', 'cat_sat_metodo_pago' => 'Método de pago',
                    'cat_sat_forma_pago' => 'Forma de pago', 'cat_sat_moneda' => 'Moneda',
                    'com_tipo_cambio' => 'Tipo de cambio'] as $tabla => $etiqueta): ?>
                    <?php $ae_select($tabla, $etiqueta, 'cabecera['.$tabla.'_id]', $ae_cabecera[$tabla.'_id'] ?? ''); ?>
                <?php endforeach; ?>
            </div>
        </fieldset>
        <button class="ae-boton" type="submit" <?= $ae_faltantes ? 'disabled' : '' ?>>Guardar regla</button>
    </form>
</section>
<script src="js/aguaban_enlace/configuracion.js?v=2" defer></script>
