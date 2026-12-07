<?php
/** Listado compartido: cada módulo conserva su catálogo, filtros y enlaces autorizados. */
use config\views;
include __DIR__ . '/../../init.php';
$fcListadoConfiguraciones = [
    'fc_factura' => ['titulo'=>'Factura','icono'=>'bi-receipt','singular'=>'factura','plural'=>'facturas','nuevo'=>'Nueva factura',
        'titulo_lista'=>'Tus facturas','ayuda'=>'Encuentra tus comprobantes, continúa una factura y accede a sus archivos.'],
    'fc_nota_credito' => ['titulo'=>'Nota de crédito','icono'=>'bi-receipt','singular'=>'nota de crédito','plural'=>'notas de crédito','nuevo'=>'Nueva nota de crédito',
        'titulo_lista'=>'Tus notas de crédito','ayuda'=>'Consulta tus notas de crédito, continúa su captura y accede a sus archivos.'],
    'fc_complemento_pago' => ['titulo'=>'Complemento de pago','icono'=>'bi-cash-coin','singular'=>'complemento de pago','plural'=>'complementos de pago','nuevo'=>'Nuevo complemento de pago',
        'titulo_lista'=>'Tus complementos de pago','ayuda'=>'Consulta tus complementos, registra los pagos y revisa sus documentos relacionados.'],
];
$fcListadoConfig = $fcListadoConfiguraciones[$fcListadoSeccion];
?>
<link rel="stylesheet" href="css/fc_factura/listado.css?v=1">
<div class="agentes-page fc-invoice-list" id="fc-invoice-list" data-fc-document-section="<?php echo $fcListadoSeccion; ?>" data-fc-document-title="<?php echo $fcListadoConfig['titulo']; ?>" data-fc-document-singular="<?php echo $fcListadoConfig['singular']; ?>" data-fc-document-plural="<?php echo $fcListadoConfig['plural']; ?>" data-fc-document-new="<?php echo $fcListadoConfig['nuevo']; ?>">
    <?php include (new views())->ruta_templates . "mensajes.php"; ?>
    <header class="agentes-header fc-list-heading">
        <div class="agentes-header-info"><span class="page-icon" aria-hidden="true"><i class="bi <?php echo $fcListadoConfig['icono']; ?>"></i></span>
            <div><span class="fc-list-eyebrow">FACTURACIÓN</span><h1><?php echo htmlspecialchars((string)$controlador->seccion_titulo, ENT_QUOTES, 'UTF-8'); ?></h1>
                <p><?php echo $fcListadoConfig['ayuda']; ?></p></div></div>
        <div class="agentes-header-actions fc-list-header-actions">
            <?php if ($fcListadoSeccion === 'fc_factura' && method_exists($controlador, 'accesos_prefactura')): ?>
                <?php foreach ($controlador->accesos_prefactura() as $pfAcceso): ?>
                    <a class="iv-btn iv-btn-secondary" href="<?= htmlspecialchars($pfAcceso['url'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"><?= htmlspecialchars($pfAcceso['etiqueta'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></a>
                <?php endforeach; ?>
            <?php endif; ?>
            <?php foreach ($controlador->acciones_visibles_permitidas as $accion_visible): ?>
                <?php echo $accion_visible->boton; ?>
            <?php endforeach; ?>
        </div>
    </header>
    <?php if ($fcListadoSeccion === 'fc_factura'): ?>
    <section class="fc-list-overview" aria-label="Resumen general de facturación">
        <p class="fc-list-overview-label">Resumen general de facturas timbradas</p>
        <?php include (new views())->template_path('indicadores/_indicadores_facturas.php'); ?>
    </section>
    <?php endif; ?>
    <section class="filtros-avanzados filtros-lista fc-list-filter-panel" aria-labelledby="fc-list-filter-title">
        <div class="fc-list-filter-heading"><div><h2 id="fc-list-filter-title">Encuentra un comprobante</h2><p>Completa los criterios y aplica los filtros para actualizar la lista.</p></div>
            <span id="fc-list-filter-count" class="fc-list-filter-count">Sin criterios capturados</span></div>
        <div class="fc-list-filter-fields">
            <div class="filtro-grupo fc-list-filter-field"><label for="fecha_inicio">Desde</label>
                <input type="date" id="fecha_inicio" data-ajax="rango-fechas" data-filtro_campo="<?php echo $fcListadoSeccion; ?>.fecha" data-filtro_key="campo1"></div>
            <div class="filtro-grupo fc-list-filter-field"><label for="fecha_fin">Hasta</label>
                <input type="date" id="fecha_fin" data-ajax="rango-fechas" data-filtro_campo="<?php echo $fcListadoSeccion; ?>.fecha" data-filtro_key="campo2"></div>
            <div class="filtro-grupo fc-list-filter-field fc-list-filter-folio"><label for="folio">Folio</label>
                <input type="text" id="folio" data-ajax="filtro" data-filtro_campo="<?php echo $fcListadoSeccion; ?>.folio" placeholder="Ej. A-000107" autocomplete="off"></div>
            <div class="filtro-grupo fc-list-filter-field"><label for="cantidad-monto">Total del comprobante</label>
                <input type="text" id="cantidad-monto" data-ajax="filtro" data-filtro_campo="<?php echo $fcListadoSeccion; ?>.total" placeholder="Ej. 5000" inputmode="decimal" autocomplete="off"></div>
            <div class="filtro-grupo fc-list-filter-field fc-list-filter-rfc"><label for="rfc">RFC del cliente</label>
                <input type="text" id="rfc" data-ajax="filtro" data-filtro_campo="com_cliente.rfc" placeholder="Ej. ABCD123456XYZ" autocomplete="off" spellcheck="false"></div>
        </div>
        <div class="fc-list-filter-footer"><div class="fc-list-filter-buttons">
            <button type="button" id="filtrar" class="iv-btn iv-btn-primary">Aplicar filtros</button>
            <button type="button" id="limpiar" class="iv-btn iv-btn-secondary">Limpiar</button></div>
            <?php if ($fcListadoSeccion === 'fc_factura'): ?>
            <form method="post" action="<?php echo $controlador->link_exportar_xls; ?>" enctype="multipart/form-data" class="fc-list-export-form">
                <button type="submit" id="descargar_excel" class="iv-btn iv-btn-secondary"><span aria-hidden="true">↓</span> Descargar Excel</button>
            </form>
            <?php endif; ?></div>
    </section>
    <?php include __DIR__ . '/_descarga_masiva.php'; ?>
    <section class="agents-table-card fc-list-table-card" aria-labelledby="fc-list-table-title">
        <div class="fc-list-table-heading"><div><h2 id="fc-list-table-title"><?php echo $fcListadoConfig['titulo_lista']; ?></h2><p>Abre el comprobante, descarga sus archivos o consulta todas sus acciones.</p></div>
            <div class="fc-list-status-group"><span id="fc-list-table-status" class="fc-list-table-status" role="status" aria-live="polite">Consultando comprobantes…</span><button type="button" id="fc-list-retry" class="fc-list-retry" hidden>Reintentar consulta</button></div></div>
        <div class="table-scroll">
            <table id="fc-invoice-table" class="datatable table table-striped agents-table" aria-label="<?php echo $fcListadoConfig['titulo_lista']; ?>"></table>
        </div>
        <p class="fc-list-table-help">Las opciones de cada comprobante corresponden a los permisos de tu perfil.</p>
    </section>
</div>
<script src="js/fc_factura/listado.js?v=<?php echo (int)filemtime(dirname(__DIR__, 2) . '/js/fc_factura/listado.js'); ?>" defer></script>
<script src="js/fc_factura/acciones-lista.js?v=2" defer></script>
