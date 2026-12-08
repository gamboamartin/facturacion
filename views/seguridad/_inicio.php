<?php
$sa_escape=static fn(mixed $v):string=>htmlspecialchars(is_scalar($v)?(string)$v:'',ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$sa_urls=is_array($sa_config['urls']??null)?$sa_config['urls']:[];
?>
<link rel="stylesheet" href="css/seguridad/administracion.css?v=1">
<script defer src="js/seguridad/administracion.js?v=1"></script>
<section class="sa-app" data-sa-app aria-labelledby="sa-title">
<header class="sa-heading"><div><span class="sa-eyebrow">SEGURIDAD Y ACCESOS</span><h1 id="sa-title"><?= $sa_escape($sa_title) ?></h1><p><?= $sa_escape($sa_subtitle) ?></p></div><nav class="sa-actions" aria-label="Administración de seguridad">
<?php foreach(['usuarios'=>'Usuarios','grupos'=>'Grupos']as$sa_key=>$sa_label):if(($sa_urls[$sa_key]??'')!==''):?><a class="sa-button sa-secondary" href="<?= $sa_escape($sa_urls[$sa_key]) ?>"><?= $sa_label ?></a><?php endif;endforeach; ?></nav></header>
<?php if(($sa_config['error']??'')!==''):?><div class="sa-notice sa-error" role="alert" tabindex="-1" data-sa-server-error><strong>Revisa esta información.</strong> <?= $sa_escape($sa_config['error']) ?></div><?php endif; ?>
<?php if(($sa_config['exito']??'')!==''):?><div class="sa-notice sa-success" role="status"><?= $sa_escape($sa_config['exito']) ?></div><?php endif; ?>
