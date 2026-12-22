<?php

/** @var \gamboamartin\facturacion\controllers\controlador_aguaban_medidor $controlador */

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
                                <h4>Identificación del medidor</h4>
                                <hr>
                            </div>

                            <div class="control-group col-md-6">
                                <?= $controlador->inputs->numero_serie ?>
                            </div>

                            <div class="control-group col-md-6">
                                <?= $controlador->inputs->propietario ?>
                                <p class="help-block">Aguabán es la fuente del consumo del punto. El medidor del cliente es opcional y su lectura se conserva para compararla.</p>
                            </div>

                            <div class="control-group col-md-12">
                                <?= $controlador->inputs->codigo_qr ?>
                            </div>

                            <div class="col-md-12">
                                <h4>Características técnicas</h4>
                                <hr>
                            </div>

                            <div class="control-group col-md-6">
                                <?= $controlador->inputs->marca ?>
                            </div>

                            <div class="control-group col-md-6">
                                <?= $controlador->inputs->modelo ?>
                            </div>

                            <div class="control-group col-md-12">
                                <?= $controlador->inputs->diametro_pulgadas ?>
                            </div>

                            <div class="control-group col-md-6">
                                <?= $controlador->inputs->digitos ?>
                            </div>

                            <div class="control-group col-md-6">
                                <?= $controlador->inputs->decimales ?>
                            </div>

                            <div class="control-group col-md-12">
                                <?= $controlador->inputs->lectura_acumulada_actual ?>
                            </div>

                            <div class="col-md-12">
                                <h4>Asignación operativa</h4>
                                <hr>
                            </div>

                            <div class="control-group col-md-12">
                                <?= $controlador->inputs->aguaban_punto_medicion_id ?>
                                <p class="help-block">Cada punto admite un medidor activo de Aguabán y uno del cliente. Para sustituir un medidor, desactive primero el anterior.</p>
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
