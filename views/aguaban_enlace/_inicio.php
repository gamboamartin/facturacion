<?php
/** @var \gamboamartin\facturacion\controllers\controlador_aguaban_enlace $controlador */
$ae = $controlador->enlace;
$ae_texto = static fn(mixed $valor): string => is_scalar($valor) ? (string)$valor : '';
$ae_e = static fn(mixed $valor): string => htmlspecialchars($ae_texto($valor), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$ae_url = static fn(string $accion, ?int $id = null, array $filtros = []): string => $controlador->url_enlace($accion, $id, $filtros);
$ae_puede = static fn(string $accion): bool => ($ae['permisos'][$accion] ?? false) === true;
$ae_fecha = static function (mixed $fecha) use ($ae_texto): string {
    $valor = $ae_texto($fecha);
    return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $valor, $partes) === 1
        ? "$partes[3]/$partes[2]/$partes[1]" : '—';
};
$ae_volumen = static fn(mixed $valor): string => $valor === null ? '—' : $ae_e($valor).' m³';
$ae_iva = static fn(array $regla): string => !empty($regla['iva_incluido']) ? 'IVA incluido' : 'Sin IVA';
$ae_csrf = $ae_e($ae['csrf'] ?? '');
?>
<link rel="stylesheet" href="css/aguaban_enlace/enlace.css?v=1">
<section id="aguaban-enlace" aria-labelledby="ae-titulo">
    <header class="ae-titular">
        <div>
            <p class="ae-contexto">Aguabán / Enlace de medición y prefacturas</p>
            <h1 id="ae-titulo"><?= $ae_e($ae_titulo) ?></h1>
        </div>
        <nav class="ae-acciones" aria-label="Enlace de servicios">
            <?php if ($ae_puede('lista')): ?>
                <a class="ae-boton ae-secundario" href="<?= $ae_e($ae_url('lista')) ?>">Seguimiento</a>
            <?php endif; ?>
            <?php if ($ae_puede('configurar')): ?>
                <a class="ae-boton ae-secundario" href="<?= $ae_e($ae_url('configurar')) ?>">Configurar servicios</a>
            <?php endif; ?>
        </nav>
    </header>
    <?php if (!empty($ae['error'])): ?>
        <p class="ae-aviso ae-error" role="alert"><?= $ae_e($ae['error']) ?></p>
    <?php endif; ?>
    <?php if (!empty($ae['mensaje'])): ?>
        <p class="ae-aviso ae-exito" role="status"><?= $ae_e($ae['mensaje']) ?></p>
    <?php endif; ?>
