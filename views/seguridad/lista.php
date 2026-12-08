<?php
$sa_users=($sa_config['tipo']??'usuarios')==='usuarios';
$sa_title=$sa_users?'Usuarios y accesos':'Perfiles y permisos';
$sa_subtitle=$sa_users?'Crea accesos para tu equipo y asigna el perfil adecuado a cada persona.':'Organiza los accesos por función y revisa los permisos antes de compartirlos con tu equipo.';
require __DIR__.'/_inicio.php';
?>
<div class="sa-list-intro"><div class="sa-actions">
<?php foreach(($sa_users?['nuevo_usuario'=>'+ Nuevo usuario','grupos'=>'Perfiles y permisos']:['nuevo_grupo'=>'+ Nuevo perfil','nuevo_usuario'=>'+ Nuevo usuario'])as$sa_key=>$sa_label):if(($sa_urls[$sa_key]??'')!==''):?><a class="sa-button <?= $sa_key==='grupos'?'sa-secondary':'' ?>" href="<?= $sa_escape($sa_urls[$sa_key]) ?>"><?= $sa_label ?></a><?php endif;endforeach;?>
</div><ol class="sa-quick-steps" aria-label="Cómo administrar los accesos"><li><span>1</span><div><strong><?= $sa_users?'Crea el usuario':'Elige un perfil' ?></strong><small><?= $sa_users?'Captura sus datos y prepara su contraseña.':'Agrupa a quienes necesitan los mismos accesos.' ?></small></div></li><li><span>2</span><div><strong><?= $sa_users?'Selecciona su perfil':'Revisa los permisos' ?></strong><small><?= $sa_users?'El perfil define lo que podrá hacer.':'Busca las acciones y confirma los cambios.' ?></small></div></li><li><span>3</span><div><strong><?= $sa_users?'Entrega su acceso':'Asigna a tu equipo' ?></strong><small><?= $sa_users?'Comparte las credenciales de forma privada.':'Cada cambio afecta a todos los miembros del perfil.' ?></small></div></li></ol></div>
</section>
<?php
// La tabla, sus acciones y DataTables conservan la implementación nativa.
require dirname(__DIR__,2).'/init.php';
require (new \config\views())->ruta_template_base.'views/basics/lista.php';
