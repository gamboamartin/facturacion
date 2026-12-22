<?php

/** @var \gamboamartin\facturacion\controllers\controlador_aguaban_punto_medicion $controlador */

use config\views;

$ruta_templates = (new views())->ruta_templates;
$configuracion = $controlador->configuracion_equipos ?? [];
$guardado = ($configuracion['guardado'] ?? false) === true;
$esCisterna = ($configuracion['tipo_punto'] ?? '') === 'cisterna';
$roles = $configuracion['roles'] ?? [];
$control = $roles['aguaban'] ?? [];
$tieneControl = ($control['ocupado'] ?? ($control['serie'] ?? '') !== '') === true;
$clienteAsignado = (int)($configuracion['cliente_id'] ?? 0) > 0;
$escapar = static fn(string $texto): string => htmlspecialchars($texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$tarjetas = [
    'aguaban' => ['Medidor de Aguabán', 'Mide el consumo oficial del punto.', 'Agregar medidor de control'],
    'cliente' => ['Medidor del cliente', 'Sirve para comparar la lectura con la de Aguabán. Es opcional.', 'Agregar medidor de contraste'],
];
?>

<link rel="stylesheet" href="css/aguaban_punto_medicion/configuracion.css?v=<?= (int) filemtime(__DIR__ . '/../../css/aguaban_punto_medicion/configuracion.css') ?>">
<script defer src="js/aguaban_punto_medicion/configuracion.js?v=<?= (int) filemtime(__DIR__ . '/../../js/aguaban_punto_medicion/configuracion.js') ?>"></script>

<main class="main section-color-primary">
    <div class="container">
        <?php include $ruta_templates . 'head/title.php'; ?>
        <?php include $ruta_templates . 'mensajes.php'; ?>

        <div class="ac-configuracion">
            <header class="ac-encabezado">
                <h2><?= $guardado ? 'Configuración del punto de medición' : 'Nuevo punto de medición' ?></h2>
                <p>Asigna el cliente del servicio y configura los equipos que tomarán las lecturas.</p>
                <?php if ($guardado): ?>
                    <a class="ac-enlace ac-atajo" href="#ac-medidores">Ir a los medidores del punto</a>
                <?php endif; ?>
            </header>

            <div class="ac-disposicion">
                <form method="post" action="<?= $escapar($controlador->url_submit) ?>" class="form-additional" id="ac-formulario-punto">
                    <section class="ac-panel" aria-labelledby="ac-servicio">
                        <h3 id="ac-servicio">Cliente y servicio</h3>
                        <div class="ac-campos">
                            <div class="ac-campo" data-ac-busqueda="Buscar cliente" data-ac-ayuda="ac-ayuda-cliente">
                                <?= $controlador->inputs->com_cliente_id ?>
                                <p id="ac-ayuda-cliente" class="ac-ayuda">El cliente será el receptor de la prefactura. Puedes asignarlo después si aún no lo conoces.</p>
                            </div>
                            <div class="ac-campo">
                                <?= $controlador->inputs->status_servicio ?>
                            </div>
                        </div>
                    </section>

                    <section class="ac-panel" aria-labelledby="ac-identificacion">
                        <h3 id="ac-identificacion">Identificación</h3>
                        <div class="ac-campos">
                            <div class="ac-campo"><?= $controlador->inputs->codigo ?></div>
                            <div class="ac-campo"><?= $controlador->inputs->tipo_punto ?></div>
                            <div class="ac-campo ac-completo"><?= $controlador->inputs->descripcion ?></div>
                        </div>
                    </section>

                    <section class="ac-panel" aria-labelledby="ac-ubicacion">
                        <h3 id="ac-ubicacion">Ubicación y ruta</h3>
                        <div class="ac-campos">
                            <div class="ac-campo"><?= $controlador->inputs->latitud ?></div>
                            <div class="ac-campo"><?= $controlador->inputs->longitud ?></div>
                            <div class="ac-campo" data-ac-busqueda="Buscar por código o nombre de ruta">
                                <?= $controlador->inputs->aguaban_ruta_id ?>
                            </div>
                            <div class="ac-campo"><?= $controlador->inputs->secuencia_ruta ?></div>
                        </div>
                        <details class="ac-detalles">
                            <summary>Dirección y referencia de ubicación</summary>
                            <div class="ac-campos">
                                <div class="ac-campo"><?= $controlador->inputs->direccion_servicio ?></div>
                                <div class="ac-campo"><?= $controlador->inputs->referencia_ubicacion ?></div>
                            </div>
                        </details>
                    </section>

                    <div class="ac-pie">
                        <button class="btn btn-success ac-primario" type="submit">
                            <?= $guardado ? 'Guardar cambios' : 'Guardar y continuar' ?>
                        </button>
                        <?php if (!$guardado): ?>
                            <p class="ac-ayuda">Una vez guardado el punto, podrás agregar sus medidores.</p>
                        <?php endif; ?>
                    </div>
                </form>

                <aside id="ac-medidores" class="ac-panel ac-equipos" aria-labelledby="ac-medidores-punto" tabindex="-1">
                    <h3 id="ac-medidores-punto">Medidores del punto</h3>
                    <?php if ($guardado): ?>
                        <ul class="ac-comprobaciones" aria-label="Estado de la configuración guardada">
                            <li class="<?= $clienteAsignado ? 'ac-confirmado' : '' ?>">
                                <?= $clienteAsignado ? 'Cliente asignado' : 'Cliente pendiente para prefacturar' ?>
                            </li>
                            <li class="<?= $tieneControl || $esCisterna ? 'ac-confirmado' : '' ?>">
                                <?php if ($tieneControl): ?>
                                    Medidor de control asignado
                                <?php elseif ($esCisterna): ?>
                                    Puede registrar alturas sin medidor
                                <?php else: ?>
                                    Medidor de control pendiente
                                <?php endif; ?>
                            </li>
                        </ul>
                    <?php else: ?>
                        <p class="ac-aviso">Guarda el punto para habilitar la asignación de equipos.</p>
                    <?php endif; ?>

                    <ul class="ac-roles">
                        <?php foreach ($tarjetas as $rol => [$titulo, $ayuda, $alta]): ?>
                            <?php
                            $equipo = $roles[$rol] ?? [];
                            $serie = (string)($equipo['serie'] ?? '');
                            $ocupado = ($equipo['ocupado'] ?? ($serie !== '')) === true;
                            ?>
                            <li class="ac-rol">
                                <h4><?= $escapar($titulo) ?></h4>
                                <p><?= $escapar($ayuda) ?></p>
                                <?php if ($guardado && $ocupado): ?>
                                    <p class="ac-estado ac-confirmado"><?= $serie !== '' ? 'Serie ' . $escapar($serie) : 'Asignado' ?></p>
                                    <?php if (($equipo['editar'] ?? '') !== ''): ?>
                                        <a class="ac-enlace" href="<?= $escapar($equipo['editar']) ?>"
                                           aria-label="<?= 'Editar ' . $escapar(mb_strtolower($titulo)) ?>">Editar medidor</a>
                                    <?php endif; ?>
                                <?php elseif ($guardado): ?>
                                    <p class="ac-estado">Sin asignar</p>
                                    <?php if (($equipo['alta'] ?? '') !== ''): ?>
                                        <a class="ac-enlace" href="<?= $escapar($equipo['alta']) ?>"><?= $escapar($alta) ?></a>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>

                    <?php if ($guardado && ($configuracion['inventario'] ?? '') !== ''): ?>
                        <div class="ac-inventario">
                            <a class="ac-enlace" href="<?= $escapar($configuracion['inventario']) ?>">Buscar un medidor ya registrado</a>
                            <p class="ac-ayuda">Busca su serie y elige este punto al editar la asignación.</p>
                        </div>
                    <?php endif; ?>

                    <?php if ($guardado && !$esCisterna && $tieneControl && ($configuracion['sustitucion'] ?? '') !== ''): ?>
                        <a class="ac-enlace ac-sustitucion" href="<?= $escapar($configuracion['sustitucion']) ?>">Registrar sustitución de medidor</a>
                    <?php endif; ?>
                </aside>
            </div>
        </div>
    </div>
</main>
