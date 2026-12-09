<?php /** @var stdClass $data */
/** @var base\controller\ $controlador */
use config\views;
use config\generales;
use gamboamartin\system\links_menu;

$es_login = $controlador->seccion === 'adm_session' && $controlador->accion === 'login';

$login_nuevo = false;
if(property_exists(generales::class, 'login_ivitec_v2')){
    $login_nuevo = (bool)generales::$login_ivitec_v2;
}

$footer_nuevo = false;
if(property_exists(generales::class, 'footer_v2')){
    $footer_nuevo = (bool)generales::$footer_v2;
}

if($es_login && $login_nuevo){
    include($data->include_action);
    return;
}

$flags_listados = array_flip(['listados_experiencia', 'lista_v2', 'com_agente_v2', 'seguridad_experiencia']);
$configuracion_listados = array_intersect_key(
    array_replace(get_class_vars(generales::class), get_object_vars(new generales())), $flags_listados);
$seccion_listados = (string)$controlador->seccion;
$vista_lista_local = preg_match('/^[a-zA-Z0-9_]+$/D', $seccion_listados)
    && is_file(__DIR__.'/../views/'.$seccion_listados.'/lista.php');
$listados_experiencia = (require __DIR__.'/listados/_experiencia.php')(
    $configuracion_listados, $seccion_listados, (string)$controlador->accion, (bool)$vista_lista_local);

$path_base_template = (new views())->ruta_templates;
$links_menu = (new links_menu(link:$controlador->link, registro_id: -1))->links;

$tipo_menu = 'horizontal';
if(property_exists(generales::class, 'tipo_menu')){
    $tipo_menu = generales::$tipo_menu;
}
if($es_login){
    $tipo_menu = 'horizontal';
}

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8" />
    <title><?php echo (new views())->titulo_sistema; ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no" />
    <meta http-equiv="x-ua-compatible" content="ie=edge" />
   <?php include (new \config\views())->template_path('css.php'); ?>
    <?php echo $data->css_custom->css; ?>
    <?php if ($listados_experiencia): ?>
    <link rel="stylesheet" href="css/listados/comun.css?v=<?= (int)filemtime(__DIR__.'/../css/listados/comun.css') ?>">
    <?php endif; ?>

</head>

<body class="" data-iv-listados="<?= $listados_experiencia ? '1' : '0' ?>" data-iv-listados-accion="<?= htmlspecialchars((string)$controlador->accion, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
<div id="fb-root"></div>
<div class="container container-wrapper<?php echo $footer_nuevo ? ' iv-system-page' : ''; ?>">
    <header class="header">
       <?php include (new \config\views())->template_path('nav/_head.php'); ?>
    </header><!-- /.header-->

       <?php if($tipo_menu === 'vertical'){ ?>
        <div class="clientes-layout">
            <?php include (new \config\views())->template_path('nav/_sidebar.php'); ?>
            <main class="main section-color-primary" style="flex: 1; min-width: 0;">
                <div class="iv-main-pad" style="display: flex; flex-direction: column; justify-content: center;">
                    <?php include($data->include_action); ?>
                </div>
            </main>
        </div>
    <?php } ?>
    <?php if($tipo_menu !== 'vertical'){ ?>
        <main class="main section-color-primary">
            <div class="iv-main-pad" style="display: flex; flex-direction: column; justify-content: center;">
                <?php include($data->include_action); ?>
            </div>
        </main>
    <?php } ?><!-- /.main-part-->

    <?php if($footer_nuevo){ ?>
        <?php include (new \config\views())->template_path('footer/_footer_ivitec.php'); ?>
    <?php } ?>
    <?php if(!$footer_nuevo){ ?>
        <footer class="footer">
            <?php include $path_base_template.'footer/_footer.php' ?>
        </footer>
    <?php } ?>
    <a class="btn btn-scoll-up color-secondary" id="btn-scroll-up"></a>

    <script src="js/lib/imask-6.4.3.min.js?v=6.4.3" integrity="sha512-yJ3vm1HmQtcgeMtbUYCp7PuTLyjU+ffCnVNTuE1Uccv1BmkoaJIXt1EjBVGnscjCILc62hTJJJ2rJJBTcw8RjQ=="></script>
    <?php include $path_base_template.'java.php'; ?>
    <?php if ($listados_experiencia): ?>
    <script src="js/listados/comun.js?v=<?= (int)filemtime(__DIR__.'/../js/listados/comun.js') ?>"></script>
    <script src="js/documentos/acciones-masivas-legacy.js?v=<?= (int)filemtime(__DIR__.'/../js/documentos/acciones-masivas-legacy.js') ?>"></script>
    <?php endif; ?>
    <?php if ($controlador->accion === 'lista' && in_array($controlador->seccion,
        ['fc_factura', 'fc_nota_credito', 'fc_complemento_pago'], true)): ?>
        <script src="js/descargas/acciones_lista.js?v=5"></script>
        <script src="js/documentos/filtros-lista.js?v=1"></script>
    <?php endif; ?>
    <?php
    if($data->js_view_aplica_include){
        include $data->js_view;
    }
    else{
        $jsVista = $data->js_view;
        if (in_array($controlador->seccion, ['fc_factura', 'fc_nota_credito', 'fc_complemento_pago'], true) && $controlador->accion === 'lista') {
            // La vista renovada debe cargar sus manejadores actuales aunque el navegador tenga la versión anterior.
            $jsVista = preg_replace('~(js/(?:fc_factura|fc_nota_credito|fc_complemento_pago)/lista\.js)(?=["\'])~', '$1?v=3', $jsVista);
        }
        echo $jsVista;
    }
    ?>
        <?php if (isset($controlador->datatables)):?>
        <?php foreach ($controlador->datatables as $datatable) {
            $dt = json_decode(json_encode($datatable));
            if (is_array($dt->columnDefs ?? null)) {
                foreach ($dt->columnDefs as $def) {
                    if (in_array($def->type ?? '', ['button', 'menu'], true)) {
                        // Responsive oculta primero lo demás; Acciones nunca se esconde
                        $def->responsivePriority = 1;
                    }
                }
            }
            $objeto = json_encode($dt);
            print_r("<script> datatable($objeto.identificador, $objeto.columns, $objeto.columnDefs, $objeto.data,$objeto.in) </script>");
        } ?>
    <?php endif;?>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const formulario = document.querySelector('.form-additional');

            if (formulario) {
                const boton = formulario.querySelector('button[type="submit"]');

                if (boton) {
                    formulario.addEventListener('submit', function (e) {
                        boton.disabled = true;
                        boton.textContent = 'Procesando...';
                        boton.classList.add('btn-disabled');
                    });
                }
            }
        });
    </script>
</body>
</html>