<?php
/** @var \gamboamartin\facturacion\controllers\controlador_fc_prefactura $controlador */
$pf_config = $controlador->prefactura_config;
$pf_texto = static fn(mixed $v): string => is_scalar($v) ? (string)$v : '';
$pf_escape = static fn(mixed $v): string => htmlspecialchars($pf_texto($v), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$pf_permite = static fn(string $accion): bool => ($pf_config['permisos'][$accion] ?? false) === true;
$pf_url = static fn(string $accion, ?int $id = null, array $extra = []): string => $controlador->url_prefactura($accion, $id, $extra);
$pf_registro = is_array($pf_config['registro'] ?? null) ? $pf_config['registro'] : [];
$pf_cabecera = is_array($pf_registro['cabecera'] ?? null) ? $pf_registro['cabecera'] : [];
$pf_catalogos = is_array($pf_config['catalogos'] ?? null) ? $pf_config['catalogos'] : [];
$pf_totales = is_array($pf_registro['totales'] ?? null) ? $pf_registro['totales'] : [];
$pf_id = (int)($pf_registro['id'] ?? 0);
$pf_borrador = ($pf_registro['estado'] ?? 'borrador') === 'borrador';
$pf_csrf = $pf_escape($pf_config['csrf'] ?? '');
$pf_etiqueta = static function (string $catalogo, mixed $id) use ($pf_catalogos, $pf_texto): string {
    foreach ($pf_catalogos[$catalogo] ?? [] as $item) {
        if ((string)($item['id'] ?? '') === $pf_texto($id)) {
            return trim($pf_texto($item['codigo'] ?? '').' '.$pf_texto($item['descripcion'] ?? ''));
        }
    }
    return 'Sin selección';
};
$pf_importe = static fn(mixed $v): string => is_numeric($v) ? '$'.number_format((float)$v, 2, '.', ',') : '—';
$pf_decimal = static function(mixed $v, bool $moneda = false) use ($pf_texto): string {
    $valor = $pf_texto($v);
    if (!preg_match('/^\d+(?:\.\d{1,6})?$/D', $valor)) { return $valor; }
    [$entero,$decimal] = array_pad(explode('.', $valor,2),2,'');
    $decimal = rtrim($decimal,'0');
    if ($moneda) { $decimal = str_pad($decimal,2,'0'); }
    return $entero.($decimal !== '' ? '.'.$decimal : '');
};
$pf_unitario = static function(mixed $v) use ($pf_decimal): string {
    if (!is_numeric($v)) { return '—'; }
    [$entero,$decimal] = array_pad(explode('.', $pf_decimal($v,true),2),2,'00');
    return '$'.number_format((int)$entero,0,'.',',').'.'.$decimal;
};
$pf_estados = ['borrador' => 'Por revisar', 'facturada' => 'Factura vinculada', 'anulada' => 'Anulada'];
$pf_estados_validacion = ['en_revision'=>'En revisión', 'aprobada'=>'Aprobada', 'exceptuada'=>'Autorizada por excepción', 'devuelta'=>'Devuelta para corrección', 'invalidada'=>'Requiere nueva revisión'];
$pf_estado_visible = static fn(string $comercial, mixed $validacion): string => $comercial === 'borrador' && is_string($validacion) && isset($pf_estados_validacion[$validacion]) ? $pf_estados_validacion[$validacion] : ($pf_estados[$comercial] ?? $comercial);
?>
<link rel="stylesheet" href="css/fc_prefactura/prefactura.css?v=1">
<?php if (isset($pf_config['validacion_resumen']) || isset($pf_config['validacion_admin']) || isset($pf_config['validacion_detalle']) || isset($pf_config['validacion_bandeja']) || isset($pf_config['correccion_fiscal'])): ?>
<link rel="stylesheet" href="css/fc_prefactura/validacion.css?v=8">
<script defer src="js/fc_prefactura/validacion.js?v=9"></script>
<?php endif; ?>
<section id="fc-prefactura" class="pf-app" aria-labelledby="pf-titulo">
    <header class="pf-heading">
        <div><span class="pf-eyebrow">PREPARACIÓN DE COMPROBANTES</span><h1 id="pf-titulo"><?= $pf_escape($pf_titulo ?? 'Prefacturas') ?></h1>
            <p><?= $pf_escape($pf_subtitulo ?? 'Prepara, revisa y comparte los datos antes de crear tu factura.') ?></p></div>
        <nav class="pf-actions" aria-label="Navegación de prefacturas">
            <?php if ($pf_permite('mis_validaciones')): ?><a class="pf-button pf-secondary" href="<?= $pf_escape($pf_url('mis_validaciones')) ?>">Mis revisiones</a><?php endif; ?>
            <?php if ($pf_permite('procesos_validacion')): ?><a class="pf-button pf-secondary" href="<?= $pf_escape($pf_url('procesos_validacion')) ?>">Procesos de revisión</a><?php endif; ?>
            <?php if ($pf_permite('lista')): ?><a class="pf-button pf-secondary" href="<?= $pf_escape($pf_url('lista')) ?>">Ver prefacturas</a><?php endif; ?>
            <?php if ($pf_permite('configurar_folios')): ?><a class="pf-button pf-secondary" href="<?= $pf_escape($pf_url('configurar_folios')) ?>">Configurar folios</a><?php endif; ?>
            <?php if ($pf_permite('alta')): ?><a class="pf-button pf-primary" href="<?= $pf_escape($pf_url('alta')) ?>"><span aria-hidden="true">＋</span> Nueva prefactura</a><?php endif; ?>
        </nav>
    </header>
    <?php if (!empty($pf_config['avisos']) && empty($pf_config['solicitud_factura'])) {
        $avisos_propuesta = $pf_config['avisos'];
        require __DIR__.'/../../templates/documentos/avisos_propuesta.php';
    } ?>
    <?php if (!isset($pf_config['evidencia_retorno']) && $pf_texto($pf_config['error'] ?? '') !== ''): ?><div class="pf-notice pf-error" role="alert"><strong>No se pudo completar la operación.</strong> <?= $pf_escape($pf_config['error']) ?></div><?php endif; ?>
    <?php if (!isset($pf_config['evidencia_retorno']) && $pf_texto($pf_config['exito'] ?? '') !== ''): ?><div class="pf-notice pf-success" role="status"><?= $pf_escape($pf_config['exito']) ?></div><?php endif; ?>
    <p class="pf-commercial"><span aria-hidden="true">ⓘ</span> <?php if (isset($pf_config['validacion_detalle'])): ?>Vista de revisión de una copia guardada. Esta pantalla no emite ni modifica comprobantes.<?php else: ?>Documento comercial sin valor fiscal. El timbrado se realiza únicamente desde Factura.<?php endif; ?></p>
