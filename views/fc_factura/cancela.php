<?php /** @var \gamboamartin\facturacion\controllers\controlador_fc_factura $controlador */ ?>
<?php use config\views;

$correccion = $controlador->correccion_cancelacion;
$requiereRevision = !empty($correccion['requiere_revision']);
$motivoAprobadoId = (int)($correccion['motivo_aprobado_id'] ?? 0);
$urlRevision = $correccion['url_revision'] ?? '';
$esc = static fn(string $valor): string => htmlspecialchars($valor, ENT_QUOTES, 'UTF-8');
?>

<main class="main section-color-primary">
    <div class="container">
        <div class="row">
            <div class="col-lg-12">
                <div class="widget widget-box box-container form-main widget-form-cart" id="form">
                    <?php include (new views())->ruta_templates."head/title.php"; ?>
                    <?php include (new views())->ruta_templates."head/subtitulo.php"; ?>
                    <?php include (new views())->ruta_templates."mensajes.php"; ?>

                    <?php if ($requiereRevision && $motivoAprobadoId === 0): ?>
                        <?php echo $controlador->inputs->fc_factura_id; ?>
                        <div class="alert alert-warning" role="status">
                            <?php echo $esc(match ($correccion['estado'] ?? '') {
                                'en_revision' => 'La corrección fiscal está en revisión. La cancelación queda disponible al aprobarla.',
                                'devuelta' => 'La corrección fiscal fue devuelta. Revisa los comentarios y vuelve a enviarla.',
                                default => 'Envía la corrección fiscal a revisión antes de solicitar la cancelación.',
                            }); ?>
                        </div>
                        <?php if ($urlRevision !== ''): ?>
                            <a class="btn btn-primary" href="<?php echo $esc($urlRevision); ?>">Abrir corrección fiscal</a>
                        <?php else: ?>
                            <p>Pide a una persona con acceso a la revisión que gestione la corrección.</p>
                        <?php endif; ?>
                    <?php else: ?>
                        <form method="post" action="<?php echo $esc($controlador->link_factura_cancela); ?>"
                              class="form-additional" id="cancelacion-factura">
                            <?php echo $controlador->inputs->fc_factura_id; ?>
                            <?php if ($motivoAprobadoId > 0): ?>
                                <div class="alert alert-success" role="status">
                                    Corrección fiscal aprobada.
                                    <?php if ($urlRevision !== ''): ?>
                                        <a href="<?php echo $esc($urlRevision); ?>">Consultar corrección</a>
                                    <?php endif; ?>
                                </div>
                                <div class="form-group">
                                    <strong>Motivo de cancelación aprobado</strong>
                                    <p><?php echo $esc($correccion['motivo_aprobado_descripcion']); ?></p>
                                </div>
                                <input type="hidden" name="cat_sat_motivo_cancelacion_id"
                                       value="<?php echo $motivoAprobadoId; ?>">
                                <?php if ($correccion['uuid_sustitucion'] !== ''): ?>
                                    <div class="form-group">
                                        <label for="uuid-sustitucion">UUID del CFDI sustituto aprobado</label>
                                        <input class="form-control" id="uuid-sustitucion" name="uuid_sustitucion" readonly
                                               value="<?php echo $esc($correccion['uuid_sustitucion']); ?>">
                                    </div>
                                <?php endif; ?>
                            <?php else: ?>
                                <?php echo $controlador->inputs->cat_sat_motivo_cancelacion_id; ?>
                                <?php if ($correccion['motivo_sustitucion_id'] > 0): ?>
                                    <div class="form-group" id="datos-sustitucion">
                                        <label for="uuid-sustitucion">UUID del CFDI sustituto</label>
                                        <input class="form-control" id="uuid-sustitucion" name="uuid_sustitucion"
                                               type="text" maxlength="36" autocomplete="off" spellcheck="false"
                                               pattern="[0-9a-fA-F]{8}(-[0-9a-fA-F]{4}){3}-[0-9a-fA-F]{12}"
                                               aria-describedby="ayuda-uuid-sustitucion">
                                        <small id="ayuda-uuid-sustitucion" class="form-text text-muted">
                                            Obligatorio con el motivo SAT 01.
                                        </small>
                                    </div>
                                <?php endif; ?>
                            <?php endif; ?>
                            <div class="control-group btn-alta">
                                <div class="controls">
                                    <button class="btn btn-danger" type="submit">Solicitar cancelación</button>
                                </div>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</main>

<?php if (!$requiereRevision && ($correccion['motivo_sustitucion_id'] ?? 0) > 0): ?>
<script>
    (() => {
        const motivo = document.querySelector('#cancelacion-factura [name="cat_sat_motivo_cancelacion_id"]');
        const datos = document.getElementById('datos-sustitucion');
        const uuid = document.getElementById('uuid-sustitucion');
        if (!motivo || !datos || !uuid) {
            return;
        }

        const actualizar = () => {
            const exigeUuid = motivo.value === '<?php echo (int)$correccion['motivo_sustitucion_id']; ?>';
            datos.hidden = !exigeUuid;
            uuid.disabled = !exigeUuid;
            uuid.required = exigeUuid;
        };

        motivo.addEventListener('change', actualizar);
        actualizar();
    })();
</script>
<?php endif; ?>
