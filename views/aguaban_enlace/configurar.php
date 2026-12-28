<?php
$ae_titulo = 'Configuración por servicio';
require __DIR__.'/_inicio.php';
$catalogos = $ae['catalogos'] ?? [];
$reglas = $ae['reglas'] ?? [];
$entrada = $ae['entrada'] ?? [];
$puntos = array_column($catalogos['puntos'] ?? [], null, 'id');
$productos = array_column($catalogos['com_producto'] ?? [], null, 'id');
$monedas = array_column($catalogos['cat_sat_moneda'] ?? [], null, 'id');
$sucursales = array_column($catalogos['com_sucursal'] ?? [], null, 'id');
?>
    <?php if (isset($ae['reglas'])): ?>
        <section class="ae-panel" aria-labelledby="ae-reglas">
            <div class="ae-fila">
                <h2 id="ae-reglas">Reglas por servicio</h2>
                <?php if ($ae_puede('guardar_regla')): ?>
                    <a href="#ae-nueva" class="ae-boton">Nueva regla</a>
                <?php endif; ?>
            </div>
            <?php if ($reglas === []): ?>
                <p>Configura el primer servicio para preparar prefacturas a partir de sus cierres.</p>
            <?php endif; ?>
            <?php foreach ($reglas as $regla): ?>
                <?php
                $punto = $puntos[$regla['punto_id']] ?? [];
                $producto = $productos[$regla['com_producto_id']] ?? [];
                $sucursal = $sucursales[$regla['cabecera']['com_sucursal_id']] ?? [];
                $moneda = $monedas[$regla['cabecera']['cat_sat_moneda_id']] ?? [];
                $activa = $regla['estado'] === 'activo';
                ?>
                <article class="ae-regla">
                    <div class="ae-fila">
                        <h3><?= $ae_e($regla['servicio']) ?></h3>
                        <span class="ae-estado <?= $activa ? 'ae-activo' : '' ?>"><?= $activa ? 'Activa' : 'Inactiva' ?></span>
                    </div>
                    <dl class="ae-resumen">
                        <div><dt>Punto de control</dt><dd><?= $ae_e($punto['codigo'] ?? '#'.$regla['punto_id']) ?> <?= $ae_e($punto['descripcion'] ?? '') ?></dd></div>
                        <div><dt>Receptor</dt><dd><?= $ae_e($sucursal['descripcion'] ?? '#'.$regla['com_cliente_id']) ?></dd></div>
                        <div><dt>Producto</dt><dd><?= $ae_e($producto['descripcion'] ?? '#'.$regla['com_producto_id']) ?></dd></div>
                        <div><dt>Precio por m³ · <?= $ae_iva($regla) ?></dt><dd><?= $ae_e($regla['precio_m3']) ?> <?= $ae_e($moneda['codigo'] ?? $moneda['descripcion'] ?? '') ?></dd></div>
                        <div><dt>Vigencia</dt><dd><?= $ae_fecha($regla['vigente_desde']) ?> · <?= empty($regla['vigente_hasta']) ? 'Sin fecha final' : $ae_fecha($regla['vigente_hasta']) ?></dd></div>
                        <div><dt>Fecha para la tarifa</dt><dd><?= $regla['fecha_tarifa'] === 'emision' ? 'Emisión' : 'Fin del periodo' ?></dd></div>
                    </dl>
                    <?php if ($ae_puede('guardar_regla')): ?>
                        <form method="post" action="<?= $ae_e($ae_url('guardar_regla', (int)$regla['id'])) ?>">
                            <input type="hidden" name="csrf" value="<?= $ae_csrf ?>">
                            <button class="ae-boton ae-secundario" type="submit" name="estado" value="<?= $activa ? 'inactivo' : 'activo' ?>">
                                <?= $activa ? 'Desactivar' : 'Activar' ?> regla
                            </button>
                        </form>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </section>
        <?php if ($ae_puede('guardar_regla')): ?>
            <?php require __DIR__.'/_regla.php'; ?>
        <?php endif; ?>
    <?php endif; ?>
</section>
