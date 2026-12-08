<?php
$sa_config=$controlador->seguridad_usuarios_grupo??[];
if(($sa_config['activo']??false)!==true){require dirname(__DIR__,2).'/vendor/gamboa.martin/acl/views/adm_grupo/usuarios.php';return;}
$sa_title='Usuarios del perfil';
$sa_subtitle='Consulta quién utiliza este perfil y crea nuevos usuarios con sus accesos correspondientes.';
require dirname(__DIR__).'/seguridad/_inicio.php';
$sa_grupo=$sa_config['grupo']??[];
?>
<div class="sa-card"><div class="sa-heading"><div><span class="sa-eyebrow">PERFIL SELECCIONADO</span><h2><?= $sa_escape($sa_grupo['nombre']??'') ?></h2><p>Los permisos del perfil se aplican a todos sus usuarios.</p></div><div class="sa-actions">
<?php if(($sa_urls['permisos']??'')!==''):?><a class="sa-button sa-secondary" href="<?= $sa_escape($sa_urls['permisos']) ?>">Revisar permisos</a><?php endif;?>
<?php if(($sa_urls['nuevo_usuario']??'')!==''):?><a class="sa-button" href="<?= $sa_escape($sa_urls['nuevo_usuario']) ?>">+ Nuevo usuario en este grupo</a><?php endif;?></div></div>
<div class="sa-table-scroll"><?= $controlador->contenido_table??'' ?></div></div></section>
