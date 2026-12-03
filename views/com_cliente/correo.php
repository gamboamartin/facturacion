<?php
/** @var \gamboamartin\facturacion\controllers\controlador_com_cliente $controlador */
$correo_escape = static fn(mixed $value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$correo_activos = count(array_filter($controlador->cliente_correos, static fn(array $correo): bool => $correo['status'] === 'activo'));
?>
<section class="com-cliente com-cliente-correos" aria-label="Correos para facturación">
    <link rel="stylesheet" href="css/com_cliente/clientes.css?v=<?= (int)filemtime(dirname(__DIR__, 2) . '/css/com_cliente/clientes.css') ?>">
    <header class="com-cliente-header">
        <div class="com-cliente-heading">
            <span class="com-cliente-icon" aria-hidden="true"><i class="bi bi-envelope"></i></span>
            <div><p class="com-cliente-eyebrow">ADMINISTRACIÓN DE CLIENTES</p><h1>Correos para facturación</h1><p>Organiza los destinatarios de los comprobantes de este cliente.</p></div>
        </div>
        <a class="com-cliente-button com-cliente-button-secondary" href="<?= $correo_escape($controlador->cliente_correo_volver) ?>"><i class="bi bi-arrow-left" aria-hidden="true"></i> Volver al cliente</a>
    </header>
    <?php if ($controlador->cliente_correo_error !== ''): ?>
        <div class="com-cliente-form-status" role="alert"><?= $correo_escape($controlador->cliente_correo_error) ?></div>
    <?php endif; ?>
    <?php if ($controlador->cliente_correo_exito !== ''): ?>
        <div class="com-cliente-mail-success" role="status"><?= $correo_escape($controlador->cliente_correo_exito) ?></div>
    <?php endif; ?>
    <div class="com-cliente-card com-cliente-mail-identity">
        <div><span class="com-cliente-eyebrow">CLIENTE</span><h2><?= $correo_escape($controlador->cliente_correo_cliente['razon_social']) ?></h2><p>RFC: <?= $correo_escape($controlador->cliente_correo_cliente['rfc']) ?></p></div>
        <span class="com-cliente-count"><?= $correo_activos ?> <?= $correo_activos === 1 ? 'correo activo' : 'correos activos' ?></span>
    </div>
    <div class="com-cliente-mail-notice"><i class="bi bi-info-circle" aria-hidden="true"></i><div><strong>Guardar un correo no envía mensajes.</strong><p>Los comprobantes nuevos tomarán los correos activos. Para un comprobante que ya existe, revisa sus destinatarios desde «Agregar correos».</p></div></div>
    <?php if ($controlador->cliente_correo_puede_guardar): ?>
    <section class="com-cliente-card com-cliente-section" aria-labelledby="correo-alta-titulo">
        <div class="com-cliente-section-heading"><span class="com-cliente-step" aria-hidden="true"><i class="bi bi-plus-lg"></i></span><div><h2 id="correo-alta-titulo">Agregar un destinatario</h2><p>Captura una dirección por registro. Puedes agregar tantos destinatarios como necesites.</p></div></div>
        <form method="post" action="<?= $correo_escape($controlador->link_guardar_correo_bd) ?>" class="com-cliente-mail-add">
            <input type="hidden" name="cliente_correo_token" value="<?= $correo_escape($controlador->cliente_correo_token) ?>">
            <input type="hidden" name="operacion" value="alta">
            <div><label for="cliente-correo-direccion">Correo electrónico</label><input class="form-control" type="email" id="cliente-correo-direccion" name="direccion" placeholder="facturacion@ejemplo.com" autocomplete="email" required maxlength="195" aria-describedby="correo-alta-ayuda"><p id="correo-alta-ayuda" class="com-cliente-help">Máximo 195 caracteres. Se registrará como activo para este cliente.</p></div>
            <button type="submit" class="com-cliente-button com-cliente-button-primary"><i class="bi bi-plus-lg" aria-hidden="true"></i> Agregar correo</button>
        </form>
    </section>
    <?php endif; ?>
    <section class="com-cliente-card com-cliente-section" aria-labelledby="correos-registrados-titulo">
        <div class="com-cliente-section-heading"><span class="com-cliente-step" aria-hidden="true"><i class="bi bi-envelope-check"></i></span><div><h2 id="correos-registrados-titulo">Destinatarios registrados</h2><p>Al preparar un nuevo envío se omitirán los correos inactivos. Desactivarlos no cancela envíos que ya solicitaste. Se conserva el historial y la selección de destinatarios de cada comprobante.</p></div></div>
        <?php if ($controlador->cliente_correos === []): ?>
            <div class="com-cliente-mail-empty"><i class="bi bi-envelope-plus" aria-hidden="true"></i><h3>Aún no hay correos registrados</h3><p><?= $controlador->cliente_correo_puede_guardar ? 'Agrega el primer destinatario en el formulario de arriba.' : 'Solicita a un administrador que agregue los destinatarios de este cliente.' ?></p></div>
        <?php else: ?>
            <ul class="com-cliente-mail-list">
            <?php foreach ($controlador->cliente_correos as $correo): $correo_activo = $correo['status'] === 'activo'; ?>
                <li class="com-cliente-mail-row">
                    <div class="com-cliente-mail-address"><i class="bi bi-envelope" aria-hidden="true"></i><span><?= $correo_escape($correo['direccion']) ?></span></div>
                    <span class="com-cliente-mail-badge <?= $correo_activo ? 'is-active' : 'is-inactive' ?>"><?= $correo_activo ? 'Activo' : 'Inactivo' ?></span>
                    <?php if ($controlador->cliente_correo_puede_guardar): ?>
                    <form method="post" action="<?= $correo_escape($controlador->link_guardar_correo_bd) ?>">
                        <input type="hidden" name="cliente_correo_token" value="<?= $correo_escape($controlador->cliente_correo_token) ?>">
                        <input type="hidden" name="operacion" value="status">
                        <input type="hidden" name="com_email_cte_id" value="<?= (int)$correo['id'] ?>">
                        <input type="hidden" name="status" value="<?= $correo_activo ? 'inactivo' : 'activo' ?>">
                        <button type="submit" class="com-cliente-button com-cliente-button-secondary" aria-label="<?= $correo_escape(($correo_activo ? 'Desactivar ' : 'Activar ') . $correo['direccion']) ?>"><i class="bi <?= $correo_activo ? 'bi-pause-circle' : 'bi-check-circle' ?>" aria-hidden="true"></i> <?= $correo_activo ? 'Desactivar' : 'Activar' ?></button>
                    </form>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
            </ul>
            <p class="com-cliente-help">¿Cambió una dirección? Agrega el correo nuevo y desactiva el anterior para conservar el historial de los comprobantes.</p>
        <?php endif; ?>
    </section>
</section>
