<?php
/** @var array $ev_archivos Archivos con URLs autorizadas, sin rutas físicas. */
$ev_archivos = is_array($ev_archivos ?? null) ? $ev_archivos : [];
$ev_escape = static fn(mixed $v): string => htmlspecialchars(is_scalar($v) ? (string)$v : '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$ev_bytes = static fn(mixed $n): string => (int)$n >= 1048576 ? number_format((int)$n / 1048576, 1).' MB' : number_format((int)$n / 1024, 1).' KB';
$ev_url = static function(mixed $url): string {
    if (!is_string($url) || $url === '' || preg_match('/[\x00-\x20\\\\]/', $url)) { return ''; }
    $parts = parse_url($url);
    if ($parts === false || isset($parts['user']) || isset($parts['pass'])) { return ''; }
    if (!isset($parts['scheme']) && !isset($parts['host'])) { return str_starts_with($url, '//') ? '' : $url; }
    $host = strtolower(explode(':', (string)($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? ''))[0]);
    return in_array(strtolower($parts['scheme'] ?? ''), ['http','https'], true) && strtolower($parts['host'] ?? '') === $host ? $url : '';
};
?>
<div class="ev-group" data-evidence-group>
<?php if ($ev_archivos): ?>
<div class="ev-toolbar"><label>Buscar evidencia<input type="search" placeholder="Nombre del archivo o etapa…" data-evidence-search autocomplete="off"></label>
<?php if (!empty($ev_origen_filter)): ?><label>Origen<select data-evidence-origin><option value="">Todos los archivos</option><option value="prefactura">Prefactura</option><option value="factura">Factura</option></select></label><?php endif; ?>
<p data-evidence-results role="status" aria-live="polite"><?= count($ev_archivos) ?> archivos</p></div>
<ul class="ev-files">
<?php foreach ($ev_archivos as $ev_archivo):
$ev_nombre = is_string($ev_archivo['nombre'] ?? null) ? $ev_archivo['nombre'] : 'Archivo adjunto';
$ev_mime = is_string($ev_archivo['mime'] ?? null) ? $ev_archivo['mime'] : '';
$ev_origen = ($ev_archivo['origen'] ?? '') === 'prefactura' ? 'prefactura' : 'factura';
$ev_etapa = is_string($ev_archivo['etapa'] ?? null) ? $ev_archivo['etapa'] : '';
$ev_meta = $ev_bytes($ev_archivo['tamano'] ?? 0).' · '.($ev_origen === 'prefactura' ? 'Prefactura' : 'Factura').($ev_etapa !== '' ? ' · Etapa '.$ev_etapa : '').(!empty($ev_archivo['fecha_alta']) ? ' · '.$ev_archivo['fecha_alta'] : '');
$ev_descarga = $ev_url($ev_archivo['url_descarga'] ?? '');
$ev_vista = $ev_url($ev_archivo['url_vista'] ?? '');
$ev_preview = $ev_vista !== '' && in_array($ev_mime, ['application/pdf','image/jpeg','image/png','image/webp'], true);
$ev_ext = strtoupper(pathinfo($ev_nombre, PATHINFO_EXTENSION));
?>
<li class="ev-file" data-evidence-card data-evidence-source="<?= $ev_escape($ev_origen) ?>" data-evidence-search-text="<?= $ev_escape($ev_nombre.' '.$ev_etapa.' '.$ev_origen) ?>">
<span class="ev-file-icon" aria-hidden="true"><?= $ev_escape($ev_ext !== '' ? mb_substr($ev_ext,0,5) : 'DOC') ?></span>
<div class="ev-file-main"><strong class="ev-file-title"><?= $ev_escape($ev_nombre) ?></strong><small class="ev-file-meta"><?= $ev_escape($ev_meta) ?></small>
<span class="ev-origin"><?= $ev_origen === 'prefactura' ? 'Evidencia de la prefactura' : 'Evidencia de la factura' ?><?= !empty($ev_archivo['solicitud_id']) ? ' · Revisión '.(int)$ev_archivo['solicitud_id'] : '' ?></span>
<div class="ev-file-actions">
<?php if ($ev_preview): ?><a class="ev-button ev-button-primary" href="<?= $ev_escape($ev_vista) ?>" target="_blank" rel="noopener noreferrer" data-evidence-open data-evidence-preview-url="<?= $ev_escape($ev_vista) ?>" data-evidence-download-url="<?= $ev_escape($ev_descarga) ?>" data-evidence-name="<?= $ev_escape($ev_nombre) ?>" data-evidence-mime="<?= $ev_escape($ev_mime) ?>" data-evidence-meta="<?= $ev_escape($ev_meta) ?>">Ver evidencia</a><?php endif; ?>
<?php if ($ev_descarga !== ''): ?><a class="ev-button" href="<?= $ev_escape($ev_descarga) ?>">Descargar</a><?php endif; ?>
</div><?php if (!$ev_preview): ?><p class="ev-file-hint">Descarga este archivo para consultarlo en la aplicación de tu equipo.</p><?php endif; ?></div>
</li>
<?php endforeach; ?></ul><p class="ev-no-results" data-evidence-no-results hidden>No hay archivos que coincidan. Prueba otro nombre u origen.</p>
<?php else: ?><p class="ev-no-results">Todavía no hay evidencias disponibles en este expediente.</p><?php endif; ?>
</div>
