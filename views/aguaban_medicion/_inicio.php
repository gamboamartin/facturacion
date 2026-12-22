<?php
/** @var \gamboamartin\facturacion\controllers\controlador_aguaban_medicion $controlador */
$am = $controlador->medicion;
$am_texto = static fn(mixed $valor): string => is_scalar($valor) ? (string)$valor : '';
$am_e = static fn(mixed $valor): string => htmlspecialchars($am_texto($valor), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$am_url = static fn(string $accion, ?int $id = null, array $extra = []): string => $controlador->url_medicion($accion, $id, $extra);
$am_permite = static fn(string $accion): bool => ($am['permiso'][$accion] ?? false) === true;
$am_decimal = static function (mixed $valor) use ($am_texto): string {
    $numero = $am_texto($valor);
    if (!preg_match('/^-?[0-9]+(?:\.[0-9]+)?$/D', $numero)) {
        return '—';
    }
    [$entero, $decimales] = array_pad(explode('.', $numero, 2), 2, '');
    $entero = preg_replace('/\B(?=(?:[0-9]{3})+$)/', ',', $entero);
    $decimales = rtrim($decimales, '0');
    return $decimales === '' ? $entero : $entero . '.' . $decimales;
};
$am_fecha = static function (mixed $valor) use ($am_texto): string {
    $fecha = $am_texto($valor);
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $fecha, $partes) !== 1) {
        return '—';
    }
    return "$partes[3]/$partes[2]/$partes[1]";
};
$am_error = is_array($am['errores'] ?? null) ? $am['errores'] : [$am['errores'] ?? ''];
$am_error = array_filter(array_map($am_texto, $am_error), static fn(string $error): bool => $error !== '');
?>
<link rel="stylesheet" href="css/aguaban_medicion/operacion.css?v=1">
<script src="js/aguaban_medicion/operacion.js?v=1" defer></script>
<section id="aguaban-medicion" aria-labelledby="am-titulo">
<?php if ($am_error !== []): ?>
    <div class="am-aviso am-aviso-error" role="alert" tabindex="-1" data-am-error>
        <strong>Revisa los datos de la operación</strong>
        <ul><?php foreach ($am_error as $am_mensaje): ?><li><?= $am_e($am_mensaje) ?></li><?php endforeach; ?></ul>
    </div>
<?php endif; ?>
<?php if ($am_texto($am['ok'] ?? '') !== ''): ?>
    <p class="am-aviso am-aviso-exito" role="status"><?= $am_e($am['ok']) ?></p>
<?php endif; ?>
