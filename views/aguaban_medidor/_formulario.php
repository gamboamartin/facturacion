<?php

/** @var \gamboamartin\facturacion\controllers\controlador_aguaban_medidor $controlador */

use config\views;

$ruta_templates = (new views())->ruta_templates;
$urlPunto = (string)($controlador->url_punto_configuracion ?? '');
$contexto = (string)($controlador->contexto_configuracion ?? '');
$escapar = static fn(string $texto): string => htmlspecialchars($texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>

<link rel="stylesheet" href="css/aguaban_punto_medicion/configuracion.css?v=<?= (int) filemtime(__DIR__ . '/../../css/aguaban_punto_medicion/configuracion.css') ?>">
<script defer src="js/aguaban_punto_medicion/configuracion.js?v=<?= (int) filemtime(__DIR__ . '/../../js/aguaban_punto_medicion/configuracion.js') ?>"></script>

<main class="main section-color-primary">
    <div class="container">
        <?php include $ruta_templates . 'head/title.php'; ?>
        <?php include $ruta_templates . 'mensajes.php'; ?>

        <div class="ac-configuracion ac-form-medidor">
            <header class="ac-encabezado">
                <?php if ($urlPunto !== ''): ?>
                    <a class="ac-enlace" href="<?= $escapar($urlPunto) ?>">Volver al punto de medición</a>
                <?php endif; ?>
                <h2><?= $texto_boton === 'Alta' ? 'Registrar medidor' : 'Configuración del medidor' ?></h2>
                <?php if ($contexto !== ''): ?>
                    <p>Punto de origen <strong><?= $escapar($contexto) ?></strong></p>
                <?php endif; ?>
            </header>

            <form method="post" action="<?= $escapar($controlador->url_submit) ?>" class="form-additional" id="ac-formulario-medidor">
                <section class="ac-panel" aria-labelledby="ac-asignacion">
                    <h3 id="ac-asignacion">Punto y función del medidor</h3>
                    <div class="ac-campos">
                        <div class="ac-campo" data-ac-busqueda="Buscar por código, nombre de punto o cliente" data-ac-ayuda="ac-ayuda-punto">
                            <?= $controlador->inputs->aguaban_punto_medicion_id ?>
                            <p id="ac-ayuda-punto" class="ac-ayuda">Puedes registrar un equipo sin punto y asignarlo más tarde.</p>
                        </div>
                        <div class="ac-campo">
                            <?= $controlador->inputs->propietario ?>
                            <p class="ac-ayuda">Aguabán mide el consumo. El medidor del cliente permite comparar las lecturas.</p>
                        </div>
                    </div>
                </section>

                <section class="ac-panel" aria-labelledby="ac-equipo">
                    <h3 id="ac-equipo">Identificación del equipo</h3>
                    <div class="ac-campos">
                        <div class="ac-campo"><?= $controlador->inputs->numero_serie ?></div>
                        <div class="ac-campo"><?= $controlador->inputs->marca ?></div>
                        <div class="ac-campo"><?= $controlador->inputs->diametro_pulgadas ?></div>
                    </div>
                    <details class="ac-detalles">
                        <summary>Modelo y código QR opcionales</summary>
                        <div class="ac-campos">
                            <div class="ac-campo"><?= $controlador->inputs->modelo ?></div>
                            <div class="ac-campo"><?= $controlador->inputs->codigo_qr ?></div>
                        </div>
                    </details>
                </section>

                <section class="ac-panel" aria-labelledby="ac-visor">
                    <h3 id="ac-visor">Visor y lectura acumulada</h3>
                    <p id="ac-ayuda-visor" class="ac-ayuda">Cuenta todos los dígitos del visor, incluidos los ceros iniciales y los decimales. El punto decimal no cuenta como dígito.</p>
                    <div class="ac-campos">
                        <div class="ac-campo"><?= $controlador->inputs->digitos ?></div>
                        <div class="ac-campo"><?= $controlador->inputs->decimales ?></div>
                        <div class="ac-campo"><?= $controlador->inputs->lectura_acumulada_actual ?></div>

                        <div class="ac-visor" data-ac-visor>
                            <span class="ac-visor-etiqueta">Vista previa del visor</span>
                            <output aria-live="polite" aria-atomic="true" for="digitos decimales lectura_acumulada_actual" data-ac-visor-valor>0012.34</output>
                            <p class="ac-ayuda" data-ac-visor-ayuda>Ejemplo con 6 dígitos y 2 decimales.</p>
                        </div>
                    </div>
                </section>

                <div class="ac-pie">
                    <button class="btn btn-success ac-primario" type="submit">Guardar medidor</button>
                </div>
            </form>
        </div>
    </div>
</main>
