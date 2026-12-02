<?php
/** Presentación compartida; utiliza únicamente el enlace autorizado del controlador. */
$documentTaskIsMail = $documentTaskAction === 'correo';
$documentTaskTitle = $documentTaskIsMail ? 'Correos del comprobante' : 'Documentos adjuntos';
$documentTaskHelp = $documentTaskIsMail
    ? 'Agrega los destinatarios de este comprobante. Guardar un correo no envía el documento; el envío se realiza desde su acción correspondiente.'
    : 'Agrega los archivos de soporte de este comprobante. Aquí puedes consultar, descargar o quitar los adjuntos según tus permisos.';
?>
<link rel="stylesheet" href="css/documentos/tareas.css?v=1">
<div class="fc-document-task">
    <header class="fc-task-heading">
        <div><span class="fc-task-eyebrow">GESTIÓN DEL COMPROBANTE</span>
            <h1><?php echo $documentTaskTitle; ?></h1>
            <p><?php echo $documentTaskHelp; ?></p>
        </div>
        <nav aria-label="Volver al comprobante"><?php echo str_replace('Ir a CFDI', 'Volver al comprobante', $controlador->button_fc_factura_modifica); ?></nav>
    </header>
