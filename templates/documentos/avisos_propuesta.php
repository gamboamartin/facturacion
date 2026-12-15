<?php
/** @var array $avisos_propuesta Avisos ya autorizados para el usuario actual. */
$av_titulos = [
    'asignacion' => 'Propuesta asignada',
    'reasignacion' => 'Propuesta reasignada',
    'devolucion' => 'Propuesta devuelta para corrección',
];
$av_escape = static fn(string $valor): string => htmlspecialchars($valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<link rel="stylesheet" href="css/documentos/avisos-propuesta.css?v=1">
<details class="rf04-notices">
    <summary>Avisos recientes de propuestas <span class="rf04-notices-count"><?= count($avisos_propuesta) ?></span></summary>
    <ul>
        <?php foreach ($avisos_propuesta as $av_aviso):
            $av_cta = $av_aviso['evento'] === 'devolucion' ? 'Abrir factura de la solicitud' : 'Abrir solicitud';
        ?>
            <li>
                <div>
                    <strong><?= $av_escape($av_titulos[$av_aviso['evento']]) ?></strong>
                    <span class="rf04-notices-meta">
                        <?php if ($av_aviso['folio'] !== ''): ?>
                            <?= $av_escape($av_aviso['folio']) ?> <span aria-hidden="true">·</span>
                        <?php endif; ?>
                        Solicitud <?= (int)$av_aviso['solicitud_id'] ?>
                        <?php if ($av_aviso['fecha'] !== ''): ?>
                            <span aria-hidden="true">·</span> <?= $av_escape($av_aviso['fecha']) ?>
                        <?php endif; ?>
                    </span>
                </div>
                <?php if ($av_aviso['enlace'] !== ''): ?>
                    <a href="<?= $av_escape($av_aviso['enlace']) ?>"><?= $av_cta ?> <?= (int)$av_aviso['solicitud_id'] ?></a>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ul>
</details>
