<?php

use config\views;
use gamboamartin\facturacion\controllers\controlador_aguaban_cat_anomalia;

/** @var controlador_aguaban_cat_anomalia $controlador */
/** @var string $texto_boton */

?>

<main class="section-color-primary">
    <div class="container">
        <div class="row">
            <div class="col-lg-12">

                <?php include (new views())->ruta_templates . 'head/title.php'; ?>

                <?php include (new views())->ruta_templates . 'mensajes.php'; ?>

                <div class="widget widget-box box-container form-main widget-form-cart"
                     id="form">

                    <?php include (new views())->ruta_templates . 'head/subtitulo.php'; ?>

                    <form method="post"
                          action="<?php echo htmlspecialchars(
                              $controlador->url_submit,
                              ENT_QUOTES | ENT_SUBSTITUTE,
                              'UTF-8'
                          ); ?>"
                          class="form-additional">

                        <div class="row">

                            <!-- Identificación de la anomalía -->
                            <div class="col-md-12">
                                <h4>Identificación de la anomalía</h4>
                                <hr>
                            </div>

                            <div class="col-md-12">
                                <?php echo $controlador->inputs->codigo; ?>
                            </div>

                            <div class="col-md-12">
                                <?php echo $controlador->inputs->descripcion; ?>
                            </div>

                            <!-- Comportamiento operativo -->
                            <div class="col-md-12">
                                <h4>Comportamiento operativo</h4>
                                <hr>
                            </div>

                            <div class="col-md-6">
                                <?php echo $controlador->inputs->requiere_foto; ?>
                            </div>

                            <div class="col-md-6">
                                <?php echo $controlador->inputs->permite_lectura; ?>
                            </div>

                            <!-- Botón de envío -->
                            <div class="col-md-12">
                                <button type="submit" class="btn btn-success">
                                    <?php echo htmlspecialchars(
                                        $texto_boton,
                                        ENT_QUOTES | ENT_SUBSTITUTE,
                                        'UTF-8'
                                    ); ?>
                                </button>
                            </div>

                        </div>

                    </form>

                </div>

            </div>
        </div>
    </div>
</main>
