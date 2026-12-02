<?php /** @var gamboamartin\facturacion\controllers\controlador_fc_factura $controlador */ ?>
<?php use config\views; ?>
<?php include "init.php"; ?>
<link rel="stylesheet" href="css/fc_factura/listado.css?v=1">
<div class="agentes-page fc-invoice-list" id="fc-invoice-list">
    <?php include (new views())->ruta_templates . "mensajes.php"; ?>
    <header class="agentes-header fc-list-heading">
        <div class="agentes-header-info"><span class="page-icon" aria-hidden="true"><i class="bi bi-receipt"></i></span>
            <div><span class="fc-list-eyebrow">FACTURACIÓN</span><h1><?php echo htmlspecialchars((string)$controlador->seccion_titulo, ENT_QUOTES, 'UTF-8'); ?></h1>
                <p>Encuentra tus comprobantes, continúa una factura y accede a sus archivos.</p></div></div>
        <div class="agentes-header-actions fc-list-header-actions">
            <?php foreach ($controlador->acciones_visibles_permitidas as $accion_visible): ?>
                <?php echo $accion_visible->boton; ?>
            <?php endforeach; ?>
        </div>
    </header>
    <section class="fc-list-overview" aria-label="Resumen general de facturación">
        <p class="fc-list-overview-label">Resumen general de facturas timbradas</p>
        <?php include (new views())->template_path('indicadores/_indicadores_facturas.php'); ?>
    </section>
    <section class="filtros-avanzados filtros-lista fc-list-filter-panel" aria-labelledby="fc-list-filter-title">
        <div class="fc-list-filter-heading"><div><h2 id="fc-list-filter-title">Encuentra una factura</h2><p>Completa los criterios y aplica los filtros para actualizar la lista.</p></div>
            <span id="fc-list-filter-count" class="fc-list-filter-count">Sin criterios capturados</span></div>
        <div class="fc-list-filter-fields">
            <div class="filtro-grupo fc-list-filter-field"><label for="fecha_inicio">Desde</label>
                <input type="date" id="fecha_inicio" data-ajax="rango-fechas" data-filtro_campo="fc_factura.fecha" data-filtro_key="campo1"></div>
            <div class="filtro-grupo fc-list-filter-field"><label for="fecha_fin">Hasta</label>
                <input type="date" id="fecha_fin" data-ajax="rango-fechas" data-filtro_campo="fc_factura.fecha" data-filtro_key="campo2"></div>
            <div class="filtro-grupo fc-list-filter-field fc-list-filter-folio"><label for="folio">Folio</label>
                <input type="text" id="folio" data-ajax="filtro" data-filtro_campo="fc_factura.folio" placeholder="Ej. A-000107" autocomplete="off"></div>
            <div class="filtro-grupo fc-list-filter-field"><label for="cantidad-monto">Total de la factura</label>
                <input type="text" id="cantidad-monto" data-ajax="filtro" data-filtro_campo="fc_factura.total" placeholder="Ej. 5000" inputmode="decimal" autocomplete="off"></div>
            <div class="filtro-grupo fc-list-filter-field fc-list-filter-rfc"><label for="rfc">RFC del cliente</label>
                <input type="text" id="rfc" data-ajax="filtro" data-filtro_campo="com_cliente.rfc" placeholder="Ej. ABCD123456XYZ" autocomplete="off" spellcheck="false"></div>
        </div>
        <div class="fc-list-filter-footer"><div class="fc-list-filter-buttons">
            <button type="button" id="filtrar" class="iv-btn iv-btn-primary">Aplicar filtros</button>
            <button type="button" id="limpiar" class="iv-btn iv-btn-secondary">Limpiar</button></div>
            <form method="post" action="<?php echo $controlador->link_exportar_xls; ?>" enctype="multipart/form-data" class="fc-list-export-form">
                <button type="submit" id="descargar_excel" class="iv-btn iv-btn-secondary"><span aria-hidden="true">↓</span> Descargar Excel</button>
            </form></div>
    </section>
    <section class="agents-table-card fc-list-table-card" aria-labelledby="fc-list-table-title">
        <div class="fc-list-table-heading"><div><h2 id="fc-list-table-title">Tus facturas</h2><p>Usa los accesos de cada fila o abre «Más acciones» para ver todas sus opciones.</p></div>
            <div class="fc-list-status-group"><span id="fc-list-table-status" class="fc-list-table-status" role="status" aria-live="polite">Consultando facturas…</span><button type="button" id="fc-list-retry" class="fc-list-retry" hidden>Reintentar consulta</button></div></div>
        <div class="table-scroll">
            <table id="fc-invoice-table" class="datatable table table-striped agents-table" aria-label="Listado de facturas"></table>
        </div>
        <p class="fc-list-table-help">Las opciones de cada factura corresponden a los permisos de tu perfil.</p>
    </section>
</div>
<script src="js/fc_factura/listado.js?v=1" defer></script>
<script src="js/fc_factura/acciones-lista.js?v=1" defer></script>
