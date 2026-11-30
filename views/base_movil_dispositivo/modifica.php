<?php /** @var \gamboamartin\facturacion\controllers\controlador_base_movil_dispositivo $controlador */ ?>
<?php use config\views; ?>

<?php
$uuid = $controlador->registro['base_movil_dispositivo_uuid'] ?? $controlador->registro['uuid'] ?? '';
$ip_tunel = $controlador->registro['base_movil_dispositivo_ip_tunel'] ?? $controlador->registro['ip_tunel'] ?? '';
$estado = $controlador->registro['base_movil_dispositivo_estado_dispositivo'] ?? $controlador->registro['estado_dispositivo'] ?? 'pendiente';
$status = $controlador->registro['base_movil_dispositivo_status'] ?? $controlador->registro['status'] ?? 'activo';
?>

<main class="main section-color-primary">
    <div class="container">
        <div class="row">
            <div class="col-lg-12">
                <?php include (new views())->ruta_templates . "head/title.php"; ?>
                <?php include (new views())->ruta_templates . "mensajes.php"; ?>

                <div class="widget widget-box box-container form-main widget-form-cart" id="form">
                    
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <div>
                            <?php include (new views())->ruta_templates . "head/subtitulo.php"; ?>
                        </div>
                        <div>
                            <a href="<?php echo $controlador->link_lista ?? 'index.php?seccion=base_movil_dispositivo&accion=lista' . (isset($_GET['session_id']) ? '&session_id=' . $_GET['session_id'] : ''); ?>" class="btn btn-primary font-weight-bold">
                                Lista
                            </a>
                        </div>
                    </div>
                    
                    <form method="post" action="<?php echo $controlador->url_submit; ?>" class="form-additional" autocomplete="off">
                        
                        <div class="row">
                            <div class="control-group col-12 mb-3">
                                <label for="uuid" class="control-label font-weight-bold">UUID del Dispositivo *</label>
                                <div class="controls">
                                    <input type="text" id="uuid" name="uuid" value="<?php echo htmlspecialchars((string)$uuid, ENT_QUOTES, 'UTF-8'); ?>" class="form-control" placeholder="Ej: 8b7e21a0-3f41-4e2b-a01c-6b3a9e9a1122" required>
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="control-group col-4 mb-3">
                                <label for="ip_tunel" class="control-label font-weight-bold">IP Túnel (WireGuard / VPN)</label>
                                <div class="controls">
                                    <input type="text" id="ip_tunel" name="ip_tunel" value="<?php echo htmlspecialchars((string)$ip_tunel, ENT_QUOTES, 'UTF-8'); ?>" class="form-control" placeholder="Ej: 10.8.0.2">
                                </div>
                            </div>

                            <div class="control-group col-4 mb-3">
                                <label for="estado_dispositivo" class="control-label font-weight-bold">Estado de Hardware *</label>
                                <div class="controls">
                                    <select id="estado_dispositivo" name="estado_dispositivo" class="form-control" required>
                                        <option value="pendiente" <?php echo $estado === 'pendiente' ? 'selected' : ''; ?>>Pendiente</option>
                                        <option value="activo" <?php echo $estado === 'activo' ? 'selected' : ''; ?>>Activo</option>
                                        <option value="bloqueado" <?php echo $estado === 'bloqueado' ? 'selected' : ''; ?>>Bloqueado</option>
                                    </select>
                                </div>
                            </div>

                            <div class="control-group col-4 mb-3">
                                <label for="status" class="control-label font-weight-bold">Estatus del Registro *</label>
                                <div class="controls">
                                    <select id="status" name="status" class="form-control" required>
                                        <option value="activo" <?php echo $status === 'activo' ? 'selected' : ''; ?>>Activo</option>
                                        <option value="inactivo" <?php echo $status === 'inactivo' ? 'selected' : ''; ?>>Inactivo</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <div class="control-group btn-alta mt-4">
                            <div class="controls">
                                <button class="btn btn-success font-weight-bold" type="submit">
                                    <i class="fas fa-save mr-1"></i> Modificar
                                </button>
                                <a href="<?php echo $controlador->link_lista ?? 'index.php?seccion=base_movil_dispositivo&accion=lista' . (isset($_GET['session_id']) ? '&session_id='.$_GET['session_id'] : ''); ?>" class="btn btn-default ml-2">
                                    Cancelar
                                </a>
                            </div>
                        </div>

                    </form>
                </div>
            </div>
        </div>
    </div>
</main>