<?php /** @var gamboamartin\facturacion\controllers\controlador_fc_nota_credito $controlador */ ?>
<?php use config\views;
$docRelTexto = static fn ($valor): string => htmlspecialchars((string)$valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$docRelFila = static function (array $fila) use ($docRelTexto): array {
    foreach ($fila as $key => $valor) {
        $texto = $key === 'com_cliente_rfc' || $key === 'cat_sat_tipo_de_comprobante_descripcion'
            || preg_match('/^fc_(?:factura|nota_credito|complemento_pago|uuid)_(?:uuid|folio|fecha|total|saldo|etapa)$/D', $key);
        if ($texto && (is_scalar($valor) || $valor === null)) $fila[$key] = $docRelTexto($valor);
    }
    return $fila;
}; ?>
<link rel="stylesheet" href="css/documentos/relaciones.css?v=2">
<section class="doc-relations" id="doc-relations" data-doc-module="fc_nota_credito">
    <header class="doc-rel-heading"><div><span class="doc-rel-eyebrow">RELACIONES DE COMPROBANTES</span><h1>Relaciona tu nota de crédito</h1><p>Relaciona esta nota con los comprobantes correspondientes. Revisa la selección y, cuando aplique, los importes.</p></div><div class="doc-rel-return" data-doc-return><?php echo $controlador->button_fc_factura_modifica; ?></div></header>
    <ol class="doc-rel-steps" aria-label="Cómo relacionar comprobantes"><li><span>1</span><div><strong>Tipo de relación</strong><small>Define el vínculo</small></div></li><li><span>2</span><div><strong>Comprobantes</strong><small>Revisa y selecciona</small></div></li><li><span>3</span><div><strong>Guardar selección</strong><small>Confirma los vínculos</small></div></li></ol>
    <section class="doc-rel-card" id="form" aria-labelledby="doc-rel-type-title">
        <form method="post" action="<?php echo $controlador->link_fc_relacion_alta_bd; ?>" class="form-additional" id="doc-rel-type-form">
            <?php include (new views())->ruta_templates."head/title.php"; ?>
            <?php include (new views())->ruta_templates."head/subtitulo.php"; ?>
            <?php include (new views())->ruta_templates."mensajes.php"; ?>
            <div class="doc-rel-section-heading"><span class="doc-rel-step" aria-hidden="true">01</span><div><h2 id="doc-rel-type-title">Elige el tipo de relación</h2><p>Guarda el tipo de vínculo antes de seleccionar los comprobantes correspondientes.</p></div></div>
            <div class="doc-rel-type-control" data-doc-rel-type></div>
            <div class="doc-rel-options" data-doc-rel-options></div>
            <details class="doc-rel-details" id="doc-rel-details" open><summary><strong>Datos del comprobante</strong><small>Consulta el emisor, el cliente y los importes</small></summary><div class="doc-rel-data-grid" data-doc-rel-fields>
<?php echo $controlador->inputs->fc_csd_id; ?>
<?php echo $controlador->inputs->com_sucursal_id; ?>
<?php echo $controlador->inputs->serie; ?>
<?php echo $controlador->inputs->folio; ?>
<?php echo $controlador->inputs->impuestos_trasladados; ?>
<?php echo $controlador->inputs->impuestos_retenidos; ?>
<?php echo $controlador->inputs->subtotal; ?>
<?php echo $controlador->inputs->descuento; ?>
<?php echo $controlador->inputs->total; ?>
<?php echo $controlador->inputs->cat_sat_tipo_relacion_id; ?>
<?php echo $controlador->inputs->aplica_saldo; ?>
            </div></details>
            <div class="doc-rel-type-footer"><button type="submit" class="btn btn-success" value="Asigna Tipo Relacion" name="btn_action_next">Guardar tipo de relación</button></div>
        </form>
    </section>
    <section class="doc-rel-card doc-rel-documents" aria-labelledby="doc-rel-select-title">
        <div class="doc-rel-section-heading"><span class="doc-rel-step" aria-hidden="true">02</span><div><h2 id="doc-rel-select-title">Selecciona los comprobantes</h2><p>Marca los comprobantes que quieres vincular y revisa la selección antes de guardar.</p></div></div>
        <div class="doc-rel-search" hidden><label for="doc-rel-search">Buscar entre los comprobantes disponibles</label><input type="search" id="doc-rel-search" placeholder="Folio, RFC o UUID…" autocomplete="off"><p>La búsqueda es local. Los comprobantes seleccionados y los vínculos existentes permanecen visibles.</p></div>
        <form method="post" action="<?php echo $controlador->link_fc_factura_relacionada_alta_bd; ?>" id="doc-rel-select-form">
            <div data-doc-rel-groups>
<?php foreach ($controlador->relaciones as $fc_relacion){

                        ?>
<article class="doc-rel-group" data-doc-rel-group>

                        <table id="fc_partida" class="table table-striped doc-rel-structure">
                            <thead>
                            <tr>
                                <th>Cod Relacion: <?php echo $docRelTexto($fc_relacion['cat_sat_tipo_relacion_codigo']); ?></th>
                                <th>Relacion: <?php echo $docRelTexto($fc_relacion['cat_sat_tipo_relacion_descripcion']); ?></th>
                                <th><?php echo $fc_relacion['elimina_bd'] ?></th>
                            </tr>
                            </thead>
                            <tbody>
                            <tr>
                                <td colspan="2">
                                    <div class="doc-rel-scroll" tabindex="0" role="region" aria-label="Comprobantes de esta relación; desplazamiento horizontal"><table class="table table-striped doc-rel-data-table">
                                        <?php echo $controlador->thead_relacion; ?>

                                        <tbody>
                                        <?php foreach ($fc_relacion['fc_facturas'] as $fc_factura){

                                            ?>

                                            <?php echo $controlador->tr_relacion(aplica_monto: $controlador->aplica_monto_relacion,
                                                fc_factura: $docRelFila($fc_factura), key_etapa: $fc_factura['key_etapa'],
                                                key_fecha: $fc_factura['key_fecha'], key_folio: $fc_factura['key_folio'],
                                                key_saldo: $fc_factura['key_saldo'],
                                                key_total: $fc_factura['key_total'], key_uuid: $fc_factura['key_uuid']); ?>

                                        <?php } ?>

                                        <?php foreach ($fc_relacion['fc_facturas_relacionadas'] as $fc_factura){ ?>
                                            <tr>
                                                <td><?php echo $docRelTexto($fc_factura[$controlador->key_uuid]); ?></td>
                                                <td><?php echo $docRelTexto($fc_factura['com_cliente_rfc']); ?></td>
                                                <td><?php echo $docRelTexto($fc_factura[$controlador->key_folio]); ?></td>
                                                <td><?php echo $docRelTexto($fc_factura[$controlador->key_fecha]); ?></td>
                                                <td><?php echo $docRelTexto($fc_factura[$controlador->key_total]); ?></td>
                                                <td><?php echo $docRelTexto($fc_factura[$controlador->key_etapa]); ?></td>
                                                <td><?php echo $docRelTexto($fc_factura['cat_sat_tipo_de_comprobante_descripcion']); ?></td>
                                                <td><?php echo $fc_factura['elimina_bd']; ?></td>
                                            </tr>
                                        <?php } ?>

                                        <?php foreach ($fc_relacion['fc_facturas_relacionadas_factura'] as $fc_factura){
                                            ?>
                                            <tr>
                                                <td><?php echo $docRelTexto($fc_factura['fc_factura_uuid']); ?></td>
                                                <td><?php echo $docRelTexto($fc_factura['com_cliente_rfc']); ?></td>
                                                <td><?php echo $docRelTexto($fc_factura['fc_factura_folio']); ?></td>
                                                <td><?php echo $docRelTexto($fc_factura['fc_factura_fecha']); ?></td>
                                                <td><?php echo $docRelTexto($fc_factura['fc_factura_total']); ?></td>
                                                <td><?php echo $docRelTexto($fc_factura['fc_factura_etapa']); ?></td>
                                                <td><?php echo $docRelTexto($fc_factura['cat_sat_tipo_de_comprobante_descripcion']); ?></td>
                                                <td><?php echo $fc_factura['elimina_bd']; ?></td>
                                            </tr>
                                        <?php } ?>

                                        </tbody>
                                    </table></div>

                                    <table id="fc_partida" class="table table-striped doc-rel-structure">
                                        <thead>
                                        <tr>
                                            <th>EXTERNOS</th>

                                        </tr>
                                        </thead>
                                        <tbody>
                                        <tr>
                                            <td colspan="2" class="table-responsive">
                                                <div class="doc-rel-scroll" tabindex="0" role="region" aria-label="Comprobantes de esta relación; desplazamiento horizontal"><table class="table table-striped doc-rel-data-table">

                                                    <?php echo $controlador->thead_relacion; ?>

                                                    <tbody>
                                                    <?php foreach ($fc_relacion['fc_externas'] as $fc_factura){ ?>

                                                        <?php echo $controlador->tr_relacion(aplica_monto: $controlador->aplica_monto_relacion,
                                                            fc_factura: $docRelFila($fc_factura), key_etapa: 'fc_uuid_etapa',
                                                            key_fecha: 'fc_uuid_fecha', key_folio: 'fc_uuid_folio',
                                                            key_saldo: 'fc_uuid_saldo', key_total: 'fc_uuid_total',
                                                            key_uuid: 'fc_uuid_uuid'); ?>

                                                    <?php } ?>

                                                    </tbody>
                                                </table></div>

                                            </td>
                                        </tr>

                                        </tbody>
                                    </table>

                                </td>
                            </tr>

                            </tbody>
                        </table>
                        </article>
<?php } ?>
            </div>
            <?php if (count($controlador->relaciones) === 0) { ?><div class="doc-rel-empty"><strong>Comienza por el tipo de relación</strong><p>Al guardar el tipo, aquí podrás consultar los comprobantes disponibles.</p></div><?php } ?>
            <div class="doc-rel-selection-footer"><div><strong id="doc-rel-selection-count">Revisa los comprobantes a vincular</strong><p id="doc-rel-filter-result" role="status"></p></div><button type="submit" class="btn btn-success" value="Asigna Tipo Relacion" name="btn_action_next">Guardar selección</button></div>
            <p id="doc-rel-selection-status" class="doc-rel-feedback" role="alert" hidden></p>
        </form>
    </section>
</section>
<script src="js/documentos/relaciones.js?v=1" defer></script>
