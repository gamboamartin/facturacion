<?php
declare(strict_types=1);
/** Vista real con capacidades ficticias; init/mensajes son fixtures vacíos en el cwd aislado. */
namespace config {
    final class views {
        public string $ruta_templates;
        public function __construct() { $this->ruta_templates = rtrim((string)getenv('QA_STUB_TEMPLATES'), '/').'/'; }
    }
}
namespace {
    $root = (string)getenv('QA_ROOT');
    $permitido = ($argv[1] ?? '') === 'permitido';
    $controlador = new stdClass();
    $controlador->seccion_titulo = 'Dispositivos sintéticos';
    // La URL existe incluso sin concesión: no basta para mostrar la acción.
    $controlador->link_alta = 'index.php?seccion=base_movil_dispositivo&accion=alta&session_id=QA';
    $controlador->acciones_visibles_permitidas = $permitido
        ? [(object)['boton'=>'<a href="index.php?seccion=base_movil_dispositivo&amp;accion=alta&amp;session_id=QA" data-qa-autorizada="1">Registrar dispositivo</a>']]
        : [];
    require $root.'/views/base_movil_dispositivo/lista.php';
}
