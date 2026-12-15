
<?php

/** @var \gamboamartin\facturacion\controllers\controlador_aguaban_punto_medicion $controlador */

use config\views;

$ruta_templates = (new views())->ruta_templates;

?>

<main class="main section-color-primary">
    <div class="container">
        <div class="row">
            <div class="col-lg-12">

                <?php include $ruta_templates . 'head/title.php'; ?>
                <?php include $ruta_templates . 'mensajes.php'; ?>

                <div class="widget widget-box box-container form-main widget-form-cart"
                     id="form">

                    <?php include $ruta_templates . 'head/subtitulo.php'; ?>

                    <form method="post"
                          action="<?= htmlspecialchars(
                              $controlador->url_submit,
                              ENT_QUOTES | ENT_SUBSTITUTE,
                              'UTF-8'
                          ) ?>"
                          class="form-additional">

                        <div class="row">

                            <div class="col-md-12">
                                <h4>Identificación</h4>
                                <hr>
                            </div>

                            <div class="control-group col-md-6">
                                <?= $controlador->inputs->codigo ?>
                            </div>

                            <div class="control-group col-md-6">
                                <?= $controlador->inputs->tipo_punto ?>
                            </div>

                            <div class="control-group col-md-12">
                                <?= $controlador->inputs->descripcion ?>
                            </div>

                            <div class="col-md-12">
                                <h4>Asignación operativa</h4>
                                <hr>
                            </div>

                            <div class="control-group col-md-6">
                                <?= $controlador->inputs->com_cliente_id ?>
                            </div>

                            <div class="control-group col-md-6">
                                <?= $controlador->inputs->aguaban_ruta_id ?>
                            </div>

                            <div class="control-group col-md-6">
                                <?= $controlador->inputs->secuencia_ruta ?>
                            </div>

                            <div class="control-group col-md-6">
                                <?= $controlador->inputs->status_servicio ?>
                            </div>

                            <div class="col-md-12">
                                <h4>Ubicación geográfica</h4>
                                <hr>
                            </div>

                            <div class="control-group col-md-12">
                                <?= $controlador->inputs->direccion_servicio ?>
                            </div>

                            <div class="control-group col-md-12">
                                <?= $controlador->inputs->referencia_ubicacion ?>
                            </div>

                            <div class="control-group col-md-6">
                                <?= $controlador->inputs->latitud ?>
                            </div>

                            <div class="control-group col-md-6">
                                <?= $controlador->inputs->longitud ?>
                            </div>

                        </div>

                        <div class="control-group btn-alta">
                            <div class="controls">
                                <button class="btn btn-success"
                                        type="submit">
                                    <?= htmlspecialchars(
                                        $texto_boton,
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?>
                                </button>
                            </div>
                        </div>

                    </form>
                </div>
            </div>
        </div>
    </div>
</main>
