<?php /** @var \gamboamartin\facturacion\controllers\controlador_base_movil_dispositivo $controlador controlador en ejecucion */ ?>
<?php use config\views; ?>
<?php include "init.php"; ?>

<div class="agentes-page">

    <?php include (new views())->ruta_templates . "mensajes.php"; ?>

    <div class="agentes-header">
        <div class="agentes-header-info">
            <span class="page-icon"><i class="bi bi-phone"></i></span>
            <h1><?php echo htmlspecialchars((string)($controlador->seccion_titulo ?? 'Dispositivos Móviles'), ENT_QUOTES, 'UTF-8'); ?></h1>
        </div>
        <div class="agentes-header-actions">
            <?php if (!empty($controlador->acciones_visibles_permitidas)): ?>
                <?php foreach ($controlador->acciones_visibles_permitidas as $accion_visible): ?>
                    <?php echo $accion_visible->boton; ?>
                <?php endforeach; ?>
            <?php else: ?>
                <a href="<?php echo $controlador->link_alta ?? '#'; ?>" class="iv-btn iv-btn-primary">Alta</a>
            <?php endif; ?>
        </div>
    </div>

    <div class="agents-table-card">
        <div class="table-scroll">
            <table class="datatable table table-striped agents-table"></table>
        </div>
    </div>

</div>